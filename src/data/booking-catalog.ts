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
 "group":select(_type=="event"=>"events",coalesce(select(salesMode=="online"=>offer.group),bookingGroup,bookingDemo.group,select(slug.current match "private*"=>"private","guided"))),
 "paused":coalesce(bookingPaused,slug.current=="whisking-it-up"),
 "notice":availabilityNotice,startsAt,
 "price":select(salesMode=="online"=>offer.price),
 "minutes":coalesce(offer.minutes,bookingDemo.minutes)
 }`,
    {},
    { perspective: "published" },
  );
  return z.array(entry).parse(rows);
}
