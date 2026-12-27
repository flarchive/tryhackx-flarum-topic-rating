export const ENABLED = 'enabled';
export const DISABLED = 'disabled';
export const GROUPS = 'groups';
export const INHERIT = 'inherit';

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

export function defaultState(key, isPrimary) {
  if (key.includes('_')) return INHERIT;

  return isPrimary(key) ? ENABLED : DISABLED;
}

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
