# SMS tracking verification and production readiness

Status: implemented for local milestone testing; **not deployed** and not proof
of live email or SMS delivery.

This record adds SMS OTP as the default authentication method for **Track
Your Request** whenever it is enabled and operational, and records the
technical work required before production planning. It does not add customer accounts, public customer data lookup,
automatic reservation confirmation, a paid SMS service, or any new commercial
policy.

## Customer tracking verification

When SMS verification is available, the customer first sees only **Verify by
SMS**: request reference, registered mobile number, then the six-digit code.
The Customer Access Code fields remain hidden until the customer selects **Use
Customer Access Code instead**. When SMS is unavailable, the Access Code form
is shown directly with an explanation and safe next step.

The two independent ways to establish the same request-scoped 30-minute portal
session are:

1. Request reference + registered Philippine mobile + a six-digit SMS code.
2. Request reference + registered mobile + private Customer Access Code.

Neither route authenticates any other request. A quotation token, a payment
proof, or knowing a reference alone never grants customer progress access.

### OTP controls

- Codes use `random_int`, are six numeric digits, expire after five minutes by
  default, and are bcrypt-hashed for verification.
- The worker receives only a verification-row ID. The temporary delivery copy
  is Laravel-encrypted at rest and cleared immediately after transport
  acceptance; plaintext is not placed in the queued job, audit event,
  operational notification ledger, normal application log, URL, or UI.
- One request can have only one current code. A later request after the
  cooldown atomically marks the previous code superseded.
- Verification locks the row, consumes a successful code in that transaction,
  rotates the public session, and rejects reuse or cross-request context.
- Five incorrect code attempts lock that code. Sending is rate-limited by a
  hash of IP/reference/mobile; verification is additionally rate-limited by
  IP/challenge. These are server-side limits, not just disabled buttons.
- Unknown references and mismatched mobile numbers receive the same generic
  send response and no OTP record is created. SMS is sent only to the mobile
  fact already stored with that request.
- The scheduled `customer-tracking:expire-verifications` command clears any
  remaining temporary ciphertext and records expired challenges every five
  minutes. `quotation:expire` remains hourly.
- A refresh after code expiry, exhaustion, replacement, or a final delivery
  failure returns the customer to the SMS step with a clear recovery message;
  it never leaves a misleading code-entry form. An expired tracking session
  redirects to the lookup page rather than rendering a public validation error.

SMS is useful but not a complete defense against SIM swapping, recycled phone
numbers, delayed delivery, or compromised handsets. The Customer Access Code
remains the approved alternative. Staff must assist through that existing,
audited code-reset workflow; the application has no customer impersonation or
unrestricted Administrator resend control.

## Local-only SMS simulation

The defaults remain safe and disabled:

```dotenv
OPERATIONAL_SMS_ENABLED=false
OPERATIONAL_SMS_DRIVER=disabled
CUSTOMER_TRACKING_SMS_OTP_ENABLED=false
```

For **trusted local development or testing only**, set all of the following in
the ignored `.env` file and clear configuration cache if it was previously
cached:

```dotenv
OPERATIONAL_SMS_ENABLED=true
OPERATIONAL_SMS_DRIVER=simulation
OPERATIONAL_SMS_SIMULATION_LOG_CHANNEL=sms-simulation
CUSTOMER_TRACKING_SMS_OTP_ENABLED=true
CUSTOMER_TRACKING_SMS_OTP_EXPIRES_MINUTES=5
CUSTOMER_TRACKING_SMS_OTP_RESEND_COOLDOWN_SECONDS=60
CUSTOMER_TRACKING_SMS_OTP_MAX_ATTEMPTS=5
CUSTOMER_TRACKING_SMS_OTP_SEND_RATE_PER_HOUR=5
CUSTOMER_TRACKING_SMS_OTP_VERIFY_RATE_PER_15_MINUTES=10
```

