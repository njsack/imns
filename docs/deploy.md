# Deploy from GitHub

The server checks GitHub every minute and puts whatever is on `main` live. The server does the asking, so nothing new is exposed to the internet and GitHub holds no login for it.

## Set up, once, on the server

1. Make a read-only key and print it:

   ```bash
   sudo mkdir -p -m 700 /etc/imns-deploy
   sudo ssh-keygen -t ed25519 -N '' -C imns-server -f /etc/imns-deploy/key
   sudo cat /etc/imns-deploy/key.pub
   ```

2. On GitHub, open the repository's Settings > Deploy keys > Add deploy key. Paste the line and leave "Allow write access" off.

3. Clone and install:

   ```bash
   sudo mkdir -p -m 755 /var/lib/imns-deploy
   sudo env GIT_SSH_COMMAND='ssh -i /etc/imns-deploy/key -o IdentitiesOnly=yes' git clone git@github.com:njsack/imns.git /var/lib/imns-deploy/repo
   sudo /var/lib/imns-deploy/repo/deploy/install.sh
   ```

   If asked about GitHub's identity, the fingerprint must be `SHA256:+DiY3wvvV6TuJJhbpZisF/zLDA0zPMSvHdkr4UvCOqU`.

4. Deploy by hand the first time. It lists every difference and asks:

   ```bash
   sudo imns-deploy
   ```

5. Turn on automatic deploys:

   ```bash
   sudo imns-deploy --on
   ```

## What a deploy does

1. Checks every PHP file for syntax errors.
2. Backs up the database if this version changes it.
3. Swaps in `site/app`, `site/bin`, `site/public/assets` and `site/public/index.php`. Nobody is logged out and nothing restarts.
4. Loads the front page. If that fails, the old code goes back and that commit is not tried again.

It never touches uploads, `site/config.php`, `compose.yaml`, `php/` or the scripts beside them. It also stops if someone edited those files on the server, so nothing is lost silently.

## Commands

```bash
sudo imns-deploy --status   # what is live, and recent activity
sudo imns-deploy --back     # return to the previous deploy
sudo imns-deploy --off      # pause automatic deploys
sudo imns-deploy            # look at differences and deploy by hand
```

Going back does not undo a database change. The backup from step 2 is in `~/docker/imns/backups`.

A push cannot change the deploy tool itself. To update it, read the change, then run `sudo /var/lib/imns-deploy/repo/deploy/install.sh` again.
