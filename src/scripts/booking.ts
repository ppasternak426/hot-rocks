import {
  bookingSteps,
  formatBookingPrice,
  formatSampleDuration,
  sessionGroups,
} from "../data/booking-demo";
import type { DemoService as Service } from "../data/sessions";
import { enhanceGuestSelector } from "./booking-guests";
import {
  checkPayment,
  paymentMessages,
  readPaymentReturn,
  stripeCheckoutUrl,
} from "./booking-payment";

type Step = (typeof bookingSteps)[number]["id"] | "payment";

interface Slot {
  id: string;
  date: string;
  time: string;
  remaining: number;
  minutes?: number;
  maxGuests?: number;
  amount: number;
}

interface Selection {
  slot: Slot;
  service: Service;
  guests: number;
}

const dateLabel = new Intl.DateTimeFormat("en-GB", {
  dateStyle: "full",
  timeZone: "UTC",
});
const shortDateLabel = new Intl.DateTimeFormat("en-GB", {
  weekday: "long",
  day: "numeric",
  month: "long",
  timeZone: "UTC",
});
const monthLabel = new Intl.DateTimeFormat("en-GB", {
  month: "long",
  year: "numeric",
  timeZone: "UTC",
});
const nextLabel: Record<Step, string> = {
  session: "Choose date and time",
  time: "Continue to guest details",
  details: "Review booking",
  review: "Continue to Stripe",
  payment: "",
};
const weekdays = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

const asDate = (date: string) => new Date(`${date}T12:00:00Z`);
const isoDate = (date: Date) => date.toISOString().slice(0, 10);
const firstOfMonth = (date: Date, offset = 0) =>
  new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + offset, 1, 12));
const today = () =>
  new Intl.DateTimeFormat("sv-SE", {
    timeZone: "Europe/London",
    dateStyle: "short",
  }).format(new Date());

function isSlot(item: unknown): item is Slot {
  return (
    typeof item === "object" &&
    item !== null &&
    "id" in item &&
    typeof item.id === "string" &&
    "date" in item &&
    typeof item.date === "string" &&
    /^\d{4}-\d{2}-\d{2}$/.test(item.date) &&
    "time" in item &&
    typeof item.time === "string" &&
    /^\d{2}:\d{2}$/.test(item.time) &&
    "remaining" in item &&
    typeof item.remaining === "number" &&
    Number.isInteger(item.remaining) &&
    (!("maxGuests" in item) ||
      (typeof item.maxGuests === "number" &&
        Number.isSafeInteger(item.maxGuests) &&
        item.maxGuests > 0 &&
        item.maxGuests <= item.remaining)) &&
    "amount" in item &&
    typeof item.amount === "number" &&
    Number.isSafeInteger(item.amount) &&
    item.amount > 0
  );
}

function availablePrice(slots: Slot[]) {
  if (!slots.length) return;

  let lowest = slots[0].amount;
  let highest = lowest;
  for (const { amount } of slots) {
    lowest = Math.min(lowest, amount);
    highest = Math.max(highest, amount);
  }
  return { amount: formatBookingPrice(lowest), varies: lowest !== highest };
}

function isDatedService(item: unknown): item is Service {
  if (!item || typeof item !== "object") return false;

  const service = item as Partial<Service>;
  const integers = [
    service.minutes,
    service.minGuests,
    service.maxGuests,
    service.peoplePerTicket,
  ];
  return (
    typeof service.id === "string" &&
    /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(service.id) &&
    typeof service.name === "string" &&
    typeof service.note === "string" &&
    service.bookingMode === "tickets" &&
    sessionGroups.some(({ id }) => id === service.group) &&
    integers.every(
      (value) =>
        typeof value === "number" && Number.isSafeInteger(value) && value > 0,
    ) &&
    (service.minGuests ?? 0) % (service.peoplePerTicket ?? 1) === 0 &&
    (service.maxGuests ?? 0) >= (service.minGuests ?? 1) &&
    typeof service.soldOut === "boolean"
  );
}

function renderCatalog(container: HTMLElement, services: Service[]) {
  const groups = sessionGroups.flatMap(({ id, label }) => {
    const choices = services.filter((service) => service.group === id);
    if (!choices.length) return [];

    const group = document.createElement("fieldset");
    group.className = "booking-service-group";
    const legend = document.createElement("legend");
    legend.textContent = label;
    group.append(legend);
    for (const service of choices) {
      const row = document.createElement("label");
      row.className = "booking-service";
      const input = document.createElement("input");
      input.type = "radio";
      input.name = "service";
      input.value = service.id;
      input.required = true;
      input.disabled = service.soldOut === true;

      const name = document.createElement("span");
      name.className = "booking-service-name";
      const title = document.createElement("strong");
      title.textContent = service.name;
      const details = document.createElement("span");
      details.textContent = formatSampleDuration(service.minutes);
      const price = document.createElement("span");
      price.dataset.bookingSessionPrice = service.id;
      price.hidden = !service.soldOut;
      if (service.soldOut) price.textContent = " · Sold out";
      details.append(price);
      if (service.note) details.append(` · ${service.note}`);
      name.append(title, details);
      row.append(input, name);
      group.append(row);
    }
    return [group];
  });
  container.replaceChildren(...groups);
}

