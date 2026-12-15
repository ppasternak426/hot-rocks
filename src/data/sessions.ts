import { z } from "astro/zod";
import { sanityClient } from "sanity:client";

const offerSchema = z
  .object({
    group: z.enum(["shared", "guided", "private", "events"]),
    minutes: z.number().int().positive(),
    minGuests: z.number().int().positive(),
    maxGuests: z.number().int().positive(),
    note: z.string().optional(),
  })
  .refine(({ minGuests, maxGuests }) => maxGuests >= minGuests, {
    message: "Maximum guests must be at least the minimum guest count",
  });

export type DemoService = z.infer<typeof offerSchema> & {
  id: string;
  name: string;
  bookingMode: "tickets" | "appointment";
  peoplePerTicket?: number;
  fixedGroup?: boolean;
  soldOut?: boolean;
  firstDate?: string;
  firstTime?: string;
};

const sessionSchema = z.object({
  _id: z.string(),
  id: z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/),
  name: z.string().min(1),
  summary: z.string().min(1),
  description: z.string().min(1),
  bookingPaused: z.boolean(),
  hideFromBooking: z.boolean().default(false),
  availabilityNotice: z.string().nullable(),
  offer: offerSchema.nullable(),
  bookingGroup: z.enum(["shared", "guided", "private"]).nullish(),
  salesMode: z.enum(["online", "request", "information"]),
  image: z.object({
    url: z.url(),
    alt: z.string().min(1),
    width: z.number().int().positive(),
    height: z.number().int().positive(),
  }),
});

const catalogSchema = z.object({
  sessions: z.array(sessionSchema),
  selectedIds: z.array(z.string()),
});

const catalogQuery = `{
  "sessions": *[_type == "saunaSession"] | order(_createdAt asc, _id asc) {
    _id,
    "id": slug.current,
    "name": title,
    summary,
    description,
    availabilityNotice,
    "hideFromBooking":coalesce(hideFromBooking,false),
    "bookingPaused": salesMode == "online" && coalesce(bookingPaused,false),
    "salesMode":coalesce(salesMode,"request"),
    bookingGroup,
    "offer": select(salesMode == "online" => offer {group,minutes,minGuests,maxGuests,"note":coalesce(note,"")}),
    image {
      alt,
      "url": asset->url,
      "width": asset->metadata.dimensions.width,
      "height": asset->metadata.dimensions.height
    }
  },
  "selectedIds": coalesce(
    *[_id == "homepageSessions" && _type == "homepageSessions"][0].featuredSessions[0...3][]._ref,
    []
  )
}`;

type Session = z.infer<typeof sessionSchema>;
export function onlineBooking({
  id,
  name,
  offer,
  salesMode,
  bookingPaused,
}: Session): DemoService | undefined {
  if (salesMode !== "online" || bookingPaused || !offer) return;
  return { ...offer, id, name, bookingMode: "tickets" };
}
export function bookingLabel(session: Session) {
  if (session.salesMode === "information") return "Information only";
  if (session.bookingPaused) return "Bookings paused";
  if (session.salesMode === "request") return "By enquiry";
  return session.hideFromBooking ? null : "Book online";
}

export async function getSessionCatalog() {
  const data = await sanityClient.fetch<unknown>(
    catalogQuery,
    {},
    { perspective: "published" },
  );
  const { sessions, selectedIds } = catalogSchema.parse(data);
  const sessionsById = new Map(
    sessions.map((session) => [session._id, session]),
  );
  const featured = [...new Set(selectedIds)]
    .map((id) => sessionsById.get(id))
    .filter((session) => session !== undefined);

  return {
    featured,
    all: sessions,
  };
}
