import {defineConfig, defineSingleton} from 'sanity'
import {structureTool} from 'sanity/structure'
import {visionTool} from '@sanity/vision'
import {schemaTypes} from './schemaTypes'

export default defineConfig({
  name: 'default',
  title: 'The Hot Rocks Sauna',

  projectId: 'mdwbejwr',
  dataset: 'production',

  plugins: [
    structureTool({
      structure: (S) => {
        const root = S.defaults()
        return root.items(
          (root.getItems() ?? []).filter(
            (item) => !('getId' in item) || item.getId() !== 'ticketedSessionType',
          ),
        )
      },
    }),
    visionTool(),
  ],

  document: {
    newDocumentOptions: (options) =>
      options.filter((option) => option.templateId !== 'ticketedSessionType'),
    singletons: [
      defineSingleton({documentId: 'bookingTerms', schemaType: 'bookingTerms', title: 'Terms and Conditions'}),
      defineSingleton({documentId: 'privacyPolicy', schemaType: 'privacyPolicy', title: 'Privacy Policy'}),
      defineSingleton({
        documentId: 'bookingSettings',
        schemaType: 'bookingSettings',
        title: 'Booking settings',
      }),
      defineSingleton({
        documentId: 'homepageOpinions',
        schemaType: 'homepageOpinions',
        title: 'Homepage opinions',
      }),
      defineSingleton({
        documentId: 'homepageEvents',
        schemaType: 'homepageEvents',
        title: 'Homepage events',
      }),
      defineSingleton({
        documentId: 'homepageSessions',
        schemaType: 'homepageSessions',
        title: 'Homepage sessions',
      }),
      defineSingleton({
        documentId: 'saunaBenefits',
        schemaType: 'saunaBenefits',
        title: 'Sauna benefits',
      }),
      defineSingleton({documentId: 'firstVisit', schemaType: 'firstVisit', title: 'First Visit'}),
      defineSingleton({
        documentId: 'visitSettings',
        schemaType: 'visitSettings',
        title: 'Visit and contact',
      }),
      defineSingleton({documentId: 'photoGallery', schemaType: 'photoGallery', title: 'Gallery'}),
      defineSingleton({
        documentId: 'homeContent',
        schemaType: 'homeContent',
        title: 'Homepage copy',
      }),
      defineSingleton({documentId: 'aboutContent', schemaType: 'aboutContent', title: 'About'}),
    ],
  },

  schema: {
    types: schemaTypes,
  },
})
