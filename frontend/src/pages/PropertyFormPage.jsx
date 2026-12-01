import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { propertiesApi } from '../api/properties';
import PageState from '../components/PageState';
import PropertyLocationPicker from '../components/PropertyLocationPicker';
import { propertyPoint } from '../components/PropertyMap';
import { Feedback, Field, PageHeader, Section } from '../components/Workspace';
import { useAction } from '../hooks/useAction';
import { useAsync } from '../hooks/useAsync';

const TYPES = ['apartment', 'villa', 'commercial', 'land'];

export default function PropertyFormPage() {
  const { id } = useParams();
  const result = useAsync(() => id ? propertiesApi.getOwned(id) : Promise.resolve(null), [id]);

  return (
    <main className="content content--form" id="main-content">
      <Link className="link-btn back-link" to={id ? '/owner/properties/' + id : '/owner/properties'}>← My properties</Link>
      <PageHeader title={id ? 'Edit property' : 'Add property'} description="Property details and ownership documents are reviewed before the listing opens." />
      <PageState loading={result.loading} error={result.error} retry={result.reload}>
        <ListingForm key={id || 'new'} property={result.data} />
      </PageState>
    </main>
  );
}

function ListingForm({ property }) {
  const navigate = useNavigate();
  const action = useAction();
  const [type, setType] = useState(property?.investment_type || 'rental');
  const errors = action.error?.errors || {};
  const [point, setPoint] = useState(() => propertyPoint(property));

  function props(name) {
    return { name, defaultValue: property?.[name] ?? '', error: errors[name]?.[0] };
  }

  async function submit(event) {
    event.preventDefault();
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    fields.latitude = point ? point[0].toFixed(7) : null;
    fields.longitude = point ? point[1].toFixed(7) : null;
    if (property) {
      for (const name of (type === 'rental' ? ['target_selling_price', 'expected_exit_date'] : ['occupancy_status', 'expected_monthly_rent'])) fields[name] = null;
    }
    let saved;
    const success = await action.run(async () => { saved = await (property ? propertiesApi.update(property.id, fields) : propertiesApi.create(fields)); });
    if (success) navigate('/owner/properties/' + saved.id, { state: { message: property ? 'Property updated.' : 'Property created. Add an ownership document before it can be approved.' } });
  }

  return (
    <form className="workspace-stack" onSubmit={submit}>
      <Section title="Property details">
        <div className="form-row form-row--2">
          <Field label="Property name" {...props('title')} maxLength={255} required />
          <Field label="Property type" {...props('property_type')} required>
            <option value="">Choose a type</option>{TYPES.map((value) => <option key={value} value={value}>{value.charAt(0).toUpperCase() + value.slice(1)}</option>)}
          </Field>
          <Field label="City" {...props('city')} maxLength={255} required />
          <Field label="Address" {...props('address')} maxLength={255} required />
          <Field label="Area (m²)" {...props('area')} type="number" step="0.01" min="0.01" required />
          <Field label="Bedrooms (optional)" {...props('bedrooms')} type="number" min="0" max="65535" step="1" />
          <Field label="Bathrooms (optional)" {...props('bathrooms')} type="number" min="0" max="65535" step="1" />
        </div>
        <Field label="Description" {...props('description')} rows={4} maxLength={10000} required />
      </Section>
      <PropertyLocationPicker point={point} onChange={setPoint} errors={errors} />
      <Section title="Investment terms">
        <div className="form-row form-row--2">
          <Field label="Investment type" name="investment_type" value={type} onChange={(event) => setType(event.target.value)} error={errors.investment_type?.[0]}>
            <option value="rental">Rental</option><option value="resale">Resale</option>
          </Field>
          <Field label="Property value (JOD)" {...props('total_value')} type="number" min="0.001" step="0.001" required />
          <Field label="Total shares" {...props('total_shares')} type="number" step="1" min="1" max="4294967295" required />
          <Field label="Shares offered" {...props('offered_shares')} type="number" step="1" min="1" max="4294967295" required />
          <Field label="Price per share (JOD)" {...props('share_price')} type="number" min="0.001" step="0.001" required />
          {type === 'rental' ? <>
            <Field key="rent" label="Expected monthly rent (JOD)" {...props('expected_monthly_rent')} type="number" min="0" step="0.001" />
            <Field key="occupancy" label="Occupancy" {...props('occupancy_status')}>
              <option value="">Unspecified</option><option value="rented">Rented</option><option value="vacant">Vacant</option>
            </Field>
          </> : <>
            <Field key="target" label="Target selling price (JOD)" {...props('target_selling_price')} type="number" min="0" step="0.001" />
            <Field key="exit" label="Expected exit date" name="expected_exit_date" defaultValue={property?.expected_exit_date?.slice(0, 10)} error={errors.expected_exit_date?.[0]} type="date" />
          </>}
        </div>
      </Section>
      <Feedback error={action.error} />
      <div className="form-actions">
        <Link className="btn btn--secondary" to={property ? '/owner/properties/' + property.id : '/owner/properties'}>Cancel</Link>
        <button className="btn btn--primary" disabled={action.busy}>{action.busy ? 'Saving…' : property ? 'Save property' : 'Create property'}</button>
      </div>
    </form>
  );
}
