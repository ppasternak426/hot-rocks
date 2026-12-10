# Maintenance and integration context

This guide records the redesign setup for future maintainers and agents, including checks from 26–27 November 2026. Update it when integrations, access requirements or deployment procedures change. Date new verification and keep secret values and personal booking data out of the repository.

## System overview

- The root project is an Astro static site using Bun, TypeScript and Tailwind. `studio/` is a separate Sanity Studio with its own dependencies and lockfile.
- Sanity stores editorial content. The website build reads published content; a content change needs a fresh site build and deployment to appear in a static preview.
- The repository contains a booking preview in `integrations/event-schedule/`. Its PHP code connects availability and reservations to Event Schedule and includes Stripe checkout. Sanity sessions are mapped to booking inventory. The seed and configuration identify preview schedules and test data. Code in the repository alone does not establish the current deployed behavior or payment mode.
- GitHub holds the source and a manually dispatched workflow builds and deploys a Hostinger preview. GitHub Pages has a separate documented build and publishing process.

## Environments and resources

| Resource                                                                     | Purpose and status                                                                                                                             |
| ---------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| [thehotrockssauna.co.uk](https://thehotrockssauna.co.uk/)                    | Original live site. Preserve its existing booking, payments, URLs and content; do not alter it or DNS without explicit authorization.          |
| [Astro preview](https://preview.thehotrockssauna.co.uk/)                     | Current Hostinger deployment target. GitHub Actions verified the deployed homepage and `noindex` on 26 November 2026.                          |
| [Sanity Studio](https://sanity.thehotrockssauna.co.uk/)                      | Studio built from `studio/`, hosted on Hostinger and verified in Chrome against the existing Sanity dataset on 26 November 2026.               |
| [Event Schedule](https://schedule.thehotrockssauna.co.uk/)                   | Dedicated Hostinger site and database. Hosts the approved calendar and the Astro preview’s Stripe sandbox adapter at `/hot-rocks-booking.php`. |
| `aquatic-paleturquoise-albatross-43.hostingersite.com/hot-rocks-booking.php` | Previous test booking API. Retained for rollback with the matching previous Astro build.                                                       |
| [GitHub Pages preview](https://ppasternak426.github.io/hot-rocks/)           | Separate static preview; current deployed version unverified.                                                                                  |
| [GitHub repository](https://github.com/ppasternak426/hot-rocks)              | Preview rollout commit `abcee91` was deployed by [GitHub Actions](https://github.com/ppasternak426/hot-rocks/actions/runs/45899886922).        |
| [Sanity project](https://www.sanity.io/manage/project/mdwbejwr)              | Project `mdwbejwr`, public dataset `production`. The custom Studio and Astro preview use this dataset.                                         |

On 1 December 2026, hPanel no longer listed the obsolete Astro site `tender-palegoldenrod-porcupine-90.hostingersite.com` or the obsolete Studio site `sunny-mediumvioletred-turkey-87.hostingersite.com`. Both old URLs returned HTTP 403. The custom preview, custom Studio and `aquatic-…` booking backend stayed in service. Hostinger serves the DNS zone and Names.co.uk is the registrar. The hPanel DNS editor works for this external domain even when the connector DNS endpoint denies access.

The connector returned 404 when creating the custom preview site. The signed-in hPanel successfully provisioned all three domains through **Websites → Create site → PHP/HTML website → use existing domain → Start empty**. Hostinger added the corresponding DNS records and issued certificates. Verify public DNS and HTTPS after provisioning. The three new sites send `X-Robots-Tag: noindex`, and Studio and Schedule rely on their own sign-in for editor and admin access.

## Sanity

In **Events**, enter a short description for tiles on the homepage and Events page, and a long description for the event’s own page. Tiles omit the description when the short field is blank. Choose the homepage features in **Homepage events**.

Run the Studio locally and check its build using the commands in the [README](../README.md). Schema and Studio changes are separate from website deployment. The README documents a Studio deploy command, but verify the intended Studio and access before using it. Publishing Sanity content changes the published dataset; it does not itself prove that a static website has rebuilt. A deploy webhook is described as a future setup in the README; its existence has not been verified.

Edit the About page timeline in **About → Timeline**. Add milestones with a free-text date label, a title, a short description and an optional photo with alternative text. Drag milestones into display order. Review any sample copy and confirm dates before publishing, then rebuild the Astro site to show the timeline.

Build the Hostinger Studio with `bun run build --no-auto-updates` in `studio/` to bundle the locked Studio version. Keep the web root’s single-page fallback to `index.html` and `X-Robots-Tag: noindex`. The Sanity CORS list allows authenticated requests from `https://sanity.thehotrockssauna.co.uk`.

The manual [Studio deploy workflow](../.github/workflows/deploy-hostinger-studio.yml) builds `studio/` from `main` and targets only `sanity.thehotrockssauna.co.uk`. It uses `HOSTINGER_API_TOKEN` from the existing `hostinger-preview` GitHub Actions environment. After the workflow is on `main`, run **Deploy Sanity Studio to Hostinger** in GitHub Actions. Its first hosted run is unverified. The Astro preview and the Studio use the same Sanity project and dataset. Astro reads published content directly from Sanity at build time, so run the separate Astro preview workflow when published content or site rendering changes.

The first auto-updating build served HTML but rendered blank in Chrome. The bundled build loaded the existing project content. For a redeploy, package `studio/dist/` with `index.html` and the hosting rules at the archive root, then verify that `/structure` opens and renders the document list while signed in. An HTTP 200 from the Studio shell alone misses this failure.

On 1 December 2026, the bundled Studio was redeployed through the site’s File Manager. The signed-in session editor showed **Pause online booking** and **Availability notice**. The `/structure` route served the built HTML after switching the web root to an Apache rewrite rule, with `X-Robots-Tag: noindex` still present. The live preview booking page also used the expected `aquatic-…` endpoint, which returned availability for the preview origin.

## Event Schedule and Stripe

Manage booking prices in Event Schedule. The Session step shows the price for the smallest bookable group when the calendar has an available time. The Date & time step shows remaining places, and the booking summary shows the total for the selected time and guest count. Availability supplies the price in pence, and checkout rechecks the sale total before sending it to Stripe. Sanity stores session content, booking mappings and guest limits. Redeploy the preview booking adapter alongside pricing changes to its code, and verify that both ticket and appointment availability return a positive GBP amount before publishing the Astro preview.

Whisking It Up defaults to paused while its Sanity booking override is unset. To reopen it, set **Pause online booking** explicitly to off on the session document, publish it, and rebuild and deploy the site. Its seasonal notice disappears when booking is reopened. Deploy the matching booking adapter to enforce the pause on availability and checkout.

The implementation lives in `integrations/event-schedule/`: configuration and preview schedule identifiers are in `config.php`, availability and public booking handling in `public.php`, and checkout handling in `checkout.php`. `seed.php` creates or updates preview data and must not be run casually against an unknown installation. The configured timezone is `Europe/London`.

On 1 December 2026, the `aquatic-…` sandbox adapter was updated to use Event Schedule prices. Its public entry point loads the new helpers from `hot-rocks-booking-priced/` beside `public_html/`. The prior helpers remain in `hot-rocks-booking/` for rollback with the matching prior entry point. The previously overridden £115 sandbox amount is now stored on the Forest View appointment type in Event Schedule. Read-only availability checks returned prices for communal tickets, the private appointment and the sauna-and-steak package. The pricing rollout did not make a test payment.

The PHP helpers load the sibling Event Schedule installation and call its Laravel models and controllers, so check compatibility with the installed app version before an upgrade. Sanity `bookingSource` uses event or appointment slugs while `bookingDemo` still supplies guest limits. Some inventory queries also scope results to hard-coded preview schedules. Check those settings before mapping the new inventory, and keep `seed.php` for the demo backend.

The approved calendar starts on 11 December 2026 in `Europe/London`. `final-inventory.php` records the recurring starts, initial prices and per-order rules. `install-final.php` runs only on the dedicated instance and creates missing series without overwriting existing ones. After installation, update prices, skipped dates and the Forest View availability in Event Schedule. The final adapter maps the known Sanity session slugs to the installed series, and Sanity supplies the public session names and pause settings. A new series or a change to the set of starts requires updating the timetable mapping as well as the Schedule inventory.

Regular bookings share 15 places in each occupied hour. The adapter holds the shared Schedule row lock while it checks overlapping stock and creates the Event Schedule sale. A couple ticket uses two of those places and one of the two per-start package tickets. The guided ritual starts Sunday at 16:30, ends at 19:30 and has eight places. Forest View uses a separate schedule with one private booking on Sundays at 12:00 and 24 hours’ notice. Keep the final ticketed events private and the native Forest View booking route blocked. Astro checkout is the entry point that enforces shared stock and payment cutoffs.

On 6 December 2026, the preview adapter's stock calculation was deployed and verified without changing guest limits. It calculates remaining places from the occurrence and the occupied hours, independently of Event Schedule's native **Max per order** field. To roll out the per-time guest selector, deploy the updated adapter and `final-inventory.php` before the Astro build. The final adapter returns the maximum order size for each time, capped by remaining stock. The other booking backend can fall back to Sanity's **Maximum guests**. Leave the existing Event Schedule ticket quantities and native checkout settings in place.

The dedicated instance’s private `hot-rocks-schedule-booking/` directory contains the adapter. The web root serves the wrappers for `/hot-rocks-booking.php` and `/hot-rocks-booking-webhook.php`. Its sandbox configuration is stored in the private directory with access restricted to the hosting account. The separate checkout cron runs `final-reconcile.php` every minute to expire unpaid holds in addition to the existing Event Schedule Laravel cron. The Stripe sandbox webhook handles Checkout completion and expiry. It captures card authorizations completed before the booking deadline, which is ten minutes before the start for tickets. Keep the preview in Stripe sandbox mode.

Manage discounts under **Edit event → Tickets → Promo codes** in Event Schedule. A code applies to the event series where it is configured, so add it to each eligible series when an offer spans multiple start times. The Astro review step quotes ticket discounts using `final-promo.php`. Checkout revalidates the code and reserves one use in the same transaction as the sale. Native sale cancellation and expiry release that use. Forest View uses appointments, which do not have ticket promo codes. Deploy `final-promo.php` with the adapter before exposing the review field in an Astro deployment.

For rollback, redeploy the previous Astro build with its original booking API and guest limits. Keep the new adapter and webhook running while checkouts from the new preview are outstanding. Before enabling real bookings, verify production payment configuration and email delivery independently.

The new Schedule site has Event Schedule `v1.0.149` and a dedicated database. On 26 November 2026 the initial admin completed setup. The signed-in dashboard loaded, public sign-up redirected to login, and the health endpoint returned HTTP 200. The Hostinger layout keeps the Laravel application and `.env` in `event-schedule/` beside `public_html/`. The public entry point and Laravel public path are adjusted for that layout. Preserve the split when upgrading and verify it before using the built-in updater.

The Hostinger cron entry runs `/bin/bash` on `schedule-cron.sh` in the Schedule site directory every minute. The script changes into `event-schedule/` and runs `artisan schedule:run --no-ansi` with Hostinger's PHP 8.3 CLI. The previous inline command registered no heartbeat. After replacing it, Hostinger reported completed tasks and the [admin Queue](https://schedule.thehotrockssauna.co.uk/admin/queue) showed a recent cron tick and all tasks healthy. Check both views after a PHP or deployment change.

For a rebuild of Event Schedule on this hosting plan, keep the release files outside the web root and publish only the release’s `public/` contents in `public_html/`. Adjust the public entry point’s paths for `.env`, maintenance mode, Composer and Laravel bootstrap. Set Laravel’s public path to `public_html/` so the setup wizard and CLI use the same asset directory. During rollout, site-scoped File Manager uploaded the archive but returned HTTP 403 on extraction. A temporary Hostinger cron job running a private extraction script succeeded and was removed after verification.

### Dated booking inventory rollout

The dated inventory, owner page and migration target the dedicated Schedule preview. Before enabling the dated catalog, publish the **Ticketed session type** schema and six starting documents in Sanity. From the target adapter, `php migrate-dated.php --sanity-seed` prints NDJSON with the current Sanity names and the approved ticket units and limits. Use an import with **missing documents only** so an owner’s later edits are preserved.

1. Back up the dedicated Schedule database and the private adapter directory. Install the updated adapter and `views/` in `hot-rocks-schedule-booking/` alongside the existing sandbox settings. Run `php register-dated-web.php` on that host. It registers the owner route, editor guard and dashboard link against the installed Event Schedule layout, preserving copies of the original files. Clear Event Schedule's route and view caches. Keep route caching off while this registration lives in `routes/web.php`.
2. Run `php migrate-dated.php --plan`. Confirm the count of one-off occurrences and existing tickets, check the seeded published types, and resolve unsupported or unmapped inventory before proceeding. Deploy the Astro preview with the updated booking client before the cutover. It can read both the old and new inventory.
3. Run `php migrate-dated.php --apply` on the dedicated instance. The migration creates individual entries for the existing 90-day booking window in UK time. It switches the adapter and drafts the original series in the same transaction. Original sale, hold and promo code records remain attached to the old entries. The dated entries count the original tickets against stock and continue sharing the original promo usage limits.
4. Verify the signed-in [Manage bookings](https://schedule.thehotrockssauna.co.uk/manage-bookings) page, anonymous access rejection, future dates, existing booking links, Forest View, shared and package capacity, the quantity floor, promo codes, and Stripe sandbox checkout and expiry. Verify both mobile and desktop. If there are already dated sales, keep the dated adapter and webhook running and review both sets of bookings before any rollback.

In **Manage bookings**, use the calendar to create an empty Friday–Sunday, add an individual session, or close an entry or date to new sales. The weekend template applies to newly created weekends. Manage type labels and defaults in Sanity. Keep a published type’s ticket unit stable while entries use it, and create a new type for a different unit. Schedule entries more than 90 days ahead become visible on the booking page when they enter the booking window.

## GitHub and deployment

The default branch is `main`. Run `bun run check` for code changes; follow the additional checks and conventions in [AGENTS.md](../AGENTS.md). The GitHub connector reported push access to the repository on 26 November 2026; individual maintainers must have their own appropriate access.

The workflow `.github/workflows/deploy-hostinger-preview.yml` runs by manual dispatch on `main`. It installs dependencies, builds with published Sanity content, deploys the generated static files to the configured Hostinger preview and checks the homepage and `noindex` header. It expects `HOSTINGER_API_TOKEN` in the GitHub Actions `hostinger-preview` environment. The existing secret worked for the 26 November 2026 rollout. Confirm the target and authorization before running it; monitor the workflow and verify the resulting site. Do not disclose the token.

The preview served the map SVG with a seven-day cache lifetime on 27 November 2026. The Visit page includes a hash of the SVG contents in its image URL so a map edit gets a new cache key after deployment. After deploying a map edit, load `/visit/` and verify the SVG at the exact URL in the rendered page.

`PUBLIC_BOOKING_API_URL` is public Astro build configuration. Switching the preview backend requires a rebuild and a matching origin allowlist in PHP. The rollout verified availability from both allowed origins, rejection of an unrelated origin, and one sandbox checkout created and cancelled from the new address. A completed payment and webhook delivery were outside that check.

On the rollout laptop, Codex’s bundled Node runtime could not load the installed macOS native build dependencies. Using a checksum-verified official Node.js runtime on `PATH` let the frozen Bun installs build both projects without lockfile edits.

For the separate GitHub Pages build and branch publishing instructions, see the [README](../README.md). Neither workflow should be assumed to update the original live site.

## Access and open checks

Maintenance may require GitHub repository and Actions access, Sanity project and dataset access, Hostinger account access to the correct site, and authorized Event Schedule and Stripe access. Store credentials in their approved secret managers, not in this guide. Do not assume access to one service grants access to another.

Prefer the Hostinger connector for inspecting and managing the hosting account when it is available. Use the project’s existing deployment workflow where appropriate, and confirm the target and required authorization before making changes.

On 26 November 2026, all three custom subdomains were provisioned on Hostinger Business. Confirm the current settings through the Hostinger connector or the signed-in hPanel. Outstanding integration work includes approved Schedule inventory, Sanity mapping changes, outgoing booking email and production Stripe configuration.

## Change checklist

1. Identify the affected environment, owner and integration; confirm the target before making a change.
2. Check this guide and the project brief, inspect current state, and obtain the explicit authorization required for live site, booking, payment or DNS changes.
3. Run checks appropriate to the change, including `bun run check` for code changes. Use a safe, agreed test environment for booking and payment verification.
4. For an authorized deployment, check the build and deployment result and verify the intended site and behavior. Record limitations and any checks not performed.
5. Update this guide and any linked instructions when configuration, access, procedures or verified status changes. Keep secrets and customer data out of documentation.
