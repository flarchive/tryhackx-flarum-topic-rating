import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import PillPicker, { tagPills } from './PillPicker';
import { loadTags, parseIds } from '../utils/tags';

export default class AuthorModeTags extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.tags = null;

    loadTags().then((tags) => {
      this.tags = tags;
      m.redraw();
    });
  }

  view() {
    const { stream, getSetting, label, help } = this.attrs;

    if (getSetting('tryhackx-topic-rating.author_mode')() === 'default') return null;

    const selected = parseIds(stream());

    return (
      <div className="Form-group AuthorModeTags">
        <label>{label}</label>
        <div className="helpText">{help}</div>
        {this.tags ? (
          <PillPicker items={tagPills(this.tags)} selected={selected} onchange={(ids) => stream(JSON.stringify(ids))} />
        ) : (
          <LoadingIndicator display="inline" />
        )}
        <div className="helpText">
          {app.translator.trans('tryhackx-topic-rating.admin.settings.author_mode_tags_' + (selected.length ? 'some' : 'none'), {
            count: selected.length,
          })}
        </div>
      </div>
    );
  }
}
