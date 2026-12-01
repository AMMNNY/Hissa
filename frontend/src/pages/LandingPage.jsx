import { Link } from 'react-router-dom';
import { propertiesApi } from '../api/properties';
import hero from '../assets/hissa-landing-hero.jpg';
import Icon from '../components/Icon';
import LanguageSwitcher from '../components/LanguageSwitcher';
import Logo from '../components/Logo';
import PropertyCard from '../components/PropertyCard';
import { Empty } from '../components/Workspace';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAsync } from '../hooks/useAsync';
import { homeFor } from '../utils/roles';
import { landingCopy } from './landingCopy';

const icons = ['building-green-24', 'wallet-24', 'trend-green-22'];
const benefits = ['coin-24', 'info-green-16', 'trend-blue-24'];
const investmentSections = ['rental-investment', 'resale-investment'];

function LandingLinks({ copy, label }) {
  return <nav aria-label={label} className="landing-links">
    <Link to="#how">{copy.howLink}</Link><Link to="#featured">{copy.featuredLink}</Link><Link to="#faq">{copy.faqLink}</Link>
  </nav>;
}

export default function LandingPage() {
  const { language, direction } = useLanguage();
  const { user } = useAuth();
  const copy = landingCopy[language];
  const featured = useAsync(propertiesApi.featured, []);
  const primary = user ? homeFor(user.role) : '/auth?mode=signup';
  const primaryLabel = user ? (user.role === 'investor' ? copy.market : copy.dashboard) : copy.signup;

  function featureLink(id) {
    if (!user) return { to: '/auth?mode=login&next=' + encodeURIComponent('/properties/' + id), actionLabel: copy.featuredView };
    if (user.role !== 'investor') return { to: primary, actionLabel: copy.dashboard };
    return { to: '/properties/' + id };
  }

  return (
    <div className="landing" lang={language} dir={direction}>
      <header className="landing-header">
        <div className="landing-shell landing-header__inner">
          <Logo onClick={() => window.scrollTo(0, 0)} />
          <LandingLinks copy={copy} label={copy.nav} />
          <div className="landing-header__actions">
            <LanguageSwitcher />
            {!user && <Link className="landing-login" to="/auth?mode=login">{copy.login}</Link>}
            <Link className="btn btn--primary btn--sm" to={primary}>{primaryLabel}</Link>
          </div>
        </div>
      </header>

      <main id="landing-main">
        <section className="landing-hero" aria-labelledby="landing-title">
          <img src={hero} alt={copy.heroImage} fetchPriority="high" />
          <div className="landing-shell landing-hero__inner">
            <p className="landing-hero__label">{copy.heroLabel}</p>
            <h1 id="landing-title">{copy.heroTitle}</h1>
            <p className="landing-hero__description">{copy.heroDescription}</p>
            <div className="landing-buttons">
              <Link to="#featured" className="btn landing-btn--light btn--lg">{copy.heroBrowse}</Link>
              <Link to={primary} className="btn landing-btn--outline btn--lg">{primaryLabel}</Link>
            </div>
            <p className="landing-hero__note">{copy.simulation}</p>
          </div>
        </section>

        <section className="landing-section landing-shell landing-fractional" id="about">
          <div className="landing-section__heading"><h2>{copy.fractionalTitle}</h2><p>{copy.fractionalBody}</p></div>
          <p className="landing-fractional__note">{copy.fractionalNote}</p>
        </section>

        <section className="landing-section landing-tint" id="how">
          <div className="landing-shell">
            <div className="landing-section__heading"><h2>{copy.howTitle}</h2></div>
            <ol className="landing-steps">
              {copy.steps.map(([title, body], index) => (
                <li key={title}><span className="landing-icon"><Icon name={icons[index]} /></span><h3>{title}</h3><p>{body}</p></li>
              ))}
            </ol>
          </div>
        </section>

        <section className="landing-section landing-shell" id="featured">
          <div className="landing-section__heading">
            <h2>{copy.featuredTitle}</h2><p>{copy.featuredIntro}</p>
          </div>
          {featured.loading ? (
            <div className="property-grid" role="status" aria-label={copy.loading}>{[1, 2, 3].map((item) => <div key={item} className="skeleton landing-card-skeleton" />)}</div>
          ) : featured.error ? (
            <div className="card empty-state"><p role="alert">{copy.unavailable}</p><button type="button" className="btn btn--secondary" onClick={featured.reload}>{copy.retry}</button></div>
          ) : featured.data?.data.length ? (
            <div className="property-grid">{featured.data.data.map((property) => (
              <PropertyCard key={property.id} property={property} language={language} featured {...featureLink(property.id)} />
            ))}</div>
          ) : <div className="card"><Empty>{copy.empty}</Empty></div>}
        </section>

        <section className="landing-section landing-tint" id="types">
          <div className="landing-shell">
            <div className="landing-section__heading"><h2>{copy.typesTitle}</h2></div>
            <div className="landing-types">
              {copy.types.map(([title, subtitle, body], index) => (
                <article key={title} id={investmentSections[index]}><span className="landing-icon"><Icon name={index === 0 ? 'building-green-24' : 'trend-green-22'} /></span>
                  <h3>{title}</h3><strong>{subtitle}</strong><p>{body}</p></article>
              ))}
            </div>
          </div>
        </section>

        <section className="landing-section landing-shell">
          <div className="landing-section__heading"><h2>{copy.benefitsTitle}</h2></div>
          <div className="landing-benefits">
            {copy.benefits.map(([title, body], index) => (
              <article key={title}><span className="landing-icon"><Icon name={benefits[index]} /></span><div><h3>{title}</h3><p>{body}</p></div></article>
            ))}
          </div>
        </section>

        <section className="landing-section landing-tint" id="faq">
          <div className="landing-shell landing-faq">
            <div className="landing-section__heading"><h2>{copy.faqTitle}</h2></div>
            <div>{copy.faq.map(([question, answer, id]) => (
              <details key={question} id={id}><summary>{question}</summary><p>{answer}</p></details>
            ))}</div>
          </div>
        </section>

        <section className="landing-callout">
          <div className="landing-shell landing-callout__inner">
            <div><h2>{copy.finalTitle}</h2><p>{copy.finalIntro}</p></div>
            <Link to={primary} className="btn landing-btn--light btn--lg">{primaryLabel}</Link>
          </div>
        </section>
      </main>
    </div>
  );
}
