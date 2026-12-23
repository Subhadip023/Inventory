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

First time only: `chmod +x deploy.sh`. MySQL backups need `mysqldump` on the server. Delete old backups in `storage/backups/` from time to time.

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
