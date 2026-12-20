<?php

namespace App\Http\Controllers;

use App\Identity\StaffSecurity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PragmaRX\Google2FA\Google2FA;

final class InvitationController extends Controller
{
    public function send(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->hasRole('super_administrator') && $actor->hasPermission('manage-staff'), 403);
        $data = $request->validate(['email' => 'required|email|max:254', 'role' => ['required', Rule::in(StaffSecurity::ROLES)], 'confirm' => 'accepted']);
        if (! app()->environment('testing') && in_array(config('mail.default'), ['array', 'log'], true)) {
            return back()->withErrors(['email' => 'Staff invitation delivery is unavailable.']);
        }
        $email = strtolower($data['email']);
        abort_if(User::query()->where('email', $email)->exists(), 409);
        $id = (string) Str::uuid();
        $expires = now()->addMinutes(30);
        DB::table('staff_invitations')->insert(['id' => $id, 'email' => $email, 'invited_by' => $actor->id,
            'role_id' => DB::table('roles')->where('name', $data['role'])->sole()->id,
            'created_at' => now(), 'expires_at' => $expires]);
        $link = URL::temporarySignedRoute('staff.enroll', $expires, ['invitation' => $id]);
        Mail::raw("Use this link to enroll your IskoLink staff account within 30 minutes.\n".$link,
            fn ($message) => $message->to($email)->subject('IskoLink staff invitation'));

        return back()->with('status', 'Invitation sent.');
    }

    public function open(Request $request, string $invitation, Google2FA $otp)
    {
        $this->pending($invitation);
        $secret = $otp->generateSecretKey(32);
        $request->session()->put("enroll.$invitation", $secret);

        return view('enroll', compact('secret'));
    }

    private function pending(string $id)
    {
        $invite = DB::table('staff_invitations')->where('id', $id)->whereNull('accepted_at')
            ->where('expires_at', '>', now())->lockForUpdate()->first();
        abort_unless($invite, 410);

        return $invite;
    }

    public function accept(Request $request, string $invitation, StaffSecurity $security)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'password' => 'required|string|min:15|max:128|confirmed', 'factor' => 'required|digits:6']);
        $secret = $request->session()->get("enroll.$invitation");
        abort_unless($secret, 403);
        try {
            $codes = DB::transaction(function () use ($invitation, $data, $secret, $security) {
                $invite = $this->pending($invitation);
                $actor = User::query()->findOrFail($invite->invited_by);
                abort_if(User::query()->where('email', $invite->email)->exists(), 409);
                $user = User::query()->create(['name' => $data['name'], 'email' => $invite->email, 'password' => $data['password']]);
                $user->markEmailAsVerified();
                $codes = $security->enroll($user, $secret, $data['factor'], $actor, $invite->role_id);
                DB::table('staff_invitations')->where('id', $invitation)->update(['accepted_at' => now()]);

                return $codes;
            });
        } catch (\DomainException) {
            return back()->withErrors(['factor' => 'Enrollment failed. Check your authenticator and try again.']);
        }
        $request->session()->forget("enroll.$invitation");

        return view('enroll', compact('codes'));
    }
}
