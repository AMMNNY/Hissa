import { useState } from 'react';
import { Link } from 'react-router-dom';
import { dashboardApi } from '../api/dashboard';
import PageState from '../components/PageState';
import { Empty, Feedback, PageHeader, Pages, Section, Status } from '../components/Workspace';
import { useAuth } from '../context/AuthContext';
import { useAction } from '../hooks/useAction';
import { useAsync } from '../hooks/useAsync';
import { formatDate, formatJD, initials, labelFor } from '../utils/format';

const EVENTS = {
  property_approved: 'Property approved',
  property_rejected: 'Property rejected',
  shares_purchased: 'Share purchase confirmed',
  property_shares_purchased: 'Shares purchased in your property',
  profit_distributed: 'Payout credited',
  withdrawal_approved: 'Withdrawal approved',
  withdrawal_rejected: 'Withdrawal rejected',
  withdrawal_completed: 'Withdrawal processed',
};

export function NotificationsPage() {
  const { user } = useAuth();
  const [page, setPage] = useState(1);
  const { data, loading, error, reload } = useAsync(() => dashboardApi.notifications(page), [page]);
  const action = useAction();

  function view(event) {
    if (event.withdrawal_id) return '/wallet';
    if (event.property_id && user.role === 'owner') return '/owner/properties/' + event.property_id;
    if (event.property_id && user.role === 'investor') return '/portfolio/' + event.property_id;
    return null;
  }

  async function read(id) {
    if (await action.run(() => dashboardApi.markRead(id))) reload();
  }

  return (
    <main className="content" id="main-content">
      <PageHeader title="Notifications" description="Follow the latest activity on your account." />
      <Section title="Activity">
        <Feedback error={action.error} />
        <PageState loading={loading && !data} error={error} retry={reload}>
          {data?.data.length ? <ul className="notification-list">
            {data.data.map((item) => {
              const event = item.data;
              const url = view(event);
              return <li key={item.id} className={item.read_at ? '' : 'unread'}>
                <div><strong>{EVENTS[event.event] || labelFor(event.event) || 'Account update'}</strong>
                  <p className="muted">{formatDate(item.created_at)}{event.amount ? ' · ' + formatJD(event.amount) : ''}{event.shares_count ? ' · ' + event.shares_count + ' shares' : ''}</p>
                </div>
                <div className="row-actions">
                  {url && <Link className="link-btn" to={url}>View details</Link>}
                  {!item.read_at && <button className="btn btn--secondary btn--sm" disabled={action.busy} onClick={() => read(item.id)}>Mark as read</button>}
                </div>
              </li>;
            })}
          </ul> : <Empty>You’re all caught up.</Empty>}
          <Pages data={data} onChange={setPage} />
        </PageState>
      </Section>
    </main>
  );
}

export function ProfilePage() {
  const { user } = useAuth();

  return (
    <main className="content" id="main-content">
      <PageHeader title="Profile" description="Your signed-in Hissa account." />
      <Section title="Account information" actions={<span className="avatar" aria-hidden="true">{initials(user.name)}</span>}>
        <dl className="detail-metrics">
          <div><dt>Full name</dt><dd>{user.name}</dd></div>
          <div><dt>Email</dt><dd>{user.email}</dd></div>
          <div><dt>Phone</dt><dd>{user.phone || '—'}</dd></div>
          <div><dt>Role</dt><dd><Status value={user.role} /></dd></div>
          <div><dt>Status</dt><dd><Status value={user.status} /></dd></div>
          <div><dt>Member since</dt><dd>{formatDate(user.created_at)}</dd></div>
        </dl>
      </Section>
    </main>
  );
}
