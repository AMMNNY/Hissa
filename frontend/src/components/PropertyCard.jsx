import { Link } from 'react-router-dom';
import Availability from './Availability';
import Badge from './Badge';
import Icon from './Icon';
import { PropertyImage } from './PropertyVisual';
import { marketCity, marketCopy, marketMoney, marketPercent } from '../utils/marketplaceText';

export default function PropertyCard({ property, language = 'en', featured = false, to, actionLabel }) {
  const copy = marketCopy[language];
  const rental = property.investment_type === 'rental';
  const estimated = property.estimated_returns;
  const estimate = rental
    ? marketPercent(estimated?.estimated_gross_annual_yield_percent, language)
    : marketMoney(estimated?.target_selling_price, language);

  return (
    <article className="card property-card">
      <PropertyImage property={property} featured={featured} className="property-card__image" />
      <div className="property-card__body">
        <div className="listing-title">
          <h2 className="property-card__title" dir="auto">{property.title}</h2>
          <Badge tone="info">{rental ? copy.rental : copy.resale}</Badge>
        </div>
        <p className="location"><Icon name="pin-14" /><span dir="auto">{marketCity(property.city, language)}, {copy.jordan}</span></p>
        <dl className="listing-metrics">
          <div><dt>{copy.sharePrice}</dt><dd><bdi>{marketMoney(property.share_price, language)}</bdi></dd></div>
          <div><dt>{rental ? copy.estimate : copy.target}</dt><dd><bdi>{estimate}</bdi></dd></div>
        </dl>
        <Availability property={property} language={language} />
        <Link to={to || '/properties/' + property.id} className="btn btn--soft btn--block">{actionLabel || copy.view}</Link>
      </div>
    </article>
  );
}
