import { useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import { dashboardApi } from '../api/dashboard';
import { investmentsApi } from '../api/investments';
import { TransactionTable } from '../components/FinancialActivity';
import InvestorPerformance from '../components/InvestorPerformance';
import PageState from '../components/PageState';
import ShareHoldings from '../components/ShareHoldings';
import StatCard from '../components/StatCard';
import { Empty, Feedback, PageHeader, Pages, Section, Status, Table } from '../components/Workspace';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAsync } from '../hooks/useAsync';
import { formatDate } from '../utils/format';
import { marketMoney, marketNumber } from '../utils/marketplaceText';
import { shareText } from '../utils/shareText';
import { walletText } from '../utils/walletText';

export default function PortfolioPage() {
  const [page, setPage] = useState(1);
  const { wallet } = useAuth();
  const { language, direction } = useLanguage();
  const copy = shareText[language];
  const dashboard = useAsync(() => dashboardApi.get('investor'), []);
  const portfolio = useAsync(() => investmentsApi.portfolio(page), [page]);

  return (
    <main className="content" id="main-content" lang={language} dir={direction}>
      <PageHeader title={copy.portfolio} description={copy.portfolioIntro}>
        <div className="row-actions">
          <Link to="/share-market" className="btn btn--secondary">{copy.market}</Link>
          <Link to="/wallet" className="btn btn--primary">{copy.wallet}</Link>
        </div>
      </PageHeader>
      <div className="stats">
        <StatCard label={walletText[language].available} value={<bdi>{marketMoney(wallet?.available_balance, language)}</bdi>} icon="wallet-24" tone="green" />
      </div>
      <ShareHoldings />
      <InvestorPerformance />
      <Section title={copy.history}>
        <PageState loading={portfolio.loading} error={portfolio.error && new Error(copy.error)} retry={portfolio.reload}>
          <Purchases rows={portfolio.data?.data} linkProperties />
          <Pages data={portfolio.data} onChange={setPage} copy={copy.pagination} />
        </PageState>
      </Section>
      <Section title={copy.recent} actions={<Link className="link-btn" to="/wallet">{copy.wallet}</Link>}>
        <PageState loading={dashboard.loading} error={dashboard.error && new Error(copy.error)} retry={dashboard.reload}>
          <TransactionTable rows={dashboard.data?.recent_transactions} language={language} />
        </PageState>
      </Section>
    </main>
  );
}

export function PortfolioDetailsPage() {
  const { id } = useParams();
  const { state } = useLocation();
  const { language, direction } = useLanguage();
  const copy = shareText[language];
  const [page, setPage] = useState(1);
  const { data, loading, error, reload } = useAsync(() => investmentsApi.investmentDetails(id, page), [id, page]);

  return (
    <main className="content" id="main-content" lang={language} dir={direction}>
      <Link className="link-btn back-link" to="/portfolio">{copy.portfolio}</Link>
      {state?.message && <Feedback message={state.message} />}
      <PageState loading={loading} error={error && new Error(copy.error)} retry={reload}>
        {data && <PageHeader title={data.property.title} description={data.property.city}><Status value={data.property.status} /></PageHeader>}
      </PageState>
      {data && <>
        <ShareHoldings key={id} propertyId={id} />
        <InvestorPerformance key={'performance-' + id} propertyId={id} />
        <Section title={copy.history}>
          <Purchases rows={data.purchases.data} />
          <Pages data={data.purchases} onChange={setPage} copy={copy.pagination} />
        </Section>
      </>}
    </main>
  );
}

function Purchases({ rows = [], linkProperties = false }) {
  const { language } = useLanguage();
  const copy = shareText[language];
  const walletCopy = walletText[language];
  const statuses = language === 'ar' ? { active: 'نشط', completed: 'مكتمل', cancelled: 'ملغى' } : {};
  if (!rows.length) return <Empty>{copy.noAnalytics}</Empty>;

  return (
    <Table columns={[linkProperties ? copy.property : copy.acquired, copy.number, copy.cost, copy.totals.total_invested, walletCopy.status]}>
      {rows.map((item) => (
        <tr key={item.id}>
          <td>{linkProperties && item.status !== 'cancelled' ? <Link className="link-btn" to={'/portfolio/' + item.property_id} dir="auto">{item.property?.title || copy.property}</Link>
            : linkProperties ? item.property?.title || copy.property : formatDate(item.created_at, language)}</td>
          <td>{marketNumber(item.shares_count, language)}</td>
          <td><bdi>{marketMoney(item.share_price, language)}</bdi></td>
          <td><bdi>{marketMoney(item.total_amount, language)}</bdi></td>
          <td><Status value={item.status} label={statuses[item.status]} /></td>
        </tr>
      ))}
    </Table>
  );
}
