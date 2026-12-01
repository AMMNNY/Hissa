export const homeFor = (role) =>
  role === 'admin' ? '/admin' : role === 'owner' ? '/owner/properties' : '/properties';
