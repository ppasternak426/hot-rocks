# The Hot Rocks Sauna production launch

**Published and opened for sales on 23 December 2026.** The current status below supersedes the earlier rehearsal notes. Keep customer records, backups and secrets outside this public repository.

## Cutover checklist

- [x] [Production site](https://github.com/ppasternak426/hot-rocks/actions/runs/51308973427) built and published 6b93287. The live route check passed. All 24 sitemap pages matched the candidate and 36 redirect cases passed. The old WordPress login and admin URLs returned 404.
- [x] Preserved the original WordPress directory and database. Verified the private recovery folder and a restricted compressed export of 65 tables after the production upload. No restore drill was performed.
- [x] Verified the production calendar, live Stripe destination, activation checks, delivery to the operator inbox, apex CORS and preview rejection. No live charge, refund or signed live delivery was tested.
- [x] Enabled auto publication and verified the variables. Retired preview with a path and query preserving 301. Checked a fragment in Chrome. Studio remains available.
- [x] Reconciled the archived bookings, protected places, timetable and approved voucher manifest. Verified the deployed management modules and LIVE permission summary. Jacek approved both published policies. See [production audit](booking-verification.md).
- [x] On 23 December 2026 the original Sanity webhook reached the [skipped preview workflow](https://github.com/ppasternak426/hot-rocks/actions/runs/51310808196). Retargeted it to production. Publishing “Meet Jacek and Andrea!” at 10:40:13 UTC triggered the [production deployment](https://github.com/ppasternak426/hot-rocks/actions/runs/51311823047) at 10:40:15. Verified the new heading and revision on /about/ and /content-revision.txt.
- [x] Restored “Meet Jacek and Andrea” in Sanity at 10:41:28 UTC. The [automatic restoration](https://github.com/ppasternak426/hot-rocks/actions/runs/51312062762) started at 10:41:30. Both builds and uploads passed. Verified the original heading and matching new revision with and without a query string. The public catalogue still returned zero services.
- [x] Verified the [main release](https://github.com/ppasternak426/hot-rocks/actions/runs/51428104720) for the legal pages.

### Readiness and release decision

- [x] [Last-use voucher contention and simulated refund](booking-verification.md) passed in an isolated MySQL instance.
- [x] [Private production backup and isolated restore](booking-verification.md) verified. Protected starts, voucher totals, scheduled jobs, public release and closed checkout checked on 23 December 2026.
- [x] Sales opened with explicit approval. Public availability matched all 287 intended starts. Both protected Communal starts and the protected Forest View start remained closed. First genuine payment and delivery checks remain outstanding.

Rehearse any further payment or refund tests only in a Stripe sandbox with test credentials and synthetic data. [Stripe testing rules](https://docs.stripe.com/testing#use-test-cards) prohibit live-mode testing with real payment details.

### First genuine LIVE reservation

At 21:07 UTC on 23 December 2026, Schedule Sales showed no orders for upcoming events across all schedules. The active production Stripe destination had no event deliveries. No online order was available to trigger a confirmation. Recheck after the first genuine order. This observation does not verify webhook processing or SMTP delivery.

1. Approval was granted for this launch. For any future reopening keep public checkout paused until approval. Do not bypass the pause or create a synthetic LIVE booking. A private invitation alone does not make a test purchase genuine.
2. After approval, monitor the first genuine order. Record the booking reference privately. Match the session, guests and net GBP amount in Schedule to the Stripe Checkout Session and PaymentIntent. A zero balance needs no card payment.
3. For a card payment, confirm one capture, a successful signed webhook delivery to the production endpoint, one paid booking, correct remaining capacity across overlapping starts and one confirmation email. Verify these separately. A browser return alone is insufficient.
4. Only refund when due on a genuine order and authorised. Match the request time, reference, amount actually paid and any voucher. Use Manage bookings once. On uncertainty, keep places held and check the existing refund in Stripe before using **Check refund and complete cancellation**. Never repeat a refund to resolve a timeout.
5. After a confirmed full refund check the final status, released places, voucher availability at original expiry and one cancellation message. If results disagree, pause new sales while keeping webhook and worker reconciliation active.

### Historical preflight · 23 December 2026

- [x] [Build only](https://github.com/ppasternak426/hot-rocks/actions/runs/51287646236) on 66c6a48 passed. Publish skipped. Archive SHA256 `9a466efd4e28b1a57dd4c9325662a743e5170ab6150e5411f20ee62c872ef085`. Extracted files matched run 51183321501. Local Apache served 24 pages and passed 36 redirect cases, www and 404.
- [x] Rechecked WordPress future bookings and held payments. Repeat at freeze. Keep the reconciliation private. hPanel offered the apex website and database backup dated 22 December 22:30. The separate file archive remains outside the web root with mode 0600.
- [x] Both Schedule jobs showed recent minute runs. Laravel reported the queue completed. The booking worker had no console output. Verified its stored messages separately. See [sandbox results](booking-verification.md).
- [x] Confirmed both Stripe destinations list the required six events. The live destination is disabled. The dedicated key shows Checkout Sessions and Payment Intents write, Accounts, Charges and Refunds, and Webhook Endpoints read. Live writes remain untested.
- [ ] Verify apex-only deployment and rollback, legacy voucher handling, separate production data and closed-sales activation before publishing. No change to DNS, WordPress, production webhook or release gates.

### Completed in rehearsal

- [x] Deployed the no-reply adapter to Schedule with sales closed in the pending configuration. Gmail received standalone HR22NR from no-reply with contact as Reply-To. SPF, DKIM and DMARC passed. Automated order delivery remains unverified.
- [x] The server repeated all 13 sandbox checks including cancellation and rollback. Stripe live reads passed with the endpoint disabled. The pre-test counts showed one dated record, one historical checkout, no unfinished attempts and no manual entries. The public sandbox catalog returned zero services. Reconcile the dated record before opening sales.
- [x] [Production rehearsal](https://github.com/ppasternak426/hot-rocks/actions/runs/51181720297) archived the site without publishing. Apache testing revealed four fragment redirects that misplaced query strings. The release verifier now checks the private session redirect.

- [x] [Hostinger read check](https://github.com/ppasternak426/hot-rocks/actions/runs/51092670070) confirmed the apex is visible. hPanel lists the apex as WordPress and Schedule, Studio and preview as separate PHP/HTML sites. Upload permission is untested. The static upload overwrites files. Keep APEX_READY unset until a reversible destination is verified.
- [x] Requested the website archive by email. Hostinger confirmed preparation started. Delivery, offline storage and restoration are unverified.
- [x] Gmail reported SPF, DKIM and DMARC PASS on HR22D from booking@thehotrockssauna.co.uk. This covers the test message only.
- [x] Ran the offline PHP booking checks locally. Schedule checks run on adapter changes, and production builds repeat them. Neither deploys the PHP adapter.

- [x] Created a Hostinger backup. Under **thehotrockssauna.co.uk → Files → Backups → Restore and download → Website backup**, hPanel offered files and database dated **2026-12-22 11:28**. Email and plugin backup archives are excluded. This is a provider copy, not a restored or offline copy.
- [x] Created [hostinger-production](https://github.com/ppasternak426/hot-rocks/settings/environments) restricted to main. [Production build](https://github.com/ppasternak426/hot-rocks/actions/runs/51035433229) succeeded, retained the archive and skipped publish. [Preview deployment](https://github.com/ppasternak426/hot-rocks/actions/runs/51035433331) succeeded. The local production check validated 24 canonical pages, internal links, the booking endpoint and the separate noindex 404.
- [x] Preview and Studio /structure returned 200 with noindex. A missing preview URL returned 404. Schedule returned dated inventory to preview and rejected the apex and an unrelated origin with 403 as expected in sandbox. Webhook GET returned 405. WordPress www redirected /gallery/?check=1 to the same path and query on the apex.
- [x] Confirmed fresh live Stripe reads, disabled destination, synthetic signature handling, SMTP authentication and inbox delivery of HR22D. The sandbox transaction passed all 13 checks and rolled back. No live charge, signed delivery or automated paid-order email was exercised.

### Before approving the switch

1. **Owner** — Use phone, email and directions instead of WPForms 109. Defer Omnisend. Preserve historic submissions and consent records privately. Check analytics, other reCAPTCHA dependencies and legacy vouchers. WordPress loads MotoPress appointment forms, Bookly assets and Stripe. Inventory actual callbacks, confirmation links and remaining obligations with the owner before disconnecting anything. Do not remove WunderBook access.
2. **Operator** — Review the [redirect map](../scripts/production.py). Keep /terms/ and /gallery/. Test /about-us/, /elementor-139/, historical services and category links. The homepage retains #book, #about and #contact and routes #health, #faq and #content in the browser. Review old employee, test service, test location and Elementor landing pages for inbound links. Leave unmapped obsolete pages as 404 unless an appropriate replacement exists.
3. **Owner** — On 23 December the operator was asked to leave offline backup and isolated restore checks to the owner. Neither was independently verified. Confirm files, database, login, media and old reservations. Verify the backup can be restored without touching Schedule or Studio. Hostinger limits manual backups to one per 24 hours. Take a final export after freezing sales.
4. **Operator** — The production token is stored in hostinger-production. Repeat Check Hostinger access on main after token rotation. This does not confirm upload permission. Verify the hosting plan can serve a static apex and honour .htaccess without deleting the original site, database, mail or subdomains. Rehearse on isolated hosting. Keep APEX_READY unset if the target is still WordPress. Rehearse a successful sandbox payment and signed delivery, refund and cancellation on the current release.
5. **Operator** — Run Production site on main with publish unchecked. Download the exact candidate, record its commit and revision, check mobile and desktop and agree a rollback window. Reconcile WordPress bookings and Excel, freeze editorial changes and stop old sales only after explicit approval.

### During the approved window

1. Set SITE_RELEASE_MODE to paused and cancel pending and active site runs. Capture the final WordPress export and settle pending transactions. Confirm the new Schedule database is isolated from sandbox records. Keep customer mail and sales closed.
2. Complete [private activation](maintenance.md#private-configuration-and-verification), enable the dedicated webhook only when the matching live handler is ready, verify genuine signed delivery and confirm the authorised delivery email. Keep sales_open false. Check preview origin is rejected and apex catalog returns 200 with matching CORS. An empty dated catalog is allowed.
3. Prepare the separate static destination and fallback. Set SITE_RELEASE_MODE to manual and APEX_READY to true in [Actions variables](https://github.com/ppasternak426/hot-rocks/settings/variables/actions). Dispatch [Production site](https://github.com/ppasternak426/hot-rocks/actions/workflows/production.yml) on main with publish checked. This rebuilds current published content. Compare revision and commit to the rehearsal. Monitor upload and verification. Do not enable automatic deployment on a failure.
4. Check HTTPS, www, old links with queries and fragments, sitemap, robots, 404, booking, policies, phone, mail, map, Studio and Schedule. Confirm email DNS is unchanged. Set SITE_RELEASE_MODE to auto after acceptance. Verify a controlled Sanity change and revert it. Retire preview with a path-and-query preserving redirect only after acceptance. Keep the Studio environment.
5. Open sales separately only for reconciled inventory. Monitor the first genuine booking through Stripe capture, webhook, receipt, confirmation, remaining places and owner view. Empty inventory does not block the public launch.

### Rollback sequence

1. Set SITE_RELEASE_MODE to paused, unset APEX_READY, cancel outstanding runs and set sales_open false. Leave the worker and live webhook running for existing payments.
2. Preserve post-switch orders and logs privately. For a static regression restore the last verified site.tar.gz including .htaccess to the static root. For a first-launch failure switch back to the preserved WordPress root or restore the verified matching website and database backup with old sales disabled. Never restore the whole hosting account over Schedule, payments or mail.
3. Verify apex, www, HTTPS and contact routes. Reconcile Stripe, both booking ledgers and Excel before reopening one checkout. Record the incident, restored revision and owner approval.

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
- [ ] Continue development in the existing sandbox. Separate test records, checkout attempts, mail queues and inventory from production. Verify the production configuration overrides sandbox defaults. Use one private server configuration for checkout, webhook and worker. Keep sales disabled independently of credentials.
- [ ] Verify matching environment checks in application.php, config.php, checkout.php, final-checkout.php, final-webhook.php and reconciliation paths. Reject missing or mixed credentials, wrong account, wrong event mode, invalid signatures and mismatched amounts or currency. Preserve manual capture, expiry and idempotent retries. Verify no sandbox fallback in live mode.
- [ ] Allow the exact production browser origin https://thehotrockssauna.co.uk and return to /book/ with booking and checkout parameters intact. Reject preview against live inventory. Verify allowed and rejected origins and preflight requests. Keep payment secrets off Astro, Sanity and build artifacts.
- [ ] Jacek reviews operator permissions in [Stripe Team](https://dashboard.stripe.com/settings/team). Confirm business identity, GBP payments, charges and payouts enabled. Leave existing WordPress keys and webhook intact during transition.
- [x] Installed the restricted live key privately and verified account, Checkout Sessions, PaymentIntents and refund reads. Write operations remain unverified. Do not send keys in chat.
- [x] Created **Hot Rocks Schedule Production** in live Workbench on 21 December 2026. Verified Disabled, Your account, Snapshot, https://schedule.thehotrockssauna.co.uk/hot-rocks-booking-webhook.php and checkout.session.completed, checkout.session.expired, charge.refunded, refund.created, refund.updated and refund.failed.
- [ ] Follow the [private Stripe check](maintenance.md#stripe-preparation-without-opening-sales). Keep the live destination disabled until Schedule has live settings, the matching signing secret and closed sales. Then enable and verify signed delivery before launch.
- [ ] Prepare production mode, account binding, origin, callbacks and secret slots in advance. Switching accounts should require only installing the live server key and webhook signing secret and reloading configuration after setup. Verify the effective account and mode from both web and worker processes without logging secrets. Never test with real card details.
- [ ] Owner performs refunds in Stripe. Verify full, partial and failed refund handling, payment status synchronisation and separate cancellation decisions. Prevent duplicate releases of capacity. Reconcile older WordPress refunds against Excel separately.

References: [Stripe team](https://docs.stripe.com/get-started/account/teams), [keys](https://docs.stripe.com/keys-best-practices), [testing](https://docs.stripe.com/testing), [go-live checklist](https://docs.stripe.com/get-started/checklist/go-live).

## 3. Prove checkout and email — developer and owner

- [x] Confirm the business sender. Use **no-reply@thehotrockssauna.co.uk** for reservations. The mailbox is active. The adapter directs replies to the public contact address **contact@thehotrockssauna.co.uk**.
- [ ] Install the new private SMTP password and update the staged sender per [maintenance](maintenance.md#private-configuration-and-verification). Deploy the updated Schedule adapter. Verify the configured SMTP sender and reply address in the production worker and enable delivery monitoring. Verify SPF, DKIM and DMARC alignment without disrupting existing mail. Replace preview-only logging with delivery, retry and deduplication. Never replay test messages. Verify per-payment Stripe receipts without changing global email settings.
- [x] Verify sandbox block, duplicate prevention, overlapping capacity, release, Stripe Checkout creation and cancellation with rollback. See [server checks](booking-verification.md).
- [ ] Verify live Stripe product names and errors contain no test-only wording. Keep the sandbox label in test mode.
- [ ] In sandbox exercise successful capture, authentication, decline, browser closed before return, cancellation, timeout, late and duplicate webhooks, invalid signatures, worker recovery, last-place contention, discounts including zero total and refunds. Confirm one correct reservation and balance per success, no charge or leaked hold on failure.
- [ ] Send confirmations, changes, cancellations and reminders to controlled inboxes. Check actual receipt, UK time, reference, links and no duplicates. Verify owner access to sales and support procedures.

## 4. Prepare GitHub releases — maintainer

- [ ] Reconcile local changes with remote main without overwriting local work. Confirm reviewed commit contains all Schedule files. Confirm rollback artifact availability.
- [x] Resolve [preview upload failure](https://github.com/ppasternak426/hot-rocks/actions/runs/50601866932) by verifying a fresh upload and served build. A skipped polling job is insufficient.
- [ ] Keep hostinger-preview until Studio has its own environment. Keep Studio bundled, with SPA fallback and noindex. Check signed-in /structure and editor access to mdwbejwr / production. Review stale CORS origins.
- [ ] Verify the configured supervised first release, then automatic main pushes for source, public assets, dependencies, lockfile, build config and workflow changes. Keep main-only manual redeploy and 15-minute published Sanity revision polling against production. Test pause switch across all triggers and prevent stale queued releases.
- [ ] Verify the release log shows frozen Bun install, bun run check and production build with PUBLIC_BOOKING_API_URL=https://schedule.thehotrockssauna.co.uk/hot-rocks-booking.php. Verify root site URL, generated booking endpoint, revision, homepage, 404 and deployed bytes. Remove blanket noindex only on public pages. Keep last verified artifact and alert on failure.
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

| Date        | Gate       | Operator | Commit or run                                                                            | Evidence and result                                                                          |
| ----------- | ---------- | -------- | ---------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| 20 Dec 2026 | Sandbox    | Codex    | [115](https://github.com/ppasternak426/hot-rocks/actions/runs/50671361406) · 7adab2c     | Astro deployed. Schedule tested separately with rollback. [Results](booking-verification.md) |
| 23 Dec 2026 | Sandbox    | Codex    | [Build](https://github.com/ppasternak426/hot-rocks/actions/runs/51287646236) · 66c6a48   | Hosted checkout and refund tested. Apex unchanged.                                           |
| 23 Dec 2026 | Production | Codex    | [Publish](https://github.com/ppasternak426/hot-rocks/actions/runs/51308973427) · 6b93287 | Astro live, preview redirected, sales closed.                                                |
