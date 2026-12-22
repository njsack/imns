#!/bin/bash
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd); D="${IMNS_DIR:-$HOME/docker/imns}"
[ "$(id -u)" != 0 ] || { echo "Run this as yourself, without sudo."; exit 1; }
[ "$HERE" != "$(cd "$D" && pwd)" ] || { echo "Keep this repository outside $D."; exit 1; }
[ -f "$D/site/app/boot.php" ] || { echo "No blog found in $D"; exit 1; }
sudo -v
ver() { sudo sed -n "s/^const IMNS_VERSION = '\(.*\)';/\1/p" "$1/app/lib.php"; }
now=$(ver "$D/site"); new=$(ver "$HERE/site")
echo "On the server: $now. In this repository: $new. Files that will change:"
changed=$( { for p in app bin public/assets public/index.php; do sudo diff -rq "$D/site/$p" "$HERE/site/$p" || true; done; } | sed "s#$D/site/##g; s#$HERE/site/##g")
[ -n "$changed" ] || { echo "  none"; exit 0; }
echo "$changed" | sed 's/^/  /'
if [ "${1:-}" != "--yes" ]; then read -rp "Deploy? [y/N] " a; [ "$a" = y ] || exit 1; fi
b="site-$now-$(date +%Y%m%d-%H%M%S).tar.gz"
sudo mkdir -p "$D/backups"; sudo tar czf "$D/backups/$b" -C "$D" --exclude=site/public/uploads site
sudo "$D/backup.sh"
sudo cp -r "$HERE/site/app" "$HERE/site/bin" "$D/site/"; sudo cp -r "$HERE/site/public/assets" "$HERE/site/public/index.php" "$D/site/public/"
sudo "$D/setup.sh" >/dev/null
(cd "$D" && sudo docker compose restart php)
echo "Deployed $new. Open the site once so the database can update itself."
echo "To go back: cd $D && sudo tar xzf backups/$b && sudo docker compose restart php"
