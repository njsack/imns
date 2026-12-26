# Running IMNS in Docker

You need a Linux machine with [Docker](https://docs.docker.com/engine/install/) and its Compose plugin. For a public blog you also need a domain.

## Install

In the folder you downloaded:

```bash
sudo ./setup.sh
```

It asks how people will reach the blog, makes the passwords, starts everything and prints a link. Open the link to name the blog and make your account. The link holds a setup code, so nobody else can run the installer in the meantime.

| Your answer | What you get |
|---|---|
| My own domain | Everything, including a web server (Caddy) that gets and renews the HTTPS certificate. Point the domain at the server and open ports 80 and 443 first. |
| Through a web server I already run | PHP and the database only. Continue with "Behind your own web server". |
| Only on this machine | A trial at http://localhost:8080 that nobody else can reach. |

Changed your mind? Run it again and pick "Change the address". Your content stays.

Use **sudo** for every compose command here: the `secrets` folder is readable by root only.

## What runs

| Part | Job | Reachable from |
|---|---|---|
| `web` (Caddy) | Serves styles and images, sends the rest to PHP. Not there if you use your own web server. | the internet |
| `php` | The blog | the web server only, on the `proxy-imns` network |
| `db` (MariaDB 11.4) | The content | PHP only, on a network with no way out |

Your content is in the database and `uploads`. Your passwords are in `secrets`, and your settings from setup in `.env` and `site/config.php`. An update never touches these.

## Behind your own web server

Setup created a Docker network called `proxy-imns`. Your web server's container needs that network and two read-only folders. In its compose file:

```yaml
services:
  caddy:
    networks:
      - proxy-imns
    volumes:
      - /path/to/imns/site/public:/srv/imns/public:ro
      - /path/to/imns/uploads:/srv/imns/public/uploads:ro

networks:
  proxy-imns:
    external: true
```

For Caddy, start from `deploy/Caddyfile.example`. For another web server, copy what it does:

- Serve `/assets/` and `/uploads/` as files. From `/uploads/`, serve only images.
- Send every other request to `imns-php:9000` as FastCGI, with `/srv/imns/public/index.php` as the script.
- Refuse any address with a part that starts with a dot.
- Remove every `Remote-*` header a visitor sends.
- Allow requests of up to 12 MB.

Attach nothing else to `proxy-imns`: whatever is on it can talk to PHP directly.

## An extra login in front of the control panel

IMNS has its own login with two-factor. If you run Authelia or something like it, you can put `/admin` behind it as well; `deploy/Caddyfile.example` shows how. You then log in twice, unless you turn on external login.

### Log in with Authelia only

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

**Locked out?** Add `'auth' => 'internal',` to the list in `site/config.php`. The IMNS login is back within seconds.

## Backups

Setup offers to make one every night. By hand:

```bash
sudo ./backup.sh
```

To turn on nightly backups later, run this in the IMNS folder:

```bash
sed "s~@DIR@~$PWD~" systemd/imns-backup.service | sudo tee /etc/systemd/system/imns-backup.service >/dev/null
sudo cp systemd/imns-backup.timer /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now imns-backup.timer
```

Each file in `backups` holds the database, uploads and secrets, so it is as sensitive as the server itself. Copy them to another machine, encrypted. The newest 14 are kept, so files you offer for download take up to 14 times their size here.

**Restore** on a fresh install, before opening the site: unpack the backup, put `uploads` and `secrets` in place *before the first start*, run `sudo ./setup.sh`, then:

```bash
sudo docker compose exec -T db sh -c 'MYSQL_PWD="$(cat /run/secrets/db_password)" mariadb -u imns imns' < imns.sql
```

Try a restore once, before you need it.

## Updates

IMNS never updates itself. When there is a new release:

1. Back up: `sudo ./backup.sh`
2. Get the new files into the same folder. If you used git, that is `sudo git pull`. Otherwise unpack the new release over the old one. Neither touches your content, passwords or settings.
3. Run `sudo ./setup.sh` and pick 1. Database changes run by themselves.

To pick up security fixes for PHP, MariaDB and Caddy, do this monthly:

```bash
sudo docker compose build --pull --no-cache php && sudo docker compose pull --ignore-buildable && sudo docker compose up -d
```

## Everyday commands

```bash
sudo docker compose logs -f php
sudo docker compose exec php php /srv/imns/bin/reset-password.php yourusername
sudo docker compose exec php php /srv/imns/bin/disable-2fa.php yourusername
```

## Troubleshooting

- **The browser warns about the certificate:** the domain does not lead to this server yet, or ports 80 and 443 are closed. `sudo docker compose logs web` says which.
- **Lost the setup code:** it is in `site/config.php`, and `sudo ./setup.sh` prints it again until you have made your account.
- **Every comment shows the same address:** visitors' addresses are being rewritten before Caddy sees them. Check for rootless Docker, or for a proxy or tunnel in front.
- **502 from Caddy:** Caddy is not on `proxy-imns`, or PHP is not healthy yet (`sudo docker compose ps`).
- **404 on styles and images, with your own Caddy:** its two IMNS volumes are missing or point to the wrong folder. Check with `docker exec caddy ls /srv/imns/public`.
- **Large downloads stop after a minute:** the PHP image is older than version 2.1. Run `sudo docker compose up -d --build`.
- **Email** is off until you set it up under Site options > Email. PHP here has no mail program and does not need one: IMNS talks to mail servers itself. Internal sending only works if your connection allows outgoing port 25.
- **Failed IMNS logins** are logged by PHP as `IMNS: failed login from <ip>` (`sudo docker compose logs php`).
