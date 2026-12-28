import Extend from 'flarum/common/extenders';
import Discussion from 'flarum/common/models/Discussion';
import Model from 'flarum/common/Model';
import NewRatingsNotification from './components/NewRatingsNotification';
import UserRatingsPage from './components/UserRatingsPage';
import Rating from '../common/models/Rating';

export default [
  new Extend.Store().add('discussion-ratings', Rating),

  new Extend.Routes().add('user.ratings', '/u/:username/ratings', UserRatingsPage),

  new Extend.Notification().add('tryhackxNewRatings', NewRatingsNotification),

  new Extend.Model(Discussion)
    .attribute('ratingCount')
    .attribute('ratingAverage')
    .attribute('lastRatedAt', Model.transformDate)
    .attribute('ratingDisabled')
    .attribute('ratingFrozen')
    .attribute('canRate')
    .attribute('canRateRequiresActivation')
    .attribute('ratingDisplayMode')
    .attribute('canToggleRating')
    .attribute('canResetRatings')
    .attribute('canRemoveRatings')
    .attribute('userRating')
    .attribute('ratingAuthorMode')
    .attribute('authorRating')
    .attribute('ratingViewerIsAuthor')
    .attribute('ratingTotalCount'),
];
