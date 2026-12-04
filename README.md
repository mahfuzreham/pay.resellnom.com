# HostMarketer SaaS — Hosting Client Marketing Automation

PHP 8.1+ / MySQL application for hosting providers, WHMCS resellers and agencies. Includes tenant workspaces, hosting CRM, campaigns, per-workspace SMTP, WHMCS sync foundations, purchase attribution and subscription invoice scheduling.

## Deployment: existing installation

1. Take a full database and files backup.
2. Deploy the `platform-admin-payments-security` branch (or its merged equivalent) to a **staging copy first**.
3. Confirm PHP 8.1+, PDO MySQL, OpenSSL, cURL and mbstring are enabled.
4. Run the additive migration from cPanel Terminal:
   ```bash
   /usr/local/bin/php /home/CPANEL_USER/public_html/saas-migrate.php --confirm
   ```
5. Verify the legacy administrator can sign in. Existing rows are assigned to one legacy tenant; existing unsubscribe tokens are re-keyed once per tenant.
6. Open `/saas.php`, set the public portal URL and configure the workspace SMTP.
7. Create a separate workspace from `/signup.php` to test tenant isolation. Never use real client lists in staging.

Do not run `install.php` on an existing database. Do not deploy to production until staging migration and sending tests pass.

## Fresh installation

1. Create a MySQL database/user in cPanel.
2. Upload the repository and visit `/install.php` to create the first platform administrator.
3. Before first login, run `saas-migrate.php --confirm` from CLI to create the first legacy workspace and SaaS tables.
4. Sign in, configure the legacy workspace, and use `/signup.php` for new customer workspaces.
5. Remove or block `install.php` after installation. Protect `storage/config.php` and keep its secret stable; it encrypts connector and SMTP credentials.

## Tenant and channel setup

- Each new signup creates a separate tenant, owner membership, brand and 14-day trial.
- Contacts, brands, campaigns, services, imports, recipients, consent, reports and workers are scoped by tenant.
- Each workspace must configure its own SMTP. SaaS campaigns do not fall back to a shared global SMTP.
- SMS and WhatsApp provider credentials are encrypted in the tenant-specific settings table. Generic JSON provider adapter still depends on the provider's API contract.
- Imported/synced contacts remain unknown consent; syncing a WHMCS billing record never opts someone into marketing.
- Keep HTTPS enabled.

## WHMCS synchronization (both connector types)

Open **SaaS Settings → Connectors**:
- **WHMCS API:** use an HTTPS `includes/api.php` endpoint, API identifier and API secret. Create a WHMCS API role with only the required read permissions.
- **WHMCS read-only MySQL:** use a dedicated MySQL user with SELECT-only privileges on the WHMCS database. Restrict remote access to the HostMarketer server IP. Never use the WHMCS root account.

Configure both connector types as selected: the API connector imports clients and orders; the read-only MySQL connector imports clients, hosting services and orders in bulk. Sync runs are idempotent, store external record IDs and schedule the next sync 10 days later. It does not change marketing consent.

Add a daily cPanel cron job:
```bash
/usr/local/bin/php /home/CPANEL_USER/public_html/saas-sync.php --token=WORKER_TOKEN
```
Replace `WORKER_TOKEN` with the `secret` value in the protected `storage/config.php`. The sync worker only processes connectors that are due.

## Campaign worker

Run every minute:
```bash
/usr/local/bin/php /home/CPANEL_USER/public_html/worker.php --token=WORKER_TOKEN
```
The worker uses tenant SMTP or tenant SMS/WhatsApp settings, checks channel-specific consent at send time, processes up to 50 recipients per run, and records usage.

### Hybrid purchase tracking

Use a unique link placeholder in an email campaign:
```text
{{track:https://billing.example.com/cart.php?a=add&pid=1}}
```
The worker creates a recipient-specific tracking URL. The redirect adds `hm_click` to the destination URL. Install `integrations/whmcs/hooks/hostmarketer-attribution.php` in WHMCS at `includes/hooks/hostmarketer-attribution.php`, then configure the HostMarketer webhook URL and the one-time key generated in SaaS Settings.

The hook forwards checkout order details and the click token to `purchase-webhook.php`. This records an order placed at checkout; it does not independently confirm that an invoice was paid. Click/order-token matches are reported as **attributed orders**. Email-and-time matches without a tracked click are reported only as **matched orders**, not proven campaign conversions.

## Subscription invoices and usage credits

- Plans support monthly subscription, credits, or both.
- The daily invoice worker generates monthly invoices when a paid plan's trial/period ends.
- Usage is recorded in a tenant ledger by the sending worker. The email worker enforces the included monthly allowance and then consumes prepaid email credits.
- Add daily cPanel cron:
  ```bash
  /usr/local/bin/php /home/CPANEL_USER/public_html/saas-billing.php --token=WORKER_TOKEN
  ```
  Operator-only verified payment commands:
  ```bash
  /usr/local/bin/php /home/CPANEL_USER/public_html/saas-invoice-paid.php --token=WORKER_TOKEN --tenant=TENANT_ID --invoice=INVOICE_NUMBER --reference=VERIFIED_PAYMENT_REFERENCE
  /usr/local/bin/php /home/CPANEL_USER/public_html/saas-credit.php --token=WORKER_TOKEN --tenant=TENANT_ID --credits=1000 --reference=VERIFIED_PAYMENT_REFERENCE
  ```
