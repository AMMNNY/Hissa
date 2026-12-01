import { marketCopy, marketNumber } from '../utils/marketplaceText';

export default function Availability({ property, language = 'en' }) {
  const copy = marketCopy[language];
  const percent = Math.min(100, Math.max(0, Number(property.funding_percent) || 0));

  return (
    <div className="availability">
      <div className="availability__labels">
        <span className="availability__available">{copy.available(marketNumber(property.available_shares, language))}</span>
        <span className="availability__sold">{copy.funded(marketNumber(percent, language))}</span>
      </div>
      <progress className="funding-progress" aria-label={copy.progress} max={100} value={percent} />
    </div>
  );
}
