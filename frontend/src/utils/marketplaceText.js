import { formatJD } from './format';

export const marketCopy = {
  en: {
    title: 'Marketplace', description: 'Explore approved rental and resale properties in Jordan.',
    filters: 'Property filters', search: 'Search properties', searchPlaceholder: 'Name or location', city: 'City', anyCity: 'Any city',
    type: 'Investment type', allTypes: 'All types', rental: 'Rental', resale: 'Resale',
    value: 'Property value', anyPrice: 'Any price', under: 'Under JD 50,000', middle: 'JD 50,000–100,000', over: 'Over JD 100,000',
    sort: 'Sort by', newest: 'Newest first', low: 'Price low to high', high: 'Price high to low', yield: 'Highest rental yield',
    clear: 'Clear filters', empty: 'No properties match these filters.', results: (from, to, total, count) => 'Showing ' + (from === to ? from : from + '–' + to) + ' of ' + total + (count === 1 ? ' property' : ' properties'),
    zero: '0 properties', loading: 'Loading properties…', unavailable: 'The marketplace is temporarily unavailable.', retry: 'Try again',
    navigation: 'Property pages', previous: 'Previous', next: 'Next', page: (number) => 'Page ' + number, skipped: 'More pages',
    jordan: 'Jordan', sharePrice: 'Price per share', estimate: 'Est. annual yield', target: 'Est. sale price', view: 'View property',
    available: (number) => number + ' shares available', funded: (number) => number + '% funded', progress: 'Offered shares funded',
  },
  ar: {
    title: 'سوق العقارات', description: 'استكشف العقارات المعتمدة للاستثمار في الإيجار وإعادة البيع في الأردن.',
    filters: 'تصفية العقارات', search: 'البحث عن عقار', searchPlaceholder: 'الاسم أو الموقع', city: 'المدينة', anyCity: 'كل المدن',
    type: 'نوع الاستثمار', allTypes: 'كل الأنواع', rental: 'إيجار', resale: 'إعادة بيع',
    value: 'قيمة العقار', anyPrice: 'كل الأسعار', under: 'أقل من ٥٠٬٠٠٠ د.أ', middle: 'من ٥٠٬٠٠٠ إلى ١٠٠٬٠٠٠ د.أ', over: 'أكثر من ١٠٠٬٠٠٠ د.أ',
    sort: 'الترتيب', newest: 'الأحدث أولًا', low: 'السعر من الأقل إلى الأعلى', high: 'السعر من الأعلى إلى الأقل', yield: 'أعلى عائد إيجاري',
    clear: 'مسح عوامل التصفية', empty: 'لا توجد عقارات مطابقة لعوامل التصفية.', results: (from, to, total) => 'عرض العقارات ' + (from === to ? from : from + '–' + to) + ' من أصل ' + total,
    zero: 'لا توجد نتائج', loading: 'جارٍ تحميل العقارات…', unavailable: 'سوق العقارات غير متاح مؤقتًا.', retry: 'حاول مرة أخرى',
    navigation: 'صفحات العقارات', previous: 'السابق', next: 'التالي', page: (number) => 'الصفحة ' + number, skipped: 'صفحات أخرى',
    jordan: 'الأردن', sharePrice: 'سعر الحصة', estimate: 'العائد السنوي المقدّر', target: 'سعر البيع المقدّر', view: 'عرض العقار',
    available: (number) => 'الحصص المتاحة: ' + number, funded: (number) => 'تمويل ' + number + '٪', progress: 'تمويل الحصص المعروضة',
  },
};

const numberFormat = { en: new Intl.NumberFormat('en-JO'), ar: new Intl.NumberFormat('ar-JO') };
const arabicMoney = new Intl.NumberFormat('ar-JO', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
const cities = {
  Amman: 'عمّان', Irbid: 'إربد', Aqaba: 'العقبة', Zarqa: 'الزرقاء', Jerash: 'جرش',
  'Al-Salt': 'السلط', Madaba: 'مادبا', Karak: 'الكرك', Sweimeh: 'السويمة',
};

export const marketNumber = (value, language) => numberFormat[language].format(value);
export const marketMoney = (value, language) =>
  value == null ? '—' : language === 'ar' ? arabicMoney.format(value) + ' د.أ' : formatJD(value);
export const marketPercent = (value, language) =>
  value == null ? '—' : marketNumber(value, language) + (language === 'ar' ? '٪' : '%');
export const marketCity = (value, language) => (language === 'ar' && cities[value]) || value;

export function marketQuery(value) {
  const normalize = (text) => text.replace(/[أإآ]/g, 'ا').replace(/\p{M}/gu, '');
  return Object.entries(cities).find(([, arabic]) => normalize(arabic) === normalize(value))?.[0] || value;
}
