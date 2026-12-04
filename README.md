# Central Marketing Portal

A cPanel-ready starter application for manually consolidating contacts from multiple WHMCS brands into one MySQL database.

## Features
- Multi-brand registry
- CSV contact import
- WHMCS SQL backup parsing for `tblclients` INSERT statements
- Duplicate email merging with brand associations
- Contact list
- Campaign draft management
- cPanel database installer

## Requirements
- PHP 8.1+
- MySQL 5.7+ / MariaDB 10.4+
- PDO MySQL
- HTTPS strongly recommended

## cPanel installation
1. Create a MySQL database and user in cPanel; grant all privileges.
2. Upload repository contents into a domain/subdomain document root.
3. Open `https://your-domain/install.php` and enter database credentials.
4. Delete or rename `install.php` after successful installation.
5. Keep `storage/config.php` protected; the supplied .htaccess denies direct access to storage.
6. Use the app only behind HTTP authentication until login/roles are implemented.

## Import
1. Add a Brand.
2. CSV: use columns such as email, firstname, lastname, companyname, phonenumber, country, id.
3. SQL: export WHMCS `tblclients` with INSERT statements. The importer parses those rows; it never executes uploaded SQL.
4. Duplicate emails are merged, with a separate mapping to each imported Brand.

## Limitations — MVP
This repository is an early MVP. It does not yet include user authentication/roles, SMTP delivery, campaign queue, recipient segmentation, unsubscribe endpoint, bounce handling, or audit logs. Campaigns are saved as drafts only. Do not expose publicly or send marketing emails until authentication and compliant consent/unsubscribe workflows are implemented and tested. Only email contacts with a valid legal basis/permission should be marketed to.

Import SQL from a backup copy and test the parser against your WHMCS export before importing large datasets.

## Donation
Support ResellNom: https://resellnom.com/pay

## License
MIT.
