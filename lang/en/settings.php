<?php

return [
    'title' => 'Settings',
    'profile' => [
        'title' => 'Profile',
        'name' => 'Name',
        'email' => 'Email',
        'current_password' => 'Current password',
        'current_password_hint' => 'Only needed if you change the email.',
        'submit' => 'Save profile',
        'saved' => 'Your profile was saved.',
        'saved_email' => 'Your profile was saved. We sent a link to :email to confirm the new email: until then you can not suggest or edit places.',
        'unverified' => 'You have not confirmed :email yet. Open the link we sent you to suggest and edit places.',
        'resend' => 'Send the link again',
    ],
    'password' => [
        'title' => 'Password',
        'old_password' => 'Current password',
        'new_password' => 'New password',
        'new_password_confirmation' => 'Repeat the new password',
        'submit' => 'Change password',
        'saved' => 'Your password was changed and your session was closed on all other devices.',
    ],
    'delete' => [
        'title' => 'Delete my account',
        'warning' => 'Your account is deleted and this can not be undone. The places you suggested are not deleted: they stay published without an owner, with no account tied to them.',
        'current_password' => 'Your current password',
        'confirm' => 'I understand that my account will be deleted and that this can not be undone',
        'submit' => 'Delete my account',
        'deleted' => 'Your account was deleted.',
        'last_admin' => 'You are the only administrator: before you delete your account, give the administrator role to somebody else.',
    ],
];
