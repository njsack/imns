#!/bin/bash
set -euo pipefail
[ "$(id -u)" = 0 ] || { echo "Run this with sudo."; exit 1; }
HERE=$(cd "$(dirname "$0")" && pwd); C=/etc/imns-deploy
D="${1:-$(getent passwd "${SUDO_USER:-root}" | cut -d: -f6)/docker/imns}"
[ -f "$D/site/app/boot.php" ] || { echo "No blog found in $D. Give its folder: sudo $0 /path/to/imns"; exit 1; }
[ -f "$C/key" ] || { echo "Create the deploy key first, see docs/deploy.md."; exit 1; }
printf 'IMNS_DIR=%q\n' "$D" > "$C/config"
echo 'github.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl' > "$C/known_hosts"
install -m 755 "$HERE/imns-deploy" /usr/local/sbin/imns-deploy
install -m 644 "$HERE/systemd/imns-deploy.service" "$HERE/systemd/imns-deploy.timer" /etc/systemd/system/
systemctl daemon-reload
echo "Installed for $D. Next: sudo imns-deploy"
