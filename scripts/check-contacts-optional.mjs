import assert from 'node:assert/strict';
import { tree, person, good, request } from '../tests/e2e/helpers.js';
import { withFixturePage, withDisabledApps, waitFor } from './optional-app-fixture.mjs';

await withFixturePage(async (page) => {
  const tr = await tree(page);
  const p = await person(page, tr.id, 'Optional Contacts', { livingStatus: 'deceased' });
  await withDisabledApps(['contacts'], async () => {
    const books = await waitFor(
      () => good(page, `/trees/${tr.id}/contacts/books?person=${p.id}`),
      (result) => !result.available,
    );
    assert.equal(books.available, false);
    assert.deepEqual(books.items, []);
    const search = await request(page, `/trees/${tr.id}/contacts/search`, 'POST', {
      personId: p.id,
      bookKey: 'unavailable',
      query: 'Example',
      page: 0,
    });
    assert.equal(search.status, 409);
    assert.equal(search.body.error, 'unavailable');
    assert.equal((await good(page, `/trees/${tr.id}`)).id, tr.id);
    console.log('Core genealogy remains available and Contacts reports unavailable while disabled.');
  });
});
