<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ProfileController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:100']);
        $request->user()->update($data);

        return redirect()->route('profile')->with('status', 'Profile updated.');
    }

    public function revoke(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => 'required|string|current_password']);
        $version = DB::transaction(function () use ($request) {
            $version = (int) $request->user()->session_version;
            abort_unless(DB::table('users')->where('id', $request->user()->id)->where('session_version', $version)->increment('session_version') === 1, 409);
            DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '<>', $request->session()->getId())->delete();

            return $version + 1;
        });
        $request->session()->regenerate(true);
        $request->session()->put('session_version', $version);

        return redirect()->route('profile')->with('status', 'Other sessions signed out.');
    }
}
