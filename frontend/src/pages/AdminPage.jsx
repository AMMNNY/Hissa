import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { dashboardApi } from '../api/dashboard';
import { investmentsApi } from '../api/investments';
import { propertiesApi } from '../api/properties';
import { walletApi } from '../api/transactions';
import { usersApi } from '../api/users';
import Availability from '../components/Availability';
import { TransactionTable } from '../components/FinancialActivity';
import PageState from '../components/PageState';
import PrivateFile from '../components/PrivateFile';
import StatCard from '../components/StatCard';
import { Empty, Feedback, Field, PageHeader, Pages, Section, Status, Table } from '../components/Workspace';
import { useAction } from '../hooks/useAction';
import { useAsync } from '../hooks/useAsync';
import { formatDate, formatJD, formatNumber } from '../utils/format';

export default function AdminPage() {
  const { data, loading, error, reload } = useAsync(() => dashboardApi.get('admin'), []);

  return (
    <main className="content" id="main-content">
      <PageHeader title="Admin dashboard" description="Monitor listings, review queues, and simulated financial activity." />
      <PageState loading={loading} error={error} retry={reload}>
        {data && <>
          <div className="stats">
            <StatCard label="Owners" value={formatNumber(data.users_by_role?.owner ?? 0)} icon="users-24" tone="blue" />
            <StatCard label="Investors" value={formatNumber(data.users_by_role?.investor ?? 0)} icon="trend-blue-24" tone="blue" />
            <StatCard label="Approved listings" value={formatNumber(data.properties_by_verification_status?.approved ?? 0)} icon="building-green-24" tone="green" />
            <StatCard label="Total invested" value={formatJD(data.total_invested)} icon="coin-24" tone="gold" />
          </div>
          <Section title="Awaiting review">
            <div className="queue-grid">
              {[
                ['/admin/verifications', 'Property verifications', data.pending_property_verifications],
                ['/admin/finance?queue=withdrawals', 'Withdrawals', data.pending_withdrawals],
                ['/admin/finance?queue=revenues', 'Rental revenues', data.pending_revenues],
                ['/admin/finance?queue=sales', 'Property sales', data.pending_sales],
              ].map(([url, title, count]) => <Link className="queue-tile" to={url} key={url}><strong>{formatNumber(count)}</strong><span>{title}</span><span aria-hidden="true">→</span></Link>)}
            </div>
          </Section>
          <Section title="Recent financial activity" description={formatNumber(data.investments_count) + ' recorded investments'} actions={<Link className="link-btn" to="/admin/finance?queue=investments">See investments</Link>}>
            <TransactionTable rows={data.recent_transactions} />
          </Section>
        </>}
      </PageState>
    </main>
  );
}

export function AdminVerificationPage() {
  const [page, setPage] = useState(1);
  const [message, setMessage] = useState('');
  const { data, loading, error, reload } = useAsync(() => propertiesApi.listPending(page), [page]);

  function completed(item, decision) {
    setMessage(item.title + ' was ' + decision + '.');
    if (page > 1 && data.data.length === 1) setPage(page - 1);
    else reload();
  }

  return (
    <main className="content" id="main-content">
      <PageHeader title="Property verifications" description="Review listing details and ownership documents before opening a property.">
        <Link className="btn btn--secondary" to="/admin/properties">All listings</Link>
      </PageHeader>
      <Feedback message={message} />
      <PageState loading={loading && !data} error={error} retry={reload}>
        {data?.data.length ? data.data.map((item) => (
          <Section key={item.id} title={item.title} description={[item.address, item.city, item.owner?.name].filter(Boolean).join(' · ')} actions={<Status value={item.verification_status} />}>
            <p className="property-description">{item.description}</p>
            <dl className="detail-metrics">
              <div><dt>Investment type</dt><dd><Status value={item.investment_type} /></dd></div>
              <div><dt>Property value</dt><dd>{formatJD(item.total_value)}</dd></div>
              <div><dt>Offered shares</dt><dd>{formatNumber(item.offered_shares)}</dd></div>
              <div><dt>Price per share</dt><dd>{formatJD(item.share_price)}</dd></div>
            </dl>
            {item.documents?.length ? <ul className="file-list">
              {item.documents.map((document) => <li key={document.id}><strong>{document.document_type}</strong><PrivateFile load={() => propertiesApi.document(item.id, document.id)} name={'ownership-document-' + document.id}>Download document</PrivateFile></li>)}
            </ul> : <p className="muted">An ownership document is required to approve this listing.</p>}
            <DecisionForm notes canApprove={!!item.documents?.length}
              submit={(decision, note) => propertiesApi.review(item.id, decision, note)}
              onSuccess={(decision) => completed(item, decision)} />
          </Section>
        )) : <Section title="Review queue"><Empty>No properties are waiting for verification.</Empty></Section>}
        <Pages data={data} onChange={setPage} />
      </PageState>
    </main>
  );
}

