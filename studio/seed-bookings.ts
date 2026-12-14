// Run from studio with bun run sanity exec seed-bookings.ts --with-user-token
import {getCliClient} from 'sanity/cli'

async function seedBookings() {
  const client = getCliClient({apiVersion: '2026-03-01'}).withConfig({useCdn: false})
  const {projectId, dataset} = client.config()
  if (projectId !== 'mdwbejwr' || dataset !== 'production') throw Error('Wrong dataset')
  const rows = await client.fetch<{_id: string; _rev: string; slug: string; salesMode?: string}[]>(
    '*[_type in ["saunaSession","event"]]{_id,_rev,"slug":slug.current,salesMode}',
    {},
    {perspective: 'raw'},
  )
  const tx = client.transaction()
  for (const resource of [
    {_type: 'bookingResource', _id: 'resource-main', title: 'Lough View', capacity: 15},
    {_type: 'bookingResource', _id: 'resource-forest', title: 'Forest View', capacity: 8},
    {_type: 'bookingSettings', _id: 'bookingSettings', daysAhead: 90, notice: 10},
  ]) {
    tx.createIfNotExists<Record<string, unknown>>(resource)
  }
  const defaults: Record<string, [number, number]> = {
    communal: [15.5, 60],
    'slow-sauna': [25.5, 120],
    'textile-free-sauna': [15.5, 60],
    'slow-sauna-textile-free': [25.5, 120],
    rituals: [56, 180],
    'sauna-and-steak-for-two': [77, 60],
    private: [125, 60],
  }
  for (const [order, [slug, [price, minutes]]] of Object.entries(defaults).entries()) {
    const candidates = rows.filter((row) => row.slug === slug)
    const row = candidates[0]
    if (
      candidates.length !== 1 ||
      row._id.startsWith('drafts.') ||
      rows.some((d) => d._id === 'drafts.' + row._id)
    )
      throw Error('Check draft or duplicate: ' + slug)
    if (row.salesMode) continue
    const forest = slug === 'private'
    const ritual = slug === 'rituals'
    const pair = slug === 'sauna-and-steak-for-two'
    const offer = {
      group: forest || pair ? 'private' : ritual ? 'guided' : 'shared',
      order,
      resource: {_type: 'reference', _ref: forest ? 'resource-forest' : 'resource-main'},
      capacityMode: forest || ritual ? 'exclusive' : 'shared',
      pricing: forest ? 'group' : pair ? 'couple' : 'person',
      price,
      minutes,
      quantity: forest ? 1 : pair ? 2 : ritual ? 8 : 15,
      minGuests: pair ? 2 : 1,
      maxGuests: pair ? 2 : forest || ritual ? 8 : 15,
      ...(forest ? {notice: 1440} : {}),
    }
    tx.patch(row._id, (p) => p.ifRevisionId(row._rev).setIfMissing({salesMode: 'online', offer}))
  }
  await tx.commit({visibility: 'sync'})
  console.log(
    await client.fetch('*[salesMode=="online"]{title,offer,"capacity":offer.resource->capacity}'),
  )
}
void seedBookings()
