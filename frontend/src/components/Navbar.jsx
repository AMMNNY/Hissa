import { useEffect, useRef, useState } from 'react';
import { Link, NavLink } from 'react-router-dom';
import Logo from './Logo';
import { Feedback } from './Workspace';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAction } from '../hooks/useAction';
import { initials } from '../utils/format';
import { marketMoney } from '../utils/marketplaceText';
import { homeFor } from '../utils/roles';
import { walletText } from '../utils/walletText';

const LINKS = {
  investor: [['/properties', 'Marketplace'], ['/share-market', 'Share market'], ['/portfolio', 'Portfolio'], ['/wallet', 'Wallet']],
  owner: [['/owner/properties', 'Overview'], ['/owner/properties/new', 'Add property'], ['/wallet', 'Wallet']],
  admin: [['/admin', 'Overview'], ['/admin/verifications', 'Verifications'], ['/admin/finance', 'Finance'], ['/admin/users', 'Users']],
};

const arabic = {
  Marketplace: 'سوق العقارات', 'Share market': 'سوق الحصص', Portfolio: 'استثماراتي', Wallet: 'المحفظة',
  Overview: 'نظرة عامة', 'Add property': 'أضف عقارًا', Verifications: 'المراجعات',
  Finance: 'المالية', Users: 'المستخدمون', Notifications: 'الإشعارات', Profile: 'الملف الشخصي',
  'Main navigation': 'التنقل الرئيسي', 'Account menu': 'قائمة الحساب', 'Log out': 'تسجيل الخروج',
  'Logging out…': 'جارٍ تسجيل الخروج…',
};

export default function Navbar() {
  const { user, wallet, logout } = useAuth();
  const { language, direction } = useLanguage();
  const [menu, setMenu] = useState(false);
  const menuRef = useRef(null);
  const action = useAction();
  const labelFor = (label) => language === 'ar' ? arabic[label] : label;
  const availableLabel = walletText[language].available;
  const available = marketMoney(wallet?.available_balance, language);

  useEffect(() => {
    function close(event) {
      if (event.key === 'Escape' || (event.type === 'pointerdown' && !menuRef.current?.contains(event.target))) setMenu(false);
    }
    document.addEventListener('pointerdown', close);
    document.addEventListener('keydown', close);
    return () => {
      document.removeEventListener('pointerdown', close);
      document.removeEventListener('keydown', close);
    };
  }, []);

  return (
    <header className="navbar" lang={language} dir={direction}>
      <Logo to={homeFor(user.role)} />
      <nav className="nav-links" aria-label={labelFor('Main navigation')}>
        {LINKS[user.role].map(([url, label]) => (
          <NavLink key={url} to={url} end className={({ isActive }) => 'nav-link' + (isActive ? ' active' : '')}>{labelFor(label)}</NavLink>
        ))}
      </nav>
      <div className="nav-right" ref={menuRef}>
        {wallet && <Link className="wallet-pill" to="/wallet" title={availableLabel} aria-label={availableLabel + ' ' + available}>
          <bdi className="wallet-pill__value">{available}</bdi>
        </Link>}
        <Link className="notification-link" to="/notifications">{labelFor('Notifications')}</Link>
        <button className="avatar" type="button" aria-label={labelFor('Account menu')} aria-expanded={menu} aria-controls="account-menu" onClick={() => setMenu(!menu)}>
          {initials(user.name)}
        </button>
        {menu && (
          <div className="user-menu" id="account-menu">
            <p className="user-menu__name" dir="auto">{user.name}</p>
            <p className="user-menu__email" dir="ltr">{user.email}</p>
            {wallet && <Link className="user-menu__link user-menu__balance" to="/wallet" onClick={() => setMenu(false)}>
              <span>{availableLabel}</span><bdi className="wallet-pill__value">{available}</bdi>
            </Link>}
            <Link className="user-menu__link" to="/profile" onClick={() => setMenu(false)}>{labelFor('Profile')}</Link>
            <button type="button" className="user-menu__item" disabled={action.busy} onClick={() => action.run(logout)}>
              {labelFor(action.busy ? 'Logging out…' : 'Log out')}
            </button>
            <Feedback error={action.error} />
          </div>
        )}
      </div>
    </header>
  );
}
