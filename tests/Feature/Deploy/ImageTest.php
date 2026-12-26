<?php

use Symfony\Component\Yaml\Yaml;

/**
 * The image that Railway builds from the repository: what goes into it, what stays out, and how it starts. It is read as
 * text, like the stylesheet, so a change that breaks a promise here is seen in the tests and not in a failed deploy.
 */
describe('the Dockerfile', function () {
    it('exists and builds in stages, so the tools to build are not in the image that runs', function () {
        $stages = preg_grep('/^FROM\s/i', deployLines('Dockerfile'));

        expect(deployFile('Dockerfile'))->not->toBe('')
            ->and(count($stages))->toBeGreaterThanOrEqual(2);
    });

    it('uses images of a version, never "latest", and the same PHP as the tests', function () {
        $ci = deployFile('.github/workflows/ci.yml');
        preg_match("/php-version:\s*'([\d.]+)'/", $ci, $php);

        // A stage can begin from an earlier one of the same file, which has a name and no version.
        $stages = [];

        foreach (preg_grep('/^FROM\s/i', deployLines('Dockerfile')) as $from) {
            preg_match('/^FROM\s+(\S+)(?:\s+AS\s+(\S+))?/i', $from, $found);

            if (! in_array($found[1], $stages, true)) {
                expect($from)->not->toContain(':latest')->and($from)->toMatch('/FROM\s+\S+:\S+/i');
            }

            $stages[] = $found[2] ?? '';
        }

        expect(deployFile('Dockerfile'))->toContain('php'.$php[1]);
    });

    it('has the extensions that the application uses: Postgres, images with WebP, accents and numbers, and the opcache', function (string $extension) {
        expect(deployFile('Dockerfile'))->toMatch('/install-php-extensions[^\n]*\b'.$extension.'\b|install-php-extensions[^\n]*\\\\\n(?:[^\n]*\\\\\n)*[^\n]*\b'.$extension.'\b/');
    })->with(['pdo_pgsql', 'gd', 'intl', 'opcache', 'zip', 'bcmath', 'exif']);

    it('installs only what runs: no development packages, with the autoloader optimised and without running scripts that need a database', function () {
        $install = collect(deployLines('Dockerfile'))->first(fn ($line) => str_contains($line, 'composer install'));

        expect($install)->toContain('--no-dev')
            ->and($install)->toContain('--optimize-autoloader')
            ->and($install)->toContain('--no-scripts');
    });

    it('builds the scripts and the styles in a stage of Node with the lock file, and takes only the result', function () {
        $dockerfile = deployFile('Dockerfile');

        expect($dockerfile)->toMatch('/FROM\s+node:\S+\s+AS\s+\w+/i')
            ->and($dockerfile)->toContain('npm ci')
            ->and($dockerfile)->toContain('npm run build')
            ->and($dockerfile)->toMatch('/COPY\s+--from=\w+\s+\S*public\/build/');
    });

    // Tailwind reads the templates as text, so the stage that builds the styles needs every place where a class is written.
    it('gives the stage of Node what Tailwind reads: the code of the app, the views and the views of the pagination of the framework', function () {
        $dockerfile = deployFile('Dockerfile');

        expect($dockerfile)->toMatch('/COPY\s+(?:--from=\w+\s+)?\S*\bapp\b/')
            ->and($dockerfile)->toMatch('/COPY\s+resources\b/')
            ->and($dockerfile)->toContain('Illuminate/Pagination/resources/views');
    });

    it('does not run as the superuser', function () {
        $users = array_values(preg_grep('/^USER\s/i', deployLines('Dockerfile')));

        expect($users)->not->toBe([])
            ->and(strtolower(end($users)))->not->toMatch('/^user\s+(root|0)\b/');
    });

    it('is production from the start, with the errors and the log where Railway reads them, and the photos in the bucket', function (string $setting) {
        expect(deployFile('Dockerfile'))->toMatch('/^\s*ENV\b[^\n]*\b'.preg_quote($setting, '/').'\b/m');
    })->with(['APP_ENV=production', 'APP_DEBUG=false', 'LOG_CHANNEL=stderr', 'PLACES_PHOTOS_DISK=s3']);

    it('does not carry a key, a password or an address of the database: those come from the environment of Railway', function () {
        expect(deployFile('Dockerfile'))->not->toMatch('/\b(APP_KEY|DB_PASSWORD|DB_HOST|DB_USERNAME|AWS_SECRET_ACCESS_KEY|AWS_ACCESS_KEY_ID)\s*=/')
            ->and(deployFile('Dockerfile'))->not->toMatch('/COPY[^\n]*\.env\b/');
    });

    it('lets the user that runs write where Laravel writes, and nowhere else of the code', function () {
        $dockerfile = deployFile('Dockerfile');

        expect($dockerfile)->toMatch('/chown[^\n]*storage[^\n]*bootstrap\/cache|chown[^\n]*bootstrap\/cache[^\n]*storage/');
    });

    it('starts with the script and not with a server alone, so the database is ready before the first visit', function () {
        $last = collect(deployLines('Dockerfile'))->filter(fn ($line) => preg_match('/^(CMD|ENTRYPOINT)\b/i', $line))->last();

        expect($last)->toContain('docker/start.sh');
    });
});

