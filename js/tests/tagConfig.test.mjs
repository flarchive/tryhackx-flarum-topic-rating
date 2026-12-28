import { test } from 'node:test';
import assert from 'node:assert/strict';
import { cleanConfig, defaultState, keyOf, overridesCount, parseConfig } from '../src/admin/utils/tagConfig.js';

const isPrimary = (id) => ['1', '2'].includes(id);

test('broken settings become no rules', () => {
  assert.deepEqual(parseConfig('not json'), {});
  assert.deepEqual(parseConfig('[1]'), {});
  assert.deepEqual(parseConfig(undefined), {});
  assert.deepEqual(parseConfig('{"1":{"state":"disabled"}}'), { 1: { state: 'disabled' } });
});

test('defaults differ for main, secondary and nested tags', () => {
  assert.equal(defaultState('1', isPrimary), 'enabled');
  assert.equal(defaultState('9', isPrimary), 'disabled');
  assert.equal(defaultState(keyOf(9, 1), isPrimary), 'inherit');
});

test('only rules that change something are saved', () => {
  const config = {
    1: { state: 'enabled' },
    2: { state: 'groups', groups: [] },
    9: { state: 'enabled' },
    '1_9': { state: 'inherit' },
    '2_9': { state: 'groups', groups: ['4'] },
  };

  assert.deepEqual(cleanConfig(config, isPrimary), { 9: { state: 'enabled' }, '2_9': { state: 'groups', groups: ['4'] } });
  assert.equal(overridesCount(config, '1'), 0);
  assert.equal(overridesCount(config, '2'), 1);
});
