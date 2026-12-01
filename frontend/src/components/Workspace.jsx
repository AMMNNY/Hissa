import { Children, cloneElement, useId } from 'react';
import Badge, { STATUS_TONE } from './Badge';
import { labelFor } from '../utils/format';

export function PageHeader({ title, description, children }) {
  return (
    <header className="page-header">
      <div>
        <h1 className="page-title">{title}</h1>
        {description && <p className="page-subtitle">{description}</p>}
      </div>
      {children}
    </header>
  );
}

export function Section({ title, description, actions, children }) {
  const id = useId();
  return (
    <section className="card workspace-section" aria-labelledby={id}>
      <div className="section-heading">
        <div><h2 id={id}>{title}</h2>{description && <p className="muted">{description}</p>}</div>
        {actions}
      </div>
      {children}
    </section>
  );
}

export function Empty({ children }) {
  return <p className="empty-state">{children}</p>;
}

export function Table({ columns, children }) {
  return (
    <div className="table-scroll" tabIndex={0} role="region" aria-label={columns.join(', ')}>
      <table className="data-table" role="table">
        <thead role="rowgroup"><tr role="row">{columns.map((column) => <th key={column} scope="col" role="columnheader">{column}</th>)}</tr></thead>
        <tbody role="rowgroup">{Children.map(children, (row) => cloneElement(row, { role: 'row' },
          Children.map(row.props.children, (cell, index) => cloneElement(cell, { role: 'cell' },
            <span className="mobile-cell-label" aria-hidden="true">{columns[index]}</span>,
            cell.props.children,
          )),
        ))}</tbody>
      </table>
    </div>
  );
}

export function Pages({ data, onChange, copy }) {
  if (!data || data.last_page <= 1) return null;

  function goToPage(page) {
    window.scrollTo({ top: 0 });
    onChange(page);
  }

  return (
    <nav className="pagination" aria-label={copy?.label || 'Pagination'}>
      <button className="btn btn--secondary btn--sm" type="button" disabled={data.current_page <= 1} onClick={() => goToPage(data.current_page - 1)}>{copy?.previous || 'Previous'}</button>
      <span>{copy ? copy.range(data.current_page, data.last_page) : 'Page ' + data.current_page + ' of ' + data.last_page}</span>
      <button className="btn btn--secondary btn--sm" type="button" disabled={data.current_page >= data.last_page} onClick={() => goToPage(data.current_page + 1)}>{copy?.next || 'Next'}</button>
    </nav>
  );
}

export function Status({ value, label }) {
  return <Badge tone={STATUS_TONE[value] || 'info'}>{label || labelFor(value) || '—'}</Badge>;
}

export function Feedback({ error, message }) {
  if (!error && !message) return null;
  const fields = Object.values(error?.errors || {}).flat();
  return (
    <div className={'alert ' + (error ? 'alert--error' : 'alert--success')} role={error ? 'alert' : 'status'}>
      {fields.length > 1 ? <ul>{fields.map((field) => <li key={field}>{field}</li>)}</ul> : fields[0] || error?.message || message}
    </div>
  );
}

export function Field({ label, children, error, ...attributes }) {
  const id = useId();
  const inputProps = { id, className: 'input', 'aria-invalid': error ? true : undefined, 'aria-describedby': error ? id + '-error' : undefined, ...attributes };
  return (
    <div className="field">
      <label className="field__label" htmlFor={id}>{label}</label>
      {attributes.rows ? <textarea {...inputProps} /> : children ? <select {...inputProps}>{children}</select> : <input {...inputProps} />}
      {error && <span className="field__error" id={id + '-error'}>{error}</span>}
    </div>
  );
}
