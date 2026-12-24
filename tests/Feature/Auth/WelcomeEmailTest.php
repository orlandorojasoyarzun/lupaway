<?php

use App\Models\User;
use App\Notifications\Welcome;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

// What the welcome email says in each language. The subject is the one that the translation files give.
const WELCOME_SUBJECT = ['es' => 'Te damos la bienvenida a LupaWay', 'en' => 'Welcome to LupaWay'];
const WELCOME_VERIFY_SUBJECT = ['es' => 'Verifique su dirección de correo electrónico', 'en' => 'Verify your email address'];

/** @return array<int, Email> Every message that the "array" mailer kept, which is what the tests use instead of sending. */
function welcomeMailbox(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
        ->map(fn ($sent) => $sent->getOriginalMessage())
        ->all();
}

/** @return array<int, Email> Only the welcome emails. */
function welcomeEmailsSent(): array
{
    return array_values(array_filter(welcomeMailbox(), fn (Email $email) => in_array($email->getSubject(), WELCOME_SUBJECT, true)));
}

function followVerificationLinkOf(User $user, string $browser = 'es'): TestResponse
{
    $url = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
    );

    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->get($url);
}

describe('the welcome email', function () {
    it('is sent to the person once they follow their verification link', function () {
        $user = User::factory()->unverified()->create(['name' => 'Ana Pérez', 'email' => 'ana@example.com', 'locale' => 'es']);

        followVerificationLinkOf($user);

        expect(welcomeEmailsSent())->toHaveCount(1)
            ->and(welcomeEmailsSent()[0]->getTo()[0]->getAddress())->toBe('ana@example.com')
            ->and(welcomeEmailsSent()[0]->getSubject())->toBe(WELCOME_SUBJECT['es']);
    });

    it('is not sent when the account is created: only the email to verify it goes then', function () {
        Http::fake(['api.pwnedpasswords.com/range/*' => Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:1')]);

        $this->post('/register', [
            'name' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'password' => 'correct-horse-battery-staple-9',
            'password_confirmation' => 'correct-horse-battery-staple-9',
        ])->assertRedirect(route('verification.notice'));

        expect(welcomeEmailsSent())->toBeEmpty()
            ->and(welcomeMailbox())->toHaveCount(1)
            ->and(welcomeMailbox()[0]->getSubject())->toBeIn(WELCOME_VERIFY_SUBJECT);
    });

    it('is not sent when the link was tampered with or has expired', function () {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())]);

        $this->actingAs($user)->get($url.'tampered')->assertForbidden();
        $this->travel(61)->minutes();
        $this->actingAs($user)->get($url)->assertForbidden();

        expect(welcomeEmailsSent())->toBeEmpty();
    });

    it('is not sent to somebody who verifies the email of another person', function () {
        $ana = User::factory()->unverified()->create();
        $luis = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $ana->getKey(), 'hash' => sha1($ana->getEmailForVerification())]);

        $this->actingAs($luis)->get($url)->assertForbidden();

        expect(welcomeEmailsSent())->toBeEmpty();
    });

    it('is sent only once, even if the link is followed again', function () {
        $user = User::factory()->unverified()->create();

        followVerificationLinkOf($user);
        followVerificationLinkOf($user->fresh());

        expect(welcomeEmailsSent())->toHaveCount(1);
    });

    it('is not sent again when the person changes their email and verifies the new one', function () {
        $user = User::factory()->unverified()->create();
        followVerificationLinkOf($user);
        expect(welcomeEmailsSent())->toHaveCount(1);

        // What the settings do when the email changes: the account is unverified again until the new address is confirmed.
        $user->forceFill(['email' => 'new@example.com', 'email_verified_at' => null])->save();
        followVerificationLinkOf($user->fresh());

        expect(welcomeEmailsSent())->toHaveCount(1)
            ->and($user->fresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('remembers that it was sent, so that it is never sent twice', function () {
        $user = User::factory()->unverified()->create();
        expect($user->welcomed_at)->toBeNull();

        followVerificationLinkOf($user);

        expect($user->fresh()->welcomed_at)->not->toBeNull();
    });

    it('does not stop the verification when the mail provider fails: the person is verified anyway and the failure is reported', function () {
        Exceptions::fake();
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new RuntimeException('The provider is down.');
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
        $user = User::factory()->unverified()->create();

        followVerificationLinkOf($user)->assertRedirect(config('fortify.home').'?verified=1');

        expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
            ->and($user->fresh()->welcomed_at)->toBeNull();
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'The provider is down.');
    });

    it('is sent at once and not queued, because the application runs no worker that would send it', function () {
        expect(new Welcome)->not->toBeInstanceOf(ShouldQueue::class);
    });
});

