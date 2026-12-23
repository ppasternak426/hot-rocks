import {defineArrayMember, defineField, defineType} from 'sanity'

export const legalTypes = [
  ['bookingTerms', 'Terms and Conditions'],
  ['privacyPolicy', 'Privacy Policy'],
].map(([name, title]) =>
  defineType({
    name,
    title,
    type: 'document',
    fields: [
      defineField({name: 'title', type: 'string', validation: (rule) => rule.required()}),
      defineField({name: 'updated', title: 'Last updated', type: 'date', validation: (rule) => rule.required()}),
      defineField({name: 'intro', type: 'text', rows: 3, validation: (rule) => rule.required()}),
      defineField({
        name: 'sections',
        type: 'array',
        validation: (rule) => rule.required().min(1),
        of: [
          defineArrayMember({
            name: 'section',
            type: 'object',
            fields: [
              defineField({name: 'heading', type: 'string', validation: (rule) => rule.required()}),
              defineField({
                name: 'body',
                type: 'text',
                rows: 10,
                description: 'Leave a blank line between paragraphs. Use full https links or email addresses.',
                validation: (rule) => rule.required(),
              }),
            ],
            preview: {select: {title: 'heading'}},
          }),
        ],
      }),
    ],
  }),
)
