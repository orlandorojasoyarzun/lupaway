# The job of the copy of the database. Railway runs it on a schedule (railway.backup.json): it dumps, uploads and ends.
# The Postgres is the one of the server: a pg_dump older than the server refuses to dump it.
FROM postgres:18-alpine

RUN apk add --no-cache aws-cli

# The bucket of Railway does not understand the extra checksums that the newest clients of S3 send unless they are asked for.
ENV AWS_REQUEST_CHECKSUM_CALCULATION=when_required AWS_RESPONSE_CHECKSUM_VALIDATION=when_required

COPY docker/backup/backup.sh docker/backup/restore.sh /backup/

# The password, the keys and the addresses come from the environment of Railway, not from here.
USER postgres

ENTRYPOINT []
CMD ["sh", "/backup/backup.sh"]
