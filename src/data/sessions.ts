import { z } from "astro/zod";
import { sanityClient } from "sanity:client";
import { onRequestSessionId } from "./session-comparison";

const bookingDemoSchema = z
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

export type DemoService = z.infer<typeof bookingDemoSchema> & {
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
  bookingDemo: bookingDemoSchema.nullable(),
  bookingMode: z.enum(["tickets", "appointment", "request"]).nullable(),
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
    "bookingPaused": coalesce(bookingPaused, slug.current == "whisking-it-up"),
    "bookingDemo": select(salesMode == "online" => offer, bookingDemo) { group, minutes, minGuests, maxGuests, "note": coalesce(note, "") },
    "bookingMode": select(salesMode == "online" => "tickets", salesMode == "request" => "request", bookingSource.kind in ["tickets", "appointment", "request"] => bookingSource.kind, null),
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

const legacyBookingIds = new Set([
  "communal",
  "textile-free-sauna",
  "slow-sauna",
  "slow-sauna-textile-free",
  "rituals",
  "whisking-it-up",
  "private",
  "sauna-and-steak-for-two",
]);

export function onlineBooking({
  id,
  name,
  bookingDemo,
  bookingMode,
  bookingPaused,
}: z.infer<typeof sessionSchema>): DemoService | undefined {
  if (
    bookingPaused ||
    !bookingDemo ||
    id === onRequestSessionId ||
    bookingMode === "request"
  )
    return;
  if (bookingMode || legacyBookingIds.has(id)) {
    return {
      ...bookingDemo,
      id,
      name,
      bookingMode:
        bookingMode ?? (id === "private" ? "appointment" : "tickets"),
    };
  }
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
