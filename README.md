# Central Marketing Portal

cPanel-friendly PHP/MySQL application to manually consolidate multiple WHMCS brand contacts, manage consent, and send permission-based email campaigns through SMTP.

## Features
- Admin login with password hashing and session ID rotation
- Multi-brand contact database
- CSV import and WHMCS SQL `tblclients` INSERT parser (never executes uploaded SQL)
- Duplicate email merging and brand mapping
- Contacts default to `unknown` consent; only `subscribed` contacts enter campaign queues
- SMTP configuration (STARTTLS/SSL, AUTH LOGIN)
- Campaign drafts, recipient queue and CLI batch worker (50 recipients per run)
- Per-contact unsubscribe token and unsubscribe confirmation page
- cPanel installer and MySQL schema

## Requirements
PHP 8.1+, MySQL 5.7+/MariaDB 10.4+, PDO MySQL, OpenSSL, mbstring; HTTPS strongly recommended.

## Install on cPanel
1. Create a MySQL database and user; grant all privileges.
2. Upload/extract repository into a subdomain document root.
3. Visit `/install.php`; enter database details and create the first admin (password must be 12+ chars).
4. Delete `install.php` after installation.
5. Ensure `storage/` is not web-accessible (included .htaccess) and use HTTPS.
6. Login at `/index.php?p=login`.

## Import
Create a Brand first. CSV should include Email and preferably Firstname, Lastname, Companyname, Phonenumber, Country, ID. SQL import supports common WHMCS `INSERT INTO tblclients (...) VALUES (...)` dumps. SQL is parsed only; never upload or execute SQL scripts against this portal database. Test on a copy of your export.

Imported contacts are assigned `unknown` consent by default. Do not mark contacts subscribed unless you have a valid opt-in/legal basis. Respect unsubscribe and applicable anti-spam/privacy law.

## SMTP and sending
Set SMTP host, port, username, password, security (tls or ssl), From email and From name under SMTP. Start with a small test list.
Create a campaign draft and choose **Queue subscribed contacts**. Run the worker from cPanel Cron Jobs (CLI PHP path may vary):
```bash
/usr/local/bin/php /home/CPANEL_USER/public_html/worker.php --token=WORKER_TOKEN
```
Get the worker token from `storage/config.php` (secret field). Run once per minute until the campaign completes. Each run processes up to 50 recipients. Check SMTP provider limits and DNS authentication (SPF, DKIM, DMARC).

## Security and limitations
- This MVP has one admin account; no multi-user roles, password reset, 2FA, bounce webhooks, open/click tracking, campaign scheduling UI, or detailed audit log.
- SMTP password is stored in the portal database; restrict database access and backups.
- Keep the portal private behind HTTPS and strong credentials. Never use purchased/scraped lists. Only send to recipients who explicitly opted in.
- The SQL importer is a lightweight parser for standard WHMCS SQL dumps; validate your export format and run test imports before production.

## Donation
https://resellnom.com/pay

## License
MIT.
