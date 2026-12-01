// Use integer fils for exact client-side comparisons.
export function toFils(amount) {
  const parts = /^(-?)(\d+)(?:\.(\d{1,3}))?$/.exec(String(amount));
  if (!parts) return null;
  const [, sign, whole, decimals = ''] = parts;
  return BigInt(sign + whole + decimals.padEnd(3, '0'));
}

export function normalizeAmount(value) {
  const arabicDigits = '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹';
  return value.trim().replace(/[٠-٩۰-۹]/g, (digit) => String(arabicDigits.indexOf(digit) % 10)).replaceAll('٫', '.');
}

export function fromFils(fils) {
  if (fils === null) return null;
  const sign = fils < 0n ? '-' : '';
  const absolute = fils < 0n ? -fils : fils;
  return sign + absolute / 1000n + '.' + String(absolute % 1000n).padStart(3, '0');
}

export function wholeShares(value) {
  return /^\d+$/.test(value) && Number.isSafeInteger(Number(value)) ? Number(value) : 0;
}
