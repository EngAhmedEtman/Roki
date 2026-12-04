# Roki deployment

Live site: https://roki.etviral.com

From a terminal, run:

```sh
ssh -p 65002 u783616692@62.72.37.49 'cd /home/u783616692/domains/etviral.com/etmanss/public/project/backendRoki && bash deploy.sh'
```

Enter the SSH password when prompted. No credentials belong in Git or in this command.

The script pulls `main` with `--ff-only`, installs locked Composer and npm dependencies, builds Vite assets with public read permissions, applies migrations, rebuilds Laravel caches, and checks `/up`, the homepage, and the compiled CSS/JavaScript URLs. It uses the existing Node installation under `~/.local/node/bin`. Production requires `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL=https://roki.etviral.com` in the server's `.env`.

Each deployment stores the previous revision, source archive, environment, public uploads and a consistent SQLite snapshot under `~/roki-backups/<timestamp>-<revision>/`. A lock prevents concurrent deployments. The script stops if there are tracked server changes or a diverged branch; it never resets them. A failure exits nonzero and takes the app out of maintenance mode. Inspect its log before retrying.

For recovery, enter maintenance mode, restore the recorded source revision and matching dependencies/assets, then restore `database.sqlite` and uploads from the same backup if migrations changed the schema. Preserve the database path from `.env`, rebuild caches and run `php artisan up`. Restoring a database discards writes since the snapshot; inspect the current data before doing so.

Contact settings and the logo are managed at `/admin/settings`. Design image migration retains original paths and creates media records for existing uploads.

The print editor lives at `/admin/print-studio`. Original print backgrounds and image layers are private files under `storage/app/private/print-studio`, included in `print-studio-assets.tar.gz` backups when present. Restore that archive alongside the matching SQLite snapshot. Never move print assets into the public uploads directory.

Customer orders live at `/admin/orders`. Original uploaded images and PDFs are stored under `storage/app/private/orders`; deployments also back them up as `order-files.tar.gz`. Restore that archive alongside the matching database. Public file links use opaque IDs and expose only files explicitly marked public; customer records, pricing, and revision history require an active administrator. Archived orders and attachments retain their originals and can be restored from the dashboard.
