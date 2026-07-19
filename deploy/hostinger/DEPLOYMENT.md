# Hostinger Git deployment

Use this workflow when you want a normal Git deployment: push to GitHub, then
Hostinger deploys the complete repository automatically. The root `.htaccess`
routes website traffic to `public/` and blocks the private application folders.

## Deploy the complete repository

1. Commit and push this complete project to GitHub. Do **not** commit `.env`.
2. In Hostinger hPanel, open **Websites → Manage → Git** and add the repository
   and production branch. Leave **Install Path** empty so Hostinger deploys it
   to `public_html`.
3. Enable Auto Deployment and add Hostinger's generated webhook URL to the
   GitHub repository's webhooks. Each push to the selected branch will then
   deploy automatically.
4. In Hostinger File Manager, create `public_html/.env` by copying
   `.env.example` and filling in production database and SES credentials. This
   file is ignored by Git and remains private on the server.
5. Create the MySQL database and user, then import `database/schema.sql` with
   phpMyAdmin.

Hostinger requires the selected installation directory to be empty on the
first deploy. The project must be deployed at the root of `public_html`, not
inside an extra subfolder.

The Git deployment layout is:

```text
public_html/
├── .env                 # production secrets, not committed
├── .htaccess            # sends requests to public/ and protects private code
├── app/                 # blocked from browser access
├── bin/                 # blocked from browser access
├── database/            # blocked from browser access
├── storage/             # blocked from browser access
├── vendor/              # blocked from browser access
└── public/              # website PHP files, CSS, JavaScript, images
```

## Server setup

1. Ensure `storage/` is writable by the PHP user.
2. Select PHP 8.1+ and enable `pdo_mysql`, `mbstring`, `openssl`, `curl`, and
   `fileinfo` in Hostinger PHP Configuration.
3. Visit `https://your-domain.com/login.php`, register the first account, then
   create an administrator with the private CLI command if required.

## Cron job

Create a **Custom** cron job every minute. Replace the account and domain
parts with your own path:

```sh
/usr/bin/php /home/u12345678/domains/your-domain.com/public_html/bin/send-campaigns.php >/dev/null 2>&1
```

Use Hostinger's PHP binary path if it differs. Do not run a second worker cron
at the same time.

## Optional manual upload

If you ever need manual upload instead of Git, run
`deploy/hostinger/prepare-upload.ps1`. It creates a separate private app folder
and public web folder; this is not needed for Git deployment.