export function AdminPropertiesPage() {
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState('');
  const { data, loading, error, reload } = useAsync(() => propertiesApi.listAdmin({ page, verification_status: status }), [page, status]);

  return (
    <main className="content" id="main-content">
      <PageHeader title="All listings" description="Review listing status and funding across Hissa."><Link className="btn btn--secondary" to="/admin/verifications">Verification queue</Link></PageHeader>
      <Section title="Properties" actions={<Field label="Verification status" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
        <option value="">All statuses</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option>
      </Field>}>
        <PageState loading={loading} error={error} retry={reload}>
          {data?.data.length ? <Table columns={['Property', 'Owner', 'Funding', 'Verification', 'Listing status']}>
            {data.data.map((item) => <tr key={item.id}><td><strong>{item.title}</strong><span className="cell-caption">{item.city}</span></td><td>{item.owner?.name}</td><td><Availability property={item} /></td><td><Status value={item.verification_status} /></td><td><Status value={item.status} /></td></tr>)}
          </Table> : <Empty>No listings match this status.</Empty>}
          <Pages data={data} onChange={setPage} />
        </PageState>
      </Section>
    </main>
  );
}

export function AdminUsersPage() {
  const [page, setPage] = useState(1);
  const { data, loading, error, reload } = useAsync(() => usersApi.list(page), [page]);

  return (
    <main className="content" id="main-content">
      <PageHeader title="Users" description="View registered accounts, roles, and account status." />
      <Section title="Account directory">
        <PageState loading={loading} error={error} retry={reload}>
          {data?.data.length ? <Table columns={['Name', 'Email', 'Role', 'Status', 'Joined']}>
            {data.data.map((item) => <tr key={item.id}><td><strong>{item.name}</strong></td><td>{item.email}</td><td><Status value={item.role} /></td><td><Status value={item.status} /></td><td>{formatDate(item.created_at)}</td></tr>)}
          </Table> : <Empty>No users to show.</Empty>}
          <Pages data={data} onChange={setPage} />
        </PageState>
      </Section>
    </main>
  );
}

const QUEUES = { withdrawals: 'Withdrawals', revenues: 'Rental revenues', sales: 'Property sales', investments: 'Investments' };

export function AdminFinancePage() {
  const [params] = useSearchParams();
  const queue = Object.hasOwn(QUEUES, params.get('queue')) ? params.get('queue') : 'withdrawals';

  return (
    <main className="content" id="main-content">
      <PageHeader title="Finance" description="Review simulated financial activity and approve payouts." />
      <nav className="subnav" aria-label="Financial modules">
        {Object.entries(QUEUES).map(([key, label]) => <Link key={key} to={'?queue=' + key} aria-current={queue === key ? 'page' : undefined}>{label}</Link>)}
      </nav>
      <FinanceQueue key={queue} queue={queue} />
    </main>
  );
}

function FinanceQueue({ queue }) {
  const [status, setStatus] = useState('pending');
  const [page, setPage] = useState(1);
  const [message, setMessage] = useState('');
  const withdrawal = queue === 'withdrawals';
  const investments = queue === 'investments';
  const { data, loading, error, reload } = useAsync(() => {
    if (investments) return investmentsApi.listAll(page);
    if (withdrawal) return walletApi.adminList({ status, page });
    return propertiesApi.reviewQueue(queue, { status, page });
  }, [queue, status, page]);

  function completed(result) {
    setMessage(result);
    if (page > 1 && data.data.length === 1) setPage(page - 1);
    else reload();
  }

  return (
    <Section title={QUEUES[queue]} actions={!investments && <Field label="Filter by status" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); setMessage(''); }}>
      <option value="pending">Pending review</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
      <option value={withdrawal ? 'completed' : 'distributed'}>{withdrawal ? 'Completed' : 'Distributed'}</option>
    </Field>}>
      <Feedback message={message} />
      <PageState loading={loading && !data} error={error} retry={reload}>
        {data?.data.length ? investments ? (
          <Table columns={['Property', 'Investor', 'Shares', 'Invested', 'Status']}>
            {data.data.map((item) => <tr key={item.id}><td>{item.property?.title}</td><td>{item.user?.name}</td><td>{formatNumber(item.shares_count)}</td><td>{formatJD(item.total_amount)}</td><td><Status value={item.status} /></td></tr>)}
          </Table>
        ) : <div className="finance-records">
          {data.data.map((item) => <FinanceRecord key={item.id} item={item} queue={queue} onSuccess={completed} />)}
        </div> : <Empty>{investments ? 'No investments have been made.' : 'No records match this status.'}</Empty>}
        <Pages data={data} onChange={setPage} />
      </PageState>
    </Section>
  );
}

