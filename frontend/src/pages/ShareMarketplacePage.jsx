import { useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { shareApi } from '../api/shares';
import PageState from '../components/PageState';
import { Empty, Feedback, Field, PageHeader, Pages, Section, Status } from '../components/Workspace';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAction } from '../hooks/useAction';
import { useAsync } from '../hooks/useAsync';
import { marketMoney, marketNumber } from '../utils/marketplaceText';
import { fromFils, toFils, wholeShares } from '../utils/money';
import { shareText } from '../utils/shareText';
import { walletText } from '../utils/walletText';

export default function ShareMarketplacePage() {
  const { language, direction } = useLanguage();
  const copy = shareText[language];
  const [params, setParams] = useSearchParams();
  const mine = params.get('mine') === '1';
  const [page, setPage] = useState(1);
  const results = useAsync(() => shareApi.listings(page, mine), [page, mine]);

  function select(owned) {
    setPage(1);
    setParams(owned ? { mine: '1' } : {});
  }

  return (
    <main className="content" id="main-content" lang={language} dir={direction}>
      <PageHeader title={copy.market} description={copy.marketIntro}>
        <Link className="btn btn--secondary" to="/portfolio">{copy.portfolio}</Link>
      </PageHeader>
      <div className="row-actions">
        <button type="button" aria-pressed={!mine} className={'btn ' + (!mine ? 'btn--primary' : 'btn--secondary')} onClick={() => select(false)}>{copy.browse}</button>
        <button type="button" aria-pressed={mine} className={'btn ' + (mine ? 'btn--primary' : 'btn--secondary')} onClick={() => select(true)}>{copy.mine}</button>
      </div>
      <PageState loading={results.loading} error={results.error && new Error(copy.error)} retry={results.reload}>
        {results.data?.data.length ? <div className="property-grid">
          {results.data.data.map((listing) => (
            <Section key={listing.id} title={listing.property.title} description={listing.property.city}
              actions={<Status value={listing.status} label={copy.states[listing.status]} />}>
              <ListingMetrics listing={listing} />
              <Link className="btn btn--soft" to={'/share-market/' + listing.id}>{mine ? copy.manage : copy.buy}</Link>
            </Section>
          ))}
        </div> : <div className="card"><Empty>{copy.noListings}</Empty></div>}
        <Pages data={results.data} onChange={setPage} copy={copy.pagination} />
      </PageState>
    </main>
  );
}

export function ShareListingPage() {
  const { id } = useParams();
  const { language, direction } = useLanguage();
  const copy = shareText[language];
  const result = useAsync(() => shareApi.listing(id), [id]);

  return (
    <main className="content content--form" id="main-content" lang={language} dir={direction}>
      <Link className="link-btn back-link" to="/share-market">{copy.market}</Link>
      <PageState loading={result.loading && !result.data} error={result.error && new Error(copy.unavailable)} retry={result.reload}>
        {result.data && <ListingDetail key={id} listing={result.data} reload={result.reload} />}
      </PageState>
    </main>
  );
}

function ListingMetrics({ listing }) {
  const { language } = useLanguage();
  const copy = shareText[language];

  return <dl className="detail-metrics">
    <div><dt>{copy.price}</dt><dd><bdi>{marketMoney(listing.asking_price, language)}</bdi></dd></div>
    <div><dt>{copy.remaining}</dt><dd>{marketNumber(listing.remaining_shares, language)}</dd></div>
  </dl>;
}

function ListingDetail({ listing, reload }) {
  const { language } = useLanguage();
  const { user, wallet, walletLoading, refreshWallet } = useAuth();
  const copy = shareText[language];
  const pending = shareApi.pending(listing.id, user.id);
  const [shares, setShares] = useState('1');
  const action = useAction();
  const count = pending?.shares_count ?? wholeShares(shares);
  const total = toFils(listing.asking_price) * BigInt(count);
  const available = toFils(wallet?.available_balance);
  const tradeable = listing.status === 'open' && listing.tradable;
  const insufficient = available !== null && total > available;
  const canBuy = pending || (tradeable && count > 0 && count <= listing.remaining_shares && available !== null && !walletLoading && !insufficient);

  async function buy(event) {
    event.preventDefault();
    if (!canBuy) return;
    await action.run(async () => {
      await shareApi.purchase(listing.id, count, user.id);
      await Promise.all([refreshWallet(), reload()]);
    }, copy.sold);
  }

  async function cancel() {
    if (await action.run(() => shareApi.cancel(listing.id), copy.cancelled)) reload();
  }

  return (
    <>
      <PageHeader title={listing.property.title} description={listing.property.city} />
      <Section title={listing.is_seller ? copy.mine : copy.buy} actions={<Status value={listing.status} label={copy.states[listing.status]} />}>
        <ListingMetrics listing={listing} />
        {listing.is_seller ? (
          listing.status === 'open' && <div><button type="button" className="btn btn--danger" disabled={action.busy} onClick={cancel}>{copy.cancel}</button></div>
        ) : (tradeable || pending) ? (
          <form className="workspace-stack" onSubmit={buy}>
            <p className="muted">{copy.buyNotice}</p>
            <Field label={copy.number} value={pending?.shares_count ?? shares} onChange={(event) => setShares(event.target.value)}
              type="number" min="1" max={pending ? undefined : listing.remaining_shares} step="1" inputMode="numeric" disabled={Boolean(pending)} required />
            <dl className="detail-metrics">
              <div><dt>{walletText[language].available}</dt><dd><bdi>{marketMoney(wallet?.available_balance, language)}</bdi></dd></div>
              <div><dt>{copy.totalPrice}</dt><dd><bdi>{marketMoney(fromFils(total), language)}</bdi></dd></div>
            </dl>
            {!pending && insufficient && <p className="field__error" role="status">{copy.insufficient}</p>}
            <div><button className="btn btn--primary" disabled={action.busy || !canBuy}>{pending ? copy.retryTrade : copy.buy}</button></div>
          </form>
        ) : !action.message && <p className="muted">{copy.unavailable}</p>}
        <Feedback error={action.error && (language === 'ar' ? new Error(copy.error) : action.error)} message={action.message} />
        {!listing.is_seller && action.message && <div><Link className="btn btn--secondary" to={'/portfolio/' + listing.property_id}>{copy.portfolio}</Link></div>}
      </Section>
    </>
  );
}
