# Deploying to Dokploy

The repo includes a `Dockerfile` (PHP 8.4 + Apache) and a `docker-compose.yml` (app + MariaDB 11.8).
Dokploy builds the image from your Git repo, runs both containers, and puts your domain and HTTPS
in front of them.

## What happens on each start

1. Files in `site/assets` (uploads, cache, sessions, logs) live in a persistent volume. On the first start it is filled with the `site/assets` from the repo.
2. The container waits for the database.
3. **The database is empty only on the first deploy.** It then imports the dump in `docker/seed/`.
4. RockMigrations runs, so schema changes in `site/RockMigrations/` and module `RockMigrations/` folders are applied on every deploy.
5. Apache starts.

## 1. Prepare the repo (once)

Export your local database as the starting data:

```bash
ddev export-db -f docker/seed/seed.sql.gz
```

Commit it, together with the Docker files, and push to GitHub, GitLab, Gitea or Bitbucket.
**Keep the repo private:** the dump contains user accounts and password hashes.

> The seed is only used when the production database is empty. Later changes to it have no effect, so update production content through the admin or API.

## 2. Create the service in Dokploy

1. **Projects → (your project) → Create Service → Compose.**
2. **General** tab:
   - Provider: your Git provider (or plain Git), repository and branch.
   - Compose Path: `./docker-compose.yml`.
3. **Environment** tab, paste and fill in:

   ```env
   DB_NAME=processwire
   DB_USER=processwire
   DB_PASS=<strong random password>
   DB_ROOT_PASS=<another strong random password>

   # Copy these two from your local .env. They must match the environment the seed came from,
   # or nobody can log in.
   USER_AUTH_SALT=<from local .env>
   TABLE_SALT=<from local .env>

   # Your domain(s), comma-separated, without https://
   HTTP_HOSTS=api.example.com

   DEBUG=false
   TIMEZONE=Europe/Sofia
   ```

   Generate passwords with `openssl rand -hex 24`.

4. **Domains** tab → **Add Domain**:
   - Host: `api.example.com` (point its DNS A record to the server first)
   - Service Name: `app`
   - Container Port: `80`
   - HTTPS: on, Certificate: Let's Encrypt
5. Click **Deploy**. Follow it in **Deployments** (build) and **Logs → app** (startup).
   A good first start logs `Importing seed.sql.gz ... Import done.` and then the migrations.

Check it works:

- `https://api.example.com/api/auth/me/` returns `{"authenticated":false,...}`
- The admin is at the same path as locally (e.g. `https://api.example.com/admin/`)

## Updating

Push to the branch and click **Deploy**. To deploy on every push, enable **Autodeploy** in the
General tab (or add the webhook URL from the Deployments tab to your Git provider).

Uploads and the database are in volumes and stay as they are. Migrations run on each deploy.

## Backups

Both volumes hold data you can't rebuild: the database and `site/assets/files` (uploads).

- **Volumes:** Dokploy → service → **Volume Backups**: back up the `assets` and `db` volumes to an S3 destination on a schedule.
- **Manual database dump** on the server:
  ```bash
  docker exec <db-container> sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' | gzip > backup.sql.gz
  ```

## Email

Outgoing email is set in the admin: **Modules → Configure → WireMail Transport** (SMTP,
Amazon SES or Resend; see `site/modules/WireMailTransport/README.md`). The settings come
with the seed, so after the first deploy open that page on production, choose the service,
enter its credentials and press **Send test email**. The container has no local mail server:
with "Server mail" selected nothing is sent.

Don't save production credentials in your local database before exporting the seed: the seed
is committed to git.

## Environment variables

| Variable | Required | Notes |
|---|---|---|
| `DB_PASS`, `DB_ROOT_PASS` | yes | Used to create the database on the first start. Changing them later doesn't change the existing database's passwords. |
| `USER_AUTH_SALT`, `TABLE_SALT` | yes | Never change after the first deploy. |
| `HTTP_HOSTS` | yes | Every domain that serves the site. |
| `DB_NAME`, `DB_USER` | no | Default `processwire`. |
| `DEBUG` | no | Default `false`. Keep `false` in production. |
| `TIMEZONE`, `SESSION_NAME` | no | Same as in `.env.example`. |
| `RUN_MIGRATIONS` | no | Default `true`. Set to `false` to skip migrations on start. |

## Troubleshooting

- **Deploy fails with `required variable ... is missing`:** a required variable is not set in the Environment tab.
- **"Database is empty and no seed found":** `docker/seed/seed.sql.gz` is not in the pushed branch.
- **Login fails with correct password:** the salts don't match the environment the seed came from.
- **Wrong host / redirect issues:** add the domain to `HTTP_HOSTS` and redeploy.
- **Start over with a fresh database:** stop the service, delete the `db` volume (Advanced → Volumes), deploy again. This deletes all data.

## Other hosts

- **Coolify:** New Resource → Docker Compose (from your Git repo). Set the same variables. On the domain of the `app` service, use `https://api.example.com:80`.
- **Any Docker host:** put the variables in a `.env` file next to `docker-compose.yml`, add `ports: ["80:80"]` to `app` (or run a reverse proxy in front), and run `docker compose up -d --build`.
