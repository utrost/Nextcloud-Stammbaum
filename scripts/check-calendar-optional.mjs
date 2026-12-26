import assert from 'node:assert/strict';
import { tree, person, good, request } from '../tests/e2e/helpers.js';
import { withFixturePage, withDisabledApps, waitFor } from './optional-app-fixture.mjs';

await withFixturePage(async (page) => {
  const tr = await tree(page);
  const p = await person(page, tr.id, 'Optional Calendar', { livingStatus: 'deceased' });
  await withDisabledApps(['calendar'], async () => {
    const collections = await waitFor(
      () => good(page, '/integrations/calendar/collections'),
      (result) => !result.available,
    );
    assert.equal(collections.available, false);
    assert.deepEqual(collections.items, []);
    const review = await request(page, `/trees/${tr.id}/calendar/review`, 'POST', {
      personId: p.id,
      collection: 'stammbaum-calendar',
      mode: 'appointment',
      date: '2026-12-01',
      title: 'Fictional visit',
      includeLiving: false,
    });
    assert.equal(review.status, 409);
    assert.equal(review.body.error, 'unavailable');
    assert.equal((await good(page, `/trees/${tr.id}`)).id, tr.id);
    console.log('Core genealogy remains available and Calendar reports unavailable while disabled.');
  });
});
