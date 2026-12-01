import { useState } from 'react';
import { propertiesApi } from '../api/properties';
import { useLanguage } from '../context/LanguageContext';
import { mapCopy } from '../utils/mapText';
import { Field, Section } from './Workspace';
import { MapCamera, MapClick, PropertyMap, PropertyMarker } from './PropertyMap';

export default function PropertyLocationPicker({ point, onChange, errors }) {
  const { language, direction } = useLanguage();
  const copy = mapCopy[language];
  const [query, setQuery] = useState('');
  const [results, setResults] = useState([]);
  const [searching, setSearching] = useState(false);
  const [searchStatus, setSearchStatus] = useState('');
  const [locating, setLocating] = useState(false);
  const [locationStatus, setLocationStatus] = useState('');
  const [focus, setFocus] = useState(null);

  function select({ lat, lng }) {
    // Leaflet can pan around the world, so wrap longitudes before saving.
    const longitude = ((lng + 180) % 360 + 360) % 360 - 180;
    onChange([Number(lat.toFixed(7)), Number(longitude.toFixed(7))]);
    setLocationStatus('');
  }

  async function search() {
    if (query.trim().length < 3 || searching) return;
    setSearching(true);
    setSearchStatus('');
    setResults([]);
    try {
      const response = await propertiesApi.geocode(query.trim(), language);
      setResults(response.data);
      if (!response.data.length) setSearchStatus(copy.noResults);
    } catch (error) {
      setSearchStatus(error.status === 429 ? copy.searchBusy : copy.searchError);
    } finally {
      setSearching(false);
    }
  }

  function useCurrentLocation() {
    setLocationStatus('');
    if (!navigator.geolocation) {
      setLocationStatus(copy.locationError);
      return;
    }
    setLocating(true);
    navigator.geolocation.getCurrentPosition(({ coords }) => {
      // Move the camera near the user. Only a separately selected property pin can be saved.
      setFocus({ point: [Number(coords.latitude.toFixed(2)), Number(coords.longitude.toFixed(2))], zoom: 13 });
      setLocationStatus(copy.locationFound);
      setLocating(false);
    }, () => {
      setLocationStatus(copy.locationError);
      setLocating(false);
    }, { enableHighAccuracy: false, timeout: 8000, maximumAge: 0 });
  }

  return (
    <div lang={language} dir={direction}>
      <Section title={copy.optional} description={copy.pick}>
        <div className="map-search">
          <Field label={copy.searchLabel} type="search" dir="auto" value={query} disabled={searching} maxLength={200} placeholder={copy.searchPlaceholder}
            onChange={(event) => { setQuery(event.target.value); setResults([]); setSearchStatus(''); }}
            onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); search(); } }} />
          <button type="button" className="btn btn--secondary" onClick={search} disabled={searching || query.trim().length < 3}>{searching ? copy.searching : copy.search}</button>
        </div>
        <p className="muted">{copy.searchHint}</p>
        {searchStatus && <p className="muted" role="status">{searchStatus}</p>}
        {results.length > 0 && <ul className="map-search-results" aria-label={copy.results}>{results.map((result, index) => (
          <li key={result.label + index}>
            <button type="button" className="link-btn" dir="auto" onClick={() => {
              select({ lat: result.latitude, lng: result.longitude });
              setFocus({ point: [result.latitude, result.longitude], zoom: 15 });
              setResults([]);
            }}>{result.label}</button>
          </li>
        ))}</ul>}
        <div className="map-actions">
          <button type="button" className="btn btn--soft btn--sm" disabled={locating} onClick={useCurrentLocation}>{locating ? copy.locating : copy.locate}</button>
          {point && <button type="button" className="btn btn--secondary btn--sm" onClick={() => onChange(null)}>{copy.remove}</button>}
        </div>
        {locationStatus && <p className="muted" role="status">{locationStatus}</p>}
        <PropertyMap label={copy.title} center={point || undefined} zoom={point ? 15 : 7} variant="hissa-map--picker">
          <MapCamera focus={focus} />
          <MapClick onSelect={select} />
          {point && <PropertyMarker position={point} alt={copy.pin} draggable
            eventHandlers={{ dragend: (event) => select(event.target.getLatLng()) }} />}
        </PropertyMap>
        {point && <p className="muted" aria-live="polite">{copy.latitude} <bdi>{point[0].toFixed(7)}</bdi> · {copy.longitude} <bdi>{point[1].toFixed(7)}</bdi></p>}
        {(errors.latitude || errors.longitude) && <p className="field__error" role="alert">{[errors.latitude?.[0], errors.longitude?.[0]].filter(Boolean).join(' ')}</p>}
      </Section>
    </div>
  );
}
