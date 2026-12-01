// Placeholder look of a property until it has a real photo.
export const THEMES = ['green', 'gold', 'blue', 'lightgreen'];

export const houseIcon = (theme, size) => {
  const color = theme === 'gold' ? 'brown' : theme === 'blue' ? 'blue' : 'green';
  return `house-${color}-${size}`;
};

export const CITIES = ['Amman', 'Aqaba', 'Irbid', 'Zarqa', 'Dead Sea', 'Salt'];
