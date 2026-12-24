# Maintenance and integration context

This guide records the redesign setup for future maintainers and agents, including checks from 26–27 November 2026. Update it when integrations, access requirements or deployment procedures change. Date new verification and keep secret values and personal booking data out of the repository.

## Latest production controls · 23 December 2026

Sales opened on 23 December 2026 with explicit approval. Only sales_open changed. The private file retained mode 0600. The public catalogue returned eight services and all 287 planned starts. Prices and remaining capacities matched the timetable and legacy reservations. The three closed starts on 27 December remained absent. Communal availability and a seven-guest total of £108.50 matched in desktop Chrome and a 390 by 844 browser viewport. No checkout was submitted. Monitor the first genuine order for capture, signed delivery and email.

The [closed production audit](booking-verification.md) supersedes historical rehearsal notes. Use the [owner guide](owner-calendar.md) or [print version](owner-bookings.pdf). The 287 timetable starts are open for booking, subject to availability. Never reopen the three protected starts on 27 December in bulk. Check the quantity when creating another Candlelight event.

The restricted LIVE key now has Write for Charges and Refunds, Checkout Sessions and Payment Intents. Accounts and Webhook Endpoints / Event Destinations have Read. Stripe groups charge and refund writes. Do not grant unrelated access. Confirm the summary after any rotation. Configuration alone does not prove a successful payment or refund.

The public favicon uses the existing logo embedded in /favicon.svg with an ICO fallback. Refresh both link versions when replacing the artwork. Keep the apple touch icon in sync.

## Schedule database recovery

The 23 December 2026 pre-opening export passed a separate [restore drill](booking-verification.md). This snapshot covers the database only. Keep the matching application version, private configuration, credentials and any uploaded files separately protected. A database export does not roll back Stripe or email.

1. Select the Schedule website in hPanel. Verify the production database name against the private configuration before opening phpMyAdmin. Export SQL for all tables with structure and data. For an active service use a consistent snapshot and account for concurrent worker writes.
2. Keep the export outside Git, shared folders and web roots. Use a private directory on encrypted storage, restrict the SQL and SHA-256 manifest to the owner and verify the checksum before use.
3. Restore only into an empty isolated instance with networking, workers and outbound integrations disabled. Check every table, reconcile starts, blocked capacity, voucher limits, sales, outstanding checkouts and redemptions against the snapshot time. Stop the instance and remove the temporary data afterwards.
4. Production recovery requires separate approval. Preserve current data first and account for orders, vouchers, messages and Stripe changes since the snapshot. Never overwrite newer transactions with a pre-opening export.

## Calendar and contact updates · 23 December 2026

Schedule now contains dated sessions from the owner’s timetable. Do not regenerate existing weekends. Some closed entries protect legacy bookings only. Check these before using any bulk reopen action. Preserve the blocks when editing times. Blocks use no customer details and do not trigger payments or mail. Only the owner-approved timetable supplies new dates.

The public API uses the earlier of four calendar months from today in Europe/London (exclusive end, clamped to the last day of the target month) and the Sanity daysAhead limit, now 123. A paused live configuration returns an empty catalogue and no dates. Existing payment reconciliation continues. Production defaults are 10 minutes for regular sessions and 24 hours for Forest View. Lough View remains contact-only. Each email links to contact@thehotrockssauna.co.uk and the contact page. The same address remains the Reply-To destination.

## Booking emails · 23 December 2026

The Hot Rocks Sauna sends multipart HTML and plain text through the existing Schedule worker. The private adapter uses booking-email.php for rendering, preview-messages.php for booking data and delivery history, and activation.php for SMTP. Deploy these together outside public_html under the worker lock. Preserve the private settings and delivery history. Run php check-email.php for offline checks. Pass Confirmed, Changed, Reminder or Cancelled as an argument to print a sample HTML email without sending it.

The four marked samples arrived in the operator Gmail inbox. The production worker check ran against empty booking tables with sales closed. Samples exercised rendering and SMTP, with no sale, payment or customer delivery. Verify live order data on the first authorised booking. The worker uses local session times, captured totals or manual payment records and recorded refunds. Cancellation alone does not confirm a refund. Keep the address, map, packing list and towel fee in sync with approved business information.

