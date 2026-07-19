# Email Campaign (PHP + Amazon SES)

A queue-based bulk email starter. The browser imports contacts and queues a campaign; `bin/send-campaigns.php` sends small batches through SES so a 5,000-contact campaign does not time out.

## Setup

1. Copy `.env.example` to `.env` and set the MySQL and AWS SES values. `AWS_SES_FROM_EMAIL` must be verified in SES. Set `APP_URL` to the public URL users can open for the unsubscribe link. Use `http://localhost/public/` locally and `https://linkuss.co.in` after the domain points to this server. Set `SUPPORT_EMAIL=support@linkuss.co.in` for the public contact address.
2. Import `database/schema.sql` through phpMyAdmin or run it with MySQL.
3. Create an administrator: `php bin/create-user.php "Your Name" you@example.com a-long-password`
4. Open `http://localhost/EmailCampaign/public/` and sign in.
5. Create a campaign. Your CSV needs an `email` column; `name` is optional.

## Sending worker

Run this once per minute through Windows Task Scheduler (or cron):

`php C:\xampp\htdocs\EmailCampaign\bin\send-campaigns.php`

`SES_MAX_PER_RUN` and `SES_DELAY_US` control how many emails one run sends and its pacing. Set them within your approved SES sending rate. A SES API acceptance is recorded as `sent`; delivery, bounce, and complaint events require an SES configuration set/SNS webhook before they can be tracked.

## Hostinger

For Git-based deployment, push the whole repository to GitHub and let
Hostinger deploy it into `public_html`. The root `.htaccess` securely routes
traffic to `public/` and blocks access to `app/`, `bin/`, `database/`,
`storage/`, and `vendor/`. Follow
[`deploy/hostinger/DEPLOYMENT.md`](deploy/hostinger/DEPLOYMENT.md).

## Local Gmail test

Before SES is ready, you can test with Gmail SMTP. Set `MAIL_DRIVER=smtp` and fill `SMTP_USERNAME`, `SMTP_PASSWORD`, and `MAIL_FROM_EMAIL` in `.env`. Use a Google App Password, not your normal Gmail password. Import a CSV containing only your own test email address, queue the campaign, then run `php bin/send-campaigns.php` once. Switch `MAIL_DRIVER` back to `ses` before production sending.

### Optional 30-second gap on Hostinger

With `SES_MAX_PER_RUN=100`, copy `bin/send-campaigns-30s.sh.example` on Hostinger to `bin/send-campaigns-30s.sh` and replace the sample `/home/...` project path. Add it as a **Custom** cron job that runs every minute:

`/bin/sh /home/u12345678/domains/yourdomain.com/public_html/bin/send-campaigns-30s.sh`

That single cron invocation sends 100 messages, waits 30 seconds, then sends the next 100. This is optional and requires the hosting plan to allow a script to run for more than 30 seconds; check Cron Job output after enabling it. Do not create a second regular worker cron at the same time.

## Before sending production mail

Only import contacts who opted in. Move SES out of sandbox mode, verify your domain and configure SPF/DKIM/DMARC, keep the supplied unsubscribe link, and configure SES bounce/complaint events. Do not place AWS credentials in source control.
