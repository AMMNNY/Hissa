// Icons exported from Figma live in src/assets/icons as <name>-<size>.svg
const files = import.meta.glob('../assets/icons/*.svg', { eager: true, query: '?url', import: 'default' });
const icons = Object.fromEntries(
  Object.entries(files).map(([path, url]) => [path.split('/').pop().replace('.svg', ''), url]),
);

export default function Icon({ name, className, alt = '' }) {
  const size = parseInt(name.split('-').pop(), 10);
  return <img className={className} src={icons[name]} width={size} height={size} alt={alt} />;
}
