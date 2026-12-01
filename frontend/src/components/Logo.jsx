import { Link } from 'react-router-dom';
import Icon from './Icon';

export default function Logo({ to = '/', light = false, onClick }) {
  return (
    <Link to={to} onClick={onClick} className={`logo ${light ? 'logo--light' : ''}`}>
      <span className="logo__mark">
        <Icon name="house-white-20" />
      </span>
      <span className="logo__text">Hissa</span>
    </Link>
  );
}