describe('the settings of PHP', function () {
    it('are copied into the image', function () {
        expect(deployFile('Dockerfile'))->toMatch('/COPY\s+docker\/php\.ini\s+\S*conf\.d\//');
    });

    // The default of PHP is 2 MB, and the app accepts photos of up to max_kb: a photo that the form allows must arrive.
    it('lets a photo as big as the form allows arrive, with room for the rest of the form', function () {
        $ini = parse_ini_string(deployFile('docker/php.ini'));
        $mb = fn (string $size) => (int) $size * (str_ends_with(strtoupper($size), 'M') ? 1024 : 1);
        $photo = config('places.photos.max_kb');

        expect($mb($ini['upload_max_filesize'] ?? '2M'))->toBeGreaterThanOrEqual($photo)
            ->and($mb($ini['post_max_size'] ?? '8M'))->toBeGreaterThan($mb($ini['upload_max_filesize'] ?? '2M'));
    });

    it('does not tell the world which version of PHP runs, and does not show errors to the visitor', function () {
        $ini = parse_ini_string(deployFile('docker/php.ini'));

        expect($ini['expose_php'] ?? null)->toBeFalsy()
            ->and($ini['display_errors'] ?? null)->toBeFalsy();
    });

    it('keeps the compiled code in memory without looking at the files again, because the image does not change while it runs', function () {
        $ini = parse_ini_string(deployFile('docker/php.ini'));

        expect($ini['opcache.validate_timestamps'] ?? null)->toBeFalsy();
    });
});

describe('.dockerignore', function () {
    it('keeps out of the image the secrets, the history and what the image builds for itself', function (string $path) {
        expect(deployLines('.dockerignore'))->toContain($path);
    })->with(['.env', '.env.*', '.git', 'node_modules', 'vendor', 'public/build', 'public/hot', 'storage/logs/*', 'tests']);
});

describe('the start script', function () {
    it('exists and can be run', function () {
        expect(is_file(base_path('docker/start.sh')))->toBeTrue()
            ->and(is_executable(base_path('docker/start.sh')))->toBeTrue();
    });

    it('stops at the first error, so a deploy that cannot migrate does not start serving', function () {
        $first = strtok(deployFile('docker/start.sh'), "\n");

        expect($first)->toBe('#!/bin/sh')
            ->and(deployLines('docker/start.sh'))->toContain('set -eu');
    });

    it('refuses to start without a key, and says why', function () {
        expect(deployFile('docker/start.sh'))->toMatch('/APP_KEY/')
            ->and(deployFile('docker/start.sh'))->toMatch('/exit\s+1/');
    });

    it('migrates, caches the settings of the environment that it has, and only then serves', function () {
        $script = deployFile('docker/start.sh');
        $position = fn (string $needle) => strpos($script, $needle);

        expect($position('php artisan migrate --force'))->not->toBeFalse()
            ->and($position('php artisan config:cache'))->toBeGreaterThan($position('php artisan migrate --force'))
            ->and($position('php artisan route:cache'))->not->toBeFalse()
            ->and($position('php artisan view:cache'))->not->toBeFalse()
            ->and($position('exec '))->toBeGreaterThan($position('php artisan view:cache'));
    });

    it('never wipes or makes up a key in production', function (string $command) {
        expect(deployFile('docker/start.sh'))->not->toContain($command);
    })->with(['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe', 'key:generate']);

    it('loads the catalog of services on every start, after migrating and before serving, so the form never shows an empty list', function () {
        $script = deployFile('docker/start.sh');
        $seed = strpos($script, 'php artisan db:seed --class=ServiceSeeder --force');

        expect($seed)->not->toBeFalse()
            ->and($seed)->toBeGreaterThan(strpos($script, 'php artisan migrate --force'))
            ->and($seed)->toBeLessThan(strpos($script, 'exec '));
    });

    it('seeds nothing but the services: the main seeder is never run there', function () {
        // Every db:seed in the script must name the service seeder, so nothing else can ever be loaded on a real server.
        preg_match_all('/db:seed\b[^\n]*/', deployFile('docker/start.sh'), $runs);

        expect($runs[0])->not->toBeEmpty();
        foreach ($runs[0] as $run) {
            expect($run)->toContain('--class=ServiceSeeder');
        }
    });

    it('hands the process to the server with exec, so the stop signal of Railway reaches it', function () {
        expect(deployFile('docker/start.sh'))->toMatch('/^exec\s+frankenphp\b/m');
    });
});

