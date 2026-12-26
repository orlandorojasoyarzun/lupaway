<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

/**
 * The two emails about a place: the moderators are told when somebody proposes one, and the person is told when it is
 * approved. What each says comes from the translation files; what each does not do is asked here too.
 */
const PROPOSED_SUBJECT = ['es' => 'Nuevo lugar para revisar: Los Coihues', 'en' => 'New place to review: Los Coihues'];
const REJECTED_SUBJECT = ['es' => 'No pudimos publicar tu lugar: Los Coihues', 'en' => 'We could not publish your place: Los Coihues'];
const CHANGED_SUBJECT = ['es' => 'Un lugar cambió y espera revisión: Los Coihues del Sur', 'en' => 'A place changed and waits for review: Los Coihues del Sur'];
const APPROVED_SUBJECT = ['es' => 'Tu lugar ya está publicado: Los Coihues', 'en' => 'Your place is now published: Los Coihues'];

/** @return list<Email> */
function placeMailbox(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
        ->map(fn ($sent) => $sent->getOriginalMessage())
        ->all();
}

/** @return list<Email> The emails whose subject is one of those given. */
function placeEmails(array $subjects): array
{
    return array_values(array_filter(placeMailbox(), fn (Email $email) => in_array($email->getSubject(), $subjects, true)));
}

/** @return list<string> The addresses that the emails of one kind went to, in the order they were sent. */
function placeRecipients(array $subjects): array
{
    return array_map(fn (Email $email) => $email->getTo()[0]->getAddress(), placeEmails($subjects));
}

function proposeAs(User $user, string $browser = 'es', array $overrides = []): TestResponse
{
    foreach (['wifi', 'drinking-water'] as $slug) {
        Service::firstOrCreate(['slug' => $slug]);
    }

    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from(route('places.create'))->post(route('places.store'), array_merge([
        'name' => 'Los Coihues',
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'campsite',
        'latitude' => '-39.2819',
        'longitude' => '-71.9755',
        'services' => ['wifi', 'drinking-water'],
    ], $overrides));
}

function approveAs(User $moderator, Place $place, string $browser = 'es'): TestResponse
{
    return test()->actingAs($moderator)->withHeaders(['Accept-Language' => $browser])
        ->from(route('moderation.show', $place))->post(route('moderation.approve', $place));
}

function rejectAs(User $moderator, Place $place, array $data, string $browser = 'es'): TestResponse
{
    return test()->actingAs($moderator)->withHeaders(['Accept-Language' => $browser])
        ->from(route('moderation.show', $place))->post(route('moderation.reject', $place), $data);
}

function changeAs(User $user, Place $place, string $browser = 'es', array $overrides = []): TestResponse
{
    Service::firstOrCreate(['slug' => 'showers']);

    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from(route('places.edit', $place))->put(route('places.update', $place), array_merge([
        'name' => 'Los Coihues del Sur',
        'description' => 'Flat gravel pitches, now with showers.',
        'type' => 'wild_spot',
        'latitude' => '-39.3',
        'longitude' => '-72.0',
        'services' => ['showers'],
    ], $overrides));
}

/** A place that was decided. Whoever decided it is a plain account here, so it is not one more moderator to be told. */
function placeDecidedAs(PlaceStatus $status, ?User $owner = null): Place
{
    $place = Place::factory()->ownedBy($owner ?? User::factory()->create())->create(['name' => 'Los Coihues']);
    $place->forceFill(['status' => $status, 'reviewed_by' => User::factory()->create()->id, 'reviewed_at' => now()])->save();

    return $place->fresh();
}

