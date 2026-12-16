<?php

/**
 * What the application needs to be right in production, apart from the image: the settings the image brings, the ones the
 * host must give (and the page that lists them) and the start that refuses a setting that would only fail later.
 */
describe('the settings that the image brings, because they are the same on every deploy', function () {
    it('sends the cookies of the session only over https, which is the only way anyone reaches the site', function () {
        expect(deployFile('Dockerfile'))->toMatch('/^\s*ENV\b[^\n]*\bSESSION_SECURE_COOKIE=true\b/m');
    });

    it('believes the proxy of Railway about the address and the https of the visitor, which is the only door to the container', function () {
        expect(deployFile('Dockerfile'))->toMatch('/^\s*ENV\b[^\n]*\bTRUSTED_PROXIES=\*(\s|$)/m');
    });
});

describe('the start script', function () {
    it('refuses an APP_URL that is not https, and says why, because the links and the files of the page would be mixed', function () {
        $script = implode("\n", deployLines('docker/start.sh'));

        expect($script)->toContain('APP_URL')
            ->and($script)->toContain('https://')
            ->and($script)->toMatch('/APP_URL[\s\S]*exit 1/');
    });

    it('checks the address before it touches the database, so a wrong one does not leave a half-done start', function () {
        $script = deployFile('docker/start.sh');

        expect(strpos($script, 'APP_URL'))->toBeInt()
            ->and(strpos($script, 'APP_URL'))->toBeLessThan(strpos($script, 'artisan migrate'));
    });
});

describe('the list of what Railway must be given', function () {
    it('is a page of the repository, so a new deploy does not depend on what somebody remembers', function () {
        expect(deployFile('docs/railway.md'))->not->toBe('');
    });

    it('names every variable that the host has to set, because the image cannot know them', function (string $variable) {
        expect(deployFile('docs/railway.md'))->toContain($variable);
    })->with([
        'APP_KEY', 'APP_URL',
        'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD',
        'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'AWS_DEFAULT_REGION', 'AWS_BUCKET', 'AWS_ENDPOINT', 'AWS_USE_PATH_STYLE_ENDPOINT',
        'MAIL_MAILER', 'LEGAL_CONTROLLER_NAME', 'LEGAL_EMAIL',
    ]);

    it('says that the database and the bucket are linked by reference, not copied, so a password that changes still works', function () {
        expect(deployFile('docs/railway.md'))->toMatch('/\$\{\{[^}]+\}\}/');
    });

    it('does not hold a real secret: a key of the app, or a password, written out', function () {
        expect(deployFile('docs/railway.md'))->not->toBe('')
            ->and(deployFile('docs/railway.md'))->not->toMatch('/APP_KEY\s*=\s*base64:[A-Za-z0-9+\/=]{20,}/')
            ->and(deployFile('docs/railway.md'))->not->toMatch('/(PASSWORD|SECRET_ACCESS_KEY)\s*=\s*[^\s$<`{]{8,}/');
    });

    it('lists the steps after the first deploy: the first administrator and the backups', function () {
        expect(deployFile('docs/railway.md'))->toContain('lupaway:create-admin')
            ->and(deployFile('docs/railway.md'))->toMatch('/backup|copia/i');
    });
});
