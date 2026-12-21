# Hot Rocks production launch

Plan prepared 20 December 2026. **Launch blocked.** This is a checklist for the first release, not evidence that the production changes have been deployed. Tick an item only after verification. Record the date, operator, commit, run link and result in the release log below. Keep customer records, Excel files, backups and secrets outside this public repository.

## Agreed scope

Replace WordPress with Astro at https://thehotrockssauna.co.uk/ and redirect www to the same path and query. Retire preview after verification. Keep [Studio](https://sanity.thehotrockssauna.co.uk/) and [Schedule](https://schedule.thehotrockssauna.co.uk/manage-bookings) on their own hosts. One reservation per checkout. Jacek keeps the old reservations in Excel. No automated import planned. Schedule sends booking messages, Stripe sends receipts. The owner issues refunds in Stripe. Keep a verified offline backup instead of operating a second WordPress site.

## 1. Protect earlier reservations — owner and release operator

[Owner instructions for adding weekends, events and Excel reservations](owner-calendar.md). An empty calendar is acceptable at release. Apply the inventory checks below before opening affected dates for sale. Existing customer commitments still need to be accounted for before retiring WordPress.

**Current owner controls** (checked against the repository, verify on the installed version). Do the rehearsal with test data. Enter real commitments only in the production calendar with public checkout disabled separately.

