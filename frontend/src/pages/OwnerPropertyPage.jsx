import { useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import { investmentsApi } from '../api/investments';
import { propertiesApi } from '../api/properties';
import Availability from '../components/Availability';
import PageState from '../components/PageState';
import PrivateFile from '../components/PrivateFile';
import { PropertyImage } from '../components/PropertyVisual';
import { Empty, Feedback, Field, PageHeader, Pages, Section, Status, Table } from '../components/Workspace';
import { useAction } from '../hooks/useAction';
import { useAsync } from '../hooks/useAsync';
import { formData, formatDate, formatJD, formatNumber, labelFor } from '../utils/format';

const IMAGE_TYPES = '.jpg,.jpeg,.png,.webp';
const DOCUMENT_TYPES = '.pdf,' + IMAGE_TYPES;

export default function OwnerPropertyPage() {
  const { id } = useParams();
  const { state } = useLocation();
  const { data: property, loading, error, reload } = useAsync(() => propertiesApi.getOwned(id), [id]);

  return (
    <main className="content" id="main-content">
      <Link className="link-btn back-link" to="/owner/properties">← My properties</Link>
      {state?.message && <Feedback message={state.message} />}
      <PageState loading={loading && !property} error={error} retry={reload}>
        {property && <>
          <PageHeader title={property.title} description={property.address + ', ' + property.city}>
            {!property.purchased_shares && <Link className="btn btn--secondary" to={'/owner/properties/' + id + '/edit'}>Edit property</Link>}
          </PageHeader>
          <div className="workspace-grid">
            <PropertyImage property={property} className="owner-hero" />
            <Section title="Listing status" actions={<Status value={property.verification_status} />}>
              <Availability property={property} />
              <dl className="detail-metrics">
                <div><dt>Marketplace status</dt><dd><Status value={property.status} /></dd></div>
                <div><dt>Investment type</dt><dd>{labelFor(property.investment_type)}</dd></div>
                <div><dt>Shares offered</dt><dd>{formatNumber(property.offered_shares)}</dd></div>
                <div><dt>Investors</dt><dd>{formatNumber(property.investors_count)}</dd></div>
              </dl>
              {property.admin_notes && <p className="review-note">{property.admin_notes}</p>}
            </Section>
          </div>
          <PropertyFiles property={property} reload={reload} />
          <OwnerInvestors id={id} />
          <PropertyIncome key={id + property.investment_type} property={property} />
        </>}
      </PageState>
    </main>
  );
}

function PropertyFiles({ property, reload }) {
  const action = useAction();
  const id = property.id;
  const locked = property.purchased_shares > 0;

  async function change(operation, message) {
    if (await action.run(operation, message)) reload();
  }

  async function upload(event, operation, message) {
    event.preventDefault();
    const form = event.currentTarget;
    if (await action.run(() => operation(id, formData(form)), message)) {
      form.reset();
      reload();
    }
  }

  function remove(operation, item, message) {
    if (window.confirm('Remove this file from the listing?')) change(() => operation(id, item), message);
  }

  return (
    <>
      <Feedback error={action.error} message={action.message} />
      <div className="workspace-grid">
        <Section title="Property photos" description={locked ? 'Photos are locked once investors have purchased shares.' : 'JPG, PNG or WebP, up to 5 MB per image.'}>
          {property.images?.length ? <ul className="file-list">
            {property.images.map((image, index) => <li key={image.id}>
              <PropertyImage property={property} image={image} className="file-thumb" />
              <div className="file-item"><strong>Photo {index + 1}</strong>{image.is_primary && <span className="muted">Primary photo</span>}</div>
              {!locked && <div className="row-actions">
                {!image.is_primary && <button type="button" className="btn btn--secondary btn--sm" disabled={action.busy} onClick={() => change(() => propertiesApi.makePrimary(id, image.id), 'Primary photo updated.')}>Make primary</button>}
                <button type="button" className="btn btn--danger btn--sm" disabled={action.busy} onClick={() => remove(propertiesApi.removeImage, image.id, 'Photo removed.')}>Remove photo</button>
              </div>}
            </li>)}
          </ul> : <Empty>No photos uploaded.</Empty>}
          {!locked && <form className="inline-form" onSubmit={(event) => upload(event, propertiesApi.addImage, 'Photo uploaded.')}>
            <Field label="Photo file" type="file" name="image" accept={IMAGE_TYPES} required />
            <button className="btn btn--secondary" disabled={action.busy}>Upload photo</button>
          </form>}
        </Section>
        <Section title="Ownership documents" description={locked ? 'Documents are locked once investors have purchased shares.' : 'Private PDF or image up to 10 MB. Required for verification.'}>
          {property.documents?.length ? <ul className="file-list">
            {property.documents.map((document) => <li key={document.id}>
              <div className="file-item"><strong>{document.document_type}</strong><span className="muted">{formatDate(document.created_at)}</span></div>
              <div className="row-actions">
                <PrivateFile load={() => propertiesApi.document(id, document.id)} name={'ownership-document-' + document.id} />
                {!locked && <button type="button" className="btn btn--danger btn--sm" disabled={action.busy} onClick={() => remove(propertiesApi.removeDocument, document.id, 'Document removed.')}>Remove document</button>}
              </div>
            </li>)}
          </ul> : <Empty>No ownership documents uploaded.</Empty>}
          {!locked && <form className="workspace-stack" onSubmit={(event) => upload(event, propertiesApi.addDocument, 'Ownership document uploaded.')}>
            <div className="form-row form-row--2">
              <Field label="Document type" name="document_type" placeholder="Title deed" maxLength={255} required />
              <Field label="Ownership file" type="file" name="document" accept={DOCUMENT_TYPES} required />
            </div>
            <div><button className="btn btn--secondary" disabled={action.busy}>Upload document</button></div>
          </form>}
        </Section>
      </div>
    </>
  );
}

function OwnerInvestors({ id }) {
  const [page, setPage] = useState(1);
  const { data, error, loading, reload } = useAsync(() => investmentsApi.ownerInvestors(id, page), [id, page]);

  return (
    <Section title="Investors and purchases">
      <PageState error={error} loading={loading} retry={reload}>
        {data?.data.length ? <Table columns={['Investor', 'Date', 'Shares', 'Invested', 'Status']}>
          {data.data.map((entry) => <tr key={entry.id}><td>{entry.user?.name || 'Investor'}</td><td>{formatDate(entry.created_at)}</td><td>{formatNumber(entry.shares_count)}</td><td>{formatJD(entry.total_amount)}</td><td><Status value={entry.status} /></td></tr>)}
        </Table> : <Empty>No shares have been purchased.</Empty>}
        <Pages data={data} onChange={setPage} />
      </PageState>
    </Section>
  );
}

function PropertyIncome({ property }) {
  const [page, setPage] = useState(1);
  const action = useAction();
  const id = property.id;
  const rental = property.investment_type === 'rental';
  const records = useAsync(() => rental ? propertiesApi.revenues(id, page) : propertiesApi.sale(id), [id, rental, page]);
  const canSubmit = property.verification_status === 'approved' && (rental || !records.data);

  async function submit(event) {
    event.preventDefault();
    const form = event.currentTarget;
    if (await action.run(() => rental ? propertiesApi.addRevenue(id, formData(form)) : propertiesApi.addSale(id, formData(form)), 'Submitted for admin review.')) {
      form.reset();
      records.reload();
    }
  }

  return (
    <Section title={rental ? 'Rental revenue' : 'Final sale'} description="Report actual receipts and expenses for admin review.">
      <Feedback error={action.error} message={action.message} />
      <PageState error={records.error} loading={records.loading} retry={records.reload}>
        {rental ? (
          records.data?.data.length ? <Table columns={['Rental period', 'Income', 'Expenses', 'Status']}>
            {records.data.data.map((entry) => <tr key={entry.id}><td>{formatDate(entry.period_start)} – {formatDate(entry.period_end)}</td><td>{formatJD(entry.amount)}</td><td>{formatJD(entry.expenses)}</td><td><Status value={entry.status} /></td></tr>)}
          </Table> : <Empty>No rental revenue has been submitted.</Empty>
        ) : records.data ? (
          <div className="sale-summary">
            <dl className="detail-metrics"><div><dt>Sale date</dt><dd>{formatDate(records.data.sold_at)}</dd></div><div><dt>Selling price</dt><dd>{formatJD(records.data.selling_price)}</dd></div><div><dt>Expenses</dt><dd>{formatJD(records.data.expenses)}</dd></div><div><dt>Status</dt><dd><Status value={records.data.status} /></dd></div></dl>
            <PrivateFile load={() => propertiesApi.proof('sales', records.data.id)} name={'sale-proof-' + records.data.id}>Download proof</PrivateFile>
          </div>
        ) : <Empty>No sale has been submitted.</Empty>}
        {rental && <Pages data={records.data} onChange={setPage} />}
        {property.verification_status !== 'approved' && <p className="muted">Submit income after the property is approved.</p>}
        {canSubmit && <form className="workspace-stack" onSubmit={submit}>
          <div className="form-row form-row--2">
            <Field label={rental ? 'Rental income (JOD)' : 'Selling price (JOD)'} name={rental ? 'amount' : 'selling_price'} type="number" min={rental ? '0' : '0.001'} step="0.001" required />
            <Field label="Expenses (JOD)" name="expenses" type="number" min="0" step="0.001" defaultValue="0.000" required />
            {rental ? <><Field label="Period start" name="period_start" type="date" required /><Field label="Period end" name="period_end" type="date" required /></> : <Field label="Sale date" name="sold_at" type="date" required />}
            <Field label={rental ? 'Proof file (optional)' : 'Sale proof'} name="proof" type="file" accept={DOCUMENT_TYPES} required={!rental} />
          </div>
          <div><button className="btn btn--primary" disabled={action.busy}>{action.busy ? 'Submitting…' : rental ? 'Submit rental revenue' : 'Submit final sale'}</button></div>
        </form>}
      </PageState>
    </Section>
  );
}
