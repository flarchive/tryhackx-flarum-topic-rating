import app from 'flarum/forum/app';
import Avatar from 'flarum/common/components/Avatar';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Modal from 'flarum/common/components/Modal';
import extractText from 'flarum/common/utils/extractText';
import humanTime from 'flarum/common/helpers/humanTime';
import RatingPolling, { pollingEnabled } from './RatingPolling';
import StarDisplay from './StarDisplay';
import StarRating from './StarRating';
import RatingList from '../state/RatingList';
import RatingPoller from '../utils/RatingPoller';
import { MODE_AUTHOR_ONLY, authorModeOf, authorRatingOf, showsAuthorBadge } from '../utils/authorRating';
import { applyRatings, askRatings, removeRating, saveRating } from '../utils/ratingApi';
import { averageToStars, formatScore } from '../utils/stars';

const INTERVAL = 5000;
const COMMENT_LENGTH = 200;
const t = (key, params, plain) => app.translator.trans('tryhackx-topic-rating.forum.' + key, params, plain);

export default class RatingsModal extends Modal {
  oninit(vnode) {
    super.oninit(vnode);

    this.discussion = this.attrs.discussion;
    this.details = null;
    this.since = null;
    this.comment = null;
    this.saving = false;
    this.list = new RatingList({
      fetch: (offset, limit) => app.store.find('discussion-ratings', { discussion_id: this.discussion.id(), page: { offset, limit } }),
      changed: () => m.redraw(),
    });
    this.poller = new RatingPoller({ ask: (discussion, current) => this.ask(current), interval: () => INTERVAL, enabled: pollingEnabled });

    RatingPolling.pause();
    this.list.refresh();
    this.ask().catch(() => {});
    this.poller.start(this.discussion);
  }

  onremove(vnode) {
    super.onremove(vnode);
    this.poller.stop();
    RatingPolling.resume();
  }

  className() {
    return 'RatingsModal Modal--small';
  }

  title() {
    return authorModeOf(this.discussion) === MODE_AUTHOR_ONLY
      ? t('author_badge.score_label')
      : t('ratings_modal.title', { count: this.discussion.ratingCount() || 0 });
  }

  async ask(current = () => true) {
    const data = await askRatings(this.discussion, { details: 1, ...(this.since ? { since: this.since } : {}) });

    if (!current()) return false;

    const changed = applyRatings(this.discussion, data) || !!data.hasNewRatings;

    this.details = data;
    this.since = data.serverTime;
    if (changed) this.list.refresh();
    m.redraw();

    return changed;
  }

  refresh() {
    this.list.refresh();
    this.ask().catch(() => {});
  }

  content() {
    return (
      <div className="Modal-body">
        {this.summary()}
        {this.rateControl()}
        {this.authorRating()}
        {this.details && !this.details.seesRaters ? <p className="RatingsModal-hidden helpText">{t('ratings_modal.names_hidden')}</p> : this.people()}
      </div>
    );
  }

  summary() {
    const count = this.discussion.ratingCount() || 0;
    const spread = this.details && this.details.spread;

    if (!count) return null;

    return (
      <div className="RatingsModal-summary">
        <div className="RatingsModal-score">
          <span className="RatingsModal-average">{formatScore(this.discussion.ratingAverage() * 2, app.data.locale)}</span>
          <StarDisplay value={averageToStars(this.discussion.ratingAverage())} />
        </div>
        {spread && (
          <ul className="RatingsModal-spread">
            {[5, 4, 3, 2, 1].map((stars) => (
              <li aria-label={t('ratings_modal.spread', { stars, count: spread[stars] }, true)}>
                <span aria-hidden="true">{stars}</span>
                <i className="fas fa-star" aria-hidden="true" />
                <span className="RatingsModal-bar" aria-hidden="true">
                  <span style={{ width: (100 * spread[stars]) / count + '%' }} />
                </span>
                <span aria-hidden="true">{spread[stars]}</span>
              </li>
            ))}
          </ul>
        )}
      </div>
    );
  }

  rateControl() {
    const discussion = this.discussion;

    if (!this.attrs.rate && app.forum.attribute('tryhackxTopicRatingSingleModalRate') !== true) return null;
    if (discussion.ratingDisplayMode() !== 'rate' || !discussion.canRate()) return null;

    return (
      <div className="RatingsModal-rate">
        <StarRating discussion={discussion} size="large" tooltip={false} showCount={false} showOwn={true} onrated={() => this.refresh()} />
        {discussion.userRating() && this.details && this.details.mayComment ? this.commentForm() : null}
      </div>
    );
  }

