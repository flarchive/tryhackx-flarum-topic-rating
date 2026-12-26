export const ENABLED = 'enabled';
export const DISABLED = 'disabled';
export const GROUPS = 'groups';
export const INHERIT = 'inherit';

/**
 * The saved rules: `{ "<tag>": rule, "<primary>_<secondary>": rule }`.
 */
export function parseConfig(json) {
  try {
    const parsed = JSON.parse(json || '{}');

    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
  } catch {
    return {};
  }
}

export function keyOf(tagId, parentId = null) {
  return parentId ? parentId + '_' + tagId : String(tagId);
}

/**
 * What applies when nothing is saved: main tags can be rated, a tag under a main one follows it,
 * and a secondary tag used alone cannot be rated.
 */
export function defaultState(key, isPrimary) {
  if (key.includes('_')) return INHERIT;

  return isPrimary(key) ? ENABLED : DISABLED;
}

/**
 * Only the rules that change anything.
 */
export function cleanConfig(config, isPrimary) {
  return Object.fromEntries(
    Object.entries(config).filter(
      ([key, rule]) => rule && rule.state && rule.state !== defaultState(key, isPrimary) && (rule.state !== GROUPS || (rule.groups || []).length > 0)
    )
  );
}

export function overridesCount(config, primaryId) {
  return Object.entries(config).filter(
    ([key, rule]) =>
      key.startsWith(primaryId + '_') && rule && rule.state && rule.state !== INHERIT && (rule.state !== GROUPS || (rule.groups || []).length > 0)
  ).length;
}