1. Sign in to [Manage bookings](https://schedule.thehotrockssauna.co.uk/manage-bookings). Choose **Date → View date**. Match service, resource, UK time and duration against Excel. For an empty weekend, check the template before using **Create weekend**. This publishes multiple starts. Add individual missing starts for an existing weekend.
2. To stop all new sales for one start, select **Close sales**. **Reopen** reverses it. Closing does not create guest occupancy on overlapping starts.
3. For an actual reservation on an open future start, expand **Manual bookings**. Enter **Name**, **Email**, **Guests** and the true **Payment** status. Select **Record booking** once. Check the manual list, booked count and overlapping availability. This uses the current ticket price and creates no Stripe charge. Use **Cancel without refund** only to release a cancelled reservation. **Mark paid** updates the record and does not collect money.
4. Existing choices are **Cash received**, **Transfer received** and **Due on site**. None describes an earlier Stripe payment. Do not invent customer details or mislabel payments. Manual entries can generate booking messages. Keep previous-system guests out of new notifications unless deliberately agreed.
5. For a non-overlapping start only, **Edit session → Tickets → Save session** changes total ticket supply. Example with one guest per ticket and no other adjustments, 15 original tickets less 4 Excel-only places means set **11**. If 2 of those 11 already sold online, 9 remain. Never also enter the same four manually. For zero remaining use **Close sales**. A group ticket may cover several people. Never use this shortcut as a shared occupancy record.

- [ ] Owner supplies final counts by service, date, time, duration and group size. Record a unique reference, action taken and check mark per Excel row. Include private hires, vouchers, pending payments and cancellations.
- [ ] Verify the new **Reserve places** control after deploying Schedule. For each Excel booking, open the exact start → **Reserve places** → enter **Guests** and a unique **Reference** such as the Excel row number → **Reserve places**. Check the reserved count and all overlapping availability. Do not also reduce Tickets. Select **Release places** on the matching row to undo. If this control is missing, keep unresolved overlaps closed.
- [ ] Rehearse a partial group, a fully booked start, overlapping starts and a cancellation. Compare public remaining capacity with the private worksheet. Reconcile changes again after old sales stop. Never reopen an affected start with unexplained differences.

## 2. Prepare Schedule and Stripe — developer and Jacek

Use the [private activation procedure](maintenance.md#schedule-production-activation) after deploying and testing the adapter. A key change invalidates previous verification. Opening sales is a separate step.

- [ ] Developer verifies deployed PHP version, adapter revision, dated inventory, database backup and restore, private configuration, admin login, anonymous denial and both minute jobs. Check scheduler and reconciliation worker logs. Never run empty-install, migration, seed or reset commands on production.
- [ ] Continue development in the existing sandbox. Separate test records, checkout attempts, mail queues and inventory from production. Remove the unconditional sandbox override. Use one private server configuration for checkout, webhook and worker. Keep sales disabled independently of credentials.
- [ ] Implement matching environment checks in application.php, config.php, checkout.php, final-checkout.php, final-webhook.php and reconciliation paths. Reject missing or mixed credentials, wrong account, wrong event mode, invalid signatures and mismatched amounts or currency. Preserve manual capture, expiry and idempotent retries. Verify no sandbox fallback in live mode.
- [ ] Allow the exact production browser origin https://thehotrockssauna.co.uk and return to /book/ with booking and checkout parameters intact. Reject preview against live inventory. Verify allowed and rejected origins and preflight requests. Keep payment secrets off Astro, Sanity and build artifacts.
- [ ] Jacek opens [Stripe Team](https://dashboard.stripe.com/settings/team) for the business account and invites the operator with only required access, or performs live setup himself. Confirm business identity, GBP payments, charges and payouts enabled. Leave existing WordPress keys and webhook intact during transition.
- [ ] In the business Dashboard select live mode. Under **Developers → API keys** create a dedicated restricted server key. Validate permissions for the actual Checkout Sessions, PaymentIntents, reconciliation and refund reads. Store directly in the private Schedule secret store outside public_html. Do not send keys in chat.
- [x] Created **Hot Rocks Schedule Production** in live Workbench on 21 December 2026. Verified Disabled, Your account, Snapshot, https://schedule.thehotrockssauna.co.uk/hot-rocks-booking-webhook.php and checkout.session.completed, checkout.session.expired, charge.refunded, refund.created, refund.updated and refund.failed.
- [ ] Follow the [private Stripe check](maintenance.md#stripe-preparation-without-opening-sales). Keep the live destination disabled until Schedule has live settings, the matching signing secret and closed sales. Then enable and verify signed delivery before launch.
- [ ] Prepare production mode, account binding, origin, callbacks and secret slots in advance. Switching accounts should require only installing the live server key and webhook signing secret and reloading configuration after setup. Verify the effective account and mode from both web and worker processes without logging secrets. Never test with real card details.
- [ ] Owner performs refunds in Stripe. Verify full, partial and failed refund handling, payment status synchronisation and separate cancellation decisions. Prevent duplicate releases of capacity. Reconcile older WordPress refunds against Excel separately.

References: [Stripe team](https://docs.stripe.com/get-started/account/teams), [keys](https://docs.stripe.com/keys-best-practices), [testing](https://docs.stripe.com/testing), [go-live checklist](https://docs.stripe.com/get-started/checklist/go-live).

## 3. Prove checkout and email — developer and owner

- [x] Confirm the business sender. The owner selected **contact@thehotrockssauna.co.uk** on 20 December 2026. It matches Sanity.
- [ ] Configure authenticated business sending, reply address and delivery monitoring. Verify SPF, DKIM and DMARC alignment without disrupting existing mail. Replace preview-only logging with delivery, retry and deduplication. Never replay test messages. Verify per-payment Stripe receipts without changing global email settings.
- [x] Verify sandbox block, duplicate prevention, overlapping capacity, release, Stripe Checkout creation and cancellation with rollback. See [server checks](booking-verification.md).
- [ ] Remove test-only wording from live Stripe product names and errors. Keep the sandbox label in test mode.
- [ ] In sandbox exercise successful capture, authentication, decline, browser closed before return, cancellation, timeout, late and duplicate webhooks, invalid signatures, worker recovery, last-place contention, discounts including zero total and refunds. Confirm one correct reservation and balance per success, no charge or leaked hold on failure.
- [ ] Send confirmations, changes, cancellations and reminders to controlled inboxes. Check actual receipt, UK time, reference, links and no duplicates. Verify owner access to sales and support procedures.

## 4. Prepare GitHub releases — maintainer

- [ ] Reconcile local changes with remote main without overwriting local work. Confirm reviewed commit contains all Schedule files. Confirm rollback artifact availability.
- [x] Resolve [preview upload failure](https://github.com/ppasternak426/hot-rocks/actions/runs/50601866932) by verifying a fresh upload and served build. A skipped polling job is insufficient.
- [ ] Create separate production environments and scope Hostinger secrets. Move Studio off the shared preview environment before retiring it. Keep Studio bundled, with SPA fallback and noindex. Check signed-in /structure and editor access to mdwbejwr / production. Review stale CORS origins.
- [ ] Replace preview workflow with supervised first release, then automatic main pushes for source, public assets, dependencies, lockfile, build config and workflow changes. Keep main-only manual redeploy and 15-minute published Sanity revision polling against production. Test pause switch across all triggers and prevent stale queued releases.
- [ ] Require frozen Bun install, bun run check and production build with PUBLIC_BOOKING_API_URL=https://schedule.thehotrockssauna.co.uk/hot-rocks-booking.php. Verify root site URL, generated booking endpoint, revision, homepage, 404 and deployed bytes. Remove blanket noindex only on public pages. Keep last verified artifact and alert on failure.
- [ ] Configure separate manual Schedule workflow from main with required reviewer, pinned revision and serial deployments. Verify restricted Hostinger SSH access and host key first. Lint PHP and run php integrations/event-schedule/check-bookings.php. Stage private adapter and public entry files separately, preserve secrets and database, verify routes and workers and rehearse rollback. If transport is unavailable use a reviewed manual release. Never upload the private adapter as a static site.
- [ ] Test Sanity publish, update and removal in rehearsal. Verify homepage, events, sessions, request-only links, hidden offers, prices and media. Verify changing Schedule dates updates availability without a rebuild. Confirm Studio deployment cannot overwrite Astro or Schedule.

## 5. Rehearse and switch — owner and release operator

- [ ] Verify Hostinger document roots, TLS, www, DNS records and mail records. Prefer a reversible root switch. Change DNS only if needed and explicitly authorised. Preserve Schedule, Studio, MX and TXT records. Rehearse restoration privately from WordPress files and database.
- [ ] Check mobile and desktop booking, keyboard, focus, errors, terms acceptance, privacy, cancellation policy, voucher handling, map, phone, email and social links. Obtain owner approval for content, prices, guest limits, any dates already planned and any differences from the old checkout.
- [ ] Inventory legacy links, including old email and payment callbacks. Test /gallery/, /terms/, /about-us/ to /sessions/ and homepage fragments #book, #health, #about, #contact and #faq. Preserve fragment targets in the homepage because redirects cannot inspect them. Verify canonical URLs, robots, sitemap, analytics if present and 404 responses.
- [ ] Obtain explicit cutover approval. Pause automatic releases and editorial changes. Stop old sales, settle in-flight payments, take and verify final protected backup, reconcile Excel and check production capacity. Keep the new checkout closed during this step.
- [ ] Confirm live account, webhook, workers, mail delivery and rollback readiness. Deploy reviewed Astro artifact, verify apex and www paths and query strings, then open only reconciled inventory. Stop if any gate fails.
- [ ] Verify public pages and availability from a signed-out browser. Monitor the first genuine order through capture, webhook, owner view, remaining capacity, email and receipt. Re-enable automatic releases, verify a real content update, redirect preview and retire WordPress after checking legacy dependencies. Retain the protected backup. Update [maintenance](maintenance.md).

## Recovery — release operator

- [ ] On payment mismatch, overselling, broken checkout or missing confirmations, pause deployments and new sales. Keep reconciliation and webhook processing available. Record affected references privately and notify the owner.
- [ ] Restore the last compatible release or the verified WordPress backup with sales disabled. Preserve all new orders and payments. Never overwrite live sales with an earlier snapshot. Reconcile both systems and Excel before reopening one checkout with owner approval.

## Release log

| Date        | Gate    | Operator | Commit or run                                                                        | Evidence and result                                                                          |
| ----------- | ------- | -------- | ------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------- |
| 20 Dec 2026 | Sandbox | Codex    | [115](https://github.com/ppasternak426/hot-rocks/actions/runs/50671361406) · 7adab2c | Astro deployed. Schedule tested separately with rollback. [Results](booking-verification.md) |
