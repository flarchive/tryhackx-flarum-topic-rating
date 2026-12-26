import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import classList from 'flarum/common/utils/classList';
import AuthorRatingBadge from './AuthorRatingBadge';
import RatingPolling from './RatingPolling';
import RatingsModal from './RatingsModal';
import StarDisplay from './StarDisplay';
import StarInput from './StarInput';
import { MODE_AUTHOR_ONLY, authorModeOf, authorRatingOf, showsAuthorBadge, tooltipKey } from '../utils/authorRating';
import { saveRating, withdrawRating } from '../utils/ratingApi';
import { averageToStars, formatScore, starStates } from '../utils/stars';

const t = (key, params, plain) => app.translator.trans('tryhackx-topic-rating.forum.' + key, params, plain);

const stop = (e) => {
  e.preventDefault();
  e.stopPropagation();
};

export function openRatings(discussion, rate = false) {
  app.modal.show(RatingsModal, { discussion, rate });
}

/**
 * The rating of a topic.
 *
 * Attrs: `discussion`, `size` (small on the list, normal, large), `variant` (full, single_filled, single_bucket), `interactive`,
 * `tooltip`, `showCount`, `showNumber`, `showOwn`, `clickToModal`, `onrated`.
 */
export default class StarRating extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.loading = false;
  }

  view() {
    const discussion = this.attrs.discussion;
    const displayMode = discussion && discussion.ratingDisplayMode();

    if (!discussion || displayMode === 'hidden') return null;
    if (displayMode === 'message' && !discussion.canRate()) return this.restricted();
    if ((this.attrs.variant || 'full') !== 'full') return this.compact();

    const { size = 'normal', tooltip, showCount, showNumber, showOwn } = this.attrs;
    const mode = authorModeOf(discussion);
    const authorRating = authorRatingOf(discussion);
    const count = discussion.ratingCount() || 0;
    const canRate = this.canRate();
    const own = discussion.userRating();

    return (
      <div
        className={classList('StarRating', 'StarRating--' + size, {
          'StarRating--loading': this.loading,
          'StarRating--interactive': canRate || this.mayLogIn(),
          'StarRating--readonly': !canRate && !this.mayLogIn(),
        })}
      >
        <div className="StarRating-main">
          <div className="StarRating-starsWrap">
            {this.stars()}
            {tooltip !== false && (
              <div className="StarRating-tooltip" aria-hidden="true">
                {this.tooltip()}
              </div>
            )}
          </div>
          {showNumber && count > 0 && this.number(count)}
        </div>
        {showCount !== false && this.count(count, mode)}
        {showsAuthorBadge(mode, authorRating) && <AuthorRatingBadge value={authorRating} size={size === 'small' ? 'small' : 'normal'} />}
        {showOwn && canRate && own ? (
          <div className="StarRating-own">
            {t('stars.own', { score: formatScore(own, app.data.locale) })}
            <Button className="Button Button--link" onclick={() => this.remove()} disabled={this.loading}>
              {t('stars.remove')}
            </Button>
          </div>
        ) : null}
      </div>
    );
  }

  canRate() {
    const discussion = this.attrs.discussion;

    return (
      this.attrs.interactive !== false &&
      !!app.session.user &&
      discussion.canRate() &&
      !discussion.ratingDisabled() &&
      discussion.ratingDisplayMode() === 'rate'
    );
  }

  mayLogIn() {
    const discussion = this.attrs.discussion;

    return this.attrs.interactive !== false && !app.session.user && !discussion.ratingFrozen() && authorModeOf(discussion) !== MODE_AUTHOR_ONLY;
  }

  stars() {
    const discussion = this.attrs.discussion;
    const average = discussion.ratingAverage() || 0;

    if (this.canRate()) {
      return <StarInput average={average} own={discussion.userRating()} onrate={this.onrate.bind(this)} onwithdraw={this.remove.bind(this)} />;
    }

    const stars = starStates(averageToStars(average)).map((state) => (
      <span className={'StarRating-star StarRating-star--' + state}>
        <i className="fas fa-star StarRating-starIcon" aria-hidden="true" />
      </span>
    ));

    return this.mayLogIn() ? (
      <button
        type="button"
        className="StarRating-stars"
        aria-label={this.description()}
        onclick={(e) => {
          stop(e);
          app.modal.show(() => import('flarum/forum/components/LogInModal'));
        }}
      >
        {stars}
      </button>
    ) : (
      <span className="StarRating-stars" role="img" aria-label={this.description()}>
        {stars}
      </span>
    );
  }

  description() {
    const discussion = this.attrs.discussion;
    const count = discussion.ratingCount() || 0;
    const score = count
      ? t('stars.average', { score: formatScore(discussion.ratingAverage() * 2, app.data.locale), count }, true)
      : t('stars.unrated', {}, true);

    return score + ' ' + this.reason();
  }

  tooltipState() {
    const discussion = this.attrs.discussion;

    return tooltipKey({
      isLoggedIn: !!app.session.user,
      requiresActivation: discussion.canRateRequiresActivation(),
      canRate: discussion.canRate(),
      displayMode: discussion.ratingDisplayMode(),
      mode: authorModeOf(discussion),
      viewerIsAuthor: discussion.ratingViewerIsAuthor(),
      userRating: discussion.userRating(),
      count: discussion.ratingCount() || 0,
      frozen: discussion.ratingFrozen(),
      wait: app.forum.attribute('tryhackxTopicRatingWait'),
    });
  }

  reason() {
    const wait = app.forum.attribute('tryhackxTopicRatingWait') || {};

    return t(
      'tooltip.' + this.tooltipState(),
      { date: wait.until ? new Date(wait.until).toLocaleDateString(app.data.locale) : '', count: wait.posts || 0 },
      true
    );
  }

  tooltip() {
    const own = this.attrs.discussion.userRating();

    if (!own || !this.tooltipState().startsWith('your_rating')) return <span>{this.reason()}</span>;

    return [<div className="StarRating-tooltipLabel">{this.reason()}</div>, <StarDisplay className="StarRating-tooltipStars" value={own} />];
  }

  number(count) {
    const discussion = this.attrs.discussion;

    return (
      <button type="button" className="StarRating-number Button--ua-reset" aria-label={t('stars.open', {}, true)} onclick={this.open.bind(this)}>
        <span className="StarRating-numberValue">{formatScore(discussion.ratingAverage() * 2, app.data.locale)}</span>
        {this.attrs.showCount === false && <span className="StarRating-numberCount">({count})</span>}
      </button>
    );
  }

  count(count, mode) {
    if (mode === MODE_AUTHOR_ONLY) {
      return (
        <span className="StarRating-count StarRating-count--author">
          <i className="fas fa-pen-nib" aria-hidden="true" /> {t('author_badge.score_label')}
        </span>
      );
    }

    const text = t('rating_count', { count });

    return count ? (
      <button type="button" className="StarRating-count Button--ua-reset" onclick={this.open.bind(this)}>
        {text}
      </button>
    ) : (
      <span className="StarRating-count StarRating-count--none">{text}</span>
    );
  }

  restricted() {
    const text = t('rating_restricted_message', {}, true);
    const small = this.attrs.size === 'small';

    return (
      <div className={classList('StarRating', 'StarRating--' + (this.attrs.size || 'normal'), 'StarRating--restricted')}>
        <span
          className="StarRating-restrictedMessage"
          title={small ? text : undefined}
          aria-label={small ? text : undefined}
          role={small ? 'img' : undefined}
        >
          <i className="fas fa-lock StarRating-restrictedIcon" aria-hidden="true" />
          {small ? null : text}
        </span>
      </div>
    );
  }

  compact() {
    const { discussion, variant, size = 'normal', clickToModal, inLink } = this.attrs;
    const average = discussion.ratingAverage() || 0;
    const rated = (discussion.ratingCount() || 0) > 0;
    const mode = authorModeOf(discussion);
    const authorRating = authorRatingOf(discussion);
    const label = this.description();

    let star = rated ? 'full' : 'empty';
    if (rated && variant === 'single_bucket') star = average < 5 / 3 ? 'empty' : average < 10 / 3 ? 'half' : 'full';

    const icon = { full: 'fas fa-star', half: 'fas fa-star-half-alt', empty: 'far fa-star' }[star];
    const className = classList('StarRating StarRating--compact', 'StarRating--' + size, 'StarRating--' + variant, {
      'StarRating--compactClickable': clickToModal,
    });
    const content = [
      <i className={'StarRating-compactStar ' + icon + ' StarRating-compactStar--' + star} aria-hidden="true" />,
      rated ? <span className="StarRating-compactValue">{formatScore(average * 2, app.data.locale)}</span> : null,
      showsAuthorBadge(mode, authorRating) ? <AuthorRatingBadge value={authorRating} size="small" /> : null,
    ];

    if (clickToModal && !inLink) {
      return (
        <button type="button" className={className + ' Button--ua-reset'} title={label} aria-label={label} onclick={this.open.bind(this)}>
          {content}
        </button>
      );
    }

    return (
      <span className={className} title={label} role="img" aria-label={label} onclick={clickToModal ? this.open.bind(this) : undefined}>
        {content}
      </span>
    );
  }

  open(e) {
    stop(e);
    openRatings(this.attrs.discussion, true);
  }

  onrate(value, pointer) {
    if (this.attrs.size === 'small' && (pointer === 'touch' || pointer === 'pen')) return openRatings(this.attrs.discussion, true);

    this.send(saveRating(this.attrs.discussion, value));
  }

  remove() {
    this.send(withdrawRating(this.attrs.discussion));
  }

  send(request) {
    this.loading = true;

    request
      .then(() => {
        RatingPolling.wake();
        if (this.attrs.onrated) this.attrs.onrated();
      })
      .catch(() => {})
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }
}
