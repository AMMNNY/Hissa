import { useEffect, useState } from 'react';
import { walletApi } from '../api/transactions';
import { TransactionTable } from '../components/FinancialActivity';
import PageState from '../components/PageState';
import StatCard from '../components/StatCard';
import { Empty, Feedback, Field, PageHeader, Pages, Section, Status, Table } from '../components/Workspace';
import { useAuth } from '../context/AuthContext';
import { useLanguage } from '../context/LanguageContext';
import { useAction } from '../hooks/useAction';
import { useAsync } from '../hooks/useAsync';
import { formatDate } from '../utils/format';
import { marketMoney } from '../utils/marketplaceText';
import { normalizeAmount, toFils } from '../utils/money';
import { walletText } from '../utils/walletText';

export default function WalletPage() {
  const { user, wallet, walletLoading, walletError, refreshWallet } = useAuth();
  const { language, direction } = useLanguage();
  const copy = walletText[language];
  const [transactionPage, setTransactionPage] = useState(1);
  const [withdrawalPage, setWithdrawalPage] = useState(1);
  const transactions = useAsync(() => walletApi.transactions(transactionPage), [transactionPage]);
  const withdrawals = useAsync(() => walletApi.withdrawals(withdrawalPage), [withdrawalPage]);
  const money = (value) => marketMoney(value, language);
  const availableFils = toFils(wallet?.available_balance);
  const readError = (error) => error && (language === 'ar' ? new Error(copy.requestError) : error);

  useEffect(() => { refreshWallet(); }, [refreshWallet]);

  function refresh() {
    if (transactionPage !== 1) setTransactionPage(1); else transactions.reload();
    if (withdrawalPage !== 1) setWithdrawalPage(1); else withdrawals.reload();
    return refreshWallet();
  }

  return (
    <main className="content" id="main-content" lang={language} dir={direction}>
      <PageHeader title={copy.title} description={copy.description}>
        <button type="button" className="btn btn--secondary" onClick={refresh} disabled={walletLoading}>
          {walletLoading ? copy.refreshing : copy.refresh}
        </button>
      </PageHeader>
      <PageState loading={walletLoading && !wallet} error={walletError && new Error(copy.balanceUnavailable)} retry={refresh}>
        {wallet && <div className="stats wallet-balances" aria-live="polite" aria-busy={walletLoading}>
          <StatCard label={copy.available} value={<bdi>{money(wallet.available_balance)}</bdi>} icon="wallet-24" tone="green" />
          <StatCard label={copy.total} value={<bdi>{money(wallet.balance)}</bdi>} icon="coin-24" tone="lighter" />
          <StatCard label={copy.reserved} value={<bdi>{money(wallet.reserved_balance)}</bdi>} icon="coin-24" tone="gold" />
          <StatCard label={copy.pending} value={<bdi>{money(wallet.pending_withdrawal_amount)}</bdi>} icon="clock-24" tone="warning" />
        </div>}
      </PageState>
      <div className="workspace-grid">
        <WalletAction title={copy.depositTitle} description={copy.depositDescription} button={copy.deposit} message={copy.recorded}
          submit={(amount) => walletApi.deposit(amount, user.id)} onSuccess={refresh} />
        <WalletAction title={copy.withdrawTitle} description={copy.withdrawDescription} button={copy.withdraw} message={copy.submitted}
          submit={(amount) => walletApi.withdraw(amount, user.id)} onSuccess={refresh}
          withdrawalLimit={availableFils} disabled={walletLoading || availableFils === null} />
      </div>
      <Section title={copy.transactions}>
        <PageState loading={transactions.loading} error={readError(transactions.error)} retry={transactions.reload}>
          <TransactionTable rows={transactions.data?.data} language={language} />
          <Pages data={transactions.data} onChange={setTransactionPage} copy={copy.pagination} />
        </PageState>
      </Section>
      <Section title={copy.withdrawals}>
        <PageState loading={withdrawals.loading} error={readError(withdrawals.error)} retry={withdrawals.reload}>
          {withdrawals.data?.data.length ? (
            <Table columns={[copy.request, copy.date, copy.amountColumn, copy.status, copy.note]}>
              {withdrawals.data.data.map((item) => (
                <tr key={item.id}>
                  <td><bdi>#{item.id}</bdi></td><td>{formatDate(item.created_at, language)}</td>
                  <td><bdi>{money(item.amount)}</bdi></td><td><Status value={item.status} label={copy.states[item.status]} /></td>
                  <td dir="auto">{item.admin_notes || '—'}</td>
                </tr>
              ))}
            </Table>
          ) : <Empty>{copy.noWithdrawals}</Empty>}
          <Pages data={withdrawals.data} onChange={setWithdrawalPage} copy={copy.pagination} />
        </PageState>
      </Section>
    </main>
  );
}

function WalletAction({ title, description, button, message, submit, onSuccess, withdrawalLimit, disabled = false }) {
  const { language } = useLanguage();
  const copy = walletText[language];
  const action = useAction();
  const [value, setValue] = useState('');
  const amount = normalizeAmount(value);
  const fils = toFils(amount);
  const valid = fils !== null && fils > 0n;
  const insufficient = withdrawalLimit != null && valid && fils > withdrawalLimit;
  const fieldError = value && (insufficient ? copy.insufficient : !valid ? copy.invalidAmount : '');
  const canSubmit = valid && !insufficient && !disabled && !action.busy;
  let error = action.error;
  if (error?.message.includes('insufficient available funds')) error = new Error(copy.insufficient);
  else if (error && language === 'ar') error = new Error(copy.requestError);

  function send(event) {
    event.preventDefault();
    if (!canSubmit) return;

    const [whole, fraction = ''] = amount.split('.');
    const decimal = whole.replace(/^0+(?=\d)/, '') + '.' + fraction.padEnd(3, '0');
    action.run(async () => {
      await submit(decimal);
      setValue('');
      await onSuccess();
    }, message);
  }

  return (
    <Section title={title} description={description}>
      <form className="inline-form" onSubmit={send}>
        <Field label={copy.amount} name="amount" inputMode="decimal" dir="auto" maxLength={17} placeholder="0.000" required
          value={value} onChange={(event) => setValue(event.target.value)} error={fieldError} disabled={action.busy} />
        <button className="btn btn--primary" disabled={!canSubmit}>{action.busy ? copy.submitting : button}</button>
      </form>
      <Feedback error={error} message={action.message} />
    </Section>
  );
}
