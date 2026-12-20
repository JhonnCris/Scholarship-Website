<?php

namespace App\Http\Controllers;

use App\Identity\AccountRestrictions;
use App\Identity\StaffSecurity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StaffController extends Controller
{
    public function login(Request $request, StaffSecurity $security): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:128',
            'factor' => 'required|string|max:32']);
        $user = $security->authenticate(strtolower($data['email']), $data['password'], $data['factor']);
        if (! $user) {
            throw ValidationException::withMessages(['email' => 'Unable to verify your sign-in details.']);
        }
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(['session_version' => (int) $user->session_version, 'staff_id' => $user->id, 'staff_verified_at' => time()]);

        return redirect()->route('staff');
    }

    public function restrict(Request $request, AccountRestrictions $restrictions): RedirectResponse
    {
        abort_if($request->input('action') === 'erase', 403);
        $data = $request->validate(['account' => 'required|integer|min:1', 'action' => 'required|in:suspend,restore,revoke', 'confirm' => 'accepted']);
        $restrictions->change($request->user(), $data['account'], $data['action']);

        return redirect()->route('staff')->with('status', 'Account action recorded.');
    }

    public function home(Request $request): View
    {
        $user = $request->user();
        $accounts = null;
        if ($user->hasPermission('manage-students')) {
            $query = DB::table('users')->select('id', 'email', 'account_status')->where('account_status', '<>', 'disabled')
                ->selectSub(DB::table('account_deletion_requests as d')->whereColumn('d.user_id', 'users.id')
                    ->whereNotExists(fn ($q) => $q->from('deletion_outcomes')->whereColumn('request_id', 'd.id'))->orderByDesc('d.id')->limit(1)->select('d.id'), 'pending_id')->orderBy('id');
            if (! $user->hasPermission('manage-staff')) {
                $query->whereNotIn('id', DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
                    ->select('user_id')->whereIn('roles.name', StaffSecurity::ROLES));
            }
            $accounts = $query->simplePaginate(20);
        }

        return view('staff', ['accounts' => $accounts, 'events' => DB::table('staff_events')->where('target_id', $user->id)
            ->orderByDesc('id')->limit(10)->get()]);
    }
}
