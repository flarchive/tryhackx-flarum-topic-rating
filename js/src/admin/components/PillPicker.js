import app from 'flarum/admin/app';
import Button from 'flarum/common/components/Button';
import Component from 'flarum/common/Component';
import classList from 'flarum/common/utils/classList';
import isDark from 'flarum/common/utils/isDark';

const t = (key) => app.translator.trans('tryhackx-topic-rating.admin.pills.' + key);

export const groupPills = () =>
  app.store
    .all('groups')
    .filter((group) => group.id() !== '2')
    .map((group) => ({ id: group.id(), name: group.namePlural() || group.nameSingular(), icon: group.icon(), color: group.color() }));

export const tagPills = (tags) => tags.map((tag) => ({ id: tag.id(), name: tag.name(), icon: tag.icon(), color: tag.color() }));

/**
 * Round buttons to pick any number of groups or tags.
 *
 * Attrs: `items`, `selected` (ids), `onchange(ids)`, `toolbar`.
 */
export default class PillPicker extends Component {
  view() {
    const { items, selected, onchange, toolbar } = this.attrs;

    return (
      <div className="PillPicker">
        {toolbar && (
          <div className="PillPicker-toolbar">
            <Button
              className="Button Button--text"
              icon="fas fa-check-double"
              disabled={selected.length === items.length}
              onclick={() => onchange(items.map(({ id }) => id))}
            >
              {t('all')}
            </Button>
            <Button className="Button Button--text" icon="fas fa-times" disabled={!selected.length} onclick={() => onchange([])}>
              {t('none')}
            </Button>
          </div>
        )}
        <div className="PillPicker-pills">
          {items.map(({ id, name, icon, color }) => {
            const picked = selected.includes(id);
            const style = color ? { borderColor: color, ...(picked ? { backgroundColor: color, color: isDark(color) ? '#fff' : '#000' } : {}) } : {};

            return (
              <button
                type="button"
                key={id}
                className={classList('PillPicker-pill', { 'is-picked': picked })}
                style={style}
                aria-pressed={picked ? 'true' : 'false'}
                onclick={() => onchange(picked ? selected.filter((other) => other !== id) : [...selected, id])}
              >
                {icon && <i className={icon} aria-hidden="true" />}
                <span>{name}</span>
                {picked && <i className="fas fa-check" aria-hidden="true" />}
              </button>
            );
          })}
        </div>
      </div>
    );
  }
}
