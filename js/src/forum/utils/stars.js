/**
 * Five states of the stars for a value of 0 to 10 half stars.
 */
export function starStates(value10) {
  return [1, 2, 3, 4, 5].map((i) => (value10 >= i * 2 ? 'full' : value10 >= i * 2 - 1 ? 'half' : 'empty'));
}

export function averageToStars(average) {
  return Math.round((Number(average) || 0) * 2);
}

export function formatScore(value10, locale = 'en') {
  return ((Number(value10) || 0) / 2).toLocaleString(locale, { minimumFractionDigits: 1, maximumFractionDigits: 1 });
}

/**
 * Half stars under a point of the star row.
 */
export function valueAt(x, left, width) {
  return Math.max(1, Math.min(10, Math.ceil(((x - left) / width) * 10)));
}
