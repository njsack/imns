#!/bin/sh
set -eu
cd "$(dirname "$0")"; umask 077
t=$(mktemp -d); trap 'rm -rf "$t"' EXIT
docker compose exec -T db sh -c 'MYSQL_PWD="$(cat /run/secrets/db_password)" exec mariadb-dump --single-transaction --no-tablespaces -u imns imns' > "$t/imns.sql"
tail -n 3 "$t/imns.sql" | grep -q 'Dump completed' || { echo "The database dump did not finish." >&2; exit 1; }
mkdir -p backups
f="backups/imns-$(date +%Y%m%d-%H%M%S).tar.gz"
tar czf "$f.part" -C "$t" imns.sql -C "$PWD" uploads secrets && mv "$f.part" "$f"
ls -1t backups/imns-*.tar.gz | tail -n +15 | xargs -r rm --
echo "Saved $f"
