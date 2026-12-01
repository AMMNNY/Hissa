import { useState } from 'react';
import { Link } from 'react-router-dom';
import { dashboardApi } from '../api/dashboard';
import { propertiesApi } from '../api/properties';
import Availability from '../components/Availability';
import { TransactionTable } from '../components/FinancialActivity';
import PageState from '../components/PageState';
import { PropertyTile } from '../components/PropertyVisual';
import StatCard from '../components/StatCard';
import { Empty, PageHeader, Pages, Section, Status, Table } from '../components/Workspace';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAsync } from '../hooks/useAsync';
import { formatJD, formatNumber } from '../utils/format';
import { marketMoney } from '../utils/marketplaceText';
import { walletText } from '../utils/walletText';

export default function OwnerPropertiesPage() {
  const [page, setPage] = useState(1);
  const { wallet } = useAuth();
  const { language } = useLanguage();
  const dashboard = useAsync(() => dashboardApi.get('owner'), []);
  const properties = useAsync(() => propertiesApi.listOwned(page), [page]);
  const stats = dashboard.data;

  return (
    <main className="content" id="main-content">
      <PageHeader title="My properties" description="Manage your listings, review activity, and track funding.">
        <Link className="btn btn--primary" to="/owner/properties/new">+ Add property</Link>
      </PageHeader>
      <PageState loading={dashboard.loading} error={dashboard.error} retry={dashboard.reload}>
        {stats && <div className="stats" style={{ '--cols': 5 }}>
          <StatCard label={walletText[language].available} value={<bdi>{marketMoney(wallet?.available_balance, language)}</bdi>} icon="wallet-24" tone="green" />
          <StatCard label="Properties listed" value={formatNumber(stats.properties_count)} icon="building-green-24" tone="green" />
          <StatCard label="Total raised" value={formatJD(stats.total_raised)} icon="trend-blue-24" tone="blue" />
          <StatCard label="Pending verification" value={formatNumber(stats.properties_by_verification_status?.pending ?? 0)} icon="clock-24" tone="warning" />
          <StatCard label="Actual earnings" value={formatJD(stats.actual_earnings)} icon="coin-24" tone="gold" />
        </div>}
      </PageState>
      <Section title="My listings">
        <PageState loading={properties.loading} error={properties.error} retry={properties.reload}>
          {properties.data?.data.length ? (
            <Table columns={['Property', 'Funding', 'Investors', 'Verification', 'Listing status']}>
              {properties.data.data.map((property) => (
                <tr key={property.id}>
                  <td><div className="listing-cell"><PropertyTile property={property} /><div><Link className="link-btn" to={'/owner/properties/' + property.id}>{property.title}</Link><span className="cell-caption">{property.city}</span></div></div></td>
                  <td><Availability property={property} /></td><td>{formatNumber(property.investors_count)}</td>
                  <td><Status value={property.verification_status} /></td><td><Status value={property.status} /></td>
                </tr>
              ))}
            </Table>
          ) : <Empty>Add your first property to start the verification process.</Empty>}
          <Pages data={properties.data} onChange={setPage} />
        </PageState>
      </Section>
      {stats && <div className="workspace-grid">
        <Section title="Revenue and sale reviews">
          <dl className="detail-metrics">
            <div><dt>Rental revenues awaiting review</dt><dd>{formatNumber(stats.pending_revenues)}</dd></div>
            <div><dt>Sales awaiting review</dt><dd>{formatNumber(stats.pending_sales)}</dd></div>
            <div><dt>Investors</dt><dd>{formatNumber(stats.investors_count)}</dd></div>
            <div><dt>Shares purchased</dt><dd>{formatNumber(stats.purchased_shares)}</dd></div>
          </dl>
        </Section>
        <Section title="Recent wallet activity" actions={<Link className="link-btn" to="/wallet">Open wallet</Link>}><TransactionTable rows={stats.recent_transactions} /></Section>
      </div>}
    </main>
  );
}
