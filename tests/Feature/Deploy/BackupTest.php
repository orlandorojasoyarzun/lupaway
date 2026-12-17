<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * The copy of the database. A job of Railway runs docker/backup/backup.sh once a day: it dumps the database, puts the dump
 * in a bucket that is not the one of the photos, and keeps only the newest ones. The scripts are run here for real, with
 * stand-ins for pg_dump, pg_restore and aws that write down how they were called, so what is checked is what they do.
 */
const BACKUP_VARIABLES = [
    'PGHOST' => 'db.internal',
    'PGPORT' => '5432',
    'PGUSER' => 'lupa',
    'PGPASSWORD' => 'not-a-real-password',
    'PGDATABASE' => 'railway',
    'BACKUP_BUCKET' => 'lupaway-backups',
    'AWS_ENDPOINT_URL' => 'https://s3.example.test',
    'AWS_ACCESS_KEY_ID' => 'key-id',
    'AWS_SECRET_ACCESS_KEY' => 'key-secret',
    'AWS_DEFAULT_REGION' => 'auto',
];

/** A folder with stand-in programs first in the PATH. Each one appends its arguments to a log. */
function backupStandIns(): string
{
    $dir = sys_get_temp_dir().'/lupaway-backup-'.bin2hex(random_bytes(4));
    File::makeDirectory($dir, 0755, true);

    File::put($dir.'/pg_dump', <<<'SH'
#!/bin/sh
echo "pg_dump $*" >> "$STUB_LOG"
[ -n "${STUB_DUMP_FAILS:-}" ] && { echo "pg_dump: connection refused" >&2; exit 1; }
while [ $# -gt 0 ]; do
    case "$1" in
        --file=*) out="${1#--file=}" ;;
        -f|--file) out="$2"; shift ;;
    esac
    shift
done
if [ -n "${STUB_DUMP_EMPTY:-}" ]; then : > "$out"; else echo "PGDMP stand-in" > "$out"; fi
SH);

    File::put($dir.'/pg_restore', <<<'SH'
#!/bin/sh
echo "pg_restore $*" >> "$STUB_LOG"
SH);

    File::put($dir.'/aws', <<<'SH'
#!/bin/sh
echo "aws $*" >> "$STUB_LOG"
case "$1 $2" in
    "s3 ls") [ -f "$STUB_LISTING" ] && cat "$STUB_LISTING" ;;
    "s3 cp") [ -n "${STUB_UPLOAD_FAILS:-}" ] && { echo "upload failed" >&2; exit 1; }
             case "$3" in s3://*) printf 'PGDMP stand-in' > "$4" ;; esac ;;
esac
exit 0
SH);

    foreach (['pg_dump', 'pg_restore', 'aws'] as $program) {
        chmod($dir.'/'.$program, 0755);
    }

    return $dir;
}

/** Runs a script of docker/backup with the stand-ins, and gives back the result and the lines that the stand-ins logged. */
function backupRun(string $script, array $env = [], array $without = [], array $arguments = [], array $listing = []): array
{
    $dir = backupStandIns();
    File::put($dir.'/listing.txt', $listing ? implode("\n", $listing)."\n" : '');
    $log = $dir.'/calls.log';
    File::put($log, '');

    $variables = array_merge(BACKUP_VARIABLES, $env, ['STUB_LOG' => $log, 'STUB_LISTING' => $dir.'/listing.txt', 'PATH' => $dir.':/usr/local/bin:/usr/bin:/bin', 'TMPDIR' => $dir]);

    foreach ($without as $name) {
        $variables[$name] = false;
    }

    $result = Process::path(base_path())->env($variables)->run(array_merge(['sh', base_path('docker/backup/'.$script)], $arguments));
    $calls = array_values(array_filter(explode("\n", File::get($log))));
    $leftovers = array_values(array_diff(scandir($dir), ['.', '..', 'pg_dump', 'pg_restore', 'aws', 'listing.txt', 'calls.log']));

    File::deleteDirectory($dir);

    return [$result, $calls, $leftovers];
}

function backupCalls(array $calls, string $program): array
{
    return array_values(array_filter($calls, fn ($call) => str_starts_with($call, $program.' ')));
}

