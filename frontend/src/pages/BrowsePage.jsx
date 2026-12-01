import { useEffect } from 'react';
import { useSearchParams } from 'react-router-dom';
import Icon from '../components/Icon';
import LanguageSwitcher from '../components/LanguageSwitcher';
import MarketplacePagination from '../components/MarketplacePagination';
import PropertyCard from '../components/PropertyCard';
import { MarketplaceMap } from '../components/PropertyMap';
import { Empty, Field, PageHeader } from '../components/Workspace';
import { propertiesApi } from '../api/properties';
import { useLanguage } from '../context/LanguageContext';
import { useAsync, useDebounced } from '../hooks/useAsync';
import { marketCopy, marketNumber, marketQuery } from '../utils/marketplaceText';
import { mapCopy } from '../utils/mapText';

const PRICES = {
  'under-50000': { max_value: '49999.999' },
  '50000-100000': { min_value: '50000', max_value: '100000' },
  'over-100000': { min_value: '100000.001' },
};
const INITIAL = { search: '', city: '', investment_type: '', price: '', sort: 'newest' };
const PAGE_SIZE = 6;

export default function BrowsePage() {
  const { language, direction } = useLanguage();
  const copy = marketCopy[language];
  const [params, setParams] = useSearchParams();
  const mapView = params.get('view') === 'map';
  const views = mapCopy[language];
  const filters = Object.fromEntries(Object.entries(INITIAL).map(([name, initial]) => [name, params.get(name) || initial]));
  const rawPage = params.get('page') || '1';
  const page = /^[1-9]\d{0,5}$/.test(rawPage) ? Number(rawPage) : 1;
  const search = useDebounced(filters.search.trim());
  const city = useDebounced(filters.city.trim());
  const debouncing = search !== filters.search.trim() || city !== filters.city.trim();
  const { data, loading, error, reload } = useAsync(() => {
    if (debouncing) return Promise.resolve(null);
    return propertiesApi.list({
      search: marketQuery(search), city: marketQuery(city), investment_type: filters.investment_type, sort: filters.sort,
      ...PRICES[filters.price], page, per_page: PAGE_SIZE,
    });
  }, [debouncing, search, city, filters.investment_type, filters.sort, filters.price, page]);
  const pending = loading || debouncing || (data != null && data.current_page !== page);

  useEffect(() => {
    if (loading || debouncing || !data || data.current_page !== page || page <= data.last_page) return;

    const valid = new URLSearchParams(params);
    if (data.last_page === 1) valid.delete('page');
    else valid.set('page', String(data.last_page));
    setParams(valid, { replace: true });
  }, [loading, debouncing, data, page, params, setParams]);

  function change(event) {
    const { name, value } = event.target;
    const next = new URLSearchParams(params);
    if (value === INITIAL[name] || value === '') next.delete(name);
    else next.set(name, value);
    next.delete('page');
    setParams(next, { replace: true, preventScrollReset: true });
  }

  function selectView(view) {
    const next = new URLSearchParams(params);
    if (view === 'map') next.set('view', 'map');
    else next.delete('view');
    setParams(next, { replace: true, preventScrollReset: true });
  }

  function goToPage(number) {
    const next = new URLSearchParams(params);
    if (number === 1) next.delete('page');
    else next.set('page', String(number));
    setParams(next, { state: { scrollToTop: true } });
  }

  const number = (value) => marketNumber(value, language);
  const range = data?.from != null ? copy.results(number(data.from), number(data.to), number(data.total), data.total) : copy.zero;
  const hasFilters = Object.keys(INITIAL).some((key) => filters[key] !== INITIAL[key]);

  return (
    <main className="content market" id="main-content" lang={language} dir={direction}>
      <PageHeader title={copy.title} description={copy.description}><LanguageSwitcher /></PageHeader>
      <section className="card market-filters" aria-label={copy.filters}>
        <div className="search-field"><Icon name="search-18" /><Field label={copy.search} name="search" type="search" placeholder={copy.searchPlaceholder} maxLength={100} value={filters.search} onChange={change} /></div>
        <Field label={copy.city} name="city" placeholder={copy.anyCity} maxLength={255} value={filters.city} onChange={change} />
        <Field label={copy.type} name="investment_type" value={filters.investment_type} onChange={change}>
          <option value="">{copy.allTypes}</option><option value="rental">{copy.rental}</option><option value="resale">{copy.resale}</option>
        </Field>
        <Field label={copy.value} name="price" value={filters.price} onChange={change}>
          <option value="">{copy.anyPrice}</option><option value="under-50000">{copy.under}</option><option value="50000-100000">{copy.middle}</option><option value="over-100000">{copy.over}</option>
        </Field>
        <Field label={copy.sort} name="sort" value={filters.sort} onChange={change}>
          <option value="newest">{copy.newest}</option><option value="price_asc">{copy.low}</option><option value="price_desc">{copy.high}</option><option value="yield_desc">{copy.yield}</option>
        </Field>
      </section>
      <div className="results-heading market-results-with-view" id="market-results">
        <p role="status">{pending ? copy.loading : !error && range}</p>
        {hasFilters && <button className="link-btn" onClick={() => setParams(mapView ? { view: 'map' } : {}, { replace: true })}>{copy.clear}</button>}
        <div className="market-view" role="group" aria-label={views.views}>
          <button type="button" className={'btn btn--sm ' + (mapView ? 'btn--secondary' : 'btn--primary')} aria-pressed={!mapView} onClick={() => selectView('grid')}>{views.grid}</button>
          <button type="button" className={'btn btn--sm ' + (mapView ? 'btn--primary' : 'btn--secondary')} aria-pressed={mapView} onClick={() => selectView('map')}>{views.map}</button>
        </div>
      </div>
      {pending ? (
        mapView ? <div className="skeleton market-map-loading" aria-hidden="true" />
          : <div className="property-grid" aria-hidden="true">{Array.from({ length: data?.data.length || PAGE_SIZE }, (_, slot) => <div key={slot} className="skeleton market-card-skeleton" />)}</div>
      ) : error ? (
        <div className="card empty-state">
          <p role="alert">{copy.unavailable}</p><button type="button" className="btn btn--secondary" onClick={reload}>{copy.retry}</button>
        </div>
      ) : data?.data.length ? (
        mapView ? <MarketplaceMap properties={data.data} /> : <div className="property-grid">{data.data.map((property) => <PropertyCard key={property.id} property={property} language={language} />)}</div>
      ) : <div className="card"><Empty>{copy.empty}</Empty></div>}
      <MarketplacePagination data={data} pending={pending} language={language} copy={copy} onPage={goToPage} />
    </main>
  );
}
