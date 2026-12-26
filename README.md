# IMNS

**A self-hosted blog that looks like an early-2000s bulletin board.**<br>
Post headers, folder icons and "Most users ever online" on the outside. Two-factor login, scheduled posts and automatic HTTPS on the inside.

[![Checks](https://github.com/njsack/imns/actions/workflows/checks.yml/badge.svg?branch=main)](https://github.com/njsack/imns/actions/workflows/checks.yml)
[![imns.dev](https://img.shields.io/website?url=https%3A%2F%2Fimns.dev&label=imns.dev&up_message=online&down_message=offline)](https://imns.dev)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![MariaDB 11.4](https://img.shields.io/badge/MariaDB-11.4-003545?logo=mariadb&logoColor=white)
[![Docker ready](https://img.shields.io/badge/Docker-ready-2496ED?logo=docker&logoColor=white)](docs/docker.md)
[![License: MIT](https://img.shields.io/badge/license-MIT-green)](LICENSE)

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/home-dark.webp">
  <img src="docs/images/home-light.webp" alt="The front page of an IMNS blog: a post laid out like a forum thread, with highlighted code and a sidebar">
</picture>

See it live at [imns.dev](https://imns.dev), or [try it on your own machine](#quick-start).

## Features

**The look**
- Ten color schemes, each in light and dark: Classic blue, Graphite, Phosphor green, Burgundy, GitHub, Nord, Solarized, Gruvbox, Catppuccin and Everforest
- Eight animated headers, or your own banner
- Five menu bar styles, which can stay in view while scrolling
- A "What's going on?" box that names guests ("Sleepy Daemon") and lists visiting crawlers
- A notice bar, and snow, because it was that kind of web
- Works on phones, and stands still for readers who ask for less movement

**Writing**
- Visual editor with highlighted code blocks, notes, warnings, spoilers and your own BB codes
- Drafts, scheduled posts, pages, categories and tags
- Page templates: a list of tools and downloads with reviews, ratings and live GitHub details, or an archive readers can filter by date
- Earlier versions of every post, and redirects when an address changes
- Polls, search, a calendar, an RSS feed and a sitemap

**Readers**
- Comments with quotes, BB codes and a preview. No account needed
- A spam filter that shows its reasons and learns from what you approve and mark as spam, with StopForumSpam and Akismet as options
- Approval, blocked words, limits and a choice of captchas, including ones that call no outside service
- Email when someone replies, only after the reader confirms

**Running it**
- Guided setup in Docker, with automatic HTTPS and nightly backups
- Two-factor login with recovery codes, or your own login proxy such as Authelia
- Location and other hidden details are removed from uploaded photos
- Email through a provider, with settings filled in for the common ones, or sent by IMNS itself
- Files for readers, up to 100 MB each, with download counts and bandwidth
- Sidebar widgets, including your GitHub projects with stars and latest release
- No Composer, no npm, no build step

### Color schemes

![The front page in all ten color schemes, five light and five dark](docs/images/schemes.webp)

### Headers

![Four of the animated headers: a penguin at work, Git branches, a system monitor and falling commands](docs/images/headers.webp)

### Control panel

![The colors and header page in the control panel](docs/images/control-panel.webp)

## Quick start

On a Linux machine with [Docker](https://docs.docker.com/engine/install/), in the folder you downloaded:

```bash
sudo ./setup.sh
```

It asks how people will reach the blog, does the rest and prints a link to finish in your browser. Pick "Only on this machine" to just try it out. More in [docs/docker.md](docs/docker.md).

To work on the code, start with [CLAUDE.md](CLAUDE.md).

## Install without Docker

**Needs:** PHP 8.2 or newer (tested with 8.3) with pdo_mysql, mbstring, dom, fileinfo, openssl and gd (intl helps with accented titles). MySQL 8 or MariaDB 10.4+. nginx or Apache.

On Debian or Ubuntu, in the folder you downloaded:

```bash
sudo apt install nginx mariadb-server php-fpm php-mysql php-mbstring php-xml php-gd php-intl
sudo cp -r site /var/www/imns
sudo chown -R root:www-data /var/www/imns
sudo find /var/www/imns -type d -exec chmod 750 {} + && sudo find /var/www/imns -type f -exec chmod 640 {} +
sudo chown www-data: /var/www/imns/public/uploads && sudo chmod 755 /var/www/imns/public/uploads
```

Create the database. `sudo mariadb` opens the prompt for these lines:

```sql
CREATE DATABASE imns CHARACTER SET utf8mb4;
CREATE USER 'imns'@'localhost' IDENTIFIED BY 'a-long-password';
GRANT ALL ON imns.* TO 'imns'@'localhost';
```

1. Copy `server/nginx.conf` or `server/apache.conf` from `/var/www/imns` into your web server's settings, change the domain, and reload the web server. The web root must be the `public` folder, never the folder above it.
2. Turn on HTTPS.
3. Open the site and enter the database details. From then on the installer only answers to your browser, or to the setup code in `config.php`.
4. With the permissions above the web server can't write `config.php`, so the installer shows you the content. Save it as `/var/www/imns/config.php`, then: `sudo chown root:www-data config.php && sudo chmod 640 config.php`.

The control panel is at `/admin`.

### Uploads over 2 MB

PHP's default limit is 2 MB. In php.ini set `upload_max_filesize = 10M` and `post_max_size = 12M`, then restart php-fpm.

This is for images. Files under Content > Files are sent in pieces, so they can be larger. If php-fpm has a `request_terminate_timeout`, set it to `900s` so large downloads can finish on slow connections.

### Try it without a web server

You still need a database.

```bash
cd site && php -S localhost:8080 -t public public/index.php
```

## Writing

| In the editor | Result |
|---|---|
| Code button, or `[code=bash]...[/code]` | Highlighted code block with a Copy button |
| `[note]...[/note]`, `[warning]...[/warning]` | Boxes |
| `[spoiler=the output]...[/spoiler]` | Click to open |
| `[kbd]Ctrl+C[/kbd]`, `[path]/etc/fstab[/path]` | Key and file path styles |
| `[man=8]iptables[/man]` | Link to the manual page |
| `[poll=1]` | The poll with that number |
| More button | Front page stops here with a "Read the rest" link |

Add your own under Site options > BB codes. To add a highlight language, append its file from highlight.js 11.9.0 to `public/assets/hljs/highlight.min.js` and list it in `LANGS` in `app/content.php`.

## Sidebar widgets

Design > Sidebar turns boxes on and off, orders them and adds new ones. Scripts in a Custom HTML widget are blocked unless you choose otherwise:

- **Sealed-off frame** suits badges, embeds and most ads. The code cannot reach the blog or its cookies.
- **Full access** is for Google AdSense, which does not allow frames. Pages showing it use a nonce-based policy, and it never runs while you are logged in.

The GitHub widget calls api.github.com from the server, at most once an hour, and needs no key. GitHub allows 60 such calls an hour from one address; each refresh uses one per project plus one.

## Upkeep

- **Back up:** `mysqldump --single-transaction imns | gzip > imns.sql.gz`, plus `public/uploads` and `config.php`.
- **Lost your phone:** log in with a recovery code. No codes left either? `sudo -u www-data php bin/disable-2fa.php yourusername`
- **`app_key` in config.php** encrypts the two-factor secret. Keep it with your backups; if it changes, turn two-factor off with the command above and set it up again.
- **Two-factor codes rejected?** Check the server clock with `timedatectl`. Codes allow 30 seconds of drift.
- **Locked out:** `sudo -u www-data php bin/reset-password.php yourusername`
- **Errors** go to the PHP error log. Failed logins are logged there too, as `IMNS: failed login from <ip>`.
- **External login (Authelia and similar):** Control panel > Login options. The proxy must require a login for `/admin` and everything under it, send the username in the `Remote-User` header, and remove any `Remote-*` header a visitor sends. Locked out? Add `'auth' => 'internal',` to `config.php`.
- **Behind a proxy or Cloudflare:** set up nginx `real_ip` or Apache `mod_remoteip`. Otherwise every visitor shares one address, and comment and login limits hit everyone at once.
- **Email** can go out in two ways, set under Control panel > Email, which also has every notification option, a test button and a log. External sending uses a mail provider's SMTP server, with settings filled in for the common ones; the server must be allowed to connect out on port 587 or 465. Internal sending needs no provider: IMNS hands messages straight to the receiving mail servers. That needs outgoing port 25, an SPF record and reverse DNS, and messages are not signed with DKIM. The SMTP password is encrypted with `app_key`.

## Updating without Docker

With Docker, see [docs/docker.md](docs/docker.md#updates).

1. Back up the database first (see Upkeep).
2. Replace the `app`, `bin` and `public/assets` folders with the new ones. Keep `config.php` and `public/uploads`.
3. Set the owner and permissions again as in Install, then `sudo systemctl reload php8.3-fpm` (use your version).
4. Open the site once. Any database changes run by themselves.

The database user needs the `CREATE`, `ALTER`, `INDEX` and `REFERENCES` permissions for step 4. `GRANT ALL ON imns.*` covers them.

## Where things are

```
public/index.php    every request starts here
public/assets/      style.css (colors at the top), admin.css, scripts
app/public.php      reader pages, comments, votes, feed
app/admin.php       control panel
app/settings.php    every option; add a line here and it appears in the panel
app/content.php     HTML clean-up, BB codes, avatars
app/views.php       page frame, sidebar boxes, notice
app/headers.php     built-in header artwork
app/captcha.php     captcha types
app/spam.php        spam filter
app/history.php     versions of posts and pages, redirects
app/twofactor.php   two-factor login
app/login.php       staying logged in, external login
app/sessions.php    visitor sessions, kept in the database
app/images.php      takes hidden details out of uploaded images
app/mail.php        sending, provider settings, the email queue and every message sent
app/widgets.php     sidebar widgets
app/downloads.php   page templates, files and their statistics
app/migrate.php     database changes after 1.0
app/schema.sql      tables as of 1.0 (migrate.php adds the rest)
```

## License

IMNS is free to use, change and share under the [MIT License](LICENSE).

highlight.js is included under the BSD 3-Clause license (`public/assets/hljs/LICENSE`). qrcode-generator by Kazuhiko Arase is included under the MIT license (notice at the top of `public/assets/qrcode.js`).
