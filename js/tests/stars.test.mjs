import { test } from 'node:test';
import assert from 'node:assert/strict';
import { averageToStars, formatScore, starStates, valueAt } from '../src/forum/utils/stars.js';

const picture = (value) =>
  starStates(value)
    .map((state) => ({ full: '#', half: '+', empty: '-' })[state])
    .join('');

test('stars show the average rounded to the nearest half', () => {
  assert.equal(picture(averageToStars(4.99)), '#####');
  assert.equal(picture(averageToStars(4.49)), '####+');
  assert.equal(picture(averageToStars(3.9)), '####-');
  assert.equal(picture(averageToStars(0.4)), '+----');
  assert.equal(picture(averageToStars(0)), '-----');
});

test('scores follow the language of the forum', () => {
  assert.equal(formatScore(9), '4.5');
  assert.equal(formatScore(9, 'pl'), '4,5');
  assert.equal(formatScore(10), '5.0');
  assert.equal(formatScore(null), '0.0');
});

test('a point of the row gives half stars and never leaves the range', () => {
  assert.equal(valueAt(100, 100, 200), 1);
  assert.equal(valueAt(101, 100, 200), 1);
  assert.equal(valueAt(121, 100, 200), 2);
  assert.equal(valueAt(299, 100, 200), 10);
  assert.equal(valueAt(320, 100, 200), 10);
});
