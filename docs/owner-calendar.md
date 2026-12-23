# How to publish sauna dates

Use [Manage bookings](https://schedule.thehotrockssauna.co.uk/manage-bookings) for dates, times, ticket prices and places. Use [Sanity Studio](https://sanity.thehotrockssauna.co.uk/structure) for descriptions and new types of session or event. All Schedule times are UK local time.

**The calendar can stay empty.** Until dates are published, visitors cannot buy tickets for them. During testing use only agreed test data. Enter real dates and guest counts in production once the operator confirms it is ready.

## Publish an ordinary weekend

1. In **Date**, choose the **Friday** of an empty future weekend. Choose **Weekend template** and select **View date**.
2. Check the Friday shown on **Create weekend** and review the entries under **Weekend templates**. Each row becomes a separate session. The saved template may differ from the original timetable.
3. Select **Create weekend** once. It publishes the entire Friday–Sunday timetable immediately. Check the confirmation count and the three dates. If the button is disabled, look for existing sessions, including closed ones. Add missing starts individually.
4. To change one start, expand **Edit session**, check the time, minutes, price and tickets, then **Save session**. Bookings or holds prevent time changes. **Close sales** stops new purchases for that start. **Reopen** resumes them.
5. Check the customer booking page without placing an order. Confirm dates, times, prices and remaining places. A date outside the booking window or inside its cut-off may be hidden.

To change future weekends, use **Weekend templates → Save a copy**, edit the copy and choose **Save template session** for each changed row. Select **Make default** if appropriate. This leaves previously created dates unchanged.

## Add a single session or special event

1. If its name already appears under **Session type**, go straight to step 3.
2. In Studio create an **Event** or **Sauna session**. Complete the required content and a unique URL slug. Set **Availability → Book online**, leave **Hide from booking page** off and complete **Online booking**. Check the resource, group rules, guests per ticket, price, duration and ticket count. Select **Publish**. An editorial date alone creates no tickets. Refresh Manage bookings. Allow time for the scheduled website rebuild for a new listing.
3. Choose the exact date in Schedule, select **View date**, then expand **Add session or event** beneath that date. Check the day heading before publishing.
4. Choose **Session type** and **Start time**. Enter **Minutes**, **Price (£)** per ticket and **Tickets**, or leave those three fields blank for the published defaults. One ticket can cover more than one person.
5. Select **Publish session** once. Verify the entry under the right date and check the customer booking page. Repeat for each additional start. Adding dates to an existing offer requires no website rebuild.

## Protect guests already booked in Excel

Before creating dates that already have reservations, arrange for the operator to pause new public sales. Creating a weekend can otherwise make those places available immediately.

1. Find each matching start. Expand **Reserve places**. Enter **Guests** and a distinct Excel row reference, without customer details. Select **Reserve places** once per party. If this control is missing, keep affected starts and overlaps closed and contact the operator.
2. Check the reserved count, tick the row in Excel and check overlapping sessions. Never reduce **Tickets** as well. A block counts against capacity without taking payment or sending email. For a cancellation use **Release places** on that row.
3. Check every affected start before sales resume. Avoid **Reopen all weekend sales** if some starts must stay closed.

**Hide from booking page** only changes the website listing. Use **Close sales** in Schedule to stop sales. For a by-request event use **By request** in Studio and skip ticket creation.

## Online cancellations and moves

Find the session by date, expand the guest and match their email and reference. For requests at least 24 hours before the UK start time choose **Change booking** for another available start at the same price and service, or **Cancel and refund**. Check the amount, tick the confirmation and submit once. Free bookings need no Stripe payment. A full cancellation restores fixed voucher use with its original expiry. Late cancellations require an owner decision and **Cancel without refund** keeps the voucher spent.

If Stripe is pending or uncertain, keep places held. Review the payment in Stripe and use **Check refund and complete cancellation** after a full refund. Never issue a second refund without checking the first. Escalate failed or partial refunds and requests received before the deadline but processed late. Check both dates after moving and verify delivery of the customer email. Manual bookings and legacy blocks have separate controls.
