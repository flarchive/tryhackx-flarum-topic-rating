import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Button from 'flarum/common/components/Button';
import LinkButton from 'flarum/common/components/LinkButton';
import Switch from 'flarum/common/components/Switch';
import CommentPost from 'flarum/forum/components/CommentPost';
import DiscussionControls from 'flarum/forum/utils/DiscussionControls';
import DiscussionHero from 'flarum/forum/components/DiscussionHero';
import DiscussionListItem from 'flarum/forum/components/DiscussionListItem';
import DiscussionPage from 'flarum/forum/components/DiscussionPage';
import UserPage from 'flarum/forum/components/UserPage';
import LastRatedInfo from './components/LastRatedInfo';
import RatingPolling from './components/RatingPolling';
import ResetRatingsModal from './components/ResetRatingsModal';
import StarInput from './components/StarInput';
import StarRating from './components/StarRating';
import installDiscussionListLayout, { ownRow, phone } from './discussionListLayout';
import { authorModeOf, authorRatingOf, hasAnyScore, storedRatingCount, wantsAuthorRating } from './utils/authorRating';

export { default as extend } from './extend';

const setting = (name) => app.forum.attribute('tryhackxTopicRating' + name);
const t = (key, params, plain) => app.translator.trans('tryhackx-topic-rating.forum.' + key, params, plain);

const ratingVisible = (discussion) => !!discussion && !discussion.ratingDisabled() && discussion.ratingDisplayMode() !== 'hidden';

const STATES = {
  open: { icon: 'fas fa-star', attributes: { ratingDisabled: false, ratingFrozen: false } },
  frozen: { icon: 'fas fa-snowflake', attributes: { ratingDisabled: false, ratingFrozen: true } },
  hidden: { icon: 'fas fa-eye-slash', attributes: { ratingDisabled: true, ratingFrozen: false } },
};

function setState(discussion, state) {
  app
    .request({
      method: 'POST',
      url: app.forum.attribute('apiUrl') + '/discussions/' + discussion.id() + '/toggle-rating',
      body: { state },
    })
    .then((attributes) => {
      discussion.pushData({ attributes });
      m.redraw();
    })
    .catch(() => {});
}

