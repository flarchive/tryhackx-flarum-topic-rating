import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import { formatScore } from '../utils/stars';

export default class AuthorRatingBadge extends Component {
  view() {
    const { value, size = 'normal' } = this.attrs;

    if (!value) return null;

    const score = formatScore(value, app.data.locale);

    return (
      <span
        className={'AuthorRatingBadge AuthorRatingBadge--' + size}
        title={app.translator.trans('tryhackx-topic-rating.forum.author_badge.title', { score }, true)}
      >
        <i className="fas fa-pen-nib AuthorRatingBadge-icon" aria-hidden="true" />
        {size !== 'small' && (
          <span className="AuthorRatingBadge-label">{app.translator.trans('tryhackx-topic-rating.forum.author_badge.label')}</span>
        )}
        <i className="fas fa-star AuthorRatingBadge-star" aria-hidden="true" />
        <span className="AuthorRatingBadge-value">{score}</span>
      </span>
    );
  }
}
