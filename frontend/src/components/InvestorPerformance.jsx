import { useState } from 'react';
import { shareApi } from '../api/shares';
import { useLanguage } from '../context/LanguageContext';
import { useAsync } from '../hooks/useAsync';
import { marketMoney, marketPercent } from '../utils/marketplaceText';
import { shareText } from '../utils/shareText';
import PageState from './PageState';
import StatCard from './StatCard';
import { Empty, Field, Section, Table } from './Workspace';

const fields = [
  ['total_invested', 'trend-blue-24', 'blue'], ['active_cost_basis', 'building-green-24', 'green'],
  ['rental_income', 'wallet-24', 'green'], ['share_sale_proceeds', 'coin-24', 'gold'],
  ['property_sale_proceeds', 'building-green-24', 'green'], ['capital_recovered', 'coin-24', 'gold'],
  ['realized_profit', 'trend-green-22', 'green'], ['realized_return_percent', 'trend-green-22', 'green'],
];

export default function InvestorPerformance({ propertyId }) {
  const { language } = useLanguage();
  const copy = shareText[language];
  const [year, setYear] = useState('');
  const [month, setMonth] = useState('');
  const [property, setProperty] = useState('');
  const result = useAsync(() => shareApi.performance(year, month, propertyId || property), [year, month, propertyId, property]);
  const data = result.data;
  const money = (value) => marketMoney(value, language);
  const monthName = (key) => new Intl.DateTimeFormat(language === 'ar' ? 'ar-JO' : 'en', { month: 'short', year: 'numeric', timeZone: 'UTC' })
    .format(new Date(key + '-01T00:00:00Z'));

  return (
    <Section title={copy.performance}>
      <div className="form-row form-row--3">
        <Field label={copy.year} value={year} onChange={(event) => {
            setYear(event.target.value);
            setMonth('');
          }}>
          <option value="">{copy.allYears}</option>
          {data?.years.map((value) => <option key={value} value={value}>{value}</option>)}
        </Field>
        <Field label={copy.month} value={month} disabled={!year}
          onChange={(event) => setMonth(event.target.value)}>
          <option value="">{copy.allMonths}</option>
          {Array.from({ length: 12 }, (_, index) => <option key={index} value={index + 1}>
            {new Intl.DateTimeFormat(language === 'ar' ? 'ar-JO' : 'en', { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, index, 1)))}
          </option>)}
        </Field>
        {!propertyId && <Field label={copy.property} value={property} onChange={(event) => setProperty(event.target.value)}>
          <option value="">{copy.allProperties}</option>
          {data?.properties.map(({ id, title }) => <option key={id} value={id}>{title}</option>)}
        </Field>}
      </div>
      <PageState loading={result.loading} error={result.error && new Error(copy.error)} retry={result.reload}>
        {data && <>
          <div className="stats">
            {fields.map(([field, icon, tone]) => <StatCard key={field} label={copy.totals[field]} icon={icon} tone={tone}
              value={<bdi>{field === 'realized_return_percent' ? marketPercent(data.totals[field], language) : money(data.totals[field])}</bdi>} />)}
          </div>
          <p className="muted">{copy.formula}</p>
          <p className="muted">{copy.basisNote}</p>
          <div className="workspace-grid">
            <PerformanceChart title={copy.monthChart} rows={data.monthly} valueKey="realized_profit" format={money} monthName={monthName} empty={copy.noAnalytics} />
            <PerformanceChart title={copy.cumulative} rows={data.monthly} valueKey="cumulative_return_percent"
              format={(value) => marketPercent(value, language)} monthName={monthName} empty={copy.noAnalytics} note={copy.cumulativeNote} />
          </div>
          <Section title={copy.breakdown}>
            {data.by_property.length ? <Table columns={[copy.property, copy.totals.rental_income, copy.totals.share_sale_proceeds,
              copy.totals.property_sale_proceeds, copy.totals.capital_recovered, copy.totals.realized_profit]}>
              {data.by_property.map((row) => <tr key={row.property.id}>
                <td dir="auto">{row.property.title}</td>
                {['rental_income', 'share_sale_proceeds', 'property_sale_proceeds', 'capital_recovered', 'realized_profit']
                  .map((field) => <td key={field}><bdi>{money(row[field])}</bdi></td>)}
              </tr>)}
            </Table> : <Empty>{copy.noAnalytics}</Empty>}
          </Section>
        </>}
      </PageState>
    </Section>
  );
}

function PerformanceChart({ title, rows, valueKey, format, monthName, empty, note }) {
  const max = rows.reduce((highest, row) => Math.max(highest, Math.abs(Number(row[valueKey]))), 0);

  return (
    <Section title={title} description={note}>
      {rows.length ? <div className="performance-chart" role="list" aria-label={title}>
        {rows.map((row) => {
          const value = Number(row[valueKey]);
          return <div className="performance-row" role="listitem" key={row.month}>
            <time dateTime={row.month}>{monthName(row.month)}</time>
            <div className="performance-bar" aria-hidden="true">
              <span className={value < 0 ? 'performance-negative' : ''} style={{ width: (max ? Math.abs(value) / max * 50 : 0) + '%' }} />
            </div>
            <strong><bdi>{format(row[valueKey])}</bdi></strong>
          </div>;
        })}
      </div> : <Empty>{empty}</Empty>}
    </Section>
  );
}
