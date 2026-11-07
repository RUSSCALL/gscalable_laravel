<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('admin.profile', ['user' => $request->user()]);
    }

    public function update(Request $request, UpdatesUserProfileInformation $updater)
    {
        $user = $request->user();
        $emailChanged = $request->input('email') !== $user->email;

        $updater->update($user, $request->only('name', 'email'));

        // A changed address must be re-verified before the portal opens again.
        if ($emailChanged) {
            return redirect()->route('verification.notice')
                ->with('success', 'Profile saved. Check your new email address for a verification link.');
        }

        return back()->with('success', 'Profile saved.');
    }

    public function updatePassword(Request $request, UpdatesUserPasswords $updater)
    {
        $updater->update($request->user(), $request->only('current_password', 'password', 'password_confirmation'));

        return back()->with('success', 'Password changed.');
    }

    public function updateTimezone(Request $request)
    {
        $validated = $request->validate(
            ['timezone' => ['required', 'timezone']],
            ['timezone.timezone' => 'Choose a time zone from the list.'],
        );

        $request->user()->forceFill(['timezone' => $validated['timezone']])->save();

        // The first-time prompt carries on to the timesheet page that sent them there.
        return $request->boolean('first_time')
            ? redirect()->intended(route('timesheets.index'))->with('success', 'Time zone saved.')
            : back()->with('success', 'Time zone saved.');
    }
}
