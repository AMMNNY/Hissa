import { http } from './http';

export const walletApi = {
  show: () => http.get('/wallet'),
  transactions: (page) => http.get('/wallet/transactions', { page }),
  withdrawals: (page) => http.get('/wallet/withdrawals', { page }),
  deposit: (amount, userId) => http.financial('/wallet/deposits', { amount }, userId),
  withdraw: (amount, userId) => http.financial('/wallet/withdrawals', { amount }, userId),
  adminList: (params) => http.get('/admin/withdrawals', params),
  review: (id, decision, admin_notes) => http.patch('/admin/withdrawals/' + id + '/review', { decision, admin_notes }),
  process: (id) => http.post('/admin/withdrawals/' + id + '/process'),
};