function breakTheMail(): void
{
    Mail::extend('broken-place-mail', fn () => new class extends AbstractTransport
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
    config(['mail.mailers.broken-place-mail' => ['transport' => 'broken-place-mail'], 'mail.default' => 'broken-place-mail']);
}

function emailBody(Email $email): string
{
    return (string) $email->getHtmlBody();
}

describe('the email to the moderators when a place is proposed', function () {
    it('goes to each moderator and each administrator, one email for each, and to nobody else', function () {
        $moderator = User::factory()->create(['role' => 'moderator', 'email' => 'marta@example.com']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        User::factory()->create(['role' => 'user', 'email' => 'ana@example.com']);

        proposeAs(User::factory()->create(['name' => 'Luis Viajero']));

        expect(placeRecipients(PROPOSED_SUBJECT))->toEqualCanonicalizing(['marta@example.com', 'admin@example.com'])
            ->and(placeEmails(PROPOSED_SUBJECT))->toHaveCount(2);
    });

    it('shows each moderator only their own address, never the others', function () {
        User::factory()->create(['role' => 'moderator', 'email' => 'marta@example.com']);
        User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);

        proposeAs(User::factory()->create());

        expect(placeEmails(PROPOSED_SUBJECT))->toHaveCount(2);
        foreach (placeEmails(PROPOSED_SUBJECT) as $email) {
            expect($email->getTo())->toHaveCount(1)->and($email->getCc())->toBeEmpty()->and($email->getBcc())->toBeEmpty();
        }
    });

    it('does not go to the person who proposed it, even if they are a moderator, because another person has to decide', function () {
        $moderator = User::factory()->create(['role' => 'moderator', 'email' => 'marta@example.com']);
        User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);

        proposeAs($moderator);

        expect(placeRecipients(PROPOSED_SUBJECT))->toBe(['admin@example.com']);
    });

    it('is written in the language of each moderator, whatever the language of the person who proposed', function (string $account, string $browser) {
        User::factory()->create(['role' => 'moderator', 'locale' => $account]);

        proposeAs(User::factory()->create(), $browser);

        expect(placeEmails(PROPOSED_SUBJECT))->toHaveCount(1)
            ->and(placeEmails([PROPOSED_SUBJECT[$account]]))->toHaveCount(1);
    })->with([
        'English moderator, Spanish browser' => ['en', 'es-CL,es;q=0.9'],
        'Spanish moderator, English browser' => ['es', 'en-US,en;q=0.9'],
    ]);

    it('says which place it is, who proposed it, and links to the page where it is reviewed', function () {
        User::factory()->create(['role' => 'moderator', 'locale' => 'es']);

        proposeAs(User::factory()->create(['name' => 'Luis Viajero']));

        $place = Place::firstWhere('name', 'Los Coihues');
        $body = emailBody(placeEmails(PROPOSED_SUBJECT)[0]);

        expect($body)->toContain('Los Coihues')
            ->and($body)->toContain('Luis Viajero')
            ->and($body)->toContain(route('moderation.show', $place))
            ->and($body)->toContain(route('moderation.index'));
    });

    it('has the description escaped, never as code, because anybody can write it', function () {
        User::factory()->create(['role' => 'moderator']);

        proposeAs(User::factory()->create(['name' => '<b>Luis</b>']), 'es', ['description' => '<script>alert(1)</script> Flat gravel pitches.']);

        $body = emailBody(placeMailbox()[0]);
        expect($body)->not->toContain('<script>alert(1)</script>')->and($body)->not->toContain('<b>Luis</b>');
    });

    it('is not sent when the proposal is refused, and nothing is saved', function () {
        User::factory()->create(['role' => 'moderator']);

        proposeAs(User::factory()->create(), 'es', ['name' => ''])->assertSessionHasErrors('name');

        expect(placeEmails(PROPOSED_SUBJECT))->toBeEmpty()->and(Place::count())->toBe(0);
    });

    it('is not sent for the sixth proposal that waits, which is refused', function () {
        User::factory()->create(['role' => 'moderator']);
        $person = User::factory()->create();
        Place::factory()->count(5)->ownedBy($person)->create();

        proposeAs($person);

        expect(placeEmails(PROPOSED_SUBJECT))->toBeEmpty();
    });

    it('lets the place be proposed when nobody is there to be told', function () {
        proposeAs(User::factory()->create())->assertRedirect(route('places.mine'));

        expect(Place::count())->toBe(1)->and(placeMailbox())->toBeEmpty();
    });

    it('does not stop the proposal when the mail provider fails: the place is saved and the failure is reported', function () {
        Exceptions::fake();
        User::factory()->create(['role' => 'moderator']);
        breakTheMail();

        proposeAs(User::factory()->create())->assertRedirect(route('places.mine'));

        expect(Place::count())->toBe(1);
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'The provider is down.');
    });
});

