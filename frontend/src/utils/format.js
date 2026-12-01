export function formatJD(value) {
  if (value == null || value === '') return '—';
  const [whole, fractional = ''] = String(value).split('.');
  return 'JD ' + whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + fractional.padEnd(3, '0');
}

export const formatYield = (value) => value == null ? '—' : value + '%';
export const formatNumber = (value) => value == null || value === '' ? '—' : Number(value).toLocaleString('en-JO');

export function formatDate(value, language = 'en') {
  if (!value) return '—';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '—';
  return new Intl.DateTimeFormat(language === 'ar' ? 'ar-JO' : 'en-GB', { dateStyle: 'medium', timeZone: 'Asia/Amman' }).format(date);
}

export function initials(name = '') {
  return name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || '?';
}

export const labelFor = (value = '') =>
  String(value ?? '').replaceAll('_', ' ').replace(/^./, (letter) => letter.toUpperCase());

export function formData(form) {
  const data = new FormData(form);
  for (const [name, value] of data) {
    if (value instanceof File && !value.name) data.delete(name);
  }
  return data;
}
