import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import LinkButton from 'flarum/common/components/LinkButton';
import RecentRatings from './components/RecentRatings';
import { avatarNotice, avatarSetting } from './avatars';
import { tagsEnabled } from './utils/tags';

const PREFIX = 'tryhackx-topic-rating.';
const README = 'https://github.com/TryHackX/flarum-topic-rating#support-the-project';
const STYLES = ['full_meta', 'single_filled_meta', 'single_bucket_meta', 'full_title', 'single_filled_title', 'single_bucket_title'];

const t = (key) => app.translator.trans(PREFIX + 'admin.' + key);
const tab = (id, icon) => () => ({ id, icon, label: t('tabs.' + id) });
const section = (id, parent) => () => ({ id, tab: parent, label: t('sections.' + id) });
const options = (name, values) => Object.fromEntries(values.map((value) => [value, t(`settings.${name}_${value}`)]));

const setting =
  (name, section, build = () => ({ type: 'boolean' })) =>
  () => ({
    setting: PREFIX + name,
    section,
    label: t(`settings.${name}_label`),
    help: t(`settings.${name}_help`),
    ...build(),
  });

const number = (min, max) => () => ({ type: 'number', min, max });
const select = (name, values) => () => ({ type: 'select', options: options(name, values), default: values[0] });
const custom =
  (type, more = {}) =>
  () => ({ type: PREFIX + type, ...more });
const withTags = (build) => () => (tagsEnabled() ? build() : null);
const permission = (icon, name, permission) => () => ({ icon, permission, label: t('permissions.' + name) });

export default [
  new Extend.Admin()
    .tab(tab('look', 'fas fa-star'), 50)
    .tab(tab('who', 'fas fa-user-check'), 40)
    .tab(tab('author', 'fas fa-pen-nib'), 30)
    .tab(tab('recent', 'fas fa-clock'), 20)
    .tab(tab('avatars', 'fas fa-user-circle'), 10)

    .section(section('basic', 'look'), 50)
    .section(section('list', 'look'), 40)
    .section(section('window', 'look'), 30)
    .section(section('live', 'look'), 20)
    .section(section('search', 'look'), 10)
    .section(section('people', 'who'), 40)
    .section(section('restricted', 'who'), 30)
    .section(section('guard', 'who'), 20)
    .section(section('tags', 'who'), 10)
    .section(section('author', 'author'), 40)
    .section(section('recent', 'recent'), 40)
    .section(section('avatars', 'avatars'), 40)

    .setting(setting('enabled', 'basic'))
    .setting(setting('show_on_list', 'basic'))
    .setting(setting('rate_on_list', 'basic'))
    .setting(setting('list_style_desktop', 'list', select('list_style', STYLES)))
    .setting(setting('show_number_desktop', 'list'))
    .setting(setting('list_style_mobile', 'list', select('list_style', STYLES)))
    .setting(setting('show_number_mobile', 'list'))
    .setting(setting('hide_empty_for_nonvoters', 'list'))
    .setting(setting('comments_enabled', 'window'))
    .setting(setting('single_clickable', 'window', custom('single-star-switch')))
    .setting(setting('single_modal_rate', 'window', custom('single-star-switch', { requires: PREFIX + 'single_clickable' })))
    .setting(setting('show_moderation_controls', 'window'))
    .setting(setting('realtime_enabled', 'live'))
    .setting(setting('poll_interval', 'live', number(5, 300)))
    .setting(withTags(setting('schema_tags', 'search', custom('schema-tags'))))
    .setting(withTags(setting('schema_min', 'search', number(1, 1000))))

    .setting(setting('allow_unactivated', 'people'))
    .setting(withTags(setting('untagged_enabled', 'people')))
    .setting(setting('bypass_groups', 'people', custom('groups')))
    .setting(setting('display_when_restricted', 'restricted', select('display_when_restricted', ['readonly', 'hidden', 'message'])))
    .setting(setting('hide_disabled_ratings', 'restricted'))
    .setting(setting('freeze_locked', 'restricted'))
    .setting(setting('min_account_days', 'guard', number(0, 3650)))
    .setting(setting('min_posts', 'guard', number(0, 100000)))
    .setting(setting('rate_limit', 'guard', number(0, 1000)))
    .setting(withTags(setting('tag_config', 'tags', custom('tag-permission-tree'))))

    .setting(setting('author_mode', 'author', select('author_mode', ['default', 'exclude', 'separate', 'author_only'])))
    .customSetting(
      function () {
        return <p className="helpText">{t('settings.author_mode_hint_' + this.setting(PREFIX + 'author_mode')())}</p>;
      },
      undefined,
      'author'
    )
    .setting(withTags(setting('author_mode_tags', 'author', custom('author-mode-tags'))))

    .customSetting(() => <RecentRatings />, 100, 'recent')

    .customSetting(avatarNotice, 100, 'avatars')
    .setting(avatarSetting('desktop', 'avatars'))
    .setting(avatarSetting('mobile', 'avatars'))

    .customSetting(
      () => (
        <LinkButton className="Button TopicRating-support" icon="fas fa-heart" href={README} external={true} target="_blank">
          {t('support')}
        </LinkButton>
      ),
      -10,
      'live'
    )

    .permission(() => ({ ...permission('fas fa-users', 'view_raters', 'tryhackx-topic-rating.viewRaters')(), allowGuest: true }), 'view', 65)
    .permission(permission('fas fa-star', 'rate', 'discussion.rate'), 'reply', 65)
    .permission(permission('fas fa-star-half-alt', 'toggle', 'discussion.rate.toggle'), 'moderate', 65)
    .permission(permission('fas fa-trash-alt', 'remove', 'discussion.rate.remove'), 'moderate', 64)
    .permission(permission('fas fa-eraser', 'reset', 'discussion.rate.reset'), 'moderate', 63),
];
