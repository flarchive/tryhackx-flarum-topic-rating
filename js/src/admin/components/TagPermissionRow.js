import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Select from 'flarum/common/components/Select';
import classList from 'flarum/common/utils/classList';
import PillPicker, { groupPills } from './PillPicker';
import { DISABLED, ENABLED, GROUPS, INHERIT, keyOf, overridesCount } from '../utils/tagConfig';

const t = (key, params) => app.translator.trans('tryhackx-topic-rating.admin.settings.' + key, params, true);

/**
 * One tag with its rule, and the secondary tags below it when it is a main tag.
 *
 * Attrs: `item`, `parent`, `secondary`, `config`, `expanded`, `ontoggle(id)`, `onchange(key, rule)`.
 */
export default class TagPermissionRow extends Component {
  view() {
    const { item: tag, parent = null, secondary = [], config, expanded, ontoggle, onchange } = this.attrs;
    const key = keyOf(tag.id(), parent && parent.id());
    const rule = config[key] && config[key].state ? config[key] : { state: parent ? INHERIT : ENABLED };
    const above = parent ? (config[parent.id()] || {}).state || ENABLED : null;
    const open = !parent && secondary.length > 0 && !!expanded[tag.id()];
    const overrides = parent ? 0 : overridesCount(config, tag.id());
    const states = parent ? [INHERIT, ENABLED, DISABLED, GROUPS] : [ENABLED, DISABLED, GROUPS];

    return (
      <div
        className={classList(
          'TagPermissionTree-row',
          'TagPermissionTree-row--' + (parent ? 'child' : 'root'),
          'TagPermissionTree-row--state-' + (rule.state === INHERIT ? 'inherit-' + above : rule.state)
        )}
      >
        <div className="TagPermissionTree-rowMain">
          {!parent && secondary.length > 0 ? (
            <button
              type="button"
              className="TagPermissionTree-label Button--ua-reset"
              aria-expanded={open ? 'true' : 'false'}
              onclick={() => ontoggle(tag.id())}
            >
              <i className={'TagPermissionTree-toggle fas fa-caret-' + (open ? 'down' : 'right')} aria-hidden="true" />
              {this.name(tag)}
              {overrides > 0 && (
                <span className="TagPermissionTree-overridesBadge" title={t('tag_overrides_count', { count: overrides })}>
                  <i className="fas fa-pen" aria-hidden="true" /> {overrides}
                </span>
              )}
            </button>
          ) : (
            <span className="TagPermissionTree-label">{this.name(tag)}</span>
          )}
          <span className="TagPermissionTree-stateWrap">
            <Select
              value={rule.state}
              options={Object.fromEntries(states.map((state) => [state, t('tag_state_' + state)]))}
              onchange={(state) => onchange(key, state === GROUPS ? { state, groups: rule.groups || [] } : { state })}
            />
          </span>
        </div>
        {rule.state === GROUPS && (
          <div className="TagPermissionTree-groups">
            <PillPicker
              items={groupPills()}
              selected={(rule.groups || []).map(String)}
              onchange={(groups) => onchange(key, { state: GROUPS, groups })}
            />
          </div>
        )}
        {open && (
          <div className="TagPermissionTree-children">
            {secondary.map((child) => (
              <TagPermissionRow key={child.id()} item={child} parent={tag} config={config} onchange={onchange} />
            ))}
          </div>
        )}
      </div>
    );
  }

  name(tag) {
    return [
      tag.color() ? <span className="TagPermissionTree-swatch" style={{ backgroundColor: tag.color() }} /> : null,
      tag.icon() ? <i className={tag.icon() + ' TagPermissionTree-icon'} aria-hidden="true" /> : null,
      <span className="TagPermissionTree-name">{tag.name()}</span>,
    ];
  }
}
