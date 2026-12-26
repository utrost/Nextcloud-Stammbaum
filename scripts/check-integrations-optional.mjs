import assert from 'node:assert/strict';
import { tree, person, good, key } from '../tests/e2e/helpers.js';
import { withFixturePage, withDisabledApps, waitFor } from './optional-app-fixture.mjs';

await withFixturePage(async (page) => {
  const linkedTree = await tree(page);
  const linkedPerson = await person(page, linkedTree.id, 'Fictional disabled app', {
    livingStatus: 'deceased',
  });
  const calendars = await good(page, '/integrations/calendar/collections');
  assert.equal(calendars.available && calendars.items.length > 0, true);
  const review = await good(page, `/trees/${linkedTree.id}/calendar/review`, 'POST', {
    personId: linkedPerson.id,
    collection: calendars.items[0].uri,
    mode: 'appointment',
    date: '2027-02-01',
    title: 'Fictional disabled app',
    location: '',
  });
  const linked = await good(
    page,
    `/trees/${linkedTree.id}/calendar`,
    'POST',
    {
      review,
      requestId: key(),
      acknowledged: true,
    },
    201,
  );
  await withDisabledApps(['tasks', 'contacts', 'calendar'], async () => {
    const unavailable = await waitFor(
      async () =>
        (await good(page, `/trees/${linkedTree.id}/connections`)).items.find((item) => item.id === linked.id),
      (item) => item?.status === 'unavailable',
    );
    assert.equal(unavailable.status, 'unavailable');
    assert.equal(unavailable.kind, 'calendar');
    const tr = await tree(page);
    const p = await person(page, tr.id, 'All optional apps absent', { livingStatus: 'deceased' });
    assert.equal((await good(page, `/trees/${tr.id}/people/${p.id}`)).givenName, 'All optional apps absent');
    for (const route of [
      '/integrations/tasks/collections',
      '/integrations/calendar/collections',
      `/trees/${tr.id}/contacts/books?person=${p.id}`,
    ]) {
      const state = await waitFor(
        () => good(page, route),
        (result) => !result.available,
      );
      assert.deepEqual(state.items, []);
    }
    await page.goto(`/index.php/apps/stammbaum/#tree=${tr.id}&view=people&person=${p.id}`);
    await page.getByText('All optional apps absent', { exact: false }).first().waitFor();
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    console.log(
      'Core tree and person UI work with Tasks, Contacts and Calendar all disabled; all adapters report unavailable.',
    );
  });
});