describe('the email to the person when their place is approved', function () {
    it('goes to the person who proposed it, once, and to nobody else', function () {
        $owner = User::factory()->create(['email' => 'ana@example.com']);
        $moderator = User::factory()->create(['role' => 'moderator', 'email' => 'marta@example.com']);
        $place = Place::factory()->ownedBy($owner)->create(['name' => 'Los Coihues']);

        approveAs($moderator, $place);

        expect(placeRecipients(APPROVED_SUBJECT))->toBe(['ana@example.com'])
            ->and(placeMailbox())->toHaveCount(1);
    });

    it('is written in the language of the person, whatever the language of the moderator', function (string $account, string $browser) {
        $owner = User::factory()->create(['locale' => $account]);
        $place = Place::factory()->ownedBy($owner)->create(['name' => 'Los Coihues']);

        approveAs(User::factory()->create(['role' => 'moderator']), $place, $browser);

        expect(placeEmails([APPROVED_SUBJECT[$account]]))->toHaveCount(1)
            ->and(placeEmails(APPROVED_SUBJECT))->toHaveCount(1);
    })->with([
        'English account, Spanish browser' => ['en', 'es-CL,es;q=0.9'],
        'Spanish account, English browser' => ['es', 'en-US,en;q=0.9'],
    ]);

    it('follows the browser of the moderator when the person has not chosen a language', function (string $browser, string $expected) {
        $owner = User::factory()->create(['locale' => null]);
        $place = Place::factory()->ownedBy($owner)->create(['name' => 'Los Coihues']);

        approveAs(User::factory()->create(['role' => 'moderator']), $place, $browser);

        expect(placeEmails([APPROVED_SUBJECT[$expected]]))->toHaveCount(1);
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);

    it('greets the person, names the place, says it is on the map, and links to its page', function (string $language, string $greeting, string $published) {
        $owner = User::factory()->create(['name' => 'Ana Pérez', 'locale' => $language]);
        $place = Place::factory()->ownedBy($owner)->create(['name' => 'Los Coihues']);

        approveAs(User::factory()->create(['role' => 'moderator']), $place);

        $body = emailBody(placeEmails(APPROVED_SUBJECT)[0]);
        expect($body)->toContain($greeting.' Ana Pérez')
            ->and($body)->toContain('Los Coihues')
            ->and($body)->toMatch($published)
            ->and($body)->toContain(route('places.show', $place));
    })->with([
        ['es', 'Hola,', '/ya (está|aparece)[^.]*mapa/u'],
        ['en', 'Hello,', '/(now|already)[^.]*(on|in) the map/'],
    ]);

    it('does not say who approved it', function () {
        $owner = User::factory()->create(['locale' => 'es']);
        $place = Place::factory()->ownedBy($owner)->create(['name' => 'Los Coihues']);

        approveAs(User::factory()->create(['role' => 'moderator', 'name' => 'Marta Moderadora', 'email' => 'marta@example.com']), $place);

        $email = placeEmails(APPROVED_SUBJECT)[0];
        expect(emailBody($email))->not->toContain('Marta Moderadora')->and(emailBody($email))->not->toContain('marta@example.com');
    });

    it('is not sent when the place is rejected, which has its own email', function () {
        $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => 'Los Coihues']);

        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'duplicate']);

        expect($place->fresh()->status)->toBe(PlaceStatus::Rejected)->and(placeEmails(APPROVED_SUBJECT))->toBeEmpty();
    });

    it('is sent once, even if the approval is pressed again by another moderator', function () {
        $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => 'Los Coihues']);

        approveAs(User::factory()->create(['role' => 'moderator']), $place);
        approveAs(User::factory()->create(['role' => 'moderator']), $place);

        expect(placeEmails(APPROVED_SUBJECT))->toHaveCount(1);
    });

    it('is not sent when the approval is refused, because the person had no right to approve', function () {
        $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => 'Los Coihues']);

        approveAs(User::factory()->create(['role' => 'user']), $place)->assertForbidden();

        expect(placeMailbox())->toBeEmpty()->and($place->fresh()->status)->toBe(PlaceStatus::Pending);
    });

    it('is not sent when a moderator approves a place that they proposed, which is refused', function () {
        $moderator = User::factory()->create(['role' => 'moderator']);
        $place = Place::factory()->ownedBy($moderator)->create(['name' => 'Los Coihues']);

        approveAs($moderator, $place);

        expect(placeEmails(APPROVED_SUBJECT))->toBeEmpty();
    });

    it('lets a place without an owner be approved, since the account was deleted and there is nobody to tell', function () {
        Exceptions::fake();
        $place = Place::factory()->create(['name' => 'Los Coihues', 'user_id' => null]);

        approveAs(User::factory()->create(['role' => 'moderator']), $place)->assertRedirect(route('moderation.index'));

        expect($place->fresh()->status)->toBe(PlaceStatus::Approved)->and(placeMailbox())->toBeEmpty();
        Exceptions::assertNothingReported();
    });

    it('does not stop the approval when the mail provider fails: the place is approved and the failure is reported', function () {
        Exceptions::fake();
        $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => 'Los Coihues']);
        breakTheMail();

        approveAs(User::factory()->create(['role' => 'moderator']), $place)->assertRedirect(route('moderation.index'));

        expect($place->fresh()->status)->toBe(PlaceStatus::Approved);
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'The provider is down.');
    });
});

