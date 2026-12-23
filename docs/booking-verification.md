# Booking verification

## 23 December 2026 · Hosted sandbox

- [x] Chrome preview showed the sandbox notice. Selected a one-hour communal visit for one guest at 10:00 GMT on 14 January 2027, £15.50. Review proceeds without a mandatory terms checkbox, as agreed. Stripe showed sandbox and a test session. A decline followed by a successful retry produced one authorisation and capture. Preview confirmed the booking and Schedule showed 1/1 occupied.
- [x] Stripe reported HTTP 204 for completion, refund creation, update, charge refund and checkout expiry. The test refund showed as full in the adapter and refunded on page reload. The native sale still showed paid and held the seat until separate cancellation. Cancellation changed occupancy to 0/1. Manually replayed completion after refund and cancellation at 08:33:59 UTC. Stripe showed 204 and the page still showed refunded.
- [x] The private sandbox log contained one confirmation and one cancellation for the test order. Both named the communal session, 14 January 2027 at 10:00 GMT and one guest. No SMTP delivery is expected in sandbox.
- [x] Two simultaneous API requests for the last place returned one 201 test Checkout and one 409. Availability fell to zero. An earlier explicit checkout cancellation returned capacity to one.
- [x] The hold started at 08:22:56 UTC. At 08:37:39 there were no places left. At 08:38:20 availability was one and the attempt later showed expired. A separate Stripe browser back link returned to “Checkout cancelled” and 0/1 occupied. Read-only verification showed all five test checkouts finished and no duplicate confirmation or cancellation after replay. Closed the test start without deleting history. The preview catalogue returned zero services.
- [x] PHP 8.3 offline checks passed for templates, capacity, promotions, destination and refunds. A separate local fixture with a simulated clock and in-memory storage produced one confirmation, change, reminder and cancellation despite repeating each call. Simulated live processing skipped sandbox, legacy and manual test entries.
- [ ] Repeat on mobile with a populated calendar. Verify hosted change and reminder messages, 3-D Secure authentication and real delivery separately. No live payment or refund was attempted.

## 20 December 2026 · Schedule sandbox release

[Preview run 115](https://github.com/ppasternak426/hot-rocks/actions/runs/50671361406) built 7adab2c from published Sanity content, uploaded Astro to Hostinger and verified the homepage, booking page and noindex header. The private Schedule adapter and webhook were deployed separately. No production switch or real payment occurred.

- Local PHP 8.3.37 WebAssembly lint passed for 27 PHP files. Booking rules passed. Chrome checked a local form fixture at 390 and 1280 pixels. The deployed owner dashboard loaded and the template compiled on Hostinger.
- A temporary CLI test on Hostinger checked sandbox credentials and ran inside a database transaction. A two-person block left 13 places and repeated submission did not create a second block. The test confirmed a zero amount and no email recipient. A fresh copy of the occupancy calculation simulated a subsequent request and limited the overlapping start to 13. Owner release succeeded.
- A Stripe test checkout was created and cancelled. Capacity returned. No card payment was submitted. The first run stopped on a missing import in the test harness and rolled back. The corrected run passed. Counts of events, sales, dated starts, manual records and checkout attempts were unchanged. The temporary job, script and upload archive were removed. The preview showed no available dates.
- Still unverified on this release are completed payment, independent webhook delivery, email delivery, full browser submission with populated dates, refunds and live activation. The checkout product name still includes a test label that must be restricted to sandbox before production.

## 14 December 2026 · earlier sandbox checks

**Preview only.** The public domain, DNS and live payment configuration were left unchanged.

| Check                  | Observed result                                                                                                                                                                                                                                                                            |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Deploy                 | GitHub Actions showed [Astro run 63](https://github.com/ppasternak426/hot-rocks/actions/runs/49412533848) and [Studio run 7](https://github.com/ppasternak426/hot-rocks/actions/runs/49412533674) successful for 4797733. Schedule was installed separately in hPanel.                     |
| Build                  | Formatting, ESLint and Astro type checks passed. Local generation failed on Sanity DNS resolution. Studio type checks and bundled build passed. PHP lint and template rule tests passed.                                                                                                   |
| Catalogue              | Sanity and Hostinger returned seven published online offers and a 90-day window. The owner form displayed the seven choices.                                                                                                                                                               |
| Weekend                | The server created 31 starts inside a database transaction, detected that the weekend was occupied and rolled back the test. The browser showed the standard template and disabled creation on an occupied weekend.                                                                        |
| Capacity               | Local peak tests covered partial overlaps and simultaneous departures. Server tests covered exclusive conflicts, a five-person unpaid manual reservation, duplicate submission, a simulated shared occupancy and independent Forest View stock.                                            |
| Discounts and messages | A 10% service code reduced £15.50 to £13.95. Confirmation and cancellation were logged for the manual test. The paid sandbox reservation produced one private confirmation record.                                                                                                         |
| Chrome checkout        | Published one Forest View start from the owner form. Checked £125 for both one and eight guests. Completed Stripe sandbox checkout, saw Booking confirmed, Sold out and 1/1 in the owner panel. Closed sales and removed the test. The test transaction remains in Stripe sandbox history. |
| Anonymous and mobile   | A fresh unauthenticated browser redirected from Manage bookings to login. At 390 × 844 the empty calendar, request links and disabled continuation button were visible without horizontal clipping.                                                                                        |
| Cleanup                | Final counts were zero events, sales and dated starts. The preview showed no sessions available. Old releases, staging scripts, archives and temporary cron jobs were removed. The two permanent Schedule tasks and the owner account were preserved.                                      |

## Remaining before public launch

- Repeat the full checkout with inventory on mobile. Check registration, direct links, focus and keyboard access.
- Publish and retire a dedicated new online event and a new session end to end. Verify the scheduled static rebuild and the separate Events section. No speculative public content was added.
- Verify successful capture without the browser return and hosted reminder and change messages. Exercise discount limits and date scopes. The successful sandbox payment alone does not establish those cases.
- Review the About page copy and initial dates. Approve the production origin, payment keys, webhook, email delivery, cancellation policy and cutover separately. At this earlier release the checkout accepted only test keys.

## 23 December 2026 — owner management, sales closed

Verified 287 starts and three closed starts against the workbook plus nine grouped holds, capacities, prices and durations. Rehearsed a synthetic voucher order under rollback on the host. A first run detected missing ticket counters. After correcting both counters, moved two places, checked source and destination, cancelled and verified voucher reuse. No sales, checkout attempts or redemptions remained. A second connection was blocked on both inventory and voucher locks. Verified the authenticated booking form with a synthetic order, anonymous redirect, empty public catalogue, private configuration file modes and presence of the production database in the 16:21 backup. Local form layout fixture passed at 390 and 1280 pixels.

Stripe refund creation and status retry used a fake provider. Local message tests used a simulated delivery sink. No live charge, refund, SMTP delivery or restore was attempted during this rehearsal. Payment permissions, actual delivery and a complete browser checkout with payments remain unverified for this release.
