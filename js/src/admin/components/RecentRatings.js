import app from 'flarum/admin/app';
import Button from 'flarum/common/components/Button';
import Component from 'flarum/common/Component';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import humanTime from 'flarum/common/helpers/humanTime';

const t = (key, params, plain) => app.translator.trans('tryhackx-topic-rating.admin.recent.' + key, params, plain);
const url = (path) => app.forum.attribute('apiUrl') + '/discussion-ratings' + path;
const stars = (value) => (value / 2).toLocaleString(app.data.locale, { minimumFractionDigits: 1, maximumFractionDigits: 1 });

export default class RecentRatings extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.user = null;
    this.reload();
  }

  reload() {
    this.rows = [];
    this.removals = [];
    this.more = false;
    this.load();
  }

  load() {
    this.loading = true;
    this.failed = false;

    app
      .request({
        method: 'GET',
        url: url('/recent'),
        params: { offset: this.rows.length, ...(this.user ? { user: this.user.id } : {}) },
        errorHandler: () => {},
      })
      .then(({ data, more, removals }) => {
        this.rows.push(...data);
        this.more = more;
        if (removals.length) this.removals = removals;
      })
      .catch(() => (this.failed = true))
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  remove(path, question) {
    if (!confirm(question)) return;

    app
      .request({ method: 'DELETE', url: url(path) })
      .then((answer) => {
        if (answer?.left) app.alerts.show({ type: 'success' }, t('removing_rest', { count: answer.left }));
        this.user = null;
        this.reload();
      })
      .catch(() => {});
  }

  view() {
    return (
      <div className="Form-group RecentRatings">
        <div className="helpText">{t('help')}</div>
        {this.user && (
          <div className="RecentRatings-filter">
            {t('of_user', { name: this.user.name })}
            <Button
              className="Button"
              icon="fas fa-times"
              onclick={() => {
                this.user = null;
                this.reload();
              }}
            >
              {t('show_all')}
            </Button>
          </div>
        )}
        {this.rows.length > 0 && (
          <table className="RecentRatings-table">
            <thead>
              <tr>
                {['person', 'topic', 'rating', 'when'].map((key) => (
                  <th>{t(key)}</th>
                ))}
                <th aria-label={t('remove', {}, true)} />
              </tr>
            </thead>
            <tbody>{this.rows.map((row) => this.row(row))}</tbody>
          </table>
        )}
        {this.loading && <LoadingIndicator display="inline" />}
        {this.failed && <p className="RecentRatings-error">{t('failed')}</p>}
        {!this.loading && !this.failed && !this.rows.length && <p>{t('empty')}</p>}
        {!this.loading && (this.more || this.failed) && (
          <Button className="Button" onclick={() => this.load()}>
            {t('more')}
          </Button>
        )}
        {this.removals.length > 0 && this.history()}
      </div>
    );
  }

  row(row) {
    const name = row.user.name || t('deleted_user', {}, true);

    return (
      <tr key={row.id}>
        <td data-label={t('person', {}, true)}>
          <button
            type="button"
            className="Button--ua-reset RecentRatings-person"
            onclick={() => row.user.id && ((this.user = row.user), this.reload())}
          >
            {name} <span className="RecentRatings-total">({row.userTotal})</span>
          </button>
        </td>
        <td data-label={t('topic', {}, true)}>
          <span>
            {row.topic.url ? (
              <a href={row.topic.url} target="_blank" rel="noopener">
                {row.topic.title}
              </a>
            ) : (
              '–'
            )}
            {row.comment && <span className="RecentRatings-comment">{row.comment}</span>}
          </span>
        </td>
        <td data-label={t('rating', {}, true)}>
          <span>
            <i className="fas fa-star" aria-hidden="true" /> {stars(row.rating)}
          </span>
        </td>
        <td data-label={t('when', {}, true)}>{humanTime(row.updatedAt)}</td>
        <td className="RecentRatings-actions">
          <Button className="Button" icon="fas fa-trash-alt" onclick={() => this.remove('/' + row.id, t('confirm_one', { name }, true))}>
            {t('remove')}
          </Button>
          {row.user.id && row.userTotal > 1 && (
            <Button
              className="Button"
              icon="fas fa-user-slash"
              onclick={() => this.remove('/of-user/' + row.user.id, t('confirm_all', { name, count: row.userTotal }, true))}
            >
              {t('remove_all', { count: row.userTotal })}
            </Button>
          )}
        </td>
      </tr>
    );
  }

  history() {
    return (
      <div className="RecentRatings-history">
        <h4>{t('history')}</h4>
        <ul>
          {this.removals.map((entry) => (
            <li key={entry.id}>
              {t(entry.user ? 'history_user' : 'history_topic', {
                actor: entry.actor.name || t('deleted_user', {}, true),
                name: entry.user ? entry.user.name || t('deleted_user', {}, true) : '',
                topic: (entry.topic && entry.topic.title) || '–',
                count: entry.amount,
              })}{' '}
              {humanTime(entry.createdAt)}
            </li>
          ))}
        </ul>
      </div>
    );
  }
}
