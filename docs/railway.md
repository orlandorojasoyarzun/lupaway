# Running LupaWay on Railway

The image (`Dockerfile`) is the same everywhere. What changes is the environment that Railway gives it. This page lists
that environment, so a new deploy does not depend on what somebody remembers.

## What the image already brings

`APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=stderr`, `PLACES_PHOTOS_DISK=s3`, `SESSION_SECURE_COOKIE=true` and
`TRUSTED_PROXIES=*`. Do not set them again in Railway.

## What Railway must be given

Write each value in the variables of the service of the application. Secrets are never written in the repository, and
never in a chat: the key is made on the machine and goes straight to Railway.

| Variable | Value |
| --- | --- |
| `APP_KEY` | `php artisan key:generate --show`, pasted in Railway. The container refuses to start without it |
| `APP_URL` | The public address, with `https://`. The container refuses to start with another scheme |
| `APP_NAME` | `LupaWay`, the name of the tab and of the emails |
| `APP_LOCALE` | `es` (and `APP_FALLBACK_LOCALE` is `en`) |
| `LEGAL_CONTROLLER_NAME` | Who answers for the data of the people, as the privacy policy and the terms show it (a person or a company). Without it they say "LupaWay" |
| `LEGAL_EMAIL` | Where the people write about their data. Optional, `contacto@lupaway.net` by default |
| `DB_CONNECTION` | `pgsql` |
| `DB_HOST` | `${{Postgres.PGHOST}}` |
| `DB_PORT` | `${{Postgres.PGPORT}}` |
| `DB_DATABASE` | `${{Postgres.PGDATABASE}}` |
| `DB_USERNAME` | `${{Postgres.PGUSER}}` |
| `DB_PASSWORD` | `${{Postgres.PGPASSWORD}}` |
| `AWS_ACCESS_KEY_ID` | The key of the bucket (`railway bucket credentials`) |
| `AWS_SECRET_ACCESS_KEY` | The secret of the bucket |
| `AWS_DEFAULT_REGION` | `auto` |
| `AWS_BUCKET` | The name that the bucket shows, which is not the one the project gave it |
| `AWS_ENDPOINT` | The endpoint that the bucket shows |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `false` |
| `MAIL_MAILER` | `resend` |
| `RESEND_API_KEY` | The key made in resend.com, pasted straight in Railway and never in a chat or in a file |
| `MAIL_FROM_ADDRESS` | `contacto@lupaway.net`, an address of the domain that Resend verified |
| `MAIL_FROM_NAME` | `LupaWay` |

The database is linked by reference (`${{...}}`) and not copied, so a password that Railway changes still works.

## What each service is given in Railway itself

There is **no** `railway.json` or `railway.toml` in the repository, on purpose: when a file of that name is in the root,
Railway builds every service of the repository with it, and the backup job would build the image of the application.
These settings are written in the service, in the dashboard (or with `railway api`), and not in a file:

| Setting | Service of the application | Service of the backup |
| --- | --- | --- |
| Image to build | `Dockerfile` (the default) | `docker/backup/Dockerfile`, with the variable `RAILWAY_DOCKERFILE_PATH` |
| Healthcheck path (healthcheck) | `/up`, with a timeout of 180 seconds to give the app time to migrate | none |
| Restart policy (restart) | on failure, 5 times at most | never |
| Schedule (cron) | none | `0 7 * * *` (once a day, in UTC) |

After a change of the settings, look at the build log of the next deploy and check that it builds the image it should.
The service of the backup shows the image of the application when it is wrong, and the run ends with `APP_KEY is not set`.

## After the first deploy

1. Check `/up` and the home page.
2. Make the first administrator, in the shell of the service: `php artisan lupaway:create-admin`.
3. Make a backup of the database on a schedule, and keep it out of the service itself (for example in the bucket). A copy
   that lives next to the data is lost with it.
4. Check the mail (see the next section) before opening the registration to other people: register with an address of
   your own and see that the email to verify it arrives, and then the welcome.

## The mail

The emails go out through Resend (`MAIL_MAILER=resend`), from `contacto@lupaway.net`: the one to verify the address, the
one of a new password and the welcome, which goes once, when the address is verified. The mail that comes **in** to
`contacto@` is not Resend's: it is forwarded to a personal inbox by ImprovMX (free), so "Enable receiving" stays off in
Resend, because it would ask for a second MX record in the root of the domain.

The records of the domain, in the DNS zone of DonDominio (the host is written without `.lupaway.net`):

| Type | Host | What for |
| --- | --- | --- |
| MX | (the root), priorities 10 and 20 | `mx1.improvmx.com` and `mx2.improvmx.com`, from ImprovMX: the mail that comes in |
| TXT | (the root) | `v=spf1 include:spf.improvmx.com ~all`, the only SPF of the root |
| TXT | `resend._domainkey` | DKIM, the value that Resend shows |
| CNAME | `rsend` | The value that Resend shows (SPF and bounces) |
| CNAME | `send` | The value that Resend shows (SPF and bounces) |
| TXT | `_dmarc` | `v=DMARC1; p=none;` |

The values of Resend are copied with its button and not typed. If a send fails, look first at the logs of Resend, and at
the state of the domain there: it must say Verified.

## The backup of the database

A second service of the same project, a job that runs once a day (see the settings above), dumps the
database with `pg_dump`, uploads the dump to a bucket that is **not** the one of the photos, and keeps the newest copies.
A bucket of its own means that keys of the application that leak cannot delete the copies.

Make the service from this repository, with `RAILWAY_DOCKERFILE_PATH=docker/backup/Dockerfile` and the settings above, in
the same region as the database. Its variables:

| Variable | Value |
| --- | --- |
| `PGHOST`, `PGPORT`, `PGUSER`, `PGPASSWORD`, `PGDATABASE` | `${{Postgres.PGHOST}}` and the others of the same name |
| `BACKUP_BUCKET` | The name that the bucket of the backups shows |
| `AWS_ENDPOINT_URL` | The endpoint that the bucket shows |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | The keys of the bucket of the backups |
| `AWS_DEFAULT_REGION` | `auto` |
| `BACKUP_KEEP` | How many copies to keep. Optional, 14 by default. Only a number above zero is accepted |

A job that fails shows as a failed run in Railway and is not repeated: its restart policy is never, until the next day. Look at it from time to time.

### Restoring

`docker/backup/restore.sh` takes the name of a copy, downloads it and restores it into the database named by
`RESTORE_DATABASE_URL`. There is no default: it never restores into the database in use unless it is named on purpose.

```
RESTORE_DATABASE_URL=postgresql://user:password@host:5432/name sh docker/backup/restore.sh lupaway-20261210T060001Z.dump
```

A copy that was never restored is not known to work. Rehearse it: restore the newest copy into an empty database that is
not the one in use, and open the application against it, before the day it is needed.
