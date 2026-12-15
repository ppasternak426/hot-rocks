// The scheduler supplies UK wall times. Keep the published date as the offline fallback.
async function updateEventDates() {
  const elements = document.querySelectorAll<HTMLElement>("[data-event-date]");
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
    el.closest("li")?.querySelector("[data-past-event]")?.remove();
    const past = el.closest("[aria-labelledby=past-title]");
    const card = el.closest("li");
    const upcoming = document.querySelector("#upcoming-events .feature-grid");
    if (past && card && upcoming) {
      upcoming.append(card);
      document.querySelector("[data-empty-events]")?.remove();
      if (!past.querySelector("li")) past.remove();
    }
  }
}
void updateEventDates().catch(() => {
  /* Keep the date published in Sanity. */
});
