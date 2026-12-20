# Deploying BUSina on Railway

BUSina runs on [Railway](https://railway.com) as two services in one project: the **app** (built from this
GitHub repo) and a **MySQL** database. Railway builds Laravel apps with Railpack, which runs `composer install`,
`npm run build` and the Laravel caches automatically.

## 1. Create the project

1. Sign in at railway.com with GitHub and click **New Project → Deploy from GitHub repo → jzranil/BUSina**.
2. In the same project click **+ Create → Database → MySQL**.
3. Open the app service → **Settings → Networking → Generate Domain**. Copy the address
   (for example `busina-production.up.railway.app`). Only the app needs a public domain; leave MySQL private.

## 2. App variables

Open the app service → **Variables → Raw Editor**, paste the block below and fill in the values marked `<...>`.
`${{MySQL.…}}` are references to the MySQL service; if you renamed that service, use its name instead of `MySQL`.

```
APP_NAME=BUSina
APP_ENV=production
APP_DEBUG=false
APP_KEY=<run "php artisan key:generate --show" on your computer and paste the result>
APP_URL=https://<your generated domain>
APP_TIMEZONE=Asia/Manila

DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
LOG_CHANNEL=stderr
LOG_LEVEL=info

# Migrations run in the pre-deploy step below instead of at container start
RAILPACK_SKIP_MIGRATIONS=true
# First deploy: load the demo accounts and trips (only happens while the database has no users)
SEED_DEMO_DATA=true

MAIL_MAILER=log
MAIL_FROM_ADDRESS=<your email>
MAIL_FROM_NAME=BUSina
```

**About email:** Railway blocks outgoing SMTP (Gmail on port 587) on the Trial and Hobby plans, so the Gmail
settings that work on your computer will not work there. Keep `MAIL_MAILER=log` (emails appear in the deploy
logs) unless the project is on Railway Pro, or switch to an email service with an HTTPS API.

## 3. Deploy settings

App service → **Settings → Deploy**:

- **Pre-deploy Command:** `sh ./railway/init-app.sh`
  (runs `php artisan migrate --force`, and on the first deploy loads the demo data).
  If it fails, Railway keeps the previous version online.
- **Healthcheck Path:** `/up`

Then click **Deploy** (or push to `main`; Railway redeploys on every push).

## 4. After the first deploy

1. Open the domain and log in with a demo account from README.md (for example `admin@busina.test` / `admin1234`).
2. Change `SEED_DEMO_DATA` to `false` (optional; the seed already skips itself once users exist).
3. Seeded trips start from the day of the first deploy. Before the demo, add upcoming trips in **Portal → Schedules**,
   or reset the data: in the MySQL service delete its data (Data tab) and redeploy with `SEED_DEMO_DATA=true`.

## Troubleshooting

| Problem | Fix |
|---|---|
| Page has no styling | Check the build log ran `npm run build`. Assets are built during deploy, not committed. |
| "419 Page Expired" or login loops | `APP_URL` must be the exact `https://` domain, and `SESSION_SECURE_COOKIE=true`. |
| 500 error | Look at **Deployments → View logs** (logs go to stderr). A missing `APP_KEY` is the most common cause. |
| Pre-deploy failed | The log shows the failing migration; the old version stays live until it is fixed. |
| Database connection refused | The `DB_*` references must point at the MySQL service name used in your project. |