describe('the language of the welcome email', function () {
    it('is the one of the account, whatever the browser says', function (string $account, string $browser) {
        $user = User::factory()->unverified()->create(['locale' => $account]);

        followVerificationLinkOf($user, $browser);

        expect(welcomeEmailsSent()[0]->getSubject())->toBe(WELCOME_SUBJECT[$account])
            ->and(welcomeEmailsSent()[0]->getHtmlBody())->toContain($account === 'es' ? 'Saludos,' : 'Regards,');
    })->with([
        'English account, Spanish browser' => ['en', 'es-CL,es;q=0.9'],
        'Spanish account, English browser' => ['es', 'en-US,en;q=0.9'],
    ]);

    it('follows the browser when the account has not chosen a language', function (string $browser, string $expected) {
        $user = User::factory()->unverified()->create(['locale' => null]);

        followVerificationLinkOf($user, $browser);

        expect(welcomeEmailsSent()[0]->getSubject())->toBe(WELCOME_SUBJECT[$expected]);
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);
});

describe('what the welcome email says', function () {
    it('greets the person by name', function (string $language, string $greeting) {
        $user = User::factory()->unverified()->create(['name' => 'Ana Pérez', 'locale' => $language]);

        followVerificationLinkOf($user);

        expect(welcomeEmailsSent()[0]->getHtmlBody())->toContain($greeting);
    })->with([
        ['es', 'Hola, Ana Pérez'],
        ['en', 'Hello, Ana Pérez'],
    ]);

    it('says what the person can do, and that the places they propose are reviewed before they are published', function (string $language, string $review) {
        $user = User::factory()->unverified()->create(['locale' => $language]);

        followVerificationLinkOf($user);

        expect(welcomeEmailsSent()[0]->getHtmlBody())->toMatch($review);
    })->with([
        ['es', '/revis(a|an|ado|amos)[^.]*antes de (publicar|que se publique)/u'],
        ['en', '/review(ed)?[^.]*before (they are |it is )?(published|going live)/'],
    ]);

    it('links to the map and to the page for proposing a place, with the address of the application', function () {
        $user = User::factory()->unverified()->create(['locale' => 'es']);

        followVerificationLinkOf($user);

        expect(welcomeEmailsSent()[0]->getHtmlBody())->toContain(route('home'))
            ->and(welcomeEmailsSent()[0]->getHtmlBody())->toContain(route('places.create'));
    });

    it('has a button to the map, with its text in the language of the person', function (string $language, string $label) {
        $user = User::factory()->unverified()->create(['locale' => $language]);

        followVerificationLinkOf($user);

        expect(welcomeEmailsSent()[0]->getHtmlBody())->toMatch('#<a\b[^>]*href="'.preg_quote(route('home'), '#').'"[^>]*class="button[^"]*"[^>]*>\s*'.$label.'\s*</a>#u');
    })->with([
        ['es', 'Ver el mapa'],
        ['en', 'See the map'],
    ]);

    it('says how to write to us and that the answer comes from the contact address', function (string $language) {
        config(['legal.email' => 'datos@lupaway.test']);
        $user = User::factory()->unverified()->create(['locale' => $language]);

        followVerificationLinkOf($user);

        expect(welcomeEmailsSent()[0]->getHtmlBody())->toContain('datos@lupaway.test');
    })->with(['es', 'en']);

    it('does not ask for a password, a payment or a click to confirm anything: the account is already verified', function (string $language) {
        $user = User::factory()->unverified()->create(['locale' => $language]);

        followVerificationLinkOf($user);

        expect(welcomeEmailsSent()[0]->getHtmlBody())->not->toMatch('/(contraseña|password|tarjeta|card|verificar|verify)/iu');
    })->with(['es', 'en']);

    it('is the same in both languages in what it links to', function () {
        $es = User::factory()->unverified()->create(['locale' => 'es']);
        $en = User::factory()->unverified()->create(['locale' => 'en']);

        followVerificationLinkOf($es);
        followVerificationLinkOf($en);

        $links = fn (Email $email) => preg_match_all('#href="([^"]+)"#', $email->getHtmlBody(), $found) ? $found[1] : [];
        expect($links(welcomeEmailsSent()[0]))->toBe($links(welcomeEmailsSent()[1]));
    });
});
