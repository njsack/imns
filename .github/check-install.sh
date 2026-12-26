#!/bin/sh
# Finishes the installer of a blog that setup.sh just started on localhost, then
# checks that the pages answer.
# For a new test copy only. Run from the folder with setup.sh:
# sudo .github/check-install.sh
set -eu
B=http://localhost:8080; J=$(mktemp); O=$(mktemp); trap 'rm -f "$J" "$O"' EXIT
code=$(sed -n "s/.*'setup_code' => '\([^']*\)'.*/\1/p" site/config.php)
get() { curl -sS -L -b "$J" -c "$J" -o "$O" -w '%{http_code}' "$@"; }
want() { # name, status, text on the page, curl arguments
  n=$1 s=$2 t=$3; shift 3; r=$(get "$@")
  if [ "$r" = "$s" ] && grep -q "$t" "$O"; then
    echo "ok    $n"
  else
    echo "FAIL  $n: got $r"
    head -c 600 "$O"
    exit 1
  fi
}
token() { sed -n 's/.*name="csrf" value="\([^"]*\)".*/\1/p' "$O" | head -1; }
want "installer is locked" 200 'name="setup_code"' "$B/"
want "setup code opens it" 200 'name="username"' "$B/?setup=$code"
want "install" 200 'Dashboard' --data-urlencode "csrf=$(token)" \
  -d "site_name=Test board&tagline=Test&timezone=UTC&sample=1" \
  -d "username=tester&email=tester@example.com" \
  -d "pass=a-long-test-password&pass2=a-long-test-password" \
  --data-urlencode "site_url=$B" "$B/"
want "control panel" 200 'smtp_provider' "$B/admin/settings/email"
want "spam filter page" 200 'Try a comment' "$B/admin/settings/spam"
want "files page" 200 'Add a file' "$B/admin/files"
rm -f "$J"
want "front page" 200 'Test board' "$B/"
want "menu bar links" 200 '<a href="/posts">All posts</a>' "$B/"
want "post" 200 'id="comments"' \
  "$B/post/replacing-a-cron-job-with-a-systemd-timer"
want "feed" 200 '<rss' "$B/feed.xml"
want "style sheet" 200 '#notice' "$B/assets/style.css"
want "control panel needs a login" 200 'type="password"' "$B/admin"
want "missing page" 404 'Test board' "$B/no-such-page"
if docker compose logs php 2>&1 |
  grep -E 'PHP (Warning|Fatal|Deprecated|Notice)|IMNS: [A-Z]'; then
  echo "FAIL  errors in the PHP log"
  exit 1
fi
echo "ok    no PHP errors"
