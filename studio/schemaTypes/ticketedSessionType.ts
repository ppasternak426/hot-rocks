import {defineField, defineType} from 'sanity'

export const ticketedSessionType = defineType({
  name: 'ticketedSessionType',
  title: 'Ticketed session type',
  type: 'document',
  fields: [
    defineField({name: 'title', type: 'string', validation: (rule) => rule.required()}),
    defineField({
      name: 'slug',
      type: 'slug',
      description: 'Booking identifier. Keep it stable. Use the same identifier as the session page if there is one.',
      options: {source: 'title'},
      validation: (rule) =>
        rule.required().custom((slug) =>
          !slug?.current || /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug.current)
            ? true
            : 'Use lowercase letters, numbers and hyphens.',
        ),
    }),
    defineField({
      name: 'group',
      title: 'Booking section',
      type: 'string',
      options: {
        list: [
          {title: 'Shared sauna', value: 'shared'},
          {title: 'Guided experiences', value: 'guided'},
          {title: 'Private sauna and packages', value: 'private'},
        ],
      },
      validation: (rule) => rule.required(),
    }),
    defineField({
      name: 'sharesSaunaCapacity',
      title: 'Count against shared sauna capacity',
      type: 'boolean',
      initialValue: true,
      validation: (rule) => rule.required(),
    }),
    defineField({
      name: 'peoplePerTicket',
      title: 'People per ticket',
      type: 'number',
      initialValue: 1,
      validation: (rule) => rule.required().integer().min(1).max(15),
    }),
    defineField({
      name: 'minutes',
      title: 'Default duration in minutes',
      type: 'number',
      validation: (rule) => rule.required().integer().min(15).max(480),
    }),
    defineField({
      name: 'maxTickets',
      title: 'Maximum tickets per checkout',
      type: 'number',
      validation: (rule) => rule.required().integer().min(1).max(15),
    }),
    defineField({name: 'bookingPaused', title: 'Pause online booking', type: 'boolean'}),
    defineField({name: 'note', title: 'Booking note', type: 'string'}),
  ],
})