`simulation` is bound only in `local` and `testing`; it fails closed in
production even if the environment is accidentally configured with that driver.
It writes the complete fictional message to the private local file
`storage/logs/sms-simulation-YYYY-MM-DD.log`, clearly prefixed **SIMULATED SMS
— never a real delivery**. That is the only supported way to inspect an OTP.
Do not commit, ship, aggregate, or share that file. The existing local `log`
driver continues to record only a masked recipient and message length and is
therefore not an OTP transport.

The simulator also accepts ordinary Stage 2 operational SMS messages. Those
remain separate durable notification plans and never contain an access code or
OTP.

### Windows / VS Code walkthrough

1. In `.env`, use the local-only values above. Keep `APP_ENV=local`; never set
   the simulation driver on a public server.
2. Run `php artisan config:clear` only if local configuration was cached, then
   start `php artisan serve`. With `QUEUE_CONNECTION=sync`, a worker is not
   needed locally. With `QUEUE_CONNECTION=database`, start a second terminal:
   `php artisan queue:work database --queue=notifications,default --tries=3 --timeout=90`.
3. Use a fictional existing inquiry's reference and registered Philippine
   mobile at **Track Your Request**. Select **Send Verification Code**.
4. Read only the latest local `storage/logs/sms-simulation-*.log` entry marked
   `SIMULATED SMS`; copy the six-digit code from that local message.
5. Enter the code before the displayed expiry. The browser opens only that
   request's progress page.
6. Try a wrong code, wait/request a resend after the displayed cooldown, and
   verify that the previous code no longer works. Test expiry by waiting five
   minutes or using a fictional test record.
7. Return to Track Your Request, select **Use Customer Access Code instead**,
   and verify the same request using its Customer Access Code. Switch back to
   SMS once to confirm hidden-form errors are cleared. Both methods must work
   independently.
8. As an Administrator, open the Reservation Request. **SMS tracking
   verification** shows privacy-safe state and masked destination/attempt
   history. It never displays the OTP. Authorized Staff see only the allowed
   high-level history. The operational delivery panel labels local simulation
   and log transports as non-real deliveries.
9. Restore the three disabled values above and run `php artisan config:clear`
   when you finish local simulation.

## New data and history

`customer_tracking_verifications` belongs to `reservation_requests`. It has
the code hash, short-lived encrypted delivery ciphertext, state, expiry,
attempt count, resend time, and privacy-safe transport status. A PostgreSQL
partial unique index allows one `pending_delivery` or `active` row per request.
`customer_tracking_verification_delivery_attempts` records each transport call
and has an INSERT-only PostgreSQL guard. This is distinct from
`notification_deliveries`: authentication codes must not be stored in ordinary
transactional notification snapshots.

Administrator request detail shows the status history. It has no resend,
customer-login, or plaintext-code control. The audit ledger records issuance,
successful verification, and scheduled expiry without the code or mobile
value.

## Production-readiness audit

| Priority | Finding | Required outcome before production |
| --- | --- | --- |
| Critical | No production host, DNS/TLS endpoint, backup owner, transactional email provider, or approved Philippine SMS provider has been configured or live-tested. | Owner must select providers, provision infrastructure, configure secrets, run controlled delivery tests, and approve launch. |
| Critical | The local simulator and Laravel log mailer prove only local transport acceptance. | Keep both out of production and do not claim customer delivery until real-provider tests pass. |
| High | The application uses database queues and scheduled expiry/quotation tasks, which need persistent supervised processes. Basic shared hosting without workers and cron is unsuitable. | Use a VPS/managed platform with worker supervision and a scheduler, or an equivalent managed queue/scheduler. |
| High | Food images are public; receipts, refund evidence, and avatars are private local-disk data. Ephemeral deployment storage would lose uploads. | Use persistent encrypted storage with backups (or an approved object-storage adapter) and retain private authorization checks. |
| High | Production recovery has not been exercised. Migrations are deliberately forward-only in places. | Test backup restoration and migration recovery in a staging copy before launch. |
| Medium | No CSP is enabled. Current response headers include `nosniff`, frame denial, same-origin referrer policy and no-store/private responses. | Make a CSP decision after testing Vite/Inertia assets and any payment-evidence preview behavior; configure HSTS/HTTPS at the trusted reverse proxy. |
| Medium | Monitoring is not yet connected to an external service. | Assign error, availability, queue, scheduler, storage, and backup monitoring owners/alerts. |
| Low | The default `MAIL_FROM_ADDRESS` is an example address. | Set an approved, verified sender address and business display name in production secrets. |

