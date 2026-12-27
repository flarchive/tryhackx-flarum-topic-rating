import app from 'flarum/forum/app';
import Button from 'flarum/common/components/Button';
import Modal from 'flarum/common/components/Modal';
import { storedRatingCount } from '../utils/authorRating';

const t = (key, params) => app.translator.trans('tryhackx-topic-rating.forum.reset_modal.' + key, params);

export default class ResetRatingsModal extends Modal {
  oninit(vnode) {
    super.oninit(vnode);
    this.loading = false;
  }

  className() {
    return 'ResetRatingsModal Modal--small';
  }

  title() {
    return t('title');
  }

  content() {
    return (
      <div className="Modal-body">
        <div className="ResetRatingsModal-content">
          <div className="ResetRatingsModal-icon">
            <i className="fas fa-exclamation-triangle" aria-hidden="true" />
          </div>
          <p className="ResetRatingsModal-message">{t('message', { count: storedRatingCount(this.attrs.discussion) })}</p>
          <div className="ResetRatingsModal-buttons">
            <Button className="Button" onclick={() => this.hide()} disabled={this.loading}>
              {t('cancel')}
            </Button>
            <Button className="Button Button--danger" onclick={() => this.confirm()} loading={this.loading}>
              {t('confirm')}
            </Button>
          </div>
        </div>
      </div>
    );
  }

  confirm() {
    const discussion = this.attrs.discussion;

    this.loading = true;

    app
      .request({ method: 'POST', url: app.forum.attribute('apiUrl') + '/discussions/' + discussion.id() + '/reset-ratings' })
      .then(() => {
        discussion.pushData({
          attributes: { ratingCount: 0, ratingAverage: 0, lastRatedAt: null, userRating: null, authorRating: null, ratingTotalCount: 0 },
        });
        this.hide();
      })
      .catch(() => {})
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }
}
