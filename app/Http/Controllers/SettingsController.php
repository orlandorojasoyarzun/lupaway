<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
}
