import app from 'flarum/admin/app';
import Button from 'flarum/common/components/Button';
import Component from 'flarum/common/Component';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import SecondaryTagList from './SecondaryTagList';
import TagPermissionRow from './TagPermissionRow';
import { cleanConfig, parseConfig } from '../utils/tagConfig';
import { loadTags } from '../utils/tags';

const t = (key) => app.translator.trans('tryhackx-topic-rating.admin.settings.' + key);

export default class TagPermissionTree extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.tags = null;
    this.expanded = {};

    loadTags().then((tags) => {
      this.tags = tags;
      m.redraw();
    });
  }

  save(changes) {
    const primary = new Set(this.tags.filter((tag) => tag.isPrimary()).map((tag) => tag.id()));

    this.attrs.stream(JSON.stringify(cleanConfig({ ...this.shown(), ...changes }, (id) => primary.has(id))));
    this.groups = Object.fromEntries(
      Object.entries({ ...this.groups, ...changes }).filter(([, rule]) => rule.state === 'groups' && !rule.groups.length)
    );
  }

  // "Chosen groups" without any group yet changes nothing, so it is only kept on the screen.
  shown() {
    return { ...parseConfig(this.attrs.stream()), ...this.groups };
  }

  view() {
    const { label, help } = this.attrs;

    if (!this.tags) return <LoadingIndicator display="inline" />;

    const main = this.tags.filter((tag) => tag.isPrimary());
    const secondary = this.tags.filter((tag) => !tag.isPrimary());
    const config = this.shown();

    return (
      <div className="Form-group TagPermissionTree">
        <label>{label}</label>
        <div className="helpText">{help}</div>
        {main.length > 0 && secondary.length > 0 && (
          <div className="PillPicker-toolbar">
            <Button
              className="Button Button--text"
              icon="fas fa-chevron-down"
              onclick={() => (this.expanded = Object.fromEntries(main.map((tag) => [tag.id(), true])))}
            >
              {t('tag_expand_all')}
            </Button>
            <Button className="Button Button--text" icon="fas fa-chevron-up" onclick={() => (this.expanded = {})}>
              {t('tag_collapse_all')}
            </Button>
          </div>
        )}
        <div className="TagPermissionTree-list">
          {main.length ? (
            main.map((tag) => (
              <TagPermissionRow
                key={tag.id()}
                item={tag}
                secondary={secondary}
                config={config}
                expanded={this.expanded}
                ontoggle={(id) => (this.expanded[id] = !this.expanded[id])}
                onchange={(key, rule) => this.save({ [key]: rule })}
              />
            ))
          ) : (
            <p className="helpText">{t('tags_empty')}</p>
          )}
        </div>
        {secondary.length > 0 && <SecondaryTagList tags={secondary} config={config} onchange={(changes) => this.save(changes)} />}
      </div>
    );
  }
}
