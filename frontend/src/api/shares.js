import { http } from './http';

const purchasePath = (id) => '/share-listings/' + id + '/purchase';

export const shareApi = {
  listings: (page, mine) => http.get('/share-listings', { page, mine: mine ? 1 : undefined }),
  listing: (id) => http.get('/share-listings/' + id),
  holdings: (page, propertyId) => http.get('/portfolio/holdings', { page, property_id: propertyId }),
  list: (data, userId) => http.financial('/share-listings', data, userId),
  cancel: (id) => http.del('/share-listings/' + id),
  purchase: (id, shares_count, userId) => http.financial(purchasePath(id), { shares_count }, userId),
  pending: (id, userId) => http.pendingFinancial(purchasePath(id), userId),
  pendingListing: (userId) => http.pendingFinancial('/share-listings', userId),
  performance: (year, month, propertyId) => http.get('/portfolio/performance', { year, month, property_id: propertyId }),
};
