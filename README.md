# Inventory
This is a full-featured web application built with Laravel, React, and Inertia.js for managing product inventory, customer billing, and sales reports. It is designed to help small to medium-sized businesses efficiently manage their inventory, generate invoices, and analyze performance.

## Deploy

On the server, in the project folder:

```bash
./deploy.sh
```

It puts the site in maintenance mode, pulls the latest code, installs PHP and npm packages only when their lock files changed, **backs up the database to `storage/backups/` before running any new migrations**, builds the frontend, clears caches, restarts queue workers and brings the site back up (also if a step fails).

It stops before doing anything if the server has uncommitted changes to tracked files.

Options: `./deploy.sh --no-down` skips maintenance mode. `./deploy.sh --help` shows the steps.

First time only: `chmod +x deploy.sh`. MySQL backups need `mysqldump` on the server. Delete old backups in `storage/backups/` from time to time.
