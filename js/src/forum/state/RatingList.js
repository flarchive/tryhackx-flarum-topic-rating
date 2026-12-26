const MOST = 50;

/**
 * Pages of ratings without gaps and repeats: a failed page is asked for again, and a refresh
 * swaps the whole visible part at once.
 */
export default class RatingList {
  constructor({ fetch, changed = () => {}, page = 10 }) {
    this.fetch = fetch;
    this.changed = changed;
    this.page = page;
    this.items = [];
    this.more = true;
    this.loading = false;
    this.failed = false;
    this.ticket = 0;
  }

  next() {
    if (this.loading || !this.more) return Promise.resolve();

    return this.run(async () => {
      const got = await this.fetch(this.items.length, this.page);
      const known = new Set(this.items.map((item) => item.id()));

      return { items: [...this.items, ...got.filter((item) => !known.has(item.id()))], more: got.length >= this.page };
    });
  }

  refresh() {
    const wanted = Math.max(this.page, this.items.length);

    return this.run(async (current) => {
      const items = [];
      let more = true;

      while (more && items.length < wanted && current()) {
        const limit = Math.min(MOST, wanted - items.length);
        const got = await this.fetch(items.length, limit);

        items.push(...got);
        more = got.length >= limit;
      }

      return { items, more };
    });
  }

  retry() {
    this.failed = false;

    return this.items.length ? this.next() : this.refresh();
  }

  async run(work) {
    const ticket = ++this.ticket;
    const current = () => ticket === this.ticket;

    this.loading = true;
    this.failed = false;
    this.changed();

    try {
      const result = await work(current);

      if (current()) Object.assign(this, result);
    } catch {
      if (current()) this.failed = true;
    }

    if (current()) {
      this.loading = false;
      this.changed();
    }
  }
}
