import app from 'flarum/admin/app';

export const tagsEnabled = () => 'flarum-tags' in flarum.extensions;

export function sortTags(tags) {
  return [...tags].sort((a, b) => (a.position() ?? 1e9) - (b.position() ?? 1e9) || a.name().localeCompare(b.name()));
}

export function loadTags() {
  return app.tagList
    .load(['parent'])
    .then(sortTags)
    .catch(() => sortTags(app.store.all('tags')));
}

export function parseIds(json, fallback = []) {
  if (json === undefined || json === null) return fallback;

  try {
    const ids = JSON.parse(json || '[]');

    return Array.isArray(ids) ? ids.map(String) : [];
  } catch {
    return fallback;
  }
}
