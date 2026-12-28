const IDLE_LIMIT = 120000;
const IDLE_FACTOR = 1.5;
const JITTER = 0.2;
const MAX_BACKOFF = 8;

export default class RatingPoller {
  constructor({ ask, interval, enabled }) {
    this.ask = ask;
    this.interval = interval;
    this.enabled = enabled;
    this.run = 0;
    this.timeout = null;
    this.discussion = null;
    this.paused = false;
    this.pending = false;
    this.askedAt = 0;
    this.idleStreak = 0;
    this.errorStreak = 0;
    this.onVisible = () => {
      if (!document.hidden && Date.now() - this.askedAt >= this.interval()) this.wake(true);
    };
  }

  start(discussion) {
    this.stop();
    if (!this.enabled()) return;

    this.discussion = discussion;
    this.askedAt = Date.now();
    document.addEventListener('visibilitychange', this.onVisible);
    this.scheduleNext(this.run);
  }

  stop() {
    this.run++;
    clearTimeout(this.timeout);
    document.removeEventListener('visibilitychange', this.onVisible);
    this.timeout = null;
    this.discussion = null;
    this.paused = false;
    this.pending = false;
    this.idleStreak = 0;
    this.errorStreak = 0;
  }

  pause() {
    this.paused = true;
  }

  resume() {
    this.paused = false;
    this.wake();
  }

  wake(now = false) {
    this.idleStreak = 0;
    if (!this.discussion || this.pending) return;

    clearTimeout(this.timeout);
    if (now) this.poll(this.run);
    else this.scheduleNext(this.run);
  }

  waitMs() {
    const base = this.interval();
    if (this.errorStreak) return base * Math.min(Math.pow(2, this.errorStreak), MAX_BACKOFF);

    return Math.min(base * Math.pow(IDLE_FACTOR, this.idleStreak), Math.max(IDLE_LIMIT, base));
  }

  scheduleNext(run) {
    if (run !== this.run) return;

    this.timeout = setTimeout(() => this.poll(run), this.waitMs() * (1 - JITTER + Math.random() * 2 * JITTER));
  }

  poll(run) {
    if (run !== this.run) return;

    if (this.paused || document.hidden) {
      this.scheduleNext(run);
      return;
    }

    this.pending = true;
    this.askedAt = Date.now();

    this.ask(this.discussion, () => run === this.run)
      .then((changed) => {
        if (run !== this.run) return;
        this.errorStreak = 0;
        this.idleStreak = changed ? 0 : this.idleStreak + 1;
      })
      .catch(() => {
        if (run === this.run) this.errorStreak = Math.min(this.errorStreak + 1, MAX_BACKOFF);
      })
      .finally(() => {
        if (run !== this.run) return;
        this.pending = false;
        this.scheduleNext(run);
      });
  }
}
