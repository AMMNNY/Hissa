import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { shareApi } from '../api/shares';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAction } from '../hooks/useAction';
import { useAsync } from '../hooks/useAsync';
import { formatDate } from '../utils/format';
import { marketMoney, marketNumber } from '../utils/marketplaceText';
import { fromFils, normalizeAmount, toFils, wholeShares } from '../utils/money';
import { shareText } from '../utils/shareText';
import PageState from './PageState';
import { Empty, Feedback, Field, Pages, Section } from './Workspace';

export default function ShareHoldings({ propertyId }) {
  const { language } = useLanguage();
  const { user } = useAuth();
  const copy = shareText[language];
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState(null);
  const pending = shareApi.pendingListing(user.id);
  const results = useAsync(() => shareApi.holdings(page, propertyId), [page, propertyId]);
  const action = useAction();
  const navigate = useNavigate();

  async function saveListing(body) {
    if (await action.run(() => shareApi.list(body, user.id))) navigate('/share-market?mine=1');
  }

  return (
    <Section title={copy.holdings} actions={<Link className="link-btn" to="/share-market?mine=1">{copy.mine}</Link>}>
      {pending && <div><button type="button" className="btn btn--secondary" disabled={action.busy} onClick={() => saveListing(pending)}>{copy.retryListing}</button></div>}
      <PageState loading={results.loading} error={results.error && new Error(copy.error)} retry={results.reload}>
        {results.data?.data.length ? <div className="share-holdings">
          {results.data.data.map((lot) => (
            <article className="card workspace-section" key={lot.id}>
              <div className="section-heading">
                <div><h3><Link to={'/portfolio/' + lot.property_id} dir="auto">{lot.property.title}</Link></h3>
                  <p className="muted">{lot.investment_id ? copy.primary : copy.secondary} · {formatDate(lot.acquired_at, language)}</p></div>
                <button type="button" className="btn btn--soft" aria-expanded={selected === lot.id}
                  disabled={!lot.tradable || lot.available_shares <= 0 || Boolean(pending) || action.busy}
                  onClick={() => setSelected(selected === lot.id ? null : lot.id)}>{selected === lot.id ? copy.close : copy.sell}</button>
              </div>
              <dl className="detail-metrics">
                <div><dt>{copy.owned}</dt><dd>{marketNumber(lot.owned_shares, language)}</dd></div>
                <div><dt>{copy.reserved}</dt><dd>{marketNumber(lot.reserved_shares, language)}</dd></div>
                <div><dt>{copy.free}</dt><dd>{marketNumber(lot.available_shares, language)}</dd></div>
                <div><dt>{copy.cost}</dt><dd><bdi>{marketMoney(lot.cost_per_share, language)}</bdi></dd></div>
              </dl>
              {selected === lot.id && !pending && <SellForm lot={lot} submit={saveListing} busy={action.busy} />}
            </article>
          ))}
        </div> : <Empty>{copy.emptyHoldings}</Empty>}
        <Pages data={results.data} onChange={setPage} copy={copy.pagination} />
      </PageState>
      <Feedback error={action.error && (language === 'ar' ? new Error(copy.error) : action.error)} />
    </Section>
  );
}

function SellForm({ lot, submit, busy }) {
  const { language } = useLanguage();
  const copy = shareText[language];
  const [quantity, setQuantity] = useState('1');
  const [price, setPrice] = useState('');
  const shares = wholeShares(quantity);
  const askingPrice = normalizeAmount(price);
  const amount = toFils(askingPrice);
  const proceed = amount === null ? null : amount * BigInt(shares);
  const estimate = proceed === null ? null : proceed - toFils(lot.cost_per_share) * BigInt(shares);
  const valid = shares > 0 && shares <= lot.available_shares && amount !== null && amount > 0n
    && proceed <= 999999999999999n;

  function send(event) {
    event.preventDefault();
    if (valid && !busy) submit({ share_lot_id: lot.id, shares_count: shares, asking_price: fromFils(amount) });
  }

  return (
    <form className="workspace-stack" onSubmit={send}>
      <p className="muted">{copy.sellNote}</p>
      <div className="form-row form-row--2">
        <Field label={copy.number} type="number" min="1" max={lot.available_shares} step="1" inputMode="numeric"
          value={quantity} onChange={(event) => setQuantity(event.target.value)} required />
        <Field label={copy.price} inputMode="decimal" maxLength={16} dir="auto" value={price}
          onChange={(event) => setPrice(event.target.value)} required />
      </div>
      <dl className="detail-metrics" aria-live="polite">
        <div><dt>{copy.expected}</dt><dd><bdi>{marketMoney(fromFils(proceed), language)}</bdi></dd></div>
        <div><dt>{copy.estimate}</dt><dd><bdi>{marketMoney(fromFils(estimate), language)}</bdi></dd></div>
      </dl>
      <p className="muted">{copy.estimateNotice}</p>
      <div><button className="btn btn--primary" disabled={!valid || busy}>{copy.post}</button></div>
    </form>
  );
}
