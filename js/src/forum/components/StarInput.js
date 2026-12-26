import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import { scoreText } from './StarDisplay';
import { averageToStars, starStates, valueAt } from '../utils/stars';

const STEPS = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 };

/**
 * Stars to rate with the mouse, a finger or the keyboard.
 *
 * Attrs: `average` (0 to 5), `own` (the viewer's rating in half stars or null), `onrate(value, pointer)` and `onwithdraw()`. Never name an attribute after a Mithril lifecycle method, it would run when the stars leave the page.
 */
export default class StarInput extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.preview = 0;
    this.pointer = null;
  }

  view() {
    const own = this.preview || this.attrs.own || 0;

    return (
      <span
        className="StarRating-stars"
        role="slider"
        tabindex="0"
        aria-label={app.translator.trans('tryhackx-topic-rating.forum.stars.rate', {}, true)}
        aria-valuemin="0"
        aria-valuemax="5"
        aria-valuenow={own / 2}
        aria-valuetext={this.text(own)}
        onpointerdown={(e) => {
          e.redraw = false;
          this.pointer = e.pointerType;
        }}
        onpointermove={(e) => {
          e.redraw = false;
          if (e.pointerType === 'mouse') this.show(this.valueOf(e));
        }}
        onpointerleave={(e) => {
          e.redraw = false;
          this.show(0);
        }}
        onblur={(e) => {
          e.redraw = false;
          this.show(0);
        }}
        onclick={(e) => {
          e.preventDefault();
          e.stopPropagation();
          this.choose(this.valueOf(e), this.pointer || 'mouse');
        }}
        onkeydown={this.onkeydown.bind(this)}
      >
        {starStates(this.shown()).map((state) => (
          <span className={'StarRating-star StarRating-star--' + state}>
            <i className="fas fa-star StarRating-starIcon" aria-hidden="true" />
          </span>
        ))}
      </span>
    );
  }

  shown() {
    return this.preview || averageToStars(this.attrs.average);
  }

  text(value) {
    return value ? scoreText(value) : app.translator.trans('tryhackx-topic-rating.forum.stars.none', {}, true);
  }

  valueOf(e) {
    const box = this.element.getBoundingClientRect();

    return valueAt(e.clientX, box.left, box.width);
  }

  choose(value, pointer) {
    this.preview = 0;
    this.attrs.onrate(value, pointer);
  }

  onkeydown(e) {
    const value = this.preview || this.attrs.own || 0;

    if (STEPS[e.key]) this.show(Math.max(1, Math.min(10, value + STEPS[e.key])));
    else if (e.key === 'Home') this.show(1);
    else if (e.key === 'End') this.show(10);
    else if ((e.key === 'Enter' || e.key === ' ') && value) this.choose(value, 'keyboard');
    else if ((e.key === 'Delete' || e.key === 'Backspace') && this.attrs.own && this.attrs.onwithdraw) this.attrs.onwithdraw();
    else if (e.key === 'Escape' && this.preview) this.show(0);
    else return;

    e.preventDefault();
    e.stopPropagation();
  }

  // Rows of the discussion list do not redraw for this, so the stars are painted by hand.
  show(value) {
    if (value === this.preview || !this.element) return;

    this.preview = value;

    const own = value || this.attrs.own || 0;
    const states = starStates(this.shown());

    [...this.element.children].forEach((star, i) => (star.className = 'StarRating-star StarRating-star--' + states[i]));
    this.element.setAttribute('aria-valuenow', own / 2);
    this.element.setAttribute('aria-valuetext', this.text(own));
  }
}
