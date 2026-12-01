import { http } from './http';

export const investmentsApi = {
  portfolio: (page) => http.get('/portfolio', { page }),
  investmentDetails: (property, page) => http.get('/portfolio/' + property, { page }),
  ownerInvestors: (property, page) => http.get('/owner/properties/' + property + '/investors', { page }),
  listAll: (page) => http.get('/admin/investments', { page }),
  pendingPurchase: (property, userId) => http.pendingFinancial('/marketplace/' + property + '/purchases', userId),
  purchase: (property, shares_count, userId) =>
    http.financial('/marketplace/' + property + '/purchases', { shares_count }, userId),
};
