# Operational email and SMS notifications

Status: implemented for milestone testing. This record adds durable,
transactional communications to the implemented inquiry, quotation, payment,
reservation-change, cancellation, and reservation-confirmation workflows. It
does not add marketing, customer accounts, automatic reminders, payment
collection, capacity holds, scheduling, or a dependency from a business
outcome to a message transport.

## Event matrix

| Business event | Customer channel plans | Internal operational plan | Important boundary |
| --- | --- | --- | --- |
| New public inquiry | email when a valid email exists; SMS when later enabled | active team members with `reservation_request.manage` | Inquiry acknowledgment explicitly says it does not reserve a date. |
| Quotation issuance or revision | email when available; SMS when later enabled | none | Customer is directed to **Track Your Request**; a notice never includes a public quotation token or Customer Access Code. |
| Customer receipt evidence | email when available; SMS when later enabled | active Administrators | Receipt evidence is only Pending Verification; it does not verify payment or confirm a reservation. |
| Payment verification or rejection | email when available; SMS when later enabled | none | Payment verification is distinct from reservation confirmation. |
| Administrator reservation confirmation | email when available; SMS when later enabled | none | Sent only after the existing Administrator, payment, and capacity transaction succeeds. |
| Customer reservation-change request | none | active Administrators | A review request, not a commercial or capacity change. |
| Change approval or decline | email when available; SMS when later enabled | none | Approved changes still state any required agreement, payment review, and re-confirmation. |
| Customer cancellation request | none | active Administrators | Review request only. |
| Approved/finalized cancellation | email when available; SMS when later enabled | none | Refund review remains separate. |

Administrators retain full access. Staff delivery visibility is limited to
customer-facing records they are otherwise authorized to view; only an
Administrator can see internal-recipient entries, attempt details, or the
transport label. Backend policies remain the authority for all workflow
actions.

## Durable delivery ledger

`notification_deliveries` stores one channel plan per persisted source event
and recipient. Its unique `deduplication_key` makes repeated web requests,
retrying an action, and normal queue redelivery safe from duplicate planned
notifications. It retains the relevant request/quotation foreign key, the
event/source identity, an encrypted action URL, and a safe content snapshot.
It deliberately does **not** store a Customer Access Code, a quotation public
token, payment proof, password, raw email/SMS provider credential, or rendered
customer secret.

`notification_delivery_attempts` records the final outcome of every transport
call. PostgreSQL rejects its update or deletion. Delivery states are:

- **Queued** — a durable delivery is awaiting a worker.
- **Delivery attempt in progress** — a worker has claimed the delivery.
- **Accepted by configured transport** — the mailer/SMS provider accepted it;
  this is not evidence that the customer received or read it.
- **Delivery failed** — retries ended without transport acceptance.
- **Not sent** — the channel is disabled, contact information is absent/invalid,
  or the event did not qualify for a channel.

Planning happens only after the originating Action's business transaction has
returned successfully. The job also requests Laravel's `afterCommit` behavior.
Planning/transport errors are recorded safely and cannot reverse an inquiry,
quotation, payment review, confirmation, change decision, or cancellation.
The worker retries a transport failure up to three attempts with bounded
backoff. Queue drivers are at-least-once systems: a provider can accept a
message while a process fails before persisting the acceptance record. The
ledger therefore prevents duplicate *plans*, records attempts, and treats a
provider acceptance ID as evidence of transport acceptance—not a customer read
receipt.

For local/testing verification, the internal delivery panel explicitly labels
the `local_simulation` and `local_log` transports as non-real deliveries. This
prevents an accepted simulator/log entry from being mistaken for proof that a
customer received a notification.

## Email setup

Email uses Laravel's ordinary `config/mail.php` mailer; no provider SDK or
credential is committed. In a new local installation the normal default is the
Laravel `log` mailer. Configure an authenticated transactional mailer in the
ignored environment file before production and set a real sender name/address.

```dotenv
QUEUE_CONNECTION=database
OPERATIONAL_NOTIFICATION_QUEUE=notifications
OPERATIONAL_EMAIL_ENABLED=true
MAIL_MAILER=smtp
MAIL_FROM_ADDRESS=operations@example.com
MAIL_FROM_NAME="ZEK Catering"
```

Run a supervised worker in each deployed environment, for example:

```sh
php artisan queue:work database --queue=notifications,default --tries=3 --timeout=90
```

Operations must monitor Laravel failed jobs and the internal **Customer
communication** section on Reservation Request and Quotation details. Retrying
or inspecting a notification must not be used as a substitute for reviewing the
underlying business record.

## SMS boundary and Philippine rollout research

SMS is provider-neutral and safely disabled by default:

```dotenv
OPERATIONAL_SMS_ENABLED=false
OPERATIONAL_SMS_DRIVER=disabled
```

No paid provider, API key, sender name, or production SMS send is selected or
enabled by this milestone. The `log` transport remains a local/testing option
that logs only a masked recipient hint and message length. Stage 3 also adds a
separate explicit local/testing `simulation` transport for customer OTP work;
it writes fictional full messages only to the private `sms-simulation` local
log and is refused in production. See [SMS tracking verification and
production readiness](45-sms-tracking-and-production-readiness.md) for its
exact configuration and handling rules.

Before enabling any live provider, the owner must choose and contract with one,
approve sender identity/content, provide credentials through deployment secret
management, and complete Philippine carrier registration/compliance. Current
research inputs—not commitments or a price list—include:

- [Semaphore's FAQ](https://api.semaphore.co/faq) lists PHP 0.56 including VAT
  per 160-byte credit and states that sender names require approval; its
  [API documentation](https://www.semaphore.co/docs) documents Philippine
  sending and sender-name use.
- [Twilio's Philippines pricing page](https://www.twilio.com/en-us/sms/pricing/ph)
  lists per-segment/outbound pricing and carrier caveats; [its Philippines
  guidelines](https://www.twilio.com/en-us/guidelines/ph/sms) say registered
  sender IDs are required and unregistered IDs are blocked.
- [Vonage's Philippine restrictions](https://api.support.vonage.com/hc/en-us/articles/204017413-Philippines-SMS-Features-and-Restrictions)
  describe mandatory alphanumeric sender-ID preregistration and carrier/content
  restrictions.

Rates, sender-ID rules, carrier fees, URL restrictions, opt-in/opt-out duties,
and provisioning lead times change. Confirm all current commercial, privacy,
and legal requirements with the chosen provider and qualified local advice
before production. The application must continue to label its own state only
as queued, attempted, accepted by the configured transport, failed, or not
sent unless a chosen provider supplies stronger evidence.

## Operations and test safety

Configure workers and mail/SMS credentials only outside source control. The
application never sends a live customer message in automated tests: PHP tests
fake mail/queue transports and the test database is `zek_catering_test` on
port 5432. The owner development database `zek_reservation` is not migrated,
seeded, reset, or used by these tests.

The internal detail screens intentionally expose a small delivery-history
summary rather than a global campaign/activity console. They show event,
recipient class, channel, state, timestamps, failure explanation, and attempt
count—not customer contact details, rendered content, secure links, payment
proof, or credentials.