function FinanceRecord({ queue, item, onSuccess }) {
  const action = useAction();
  const withdrawal = queue === 'withdrawals';
  const sale = queue === 'sales';
  const title = withdrawal ? item.wallet?.user?.name || 'Withdrawal' : item.property?.title || 'Property';
  const subtitle = withdrawal ? 'Request #' + item.id + ' · ' + formatDate(item.created_at) : sale ? 'Sale on ' + formatDate(item.sold_at) : formatDate(item.period_start) + ' – ' + formatDate(item.period_end);

  async function process() {
    let result;
    const complete = await action.run(async () => {
      result = await (withdrawal ? walletApi.process(item.id) : propertiesApi.distribute(queue, item.id));
    });
    if (complete) onSuccess(withdrawal ? 'Withdrawal processed.' : formatJD(result.total_distributed) + ' distributed to ' + result.recipients_count + ' recipients.');
  }

  return (
    <article className="finance-record">
      <div className="section-heading"><div><h3>{title}</h3><p className="muted">{subtitle}</p></div><Status value={item.status} /></div>
      <dl className="detail-metrics">
        <div><dt>{withdrawal ? 'Requested amount' : sale ? 'Selling price' : 'Rental income'}</dt><dd>{formatJD(sale ? item.selling_price : item.amount)}</dd></div>
        {!withdrawal && <div><dt>Expenses</dt><dd>{formatJD(item.expenses)}</dd></div>}
      </dl>
      {item.admin_notes && <p className="muted">{item.admin_notes}</p>}
      {!withdrawal && <PrivateFile load={() => propertiesApi.proof(queue, item.id)} name={queue + '-proof-' + item.id}>{sale ? 'Download sale proof' : 'Download rental proof if attached'}</PrivateFile>}
      {item.status === 'pending' && <DecisionForm notes={withdrawal}
        submit={(decision, note) => withdrawal ? walletApi.review(item.id, decision, note) : propertiesApi.reviewIncome(queue, item.id, decision)}
        onSuccess={(decision) => onSuccess('Record ' + decision + '.')} />}
      {item.status === 'approved' && <div className="row-actions">
        <button className="btn btn--primary" disabled={action.busy} onClick={process}>{action.busy ? 'Processing…' : withdrawal ? 'Process withdrawal' : 'Distribute proceeds'}</button>
        <Feedback error={action.error} />
      </div>}
    </article>
  );
}

function DecisionForm({ notes = false, canApprove = true, submit, onSuccess }) {
  const [decision, setDecision] = useState(canApprove ? 'approved' : 'rejected');
  const action = useAction();

  async function review(event) {
    event.preventDefault();
    const note = new FormData(event.currentTarget).get('note') || null;
    if (await action.run(() => submit(decision, note))) onSuccess(decision);
  }

  return (
    <form className="workspace-stack review-form" onSubmit={review}>
      <div className="form-row form-row--2">
        <Field label="Review decision" value={decision} onChange={(event) => setDecision(event.target.value)}>
          {canApprove && <option value="approved">Approve</option>}<option value="rejected">Reject</option>
        </Field>
        {notes && <Field label={decision === 'rejected' ? 'Reason for rejection' : 'Admin note (optional)'} name="note" maxLength={3000} required={decision === 'rejected'} />}
      </div>
      <div><button className={'btn ' + (decision === 'approved' ? 'btn--primary' : 'btn--danger')} disabled={action.busy}>{action.busy ? 'Saving…' : decision === 'approved' ? 'Approve' : 'Reject'}</button></div>
      <Feedback error={action.error} />
    </form>
  );
}