- Provider-verified checkout and callbacks are implemented for bKash, ShurjoPay and Stripe in this feature branch. The operator CLI settlement and credit commands remain available for verified manual adjustments; never run them before independently verifying payment. Customer self-issued credits are disabled.

## Platform administrator, privacy and payment gateways

Run the updated additive migration once from CLI after backing up:
```bash
/usr/local/bin/php /home/CPANEL_USER/public_html/saas-migrate.php --confirm
```
The first existing administrator is seeded as the platform Super Admin. Open `/platform-admin.php` to view cross-tenant totals, workspace status, the central payment ledger, global contact records (Super Admin only), security events and payment gateway settings.

Workspace screens mask customer email addresses. SMTP usernames and passwords are not echoed back to workspace users. The mail worker retains server-side access only to deliver consented campaigns. This is application-level privacy; never give tenant users direct MySQL, cPanel or file-system access.

Configure credentials in **Platform Admin → Gateways**. Secrets are encrypted with the installation secret in `storage/config.php`; preserve secure backups of this file.

- **bKash:** supports Tokenized Checkout v1.2.0-beta sandbox/live endpoint selection, token caching, hosted checkout and server-side Execute Payment verification. Use the exact merchant credentials and API product/version supplied by bKash.
- **ShurjoPay:** supports sandbox/live token, checkout and verification. Callback data is not trusted until the server calls `/verification` and validates `sp_code=1000`, amount and currency.
- **Stripe:** creates hosted Checkout Sessions. Add the displayed `payment-webhook.php` URL in Stripe Dashboard and subscribe to `checkout.session.completed` and `checkout.session.async_payment_succeeded`. The webhook signature, environment, session ID, invoice, tenant, amount and currency are checked before marking an invoice paid.
- A gateway is never marked paid based only on the browser redirect. Unknown/timeout states require reconciliation; do not ask the customer to pay twice until checked.
- Checkout forms are available beside unpaid invoices. ShurjoPay checkout asks the customer for a phone number.

## Security baseline

- HTTPS is enforced by `.htaccess`; private storage/database/integration directories are denied at the web server.
- App-level security headers and per-IP request throttles protect login and general HTTP routes. If the request comes from a published Cloudflare proxy CIDR, the app trusts Cloudflare's CF-Connecting-IP header; otherwise it uses REMOTE_ADDR. Raw visitor IPs are not stored in the security log; HMAC hashes are stored instead. Keep the Cloudflare CIDR list current.
- This is not a full VPN detector. Reliable VPN/proxy classification requires a maintained IP-reputation service or Cloudflare WAF/Bot Management rules on the domain. Do not trust `X-Forwarded-For` from arbitrary clients.
- Before public launch, add email verification, CAPTCHA/Turnstile, signup throttling and admin 2FA; also enable provider-specific webhook monitoring. Use Cloudflare proxy with SSL/TLS Full (strict), WAF managed rules and rate limiting.

## Deployment readiness and rollout gates

- This branch is a **staging deployment candidate**, not yet cleared for unrestricted public production. Public signup currently has no email verification, CAPTCHA/Turnstile or signup abuse throttling; keep signup disabled or access-controlled until those protections are added. Admin 2FA is also a production hardening requirement.
- Follow [`DEPLOYMENT.md`](DEPLOYMENT.md) for cPanel preflight, backup, migration, cron setup, gateway validation and rollback. Never run the migration on production before a successful staging rehearsal.
- WHMCS API/DB sync needs validation against the exact WHMCS version, API permissions, database prefix and provider data. Sync is scheduled every 10 days; check the connector sync history after the first run. MySQL connector queries assume standard `tbl*` table names.
- The generic SMS/WhatsApp provider request format may need an adapter for your provider.
- Social planner remains manual publishing; Meta/LinkedIn direct publishing is not included.
- Payment checkout and callback adapters are implemented in this feature branch, but no provider sandbox/live transaction has yet been executed. Merchant credentials and webhook configuration must be entered and tested by the account owner. Automatic prepaid credit top-up is not yet connected to the payment callback.
- Do not send marketing to unknown/unsubscribed contacts or purchased/scraped lists.

## Donation
https://resellnom.com/pay

## License
MIT.


## Version and update notifications

- The first merged release workflow run on `main` publishes **v1.0.0**.
- Each later push to `main` publishes the next patch release automatically (v1.0.1, v1.0.2, etc.) with GitHub-generated release notes.
- Platform Super Admins can open **Platform Admin → Updates** to check the latest published release.
- The checker caches its result for 10 minutes; use **Check for updates now** to bypass the cache.
- The update screen is notification-only. Back up files and database, review release notes, and deploy manually. It never runs migrations or overwrites `storage/config.php`.
- Before deploying a newer release, update `HM_APP_VERSION` in `version.php` to the release version so the installed version is reported correctly.

## Security schema migration diagnostics

- The SaaS migration imports `database/platform_schema.sql` and verifies that all required platform tables exist before continuing with tenant setup.
- If a required table is missing, the CLI migration stops with the table name and a database-schema/permissions hint. Back up the database before running migrations.
- Security-guard exceptions are written to the PHP/server error log. Browser responses for login and payment requests remain generic and do not expose database details.
- CI executes `database/platform_schema.sql` against a temporary MariaDB service and verifies all platform tables, including the security-event and rate-limit tables.
- The automated release workflow validates and updates `HM_APP_VERSION` before publishing each patch release.
