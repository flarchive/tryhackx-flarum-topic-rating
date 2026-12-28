import app from 'flarum/forum/app';
import RatingPoller from '../utils/RatingPoller';
import { applyRatings, askRatings } from '../utils/ratingApi';

const enabled = () => app.forum.attribute('tryhackxTopicRatingRealtimeEnabled') !== false;

const ratingPolling = new RatingPoller({
  ask: (discussion, current) => askRatings(discussion).then((data) => current() && applyRatings(discussion, data)),
  interval: () => (app.forum.attribute('tryhackxTopicRatingPollInterval') || 8) * 1000,
  enabled,
});

export { enabled as pollingEnabled };

export default ratingPolling;
