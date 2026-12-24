import {defineField, defineType} from 'sanity'

export const homepageEventsType = defineType({
  name: 'homepageEvents',
  title: 'Homepage events',
  type: 'document',
  fields: [
    defineField({
      name: 'emptyMessage',
      title: 'Message when there are no upcoming events',
      description:
        'All published events with a future start time appear automatically. This message appears on the homepage and Events page above the social links from Visit settings.',
      type: 'text',
      rows: 3,
      initialValue:
        'We don’t have any upcoming events just now. Check back here or follow us on social media for new dates. We’d love to see you by the lough!',
    }),
  ],
})