describe('the web server', function () {
    it('listens where Railway says, with the variable PORT', function () {
        expect(deployFile('docker/Caddyfile'))->toMatch('/:\{\$PORT[:\w-]*\}/');
    });

    it('serves only the public folder, runs PHP and compresses what it sends', function () {
        $caddy = deployFile('docker/Caddyfile');

        expect($caddy)->toMatch('/root\s+\*\s+\/app\/public/')
            ->and($caddy)->toContain('php_server')
            ->and($caddy)->toMatch('/encode\s+.*(zstd|gzip)/');
    });

    it('asks the browser to keep the built files for a year, because their names change with their content', function () {
        expect(deployFile('docker/Caddyfile'))->toMatch('/\/build\/\*/')
            ->and(deployFile('docker/Caddyfile'))->toMatch('/Cache-Control[^\n]*max-age=31536000[^\n]*immutable/');
    });

    it('sends the headers that stop a browser from guessing and from leaking where the person came from', function (string $header) {
        expect(deployFile('docker/Caddyfile'))->toContain($header);
    })->with(['X-Content-Type-Options', 'Referrer-Policy', 'X-Frame-Options']);

    // Railway's proxy sends who the visitor is in X-Forwarded-For. Caddy throws those headers away unless it trusts whoever
    // sends them, and then the app would see the proxy and not the person, which breaks the limit of the map.
    it('keeps what the proxy of Railway says about the visitor, so the app can tell who is looking', function () {
        expect(deployFile('docker/Caddyfile'))->toMatch('/trusted_proxies\s+static\s+0\.0\.0\.0\/0/');
    });

    it('does not ask for a certificate or open its admin door: Railway puts the encryption in front', function () {
        expect(deployFile('docker/Caddyfile'))->toContain('auto_https off')
            ->and(deployFile('docker/Caddyfile'))->toMatch('/admin\s+off/');
    });

    it('does not announce which server it is', function () {
        expect(deployFile('docker/Caddyfile'))->toMatch('/-Server/');
    });

    it('writes its log where Railway reads it', function () {
        expect(deployFile('docker/Caddyfile'))->toMatch('/output\s+stdout|output\s+stderr/');
    });
});

describe('the configuration of Railway', function () {
    // Railway builds from the repository and, when a file of this name is in the root, it takes the build from the file over
    // the settings of the service. The backup job is another service of the same repository, so a file here would make it
    // build the image of the application. Every setting lives in the service, and docs/railway.md says which.
    it('has no configuration file in the root, so no service builds with the settings of another', function (string $file) {
        expect(base_path($file))->not->toBeFile();
    })->with(['railway.json', 'railway.toml', 'railway.backup.json', 'railway.backup.toml']);

    it('says in the page of Railway what the service of the application is given in Railway: the health route, the time to migrate and the restart', function (string $text) {
        expect(deployFile('docs/railway.md'))->toContain($text);
    })->with(['/up', 'healthcheck', 'restart', 'RAILWAY_DOCKERFILE_PATH']);

    it('points at a health route that answers', function () {
        test()->get('/up')->assertOk();
    });
});

describe('the continuous integration', function () {
    // Docker Hub refuses the anonymous pulls from the shared addresses of GitHub, so the images are pulled with an account.
    // The user name and the token are secrets of the repository, and never written in the file.
    it('pulls the image of the database with an account of Docker Hub, so the tests do not depend on the anonymous limit', function () {
        $ci = Yaml::parse(deployFile('.github/workflows/ci.yml'));
        $credentials = $ci['jobs']['tests']['services']['pgsql']['credentials'] ?? [];

        expect($credentials['username'] ?? '')->toBe('${{ secrets.DOCKERHUB_USERNAME }}')
            ->and($credentials['password'] ?? '')->toBe('${{ secrets.DOCKERHUB_TOKEN }}');
    });

    it('logs in to Docker Hub before it builds the images, with a version of the action and the secrets of the repository', function () {
        $ci = Yaml::parse(deployFile('.github/workflows/ci.yml'));
        $steps = $ci['jobs']['image']['steps'] ?? [];
        $login = collect($steps)->search(fn ($step) => str_starts_with($step['uses'] ?? '', 'docker/login-action@'));
        $build = collect($steps)->search(fn ($step) => str_contains($step['run'] ?? '', 'docker build'));

        expect($login)->toBeInt()
            ->and($login)->toBeLessThan($build)
            ->and($steps[$login]['uses'])->toMatch('/@v\d+$/')
            ->and($steps[$login]['with']['username'] ?? '')->toBe('${{ secrets.DOCKERHUB_USERNAME }}')
            ->and($steps[$login]['with']['password'] ?? '')->toBe('${{ secrets.DOCKERHUB_TOKEN }}');
    });

    it('never writes a password or a token in the file', function () {
        expect(deployFile('.github/workflows/ci.yml'))->not->toMatch('/^\s*(password|token):\s*(?!\$\{\{ secrets\.)\S+/mi');
    });

    it('builds the image, so a Dockerfile that does not build is seen before Railway tries', function () {
        $ci = deployFile('.github/workflows/ci.yml');

        expect($ci)->toMatch('/^\s{2}image:/m')
            ->and($ci)->toContain('docker build');
    });
});
