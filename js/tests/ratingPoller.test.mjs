import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import RatingPoller from '../src/forum/utils/RatingPoller.js';

let listeners;
let asked;
let answer;

const settle = async () => {
  for (let i = 0; i < 20; i++) await null;
};

const pass = async (t, ms) => {
  for (let gone = 0; gone < ms; gone += 500) {
    t.mock.timers.tick(500);
    await settle();
  }
};

const show = (hidden) => {
  document.hidden = hidden;
  [...listeners].forEach((listener) => listener());
};

const poller = (t, seconds = 8) => {
  t.mock.timers.enable({ apis: ['setTimeout', 'Date'] });
  t.mock.method(Math, 'random', () => 0.5);

  return new RatingPoller({
    ask: (discussion) => {
      asked.push(discussion);
      return new Promise((resolve, reject) => answer(resolve, reject));
    },
    interval: () => seconds * 1000,
    enabled: () => true,
  });
};

const reply = (changed, after) => (resolve) => setTimeout(() => resolve(changed), after);

beforeEach(() => {
  listeners = new Set();
  asked = [];
  answer = reply(false, 200);
  globalThis.document = {
    hidden: false,
    addEventListener: (name, listener) => listeners.add(listener),
    removeEventListener: (name, listener) => listeners.delete(listener),
  };
});

test('a slow answer of the previous topic does not stop the next one', async (t) => {
  const p = poller(t);
  answer = reply(false, 9000);
  p.start('A');
  await pass(t, 9000);
  p.start('B');
  answer = reply(false, 200);
  asked = [];
  await pass(t, 60000);
  assert.deepEqual(asked, ['B', 'B', 'B']);
});

test('coming straight back to the same topic leaves one loop', async (t) => {
  const p = poller(t);
  answer = reply(false, 9000);
  p.start('A');
  await pass(t, 9000);
  p.stop();
  p.start('A');
  answer = reply(false, 200);
  asked = [];
  await pass(t, 60000);
  assert.equal(asked.length, 3);
});

test('an idle hour costs about 34 requests', async (t) => {
  const p = poller(t);
  p.start('A');
  await pass(t, 3600000);
  assert.ok(asked.length >= 32 && asked.length <= 36, String(asked.length));
});

test('a change and an own rating bring the base rate back', async (t) => {
  const p = poller(t);
  p.start('A');
  await pass(t, 1200000);
  asked = [];
  p.wake();
  await pass(t, 21000);
  assert.equal(asked.length, 2);
});

test('returning to the tab asks at once, but never twice', async (t) => {
  const p = poller(t);
  p.start('A');
  await pass(t, 600000);
  show(true);
  asked = [];
  await pass(t, 600000);
  assert.equal(asked.length, 0);

  answer = reply(false, 20000);
  show(false);
  assert.equal(asked.length, 1);
  await pass(t, 10000);
  show(true);
  show(false);
  assert.equal(asked.length, 1);

  answer = reply(false, 200);
  asked = [];
  await pass(t, 60000);
  assert.equal(asked.length, 2);
});

test('errors back off up to eight times the base, also above the idle limit', async (t) => {
  const p = poller(t, 60);
  answer = (resolve, reject) => reject(new Error('500'));
  p.start('A');
  await pass(t, 3600000);
  asked = [];
  await pass(t, 960000);
  assert.equal(asked.length, 2);
});

test('nothing is left after stop', async (t) => {
  const p = poller(t);
  p.start('A');
  await pass(t, 30000);
  p.stop();
  asked = [];
  await pass(t, 600000);
  assert.equal(asked.length, 0);
  assert.equal(listeners.size, 0);
});
