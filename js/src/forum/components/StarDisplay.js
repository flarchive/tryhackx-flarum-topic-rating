import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import classList from 'flarum/common/utils/classList';
import { formatScore, starStates } from '../utils/stars';

export const scoreText = (value10) =>
  app.translator.trans('tryhackx-topic-rating.forum.stars.value', { score: formatScore(value10, app.data.locale) }, true);

export default class StarDisplay extends Component {
  view() {
    const { value, label, className } = this.attrs;

    return (
      <span className={classList('StarDisplay-container', className)} role="img" aria-label={label || scoreText(value)}>
        {starStates(value).map((state) => (
          <i className={'fas fa-star StarDisplay StarDisplay--' + state} aria-hidden="true" />
        ))}
      </span>
    );
  }
}
