import {bookingFields} from './booking'
import {defineField, defineType} from 'sanity'

const sourceSlug = /^[a-z0-9]+(?:-[a-z0-9]+)*$/

export const saunaSessionType = defineType({
  name: 'saunaSession',
  title: 'Sauna session',
  type: 'document',
  fields: [
    ...bookingFields(false),
    defineField({
      name: 'requestPrice',
      title: 'Price on request (GBP)',
      type: 'number',
      hidden: ({document}) => document?.salesMode !== 'request',
      validation: (rule) => rule.positive().precision(2),
    }),
    defineField({
      name: 'bookingGroup',
      title: 'Session category',
      type: 'string',
      hidden: ({document}) => document?.salesMode === 'online',
      options: {list: [
        {title: 'Shared sauna', value: 'shared'},
        {title: 'Guided experiences', value: 'guided'},
        {title: 'Private sauna and packages', value: 'private'},
      ]},
    }),
    defineField({name: 'title', type: 'string', validation: (rule) => rule.required()}),
    defineField({
      name: 'slug',
      type: 'slug',
      description: 'Used in the link to this session. Keep it stable after publication.',
      options: {source: 'title'},
      validation: (rule) =>
        rule
          .required()
          .custom((slug) =>
            !slug?.current || /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug.current)
              ? true
              : 'Use lowercase letters, numbers and hyphens.',
          ),
    }),
    defineField({
      name: 'summary',
      title: 'Short description',
      description: 'A short blurb for the homepage card and session list.',
      type: 'text',
      rows: 2,
      validation: (rule) => rule.required(),
    }),
    defineField({
      name: 'description',
      title: 'Full description',
      description: 'The full description shown on the individual session page.',
      type: 'text',
      rows: 4,
      validation: (rule) => rule.required(),
    }),
    defineField({
      name: 'durationMinutes',
      title: 'Duration in minutes',
      type: 'number',
      hidden: ({document}) => document?.salesMode === 'online',
      validation: (rule) => rule.integer().positive(),
    }),
    defineField({
      name: 'bookingPaused',
      hidden: ({document}) => document?.salesMode !== 'online',
      title: 'Pause online booking',
      description:
        'Stop online sales without removing the session from the catalogue.',
      type: 'boolean',
    }),
    defineField({
      name: 'availabilityNotice',
      hidden: ({document}) => document?.salesMode !== 'online' || !document?.bookingPaused,
      title: 'Availability notice',
      description: 'Shown above the full session description while online booking is paused.',
      type: 'text',
      rows: 2,
    }),
    defineField({
      // Preserve historical values without exposing obsolete controls or validators.
      name: 'bookingDemo',
      type: 'object',
      hidden: true,
      readOnly: true,
      fields: [
        defineField({name: 'group', type: 'string'}),
        defineField({name: 'minutes', type: 'number'}),
        defineField({name: 'minGuests', type: 'number'}),
        defineField({name: 'maxGuests', type: 'number'}),
        defineField({name: 'note', type: 'string'}),
        defineField({name: 'billing', type: 'string'}),
        defineField({name: 'samplePrice', type: 'number'}),
      ],
    }),
    defineField({
      name: 'image',
      type: 'image',
      validation: (rule) => rule.required().assetRequired(),
      fields: [
        defineField({
          name: 'alt',
          title: 'Alternative text',
          type: 'string',
          validation: (rule) => rule.required(),
        }),
      ],
    }),
  ],
})