  commentForm() {
    const saved = this.details.userComment || '';
    const text = this.comment === null ? saved : this.comment;

    return (
      <form
        className="RatingsModal-commentForm"
        onsubmit={(e) => {
          e.preventDefault();
          this.saving = true;
          saveRating(this.discussion, this.discussion.userRating(), text)
            .then(() => {
              this.comment = null;
              this.refresh();
            })
            .catch(() => {})
            .finally(() => {
              this.saving = false;
              m.redraw();
            });
        }}
      >
        <textarea
          className="FormControl"
          rows="2"
          maxlength={COMMENT_LENGTH}
          placeholder={t('comment.placeholder', {}, true)}
          aria-label={t('comment.placeholder', {}, true)}
          value={text}
          oninput={(e) => (this.comment = e.target.value)}
        />
        <div className="RatingsModal-commentActions">
          <span className="helpText">{text.length + ' / ' + COMMENT_LENGTH}</span>
          <Button className="Button Button--primary" type="submit" loading={this.saving} disabled={text.trim() === saved}>
            {t('comment.save')}
          </Button>
        </div>
      </form>
    );
  }

  authorRating() {
    const value = authorRatingOf(this.discussion);

    if (!showsAuthorBadge(authorModeOf(this.discussion), value)) return null;

    return <div className="RatingsModal-author">{this.person(this.discussion.user(), value, t('author_badge.score_label'))}</div>;
  }

  people() {
    const { items, loading, failed, more } = this.list;

    return (
      <div className="RatingsModal-list" onscroll={this.onscroll.bind(this)}>
        {items.map((rating) => (
          <div className="RatingsModal-item" key={rating.id()}>
            {this.person(rating.user(), rating.rating(), this.isAuthor(rating.user()) ? t('ratings_modal.author_tag') : null, rating)}
          </div>
        ))}
        {[
          loading && !items.length ? <LoadingIndicator key="loading" /> : null,
          failed ? (
            <div key="failed" className="RatingsModal-empty">
              <p>{t('ratings_modal.failed')}</p>
              <Button className="Button" onclick={() => this.list.retry()}>
                {t('ratings_modal.retry')}
              </Button>
            </div>
          ) : null,
          !loading && !failed && !items.length && !more ? (
            <div key="empty" className="RatingsModal-empty">
              {t('ratings_modal.empty')}
            </div>
          ) : null,
        ].filter(Boolean)}
      </div>
    );
  }

  onscroll(e) {
    const el = e.currentTarget;

    e.redraw = false;
    if (!this.list.failed && el.scrollTop + el.clientHeight >= el.scrollHeight - 50) this.list.next();
  }

  isAuthor(user) {
    return !!user && !!this.discussion.user() && user.id() === this.discussion.user().id();
  }

  person(user, value, tag, rating = null) {
    const name = user ? user.displayName() : t('ratings_modal.deleted_user');
    const changed = rating && rating.updatedAt() - rating.createdAt() > 1000;

    return [
      <div className="RatingsModal-item-avatar">
        {user ? (
          <Link href={app.route.user(user)} tabindex="-1" aria-hidden="true">
            <Avatar user={user} />
          </Link>
        ) : (
          <span className="Avatar RatingsModal-avatarUnknown">?</span>
        )}
      </div>,
      <div className="RatingsModal-item-info">
        <div className="RatingsModal-item-top">
          <span className="RatingsModal-item-name">
            {user ? (
              <Link href={app.route.user(user)} className="RatingsModal-item-username">
                {name}
              </Link>
            ) : (
              <span className="RatingsModal-item-username">{name}</span>
            )}
            {tag && <span className="RatingsModal-authorTag">{tag}</span>}
          </span>
          {rating && (
            <span className="RatingsModal-item-date">
              {changed && <span className="RatingsModal-item-date-prefix">{t('ratings_modal.updated_prefix')} </span>}
              {humanTime(rating.updatedAt())}
            </span>
          )}
        </div>
        <div className="RatingsModal-item-stars">
          <StarDisplay value={value} />
          <span className="RatingsModal-item-value" aria-hidden="true">
            {formatScore(value, app.data.locale)}
          </span>
        </div>
        {rating && rating.comment() && <p className="RatingsModal-comment">{rating.comment()}</p>}
      </div>,
      rating && this.discussion.canRemoveRatings() ? this.removal(rating, extractText(name)) : null,
    ];
  }

  removal(rating, name) {
    const button = (icon, key, part) => {
      const label = t('ratings_modal.' + key, { name }, true);

      return (
        <Button
          className="Button Button--icon Button--flat"
          icon={icon}
          title={label}
          aria-label={label}
          loading={rating.removing === key}
          onclick={() => this.remove(rating, key, part, name)}
        />
      );
    };

    return (
      <div className="RatingsModal-removal">
        {rating.comment() && button('fas fa-comment-slash', 'remove_comment', '/comment')}
        {button('fas fa-trash-alt', 'remove', '')}
      </div>
    );
  }

  remove(rating, key, part, name) {
    if (!confirm(t('ratings_modal.confirm_' + key, { name }, true))) return;

    rating.removing = key;
    removeRating(this.discussion, rating, part)
      .then(() => this.refresh())
      .catch(() => {})
      .finally(() => {
        rating.removing = null;
        m.redraw();
      });
  }
}
