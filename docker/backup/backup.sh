#!/bin/sh
# The copy of the database: dumps it, puts the dump in the bucket of the backups and keeps only the newest ones.
# The password of the database and the keys of the bucket come from the environment, never from the command line.
set -eu

for name in PGHOST PGUSER PGPASSWORD PGDATABASE BACKUP_BUCKET AWS_ENDPOINT_URL AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY; do
    eval "value=\${$name:-}"

    if [ -z "$value" ]; then
        echo "$name is not set. Set it in the variables of the service." >&2
        exit 1
    fi
done

# Only a number of copies above zero: a typo here must not be able to delete them all.
keep="${BACKUP_KEEP-14}"

case "$keep" in
    '' | 0 | *[!0-9]*)
        echo "BACKUP_KEEP must be a number above zero, and it is \"$keep\"." >&2
        exit 1
        ;;
esac

workdir=$(mktemp -d)
trap 'rm -rf "$workdir"' EXIT

name="lupaway-$(date -u +%Y%m%dT%H%M%SZ).dump"
file="$workdir/$name"
prefix="s3://$BACKUP_BUCKET/postgres/"

# The custom format is the one that pg_restore reads, and it is already compressed.
pg_dump --format=custom --no-owner --no-privileges --file="$file"

if [ ! -s "$file" ]; then
    echo "The dump is empty, so it is not uploaded as a copy." >&2
    exit 1
fi

# If the upload fails the script stops here, and no old copy is deleted.
aws s3 cp "$file" "$prefix$name"

# The old ones go only after the new one is safe. The new name is counted even if the listing does not show it yet.
{ aws s3 ls "$prefix" | awk '{print $4}' || true; echo "$name"; } \
    | grep -E '^lupaway-[0-9]{8}T[0-9]{6}Z\.dump$' \
    | sort -u \
    | awk -v keep="$keep" '{ copies[NR] = $0 } END { for (i = 1; i <= NR - keep; i++) print copies[i] }' > "$workdir/old"

while read -r old; do
    [ "$old" = "$name" ] && continue
    aws s3 rm "$prefix$old"
done < "$workdir/old"

echo "Copy $name uploaded; the newest $keep are kept."
