import app from 'flarum/forum/app';
import Notification from 'flarum/forum/components/Notification';
import { formatScore } from '../utils/stars';

export default class NewRatingsNotification extends Notification {
  icon() {
    return 'fas fa-star';
  }

  href() {
    return app.route.discussion(this.attrs.notification.subject());
  }

  content() {
    const { count = 1, average = 0 } = this.attrs.notification.content() || {};

    return app.translator.trans('tryhackx-topic-rating.forum.notifications.new_ratings', { count, score: formatScore(average * 2, app.data.locale) });
  }

  excerpt() {
    return null;
  }
}
