import { http } from './http';

export const dashboardApi = {
  get: (role) => http.get('/' + role + '/dashboard'),
  notifications: (page) => http.get('/notifications', { page }),
  markRead: (id) => http.patch('/notifications/' + id + '/read'),
};
