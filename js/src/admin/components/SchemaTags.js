import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Select from 'flarum/common/components/Select';
import PillPicker, { tagPills } from './PillPicker';
import { parseConfig } from '../utils/tagConfig';
import { loadTags } from '../utils/tags';

const TYPES = ['Movie', 'TVSeries', 'VideoGame', 'SoftwareApplication', 'Book', 'MusicAlbum', 'Product'];

export default class SchemaTags extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.tags = null;

    loadTags().then((tags) => {
      this.tags = tags;
      m.redraw();
    });
  }

  view() {
    const { stream, label, help } = this.attrs;
    const chosen = parseConfig(stream());
    const types = Object.fromEntries(TYPES.map((type) => [type, app.translator.trans('tryhackx-topic-rating.admin.schema.' + type)]));

    return (
      <div className="Form-group SchemaTags">
        <label>{label}</label>
        <div className="helpText">{help}</div>
        {!this.tags ? (
          <LoadingIndicator display="inline" />
        ) : (
          [
            <PillPicker
              items={tagPills(this.tags)}
              selected={Object.keys(chosen)}
              onchange={(ids) => stream(JSON.stringify(Object.fromEntries(ids.map((id) => [id, chosen[id] || TYPES[0]]))))}
            />,
            this.tags
              .filter((tag) => chosen[tag.id()])
              .map((tag) => (
                <div className="SchemaTags-row">
                  <span>{tag.name()}</span>
                  <Select value={chosen[tag.id()]} options={types} onchange={(type) => stream(JSON.stringify({ ...chosen, [tag.id()]: type }))} />
                </div>
              )),
          ]
        )}
      </div>
    );
  }
}
