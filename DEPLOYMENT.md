# cPanel Deployment Runbook

**Release branch:** `platform-admin-payments-security`  
**Current release status:** staging candidate; production rollout is gated on the checks below.

This runbook is for the HostMarketer SaaS branch. It does not deploy to your cPanel account automatically and it does not contain merchant credentials.

## 1. Release / merge order

The feature branch is based on `saas-foundation`, not directly on `main`.

1. Review and merge PR #1 (SaaS foundation) into `main`.
2. Then merge PR #2 (platform admin, payments and security) into `saas-foundation`, or retarget PR #2 to `main` after PR #1 has merged and resolve any conflicts.
3. Confirm the final target branch has a green PHP lint workflow.
4. Deploy the exact reviewed commit to staging. Do not deploy a moving branch head to production.

PR links:
- https://github.com/mahfuzreham/pay.resellnom.com/pull/1
- https://github.com/mahfuzreham/pay.resellnom.com/pull/2

## 2. cPanel preflight

Confirm the hosting account has:

- PHP 8.1 or newer (PHP 8.3 recommended), with PDO MySQL, OpenSSL, cURL and mbstring enabled.
- MySQL/MariaDB with InnoDB and JSON column support.
- Apache `.htaccess` support and `mod_rewrite`.
- A valid HTTPS certificate. If using Cloudflare, set SSL/TLS to **Full (strict)**, not Flexible.
- cPanel Terminal or SSH access for the migration and cron jobs.

Use a separate staging subdomain and a separate staging database. Do not use real customer mailing lists in staging.

## 3. Backup before every deployment

From cPanel, create a full account/file backup and a database export. Example commands (replace paths and database names):

```bash
cd /home/CPANEL_USER
tar -czf hostmarketer-files-before-release.tar.gz public_html
mysqldump --single-transaction -u DB_USER -p DB_NAME > hostmarketer-db-before-release.sql
```

Keep the backup outside the public web root and verify that the SQL dump is non-empty and can be imported into a temporary database.

**Critical:** preserve `storage/config.php`. Its `secret` is used to encrypt gateway and connector credentials. Replacing it with a newly generated secret can make saved encrypted credentials unreadable.

## 4. Upload / deploy

1. Put the site in maintenance mode at the hosting or proxy layer, or restrict staging to your IP.
2. Upload the reviewed release files to the application directory. Do not overwrite `storage/config.php` with a fresh installer file.
3. Keep `.htaccess` enabled. Confirm `storage/`, `database/`, `integrations/`, `vendor/`, `.git/` and `.github/` are not web-accessible.
4. Ensure `storage/` is writable by the PHP account but not world-writable. Keep `storage/config.php` readable only by the account/PHP process (normally mode 0600).
5. Remove or deny access to `install.php` after a fresh installation. Existing installations must not run the installer.
6. Confirm the document root points to the intended application directory and HTTPS works before opening the site.

## 5. Database migration

Only after the backup and file upload, run this once from cPanel Terminal:

```bash
/usr/local/bin/php /home/CPANEL_USER/public_html/saas-migrate.php --confirm
```

Use the actual PHP binary and absolute path shown by your hosting provider. The migration is CLI-only and designed to be additive/idempotent, but a backup and staging rehearsal are still mandatory.

Expected output includes:
- SaaS foundation migration completed.
- Legacy workspace tenant ID.
- Migration complete.

If it errors, stop. Do not repeatedly retry against production without identifying the failed statement and checking the schema. Restore the backup if the database is left inconsistent.

## 6. First-login checks

- Sign in using the existing administrator account.
- Open `/platform-admin.php`; verify that the intended account is the platform Super Admin.
- Open `/saas.php`; verify the portal URL and workspace settings.
- Verify tenant isolation with two test workspaces and two separate user accounts.
- Confirm customer email addresses are masked in tenant views and SMTP/provider secrets are not echoed back to tenant users.
- Test SMTP delivery only to addresses you control and check SPF, DKIM and DMARC.

The Super Admin has cross-tenant visibility by design. Restrict this account and its password to trusted operators.

## 7. cPanel cron jobs

Use the exact PHP binary and application path for your account. Replace `WORKER_TOKEN` with the secret stored in the protected `storage/config.php`; never publish the token in GitHub, tickets or screenshots.

| Schedule | Command |
|---|---|
| Every minute | `/usr/local/bin/php /home/CPANEL_USER/public_html/worker.php --token=WORKER_TOKEN` |
| Daily | `/usr/local/bin/php /home/CPANEL_USER/public_html/saas-sync.php --token=WORKER_TOKEN` |
| Daily | `/usr/local/bin/php /home/CPANEL_USER/public_html/saas-billing.php --token=WORKER_TOKEN` |

Set cron output to a private email/log location. Monitor the first runs and confirm there are no repeated failures. The sync worker only processes connectors that are due.

## 8. Payment gateway sandbox verification

Do not switch a gateway to live until its sandbox flow has passed. Configure secrets only in **Platform Admin → Gateways**; never paste merchant credentials into chat or commit them to GitHub.

- **bKash:** confirm your merchant account is provisioned for the implemented Tokenized Checkout API version (currently v1.2.0-beta), then test create, customer approval, execute, callback, amount/currency validation and duplicate callback handling.
- **ShurjoPay:** test sandbox token, checkout redirect, callback and server-side verification. Confirm `sp_code=1000`, provider order reference, amount and currency are all matched.
- **Stripe:** configure the webhook URL displayed in Platform Admin. Subscribe to `checkout.session.completed` and `checkout.session.async_payment_succeeded`. Test signature validation, successful checkout, wrong amount/currency, wrong metadata, duplicate event and test/live environment mismatch.

For every provider, verify that an invoice becomes paid only after server-side provider verification. Test cancellation, timeout, duplicate callback and unknown status. Reconcile unknown attempts in the provider dashboard before allowing another payment. Automatic prepaid-credit top-up is not yet wired to payment callbacks.

## 9. Production go-live gates

Do **not** expose unrestricted public signup or enable live payments until all applicable items are checked:

- [ ] PR #1 and PR #2 merged in the correct order; exact release commit recorded.
- [ ] GitHub Actions PHP 8.3 lint is green on the release commit.
- [ ] Staging migration rehearsal and rollback rehearsal completed.
- [ ] Tenant isolation verified with at least two independent workspaces.
- [ ] SMTP test passed; no marketing is sent to unknown/unsubscribed contacts.
- [ ] WHMCS API and read-only DB sync tested with least-privilege credentials.
- [ ] Each enabled payment provider passed sandbox end-to-end tests.
- [ ] Stripe webhook signature and provider callback idempotency tested.
- [ ] Cloudflare WAF/managed rules and rate limiting enabled; SSL/TLS Full (strict).
- [ ] Signup is restricted until email verification, CAPTCHA/Turnstile and signup throttling are implemented.
- [ ] Admin 2FA and a monitored security alert process are in place.
- [ ] Backups and a tested restore path are available.

The app-level rate limiter is not a network firewall or DDoS mitigation service. It does not reliably identify every VPN/proxy. Use Cloudflare WAF/Bot Management or a maintained IP-intelligence provider for that purpose.

## 10. Rollback

1. Restrict access / enable maintenance mode.
2. Restore the pre-deployment application files and database backup together.
3. Restore the matching `storage/config.php` from the same backup set.
4. Disable newly created cron jobs until the restored version is verified.
5. Confirm login, tenant data and payment ledger consistency before reopening traffic.

Do not restore only the PHP files while leaving a partially migrated database, or restore only the database while retaining a different encryption secret.
