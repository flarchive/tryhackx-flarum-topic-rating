import { test } from 'node:test';
import assert from 'node:assert/strict';
import RatingList from '../src/forum/state/RatingList.js';

const people = (from, to) => Array.from({ length: to - from + 1 }, (_, i) => ({ id: () => String(from + i) }));
const ids = (list) => list.items.map((item) => Number(item.id()));

function server(count) {
  const state = { rows: people(1, count), fail: false, asked: [] };
  const list = new RatingList({
    fetch: async (offset, limit) => {
      state.asked.push([offset, limit]);
      if (state.fail) throw new Error('offline');

      return state.rows.slice(offset, offset + limit);
    },
  });

  return { state, list };
}

test('pages follow each other and stop at the end', async () => {
  const { list } = server(25);
  await list.next();
  await list.next();
  await list.next();
  await list.next();

  assert.equal(list.items.length, 25);
  assert.equal(list.more, false);
});

test('a failed page is asked for again and nobody is missing', async () => {
  const { state, list } = server(25);
  await list.next();
  state.fail = true;
  await list.next();
  assert.equal(list.failed, true);
  assert.equal(list.items.length, 10);

  state.fail = false;
  await list.retry();
  assert.deepEqual(
    ids(list),
    people(1, 20).map((item) => Number(item.id()))
  );
});

test('nobody is listed twice after someone new comes first', async () => {
  const { state, list } = server(15);
  await list.next();
  state.rows.unshift({ id: () => '99' });
  await list.next();

  assert.equal(new Set(ids(list)).size, list.items.length);
});

test('a refresh keeps the length of the visible part', async () => {
  const { state, list } = server(80);
  for (let i = 0; i < 6; i++) await list.next();
  state.asked = [];
  state.rows.shift();
  await list.refresh();

  assert.equal(list.items.length, 60);
  assert.equal(ids(list)[0], 2);
  assert.deepEqual(state.asked, [
    [0, 50],
    [50, 10],
  ]);
});

test('an answer that comes late is ignored', async () => {
  let release;
  let calls = 0;
  const list = new RatingList({
    fetch: () => (++calls === 1 ? new Promise((resolve) => (release = () => resolve(people(1, 10)))) : Promise.resolve(people(50, 52))),
  });
  const first = list.next();
  await list.refresh();
  release();
  await first;

  assert.deepEqual(ids(list), [50, 51, 52]);
  assert.equal(list.loading, false);
});
