import { useEffect, useId, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { investmentsApi } from '../api/investments';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAction } from '../hooks/useAction';
import { formatJD, formatNumber } from '../utils/format';
import { marketMoney } from '../utils/marketplaceText';
import { toFils } from '../utils/money';
import { walletText } from '../utils/walletText';
import Availability from './Availability';
import { Feedback, Field, Section } from './Workspace';

const percentageFormatter = new Intl.NumberFormat('en-US', {
  maximumSignificantDigits: 6,
  useGrouping: false,
});

function priceLabel(fils) {
  if (fils === null) return '—';
  return formatJD(fils / 1000n + '.' + String(fils % 1000n).padStart(3, '0'));
}

function PurchaseSummary({ property, quote, wallet }) {
  const { language } = useLanguage();
  return (
    <dl className="detail-metrics purchase-summary">
      <div><dt>Selected ownership</dt><dd>{quote.ownership}%</dd></div>
      <div><dt>Selected shares</dt><dd>{formatNumber(quote.shares)}</dd></div>
      <div><dt>Price per share</dt><dd>{formatJD(property.share_price)}</dd></div>
      <div><dt>{walletText[language].available}</dt><dd><bdi>{marketMoney(wallet?.available_balance, language)}</bdi></dd></div>
      <div><dt>Remaining after purchase</dt><dd>{formatNumber(quote.remaining)} shares</dd></div>
      <div><dt>Total investment</dt><dd>{priceLabel(quote.totalFils)}</dd></div>
    </dl>
  );
}

export function PurchasePanel({ property, onReview, pending }) {
  const { wallet, walletLoading, refreshWallet } = useAuth();
  const { language } = useLanguage();
  const copy = walletText[language];
  const sharesId = useId();
  const available = Number(property.available_shares);
  const totalShares = Number(property.total_shares);
  const [count, setCount] = useState(available > 0 ? 1 : 0);
  const [percentageDraft, setPercentageDraft] = useState(null);
  const shares = Math.min(count, available);
  const ownership = percentageFormatter.format((shares / totalShares) * 100);
  const priceFils = toFils(property.share_price);
  const walletFils = toFils(wallet?.available_balance);
  const totalFils = priceFils === null ? null : priceFils * BigInt(shares);
  const quote = { propertyId: property.id, shares, ownership, totalFils, remaining: available - shares };
  const insufficient = walletFils !== null && totalFils !== null && totalFils > walletFils;
  const canReview = shares > 0 && priceFils !== null && priceFils > 0n && walletFils !== null && !insufficient && !pending && !walletLoading;

  function changeShares(value) {
    setPercentageDraft(null);
    setCount(Math.min(available, Math.max(0, Math.trunc(Number(value) || 0))));
  }

  function changePercentage(value) {
    const targetShares = Math.round((Number(value) / 100) * totalShares) || 0;
    const withinLimit = Math.min(available, Math.max(0, targetShares));
    setCount(withinLimit);
    setPercentageDraft(targetShares === withinLimit ? value : null);
  }

  return (
    <Section title="Invest in this property">
      <Availability property={property} />
      <dl className="detail-metrics">
        <div><dt>Offered shares</dt><dd>{formatNumber(property.offered_shares)}</dd></div>
        <div><dt>Total property shares</dt><dd>{formatNumber(property.total_shares)}</dd></div>
        <div><dt>Investors</dt><dd>{formatNumber(property.investors_count)}</dd></div>
      </dl>
      <div className="purchase-controls">
        <div className="field">
          <label className="field__label" htmlFor={sharesId}>Number of shares</label>
          <div className="share-stepper">
            <button type="button" className="btn btn--secondary" aria-label="Remove one share" onClick={() => changeShares(shares - 1)} disabled={shares <= 1}>−</button>
            <input id={sharesId} className="input" type="number" min="1" max={available} step="1" inputMode="numeric"
              value={shares || ''} onChange={(event) => changeShares(event.target.value)} disabled={!available} />
            <button type="button" className="btn btn--secondary" aria-label="Add one share" onClick={() => changeShares(shares + 1)} disabled={shares >= available}>+</button>
          </div>
        </div>
        <Field label="Ownership (%)" type="number" min="0" max={(available / totalShares) * 100} step="any" inputMode="decimal"
          value={percentageDraft ?? (shares ? ownership : '')} onChange={(event) => changePercentage(event.target.value)}
          onBlur={() => setPercentageDraft(null)} disabled={!available} />
      </div>
      <p className="muted">Percentages round to the nearest whole share, up to the available limit.</p>
      <div aria-live="polite">
        <PurchaseSummary property={property} quote={quote} wallet={wallet} />
      </div>
      {insufficient && <p className="field__error">{copy.purchaseInsufficient}</p>}
      {walletFils === null && <button type="button" className="link-btn back-link" onClick={refreshWallet} disabled={walletLoading}>{walletLoading ? copy.refreshing : copy.refresh}</button>}
      <button type="button" className="btn btn--primary btn--block" onClick={() => onReview(quote)} disabled={!canReview}>
        Buy shares · {priceLabel(totalFils)}
      </button>
    </Section>
  );
}

export default function BuySharesModal({ property, quote, onClose }) {
  const dialog = useRef(null);
  const { user, wallet, walletLoading, refreshWallet } = useAuth();
  const { language } = useLanguage();
  const navigate = useNavigate();
  const action = useAction();
  const walletFils = toFils(wallet?.available_balance);
  const insufficient = walletFils !== null && quote.totalFils > walletFils;
  const canConfirm = walletFils !== null && !insufficient && !action.busy && !walletLoading;

  useEffect(() => {
    const element = dialog.current;
    element.showModal();
    element.querySelector('#purchase-title').focus({ preventScroll: true });
    return () => { if (element.open) element.close(); };
  }, []);

  async function submit(event) {
    event.preventDefault();
    if (!canConfirm) return;

    let purchase;
    const bought = await action.run(async () => {
      purchase = await investmentsApi.purchase(property.id, quote.shares, user.id);
    });
    if (bought) {
      refreshWallet();
      navigate('/portfolio/' + property.id, { state: { message: 'Purchase recorded. ' + purchase.shares_count + ' shares for ' + formatJD(purchase.total_amount) + '.' } });
    }
  }

  return (
    <dialog className="purchase-dialog" ref={dialog} aria-labelledby="purchase-title" onCancel={(event) => {
      event.preventDefault();
      if (!action.busy) onClose();
    }}>
      <form className="form-card" onSubmit={submit}>
        <div className="section-heading"><div><h2 id="purchase-title" tabIndex={-1}>Confirm your purchase</h2><p className="muted">{property.title}</p></div></div>
        <PurchaseSummary property={property} quote={quote} wallet={wallet} />
        <p className="muted">The server checks the latest price, share availability, and wallet balance before confirming.</p>
        {insufficient && <p className="field__error">{walletText[language].purchaseInsufficient}</p>}
        <Feedback error={action.error} />
        <div className="form-actions">
          <button type="button" className="btn btn--secondary" onClick={onClose} disabled={action.busy}>Cancel</button>
          <button className="btn btn--primary" disabled={!canConfirm}>
            {action.busy ? 'Purchasing…' : 'Confirm purchase · ' + priceLabel(quote.totalFils)}
          </button>
        </div>
      </form>
    </dialog>
  );
}