## Release controls as of 23 December 2026

**Initial cutover before sales opened.** [Production release](https://github.com/ppasternak426/hot-rocks/actions/runs/51308973427) deployed 6b93287. SITE_RELEASE_MODE is auto and APEX_READY is true. Both www and preview redirect to the apex with HTTP 301. Keep hostinger-preview for Studio. Do not run a preview deployment over its redirect.

Schedule uses a separate production database with The Hot Rocks Sauna calendar assigned to the administrator. At cutover the live Stripe destination was active, sales_open was false and verified_digest was approved on 23 December 2026 after the operator received the SMTP check and confirmed the signing secret source and absence of rotation. The server matched the configured signing secret to the private staged copy, checked the active destination, at activation found no orders or manual entries and verified approval after writing. The temporary cron entry was removed. The regular worker ran again with no console output. Stripe showed no LIVE deliveries. GET returned 405 and an unsigned POST returned 400. A genuine signed LIVE delivery and a customer booking message remain unverified. The activation check reached Gmail. The public catalogue returned no dates. Never remove the live settings to pause sales. The historical sandbox notes below describe earlier states.

The initial schema creation succeeded but the first insert transaction rolled back with SQLSTATE 23000. For a clean import, insert the administrator with a null default_role_id, then the owned role and membership. Set the default calendar inside the same transaction. The follow-up verified all 148 tables and committed the owner, membership, migration metadata and dated settings without test orders or sessions. Keep the two databases separate.

For rollback, pause publication, disable APEX_READY and stop pending jobs. Preserve the current public root before restoring the original WordPress directory from the private recovery folder beside public_html. Keep the matching database and the separate final SQL export private. Reconcile payments before reopening bookings. Purge only the main domain CDN and check the apex, booking links and redirects. A full account restore risks overwriting Schedule and Studio.

Use the Schedule website selector in hPanel before opening phpMyAdmin. For read-only verification, select only the sale status, event date, finished flag, test session prefix check and refund state. Scope message checks to the synthetic sale. Avoid exporting the full checkout or customer table. The older closed communal start on 18 December and its paid checkout were confirmed as sandbox via the Stripe session prefix. Older visits can lack the live flag. The worker treats these as sandbox. Preserve test history separately from production.

See the [23 December rehearsal](booking-verification.md). Use Manage bookings for online orders. If a refund was initiated outside Schedule, verify its status and reconcile the existing refund before releasing inventory. Never repeat the payment operation.

See [launch checklist](production-launch.md#cutover-checklist) for the ordered switch and recovery procedure. Production builds use Astro at the apex, not the preview build. The separate Studio workflow still uses hostinger-preview. Do not delete that environment when retiring the public preview URL.

The [Production site workflow](../.github/workflows/production.yml) uses repository Actions variables. With SITE_RELEASE_MODE unset or preview, pushes can build production artifacts but only the preview is published. With auto, relevant main pushes and the Sanity production webhook deploy to the apex. A scheduled check every 15 minutes catches missed changes and may be delayed by GitHub. Before using manual mode, disable the Sanity webhook because GitHub treats its requests as manual dispatches with publish checked. Re-enable the webhook when returning to auto. A manual dispatch with publish unchecked only builds. With paused, both site workflows skip new work. Cancel queued or running releases as well, since variable changes do not stop an existing job. Studio and Schedule have independent release procedures.

Production upload also requires APEX_READY=true, the hostinger-production environment secret HOSTINGER_API_TOKEN, a current main commit, a matching Sanity revision and Schedule CORS for the apex. Keep both production gates disabled during recovery. When retrying, run the entire workflow to produce an artifact for the new attempt. Preserve the last successful site.tar.gz outside the 30-day artifact window. Sanity polling detects document changes, not changes to appointment dates in Schedule.

## System overview

- The root project is an Astro static site using Bun, TypeScript and Tailwind. `studio/` is a separate Sanity Studio with its own dependencies and lockfile.
- Sanity stores editorial content. The website build reads published content; a content change needs a fresh site build and deployment to appear on the public site.
- The repository contains a booking preview in `integrations/event-schedule/`. Its PHP code connects availability and reservations to Event Schedule and includes Stripe checkout. Sanity sessions are mapped to booking inventory. The seed and configuration identify preview schedules and test data. Code in the repository alone does not establish the current deployed behavior or payment mode.
- GitHub Actions builds and deploys the production site to Hostinger. GitHub Pages has a separate documented build and publishing process.

## Environments and resources

| Resource                                                                     | Purpose and status                                                                                                                      |
| ---------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| [thehotrockssauna.co.uk](https://thehotrockssauna.co.uk/)                    | Production Astro website. WordPress was preserved privately.                                                                            |
| [Astro preview](https://preview.thehotrockssauna.co.uk/)                     | Retired with a permanent redirect to the production website.                                                                            |
| [Sanity Studio](https://sanity.thehotrockssauna.co.uk/)                      | Studio built from `studio/`, hosted on Hostinger and verified in Chrome against the existing Sanity dataset on 26 November 2026.        |
| [Event Schedule](https://schedule.thehotrockssauna.co.uk/)                   | Dedicated Hostinger site and database. Hosts the production calendar and the Stripe LIVE adapter at `/hot-rocks-booking.php`.           |
| `aquatic-paleturquoise-albatross-43.hostingersite.com/hot-rocks-booking.php` | Previous test booking API. Retained for rollback with the matching previous Astro build.                                                |
| [GitHub Pages preview](https://ppasternak426.github.io/hot-rocks/)           | Separate static preview; current deployed version unverified.                                                                           |
| [GitHub repository](https://github.com/ppasternak426/hot-rocks)              | Preview rollout commit `abcee91` was deployed by [GitHub Actions](https://github.com/ppasternak426/hot-rocks/actions/runs/45899886922). |
| [Sanity project](https://www.sanity.io/manage/project/mdwbejwr)              | Project `mdwbejwr`, public dataset `production`. The custom Studio and Astro preview use this dataset.                                  |

On 1 December 2026, hPanel no longer listed the obsolete Astro site `tender-palegoldenrod-porcupine-90.hostingersite.com` or the obsolete Studio site `sunny-mediumvioletred-turkey-87.hostingersite.com`. Both old URLs returned HTTP 403. The custom preview, custom Studio and `aquatic-…` booking backend stayed in service. Hostinger serves the DNS zone and Names.co.uk is the registrar. The hPanel DNS editor works for this external domain even when the connector DNS endpoint denies access.

The connector returned 404 when creating the custom preview site. The signed-in hPanel successfully provisioned all three domains through **Websites → Create site → PHP/HTML website → use existing domain → Start empty**. Hostinger added the corresponding DNS records and issued certificates. Verify public DNS and HTTPS after provisioning. The three new sites send `X-Robots-Tag: noindex`, and Studio and Schedule rely on their own sign-in for editor and admin access.

## Sanity

In **Events**, enter a short description for tiles on the homepage and Events page, and a long description for the event’s own page. Tiles omit the description when the short field is blank. Published events with future start times appear automatically on the homepage in chronological order. The Events page keeps past events and undated listings separately. **Homepage events** controls the message shown when no future dates are published. The old featuredEvents selection is ignored.

Run the Studio locally and check its build using the commands in the [README](../README.md). Schema and Studio changes are separate from website deployment. The README documents a Studio deploy command, but verify the intended Studio and access before using it. On 23 December 2026 the Sanity webhook was redirected from preview to production. In the production dataset, published document creates, updates and deletes trigger **Deploy Astro production to Hostinger**. Drafts and release versions are excluded. The webhook calls GitHub's production.yml dispatch endpoint with `{"ref":"main","inputs":{"publish":"true"}}`. Keep authentication headers private. Check the Sanity delivery log, both jobs in GitHub Actions, the live page and `/content-revision.txt` after a change. A successful webhook response confirms dispatch only.

Edit the About page timeline in **About → Timeline**. Add milestones with a free-text date label, a title, a short description and an optional photo with alternative text. Drag milestones into display order. Review any sample copy and confirm dates before publishing, then rebuild the Astro site to show the timeline.

Build the Hostinger Studio with `bun run build --no-auto-updates` in `studio/` to bundle the locked Studio version. Keep the web root’s single-page fallback to `index.html` and `X-Robots-Tag: noindex`. The Sanity CORS list allows authenticated requests from `https://sanity.thehotrockssauna.co.uk`.

The [Studio deploy workflow](../.github/workflows/deploy-hostinger-studio.yml) builds `studio/` from `main` and targets only `sanity.thehotrockssauna.co.uk`. It uses `HOSTINGER_API_TOKEN` from the existing `hostinger-preview` GitHub Actions environment. After the workflow is on `main`, run **Deploy Sanity Studio to Hostinger** in GitHub Actions. Studio changes on main also trigger the workflow. Run 7 was verified in Chrome. The Astro preview and the Studio use the same Sanity project and dataset. Astro reads published content directly from Sanity at build time, and the preview workflow polls for published changes.

The first auto-updating build served HTML but rendered blank in Chrome. The bundled build loaded the existing project content. For a redeploy, package `studio/dist/` with `index.html` and the hosting rules at the archive root, then verify that `/structure` opens and renders the document list while signed in. An HTTP 200 from the Studio shell alone misses this failure.

On 1 December 2026, the bundled Studio was redeployed through the site’s File Manager. The signed-in session editor showed **Pause online booking** and **Availability notice**. The `/structure` route served the built HTML after switching the web root to an Apache rewrite rule, with `X-Robots-Tag: noindex` still present. The live preview booking page also used the expected `aquatic-…` endpoint, which returned availability for the preview origin.

## Event Schedule and Stripe

### Current setup following the clean install on 14 December 2026

Use the [calendar and Excel instructions](owner-calendar.md), the [earlier owner guide](owner-bookings.pdf) and [verification report](booking-verification.md). The dedicated site runs Event Schedule v1.0.149 with a private adapter. The owner starts at [Manage bookings](https://schedule.thehotrockssauna.co.uk/manage-bookings). The calendar was deliberately left empty. Use Standard Weekend for 31 single starts. The retired recurring setup and the separate aquatic sandbox are historical only.

- Sanity project `mdwbejwr`, dataset `production`. Use one `saunaSession` or `event` per offer. Only published documents with `salesMode == "online"` supply dated inventory. The integration uses a unique, stable slug across both document types. Keep the resource, pricing unit and capacity mode stable after creating starts. Changes to the defaults leave existing prices, quantities and saved weekend templates intact. The template is stored in `hot_rocks_dated_settings`.
- The authoritative content source for bookings is the published GROQ query in `dated-types.php`. The six legacy `ticketedSessionType` documents are unused. The owner never needs to create one. The one-time command `bun run sanity exec seed-bookings.ts --with-user-token` ran in `studio/`. It created two resources, booking settings and added online offers to seven sessions. Avoid rerunning during normal maintenance. A legacy schema and the Studio-managed schema disagreed in the Sanity connector. Verify schema selection before making future connector writes.
- Manage time in Europe/London. Booking settings default to 90 days including today and a ten-minute cut-off. Forest View requires 24 hours. The shared sauna uses a peak occupancy of 15 during each overlap, including manual orders and closed starts. A guided ritual reserves the resource exclusively for up to eight guests. Forest View reserves a different resource with one £125 ticket for 1–8 guests. Sauna & Steak sells up to two £77 packages per start, two guests per order.
- The schedule lock serialises manual orders, online reservations and edits. `hot_rocks_manual` holds manual reservations separately from native online sales. Due on site stays unpaid until marked paid. Cancellation does not refund money. Discount scopes, usage and limits use `hot_rocks_codes` and `hot_rocks_redemptions`.
- The local checkout hold ends after 15 minutes or at the sales cut-off, whichever comes first. The sandbox Stripe Checkout session has a longer native expiry. Keep both the signed webhook and the minute worker running. The private table `hot_rocks_preview_mail` records preview messages. The worker checks for reminders within 24 hours. Native delivery is suppressed on the preview. Never treat the log as proof of email delivery.

### Reinstalling on an empty dedicated instance

1. Confirm the target host, an empty dedicated database with its installed Event Schedule schema, one verified administrator, disabled public registration and sandbox-only keys. Destructive resets need separate approval. The December reset was a one-off operation.
2. Install the split Hostinger layout with `event-schedule/` and `public_html/` as siblings. Preserve the public path adjustment in Laravel, the web entry point and web rules. Keep the application environment and private `hot-rocks-schedule-booking/sandbox.php` outside the web root. Set the mail transport to log.
3. Place the adapter PHP files, `slot-defaults.js` and `views/` from `integrations/event-schedule/` in the private adapter directory. Use `final-entry.php` as `public_html/hot-rocks-booking.php` and `final-webhook.php` as `public_html/hot-rocks-booking-webhook.php`. Use PHP 8.3. Run `php register-dated-web.php` in the adapter and clear route and view caches in the Laravel application. Leave route caching off.
4. Run `php install-final.php --empty` then `php migrate-dated.php --empty`. The second command validates all template services and requires an empty calendar. Avoid the historical recurrence, seed and conversion modes. Never apply these commands to the public website.
5. Keep the Hostinger jobs for `schedule-cron.sh` (Laravel scheduler) and `hot-rocks-schedule-rollout.sh` (checkout reconciliation and private messages) every minute. The latter now runs only the worker. Neither installs inventory. Recheck owner access, anonymous rejection, the API from the preview origin, expiry and webhooks after each upgrade.
6. For local rule tests run `php integrations/event-schedule/check-bookings.php`. Optionally supply a JSON file containing the published settings and offers projection to compare all template defaults with the initial catalogue.

## GitHub and deployment

The default branch is `main`. Run `bun run check` for code changes; follow the additional checks and conventions in [AGENTS.md](../AGENTS.md). The GitHub connector reported push access to the repository on 26 November 2026; individual maintainers must have their own appropriate access.

The workflow `.github/workflows/deploy-hostinger-preview.yml` runs on relevant pushes to `main`, by manual dispatch and on a 15-minute schedule. Scheduled runs compare the hash of published revisions with `content-revision.txt` and skip deployment when unchanged. GitHub may delay scheduled runs. It installs dependencies, builds with published Sanity content, deploys the generated static files to the configured Hostinger preview and checks the homepage and `noindex` header. It expects `HOSTINGER_API_TOKEN` in the GitHub Actions `hostinger-preview` environment. The existing secret worked for the 26 November 2026 rollout. Confirm the target and authorization before running it; monitor the workflow and verify the resulting site. Do not disclose the token.

The preview served the map SVG with a seven-day cache lifetime on 27 November 2026. The Visit page includes a hash of the SVG contents in its image URL so a map edit gets a new cache key after deployment. After deploying a map edit, load `/visit/` and verify the SVG at the exact URL in the rendered page.

`PUBLIC_BOOKING_API_URL` is public Astro build configuration. Switching the preview backend requires a rebuild and a matching origin allowlist in PHP. The rollout verified availability from both allowed origins, rejection of an unrelated origin, and one sandbox checkout created and cancelled from the new address. A completed payment and webhook delivery were outside that check.

On the rollout laptop, Codex’s bundled Node runtime could not load the installed macOS native build dependencies. Using a checksum-verified official Node.js runtime on `PATH` let the frozen Bun installs build both projects without lockfile edits.

For the separate GitHub Pages build and branch publishing instructions, see the [README](../README.md). Neither workflow should be assumed to update the original live site.

## Access and open checks

Maintenance may require GitHub repository and Actions access, Sanity project and dataset access, Hostinger account access to the correct site, and authorized Event Schedule and Stripe access. Store credentials in their approved secret managers, not in this guide. Do not assume access to one service grants access to another.

Prefer the Hostinger connector for inspecting and managing the hosting account when it is available. Use the project’s existing deployment workflow where appropriate, and confirm the target and required authorization before making changes.

On 26 November 2026, all three custom subdomains were provisioned on Hostinger Business. Confirm the current settings through the Hostinger connector or the signed-in hPanel. Outstanding integration work includes initial weekend dates, outgoing booking email and production Stripe configuration.

## Change checklist

1. Identify the affected environment, owner and integration; confirm the target before making a change.
2. Check this guide and the project brief, inspect current state, and obtain the explicit authorization required for live site, booking, payment or DNS changes.
3. Run checks appropriate to the change, including `bun run check` for code changes. Use a safe, agreed test environment for booking and payment verification.
4. For an authorized deployment, check the build and deployment result and verify the intended site and behavior. Record limitations and any checks not performed.
5. Update this guide and any linked instructions when configuration, access, procedures or verified status changes. Keep secrets and customer data out of documentation.

### Booking catalogue visibility

The static build reads published sessions and events from Sanity. Publish new documents or edits and wait for the Astro rebuild. An event can omit its date. Hide from booking page removes the listing on the next build and does not close sales. Use Manage bookings to close sales. Request-only sessions can set their booking section.

For existing listings, adding dates needs no rebuild. Deploy the updated Event Schedule public.php separately for firstDate and firstTime (UK local time) and the optional includeSoldOut=1 availability query. The catalogue retains unavailable offers if the scheduler is offline. Verify one empty calendar, one mixed sold-out and available date, and an event with no editorial date on preview after deployment.

### Session availability in Studio

Choose **Information only** for a description without sales or enquiry actions, **By request** for enquiries, or **Book online** for ticketed inventory. Only online offers need sales settings. Session category and duration are optional for non-online listings. **Hide from booking page** is independent of availability. Whisking It Up and Traditional Pirts are information-only and hidden on `/book`. Their session pages remain published.

The active catalogue ignores historical `bookingDemo` values. They are retained as hidden read-only data. The older non-dated PHP fallback is outside this migration. Keep dated inventory enabled.

## Schedule production activation

**20 December 2026 · sandbox deployed, live mode unverified.** See the [verification report](booking-verification.md) and [launch checklist](production-launch.md). Release 7adab2c updated the private Schedule adapter, worker PHP, views and public entry files in hPanel. The two existing scheduled commands were retained. SSH was off. The pre-release adapter and original public webhook are in the private sibling folder `hot-rocks-schedule-booking copy`. This backup includes private settings. Keep it outside public_html and never commit or download it into the repository. Restore only matched code and wrappers, preserving current settings. This is not a database or WordPress backup.

Use **no-reply@thehotrockssauna.co.uk** for reservation SMTP authentication and From. Direct replies to **contact@thehotrockssauna.co.uk**, the public Sanity contact. Hostinger lists the sender as active. HR22NR reached Gmail with SPF, DKIM and DMARC passing and the expected Reply-To. The updated adapter and private pending sender are staged with an empty verification digest and closed sales. Keep sales closed during activation. Repeat authentication, delivery, SPF, DKIM, DMARC and reply routing checks with the new mailbox. Never reuse the previous mailbox password. Keep outgoing customer mail disabled in sandbox.

Deploy the adapter, views, worker and both public wrappers together. Verify the actual installed versions before entering customer data. No database reset or migration is required for place blocks.

### Reserving places from Excel

In Manage bookings choose **Date → View date** and find the service and UK start time. Expand **Reserve places**, enter guests and optionally an Excel row reference, then press **Reserve places** once. Check the reserved count and overlapping availability. Use **Release places** on the corresponding row to undo it. A reference is checked for duplicates within that start while active. Use one entry per party. Existing group-size and ticket rules apply. A closed start can be prepared before reopening.

Blocks use the existing manual inventory table with payment type `block`, zero amount and no customer or email. They persist without automatic expiry. They do not appear in the manual payment list. Do not reduce ticket supply as well. If a quantity was already reduced, close sales on affected starts while restoring original supply and entering blocks. Check capacity before reopening.

### Stripe preparation without opening sales

**21 December 2026 · sandbox update eb93f2b.** Hostinger extracted the five changed private PHP files and the public webhook entry. Verified private file modes 0600, HTTP 405 for a webhook GET and the preview booking page showing sessions without dates. Local PHP 8.3 lint, booking rules, refund and endpoint checks and the inventory fixture passed. The local Astro build could not resolve the Sanity API hostname after formatting, lint and type checks passed. The read-only live Stripe check passed with the endpoint disabled. The default Hostinger CLI interpreter failed Composer platform checks before contacting Stripe. Use the same PHP 8.3 binary as the Schedule worker for both commands below. Stripe writes, signed deliveries, receipts, SMTP and live activation remain unverified.

On 21 December 2026 the business Stripe account had **Hot Rocks Schedule Production** configured **Disabled**. It uses Your account, Snapshot, API version 2025-02-24.acacia and the Schedule URL in the [launch checklist](production-launch.md). Keep it disabled while Schedule is on sandbox. Do not edit WunderBook or global email preferences.

1. In live Stripe, open **Developers → API keys → Create restricted key** for your own server. Use a dedicated key. Allow Checkout Sessions and PaymentIntents writes and reads, plus reads for account details, webhook endpoints and refunds. Do not grant refund creation. Verify actual permissions with the check below. Keep the key and signing secret in approved private storage. Never paste secrets into chat, Git, cron arguments or the public directory.
2. After deploying the updated adapter, create **hot-rocks-stripe-check.json** beside public_html, readable only by the service account (0600). Include only the three fields below. The account ID comes from the business settings and the endpoint ID from Workbench → Webhooks → Hot Rocks Schedule Production.

```json
{
  "account": "acct_REPLACE",
  "endpoint": "we_REPLACE",
  "secret": "rk_live_REPLACE"
}
```

3. Run `/opt/alt/php83/usr/bin/php check-activation.php --stripe-only` from the private adapter directory. It checks account identity, charges and payouts, live endpoint URL, events, status and read access. It does not switch mode, send mail, test writes or signatures, or issue an activation digest. A disabled endpoint is acceptable only for this check. Remove the temporary file when finished.
4. For full activation use the separate procedure below. Copy the signing secret privately from this exact endpoint. Once Schedule is configured for live with sales closed, enable the destination before the full check. If reverting to sandbox before any real orders, disable this destination again.

Live Checkout sets receipt_email per payment. Stripe receipts do not replace Schedule booking messages. Refunds are initiated manually in Stripe. The webhook rereads all refunds for a matching Schedule PaymentIntent and stores the result in hot_rocks_checkouts.visit.refund in pence. Full refunds return refunded. Partial, pending and failed refunds return review. Native sales and occupancy are unchanged. Check Stripe for the financial balance, then cancel separately in Schedule only if the booking should be released. Resend failed deliveries after fixing permissions. Verify the sandbox endpoint also subscribes to all six events before exercising refunds.

### Inactive staging on 22 December 2026

The server audit found zero unfinished checkouts, one historical sandbox checkout, zero manual entries and zero published starts. Recheck before switching. The sandbox rehearsal passed all 13 checks including overlapping capacity, duplicate prevention, test Checkout creation, cancellation, restored capacity and rolled-back row counts. No capture or signed delivery was tested in this run.

The private hot-rocks-pending.json contains account and endpoint IDs, the current database name, sender, closed sales and no approval. It contains no secrets. The operator populated hot-rocks-webhook.secret. The installed Stripe SDK accepted a locally signed event and rejected altered, stale and incorrect signatures. A genuine Stripe delivery is still required. Both were created with mode 0600 beside public_html. Neither activates live mode. Retain the protected Stripe check file until the key is transferred privately. Before activation verify isolated production data, replace the staged database name if necessary and assemble the complete settings below privately with both secrets. Never rename the incomplete draft into place.

### Private configuration and verification

1. Rehearse in sandbox and finish all open test checkouts. Use isolated production data. Verify the target database, worker lock and dated inventory. Never switch modes on a database with unsettled attempts. Place the mailbox password alone on one line in hot-rocks-no-reply-smtp.secret beside public_html (0600). Keep this file out of Git, logs and release archives. The adapter uses dedicated Symfony Mailer SMTP with implicit TLS on smtp.hostinger.com port 465. Native Schedule notifications remain suppressed. Password changes require fresh verification.
2. Keep the existing private sandbox.php for isolated testing only. For live preparation create **hot-rocks-live.json** in the parent of the private adapter directory, beside public_html, readable only by the service account. Its presence selects the production origin and live mode. Use the following shape with real values entered directly in private storage. Do not place this file under public_html or commit it.

```json
{
  "account": "acct_REPLACE",
  "endpoint": "we_REPLACE",
  "database": "REPLACE",
  "secret": "rk_live_REPLACE",
  "webhook_secret": "whsec_REPLACE",
  "from": "no-reply@thehotrockssauna.co.uk",
  "verified_digest": "",
  "sales_open": false
}
```

3. Confirm the restricted key permits account and webhook endpoint reads as well as required Checkout Sessions and PaymentIntents operations. From the private adapter folder run `/opt/alt/php83/usr/bin/php check-activation.php OPERATOR_EMAIL` with an authorised test inbox. This reads the Stripe account and endpoint configuration, checks the database and sends a delivery check. It makes no payment. Confirm receipt, check the exact signing secret independently in Stripe and verify the worker. Stripe endpoint metadata alone cannot verify the signing secret. Verify payment capture, webhooks and email in sandbox before switching. Test refunds in sandbox only. Follow the [first genuine LIVE reservation procedure](production-launch.md#first-genuine-live-reservation) for production monitoring.
4. Only after verification copy the printed digest into `verified_digest` privately. This enables worker messages for live records, even with new sales paused. No test bookings or blocks should get email. The worker retries failed deliveries on later runs. Check logs and inboxes for duplicates if SMTP accepted a message before the history insert failed. The existing hot_rocks_preview_mail table stores delivery history.
5. Keep `sales_open` false until explicit launch approval. Set true atomically when ready. Changes to credentials, SMTP or other bound settings require fresh verification. To pause, set only `sales_open` to false. Keep the file, webhook and worker in place to settle existing reservations. Removing the file selects the preview origin and sandbox mode.
6. Before release, lint all adapter PHP with PHP 8.3, run `php check-bookings.php`, render the Blade forms on desktop and mobile and exercise reserve, duplicate reference, group capacity, overlapping starts, close, reopen and release. Verify that a block generates neither a sale nor a message. Rehearse invalid keys, wrong Stripe mode, unapproved SMTP settings, paused sales and checkout return handling.

### The Hot Rocks Sauna voucher migration (production verified)

The initial import is complete. Do not run it again. For a fresh isolated recovery only, keep the private voucher JSON outside Git and public web roots. Install it as `hot-rocks-vouchers.json` beside the private Schedule adapter directory, mode 0600. Deploy the matching checkout, promo, owner sales and management view changes before importing. Run `php import-vouchers.php --check` from the adapter for offline validation. The one-time `--apply` mode requires closed live sales and the production database. It adds a historical usage counter before transactionally inserting 26 records. A duplicate aborts the insert. Remove the private input from the server after verification.

Fixed amounts apply once per order with no carried balance. A missing owner-entered use limit defaults to one. Percentages have no use limit. Services are exact comma-separated catalog slugs in the existing service field, with null for all. Expiry includes the last booking day in local time. Internal reservations use Reserve places in the owner panel. Verify full discounts, partial payments and concurrent last-use attempts before opening sales.

Two imported unlimited percentage discounts use single_percent. Each covers one guest per order on shared one-hour services. This does not verify membership or loyalty stamps. All 18 fixed vouchers in the corrected manifest are single-use. The internal rule is unavailable at public checkout.

Cancellation requests go to contact@thehotrockssauna.co.uk. Record receipt time against the UK start time. Cancellation at least 24 hours before the start is free. Escalate later requests and voucher reinstatements to the owner. Stripe refund synchronisation records refund details separately from cancellation. Check inventory and customer notification after each change. For grouped legacy blocks release only the affected places and retain all other commitments.

### Owner actions on online bookings

Deploy owner-online.php before manage-bookings.php together with the management view, final-checkout.php, final-promo.php and preview-messages.php. The authenticated owner route serialises each checkout and locks the calendar for inventory updates. Refund requests persist before contacting Stripe. A timeout requires an explicit status check. The restricted key has the required write setting. Verify execution only when a genuine order needs an authorised refund. No automatic retries of uncertain refunds. Verify delivery through the scheduled worker. See the owner calendar guide for exceptions.

### Legal pages

Edit the published Sanity singletons bookingTerms (/terms/) and privacyPolicy (/privacy/). Update the date, separate paragraphs with blank lines and publish. The site uses Visit and contact for the postal address, email and phone. Check both pages and booking links after the production build. Preserve the wording applicable to earlier purchases. The initial text combines the August 2026 WordPress terms with the current booking rules. Jacek approved both documents on 23 December 2026. Revisit them if business practices or provider arrangements change. Publication does not enable sales.