describe('the email to the person when their place is rejected', function () {
    it('goes to the person who proposed it, once, and to nobody else', function () {
        $owner = User::factory()->create(['email' => 'ana@example.com']);
        $place = Place::factory()->ownedBy($owner)->create(['name' => 'Los Coihues']);

        rejectAs(User::factory()->create(['role' => 'moderator', 'email' => 'marta@example.com']), $place, ['reason' => 'duplicate']);

        expect(placeRecipients(REJECTED_SUBJECT))->toBe(['ana@example.com'])->and(placeMailbox())->toHaveCount(1);
    });

    it('is written in the language of the person, whatever the language of the moderator', function (string $account, string $browser) {
        $place = Place::factory()->ownedBy(User::factory()->create(['locale' => $account]))->create(['name' => 'Los Coihues']);

        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'duplicate'], $browser);

        expect(placeEmails([REJECTED_SUBJECT[$account]]))->toHaveCount(1)->and(placeEmails(REJECTED_SUBJECT))->toHaveCount(1);
    })->with([
        'English account, Spanish browser' => ['en', 'es-CL,es;q=0.9'],
        'Spanish account, English browser' => ['es', 'en-US,en;q=0.9'],
    ]);

    it('gives the reason in the language of the person, and the comment of the moderator when there is one', function (string $language) {
        $place = Place::factory()->ownedBy(User::factory()->create(['locale' => $language, 'name' => 'Ana Pérez']))->create(['name' => 'Los Coihues']);

        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'wrong_location', 'comment' => 'The pin is on the other bank of the river.']);

        $body = emailBody(placeEmails(REJECTED_SUBJECT)[0]);
        expect($body)->toContain(trans('rejection_reasons.wrong_location', [], $language))
            ->and($body)->toContain('The pin is on the other bank of the river.')
            ->and($body)->toContain('Ana Pérez')
            ->and($body)->toContain('Los Coihues');
    })->with(['es', 'en']);

    it('leaves out the comment when there is none, and shows the one that was written escaped, never as code', function () {
        $owner = User::factory()->create(['locale' => 'es']);
        $place = Place::factory()->ownedBy($owner)->create(['name' => 'Los Coihues']);
        $other = Place::factory()->ownedBy($owner)->create(['name' => 'Los Coihues']);

        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'duplicate']);
        rejectAs(User::factory()->create(['role' => 'moderator']), $other, ['reason' => 'other', 'comment' => '<script>alert(1)</script>']);

        [$without, $with] = placeEmails(REJECTED_SUBJECT);
        expect(emailBody($without))->not->toContain('Nota de quien lo revisó')
            ->and(emailBody($with))->not->toContain('<script>alert(1)</script>')
            ->and(emailBody($with))->toContain('&lt;script&gt;');
    });

    it('says that changing the place sends it to review again, and links to the form to change it', function (string $language, string $again) {
        $place = Place::factory()->ownedBy(User::factory()->create(['locale' => $language]))->create(['name' => 'Los Coihues']);

        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'insufficient_info']);

        $body = emailBody(placeEmails(REJECTED_SUBJECT)[0]);
        expect($body)->toMatch($again)->and($body)->toContain(route('places.edit', $place));
    })->with([
        ['es', '/(cambia|corrige|corregir|modifica)[^.]*(revis)/u'],
        ['en', '/(change|correct|fix|edit)[^.]*review/'],
    ]);

    it('does not say who rejected it', function () {
        $place = Place::factory()->ownedBy(User::factory()->create(['locale' => 'es']))->create(['name' => 'Los Coihues']);

        rejectAs(User::factory()->create(['role' => 'moderator', 'name' => 'Marta Moderadora', 'email' => 'marta@example.com']), $place, ['reason' => 'duplicate']);

        $body = emailBody(placeEmails(REJECTED_SUBJECT)[0]);
        expect($body)->not->toContain('Marta Moderadora')->and($body)->not->toContain('marta@example.com');
    });

    it('is not sent when the rejection is refused: no reason, a reason that does not exist, or no right to reject', function () {
        $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => 'Los Coihues']);
        $moderator = User::factory()->create(['role' => 'moderator']);

        rejectAs($moderator, $place, [])->assertSessionHasErrors('reason');
        rejectAs($moderator, $place, ['reason' => 'nonsense'])->assertSessionHasErrors('reason');
        rejectAs(User::factory()->create(['role' => 'user']), $place, ['reason' => 'duplicate'])->assertForbidden();

        expect(placeMailbox())->toBeEmpty()->and($place->fresh()->status)->toBe(PlaceStatus::Pending);
    });

    it('is sent once, even if another moderator presses reject afterwards', function () {
        $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => 'Los Coihues']);

        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'duplicate']);
        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'closed']);

        expect(placeEmails(REJECTED_SUBJECT))->toHaveCount(1);
    });

    it('lets a place without an owner be rejected, since there is nobody to tell', function () {
        Exceptions::fake();
        $place = Place::factory()->create(['name' => 'Los Coihues', 'user_id' => null]);

        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'duplicate'])->assertRedirect(route('moderation.index'));

        expect($place->fresh()->status)->toBe(PlaceStatus::Rejected)->and(placeMailbox())->toBeEmpty();
        Exceptions::assertNothingReported();
    });

    it('does not stop the rejection when the mail provider fails: the place is rejected and the failure is reported', function () {
        Exceptions::fake();
        $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => 'Los Coihues']);
        breakTheMail();

        rejectAs(User::factory()->create(['role' => 'moderator']), $place, ['reason' => 'duplicate'])->assertRedirect(route('moderation.index'));

        expect($place->fresh()->status)->toBe(PlaceStatus::Rejected);
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'The provider is down.');
    });
});

