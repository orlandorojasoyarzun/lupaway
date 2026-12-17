<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\UpdatePasswordRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class SettingsController extends Controller
{
    public function show(Request $request): View
    {
        return view('settings', ['user' => $request->user()]);
    }

    /**
     * Only the name, the email and the password that proves who asks are read: the role, the verification
     * and everything else that could come with the request are not.
     */
    public function updateProfile(Request $request, UpdatesUserProfileInformation $updater): RedirectResponse
    {
        $user = $request->user();

        $updater->update($user, $request->only(['name', 'email', 'current_password']));

        return redirect()->route('settings')->with('settings_saved', $user->wasChanged('email') ? 'email' : 'profile');
    }

    /**
     * The new password is saved and every other session of the person is closed: if someone else had the account open,
     * that is what is wanted. This one stays open.
     */
    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $password = $request->validated('new_password');

        $request->user()->forceFill(['password' => Hash::make($password)])->save();

        Auth::logoutOtherDevices($password);

        return redirect()->route('settings')->with('settings_saved', 'password');
    }

    /**
     * The account is deleted, not marked. Its places stay without an owner and without a reviewer (the database lets go of
     * them), and what only meant the person is deleted with it: its sessions, which hold an address, and a request for a
     * new password that was waiting for its email.
     */
    public function destroy(DeleteAccountRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        DB::transaction(function () use ($user) {
            DB::table('sessions')->where('user_id', $user->getKey())->delete();
            DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->delete();

            $user->delete();
        });

        return redirect('/')->with('account_deleted', true);
    }
}
