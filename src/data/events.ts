import { z } from "astro/zod";
import { sanityClient } from "sanity:client";

const eventSchema = z.object({
  slug: z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/),
  title: z.string().trim().min(1),
  shortDescription: z.string().trim().nullish(),
  description: z.string().trim().min(1),
  hideFromBooking: z.boolean(),
  salesMode: z.enum(["information", "request", "online"]),
  startsAt: z.iso.datetime({ offset: true }).nullish(),
  image: z
    .object({
      url: z.url(),
      alt: z.string().trim().min(1),
      width: z.number().int().positive(),
      height: z.number().int().positive(),
    })
    .nullable(),
});

export type SaunaEvent = z.infer<typeof eventSchema>;

const eventProjection = `{
  "slug": slug.current,
  title,
  shortDescription,
  description,
  "hideFromBooking":coalesce(hideFromBooking,false),
  "salesMode": coalesce(salesMode, "request"),
  startsAt,
  "image": select(defined(image.asset) => image {
    alt,
    "url": asset->url,
    "width": asset->metadata.dimensions.width,
    "height": asset->metadata.dimensions.height
  })
}`;

const eventsQuery = `*[_type == "event"] | order(dateTime(startsAt) asc) ${eventProjection}`;
const eventDateFormatter = new Intl.DateTimeFormat("en-GB", {
  dateStyle: "long",
  timeStyle: "short",
  timeZone: "Europe/London",
});

const compactEventDateFormatter = new Intl.DateTimeFormat("en-GB", {
  day: "numeric",
  month: "short",
  timeZone: "Europe/London",
});

const eventTimeFormatter = new Intl.DateTimeFormat("en-GB", {
  timeStyle: "short",
  timeZone: "Europe/London",
});

export function formatCompactEventDate(startsAt?: string | null) {
  if (!startsAt) return { day: "Date", time: "TBA" };
  const date = new Date(startsAt);
  return {
    day: compactEventDateFormatter.format(date),
    time: eventTimeFormatter.format(date),
  };
}

export function formatEventDate(startsAt?: string | null): string {
  if (!startsAt) return "Date to be announced";
  return eventDateFormatter.format(new Date(startsAt));
}

export async function getPublishedEvents(): Promise<SaunaEvent[]> {
  const events = await sanityClient.fetch<unknown>(
    eventsQuery,
    {},
    {
      perspective: "published",
    },
  );
  return z.array(eventSchema).parse(events);
}

export async function getEventLists(now = Date.now()) {
  const events = await getPublishedEvents();
  return {
    upcoming: events.filter(
      ({ startsAt }) => startsAt && Date.parse(startsAt) > now,
    ),
    past: events
      .filter(({ startsAt }) => startsAt && Date.parse(startsAt) <= now)
      .reverse(),
    undated: events.filter(({ startsAt }) => !startsAt),
  };
}

export async function getEventMessage() {
  const message = await sanityClient.fetch<string | null>(
    '*[_type == "homepageEvents" && _id == "homepageEvents"][0].emptyMessage',
    {},
    { perspective: "published" },
  );
  return (
    message?.trim() ||
    "We don’t have any upcoming events just now. Check back here or follow us on social media for new dates. We’d love to see you by the lough!"
  );
}
