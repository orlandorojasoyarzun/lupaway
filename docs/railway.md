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
| `MAIL_MAILER` | `log` until there is a mail provider (nobody receives the emails of verification and of a new password) |

The database is linked by reference (`${{...}}`) and not copied, so a password that Railway changes still works.

## After the first deploy

1. Check `/up` and the home page.
2. Make the first administrator, in the shell of the service: `php artisan lupaway:create-admin`.
3. Make a backup of the database on a schedule, and keep it out of the service itself (for example in the bucket). A copy
   that lives next to the data is lost with it.
4. Choose a mail provider, set its variables and `MAIL_MAILER`, and publish its SPF and DKIM records before opening the
   registration to other people.
