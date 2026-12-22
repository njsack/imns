#!/bin/sh
set -eu
cd "$(dirname "$0")"
[ "$(id -u)" = 0 ] || { echo "Run this with sudo."; exit 1; }
umask 077
mkdir -p secrets uploads backups
for s in db_password db_root_password app_key; do
  [ -s "secrets/$s" ] || openssl rand -hex 32 > "secrets/$s"
done
chown -R root:root secrets site
chmod 700 secrets backups; chmod 444 secrets/*
find site -type d -exec chmod 755 {} +; find site -type f -exec chmod 644 {} +
chown 82:82 uploads; chmod 755 uploads
echo "Ready. Next: docker compose up -d --build"
