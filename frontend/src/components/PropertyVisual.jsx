import { useEffect, useState } from 'react';
import { propertiesApi } from '../api/properties';
import Icon from './Icon';

export function PropertyImage({ property, image, featured = false, className = '' }) {
  const selected = image || property.images?.find((item) => item.is_primary) || property.images?.[0];
  const imageId = selected?.id;
  const propertyId = property.id;
  const [photo, setPhoto] = useState(null);

  useEffect(() => {
    if (!imageId) return;
    let active = true;
    let objectUrl;
    const load = featured ? propertiesApi.featuredImage : propertiesApi.image;
    load(propertyId, imageId).then((file) => {
      if (!active || !file.type.startsWith('image/')) return;
      objectUrl = URL.createObjectURL(file);
      setPhoto({ propertyId, imageId, url: objectUrl });
    }).catch(() => {});
    return () => {
      active = false;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [propertyId, imageId, featured]);

  const source = photo?.propertyId === propertyId && photo.imageId === imageId ? photo.url : null;
  return (
    <div className={'listing-image ' + className}>
      {source ? <img src={source} alt={property.title} /> : <Icon name="house-green-52" />}
    </div>
  );
}

export function PropertyTile({ property }) {
  return (
    <span className={'tile ' + (property.investment_type === 'resale' ? 'theme-gold' : 'theme-green')} aria-hidden="true">
      <Icon name={property.investment_type === 'resale' ? 'house-brown-20' : 'house-green-20'} />
    </span>
  );
}
