# IMNS

## How it fits in

| Part | Where | Reachable from |
|---|---|---|
| Caddy + Authelia | `~/docker/proxy` | the internet, at https://imns.dev |
| PHP-FPM 8.3 | `~/docker/imns` (built from `php/Dockerfile`) | Caddy only, on `proxy-imns` |
| MariaDB 11.4 | `~/docker/imns` | PHP only, on a network with no way out |

- Caddy serves `site/public` and `uploads` directly (read-only) and sends every other request to PHP.
- `/admin` (the control panel and its login form) also requires your Authelia login (password + passkey), on top of IMNS's own login and two-factor.
- No new ports are opened on the host.

Run compose commands for this stack with **sudo**: the `secrets` folder is readable by root only.

## Install

```bash
docker network create proxy-imns            # once; shared by Caddy and PHP
cd ~/docker/imns
sudo ./setup.sh                           # creates secrets, uploads, backups; sets permissions
sudo docker compose up -d --build
sudo docker compose ps                    # php and db should say "healthy" within a minute
```

Then, in `~/docker/proxy`:

1. Add the IMNS volumes and the `proxy-imns` network to Caddy (already in the updated `compose.yaml`).
2. Add the IMNS site block to the `Caddyfile` (`www.{$DOMAIN}` and `{$DOMAIN}`).
3. Add `imns.dev` to Authelia's admin rule in `authelia/config/configuration.yml`, then `docker restart authelia`.
4. Recreate Caddy so it picks up the new network and folders (your public sites blink for a few seconds):

   ```bash
   cd ~/docker/proxy
   docker compose up -d caddy
   docker exec caddy caddy validate --config /etc/caddy/Caddyfile
   ```

5. DNS: A records for `imns.dev` and `www.imns.dev` pointing to your server.

## First run (setup lock)

Until the IMNS admin account exists, anyone who reaches the site could run its installer. For a new install or an empty database, first put the **whole site** behind Authelia: in the `{$DOMAIN}` block of the Caddyfile, add `import authelia` as the first line inside `route {`, then reload Caddy.

1. Open https://imns.dev. You should get the Authelia login first. On a private window or another device, confirm that strangers get the login page too, never the installer.
2. Log in to Authelia, run the IMNS installer, create your account and turn on IMNS's two-factor login.
3. Remove that line again, then reload:

   ```bash
   docker exec caddy caddy reload --config /etc/caddy/Caddyfile
   ```

The blog is now public; `/admin` stays behind Authelia.

## Log in with Authelia only

By default you log in twice: to Authelia, then to IMNS. To skip the second one:

1. In the IMNS site block of your `Caddyfile`, add this as the first line inside `route {`, above `import authelia @panel`. Without it, visitors could send their own username.

   ```
   request_header -Remote*
   ```

2. Check it and reload Caddy:

   ```bash
   docker exec caddy caddy validate --config /etc/caddy/Caddyfile
   ```

   ```bash
   docker exec caddy caddy reload --config /etc/caddy/Caddyfile
   ```

3. In the control panel, open **Login options**, pick **External** and enter your Authelia username. IMNS only accepts it if Authelia is sending that same name.

Authelia is then the only lock on the control panel, and its own session times decide how often you log in. Your IMNS password and two-factor login stay saved for when you switch back.

**Locked out?** Add `'auth' => 'internal',` to the list in `~/docker/imns/site/config.php`. The IMNS login is back within seconds.

## Backups

```bash
cd ~/docker/imns
sudo ./backup.sh
sudo cp systemd/imns-backup.* /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now imns-backup.timer
```

Each file holds the database, uploads and secrets, so it is as sensitive as the server itself. Copy them to another machine, encrypted. The newest 14 are kept.

**Restore** on a fresh install, before opening the site: unpack the backup, put `uploads` and `secrets` in place *before the first start*, run `sudo ./setup.sh` and `sudo docker compose up -d --build`, then:

```bash
sudo docker compose exec -T db sh -c 'MYSQL_PWD="$(cat /run/secrets/db_password)" mariadb -u imns imns' < imns.sql
```

Try a restore once, before you need it.

## Updates

- **PHP and MariaDB security fixes, monthly:** `sudo docker compose build --pull --no-cache php && sudo docker compose pull db && sudo docker compose up -d`
- **New blog version:** back up, replace `site/app`, `site/bin` and `site/public/assets`, run `sudo ./setup.sh`, then `sudo docker compose restart php`. Keep `site/config.php`.
- Arcane will list this stack, but because `secrets` is root-only, update it from the terminal with the commands above.

## Everyday commands

```bash
cd ~/docker/imns
sudo docker compose logs -f php
sudo docker compose exec php php /srv/imns/bin/reset-password.php yourusername
sudo docker compose exec php php /srv/imns/bin/disable-2fa.php yourusername
```

## Troubleshooting

- **Every comment shows the same address:** visitors' addresses are being rewritten before Caddy sees them. Caddy is the edge here and Docker keeps real IPv4 addresses, so this should not happen; if it does, check for rootless Docker or a proxy/tunnel in front.
- **502 from Caddy:** Caddy is not on `proxy-imns`, or PHP is not healthy yet (`sudo docker compose ps`).
- **404 on styles and images:** Caddy's two IMNS volumes are missing or point to the wrong folder. Check with `docker exec caddy ls /srv/imns/public`.
- **Email** is off until you set it up under Site options > Email. PHP here has no mail program and does not need one: IMNS talks to mail servers itself. Internal sending only works if your connection allows outgoing port 25.
- **Failed IMNS logins** are logged by PHP as `IMNS: failed login from <ip>` (`sudo docker compose logs php`).
