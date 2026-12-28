import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import humanTime from 'flarum/common/helpers/humanTime';

export default class LastRatedInfo extends Component {
  view() {
    const lastRatedAt = this.attrs.discussion && this.attrs.discussion.lastRatedAt();

    if (!lastRatedAt) return null;

    return (
      <span className="LastRatedInfo">
        <span className="LastRatedInfo-label">{app.translator.trans('tryhackx-topic-rating.forum.last_rated')}</span> {humanTime(lastRatedAt)}
      </span>
    );
  }
}
