// A static build can outlive an event. Use Sanity’s timestamp before
// Schedule replaces the displayed time with UK wall time.
function refreshEventLists() {
  const section = document.querySelector("#events, #upcoming-events");
  if (!section) return;
  const archive = document.querySelector("#past-events .feature-grid");
  const now = Date.now();
  let hasFuture = false;
  for (const time of section.querySelectorAll<HTMLTimeElement>(
    "time[datetime]",
  )) {
    if (Date.parse(time.dateTime) > now) {
      hasFuture = true;
      continue;
    }
    const item = time.closest("li");
    if (item && archive) {
      archive.prepend(item);
      document.querySelector("[data-empty-archive]")?.remove();
    } else item?.remove();
  }
  const notice = section.querySelector<HTMLElement>("[data-empty-events]");
  if (notice) notice.hidden = hasFuture;
}
refreshEventLists();

// The scheduler supplies UK wall times. Keep the published date as the offline fallback.
async function updateEventDates() {
  const elements = document.querySelectorAll<HTMLElement>(
    "#events [data-event-date], #upcoming-events [data-event-date]",
  );
  const api = import.meta.env.PUBLIC_BOOKING_API_URL;
  if (!api || !elements.length) return;
  const url = new URL(api);
  url.searchParams.set("action", "catalog");
  const response = await fetch(url, {
    cache: "no-store",
    signal: AbortSignal.timeout(15000),
  });
  if (!response.ok) return;
  const { services } = await response.json();
  if (!Array.isArray(services)) return;
  for (const el of elements) {
    const live = services.find(
      (s) => s.group === "events" && s.id === el.dataset.eventDate,
    );
    if (!live?.firstDate || !live.firstTime) continue;
    const date = new Date(live.firstDate + "T12:00Z");
    if (!Number.isFinite(date.getTime())) continue;
    el.setAttribute("datetime", live.firstDate + "T" + live.firstTime);
    const compact = el.querySelectorAll("span");
    if (compact.length === 2) {
      compact[0].textContent = date.toLocaleDateString("en-GB", {
        day: "numeric",
        month: "short",
        timeZone: "UTC",
      });
      compact[1].textContent = live.firstTime;
    } else
      el.textContent =
        date.toLocaleDateString("en-GB", {
          dateStyle: "long",
          timeZone: "UTC",
        }) +
        " at " +
        live.firstTime;
  }
}
void updateEventDates().catch(() => {
  /* Keep the date published in Sanity. */
});
