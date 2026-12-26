#!/bin/sh
# Sets up IMNS in Docker, step by step. Run it again after an update: it keeps
# your answers, content and passwords.
# SPDX-License-Identifier: MIT, Copyright (c) 2026 njsack
set -eu
cd "$(dirname "$0")"
# Prints each argument on its own line
say() { printf '%s\n' "$@"; }
# Prints one message and stops
stop() { printf "\n%s\n" "$*" >&2; exit 1; }
# Asks something: question, default. The answer is in $REPLY_
ask() {
  printf '%s' "$1"
  [ -z "$2" ] || printf ' [%s]' "$2"
  printf ': '
  read -r REPLY_ || REPLY_=""
  [ -n "$REPLY_" ] || REPLY_=$2
}
# Asks yes or no: question, default y or n
yes_() {
  ask "$1 (y/n)" "$2"; case "$REPLY_" in [Yy]*) return 0 ;; *) return 1 ;; esac
}
[ "$(id -u)" = 0 ] || stop "Run this with sudo: sudo ./setup.sh"
command -v openssl >/dev/null ||
  stop "This needs openssl. On Debian or Ubuntu: sudo apt install openssl"
umask 077
MOVED=; NEW=1; [ ! -f site/config.php ] || NEW=
TALK=; [ ! -t 0 ] || TALK=1
if [ -n "$TALK" ]; then
  command -v docker >/dev/null || stop "Docker is not installed." \
    "See https://docs.docker.com/engine/install/ and then run this again."
  docker compose version >/dev/null 2>&1 ||
    stop "The Docker Compose plugin is missing." \
      "See https://docs.docker.com/compose/install/linux/" \
      "and then run this again."
  docker info >/dev/null 2>&1 || stop "Docker is installed but not running." \
    "Start it with: sudo systemctl start docker"
  if [ -n "$NEW" ] && [ ! -s secrets/db_password ] &&
    docker volume inspect imns_db >/dev/null 2>&1; then
    stop "The database of an earlier IMNS is still on this machine,
and this folder does not have its password.
To keep that blog, copy its secrets folder and site/config.php here
and run this again.
To start over and erase it for good:
  sudo docker compose -p imns down
  sudo docker volume rm imns_db"
  fi
fi

# ---- How people reach the blog ----
# Asks for a domain until it looks like one. Leaves it in $D
domain() {
  part='[a-z0-9]([a-z0-9-]*[a-z0-9])?'
  while :; do
    ask "Your domain, such as blog.example.com" ""
    D=$(printf '%s' "$REPLY_" | tr 'A-Z' 'a-z' |
      sed 's~^https*://~~; s~/.*$~~')
    if printf '%s' "$D" | grep -Eq "^($part\.)+[a-z][a-z0-9-]*[a-z0-9]$"; then
      return
    fi
    say "That does not look like a domain." \
      "Leave out https:// and anything after the name."
  done
}
# Asks how people reach the blog and writes the answer to .env, which also picks
# the compose files
reach() {
  say "" "How will people reach the blog?" "" \
    "  1) At my own domain. IMNS runs the web server and gets the HTTPS" \
    "     certificate by itself." \
    "     Pick this if nothing else on this machine uses ports 80 and 443." \
    "  2) Through a web server or proxy I already run in Docker, such as" \
    "     Caddy." \
    "  3) Only on this machine, to try it out." ""
  while :; do
    ask "1, 2 or 3" "1"
    case "$REPLY_" in 1|2|3) break ;; esac
  done
  WAY=$REPLY_
  case $WAY in
  1)
    if command -v ss >/dev/null &&
      ! docker compose ps -q web 2>/dev/null | grep -q . &&
      ss -ltnH 2>/dev/null | awk '{print $4}' | grep -Eq ':(80|443)$'; then
      say "" "Something on this machine already uses port 80 or 443," \
        "so the built-in web server cannot start."
      yes_ "Go back and pick another way?" y && { reach; return; }
    fi
    domain; WWW=
    getent hosts "$D" >/dev/null 2>&1 ||
      say "" "Note: $D does not lead anywhere yet." \
        "Point its DNS A record at this server, and open ports 80 and 443," \
        "or the certificate cannot be made."
    case $D in
    www.*) ;;
    *)
      yes_ "Send www.$D there too? It needs its own DNS record." n &&
        WWW=www.$D ;;
    esac
    {
      echo 'COMPOSE_FILE=compose.yaml:compose.web.yaml'
      printf 'IMNS_HOSTS="%s"\n' "$D${WWW:+, $WWW}"
      printf 'IMNS_WWW=%s\n' "${WWW:-www.invalid}"
      printf 'IMNS_URL=https://%s\n' "$D"
    } > .env ;;
  2)
    domain
    printf 'COMPOSE_FILE=compose.yaml\nIMNS_URL=https://%s\n' "$D" > .env ;;
  3)
    {
      echo 'COMPOSE_FILE=compose.yaml:compose.local.yaml'
      echo 'IMNS_HOSTS="http://localhost:8080"'
      echo 'IMNS_URL=http://localhost:8080'
    } > .env ;;
  esac
}
# The address of the blog, from .env
url() { [ ! -f .env ] || sed -n 's/^IMNS_URL=//p' .env; }

