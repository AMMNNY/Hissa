import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { propertiesApi } from '../api/properties';
import { investmentsApi } from '../api/investments';
import BuySharesModal, { PurchasePanel } from '../components/BuySharesModal';
import PageState from '../components/PageState';
import { PropertyImage } from '../components/PropertyVisual';
import { PropertyLocation } from '../components/PropertyMap';
import { Feedback, Section, Status } from '../components/Workspace';
import { useAuth } from '../context/AuthContext';
import { useAction } from '../hooks/useAction';
import { useAsync } from '../hooks/useAsync';
import { formatDate, formatJD, formatNumber, formatYield, labelFor } from '../utils/format';

export default function PropertyDetailsPage() {
  const { id } = useParams();
  const [quote, setQuote] = useState(null);
  const [selected, setSelected] = useState(null);
  const { data: property, error, loading, reload } = useAsync(() => propertiesApi.getById(id), [id]);

  const { user, refreshWallet } = useAuth();
  const navigate = useNavigate();
  const action = useAction();
  const pending = investmentsApi.pendingPurchase(id, user.id);

  async function recoverPurchase() {
    let purchase;
    if (await action.run(async () => {
      purchase = await investmentsApi.purchase(id, pending.shares_count, user.id);
    })) {
      refreshWallet();
      navigate('/portfolio/' + id, { state: { message: 'Purchase recorded. ' + purchase.shares_count + ' shares for ' + formatJD(purchase.total_amount) + '.' } });
    }
  }

  return (
    <main className="content content--details" id="main-content">
      <nav className="breadcrumb" aria-label="Breadcrumb"><Link to="/properties">Marketplace</Link><span aria-hidden="true">/</span><span>{property?.title || 'Property details'}</span></nav>
      {pending && <Section title="Check your purchase" description="Retry the pending purchase with its original share count to check whether it was recorded.">
        <Feedback error={action.error} />
        <div><button type="button" className="btn btn--primary" disabled={action.busy} onClick={recoverPurchase}>{action.busy ? 'Checking…' : 'Retry purchase'}</button></div>
      </Section>}
      {!pending && action.error && <Feedback error={action.error} />}
      <PageState error={error?.status === 404 ? new Error('This listing is no longer available in the marketplace.') : error} loading={loading} retry={error?.status === 404 ? undefined : reload}>
        {property && (
          <>
            <div className="page-header"><div><h1 className="page-title">{property.title}</h1><p className="page-subtitle">{property.address}, {property.city}</p></div><Status value={property.investment_type} /></div>
            <div className="details-grid">
              <div className="workspace-stack">
                <PropertyImage property={property} image={property.images?.find((image) => image.id === selected)} className="hero" />
                {property.images?.length > 1 && <div className="gallery" aria-label="Property photographs">{property.images.map((image, index) => (
                  <button key={image.id} type="button" aria-label={'Show photo ' + (index + 1)}
                    aria-pressed={selected === image.id || (selected === null && (image.is_primary || (!property.images.some((item) => item.is_primary) && index === 0)))}
                    onClick={() => setSelected(image.id)}>
                    <PropertyImage property={property} image={image} />
                  </button>
                ))}</div>}
                <Section title="About this property">
                  <p className="property-description">{property.description}</p>
                  <dl className="detail-metrics">
                    <div><dt>Property value</dt><dd>{formatJD(property.total_value)}</dd></div>
                    <div><dt>Property type</dt><dd>{labelFor(property.property_type)}</dd></div>
                    <div><dt>Area</dt><dd>{formatNumber(property.area)} m²</dd></div>
                    <div><dt>Bedrooms</dt><dd>{formatNumber(property.bedrooms)}</dd></div>
                    <div><dt>Bathrooms</dt><dd>{formatNumber(property.bathrooms)}</dd></div>
                    <div><dt>Occupancy</dt><dd>{labelFor(property.occupancy_status) || '—'}</dd></div>
                  </dl>
                </Section>
                <PropertyLocation property={property} />
              </div>
              <div className="workspace-stack">
                <PurchasePanel key={property.id} property={property} onReview={setQuote} pending={pending} />
                <Section title="Estimated returns" description="Projections are separate from earnings already paid to investors.">
                  <dl className="detail-metrics">
                    {property.investment_type === 'rental' ? <>
                      <div><dt>Est. gross annual yield</dt><dd>{formatYield(property.estimated_returns.estimated_gross_annual_yield_percent)}</dd></div>
                      <div><dt>Est. monthly rent</dt><dd>{formatJD(property.estimated_returns.expected_monthly_rent)}</dd></div>
                    </> : <>
                      <div><dt>Target selling price</dt><dd>{formatJD(property.estimated_returns.target_selling_price)}</dd></div>
                      <div><dt>Expected exit date</dt><dd>{formatDate(property.estimated_returns.expected_exit_date)}</dd></div>
                    </>}
                  </dl>
                </Section>
              </div>
            </div>
            {quote?.propertyId === property.id && <BuySharesModal property={property} quote={quote} onClose={() => setQuote(null)} />}
          </>
        )}
      </PageState>
    </main>
  );
}
