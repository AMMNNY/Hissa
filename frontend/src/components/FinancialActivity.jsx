import { Empty, Status, Table } from './Workspace';
import { formatDate, formatJD, labelFor } from '../utils/format';
import { marketMoney } from '../utils/marketplaceText';
import { walletText } from '../utils/walletText';

export function TransactionTable({ rows = [], language = 'en' }) {
  const copy = walletText[language];
  if (!rows.length) return <Empty>{copy.noTransactions}</Empty>;
  return (
    <Table columns={[copy.transaction, copy.date, copy.amountColumn, copy.status]}>
      {rows.map((row) => (
        <tr key={row.id}>
          <td><strong>{copy.types[row.type] || labelFor(row.type)}</strong>{row.description && <span className="cell-caption" dir="auto">{row.description}</span>}</td>
          <td>{formatDate(row.created_at, language)}</td>
          <td className={row.direction === 'credit' ? 'text-positive' : ''}><bdi>{row.direction === 'credit' ? '+' : '−'}{marketMoney(row.amount, language)}</bdi></td>
          <td><Status value={row.status} label={copy.states[row.status]} /></td>
        </tr>
      ))}
    </Table>
  );
}

export function EarningsChart({ points = [] }) {
  if (!points.length) return <Empty>Actual payouts will appear here after a distribution is processed.</Empty>;
  const max = Math.max(...points.map(({ amount }) => Number(amount)), 0);

  return (
    <div className="earnings-chart" role="list" aria-label="Actual earnings by payout date">
      {points.map(({ day, amount }) => (
        <div className="earnings-row" role="listitem" key={day}>
          <time dateTime={day}>{formatDate(day)}</time>
          <div className="earnings-bar" aria-hidden="true"><span style={{ width: (max ? Number(amount) / max * 100 : 0) + '%' }} /></div>
          <strong>{formatJD(amount)}</strong>
        </div>
      ))}
    </div>
  );
}
