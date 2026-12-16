#!/bin/sh
# Restores a copy of the bucket of the backups into the database that RESTORE_DATABASE_URL names. Never into the one in use
# unless it is named on purpose: there is no default. Rehearse it on an empty database first.
#
#   RESTORE_DATABASE_URL=postgresql://user:password@host:5432/name sh restore.sh lupaway-20261210T060001Z.dump
set -eu

name="${1:-}"

# Only the name of a copy, so nothing else in the bucket can be reached.
case "$name" in
    lupaway-[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]T[0-9][0-9][0-9][0-9][0-9][0-9]Z.dump) ;;
    *)
        echo "Give the name of a copy, such as lupaway-20261210T060001Z.dump." >&2
        exit 1
        ;;
esac

for variable in RESTORE_DATABASE_URL BACKUP_BUCKET AWS_ENDPOINT_URL AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY; do
    eval "value=\${$variable:-}"

    if [ -z "$value" ]; then
        echo "$variable is not set." >&2
        exit 1
    fi
done

workdir=$(mktemp -d)
trap 'rm -rf "$workdir"' EXIT

aws s3 cp "s3://$BACKUP_BUCKET/postgres/$name" "$workdir/$name"

# --clean --if-exists replaces what is in the database, so the target must be the one that was meant.
pg_restore --clean --if-exists --no-owner --no-privileges --dbname "$RESTORE_DATABASE_URL" "$workdir/$name"

echo "Copy $name restored."