describe('the email to the moderators when a place that was decided is changed', function () {
    it('goes to each moderator and administrator, one for each, when the place was approved', function () {
        User::factory()->create(['role' => 'moderator', 'email' => 'marta@example.com']);
        User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        User::factory()->create(['role' => 'user', 'email' => 'ana@example.com']);
        $place = placeDecidedAs(PlaceStatus::Approved);

        changeAs($place->owner, $place);

        expect(placeRecipients(CHANGED_SUBJECT))->toEqualCanonicalizing(['marta@example.com', 'admin@example.com'])
            ->and($place->fresh()->status)->toBe(PlaceStatus::Pending);
    });

    it('goes out also when the place was rejected, because it is back in the queue', function () {
        User::factory()->create(['role' => 'moderator']);
        $place = placeDecidedAs(PlaceStatus::Rejected);

        changeAs($place->owner, $place);

        expect(placeEmails(CHANGED_SUBJECT))->toHaveCount(1);
    });

    it('is not sent when the place was already waiting, because the moderators were told when it came', function () {
        User::factory()->create(['role' => 'moderator']);
        $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => 'Los Coihues']);

        changeAs($place->owner, $place)->assertRedirect(route('places.mine'));

        expect(placeMailbox())->toBeEmpty();
    });

    it('is not sent when the change is refused, and the place is left as it was', function () {
        User::factory()->create(['role' => 'moderator']);
        $place = placeDecidedAs(PlaceStatus::Approved);

        changeAs($place->owner, $place, 'es', ['name' => ''])->assertSessionHasErrors('name');

        expect(placeMailbox())->toBeEmpty()->and($place->fresh()->status)->toBe(PlaceStatus::Approved);
    });

    it('is not sent when somebody else tries to change the place', function () {
        User::factory()->create(['role' => 'moderator']);
        $place = placeDecidedAs(PlaceStatus::Approved);

        changeAs(User::factory()->create(), $place)->assertNotFound();

        expect(placeMailbox())->toBeEmpty();
    });

    it('does not go to the person who changed it, even if they are a moderator', function () {
        $moderator = User::factory()->create(['role' => 'moderator', 'email' => 'marta@example.com']);
        User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        $place = placeDecidedAs(PlaceStatus::Approved, $moderator);

        changeAs($moderator, $place);

        expect(placeRecipients(CHANGED_SUBJECT))->toBe(['admin@example.com']);
    });

    it('is written in the language of each moderator, whatever the language of the owner', function (string $account, string $browser) {
        User::factory()->create(['role' => 'moderator', 'locale' => $account]);
        $place = placeDecidedAs(PlaceStatus::Approved);

        changeAs($place->owner, $place, $browser);

        expect(placeEmails([CHANGED_SUBJECT[$account]]))->toHaveCount(1)->and(placeEmails(CHANGED_SUBJECT))->toHaveCount(1);
    })->with([
        'English moderator, Spanish browser' => ['en', 'es-CL,es;q=0.9'],
        'Spanish moderator, English browser' => ['es', 'en-US,en;q=0.9'],
    ]);

    it('says which place it is with its new name, who changed it, what it was before it was changed, and links to its review', function () {
        User::factory()->create(['role' => 'moderator', 'locale' => 'es']);
        $place = placeDecidedAs(PlaceStatus::Approved, User::factory()->create(['name' => 'Ana Pérez']));

        changeAs($place->owner, $place);

        $body = emailBody(placeEmails(CHANGED_SUBJECT)[0]);
        expect($body)->toContain('Los Coihues del Sur')
            ->and($body)->toContain('Ana Pérez')
            ->and($body)->toMatch('/(aprobado|publicado|aprobaba)/u')
            ->and($body)->toContain(route('moderation.show', $place));
    });

    it('does not stop the change when the mail provider fails: the place is saved and the failure is reported', function () {
        Exceptions::fake();
        User::factory()->create(['role' => 'moderator']);
        $place = placeDecidedAs(PlaceStatus::Approved);
        breakTheMail();

        changeAs($place->owner, $place)->assertRedirect(route('places.mine'));

        expect($place->fresh()->name)->toBe('Los Coihues del Sur')->and($place->fresh()->status)->toBe(PlaceStatus::Pending);
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'The provider is down.');
    });
});
