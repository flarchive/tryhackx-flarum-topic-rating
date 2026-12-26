import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import PillPicker, { tagPills } from './PillPicker';
import { DISABLED, ENABLED } from '../utils/tagConfig';

const t = (key) => app.translator.trans('tryhackx-topic-rating.admin.settings.' + key);

/**
 * Which secondary tags allow rating when a topic has no main tag.
 */
export default class SecondaryTagList extends Component {
  view() {
    const { tags, config, onchange } = this.attrs;
    const enabled = tags.filter((tag) => (config[tag.id()] || {}).state === ENABLED).map((tag) => tag.id());

    return (
      <div className="TagPermissionSecondaryTree">
        <h4 className="TagPermissionSecondaryTree-title">{t('secondary_solo_title')}</h4>
        <p className="helpText">{t('secondary_solo_help')}</p>
        <PillPicker
          items={tagPills(tags)}
          selected={enabled}
          toolbar={true}
          onchange={(ids) => onchange(Object.fromEntries(tags.map((tag) => [tag.id(), { state: ids.includes(tag.id()) ? ENABLED : DISABLED }])))}
        />
      </div>
    );
  }
}
