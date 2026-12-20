# Deploying BUSina on InfinityFree

InfinityFree is free PHP + MySQL hosting with no terminal, so the site is uploaded ready to run:
packages installed, styles built, and the database imported from a SQL file.

## 1. Build the upload package (on your computer)

From the project folder, with XAMPP MySQL running:

```bash
npm run build
rm -rf deploy && mkdir -p deploy/htdocs
git ls-files -z | xargs -0 cp --parents -t deploy/htdocs
cp -r public/build deploy/htdocs/public/ && cp -r vendor deploy/htdocs/
cd deploy/htdocs && composer install --no-dev --optimize-autoloader && cd ../..
```

Then add two files to `deploy/htdocs`:

- **`.htaccess`** that sends every request to `public/` (so `.env`, `vendor/` and the app code are never served):
  ```apache
  <IfModule mod_rewrite.c>
      RewriteEngine On

      # Always use https://
      RewriteCond %{HTTPS} off
      RewriteCond %{HTTP:X-Forwarded-Proto} !https
      RewriteRule ^(.*)$ https://%{HTTP_HOST}/$1 [R=301,L]

      RewriteRule ^(.*)$ public/$1 [L]
  </IfModule>
  <FilesMatch "^\.env">
      Require all denied
  </FilesMatch>
  Options -Indexes
  ```
- **`.env`** based on `.env.example` with `APP_ENV=production`, `APP_DEBUG=false`, a new `APP_KEY`
  (`php artisan key:generate --show`), `QUEUE_CONNECTION=sync`, and the InfinityFree database details (step 3).

The database file comes from a separate local database, so your own data is never touched:

```bash
mysql -u root -e "CREATE DATABASE busina_deploy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
DB_DATABASE=busina_deploy php artisan migrate --seed --force
mysqldump -u root --single-transaction --no-tablespaces --skip-comments busina_deploy > deploy/busina.sql
```

`deploy/` is git-ignored because its `.env` holds real secrets.

## 2. Create the InfinityFree site

1. Sign up at https://www.infinityfree.com and create a hosting account with a free subdomain
   (for example `busina.infinityfreeapp.com`). New subdomains can take a while to start working.
2. In the control panel set **PHP version 8.2 or newer** if it is not already.

## 3. Database

1. Control panel → **MySQL Databases** → create a database (for example `busina`).
2. Note the **MySQL host** (like `sqlXXX.infinityfree.com`, not `localhost`), the **database name**,
   the **username**, and the **password** (shown under the account's details).
3. Open **phpMyAdmin** for that database → **Import** → choose `deploy/busina.sql` → **Go**.
4. Put those four values in `deploy/htdocs/.env` (`DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`)
   and set `APP_URL` to the site address.

## 4. Upload

Upload **everything inside** `deploy/htdocs` (including the hidden `.env` and `.htaccess`) into the site's
`htdocs` folder, replacing the default `index2.html`. Use FileZilla with the FTP details from the control panel
(about 8,600 files, so it takes a while), or upload the zip in the online File Manager and extract it there.

## 5. HTTPS

Free InfinityFree subdomains (like `*.infinityfree.me`) already have a shared SSL certificate, so there is
nothing to request: `https://` works as soon as the site does. The `.htaccess` above sends every `http://` visit
to `https://`, and links, forms and assets follow the address the visitor is on.

Setting `APP_URL` in `.env` to `https://...` is optional; it only matters for links built outside a web request.
On a custom domain, request a certificate under **Free SSL Certificates** first, and keep `http://` until it is active.

## Demo accounts

| Role | Email | Password |
| --- | --- | --- |
| Admin | admin@busina.test | admin1234 |
| Employee | employee@busina.test | employee1234 |
| Customer | customer@busina.test | customer1234 |
| Customer | maria@busina.test | customer1234 |

The seeded trips run for about a week from the day the SQL file was made. Add more in the portal
(**Schedules → New trip**) before a demo if needed.

## Email

`MAIL_MAILER=log` writes emails to `storage/logs` instead of sending them. For real emails use Brevo's API
(works over HTTPS, free for 300 emails a day):

1. Activate a free account at https://www.brevo.com and verify a sender under **Senders**.
2. **SMTP & API → API keys → Generate a new API key** (it starts with `xkeysib-`, shown once).
3. In `.env` set `MAIL_MAILER=brevo`, `BREVO_API_KEY=<the key>` and `MAIL_FROM_ADDRESS=<the verified sender>`,
   then upload `.env` again. If an email fails, `storage/logs/laravel.log` shows Brevo's reason.

**Use a personal address (like Gmail) as the sender, not a school or company one.** Many school and company
domains (for example `ust.edu.ph`) have a strict DMARC policy, so email "from" them sent through Brevo's servers
is quarantined and never arrives, even though Brevo accepts it and the log shows no error. The Brevo account
itself can still be signed in with any address; only the verified sender in `MAIL_FROM_ADDRESS` matters.
A new sender is only usable after you enter the code Brevo emails to it, and the first emails may land in Spam.

## Troubleshooting

| Problem | Fix |
| --- | --- |
| "500 Server Error" | Check `storage/logs/laravel.log` in the File Manager. Usually a wrong `DB_` value in `.env`. |
| Page has no styles | `APP_URL` is `https://` but SSL is not active yet. Set it to `http://` until it is. |
| "Unsupported cipher or incorrect key length" | `APP_KEY` must be the full `base64:...` value. |
| "This site requires Javascript" | InfinityFree's visitor check; normal browsers pass it automatically. |
| Table not found | The SQL file was not imported into the database named in `.env`. |
