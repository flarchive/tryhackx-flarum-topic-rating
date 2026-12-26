import app from 'flarum/admin/app';
import { extend } from 'flarum/common/extend';
import FormGroup from 'flarum/common/components/FormGroup';
import AuthorModeTags from './components/AuthorModeTags';
import GroupsField from './components/GroupsField';
import SchemaTags from './components/SchemaTags';
import SingleStarSwitch from './components/SingleStarSwitch';
import TagPermissionTree from './components/TagPermissionTree';
import { AVATAR_KEYS } from './avatars';

export { default as extend } from './extend';

app.initializers.add('tryhackx-topic-rating', () => {
  AVATAR_KEYS.forEach((key) => (app.data.settings[key] ??= 'show'));

  extend(FormGroup.prototype, 'customFieldComponents', (items) => {
    items.add('tryhackx-topic-rating.tag-permission-tree', (attrs) => <TagPermissionTree {...attrs} />);
    items.add('tryhackx-topic-rating.groups', (attrs) => <GroupsField {...attrs} />);
    items.add('tryhackx-topic-rating.author-mode-tags', (attrs) => <AuthorModeTags {...attrs} />);
    items.add('tryhackx-topic-rating.schema-tags', (attrs) => <SchemaTags {...attrs} />);
    items.add('tryhackx-topic-rating.single-star-switch', (attrs) => <SingleStarSwitch {...attrs} />);
  });
});
