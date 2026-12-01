import { Link } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import Icon from './Icon';
import './Footer.css';

const copy = {
  en: {
    description: 'Explore fractional real estate investment in Jordan through a simulated marketplace for rental and resale properties.',
    quick: 'Quick Links',
    investment: 'Investment',
    contact: 'Contact',
    home: 'Home',
    explore: 'Explore Properties',
    how: 'How It Works',
    about: 'About Hissa',
    rental: 'Rental Investment',
    resale: 'Resale Investment',
    list: 'List Your Property',
    location: 'Amman, Jordan',
    copyright: '© 2026 Hissa. All rights reserved.',
    risk: 'Hissa uses simulated transactions. Real estate investments carry risk, including possible loss of capital. Returns are not guaranteed.',
  },
  ar: {
    description: 'استكشف الاستثمار العقاري الجزئي في الأردن عبر سوق محاكاة لعقارات الإيجار وإعادة البيع.',
    quick: 'روابط سريعة',
    investment: 'الاستثمار',
    contact: 'تواصل معنا',
    home: 'الرئيسية',
    explore: 'استكشف العقارات',
    how: 'كيف تعمل حصة',
    about: 'عن حصة',
    rental: 'الاستثمار في عقارات الإيجار',
    resale: 'الاستثمار في عقارات إعادة البيع',
    list: 'أدرج عقارك',
    location: 'عمّان، الأردن',
    copyright: '© 2026 حصة. جميع الحقوق محفوظة.',
    risk: 'العمليات على حصة محاكاة. ينطوي الاستثمار العقاري على مخاطر تشمل احتمال خسارة رأس المال، والعوائد غير مضمونة.',
  },
};

const contactPhone = import.meta.env.VITE_CONTACT_PHONE;
const contactEmail = import.meta.env.VITE_CONTACT_EMAIL;

const contactIcons = {
  phone: 'M7 3H4a1 1 0 0 0-1 1 17 17 0 0 0 17 17 1 1 0 0 0 1-1v-3l-5-2-2 2a13 13 0 0 1-7-7l2-2-2-5Z',
  email: 'M3 6h18v12H3zM3 7l9 6 9-6',
  location: 'M12 21s7-6 7-12a7 7 0 1 0-14 0c0 6 7 12 7 12Zm0-9a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
};

function ContactIcon({ name }) {
  return <svg className="site-footer__contact-icon" width="19" height="19" viewBox="0 0 24 24" fill="none"
    stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
    <path d={contactIcons[name]} />
  </svg>;
}

function FooterLinks({ heading, links }) {
  return (
    <nav aria-label={heading}>
      <h2>{heading}</h2>
      <ul>{links.map(([label, to]) => (
        <li key={to}><Link to={to} state={to.includes('#') ? undefined : { scrollToTop: true }}>{label}</Link></li>
      ))}</ul>
    </nav>
  );
}

export default function Footer() {
  const { language, direction } = useLanguage();
  const { user } = useAuth();
  const text = copy[language];
  const explore = user?.role === 'investor' ? '/properties' : '/#featured';
  let list = '/auth?mode=signup&role=owner';
  if (user) list = user.role === 'owner' ? '/owner/properties/new' : '/#list-property';

  return (
    <footer className="site-footer" lang={language} dir={direction}>
      <div className="site-footer__inner">
        <div className="site-footer__grid">
          <div className="site-footer__brand">
            <Link to="/" state={{ scrollToTop: true }} className="logo logo--light site-footer__logo">
              <span className="logo__mark"><Icon name="house-white-20" /></span>
              <span className="logo__text" dir="ltr">
                <span lang="en">Hissa</span><span className="site-footer__divider" aria-hidden="true"> | </span><span lang="ar">حصة</span>
              </span>
            </Link>
            <p>{text.description}</p>
          </div>
          <FooterLinks heading={text.quick} links={[
            [text.home, '/'], [text.explore, explore], [text.how, '/#how'], [text.about, '/#about'],
          ]} />
          <FooterLinks heading={text.investment} links={[
            [text.rental, '/#rental-investment'], [text.resale, '/#resale-investment'], [text.list, list],
          ]} />
          <section aria-label={text.contact}>
            <h2>{text.contact}</h2>
            <address>
              <ul>
                {contactPhone && <li><ContactIcon name="phone" /><a href={'tel:' + contactPhone} dir="ltr">{contactPhone}</a></li>}
                {contactEmail && <li><ContactIcon name="email" /><a href={'mailto:' + contactEmail} dir="ltr">{contactEmail}</a></li>}
                <li><ContactIcon name="location" /><span>{text.location}</span></li>
              </ul>
            </address>
          </section>
        </div>
        <div className="site-footer__legal">
          <p>{text.copyright}</p>
          <p>{text.risk}</p>
        </div>
      </div>
    </footer>
  );
}
