# Inventory
This is a full-featured web application built with Laravel, React, and Inertia.js for managing product inventory, customer billing, and sales reports. It is designed to help small to medium-sized businesses efficiently manage their inventory, generate invoices, and analyze performance.

## Deploy

On the server, in the project folder:

```bash
./deploy.sh
```

It puts the site in maintenance mode, pulls the latest code, installs PHP packages when their lock file changed and JavaScript packages with Bun, **backs up the database to `storage/backups/` before running any new migrations**, builds the frontend, clears caches, restarts queue workers and brings the site back up (also if a step fails).

It stops before doing anything if the server has uncommitted changes to tracked files.

Options: `./deploy.sh --no-down` skips maintenance mode. `./deploy.sh --help` shows the steps.

First time only: `chmod +x deploy.sh`. MySQL backups need `mysqldump` on the server. Delete old backups in `storage/backups/` from time to time. They are on the same server: see "Daily backup" for copies kept elsewhere.

### Automatic deploy

`.github/workflows/deploy.yml` tests every push to `main` and then runs `deploy.sh` on the server over SSH. **Merging a pull request puts it live.** If a test fails, nothing is deployed. Until the secrets below are set, it only runs the tests.

On GitHub, open Settings > Environments, create `production`, limit its deployment branches to `main`, and add these environment secrets:

| Secret | Value |
| --- | --- |
| `DEPLOY_HOST` | The server's IP address (not the website name if that goes through Cloudflare) |
| `DEPLOY_USER` | The server user who runs `deploy.sh`, as shown by `whoami` |
| `DEPLOY_PORT` | Only if SSH is not on port 22 |
| `DEPLOY_SSH_KEY` | A private key that can log in as that user, with its BEGIN and END lines |

Never put the private key in the repository or a chat.

Safer: a key that can only deploy. On the server, in the project folder, run these, use `cat ~/github_deploy` as `DEPLOY_SSH_KEY`, then delete both key files:

```bash
ssh-keygen -t ed25519 -N "" -C github-deploy -f ~/github_deploy
```

```bash
printf '\n%s\n' "restrict,command=\"cd '$PWD' && bash -l ./deploy.sh >> storage/logs/deploy.log 2>&1\" $(cat ~/github_deploy.pub)" >> ~/.ssh/authorized_keys
```

Output goes to `storage/logs/deploy.log` on the server, not to GitHub, because this repository's logs are public. To stop automatic deploys, disable the workflow in the Actions tab.

## Daily backup

`backup.sh` saves the database and the uploaded files to Google Drive every night at 11:40 pm, Indian time. The dashboard warns the shop owner and the super admin when it has not worked for 36 hours, or was never set up.

On Drive, in **Inventory backups**: `daily/` holds the last 30 days, `monthly/` the first one of each month for good, and `files/` the uploaded files. `.env` is not in it: keep a copy of it somewhere safe yourself.

The files are not encrypted and hold customers' details, so use a Google account only you can open, with 2-Step Verification on.

### Set it up once

**1. Get your own Google key** (free). The one built into rclone stops working in 2026.

1. Sign in at <https://console.cloud.google.com> with the Google account that will hold the backups, and create a project.
2. Under **APIs & Services > Library**, find **Google Drive API** and press **Enable**.
3. Open **OAuth consent screen** and press **Get started**. Give any name and your email, and choose **External**.
4. Under **Audience**, press **Publish app**. If you leave it in "Testing", the connection ends after 7 days. If the button is grey, first fill in **Branding**: the site's address as home page, the site's address with `/privacy` as privacy policy, and your domain as authorised domain.
5. Under **Clients**, create a client of type **Desktop app**. Keep the client ID and client secret for step 3 below. Never put them in a chat or in this repository.

**2. On the server**, install the tools:

```bash
sudo apt install -y rclone cron
```

**3. From your own computer**, sign in to the server like this (change the user and address). It lets the Google page reach the server:

```bash
ssh -L localhost:53682:localhost:53682 user@server
```

Then, in the project folder:

```bash
./backup.sh --setup
```

Paste the client ID and secret, and open the link it shows in the browser on your own computer. If Google says the app is not verified, that is your own app: press **Advanced** and continue. The server can only reach the files it makes itself, not the rest of your Drive.

If you can't sign in with that `ssh` command, sign in as usual, run the setup, and open a second window on the server. There, `curl -s -o /dev/null -w '%{redirect_url}\n' 'THE_LINK'` prints the Google link to open. After you allow it, the browser says the site can't be reached: copy the whole address from the address bar and run `curl -s 'THE_ADDRESS'` in the second window.

### Test it

```bash
./backup.sh --check
```

It downloads the newest backup and checks that it is whole. Do this once a month. What the nightly run printed is in `storage/logs/backup.log`.

### Get the data back

Download the newest file from **Inventory backups > daily**, put it on the server, and load it into a **new, empty** database first (change the names):

```bash
gunzip -c inventory-2026-12-25-234000.sql.gz | mysql -u USER -p NEW_DATABASE
```

Look at the data, and only then set `DB_DATABASE` in `.env` to the new database. Copy `files/` into `storage/app/public`. Bills made after that backup are not in it.
