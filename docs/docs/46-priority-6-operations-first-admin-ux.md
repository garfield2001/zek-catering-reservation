# Priority 6 — Operations-first Administrator UX

Status: implemented pending final regression verification and owner milestone
testing. This refinement changes internal presentation and navigation only. It
does not create a new customer lifecycle, relax authorization, alter prices,
or change payment, quotation, capacity, confirmation, or cancellation rules.

## Operational navigation

The internal sidebar and mobile sheet now present the existing work in six
permission-filtered areas:

1. **Dashboard** — current authorized work and safe starting actions.
2. **Customer Requests** — inquiry, lead, quotation, payment-review and
   reservation-follow-up queues.
3. **Event Calendar** — accepted cases awaiting Administrator confirmation,
   confirmed events, completed events and date-capacity management.
4. **Finance** — payment verification, offline-payment entry and cancellation
   or refund review.
5. **Catalog & Pricing** — Food Catalog, Catering Packages and Add-on
   Services.
6. **Administration** — Business Policies, Team & Access and Activity
   History.

This retains existing URLs, policy methods and permission codes as
compatibility boundaries. A hidden navigation item is never authorization;
Laravel Policies and route handlers remain authoritative.

## Customer Requests workspace

`/admin/customer-requests` is a read-only operational view over the existing
records. It does not add a combined database status or a replacement state
machine. Each card links to its existing authoritative detail or specialist
workspace and explains the real next action.

Available queues are filtered server-side by existing policy grants:

- New inquiries and needs attention use `reservation_requests` states.
- Tentative leads contain active Pencil Bookings only and explicitly state
  that they do not hold capacity.
- Quotation progress contains current Draft or Issued quotation cases.
- Payment review contains Pending Verification payments.
- Awaiting confirmation contains accepted quotation cases with no reservation.
- Confirmed events contains confirmed reservations.
- Changes and cancellations combines only the records a viewer is allowed to
  access. A Staff member with reservation visibility does not receive
  cancellation data, and a cancellation-only viewer does not receive
  reservation-change data.
- Completed and historical combines closed inquiries and completed
  reservations only when the corresponding model policy allows it.

The two mixed historical queues show the newest 25 cards, state when the
display is a recent overview, and direct a user to the linked authoritative
record. Counts remain based on the full authorized query.

An accepted quotation, a verified receipt, and a satisfied reservation-payment
threshold remain **uncommitted**. Operational capacity is committed only by
the existing Administrator confirmation workflow. The wording deliberately
repeats this boundary in the workspace, Dashboard, Event Calendar and Finance
views.

## Finance and event review

The payment screen separates work that needs Administrator verification from
immutable financial history. Recording an offline payment is a contextual,
collapsed operation; it does not imply automatic verification or reservation
confirmation. Event Calendar has distinct Awaiting Confirmation, Confirmed
Events and Completed Events views. Confirmed capacity is not presented as an
inquiry/quotation/payment consequence, and completed events retain their
historical allocation.

## Catalog, pricing and access clarity

Add-on service cards and service details explain the selected service behavior
in customer language:

- **Sold by Package** retains package inclusions and customer choices.
- **Packed Meals** retains valid uniform/split group rules.
- **Fixed Bundle** permits the frozen inclusions only.
- **Sold Individually** uses independently published Food Item pricing and
  minimums.

The summary is explanatory only. Stable `behavior_type` codes continue to
select backend behavior; editable service names do not.

Team & Access now explains the distinction between Administrator, permission-
based Staff, and inactive accounts. Business Policies explains that changes
apply to future decisions while Published packages, issued quotations,
verified payments and confirmed reservations preserve their historical
snapshots. These descriptions do not grant any additional capability.

## Accessibility and responsive behavior

- Sidebar and mobile navigation use labelled navigation regions, expandable
  groups, `aria-expanded`, and `aria-current`.
- Queue and event view selectors are horizontally scrollable inside their own
  regions at narrow widths rather than forcing document-level overflow.
- Event tables may scroll horizontally inside their container on narrow
  screens while preserving readable columns.
- Permission-denied actions are omitted or explained using the existing
  backend-derived capability props; frontend visibility is not a substitute
  for policy enforcement.

## Deliberate boundaries

- No schema, migration, ERD, financial, availability, pricing or lifecycle
  change belongs to this presentation refinement.
- No new global case status, generic workflow engine, repository layer, or
  parallel authorization scheme is introduced.
- The Customer Requests workspace is an operations dashboard, not a complete
  replacement for detailed request, quotation, payment, reservation,
  cancellation, or audit screens.
- Dark mode remains deferred. The application is intentionally light-only.
