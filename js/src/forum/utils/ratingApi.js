import app from 'flarum/forum/app';

const KEYS = [
  'ratingAverage',
  'ratingCount',
  'lastRatedAt',
  'ratingDisabled',
  'ratingFrozen',
  'ratingAuthorMode',
  'authorRating',
  'ratingTotalCount',
  'userRating',
];

const url = (path = '') => app.forum.attribute('apiUrl') + '/discussion-ratings' + path;

/**
 * Puts the answer of the server into the topic. Returns whether anything changed.
 */
export function applyRatings(discussion, data) {
  const attributes = Object.fromEntries(KEYS.filter((key) => data[key] !== undefined).map((key) => [key, data[key]]));
  const changed = Object.keys(attributes).some((key) => key !== 'lastRatedAt' && attributes[key] !== discussion.attribute(key));

  if (changed) {
    discussion.pushData({ attributes });
    m.redraw();
  }

  return changed;
}

export function askRatings(discussion, params = {}) {
  return app.request({
    method: 'GET',
    url: url('/poll'),
    params: { discussion_id: discussion.id(), ...params },
    errorHandler: (e) => {
      if (e && e.status >= 500) console.warn('[topic-rating] ratings could not be refreshed (status ' + e.status + ')');
    },
  });
}

function refresh(discussion) {
  return askRatings(discussion)
    .then((data) => applyRatings(discussion, data))
    .catch(() => {});
}

export function saveRating(discussion, rating, comment) {
  const attributes = { discussionId: discussion.id(), rating, ...(comment === undefined ? {} : { comment }) };

  return app.request({ method: 'POST', url: url(), body: { data: { attributes } } }).then(() => refresh(discussion));
}

export function withdrawRating(discussion) {
  return app
    .request({ method: 'DELETE', url: url(), body: { data: { attributes: { discussionId: discussion.id() } } } })
    .then(() => refresh(discussion));
}

export function removeRating(discussion, rating, part = '') {
  return app.request({ method: 'DELETE', url: url('/' + rating.id() + part) }).then(() => refresh(discussion));
}
