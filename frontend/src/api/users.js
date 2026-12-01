import { http } from './http';

export const usersApi = {
  login: (email, password) => http.publicPost('/login', { email, password }),
  register: (data) => http.publicPost('/register', data),
  current: () => http.get('/user'),
  logout: () => http.post('/logout'),
  list: (page) => http.get('/admin/users', { page }),
};
