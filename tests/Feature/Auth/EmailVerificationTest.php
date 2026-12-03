<?php

use App\Models\User;
use Illuminate\Support\Facades\URL;

function verificationUrl(User $user, ?DateTimeInterface $expiresAt = null): string
{
    return URL::temporarySignedRoute(
        'verification.verify',
        $expiresAt ?? now()->addMinutes(60),
        ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
    );
}

it('marks the email as verified when the person follows their link', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(verificationUrl($user))
        ->assertRedirect(config('fortify.home').'?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('does not verify the email when the link has been tampered with', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(verificationUrl($user).'tampered')
        ->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('does not verify the email when the link has expired', function () {
    $user = User::factory()->unverified()->create();
    $url = verificationUrl($user, now()->addMinutes(60));

    $this->travel(61)->minutes();

    $this->actingAs($user)->get($url)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('does not let someone verify another person\'s email with their link', function () {
    $ana = User::factory()->unverified()->create();
    $luis = User::factory()->unverified()->create();

    $this->actingAs($luis)->get(verificationUrl($ana))->assertForbidden();

    expect($ana->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($luis->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('does not verify anything for someone who is not logged in', function () {
    $user = User::factory()->unverified()->create();

    $this->get(verificationUrl($user))->assertRedirect(route('login'));

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('keeps the original verification date when the link is followed twice', function () {
    $user = User::factory()->unverified()->create();
    $url = verificationUrl($user);

    $this->actingAs($user)->get($url);
    $verifiedAt = $user->fresh()->email_verified_at;

    $this->travel(5)->minutes();
    $this->actingAs($user)->get($url)->assertRedirect();

    expect($user->fresh()->email_verified_at->equalTo($verifiedAt))->toBeTrue();
});
