import assert from 'node:assert/strict';
import test from 'node:test';
import { buildDetailQueryParams, buildFeedQueryParams } from '../../../public/app/src/feed-query.js';

test('feed and detail preserve filters and their distinct API fields', () => {
  const filters = { score: '0.50', strategie: 'album & tag', datum: '2026-04-20' };
  const shared = { score: '0.5', strategie: 'album & tag', datum: '2026-04-20' };

  assert.deepEqual(Object.fromEntries(buildFeedQueryParams(filters)), { ...shared, limit: '24' });
  assert.deepEqual(Object.fromEntries(buildDetailQueryParams(filters)), {
    ...shared,
    felder: 'basis,zeit,galerie,slideshow',
    metaFelder: 'basis',
  });
  assert.match(buildFeedQueryParams(filters).toString(), /strategie=album\+%26\+tag/);
});

test('feed omits empty filters and unusable minimum scores', () => {
  for (const score of ['', 'not a number', '0', '-0.5']) {
    assert.equal(buildFeedQueryParams({ score, strategie: '', datum: '' }).toString(), 'limit=24');
  }
});