if [ -n "$TALK" ]; then
  if [ -n "$NEW" ]; then
    say "" "This sets up IMNS. It asks a few questions and takes a few minutes."
    reach
  else
    AT=$(url)
    say "" "IMNS is already set up here${AT:+, at $AT}."
    say "" "  1) Start or update it with the files in this folder" \
      "  2) Change the address or how people reach it" \
      "  3) Only repair file permissions" ""
    while :; do
      ask "1, 2 or 3" "1"
      case "$REPLY_" in
      1) break ;;
      2)
        docker compose down --remove-orphans
        reach
        MOVED=1
        break ;;
      3)
        TALK=
        break ;;
      esac
    done
  fi
fi

# ---- Passwords, folders and permissions ----
mkdir -p secrets uploads backups
for s in db_password db_root_password app_key; do
  [ -s "secrets/$s" ] || openssl rand -hex 32 > "secrets/$s"
done
# The code keeps strangers out of the installer until you have made your account
if [ -n "$NEW" ]; then
  code=$(openssl rand -hex 8 | tr 'a-f' 'A-F' | sed 's/..../&-/g; s/-$//')
  sed "s/'debug' => false,/'debug' => false, 'setup_code' => '$code',/" \
    deploy/config.docker.php > site/config.php.new
  mv site/config.php.new site/config.php
fi
chown -R root:root secrets site
chmod 700 secrets backups; chmod 444 secrets/*
find site -type d -exec chmod 755 {} +
find site -type f -exec chmod 644 {} +
chown 82:82 uploads; chmod 755 uploads
[ ! -f .env ] || chmod 644 .env
if [ -z "$TALK" ]; then
  say "Ready. Next: sudo docker compose up -d --build"
  exit 0
fi

# ---- Start ----
docker network inspect proxy-imns >/dev/null 2>&1 ||
  docker network create proxy-imns >/dev/null
say "" "Building and starting. The first time takes a few minutes."
docker compose up -d --build --wait --wait-timeout 300 ||
  stop "It did not start. This shows why: sudo docker compose logs --tail 50"
[ -n "$NEW" ] || docker compose restart php >/dev/null

UNITS=/etc/systemd/system
if [ -n "$NEW" ] && [ "$WAY" != 3 ] && command -v systemctl >/dev/null &&
  [ -d "$UNITS" ]; then
  say ""
  if yes_ "Back up the blog every night into the backups folder here?" y; then
    sed "s~@DIR@~$PWD~" systemd/imns-backup.service \
      > "$UNITS/imns-backup.service"
    cp systemd/imns-backup.timer "$UNITS/"
    chmod 644 "$UNITS"/imns-backup.*
    systemctl daemon-reload && systemctl enable --now imns-backup.timer ||
      say "The nightly backup could not be turned on. See docs/docker.md."
  fi
fi

U=$(url)
C=$(sed -n "s/.*'setup_code' => '\([^']*\)'.*/\1/p" site/config.php)
say "" "IMNS is running."
if [ -n "$NEW" ] && [ "$WAY" = 2 ]; then
  say "" "Now connect your web server to it:" \
    "see \"Behind your own web server\" in docs/docker.md."
fi
# Is there an account already?
has_account() {
  docker compose exec -T php php -r 'require "/srv/imns/app/lib.php";
    exit(val("SELECT COUNT(*) FROM users") ? 0 : 1);' >/dev/null 2>&1
}
if [ -n "$C" ] && ! has_account; then
  say "" "Open this link to name the blog and make your account:" "" \
    "  $U/?setup=$C" "" \
    "Your setup code is $C. Without it nobody can run the installer."
elif [ -n "$U" ]; then
  say "$U"
fi
if [ -n "$MOVED" ]; then
  say "" "One more thing: in the control panel, change Site address" \
    "under Site options > General to $U."
fi
