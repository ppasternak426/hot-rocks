import {defineField, defineType} from 'sanity'

export const bookingResource = defineType({
  name: 'bookingResource',
  title: 'Resource',
  type: 'document',
  fields: [
    defineField({name: 'title', type: 'string', validation: (r) => r.required()}),
    defineField({
      name: 'capacity',
      type: 'number',
      validation: (r) => r.required().integer().min(1).max(500),
    }),
  ],
})

export const bookingSettings = defineType({
  name: 'bookingSettings',
  title: 'Booking settings',
  type: 'document',
  fields: [
    defineField({
      name: 'daysAhead',
      title: 'Days available to book',
      type: 'number',
      initialValue: 90,
      validation: (r) => r.required().integer().min(1).max(365),
    }),
    defineField({
      name: 'notice',
      title: 'Default booking cut-off in minutes',
      type: 'number',
      initialValue: 10,
      validation: (r) => r.required().integer().min(0).max(525600),
    }),
  ],
  preview: {prepare: () => ({title: 'Booking settings'})},
})

export const bookingFields = (event: boolean) => [
  defineField({
    name: 'hideFromBooking',
    title: 'Hide from booking page',
    type: 'boolean',
    initialValue: false,
    description: 'Hide this listing on /book only. Close sales separately in Event Schedule.',
  }),
  defineField({
    name: 'salesMode',
    title: 'Availability',
    type: 'string',
    initialValue: event ? 'information' : 'request',
    options: {
      list: [
        {title: 'Book online', value: 'online'},
        {title: 'By request', value: 'request'},
        ...(event ? [{title: 'Information only', value: 'information'}] : []),
      ],
    },
    validation: (r) => r.required(),
  }),
  defineField({
    name: 'offer',
    title: 'Online booking',
    type: 'object',
    hidden: ({document}) => document?.salesMode !== 'online',
    validation: (r) =>
      r.custom(async (value, ctx) => {
        if (ctx.document?.salesMode !== 'online') return true
        if (!value) return 'Complete online booking settings.'
        const offer = value as {
          pricing?: string
          peoplePerTicket?: number
          minGuests?: number
          maxGuests?: number
          quantity?: number
          resource?: {_ref?: string}
          capacityMode?: string
        }
        const unit =
          offer.pricing === 'couple'
            ? 2
            : offer.pricing === 'ticket'
              ? (offer.peoplePerTicket ?? 1)
              : 1
        if ((offer.minGuests ?? 1) % unit || (offer.maxGuests ?? 1) % unit)
          return 'Guest limits must be multiples of the number of people per ticket.'
        const fixed = offer.pricing === 'group'
        if (fixed && (offer.quantity !== 1 || offer.capacityMode === 'shared'))
          return 'A fixed group requires one ticket and exclusive or independent capacity.'
        if (!fixed && (offer.quantity ?? 0) * unit < (offer.minGuests ?? 1))
          return 'Provide enough tickets for the minimum group.'
        if (offer.capacityMode !== 'independent' && offer.resource?._ref) {
          const capacity = await ctx
            .getClient({apiVersion: '2026-03-01'})
            .fetch<number | null>('*[_id==$id][0].capacity', {id: offer.resource._ref})
          if (
            !capacity ||
            (offer.maxGuests ?? 0) > capacity ||
            (!fixed && (offer.quantity ?? 0) * unit > capacity)
          )
            return 'Check the published resource capacity and the number of tickets.'
        }
        return true
      }),
    fields: [
      defineField({
        name: 'group',
        title: 'Booking section',
        type: 'string',
        initialValue: event ? 'events' : 'shared',
        options: {
          list: event
            ? [{title: 'Events', value: 'events'}]
            : [
                {title: 'Shared sauna', value: 'shared'},
                {title: 'Guided experiences', value: 'guided'},
                {title: 'Private sauna and packages', value: 'private'},
              ],
        },
        validation: (r) => r.required(),
      }),
      defineField({
        name: 'order',
        title: 'Display order',
        type: 'number',
        initialValue: 0,
        validation: (r) => r.integer(),
      }),
      defineField({
        name: 'capacityMode',
        type: 'string',
        options: {list: ['shared', 'exclusive', 'independent']},
        validation: (r) => r.required(),
      }),
      defineField({
        name: 'resource',
        type: 'reference',
        to: [{type: 'bookingResource'}],
        hidden: ({parent}) => parent?.capacityMode === 'independent',
        validation: (r) =>
          r.custom(
            (value, ctx) =>
              (ctx.parent as {capacityMode?: string})?.capacityMode === 'independent' ||
              !!value ||
              'Choose a resource.',
          ),
      }),
      defineField({
        name: 'pricing',
        type: 'string',
        options: {
          list: [
            {title: 'Per person', value: 'person'},
            {title: 'Per couple', value: 'couple'},
            {title: 'Fixed group price', value: 'group'},
            {title: 'Per ticket', value: 'ticket'},
          ],
        },
        validation: (r) => r.required(),
      }),
      defineField({
        name: 'price',
        title: 'Default price in GBP',
        type: 'number',
        validation: (r) => r.required().min(0.3).max(10000).precision(2),
      }),
      defineField({
        name: 'minutes',
        title: 'Duration in minutes',
        type: 'number',
        validation: (r) => r.required().integer().min(15).max(480),
      }),
      defineField({
        name: 'quantity',
        title: 'Default tickets per start',
        type: 'number',
        validation: (r) => r.required().integer().min(1).max(500),
      }),
      defineField({
        name: 'peoplePerTicket',
        title: 'People per ticket',
        type: 'number',
        hidden: ({parent}) => parent?.pricing !== 'ticket',
        validation: (r) => r.integer().min(1).max(500),
      }),
      defineField({
        name: 'minGuests',
        title: 'Minimum guests per order',
        type: 'number',
        validation: (r) => r.required().integer().min(1),
      }),
      defineField({
        name: 'maxGuests',
        title: 'Maximum guests per order',
        type: 'number',
        validation: (r) => r.required().integer().min(r.valueOfField('minGuests')).max(500),
      }),
      defineField({
        name: 'notice',
        title: 'Booking cut-off in minutes',
        type: 'number',
        validation: (r) => r.integer().min(0).max(525600),
      }),
      defineField({name: 'note', title: 'Booking note', type: 'string'}),
    ],
  }),
]
