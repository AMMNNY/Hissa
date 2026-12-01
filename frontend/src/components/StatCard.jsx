import Icon from './Icon';

export default function StatCard({ label, value, icon, tone, small }) {
  return (
    <div className={`card stat-card ${small ? 'stat-card--sm' : ''}`}>
      <div>
        <p className="stat-card__label">{label}</p>
        <p className="stat-card__value">{value}</p>
      </div>
      <div className={`icon-tile tone-${tone}`}>
        <Icon name={icon} />
      </div>
    </div>
  );
}
