# PayBridge production-readiness foundations

## Status
This release adds database foundations and reusable security primitives. It does not claim that every feature is operational. No live merchant credentials or production server access were supplied, so payment acceptance, DNS routing and certificate issuance cannot be verified.

## Custom domains and SSL
The app can verify domain ownership by TXT. PHP on typical shared cPanel hosting cannot independently provision certificates or configure Apache virtual hosts. Production custom domains require a configured edge/reverse proxy or hosting-provider API:
1. Point customer hostnames to the PayBridge edge using CNAME or A/AAAA records.
2. Configure host-based routing and preserve the original Host header.
3. Use Cloudflare for SaaS or another managed TLS provider to issue and renew certificates.
4. Mark a domain active only after TXT ownership, routing health check and TLS handshake succeed.
TXT ownership verification alone does not prove routing or SSL readiness.

## Subscription and entitlements
The migration adds subscription records and billing-state fields. Server-side entitlement checks must be added to every protected route before paid features are exposed. Suggested plans: Free includes PayBridge attribution; Business enables white-label and multiple gateways; Professional enables custom domains and webhooks; Enterprise has negotiated limits. A scheduled worker must expire trials and mark overdue subscriptions; no scheduler is bundled.

## Gateways
The registry lists bKash Tokenized, Stripe, PayPal, Nagad and ShurjoPay. Only the existing bKash adapter has an implementation in this repository. Stripe, PayPal, Nagad and ShurjoPay are not payment adapters yet. Each must be implemented against current merchant API docs and credentials, with cryptographic webhook validation and sandbox tests. Never enable live mode solely from a client-supplied provider value.

## Webhooks, refunds and reconciliation
The migration creates event, delivery, refund and reconciliation storage. api/webhook.php demonstrates timestamped HMAC-SHA256 verification and duplicate-event rejection for inbound tenant events. It is not a complete outbound delivery worker. Refund and reconciliation workflows still need provider-specific adapters and scheduled jobs.

## Security
app/PlatformSecurity.php contains rate-limit, audit, TOTP and idempotency primitives. They are not automatically wired into every route. MFA enrolment/verification UI, recovery-code lifecycle, session hardening, CSRF coverage, audit coverage, retention policies and rate-limit enforcement still need integration and tests. This is a security foundation, not a security certification.

## Applying migration
For an existing database, take a backup and run database/migrations/2027_01_01_platform_foundation.sql exactly once. Do not re-import database/schema.sql over an existing installation. Verify migration success before deploying code that references the new tables.
