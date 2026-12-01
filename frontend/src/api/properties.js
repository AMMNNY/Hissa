import { http } from './http';

const ownerPath = (id) => '/owner/properties' + (id == null ? '' : '/' + id);

export const propertiesApi = {
  featured: () => http.publicGet('/featured-properties'),
  featuredImage: (id, image) => http.publicFile('/featured-properties/' + id + '/images/' + image),
  list: (filters) => http.get('/marketplace', filters),
  getById: (id) => http.get('/marketplace/' + id),
  listOwned: (page) => http.get(ownerPath(), { page }),
  getOwned: (id) => http.get(ownerPath(id)),
  geocode: (query, language) => http.post(ownerPath() + '/geocode', { query, language }),
  create: (data) => http.post(ownerPath(), data),
  update: (id, data) => http.patch(ownerPath(id), data),
  listAdmin: (filters) => http.get('/admin/properties', filters),
  listPending: (page) => http.get('/admin/property-verifications', { page }),
  review: (id, decision, admin_notes) => http.patch('/admin/property-verifications/' + id, { decision, admin_notes }),
  addImage: (id, form) => http.post(ownerPath(id) + '/images', form),
  makePrimary: (id, image) => http.patch(ownerPath(id) + '/images/' + image + '/primary'),
  removeImage: (id, image) => http.del(ownerPath(id) + '/images/' + image),
  addDocument: (id, form) => http.post(ownerPath(id) + '/documents', form),
  removeDocument: (id, document) => http.del(ownerPath(id) + '/documents/' + document),
  image: (id, image) => http.file('/properties/' + id + '/images/' + image),
  document: (id, document) => http.file('/properties/' + id + '/documents/' + document),
  revenues: (id, page) => http.get(ownerPath(id) + '/revenues', { page }),
  addRevenue: (id, form) => http.post(ownerPath(id) + '/revenues', form),
  sale: (id) => http.get(ownerPath(id) + '/sale').catch((error) => {
    if (error.status === 404) return null;
    throw error;
  }),
  addSale: (id, form) => http.post(ownerPath(id) + '/sale', form),
  proof: (type, id) => http.file('/' + type + '/' + id + '/proof'),
  reviewQueue: (type, filters) => http.get('/admin/' + type, filters),
  reviewIncome: (type, id, decision) => http.patch('/admin/' + type + '/' + id + '/review', { decision }),
  distribute: (type, id) => http.post('/admin/' + type + '/' + id + '/distribute'),
};
