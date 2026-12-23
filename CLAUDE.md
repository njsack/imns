# IMNS

A personal blog about code and Linux administration that looks like an early-2000s bulletin board. Plain PHP 8.3 and MariaDB, no Composer, no build step. Live at https://imns.dev.

## Layout

- `site/` is the application. `site/public/` is the only web root; `site/public/index.php` receives every request.
- `site/app/boot.php` sets headers and routes to `public.php` (readers) or `admin.php` (control panel).
- `site/app/`: `lib.php` helpers, `views.php` page frame and built-in boxes, `content.php` HTML clean-up and BB codes, `widgets.php` sidebar, `history.php` versions and redirects, `login.php` staying logged in and external login, `mail.php` sending (internal or SMTP), provider settings, the email queue and every message, `headers.php` header artwork (moved by `headers.css`), `images.php` removes hidden details from uploads, `sessions.php` visitor sessions in the database, `twofactor.php`, `captcha.php`, `settings.php` option definitions, `migrate.php` database changes, `install.php` and `seed.php` first run.
- `site/public/assets/`: `style.css` (colors are variables at the top), `admin.css`, `widgets.css`, `headers.css`, `snow.js`, `site.js`, `admin.js`, `editor.js`. `hljs/` and `qrcode.js` are third party: do not edit.
- `compose.yaml`, `php/`, `setup.sh`, `backup.sh`, `systemd/`, `deploy/` run it in Docker. See `docs/docker.md`.

## Run it locally

```bash
docker compose -f compose.dev.yaml up -d
cp site/config.sample.php site/config.php   # db_host 127.0.0.1, db_port 3307, db_pass devpassword, any long app_key
cd site && PHP_CLI_SERVER_WORKERS=4 php -S localhost:8080 -t public public/index.php
```

Open http://localhost:8080 and create an account. `'debug' => true` shows errors in the browser. `'github_api' => 'http://127.0.0.1:...'` points the GitHub widget at a stand-in. Needs pdo_mysql, mbstring, dom, fileinfo, openssl, gd and intl.

There are no automated tests yet. Until there are, run `php -l` on changed files and try the change in a browser, logged in and logged out, at desktop width and at 375 px.

## Rules

- Escape all output with `e()`. Build links with `url()`, `post_url()` or `safe_link()`.
- Query only through `q()`, `row()`, `rows()`, `val()`, `insert()`, `update()` with placeholders. Sort columns and limits come from fixed lists or integer casts.
- Trust `proxy_user()` only under `/admin`, where the proxy checks the login. `boot.php` refuses addresses the proxy could read differently; keep that check.
- Every form includes `csrf_field()`; `boot.php` checks it on every POST.
- No inline scripts or `on...` attributes: the Content Security Policy blocks them. Only a Custom HTML widget in "full access" mode relaxes it, and never for a logged-in user.
- Readers' content is plain text plus BB codes and is escaped first. Post HTML goes through `clean_html()`.
- `live()` decides what readers may see. It leaves out pages unless told otherwise.
- The online list shows only made-up nicknames and crawler names from the `CRAWLERS` list in `views.php`, never anything a visitor sent.
- Dates are stored in UTC and shown with `fmt()`, `day()` or `when()`.
- The app cannot write to its own code in production. Only `public/uploads` is writable.
- PHP in production has no `exec`, `proc_open`, `putenv` or mail program, and `open_basedir` is on.
- Email goes through `mail_queue()`, never `mail()`. Write to readers only after they confirm, and always with a link to stop.
- Internal email connects to servers chosen by readers' addresses, so `mail_hosts()` drops every address that is not public; keep that check. `'mail_direct' => '127.0.0.1:2526'` in config.php sends to a stand-in for testing.
- Every uploaded image goes through `check_image()`, which strips location and other hidden details.
- Patterns that run on readers' text go through `swap()`, because `preg_*` returns null on input it gives up on.
- New option: add a line to `settings.php`. It gets a field, a default and storage.
- Database change: raise `DB_VERSION` and add a step to `migrate.php` that is safe to run twice. `schema.sql` stays as of 1.0.
- Raise `IMNS_VERSION` in `lib.php` for each release and tag it `vX.Y.Z`.

## Style

- Interface text is plain and short, in sentence case, and says what to do next.
- The control panel menu is the `$menu` list in `cp()`: groups are the tabs, and each group lists its pages at the side. Keep groups to about seven pages so they fit on one screen.
- New screens reuse `box()`, `form()`, `field()` and the classes `.cat`, `.head`, `.a1`, `.a2`, `.btn`.
- Everything has to work in light, dark and every color scheme. Use the CSS variables.

## Known issues

- `admin.php` is large and many lines are very long.

## Direction

1. Automated tests: login and two-factor, comments and moderation, uploads, redirects, offline mode, widgets.
2. Namespaces, one class per file, PSR-4 and PSR-12, separate templates.
3. Classes for posts, comments, users, polls and settings. Small helpers stay functions.
4. Plugin hooks, with a control panel page to turn plugins on and off. Plugins are installed by copying a folder to the server, never uploaded.

Docker and Caddy settings should not need to change for any of this.

## Deploy

The server checks `main` every minute and puts it live by itself, so **anything pushed or merged to `main` is in production about a minute later**. Work on a branch and open a pull request. Merge only when the change has been tried.

A deploy covers `site/app`, `site/bin`, `site/public/assets` and `site/public/index.php`. Changes to `compose.yaml`, `php/` or the shell scripts have to be copied to the server by hand. See `docs/deploy.md`.
