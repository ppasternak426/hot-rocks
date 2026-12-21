# Booking verification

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
- Verify Stripe webhook delivery independently of the browser return, failed payments, expiry, refunds, simultaneous last-place orders, reminder and change messages. Exercise discount limits and date scopes. The successful sandbox payment alone does not establish those cases.
- Review the About page copy and initial dates. Approve the production origin, payment keys, webhook, email delivery, cancellation policy and cutover separately. At this earlier release the checkout accepted only test keys.
