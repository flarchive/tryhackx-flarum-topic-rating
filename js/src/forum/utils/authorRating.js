export const MODE_DEFAULT = 'default';
export const MODE_EXCLUDE = 'exclude';
export const MODE_SEPARATE = 'separate';
export const MODE_AUTHOR_ONLY = 'author_only';

const MODES = [MODE_DEFAULT, MODE_EXCLUDE, MODE_SEPARATE, MODE_AUTHOR_ONLY];

export function normalizeMode(mode) {
  return MODES.includes(mode) ? mode : MODE_DEFAULT;
}

export function authorModeOf(discussion) {
  return normalizeMode(discussion && discussion.ratingAuthorMode ? discussion.ratingAuthorMode() : null);
}

export function authorRatingOf(discussion) {
  const value = discussion && discussion.authorRating ? discussion.authorRating() : null;

  return typeof value === 'number' && value > 0 ? value : null;
}

export function showsAuthorBadge(mode, authorRating) {
  return mode === MODE_SEPARATE && authorRating !== null && authorRating > 0;
}

/**
 * Whether a new topic with these tags is a review, so its author should rate it.
 */
export function wantsAuthorRating(mode, scope, tagIds) {
  return [MODE_SEPARATE, MODE_AUTHOR_ONLY].includes(normalizeMode(mode)) && (!scope.length || tagIds.some((id) => scope.includes(String(id))));
}

/**
 * The key of the sentence shown under the mouse, below `tryhackx-topic-rating.forum.tooltip`.
 *
 * @param {{isLoggedIn: boolean, requiresActivation: boolean, canRate: boolean, displayMode: string, mode: string, viewerIsAuthor: boolean,
 *   userRating: number|null, count: number, frozen?: boolean, wait?: {until: string|null, posts: number|null}|null}} s
 */
export function tooltipKey(s) {
  const mode = normalizeMode(s.mode);
  const authorScore = mode === MODE_SEPARATE || mode === MODE_AUTHOR_ONLY;

  if (s.frozen) return 'frozen';
  if (mode === MODE_AUTHOR_ONLY && !s.viewerIsAuthor) return s.count > 0 ? 'author_only' : 'author_only_unrated';
  if (!s.isLoggedIn) return 'login_required';
  if (s.requiresActivation) return 'activation_required';
  if (mode === MODE_EXCLUDE && s.viewerIsAuthor) return 'own_topic';
  if (!s.canRate && s.wait) return s.wait.until ? 'wait_until' : 'wait_posts';
  if (!s.canRate && s.displayMode === 'readonly') return 'restricted';
  if (s.userRating) return s.viewerIsAuthor && authorScore ? 'your_rating_as_author' : 'your_rating';
  if (s.viewerIsAuthor && authorScore) return 'rate_as_author';
  if (s.count === 0) return 'rate_first';

  return 'rate_this';
}

export function hasAnyScore(count, mode, authorRating) {
  return (count || 0) > 0 || showsAuthorBadge(mode, authorRating);
}

/**
 * Every stored rating, also those left out of the score. Only moderators get the total.
 */
export function storedRatingCount(discussion) {
  const total = discussion.ratingTotalCount ? discussion.ratingTotalCount() : undefined;
  const shown = discussion.ratingCount() || 0;

  return typeof total === 'number' ? Math.max(total, shown) : shown;
}
