<?php

// The mail of production: the provider that sends it, the address it comes from and what the page of Railway tells.
const MAIL_RESEND_KEY_SHAPE = '/\bre_[A-Za-z0-9_]{10,}/';

describe('the provider of the mail', function () {
    it('is a package that the application requires, so the image can send with it', function () {
        $composer = json_decode(deployFile('composer.json'), true);

        expect($composer['require'])->toHaveKey('resend/resend-php');
    });

    it('is a mailer that can be built from the key of the services', function () {
        config(['services.resend.key' => 're_test_key_for_the_suite', 'mail.default' => 'resend']);

        $transport = app('mail.manager')->mailer('resend')->getSymfonyTransport();

        expect((string) $transport)->toContain('resend');
    });

    it('takes its key from RESEND_API_KEY and never has one written in the repository', function () {
        expect(deployFile('config/services.php'))->toContain("env('RESEND_API_KEY')")
            ->and(deployFile('.env.example'))->toMatch('/^RESEND_API_KEY=$/m')
            ->and(deployFile('.env.example'))->not->toMatch(MAIL_RESEND_KEY_SHAPE)
            ->and(deployFile('docs/railway.md'))->not->toMatch(MAIL_RESEND_KEY_SHAPE);
    });
});

describe('the page of Railway about the mail', function () {
    it('names the variables of the mail and the address it comes from', function (string $text) {
        expect(deployFile('docs/railway.md'))->toContain($text);
    })->with(['MAIL_MAILER', 'RESEND_API_KEY', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME', 'contacto@lupaway.net']);

    it('says that the mailer is resend, and no longer that nobody receives the emails', function () {
        expect(deployFile('docs/railway.md'))->toMatch('/`MAIL_MAILER`\s*\|\s*`resend`/')
            ->and(deployFile('docs/railway.md'))->not->toContain('nobody receives the emails');
    });

    it('lists the records of the domain that the provider asks for, and where the mail comes in', function (string $record) {
        expect(deployFile('docs/railway.md'))->toContain($record);
    })->with(['resend._domainkey', 'rsend', '_dmarc', 'ImprovMX']);

    it('says that the key is pasted in Railway and never in a chat', function () {
        expect(deployFile('docs/railway.md'))->toMatch('/RESEND_API_KEY[^\n]*(Railway|straight)/i');
    });
});
