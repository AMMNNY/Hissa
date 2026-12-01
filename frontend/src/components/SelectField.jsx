import Icon from './Icon';

// Native <select> styled like the Figma dropdowns.
export default function SelectField({ value, onChange, children, block, ...rest }) {
  return (
    <div className={`select ${block ? 'select--block' : ''}`}>
      <select value={value} onChange={(e) => onChange(e.target.value)} {...rest}>
        {children}
      </select>
      <Icon name="chev-16" />
    </div>
  );
}
