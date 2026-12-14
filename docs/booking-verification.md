# Booking verification · 14 December 2026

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
| Cleanup                | Final counts were zero events, sales and dated starts. The preview showed no sessions available. Old releases, staging scripts, archives and temporary cron jobs were removed. The two permanent Schedule tasks and the owner account were preserved.                                      |

## Remaining before public launch

- Repeat on mobile and in a fresh anonymous browser. Check registration, direct links, focus and keyboard access.
- Publish and retire a dedicated new online event and a new session end to end. Verify the scheduled static rebuild and the separate Events section. No speculative public content was added.
- Verify Stripe webhook delivery independently of the browser return, failed payments, expiry, refunds, simultaneous last-place orders, reminder and change messages. Exercise discount limits and date scopes. The successful sandbox payment alone does not establish those cases.
- Review the About page copy and initial dates. Approve the production origin, payment keys, webhook, email delivery, cancellation policy and cutover separately. The current checkout intentionally only accepts test keys.
