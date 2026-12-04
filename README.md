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
