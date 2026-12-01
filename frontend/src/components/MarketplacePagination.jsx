import { marketNumber } from '../utils/marketplaceText';

function pageItems(current, last) {
  const pages = [...new Set([1, 2, 3, current - 1, current, current + 1, last - 2, last - 1, last])]
    .filter((page) => page >= 1 && page <= last)
    .sort((a, b) => a - b);

  return pages.flatMap((page, index) => {
    const previous = pages[index - 1];
    if (!previous || page === previous + 1) return [page];
    return [page === previous + 2 ? previous + 1 : 'gap-' + previous, page];
  });
}

export default function MarketplacePagination({ data, pending, language, copy, onPage }) {
  if (!data || data.last_page <= 1) return null;

  const { current_page: current, last_page: last } = data;

  return (
    <nav className="market-pagination" aria-label={copy.navigation} aria-busy={pending || undefined}>
      <button className="btn btn--secondary market-pagination__previous" type="button" disabled={pending || current <= 1} onClick={() => onPage(current - 1)}>
        {copy.previous}
      </button>
      <ol className="market-pagination__numbers">
        {pageItems(current, last).map((item) => (
          <li key={item}>
            {typeof item === 'number' ? (
              <button type="button" className="market-page" aria-current={item === current ? 'page' : undefined}
                aria-label={copy.page(marketNumber(item, language))} disabled={pending}
                onClick={() => { if (item !== current) onPage(item); }}>
                {marketNumber(item, language)}
              </button>
            ) : <span className="market-page-gap" aria-label={copy.skipped}>…</span>}
          </li>
        ))}
      </ol>
      <button className="btn btn--secondary market-pagination__next" type="button" disabled={pending || current >= last} onClick={() => onPage(current + 1)}>
        {copy.next}
      </button>
    </nav>
  );
}
