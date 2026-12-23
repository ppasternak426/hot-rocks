import {legalTypes} from './legal'
import {bookingResource, bookingSettings} from './booking'
import {ticketedSessionType} from './ticketedSessionType'
import {contentTypes} from './contentTypes'
import {eventType} from './eventType'
import {homepageEventsType} from './homepageEventsType'
import {homepageOpinionsType} from './homepageOpinionsType'
import {saunaSessionType} from './saunaSessionType'
import {homepageSessionsType} from './homepageSessionsType'

export const schemaTypes = [
  bookingResource,
  bookingSettings,
  eventType,
  homepageEventsType,
  saunaSessionType,
  ticketedSessionType,
  homepageSessionsType,
  homepageOpinionsType,
  ...legalTypes,
  ...contentTypes,
]