## Hosting baseline

Use a Linux environment capable of running PHP-FPM (or an equivalent Laravel
runtime), Nginx/Apache reverse proxy, PostgreSQL 15+ connectivity, persistent
worker processes, cron/systemd timers, and durable storage. This repository
requires PHP 8.2+ with `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`,
`xml`/DOM, JSON, tokenizer, ctype and standard Laravel extensions; Composer 2
is needed during build/deploy. Node 22.12+ is needed to make the production
frontend build but is not required to serve already built assets.

A cost-conscious first production shape is one maintained VPS/application
platform with a reverse proxy, PHP runtime, a supervised queue worker, a cron
scheduler, persistent upload storage, and PostgreSQL (managed PostgreSQL is
preferable when the budget permits). Start with at least two vCPU and 4 GB RAM
when the application, worker, and database share one host; separate the
database or increase capacity after realistic load/backup testing. A shared
host that cannot run a durable queue worker, cron every minute, PostgreSQL, and
private persistent uploads is not sufficient.

Expose only HTTPS (443) and the required web port. Keep PostgreSQL private to
the application network, use key-based SSH and least-privileged deployment
access, set `APP_DEBUG=false`, `APP_ENV=production`, a real HTTPS `APP_URL`,
secure/session cookies, and secret-managed `APP_KEY`, database, mail, and any
future SMS credentials. Do not commit or paste any of those values.

## Database, uploads, and recovery

1. Create a separate production database and a least-privileged application
   role. Confirm its identity before migration with `select current_database()`.
2. Before every deployment, take and verify a PostgreSQL logical backup (for
   example `pg_dump --format=custom`) and a consistent backup of both public
   food images and private evidence storage. Encrypt backups and keep a tested
   off-host copy with an owner-approved retention period.
3. Put the release in maintenance mode if the deployment needs it, deploy code,
   run `php artisan migrate --force`, then inspect `php artisan migrate:status`
   and application health. Never use `migrate:fresh`, `db:seed`, or rollback as
   a production recovery shortcut.
4. If a migration fails, stop the release, retain the database/error output
   securely, restore the verified backup to a replacement/staging database,
   diagnose the forward fix, and rehearse it before retrying. Do not infer that
   all migrations can roll back.
5. Test restoration periodically: recover a database and the matching upload
   snapshot into an isolated environment, verify a private receipt remains
   inaccessible without authorization, and verify a public food image still
   resolves.

The current `public` disk is intentionally public for food imagery. The
`local` disk is intentionally private for payment/refund evidence and must not
be symlinked into the document root. Deployments must preserve both persistent
locations; a code-release directory is not an upload backup.

## Queues, scheduler, email, and SMS

Use a process supervisor (such as systemd or Supervisor) rather than an open
terminal for at least one worker:

```sh
php artisan queue:work database --queue=notifications,default --tries=3 --timeout=90
```

Set `DB_QUEUE_RETRY_AFTER` above the worker timeout (for example 120 seconds
for the 90-second worker), monitor `failed_jobs`, and run `php artisan
queue:restart` after each code deployment so long-lived workers load the new
release. Configure the scheduler once per minute through cron/systemd:

