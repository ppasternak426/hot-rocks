import { sanityClient } from "sanity:client";
import { z } from "astro/zod";

const entry = z.object({
  id: z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/),
  name: z.string().min(1),
  group: z.enum(["shared", "guided", "private", "events"]),
  mode: z.enum(["online", "request", "information"]),
  paused: z.boolean(),
  notice: z.string().nullish(),
  startsAt: z.iso.datetime({ offset: true }).nullish(),
  price: z.number().positive().nullish(),
  minutes: z.number().positive().nullish(),
});
export type CatalogEntry = z.infer<typeof entry>;
export async function getBookingCatalog() {
  const rows = await sanityClient.fetch<unknown>(
    `*[_type in ["saunaSession","event"] && hideFromBooking != true] | order(offer.order asc, _createdAt asc) {
 "id":slug.current,"name":title,"mode":coalesce(salesMode,"request"),
 "group":select(_type=="event"=>"events",coalesce(select(salesMode=="online"=>offer.group),bookingGroup,"guided")),
 "paused":salesMode=="online" && coalesce(bookingPaused,false),
 "notice":availabilityNotice,startsAt,
 "price":select(salesMode=="online"=>offer.price,salesMode=="request"=>requestPrice),
 "minutes":select(salesMode=="online"=>offer.minutes,durationMinutes)
 }`,
    {},
    { perspective: "published" },
  );
  return z.array(entry).parse(rows);
}
