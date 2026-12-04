# HostMarketer — Hosting Client Marketing Platform

cPanel-friendly PHP/MySQL marketing workspace for hosting providers, WHMCS resellers and domain businesses. It extends the original Central Marketing Portal.

## First-version modules
- Hosting CRM: clients, brands, service type, domain/hostname, status, renewal date and amount
- Renewal overview: active services due in the next 30 days
- Channel-specific consent: separate Email, SMS and WhatsApp opt-in status; imported contacts remain unknown
- Email campaigns through SMTP
- SMS and WhatsApp campaigns through a configurable provider HTTP JSON API
- Facebook / Instagram / LinkedIn content planner (draft and planned publish time; manual publishing in v1)
- Existing CSV and WHMCS SQL contact import retained
- Admin login, CSRF protection, CLI worker and cPanel cron support

## Requirements
PHP 8.1+, MySQL 5.7+/MariaDB 10.4+, PDO MySQL, OpenSSL, mbstring and cURL (for SMS/WhatsApp API delivery). HTTPS is required for production use.

## Install on cPanel
1. Create a MySQL database and user; grant all privileges.
2. Upload/extract the repository into the subdomain document root.
3. Visit /install.php, enter DB details and create the first admin (12+ character password).
4. Delete install.php after installation.
5. Sign in at /index.php?p=login, create a Brand and import WHMCS contacts.
6. Open /hostmarketer.php. It creates its additional tables and channel-consent columns automatically on first visit.
7. Add hosting services and renewal dates, then configure channels.

For an existing Central Marketing Portal installation, back up the database and files first. Deploy the updated files, sign in, and visit /hostmarketer.php once to apply the additive schema changes. Existing data is retained. Do not run install.php on an existing installation.

## Channel setup and delivery
- **Email:** configure SMTP in the legacy dashboard's SMTP page.
- **SMS / WhatsApp:** in HostMarketer → Channels, enter the provider's HTTPS API URL, API token and sender ID. The generic adapter sends a JSON POST body: `{"to":"recipient","message":"text","from":"sender"}`, with `Authorization: Bearer <token>` when a token is configured. Providers with a different payload or authentication format need a small provider-specific adapter.
- Mark channel consent as subscribed only when you have valid documented permission for that specific channel. The three channel consents are separate.
- Create a campaign, then queue it. Run the CLI worker from cPanel Cron Jobs (replace the path and token):
```bash
/usr/local/bin/php /home/CPANEL_USER/public_html/worker.php --token=WORKER_TOKEN
```
Run once per minute. Each run processes up to 50 recipients. Check provider rate limits, SPF, DKIM and DMARC.

## Facebook / Social Media
The Social Planner stores Facebook, Instagram and LinkedIn content drafts and planned publish times. Publishing is manual in v1; direct publishing requires platform app setup, permissions and tokens and is not claimed as enabled.

## Hosting client workflow
Import contacts from WHMCS CSV/SQL, add each client's hosting service and next due date, maintain channel-specific consent, then send renewal, upgrade, reactivation or promotional campaigns. Use message placeholders `{{name}}` and `{{email}}`.

## Safety and limitations
- Do not message unknown/unsubscribed contacts or purchased/scraped lists. Follow provider terms and local privacy/anti-spam laws.
- SMS/WhatsApp delivery depends on your provider's API contract. The generic adapter may need customization for provider-specific payloads, signatures or response formats.
- Social publishing is manual in this first version.
- Service records are added manually; live WHMCS API sync, automatic invoice/domain renewal sync, recurring reminder automation, multi-user roles, 2FA, bounce webhooks and detailed analytics are not included yet.
- Protect database credentials and backups. Keep the portal private behind HTTPS.

## Donation
https://resellnom.com/pay

## License
MIT.


## SaaS foundation (development branch)

The `saas-foundation` branch starts the multi-tenant conversion. This is a staged foundation, not yet a production-ready public SaaS release.

### Current foundation
- Tenant and tenant-member tables, with the existing installation migrated into one legacy tenant
- Starter, Growth and Agency plan records plus monthly/credits/both billing mode fields and a usage ledger
- Per-tenant SMTP and SMS/WhatsApp configuration storage
- WHMCS API, WHMCS read-only MySQL and generic connector records
- Sync run history and external client/service/product/order/invoice/transaction records
- Campaign click and purchase event schema supporting hybrid attribution
- Tenant ownership mapping for existing administrator accounts

### Migration (development only)
1. Back up the database and application files.
2. Deploy this branch to a staging copy, not the production document root.
3. Confirm PHP CLI and database access.
4. Run: `php saas-migrate.php --confirm`
5. Verify the new `tenants`, `tenant_users`, connector and attribution tables and confirm legacy rows received the same tenant ID.

The migration is additive and uses a database advisory lock. It does **not** turn on public signup or guarantee application-wide tenant isolation. Keep SaaS signup disabled until every data query, background worker, import, unsubscribe endpoint, report and file path is tenant-scoped and security-tested.

### Connector and attribution design
- Preferred WHMCS connection: scoped API credentials / API role with only the read permissions required by the sync. Official docs: https://developers.whmcs.com/api and https://docs.whmcs.com/9-1/system/authentication/api-credentials/
- Alternative: a dedicated read-only MySQL user restricted to the WHMCS database and the HostMarketer server IP. Never use the WHMCS root account.
- Both connectors are supported as configuration choices; the sync engine and provider-specific mapping still need implementation.
- Schedule each connector for a 10-day sync interval. Sync must be idempotent and must never change marketing consent based on billing-system records.
- Hybrid attribution stores tracked clicks and matched order events separately. A click/order token or WHMCS order metadata can support attributed conversion; email-and-time matching alone is only a matched purchase, not proof that the campaign caused it.
- Monthly plan charges and usage credits are represented separately so the billing layer can support either or both. Payment gateway checkout, invoices, webhook verification and customer-facing billing UI are not implemented in this foundation commit.
- SMTP/provider secrets are intended to be encrypted at rest before any tenant-facing settings UI is enabled. Do not store plaintext credentials in these new fields.
