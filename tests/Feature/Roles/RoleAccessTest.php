<?php

use App\Enums\UserRole;
use App\Models\User;

function userWithRole(string $role, array $attributes = []): User
{
    return User::factory()->create(['role' => $role, ...$attributes]);
}

describe('moderation area', function () {
    it('sends someone who is not logged in to the login page', function () {
        $this->get('/moderation')->assertRedirect(route('login'));
    });

    it('is forbidden for a regular user', function () {
        $this->actingAs(userWithRole('user'))->get('/moderation')->assertForbidden();
    });

    it('is open to a moderator', function () {
        $this->actingAs(userWithRole('moderator'))->get('/moderation')->assertOk();
    });

    it('is open to an admin', function () {
        $this->actingAs(userWithRole('admin'))->get('/moderation')->assertOk();
    });
});

describe('administration area', function () {
    it('sends someone who is not logged in to the login page', function () {
        $this->get('/admin')->assertRedirect(route('login'));
    });

    it('is forbidden for a regular user', function () {
        $this->actingAs(userWithRole('user'))->get('/admin')->assertForbidden();
    });

    it('is forbidden for a moderator', function () {
        $this->actingAs(userWithRole('moderator'))->get('/admin')->assertForbidden();
    });

    it('is open to an admin', function () {
        $this->actingAs(userWithRole('admin'))->get('/admin')->assertOk();
    });
});

describe('privileged accounts', function () {
    it('keeps a moderator with an unverified email out of moderation', function () {
        $moderator = userWithRole('moderator', ['email_verified_at' => null]);

        $this->actingAs($moderator)->get('/moderation')->assertRedirect(route('verification.notice'));
    });

    it('keeps an admin with an unverified email out of administration', function () {
        $admin = userWithRole('admin', ['email_verified_at' => null]);

        $this->actingAs($admin)->get('/admin')->assertRedirect(route('verification.notice'));
    });

    it('takes access away right away when an admin is demoted', function () {
        $admin = userWithRole('admin', ['email' => 'boss@example.com']);

        $this->post('/login', ['email' => 'boss@example.com', 'password' => 'password']);
        $this->get('/admin')->assertOk();

        // role is not mass assignable, so update() would silently ignore it.
        $admin->forceFill(['role' => 'user'])->save();
        // Inside one test the app keeps the already loaded user; a real request starts fresh.
        app('auth')->forgetGuards();

        $this->get('/admin')->assertForbidden();
    });

    it('does not let anyone change their own role from the profile form', function () {
        $user = userWithRole('user', ['email' => 'ana@example.com']);

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'role' => 'admin',
        ]);

        expect($user->fresh()->role->value)->toBe('user');
    });
});

describe('a user that was just created', function () {
    it('is a regular user in memory too, without asking the database again, so the gates can read the role', function () {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'a-long-and-unusual-password']);

        expect($user->role)->toBe(UserRole::User)
            ->and($user->can('moderate'))->toBeFalse()
            ->and($user->can('administer'))->toBeFalse();
    });

    it('can be a moderator or an administrator from the start', function (string $role, bool $moderates, bool $administers) {
        $user = User::factory()->create(['role' => $role]);

        expect($user->can('moderate'))->toBe($moderates)->and($user->can('administer'))->toBe($administers);
    })->with([
        'moderator' => ['moderator', true, false],
        'admin' => ['admin', true, true],
    ]);
});
