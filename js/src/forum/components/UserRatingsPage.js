import app from 'flarum/forum/app';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Placeholder from 'flarum/common/components/Placeholder';
import Select from 'flarum/common/components/Select';
import UserPage from 'flarum/forum/components/UserPage';
import humanTime from 'flarum/common/helpers/humanTime';
import StarDisplay from './StarDisplay';
import RatingList from '../state/RatingList';
import { formatScore } from '../utils/stars';

const SORTS = { '-rating,-updatedAt': 'highest', '-updatedAt,-id': 'newest', 'rating,-updatedAt': 'lowest' };
const t = (key) => app.translator.trans('tryhackx-topic-rating.forum.profile.' + key);

export default class UserRatingsPage extends UserPage {
  oninit(vnode) {
    super.oninit(vnode);
    this.sort = Object.keys(SORTS)[0];
    this.list = null;
    this.loadUser(m.route.param('username'));
  }

  show(user) {
    super.show(user);
    this.load();
  }

  load() {
    const sort = this.sort;

    this.list = new RatingList({
      page: 20,
      fetch: (offset, limit) =>
        app.store.find('discussion-ratings', { user_id: this.user.id(), sort, include: 'discussion', page: { offset, limit } }),
      changed: () => m.redraw(),
    });
    this.list.next();
  }

  content() {
    if (!this.list) return <LoadingIndicator />;

    const { items, loading, failed, more } = this.list;

    if (!items.length && !loading && !failed) return <Placeholder text={t('empty')} />;

    return (
      <div className="UserRatingsPage">
        <div className="UserRatingsPage-toolbar">
          <Select
            value={this.sort}
            options={Object.fromEntries(Object.entries(SORTS).map(([key, name]) => [key, t('sort_' + name)]))}
            onchange={(sort) => {
              this.sort = sort;
              this.load();
            }}
          />
        </div>
        <ul className="UserRatingsPage-list">
          {items
            .filter((rating) => rating.discussion())
            .map((rating) => (
              <li key={rating.id()}>
                <span className="UserRatingsPage-stars">
                  <StarDisplay value={rating.rating()} />
                  <span aria-hidden="true">{formatScore(rating.rating(), app.data.locale)}</span>
                </span>
                <span className="UserRatingsPage-topic">
                  <Link href={app.route.discussion(rating.discussion())}>{rating.discussion().title()}</Link>
                  {rating.comment() && <span className="UserRatingsPage-comment">{rating.comment()}</span>}
                </span>
                {humanTime(rating.updatedAt())}
              </li>
            ))}
        </ul>
        {loading && <LoadingIndicator />}
        {!loading && (more || failed) && (
          <Button className="Button" onclick={() => (failed ? this.list.retry() : this.list.next())}>
            {t(failed ? 'retry' : 'more')}
          </Button>
        )}
      </div>
    );
  }
}