describe('the backup script', function () {
    it('exists', function () {
        expect(deployFile('docker/backup/backup.sh'))->not->toBe('')
            ->and(deployLines('docker/backup/backup.sh')[0] ?? '')->toBe('set -eu');
    });

    it('dumps the database in the custom format, which pg_restore can read back and which is already compressed', function () {
        [$result, $calls] = backupRun('backup.sh');
        $dump = backupCalls($calls, 'pg_dump');

        expect($result->exitCode())->toBe(0)
            ->and($dump)->toHaveCount(1)
            ->and($dump[0])->toMatch('/--format[= ]custom|-Fc/')
            ->and($dump[0])->toMatch('/--file[= ]|-f /');
    });

    it('never puts the password on the command line, where any process can read it', function () {
        [, $calls] = backupRun('backup.sh');

        expect(implode("\n", $calls))->not->toContain('not-a-real-password')
            ->and(implode("\n", $calls))->not->toContain('key-secret')
            ->and(deployFile('docker/backup/backup.sh'))->not->toMatch('/--password|\s-W\b/');
    });

    it('puts the dump in the bucket of the backups, in its own folder, with the date and the hour in the name', function () {
        [$result, $calls] = backupRun('backup.sh');
        $uploads = backupCalls($calls, 'aws s3 cp');

        expect($result->exitCode())->toBe(0)
            ->and($uploads)->toHaveCount(1)
            ->and($uploads[0])->toMatch('~s3://lupaway-backups/postgres/lupaway-\d{8}T\d{6}Z\.dump$~');
    });

    it('talks to the endpoint of the bucket, which is not Amazon', function () {
        [, $calls] = backupRun('backup.sh');

        expect(implode("\n", backupCalls($calls, 'aws')))->not->toContain('--endpoint-url')
            ->and(deployFile('docker/backup/backup.sh'))->not->toContain('amazonaws');
    });

    it('stops without uploading anything when the dump fails, and says so with an error', function () {
        [$result, $calls] = backupRun('backup.sh', ['STUB_DUMP_FAILS' => '1']);

        expect($result->exitCode())->not->toBe(0)
            ->and(backupCalls($calls, 'aws s3 cp'))->toBe([])
            ->and(backupCalls($calls, 'aws s3 rm'))->toBe([]);
    });

    it('does not upload an empty dump as if it were a copy', function () {
        [$result, $calls] = backupRun('backup.sh', ['STUB_DUMP_EMPTY' => '1']);

        expect($result->exitCode())->not->toBe(0)
            ->and(backupCalls($calls, 'aws s3 cp'))->toBe([])
            ->and($result->errorOutput())->not->toBe('');
    });

    it('does not delete any old copy when the upload failed', function () {
        [$result, $calls] = backupRun('backup.sh', ['STUB_UPLOAD_FAILS' => '1', 'BACKUP_KEEP' => '1'], listing: [
            '2026-12-10 06:00:01     100 lupaway-20261210T060001Z.dump',
            '2026-12-11 06:00:01     100 lupaway-20261211T060001Z.dump',
        ]);

        expect($result->exitCode())->not->toBe(0)
            ->and(backupCalls($calls, 'aws s3 rm'))->toBe([]);
    });

    it('keeps the newest copies and deletes only the older ones, by name and one by one', function () {
        $listing = [];

        foreach (range(1, 5) as $day) {
            $listing[] = sprintf('2026-12-%02d 06:00:01     100 lupaway-202612%02dT060001Z.dump', $day, $day);
        }

        [$result, $calls] = backupRun('backup.sh', ['BACKUP_KEEP' => '3'], listing: array_reverse($listing));
        $deleted = backupCalls($calls, 'aws s3 rm');

        // Three are kept in all, and the one that was just uploaded counts among them: only the three oldest of the five go.
        expect($result->exitCode())->toBe(0)
            ->and($deleted)->toHaveCount(3)
            ->and($deleted[0])->toContain('s3://lupaway-backups/postgres/lupaway-20261201T060001Z.dump')
            ->and(implode("\n", $deleted))->toContain('lupaway-20261202T060001Z.dump')
            ->and(implode("\n", $deleted))->toContain('lupaway-20261203T060001Z.dump')
            ->and(implode("\n", $deleted))->not->toContain('lupaway-20261204T060001Z.dump')
            ->and(implode("\n", $deleted))->not->toContain('lupaway-20261205T060001Z.dump')
            ->and(implode("\n", $deleted))->not->toContain('--recursive');
    });

    it('deletes nothing when there are no more copies than it keeps', function () {
        [, $calls] = backupRun('backup.sh', listing: ['2026-12-01 06:00:01     100 lupaway-20261201T060001Z.dump']);

        expect(backupCalls($calls, 'aws s3 rm'))->toBe([]);
    });

    it('does not touch what is in the folder and is not a copy of its own', function () {
        [, $calls] = backupRun('backup.sh', ['BACKUP_KEEP' => '1'], listing: [
            '2026-12-01 06:00:01     100 notes.txt',
            '2026-12-02 06:00:01     100 lupaway-20261202T060001Z.dump',
        ]);

        expect(implode("\n", backupCalls($calls, 'aws s3 rm')))->not->toContain('notes.txt');
    });

    it('refuses a number of copies to keep that is not a number, so a typo cannot delete them all', function (string $keep) {
        [$result, $calls] = backupRun('backup.sh', ['BACKUP_KEEP' => $keep]);

        expect($result->exitCode())->not->toBe(0)
            ->and(backupCalls($calls, 'aws s3 rm'))->toBe([]);
    })->with(['0', '-1', 'all', '']);

    it('leaves no copy of the dump on the disk when it ends', function () {
        [, , $leftovers] = backupRun('backup.sh');

        expect($leftovers)->toBe([]);
    });

    it('refuses to start without what it needs, and names what is missing', function (string $name) {
        [$result, $calls] = backupRun('backup.sh', without: [$name]);

        expect($result->exitCode())->not->toBe(0)
            ->and($result->errorOutput())->toContain($name)
            ->and($calls)->toBe([]);
    })->with(['PGHOST', 'PGUSER', 'PGPASSWORD', 'PGDATABASE', 'BACKUP_BUCKET', 'AWS_ENDPOINT_URL', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY']);

    it('does not take the bucket of the photos for the bucket of the backups', function () {
        [$result, $calls] = backupRun('backup.sh', ['BACKUP_BUCKET' => 'lupaway-photos-0jyhtfqxu'], ['AWS_BUCKET'], listing: []);
        $script = deployFile('docker/backup/backup.sh');

        expect($script)->not->toContain('AWS_BUCKET')
            ->and($result->exitCode())->toBe(0);
    });
});

describe('the restore script', function () {
    $target = 'postgresql://lupa:secret@localhost:5432/rehearsal';

    it('exists', function () {
        expect(deployFile('docker/backup/restore.sh'))->not->toBe('')
            ->and(deployLines('docker/backup/restore.sh')[0] ?? '')->toBe('set -eu');
    });

    it('downloads the copy that was named and restores it into the database that was named, and nowhere else', function () use ($target) {
        [$result, $calls] = backupRun('restore.sh', ['RESTORE_DATABASE_URL' => $target], arguments: ['lupaway-20261210T060001Z.dump']);
        $download = backupCalls($calls, 'aws s3 cp');
        $restore = backupCalls($calls, 'pg_restore');

        expect($result->exitCode())->toBe(0)
            ->and($download)->toHaveCount(1)
            ->and($download[0])->toContain('s3://lupaway-backups/postgres/lupaway-20261210T060001Z.dump')
            ->and($restore)->toHaveCount(1)
            ->and($restore[0])->toContain($target)
            ->and($restore[0])->toMatch('/--clean/')
            ->and($restore[0])->toMatch('/--if-exists/')
            ->and($restore[0])->toMatch('/--no-owner/');
    });

    it('does not restore without a database to restore into, so it never falls back on the one in use', function () {
        [$result, $calls] = backupRun('restore.sh', arguments: ['lupaway-20261210T060001Z.dump']);

        expect($result->exitCode())->not->toBe(0)
            ->and($result->errorOutput())->toContain('RESTORE_DATABASE_URL')
            ->and(backupCalls($calls, 'pg_restore'))->toBe([])
            ->and(deployFile('docker/backup/restore.sh'))->not->toMatch('/\$\{?(PGHOST|PGDATABASE)\b/');
    });

    it('does not restore without the name of a copy', function () use ($target) {
        [$result, $calls] = backupRun('restore.sh', ['RESTORE_DATABASE_URL' => $target]);

        expect($result->exitCode())->not->toBe(0)
            ->and(backupCalls($calls, 'pg_restore'))->toBe([]);
    });

    it('accepts only the name of a copy, not a path that reaches elsewhere in the bucket', function (string $name) use ($target) {
        [$result, $calls] = backupRun('restore.sh', ['RESTORE_DATABASE_URL' => $target], arguments: [$name]);

        expect($result->exitCode())->not->toBe(0)
            ->and(backupCalls($calls, 'aws'))->toBe([])
            ->and(backupCalls($calls, 'pg_restore'))->toBe([]);
    })->with(['../photos/a.jpg', 'postgres/lupaway-20261210T060001Z.dump', 'lupaway-20261210T060001Z.dump; rm -rf /', 'notes.txt', '/etc/passwd']);

    it('leaves no copy of the dump on the disk when it ends', function () use ($target) {
        [, , $leftovers] = backupRun('restore.sh', ['RESTORE_DATABASE_URL' => $target], arguments: ['lupaway-20261210T060001Z.dump']);

        expect($leftovers)->toBe([]);
    });
});

describe('the image of the job', function () {
    it('exists, with the Postgres of the server: a pg_dump older than the server refuses to dump it', function () {
        expect(deployFile('docker/backup/Dockerfile'))->toMatch('/^FROM\s+postgres:18(\.\d+)?-alpine\b/m');
    });

    it('brings the client of S3 and the two scripts', function () {
        $dockerfile = deployFile('docker/backup/Dockerfile');

        expect($dockerfile)->toContain('aws-cli')
            ->and($dockerfile)->toContain('docker/backup/backup.sh')
            ->and($dockerfile)->toContain('docker/backup/restore.sh');
    });

    it('does not run as the superuser, and does not carry a key or a password', function () {
        $dockerfile = deployFile('docker/backup/Dockerfile');
        $users = array_values(preg_grep('/^USER\s/i', deployLines('docker/backup/Dockerfile')));

        expect($users)->not->toBe([])
            ->and(strtolower(end($users)))->not->toMatch('/^user\s+(root|0)\b/')
            ->and($dockerfile)->not->toMatch('/\b(PGPASSWORD|AWS_SECRET_ACCESS_KEY|AWS_ACCESS_KEY_ID)\s*=/');
    });

    it('runs the backup when it starts, not a server that never ends', function () {
        $last = collect(deployLines('docker/backup/Dockerfile'))->filter(fn ($line) => preg_match('/^(CMD|ENTRYPOINT)\b/i', $line))->last();

        expect($last)->toContain('backup.sh');
    });
});

describe('the configuration of the job in Railway', function () {
    // The settings are in the service, not in a file of the repository: see the configuration of Railway in ImageTest.
    it('is told in the page of Railway: the image of the backup, the schedule once a day and no restart', function (string $text) {
        expect(deployFile('docs/railway.md'))->toContain($text);
    })->with(['docker/backup/Dockerfile', 'RAILWAY_DOCKERFILE_PATH', 'cron', '0 7 * * *']);

    it('does not send to a file that does not exist, in the page or in the image', function () {
        expect(deployFile('docs/railway.md'))->not->toContain('railway.backup.json')
            ->and(deployFile('docker/backup/Dockerfile'))->not->toContain('railway.backup.json');
    });

    it('is told that the job does not repeat when it fails', function () {
        expect(deployFile('docs/railway.md'))->toMatch('/restart[^\n]*never|never[^\n]*restart/i');
    });
});

describe('the pages that tell how to use it', function () {
    it('lists, in the page of Railway, what the job needs and how to restore a copy', function (string $text) {
        expect(deployFile('docs/railway.md'))->toContain($text);
    })->with(['BACKUP_BUCKET', 'BACKUP_KEEP', 'restore.sh', 'RESTORE_DATABASE_URL', 'AWS_ENDPOINT_URL']);

    it('says that a copy that was never restored is not known to work, and that it is rehearsed', function () {
        expect(deployFile('docs/railway.md'))->toMatch('/rehears/i');
    });

    it('builds the image of the backup in the continuous integration, like the one of the application', function () {
        expect(deployFile('.github/workflows/ci.yml'))->toContain('docker/backup/Dockerfile');
    });
});