function initialiseBooking(form: HTMLFormElement) {
  let services: Service[] = JSON.parse(form.dataset.services ?? "[]");
  const api = form.dataset.api;
  const get = <T extends Element>(selector: string) => {
    const element = form.querySelector<T>(selector);
    if (!element) throw new Error(`Missing booking control: ${selector}`);
    return element;
  };
  const panels = form.querySelectorAll<HTMLFieldSetElement>(
    "[data-booking-step]",
  );
  const guests = get<HTMLSelectElement>("#booking-guests");
  const guestsLabel = get<HTMLLabelElement>("#booking-guests-label");
  const guestsField = get<HTMLElement>("[data-booking-guests-field]");
  const syncGuests = enhanceGuestSelector(guests);
  const dates = get<HTMLElement>("[data-booking-dates]");
  const times = get<HTMLElement>("[data-booking-times]");
  const dateStatus = get<HTMLElement>("[data-booking-date-status]");
  const availabilityContact = get<HTMLAnchorElement>(
    "[data-booking-availability-contact]",
  );
  const timeCaption = get<HTMLElement>("[data-booking-times-caption]");
  const timeStatus = get<HTMLElement>("[data-booking-times-status]");
  const submitError = get<HTMLElement>("[data-booking-submit-error]");
  const submitStatus = get<HTMLElement>("[data-booking-submit-status]");
  const slotError = get<HTMLElement>("[data-booking-slot-error]");
  const next = get<HTMLButtonElement>("[data-booking-next]");
  const name = get<HTMLInputElement>("#booking-name");
  const email = get<HTMLInputElement>("#booking-email");
  const fieldStatus = get<HTMLElement>("[data-booking-field-status]");
  const promoField = get<HTMLElement>("[data-booking-promo]");
  const promoInput = get<HTMLInputElement>("#booking-promo");
  const promoStatus = get<HTMLElement>("#booking-promo-status");
  const promoApply = get<HTMLButtonElement>("[data-booking-apply-promo]");
  const discountRow = get<HTMLElement>("[data-booking-discount]");
  const guestFields = [
    {
      input: name,
      error: get<HTMLElement>("#booking-name-error"),
      missingMessage: "Enter your full name.",
    },
    {
      input: email,
      error: get<HTMLElement>("#booking-email-error"),
      missingMessage: "Enter your email address.",
    },
  ];
  const progress = get<HTMLElement>(".booking-progress");

  let active: Step = "session";
  let slots: Slot[] = [];
  let calendarMonth = firstOfMonth(asDate(today()));
  let selectedDay = "";
  let selectedSlot = "";
  let selection: Selection | undefined;
  let availability: AbortController | undefined;
  let slotQuote: AbortController | undefined;
  let pricedSlot: Slot | undefined;
  let refreshingTimes = false;
  let timeNotice = "";
  let timeAnimation: Animation | undefined;
  let saving = false;
  let attempt = "";
  let requestFingerprint = "";
  let quotedTotal: number | undefined;
  let appliedPromo: { code: string; discount: number } | undefined;
  let promoRequest: AbortController | undefined;
  let paymentReturn = readPaymentReturn(new URLSearchParams(location.search));
  let pickAnotherTime = false;

  const currentService = () =>
    services.find(
      ({ id }) =>
        id ===
        form.querySelector<HTMLInputElement>('input[name="service"]:checked')
          ?.value,
    );

  async function fetchSlots(
    service: string,
    count: number,
    signal: AbortSignal,
  ) {
    if (!api) throw new Error("Missing booking API");
    const url = new URL(api);
    url.search = new URLSearchParams({
      service,
      guests: String(count),
    }).toString();
    const response = await fetch(url, { signal, cache: "no-store" });
    if (response.status === 404) return null;
    if (!response.ok) throw new Error("Availability request failed");
    const result: unknown = await response.json();
    if (!Array.isArray(result) || !result.every(isSlot)) {
      throw new Error("Invalid availability response");
    }
    return result;
  }

  async function loadSessionPrice(service: Service, label: HTMLElement) {
    const result = await fetchSlots(
      service.id,
      service.minGuests,
      AbortSignal.timeout(10000),
    );
    if (!result) return;
    const price = availablePrice(result);
    if (!price) return;

    const unit =
      service.fixedGroup || service.bookingMode === "appointment"
        ? "per booking"
        : service.minGuests === 1
          ? "per person"
          : `for ${service.minGuests}`;
    label.textContent = ` · ${price.varies ? "from " : ""}${price.amount} ${unit}`;
    label.hidden = false;
  }

  function setGuests(service: Service, count = service.minGuests, slot?: Slot) {
    const couple = (service.peoplePerTicket ?? 1) > 1;
    const max = slot
      ? Math.min(slot.maxGuests ?? service.maxGuests, slot.remaining)
      : service.minGuests;
    guestsLabel.textContent = couple ? "Booking" : "Guests";
    guestsField.hidden = !slot;
    const increment = service.peoplePerTicket ?? 1;
    const countOptions = Math.max(
      0,
      Math.floor((max - service.minGuests) / increment) + 1,
    );
    guests.replaceChildren(
      ...Array.from({ length: countOptions }, (_, index) => {
        const value = String(service.minGuests + index * increment);
        return new Option(
          couple && countOptions === 1
            ? `1 booking for ${service.minGuests}`
            : value,
          value,
        );
      }),
    );
    const upper = service.minGuests + (countOptions - 1) * increment;
    guests.value = String(Math.min(count, upper));
    syncGuests?.();
  }

  async function updateSlotPrice(service: Service, slot?: Slot) {
    slotQuote?.abort();
    pricedSlot = undefined;
    const count = Number(guests.value);
    if (slot && count === service.minGuests) pricedSlot = slot;
    next.disabled = !pricedSlot;
    renderSummary();
    if (!slot || pricedSlot) return;

    const controller = new AbortController();
    slotQuote = controller;
    try {
      const result = await fetchSlots(service.id, count, controller.signal);
      if (controller.signal.aborted) return;
      pricedSlot = result?.find(({ id }) => id === slot.id);
      if (!pricedSlot) {
        await loadAvailability(slot, count, false);
        return;
      }
      next.disabled = false;
      renderSummary();
    } catch {
      if (!controller.signal.aborted) {
        slotError.textContent =
          "Couldn’t update the total. Choose a guest count or time to retry.";
        slotError.hidden = false;
      }
    }
  }

  function renderTimes(direction?: number) {
    const candidates = slots.filter(({ date }) => date === selectedDay);
    const service = currentService();
    timeAnimation?.cancel();
    times.setAttribute("aria-busy", String(refreshingTimes));
    times.replaceChildren(
      ...candidates.map((slot) => {
        const label = document.createElement("label");
        const input = document.createElement("input");
        input.type = "radio";
        input.name = "time";
        input.value = slot.id;
        input.checked = selectedSlot === slot.id;
        input.disabled = refreshingTimes;
        const remaining = document.createElement("span");
        remaining.className = "booking-time-remaining";
        remaining.hidden = refreshingTimes;
        if (service?.fixedGroup || service?.bookingMode === "appointment") {
          remaining.textContent = "1 booking left";
        } else if ((service?.peoplePerTicket ?? 1) > 1) {
          const units = Math.floor(
            slot.remaining / (service?.peoplePerTicket ?? 1),
          );
          remaining.textContent = `${units} ${units === 1 ? "ticket" : "tickets"} left`;
        } else {
          remaining.textContent = `${slot.remaining} ${slot.remaining === 1 ? "place" : "places"} left`;
        }
        label.append(
          input,
          slot.minutes && slot.minutes !== service?.minutes
            ? `${slot.time} · ${formatSampleDuration(slot.minutes)} `
            : `${slot.time} `,
          remaining,
        );
        return label;
      }),
    );
    const count = candidates.length;
    renderTimeCaption(count);
    if (active === "time") next.disabled = refreshingTimes || !pricedSlot;
    renderSummary();

    if (
      direction !== undefined &&
      count &&
      !refreshingTimes &&
      !window.matchMedia("(prefers-reduced-motion: reduce)").matches
    ) {
      timeAnimation = times.animate(
        [
          {
            opacity: direction ? 0.95 : 0.68,
            translate: `${direction * 5}px 0`,
          },
          { opacity: 1, translate: "0 0" },
        ],
        { duration: 180, easing: "cubic-bezier(0.16, 1, 0.3, 1)" },
      );
    }
  }

  function renderTimeCaption(count: number) {
    const date = selectedDay ? shortDateLabel.format(asDate(selectedDay)) : "";
    const heading = date
      ? `Times for ${date}`
      : "Choose a date to see its times.";
    timeCaption.textContent = timeNotice || heading;
    timeStatus.textContent = refreshingTimes
      ? "Checking availability."
      : timeNotice ||
        (date
          ? `${count} ${count === 1 ? "time" : "times"} available for ${date}.`
          : "");
  }

  function renderCalendar() {
    const month = isoDate(calendarMonth).slice(0, 7);
    get("[data-booking-month]").textContent = monthLabel.format(calendarMonth);
    const available = new Set(slots.map(({ date }) => date));
    const first = (calendarMonth.getUTCDay() + 6) % 7;
    const length = new Date(
      Date.UTC(
        calendarMonth.getUTCFullYear(),
        calendarMonth.getUTCMonth() + 1,
        0,
      ),
    ).getUTCDate();
    const days = Array.from({ length }, (_, index) => {
      const date = `${month}-${String(index + 1).padStart(2, "0")}`;
      const button = document.createElement("button");
      button.type = "button";
      button.textContent = String(index + 1);
      button.dataset.bookingDay = date;
      button.disabled = !available.has(date);
      button.setAttribute("aria-label", dateLabel.format(asDate(date)));
      button.setAttribute("aria-pressed", String(date === selectedDay));
      button.setAttribute("aria-controls", times.id);
      return button;
    });
    const headers = weekdays.map((day) => {
      const label = document.createElement("span");
      label.textContent = day;
      label.setAttribute("aria-hidden", "true");
      return label;
    });
    dates.replaceChildren(
      ...headers,
      ...Array.from({ length: first }, () => document.createElement("span")),
      ...days,
    );
    dates.inert = refreshingTimes;
    get<HTMLButtonElement>('[data-booking-action="previous-month"]').disabled =
      refreshingTimes || month <= today().slice(0, 7);
    const horizon = asDate(today());
    const finalDay = slots.at(-1)?.date;
    if (finalDay) horizon.setTime(asDate(finalDay).getTime());
    get<HTMLButtonElement>('[data-booking-action="next-month"]').disabled =
      refreshingTimes || month >= isoDate(horizon).slice(0, 7);
  }

  let linkedSlot = "";
  async function loadAvailability(
    preferred?: Slot,
    preferredCount?: number,
    keepCount = true,
  ) {
    slotQuote?.abort();
    pricedSlot = undefined;
    availability?.abort();
    const controller = new AbortController();
    availability = controller;
    const previousDay = preferred?.date ?? "";
    const previousSlot = preferred?.id ?? linkedSlot;
    linkedSlot = "";
    slots = [];
    selectedDay = previousDay;
    selectedSlot = previousSlot;
    guestsField.hidden = true;
    refreshingTimes = true;
    timeNotice = "";
    renderCalendar();
    renderTimes();
    dateStatus.textContent = "";
    availabilityContact.hidden = true;
    const service = currentService();
    try {
      if (!service) throw new Error();
      const result = await fetchSlots(
        service.id,
        service.minGuests,
        controller.signal,
      );
      if (controller.signal.aborted) return;
      slots = result ?? [];
      const restored = slots.find(({ id }) => id === previousSlot);
      const first = restored ?? slots[0];
      selectedDay = slots.some(({ date }) => date === previousDay)
        ? previousDay
        : (restored?.date ?? "");
      selectedSlot = restored?.id ?? "";
      if (previousDay && !selectedDay) {
        timeNotice = `No times left on ${shortDateLabel.format(asDate(previousDay))}. Choose another date.`;
      } else if (previousSlot && !restored) {
        timeNotice = "That time is unavailable. Choose another time.";
      }
      const visibleDay = selectedDay || first?.date;
      if (visibleDay) {
        calendarMonth = firstOfMonth(asDate(visibleDay));
      }
      dateStatus.textContent = first
        ? ""
        : result === null
          ? "Online booking is unavailable for this session."
          : "No times are available. Try another session.";
      availabilityContact.hidden = Boolean(first);
      setGuests(
        service,
        keepCount ? preferredCount : service.minGuests,
        restored,
      );
      if (restored && !keepCount) {
        timeNotice =
          "Availability changed. Check the remaining places and choose your guest count again.";
      }
      void updateSlotPrice(service, restored);
    } catch {
      if (!controller.signal.aborted) {
        slots = [];
        selectedDay = "";
        selectedSlot = "";
        dateStatus.textContent =
          "Availability is temporarily unavailable. Choose the session again to retry.";
      }
    } finally {
      if (!controller.signal.aborted) {
        refreshingTimes = false;
        renderCalendar();
        renderTimes(0);
      }
    }
  }

  function renderSummary() {
    const service = currentService();
    const committed =
      selection?.service.id === service?.id ? selection : undefined;
    const slot =
      active === "time"
        ? slots.find(({ id }) => !refreshingTimes && id === selectedSlot)
        : committed?.slot;
    const day = active === "time" ? selectedDay : slot?.date;
    const count = active === "time" ? Number(guests.value) : committed?.guests;
    const sessionName = service?.name ?? "";
    const visitDate = day ? dateLabel.format(asDate(day)) : "";
    const visitTime =
      slot && count
        ? ` at ${slot.time} · ${count} ${count === 1 ? "guest" : "guests"}`
        : "";
    const title = get<HTMLElement>("[data-booking-summary-session]");
    const detail = get<HTMLElement>("[data-booking-summary-date]");
    if (title.textContent !== sessionName) title.textContent = sessionName;
    if (detail.textContent !== visitDate + visitTime) {
      detail.textContent = visitDate + visitTime;
    }
    title.hidden = !sessionName;
    detail.hidden = !visitDate;
    get<HTMLElement>("[data-booking-empty]").hidden = Boolean(service);
    const discount = active === "review" ? appliedPromo?.discount : undefined;
    discountRow.hidden = !slot || !discount;
    if (discount) {
      get("[data-booking-discount] dd").textContent =
        `−${formatBookingPrice(discount)}`;
    }
    if (active === "review") {
      get("[data-booking-payment-instruction]").textContent =
        quotedTotal === 0
          ? "Your promo code covers the total. Confirm to book your session."
          : "You’ll enter your payment details on Stripe.";
      if (!saving)
        next.textContent =
          quotedTotal === 0 ? "Confirm booking" : nextLabel.review;
    }
    const price =
      active === "time" ? pricedSlot?.amount : (quotedTotal ?? slot?.amount);
    get<HTMLElement>("[data-booking-totals]").hidden =
      !slot || price === undefined;
    if (slot && service && count && price !== undefined) {
      get("[data-booking-total]").textContent = formatBookingPrice(price);
    }
  }

  function show(step: Step, focus = true) {
    if (step !== "review" && promoRequest) {
      promoRequest.abort();
      promoRequest = undefined;
      promoApply.disabled = false;
      promoStatus.textContent = "";
    }
    if (active === "time" && step !== "time") {
      availability?.abort();
      slotQuote?.abort();
      refreshingTimes = false;
      timeAnimation?.cancel();
    }
    active = step;
    for (const panel of panels) {
      panel.hidden = panel.dataset.bookingStep !== step;
      panel.disabled = panel.hidden;
    }
    const index = bookingSteps.findIndex(({ id }) => id === step);
    progress.hidden = step === "payment";
    for (const [position, { id }] of bookingSteps.entries()) {
      const item = get(`[data-booking-progress="${id}"]`);
      const editable = index > position;
      item.classList.toggle("is-complete", editable);
      get<HTMLElement>(
        `[data-booking-progress="${id}"] [data-progress-label]`,
      ).hidden = editable;
      get<HTMLButtonElement>(
        `[data-booking-progress="${id}"] [data-progress-edit]`,
      ).hidden = !editable;
      if (position === index) item.setAttribute("aria-current", "step");
      else item.removeAttribute("aria-current");
    }
    get<HTMLElement>("[data-booking-actions]").hidden = step === "payment";
    get<HTMLButtonElement>('[data-booking-action="back"]').hidden =
      step === "session";
    next.textContent = nextLabel[step];
    next.formNoValidate = step === "details";
    next.disabled =
      step === "time"
        ? !pricedSlot
        : step === "session" && !services.some(({ soldOut }) => !soldOut);
    if (step === "review") {
      promoField.hidden = selection?.service.bookingMode === "appointment";
      get("[data-booking-guest-summary]").textContent =
        `${name.value} · ${email.value}`;
    }
    renderSummary();
    if (focus) {
      const heading = get<HTMLElement>(`[data-booking-step="${step}"] h2`);
      heading.focus({ preventScroll: true });
      (step === "payment" ? heading : progress).scrollIntoView({
        block: step === "payment" ? "nearest" : "start",
        behavior: "instant",
      });
    }
  }

  function edit(step: Step) {
    show(step);
    if (step === "time")
      void loadAvailability(selection?.slot, selection?.guests);
  }

  function showPromoStatus(message: string, invalid = false) {
    promoStatus.textContent = message;
    if (invalid) promoInput.setAttribute("aria-invalid", "true");
    else promoInput.removeAttribute("aria-invalid");
  }

  function readPromoPrice(result: unknown) {
    if (
      !result ||
      typeof result !== "object" ||
      !("amount" in result) ||
      !("discount" in result)
    )
      return;
    const { amount, discount } = result;
    if (
      typeof amount === "number" &&
      Number.isSafeInteger(amount) &&
      amount >= 0 &&
      typeof discount === "number" &&
      Number.isSafeInteger(discount) &&
      discount > 0
    ) {
      return { amount, discount };
    }
  }

  async function applyPromo() {
    if (
      !api ||
      active !== "review" ||
      promoField.hidden ||
      !selection ||
      saving ||
      promoRequest
    )
      return;
    const code = promoInput.value.trim();
    if (!code) {
      showPromoStatus("Enter a promo code.", true);
      promoInput.focus();
      return;
    }
    const controller = new AbortController();
    promoRequest = controller;
    promoApply.disabled = true;
    next.disabled = true;
    submitError.hidden = true;
    showPromoStatus("Checking promo code…");
    try {
      const { slot, service, guests } = selection;
      const response = await fetch(api, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: "promo_quote",
          slot: slot.id,
          service: service.id,
          guests,
          promoCode: code,
        }),
        signal: AbortSignal.any([
          controller.signal,
          AbortSignal.timeout(8_000),
        ]),
      });
      const result: unknown = await response.json();
      if (promoRequest !== controller) return;
      const price = response.ok ? readPromoPrice(result) : undefined;
      if (!price) {
        if (appliedPromo) {
          appliedPromo = undefined;
          quotedTotal = undefined;
          renderSummary();
        }
        const message =
          result &&
          typeof result === "object" &&
          "error" in result &&
          typeof result.error === "string"
            ? result.error
            : "Couldn’t check your promo code. Try again or clear it to continue.";
        showPromoStatus(message, response.status === 422);
        return;
      }
      quotedTotal = price.amount;
      appliedPromo = { code, discount: price.discount };
      showPromoStatus(
        `Promo code applied. You save ${formatBookingPrice(price.discount)}.`,
      );
      renderSummary();
    } catch {
      if (promoRequest === controller)
        showPromoStatus(
          "Couldn’t check your promo code. Try again or clear it to continue.",
        );
    } finally {
      if (promoRequest === controller) {
        promoRequest = undefined;
        promoApply.disabled = false;
        next.disabled = false;
      }
    }
  }

  promoApply.addEventListener("click", () => void applyPromo());
  promoInput.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
      event.preventDefault();
      void applyPromo();
    }
  });
  promoInput.addEventListener("input", () => {
    promoRequest?.abort();
    promoRequest = undefined;
    promoApply.disabled = false;
    if (appliedPromo) quotedTotal = undefined;
    appliedPromo = undefined;
    showPromoStatus("");
    submitError.hidden = true;
    if (!saving) next.disabled = false;
    renderSummary();
  });

  function setGuestError(field: (typeof guestFields)[number], message: string) {
    const { input, error } = field;
    if (error.textContent !== message) error.textContent = message;
    error.hidden = !message;
    if (message) input.setAttribute("aria-invalid", "true");
    else input.removeAttribute("aria-invalid");
  }

  function checkGuestField(field: (typeof guestFields)[number]) {
    const { input, missingMessage } = field;
    let message = "";
    if (!input.value.trim()) message = missingMessage;
    else if (input === email && !email.validity.valid) {
      message = "Enter a valid email address, such as name@domain.com.";
    }
    setGuestError(field, message);
    return Boolean(message);
  }

  for (const field of guestFields) {
    field.input.addEventListener("input", () => {
      fieldStatus.textContent = "";
      if (field.input.hasAttribute("aria-invalid")) checkGuestField(field);
    });
  }

  form.addEventListener("reset", () => {
    fieldStatus.textContent = "";
    for (const field of guestFields) setGuestError(field, "");
  });

  form.addEventListener("change", (event) => {
    const target = event.target;
    if (target instanceof HTMLInputElement && target.name === "service") {
      if (selection?.service.id !== target.value) selection = undefined;
      renderSummary();
    }
    if (target === guests && active === "time") {
      selection = undefined;
      slotError.hidden = true;
      const service = currentService();
      if (service)
        void updateSlotPrice(
          service,
          slots.find(({ id }) => id === selectedSlot),
        );
    }
    if (target instanceof HTMLInputElement && target.name === "time") {
      const service = currentService();
      const slot = slots.find(({ id }) => id === target.value);
      if (!service || !slot) return;
      selection = undefined;
      selectedSlot = slot.id;
      slotError.hidden = true;
      const count = Number(guests.value);
      setGuests(service, count, slot);
      timeNotice =
        count > Number(guests.value)
          ? `Guest count adjusted to ${guests.value} for this time.`
          : "";
      renderTimeCaption(times.childElementCount);
      void updateSlotPrice(service, slot);
    }
  });

  form.addEventListener("click", (event) => {
    if (!(event.target instanceof Element) || saving) return;
    const button = event.target.closest("button");
    if (!button) return;
    const step = button.closest<HTMLElement>("[data-booking-progress]")?.dataset
      .bookingProgress;
    if (step === "session" || step === "time" || step === "details") {
      edit(step);
      return;
    }
    if (button.dataset.bookingDay) {
      const day = button.dataset.bookingDay;
      if (refreshingTimes || day === selectedDay) return;
      const direction = !selectedDay || day > selectedDay ? 1 : -1;
      selectedDay = day;
      selectedSlot = "";
      slotQuote?.abort();
      pricedSlot = undefined;
      guestsField.hidden = true;
      timeNotice = "";
      slotError.hidden = true;
      for (const day of dates.querySelectorAll<HTMLButtonElement>(
        "[data-booking-day]",
      )) {
        day.setAttribute("aria-pressed", String(day === button));
      }
      renderTimes(direction);
      return;
    }
    switch (button.dataset.bookingAction) {
      case "back":
        edit(
          bookingSteps[bookingSteps.findIndex(({ id }) => id === active) - 1]
            .id,
        );
        break;
      case "previous-month":
      case "next-month":
        calendarMonth = firstOfMonth(
          calendarMonth,
          button.dataset.bookingAction === "next-month" ? 1 : -1,
        );
        selectedDay = "";
        selectedSlot = "";
        slotQuote?.abort();
        pricedSlot = undefined;
        guestsField.hidden = true;
        timeNotice = "";
        renderCalendar();
        renderTimes();
        break;
      case "details":
        show("details");
        break;
      case "check-payment":
        void showPaymentResult();
        break;
      case "new-payment-booking": {
        const url = new URL(location.href);
        url.searchParams.delete("booking");
        url.searchParams.delete("checkout");
        history.replaceState(history.state, "", url);
        paymentReturn = undefined;
        quotedTotal = undefined;
        requestFingerprint = "";
        submitError.hidden = true;
        if (pickAnotherTime && selection) {
          setGuests(selection.service, selection.guests);
          get("[data-booking-picked-service]").textContent =
            selection.service.name;
          edit("time");
        } else {
          form.reset();
          selection = undefined;
          show("session");
          void loadCatalog();
        }
        break;
      }
    }
  });

  async function showPaymentResult() {
    if (!api || !paymentReturn || saving) return;
    saving = true;
    const { attempt: pendingAttempt, mode } = paymentReturn;
    const heading = get("[data-booking-payment-heading]");
    const note = get("[data-booking-payment-note]");
    const reference = get<HTMLElement>("[data-booking-payment-reference]");
    const check = get<HTMLButtonElement>(
      '[data-booking-action="check-payment"]',
    );
    const newBooking = get<HTMLButtonElement>(
      '[data-booking-action="new-payment-booking"]',
    );
    check.disabled = true;
    newBooking.hidden = true;
    let retry = false;

    try {
      for (let poll = 0; poll < 6; poll++) {
        const result = await checkPayment(
          api,
          pendingAttempt,
          mode === "cancel" && poll === 0,
        );
        if (!result) {
          heading.textContent = "Booking reference unavailable";
          note.textContent =
            "If you made a payment, contact us before booking again.";
          break;
        }
        const { status, visit } = result;
        const service = services.find(({ id }) => id === visit.service);
        if (service) {
          get<HTMLInputElement>(
            `input[name="service"][value="${CSS.escape(service.id)}"]`,
          ).checked = true;
          selection = {
            service,
            guests: visit.guests,
            slot: {
              id: visit.slot,
              date: visit.date,
              time: visit.time,
              remaining: 0,
              amount: visit.amount,
            },
          };
          quotedTotal = visit.amount;
          renderSummary();
        }
        heading.textContent = paymentMessages[status].heading;
        note.textContent = paymentMessages[status].note;
        reference.textContent = `Booking reference ${result.reference}`;
        reference.hidden = false;
        if (status !== "pending") {
          pickAnotherTime = status === "cancelled" || status === "expired";
          newBooking.hidden = !pickAnotherTime && status !== "paid";
          newBooking.textContent = pickAnotherTime
            ? "Choose another time"
            : "Book another session";
          break;
        }
        if (poll === 5) {
          heading.textContent = "Payment still processing";
          retry = true;
        } else {
          await new Promise((resolve) => setTimeout(resolve, 1_500));
        }
      }
    } catch {
      heading.textContent = "Payment status unavailable";
      note.textContent = "Check again before starting another booking.";
      retry = true;
    } finally {
      saving = false;
      check.disabled = false;
      check.hidden = !retry;
    }
  }

  async function startCheckout(reservation: Selection) {
    if (!api || saving || promoRequest) return;
    if (!promoField.hidden && promoInput.value.trim() && !appliedPromo) {
      await applyPromo();
      return;
    }
    let redirecting = false;
    saving = true;
    submitError.hidden = true;
    next.disabled = true;
    promoInput.readOnly = true;
    promoApply.disabled = true;
    next.textContent =
      quotedTotal === 0 ? "Confirming booking…" : "Opening Stripe…";
    submitStatus.textContent = next.textContent;
    const input = {
      slot: reservation.slot.id,
      service: reservation.service.id,
      guests: reservation.guests,
      name: name.value.trim(),
      email: email.value.trim(),
      action: "checkout",
      amount: quotedTotal ?? reservation.slot.amount,
      ...(appliedPromo ? { promoCode: appliedPromo.code } : {}),
    };
    const fingerprint = JSON.stringify(input);
    if (requestFingerprint !== fingerprint) attempt = crypto.randomUUID();
    requestFingerprint = fingerprint;
    try {
      const response = await fetch(api, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ ...input, attempt }),
        signal: AbortSignal.timeout(20_000),
      });
      if (response.status === 422) {
        const result: unknown = await response.json().catch(() => null);
        if (
          result &&
          typeof result === "object" &&
          "promoUnavailable" in result &&
          result.promoUnavailable === true
        ) {
          appliedPromo = undefined;
          quotedTotal = undefined;
          showPromoStatus(
            "This promo code is no longer available for the selected session. Try another code or clear it.",
            true,
          );
          renderSummary();
          promoInput.focus();
          return;
        }
        submitError.textContent =
          result &&
          typeof result === "object" &&
          "error" in result &&
          typeof result.error === "string" &&
          result.error.trim()
            ? result.error
            : "Check your guest details and try again.";
        submitError.hidden = false;
        return;
      }
      if (response.status === 409) {
        const result: unknown = await response.json().catch(() => null);
        const conflict = result && typeof result === "object" ? result : {};
        const updatedAmount =
          "amount" in conflict ? conflict.amount : undefined;
        if (typeof updatedAmount === "number") {
          const updatedPromo = readPromoPrice(conflict);
          if (appliedPromo && updatedPromo) {
            appliedPromo.discount = updatedPromo.discount;
            showPromoStatus(
              `Promo code applied. You save ${formatBookingPrice(updatedPromo.discount)}.`,
            );
          }
          quotedTotal = updatedAmount;
          renderSummary();
          submitError.textContent = `The total changed to ${formatBookingPrice(updatedAmount)}. Review the updated total before continuing.`;
          submitError.hidden = false;
          return;
        }
        selection = undefined;
        edit("time");
        slotError.textContent =
          "checkoutExpired" in conflict && conflict.checkoutExpired === true
            ? "Your checkout window closed. Choose an available time to try again."
            : "This slot is no longer available for your group. Choose another time.";
        slotError.hidden = false;
        return;
      }
      if (!response.ok) throw new Error();
      const result: unknown = await response.json();
      if (result && typeof result === "object") {
        const url =
          "checkoutUrl" in result
            ? stripeCheckoutUrl(result.checkoutUrl)
            : undefined;
        if (url) {
          location.assign(url.href);
          redirecting = true;
          return;
        }
        if ("checkStatus" in result && result.checkStatus === true) {
          const returnUrl = new URL(location.href);
          returnUrl.searchParams.set("booking", attempt);
          returnUrl.searchParams.set("checkout", "return");
          history.replaceState(history.state, "", returnUrl);
          paymentReturn = readPaymentReturn(returnUrl.searchParams);
          show("payment");
          return;
        }
      }
      throw new Error();
    } catch {
      submitError.textContent =
        "Stripe checkout is temporarily unavailable. Try continuing again before starting another booking.";
      submitError.hidden = false;
    } finally {
      if (!redirecting) {
        saving = false;
        promoInput.readOnly = false;
        promoApply.disabled = false;
        submitStatus.textContent = "";
        if (active === "review") {
          next.disabled = false;
          renderSummary();
        }
        if (active === "payment") void showPaymentResult();
      }
    }
  }

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    const service = currentService();
    const slot = pricedSlot;
    if (active === "session" && service) {
      const previous =
        selection?.service.id === service.id ? selection : undefined;
      selection = previous;
      setGuests(service, previous?.guests);
      get("[data-booking-picked-service]").textContent = service.name;
      slotError.hidden = true;
      edit("time");
    } else if (active === "time" && service && slot && !refreshingTimes) {
      selection = { service, slot, guests: Number(guests.value) };
      quotedTotal = undefined;
      appliedPromo = undefined;
      promoInput.value = "";
      showPromoStatus("");
      show("details");
    } else if (active === "details" && selection) {
      const [firstInvalid] = guestFields.filter(checkGuestField);
      if (firstInvalid) {
        if (document.activeElement === firstInvalid.input) {
          fieldStatus.textContent = firstInvalid.error.textContent;
        } else {
          fieldStatus.textContent = "";
          firstInvalid.input.focus();
        }
        return;
      }
      fieldStatus.textContent = "";
      submitError.hidden = true;
      show("review");
    } else if (active === "review" && selection) {
      void startCheckout(selection);
    }
  });

  async function loadCatalog() {
    const catalog = get<HTMLElement>("[data-booking-catalog]");
    const status = get<HTMLElement>("[data-booking-catalog-status]");
    catalog.hidden = Boolean(api);
    next.disabled = Boolean(api);
    if (api) {
      status.hidden = false;
      status.textContent = "Checking sessions…";
      try {
        const url = new URL(api);
        url.search = new URLSearchParams({ action: "catalog" }).toString();
        const response = await fetch(url, {
          cache: "no-store",
          signal: AbortSignal.timeout(20000),
        });
        // The separate demo backend has no catalog endpoint.
        if (response.status !== 422) {
          if (!response.ok) throw new Error("Booking catalog unavailable");
          const result: unknown = await response.json();
          if (!result || typeof result !== "object" || !("mode" in result)) {
            throw new Error("Invalid booking catalog");
          }
          if (result.mode === "dated") {
            if (
              !("services" in result) ||
              !Array.isArray(result.services) ||
              !result.services.every(isDatedService)
            ) {
              throw new Error("Invalid ticketed sessions");
            }
            services = result.services;
            renderCatalog(catalog, services);
          } else if (result.mode !== "legacy") {
            throw new Error("Unknown booking catalog mode");
          }
        }
        status.hidden = true;
      } catch {
        status.textContent =
          "Sessions are temporarily unavailable. Reload the page to try again.";
        return;
      }
    }
    catalog.hidden = false;
    const requested = new URLSearchParams(window.location.search).get(
      "session",
    );
    for (const input of catalog.querySelectorAll<HTMLInputElement>(
      'input[name="service"]',
    )) {
      input.checked = !input.disabled && input.value === requested;
    }
    if (!services.length) {
      status.textContent = "No sessions are currently available.";
      status.hidden = false;
    }
    show("session", false);
    if (requested && currentService()?.id === requested) {
      linkedSlot = new URLSearchParams(location.search).get("slot") ?? "";
      if (linkedSlot) {
        get("[data-booking-picked-service]").textContent =
          currentService()!.name;
        edit("time");
      }
    } else if (requested && services.length) {
      status.textContent =
        "The selected session is unavailable. Choose another option.";
      status.hidden = false;
    }
    if (api) {
      void Promise.allSettled(
        services
          .filter(({ soldOut }) => !soldOut)
          .map((service) =>
            loadSessionPrice(
              service,
              get<HTMLElement>(`[data-booking-session-price="${service.id}"]`),
            ),
          ),
      );
    }
  }

  form.inert = false;
  if (paymentReturn && api) {
    show("payment");
    void showPaymentResult();
  } else {
    show("session", false);
    void loadCatalog();
  }
  window.addEventListener("pageshow", (event) => {
    if (event.persisted && active === "review" && saving) {
      saving = false;
      next.disabled = false;
      next.textContent = nextLabel.review;
      submitStatus.textContent = "";
    }
  });
}

const form = document.querySelector("form#booking-demo");
if (form instanceof HTMLFormElement) initialiseBooking(form);
