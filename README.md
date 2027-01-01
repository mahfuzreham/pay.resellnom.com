# PayBridge SaaS — MVP v0.2

PHP 8.3 + MySQL multi-tenant payment platform foundation.

## Included
- Tenant dashboard with transaction counts, paid count and paid volume.
- Super-admin overview.
- Tenant-scoped transactions.
- Gateway credential storage encrypted with AES-256-CBC + HMAC integrity check.
- Tenant API keys (hashed at rest).
- Payment-session API and bKash Tokenized checkout create/execute callback flow.
- Country/currency gateway selection.
- Custom-domain registry and TXT token generation.
- FREE plan branding policy: Powered by PayBridge; paid plans are intended for full white-label.

## Install
1. PHP 8.3 with PDO MySQL, OpenSSL, cURL and MySQL 8+ are required.
2. Create DB and import \`database/schema.sql\`.
3. Copy \`.env.example\` to \`.env\`, set DB credentials, APP_URL and generate APP_KEY with \`php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"\`.
4. Configure Apache document root to this repository. Keep .env outside public access; deny direct access using .htaccess.
5. Create super admin, tenant and tenant owner rows. Generate password hashes using PHP \`password_hash()\`.
6. Generate an API key: \`$key = 'pb_live_'.bin2hex(random_bytes(32));\` and store only \`hash('sha256',$key)\` in \`api_keys.key_hash\`. Show the plaintext once to the tenant.
7. Add each tenant's bKash Tokenized sandbox credentials in the dashboard. Test with sandbox credentials before live.

## Create payment
\`POST /api/create-payment.php\` with header \`Authorization: Bearer YOUR_TENANT_API_KEY\` and JSON:
\`\`\`json
{"amount":"100.00","currency":"BDT","country":"BD"}
\`\`\`
Response includes \`reference\`, \`status\`, and \`checkout_url\`. Redirect the payer to checkout_url.

## bKash
The adapter uses tokenized sandbox/live base URLs and the grant/create/execute pattern. Merchant API access, endpoint versions, credentials and callback behavior vary by bKash onboarding. Confirm the current integration guide and test against your merchant sandbox before production. The callback executes/queries the payment server-side; never mark a payment paid based only on a browser redirect.

## Not yet production-complete
- Full admin CRUD for tenant/plan/users/API keys.
- Domain TXT verification automation, DNS routing and SSL certificate automation.
- Additional gateways and LogicBoxes/OrderBox integration.
- Signed webhook delivery, retries, refunds, reconciliation and idempotency keys.
- Automated test suite, rate limiting, MFA, audit logs and security review.
- Subscription billing and enforced paid white-label entitlement.

Do not accept live payments until the exact merchant API contract is validated with bKash and end-to-end tests pass. This starter is not PCI-certified.


## Dashboard additions (v0.3)
- Super Admin: use the Tenants page to create a tenant, choose a plan, and provision its first owner account. The generated temporary password is shown once after creation; deliver it securely and ask the owner to change it.
- Tenant owner/admin: use API keys to create a key or revoke an existing key. Plaintext is shown once; only its SHA-256 hash is stored.
- Payment return page: callback redirects to a result page. Payment is marked paid only after server-side gateway verification.

## Important deployment notes
- Deploy the complete repository, not only app.php.
- Ensure .env cannot be downloaded publicly. Deny access to dotfiles.
- For an existing installation, back up the database and apply only required schema changes; do not re-import the full schema over existing tables.
- The Super Admin account must have role super_admin and NULL tenant_id. Tenant users must have their correct tenant_id.


## Platform foundations (v0.4)

- Added a one-time SQL migration for subscriptions, entitlement state, inbound webhook events, delivery queue storage, idempotency keys, refunds, reconciliation runs, audit logs, rate-limit buckets and MFA secret storage.
- Added reusable TOTP verification, HMAC webhook signature verification, audit logging, rate-limit and idempotency helpers in app/PlatformSecurity.php.
- Added a gateway capability registry for bKash Tokenized, Stripe, PayPal, Nagad and ShurjoPay.
- Added an example inbound signed webhook endpoint at api/webhook.php.

### Important: implementation status
The migration and helper classes are foundations, not complete end-user features. The registry does not mean Stripe, PayPal, Nagad or ShurjoPay checkout adapters are implemented; only the existing bKash adapter is present. Subscription checkout/renewals, plan enforcement, outbound webhook worker, provider refunds/reconciliation, MFA UI and full route-level rate limiting remain to be integrated and tested.

Custom-domain TXT verification does not provision DNS routing or SSL certificates. A configured edge/reverse proxy and managed TLS provider (or hosting-provider API) are required. See docs/production-readiness.md.

### Migration
For existing installations, back up the database and run database/migrations/2027_01_01_platform_foundation.sql once. Do not import the full schema again. The migration is not idempotent; do not run it twice.