```sh
* * * * * cd /var/www/zek-catering && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler runs quotation expiry hourly and customer-OTP ciphertext expiry
every five minutes. Confirm server time is UTC or correctly synchronized; the
application stores timestamps with timezone and applies Asia/Manila for
business-time presentation.

Production email needs an authenticated transactional provider, verified sender
domain/address, SPF/DKIM and an owner-approved DMARC policy, secret-managed
credentials, provider-side failure monitoring, and a controlled fictional
recipient test. Laravel's log mailer is not production delivery verification.

Production SMS remains disabled. A future adapter must implement the existing
`SmsProvider` boundary, support Philippine transactional/OTP traffic, expose
safe accepted/failed results (and delivery reports when available), retain the
provider-neutral queue/attempt ledger, and set `supportsOtp()` only after the
provider is approved. Semaphore documents an OTP API and API rate-limit headers
but requires a provider account; Twilio documents required Philippine
alphanumeric sender-ID registration and an expected provisioning period. Verify
current sender-name, pricing, carrier, privacy, consent, and retention terms
with the chosen provider before committing. References: [Semaphore API](https://api.semaphore.co/docs),
[Semaphore sender-name FAQ](https://api.semaphore.co/faq), and [Twilio
Philippines guidelines](https://www.twilio.com/en-us/guidelines/ph/sms).

Do not enable production SMS until a provider, credentials, sender identity,
delivery test, cost ceiling, abuse review, and privacy/legal review have owner
approval. The customer interface does not need redesign when that adapter is
added.

## Deployment runbook

1. Confirm all critical audit findings have owners and the prelaunch checklist
   below is complete.
2. Provision HTTPS/DNS, firewall, PostgreSQL access, persistent storage,
   deployment account, backup location, queue supervisor, scheduler, and
   monitoring before uploading an application release.
3. Install production dependencies with `composer install --no-dev --optimize-autoloader`; build frontend assets with `npm ci` then `npm run build` in CI/build
   infrastructure and deploy `public/build` with the release.
4. Set production secrets outside Git. Verify `APP_ENV=production`,
   `APP_DEBUG=false`, HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, real mail
   configuration, `QUEUE_CONNECTION=database`, and both SMS flags disabled
   unless a later provider approval says otherwise.
5. Verify database and private/public storage connectivity. Take a pre-migration
   database-and-files backup. Run only `php artisan migrate --force` and inspect
   migration status.
6. Run `php artisan optimize`, restart workers with `php artisan queue:restart`,
   and verify the supervisor starts a replacement process. Laravel recommends
   caching configuration as part of a production deployment; do not call `env`
   outside config files after caching. See [Laravel deployment guidance](https://laravel.com/php/docs/12.x/deployment)
   and [queue-worker guidance](https://laravel.com/php/docs/12.x/queues).
7. Validate `/up`, HTTPS redirects, a public page, internal login, a private
   evidence authorization denial, queue processing, scheduler activity, and a
   fictional transactional email to an approved test inbox. Keep SMS disabled
   unless its separately approved provider test is ready.
8. Inspect application logs, failed jobs, disk space, database backup outcome,
   and monitor alerts. Roll back application code only with an understood
   database compatibility plan; use forward migrations or a restoration plan
   for database errors.

### Prelaunch owner checklist

- [ ] Production host/domain/TLS and least-privilege access are provisioned.
- [ ] PostgreSQL backups and public/private upload backups have passed a restore drill.
- [ ] Queue worker, scheduler, failed-job response, logs, uptime, storage and backup alerts have an owner.
- [ ] Sender address/domain and production email delivery are verified.
- [ ] `APP_DEBUG=false`, HTTPS cookies, secret management, and private storage authorization are verified.
- [ ] A production SMS provider is either formally approved and live-tested, or SMS remains disabled.
- [ ] Philippine sender-ID/provider/commercial/privacy requirements have been confirmed by the owner.
- [ ] Owner has performed the release smoke test and documented incident contacts.

