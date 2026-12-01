import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { divIcon } from 'leaflet';
import { MapContainer, Marker, Popup, TileLayer, useMap, useMapEvents } from 'react-leaflet';
import 'leaflet/dist/leaflet.css';
import '../property-maps.css';
import { useLanguage } from '../context/LanguageContext';
import { mapCopy } from '../utils/mapText';
import { formatJD } from '../utils/format';
import { Section } from './Workspace';

export const JORDAN = [31.25, 36.15];
const tiles = import.meta.env.VITE_OSM_TILE_URL || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const pin = divIcon({ className: 'hissa-map-pin', iconSize: [26, 34], iconAnchor: [13, 33], popupAnchor: [0, -30], html: '<span></span>' });

export function propertyPoint(property) {
  if (property?.latitude == null || property?.longitude == null || property.latitude === '' || property.longitude === '') return null;
  const latitude = Number(property.latitude);
  const longitude = Number(property.longitude);
  return Number.isFinite(latitude) && Math.abs(latitude) <= 90 && Number.isFinite(longitude) && Math.abs(longitude) <= 180
    ? [latitude, longitude] : null;
}

export function PropertyMap({ label, center = JORDAN, zoom = 7, variant = '', children }) {
  const { language } = useLanguage();
  const [tileFailed, setTileFailed] = useState(false);
  const copy = mapCopy[language];
  return (
    <div className="map-frame">
      <div className="map-viewport" role="region" aria-label={label} dir="ltr">
        <MapContainer className={'hissa-map ' + variant} center={center} zoom={zoom} scrollWheelZoom={false} maxZoom={19}>
          <TileLayer url={tiles} attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
            eventHandlers={{ tileerror: () => setTileFailed(true), tileload: () => setTileFailed(false) }} />
          {children}
        </MapContainer>
      </div>
      {tileFailed && <p className="muted" role="status">{copy.tilesError}</p>}
      <a className="map-report muted" href="https://www.openstreetmap.org/fixthemap" target="_blank" rel="noreferrer">{copy.report}</a>
    </div>
  );
}

export function MapCamera({ focus }) {
  const map = useMap();
  useEffect(() => {
    if (focus) map.setView(focus.point, focus.zoom);
  }, [map, focus]);
  return null;
}

export function MapClick({ onSelect }) {
  useMapEvents({ click(event) { onSelect(event.latlng); } });
  return null;
}

export function PropertyMarker({ children, alt, ...props }) {
  return <Marker icon={pin} title={alt} {...props}>{children}</Marker>;
}

function FitProperties({ points }) {
  const map = useMap();
  useEffect(() => {
    const fit = () => map.fitBounds(points, { padding: [30, 30], maxZoom: 14, animate: false });
    fit();
    map.on('resize', fit);
    return () => map.off('resize', fit);
  }, [map, points]);
  return null;
}

export function MarketplaceMap({ properties }) {
  const { language, direction } = useLanguage();
  const copy = mapCopy[language];
  const pins = useMemo(() => properties.flatMap((property) => {
    const point = propertyPoint(property);
    return point ? [{ property, point }] : [];
  }), [properties]);
  const points = useMemo(() => pins.map(({ point }) => point), [pins]);
  if (!pins.length) return <p className="card empty-state">{copy.noPins}</p>;

  return (
    <section className="card market-map-panel">
      <p className="muted">{copy.pagePins}</p>
      <PropertyMap label={copy.marketLabel} variant="hissa-map--market">
        <FitProperties points={points} />
        {pins.map(({ property, point }) => (
          <PropertyMarker key={property.id} position={point} alt={property.title}>
            <Popup><div dir={direction} lang={language} className="map-popup">
              <strong dir="auto">{property.title}</strong>
              <p><bdi>{formatJD(property.share_price)}</bdi> {copy.perShare}</p>
              <Link to={'/properties/' + property.id}>{copy.details}</Link>
            </div></Popup>
          </PropertyMarker>
        ))}
      </PropertyMap>
    </section>
  );
}

export function PropertyLocation({ property }) {
  const { language, direction } = useLanguage();
  const copy = mapCopy[language];
  const point = propertyPoint(property);
  return (
    <div lang={language} dir={direction}>
      <Section title={copy.title}>
        <p className="muted" dir="auto">{[property.address, property.city].filter(Boolean).join(', ')}</p>
        {point ? (
          <>
            <PropertyMap key={property.id + ':' + point.join(',')} label={copy.title} center={point} zoom={15}>
              <PropertyMarker position={point} alt={property.title}><Popup><strong dir="auto">{property.title}</strong></Popup></PropertyMarker>
            </PropertyMap>
            <div><a className="btn btn--secondary btn--sm" href={'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(point.join(','))} target="_blank" rel="noreferrer">{copy.google}</a></div>
          </>
        ) : <p className="muted">{copy.missing}</p>}
      </Section>
    </div>
  );
}
