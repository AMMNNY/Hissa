import { formatNumber } from '../utils/format';

// Text input that shows 150,000 but keeps a plain digit string in state.
export default function MoneyInput({ value, onChange, ...rest }) {
  return (
    <input
      className="input"
      inputMode="numeric"
      value={formatNumber(value)}
      onChange={(e) => onChange(e.target.value.replace(/\D/g, ''))}
      {...rest}
    />
  );
}