app.initializers.add('tryhackx-topic-rating', () => {
  installDiscussionListLayout();

  extend(DiscussionHero.prototype, 'items', function (items) {
    const discussion = this.attrs.discussion;

    if (ratingVisible(discussion)) items.add('rating', <StarRating discussion={discussion} showNumber={true} showOwn={true} />, -5);
  });

  extend(DiscussionListItem.prototype, 'infoItems', function (items) {
    const discussion = this.attrs.discussion;

    if (setting('ShowOnList') === false || !ratingVisible(discussion)) return;

    const count = discussion.ratingCount() || 0;

    if (!ownRow(this)) {
      if (count) items.add('rating', <StarRating discussion={discussion} variant="single_filled" size="small" />, 15);

      return;
    }

    const device = phone() ? 'Mobile' : 'Desktop';
    const style = setting('ListStyle' + device) || 'full_meta';
    const variant = style.replace(/_(meta|title)$/, '');
    const inLink = style.endsWith('_title');
    const full = variant === 'full';
    const clickToModal = !full && setting('SingleClickable') !== false;
    const rated = hasAnyScore(count, authorModeOf(discussion), authorRatingOf(discussion));

    if (!rated && discussion.ratingDisplayMode() !== 'rate' && setting('HideEmptyForNonVoters') === true) return;
    if (!rated && !full && !clickToModal) return;

    items.add(
      'rating',
      <StarRating
        discussion={discussion}
        size="small"
        variant={variant}
        interactive={full && !inLink && setting('RateOnList') !== false}
        tooltip={full && !inLink}
        showCount={false}
        showNumber={full && !inLink && setting('ShowNumber' + device) === true}
        clickToModal={clickToModal}
        inLink={inLink}
      />,
      15
    );
  });

  extend(DiscussionPage.prototype, 'show', function (_, discussion) {
    if (ratingVisible(discussion)) RatingPolling.start(discussion);
  });

  extend(DiscussionPage.prototype, 'onremove', () => RatingPolling.stop());

  extend(CommentPost.prototype, 'oninit', function () {
    this.subtree.check(() => {
      const discussion = this.attrs.post.number() === 1 && this.attrs.post.discussion();

      return discussion ? ratingVisible(discussion) + '|' + discussion.attribute('lastRatedAt') : null;
    });
  });

  extend(CommentPost.prototype, 'headerItems', function (items) {
    const discussion = this.attrs.post.number() === 1 && this.attrs.post.discussion();

    if (ratingVisible(discussion) && discussion.lastRatedAt()) items.add('lastRated', <LastRatedInfo discussion={discussion} />, -10);
  });

  extend(DiscussionControls, 'moderationControls', (items, discussion) => {
    if (setting('Enabled') === false) return;
    if (discussion.ratingDisplayMode() === 'hidden' && !discussion.ratingDisabled() && setting('ShowModerationControls') !== true) return;

    if (discussion.canToggleRating()) {
      const now = discussion.ratingDisabled() ? 'hidden' : discussion.ratingFrozen() ? 'frozen' : 'open';

      Object.keys(STATES)
        .filter((state) => state !== now)
        .forEach((state) =>
          items.add(
            'rating-' + state,
            <Button icon={STATES[state].icon} onclick={() => setState(discussion, state)}>
              {t('controls.' + state)}
            </Button>
          )
        );
    }

    if (discussion.canResetRatings() && storedRatingCount(discussion) > 0) {
      items.add(
        'resetRatings',
        <Button icon="fas fa-eraser" onclick={() => app.modal.show(ResetRatingsModal, { discussion })}>
          {t('controls.reset_ratings')}
        </Button>
      );
    }
  });

  extend(UserPage.prototype, 'navItems', function (items) {
    const count = this.user.attribute('topicRatingsCount');

    if (typeof count !== 'number') return;

    items.add(
      'topicRatings',
      <LinkButton href={app.route('user.ratings', { username: this.user.slug() })} name="topicRatings" icon="fas fa-star">
        {t('profile.link')} <span className="Button-badge">{count}</span>
      </LinkButton>,
      75
    );
  });

  extend('flarum/forum/components/SettingsPage', 'privacyItems', function (items) {
    if (setting('Enabled') === false) return;

    items.add(
      'topicRatings',
      <Switch
        state={!!this.user.preferences().tryhackxShowRatings}
        loading={this.topicRatingsLoading}
        onchange={(value) => {
          this.topicRatingsLoading = true;
          this.user.savePreferences({ tryhackxShowRatings: value }).finally(() => {
            this.topicRatingsLoading = false;
            m.redraw();
          });
        }}
      >
        {t('profile.show_label')}
      </Switch>
    );
  });

  extend('flarum/forum/components/NotificationGrid', 'notificationTypes', (items) => {
    items.add('tryhackxNewRatings', { name: 'tryhackxNewRatings', icon: 'fas fa-star', label: t('notifications.setting') });
  });

  const review = (composer) =>
    wantsAuthorRating(
      setting('AuthorMode'),
      setting('AuthorModeTags') || [],
      (composer.composer.fields.tags || []).map((tag) => tag.id())
    );

  extend('flarum/forum/components/DiscussionComposer', 'headerItems', function (items) {
    if (setting('Enabled') === false || !review(this)) return;

    const fields = this.composer.fields;

    items.add(
      'initialRating',
      <div className="ComposerRating StarRating StarRating--interactive StarRating--composer">
        <span>{t('composer.label')}</span>
        <StarInput
          average={(fields.initialRating || 0) / 2}
          own={fields.initialRating || null}
          onrate={(value) => (fields.initialRating = value)}
          onwithdraw={() => (fields.initialRating = null)}
        />
      </div>,
      -10
    );
  });

  extend('flarum/forum/components/DiscussionComposer', 'data', function (data) {
    if (this.composer.fields.initialRating && review(this)) data.initialRating = this.composer.fields.initialRating;
  });
});
