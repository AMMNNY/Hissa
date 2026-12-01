export default function PageState({ loading, error, retry, children }) {
  if (error) {
    return (
      <section className="card empty-state">
        <p role="alert">{error.message || 'Something went wrong.'}</p>
        {retry && <button type="button" className="btn btn--secondary btn--sm" onClick={retry}>Try again</button>}
      </section>
    );
  }

  if (loading) {
    return (
      <div className="skeleton-stack" role="status" aria-label="Loading">
        <div className="skeleton skeleton--short" />
        <div className="skeleton" />
        <div className="skeleton" />
      </div>
    );
  }

  return children;
}
