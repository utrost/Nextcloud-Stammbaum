import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { endpoint, fixture, good, grant, key, login, person, request, tree } from './helpers.js';

test('all tree roles keep outbound reviews behind export and all-target visibility', async ({
  page,
  browser,
}) => {
  test.setTimeout(150000);
  await login(page);
  const tr = await tree(page);
  const deceased = await person(page, tr.id, 'Fictional deceased researcher', { livingStatus: 'deceased' });
  const living = await person(page, tr.id, 'Fictional living researcher', { livingStatus: 'living' });
  const hidden = await person(page, tr.id, 'Fictional hidden researcher', {
    livingStatus: 'deceased',
    visibility: 'management',
  });
  const event = await good(
    page,
    `/trees/${tr.id}/records`,
    'POST',
    {
      originId: deceased.id,
      category: 'event',
      type: 'custom',
      title: 'Fictional private gathering',
      participants: [deceased, hidden].map((p) => ({ personId: p.id, role: 'subject' })),
      confirmedParticipants: [deceased.id, hidden.id],
      requestId: key(),
    },
    201,
  );
  const family = `/trees/${tr.id}`;
  const image = readFileSync('tests/fixtures/exif-orientation-1.jpg');
  const media = [];
  for (const member of [deceased, hidden]) {
    const response = await page.request.post(endpoint + family + '/media', {
      headers: { requesttoken: await page.evaluate(() => window.OC.requestToken) },
      multipart: {
        file: { name: 'fictional.jpg', mimeType: 'image/jpeg', buffer: image },
        requestId: key(),
        visibility: 'members',
        personId: member.id,
      },
    });
    expect(response.status(), await response.text()).toBe(201);
    media.push(await response.json());
  }
  for (const [user, role] of [
    ['stb_viewer', 'viewer'],
    ['stb_editor', 'editor'],
    ['stb_manager', 'manager'],
  ]) {
    await grant(page, tr.id, user, role);
  }
  const contexts = [];
  try {
    const actors = new Map([['stb_owner', page]]);
    for (const user of ['stb_viewer', 'stb_editor', 'stb_manager', 'stb_outsider']) {
      const context = await browser.newContext({ baseURL: fixture.baseURL });
      contexts.push(context);
      const actor = await context.newPage();
      await login(actor, user);
      actors.set(user, actor);
    }
    const collections = new Map();
    for (const [user, actor] of actors) {
      const tasks = await good(actor, '/integrations/tasks/collections');
      const calendars = await good(actor, '/integrations/calendar/collections');
      expect(tasks.available && tasks.items.length).toBeTruthy();
      expect(calendars.available && calendars.items.length).toBeTruthy();
      collections.set(user, { task: tasks.items[0].uri, calendar: calendars.items[0].uri });
    }
    const previewExport = (actor) => request(actor, family + '/exports/preview', 'POST', { options: {} });
    for (const [user, actor] of actors) {
      const isManagement = ['stb_owner', 'stb_manager'].includes(user);
      const isMember = user !== 'stb_outsider';
      const listing = await request(actor, family + '/media');
      expect(listing.status, user).toBe(isMember ? 200 : 404);
      if (isMember) {
        expect(listing.body.items.map(({ id }) => id).sort()).toEqual(
          (isManagement ? media : media.slice(0, 1)).map(({ id }) => id).sort(),
        );
        expect(listing.body.nextPage).toBeNull();
        expect((await good(actor, family)).canExport).toBe(isManagement);
      }
      for (const [index, medium] of media.entries()) {
        for (const suffix of ['', '/original', '/preview']) {
          const direct = await actor.request.get(`${endpoint}${family}/media/${medium.id}${suffix}`);
          expect(direct.status(), `${user} ${index} ${suffix}`).toBe(
            isMember && (index === 0 || isManagement) ? 200 : 404,
          );
        }
      }
      expect((await previewExport(actor)).status).toBe(isManagement ? 200 : isMember ? 403 : 404);
    }
    const taskReview = (actor, user, sourceId, extra = {}) =>
      request(actor, `/trees/${tr.id}/tasks/review`, 'POST', {
        personId: sourceId,
        collection: collections.get(user).task,
        title: 'Fictional private research',
        ...extra,
      });
    const calendarReview = (actor, user, sourceId, extra = {}) =>
      request(actor, `/trees/${tr.id}/calendar/review`, 'POST', {
        personId: sourceId,
        collection: collections.get(user).calendar,
        mode: 'appointment',
        date: '2027-01-12',
        title: 'Fictional private appointment',
        ...extra,
      });
    for (const user of ['stb_viewer', 'stb_editor']) {
      expect((await taskReview(actors.get(user), user, deceased.id)).status).toBe(403);
      expect((await calendarReview(actors.get(user), user, deceased.id)).status).toBe(403);
    }
    expect((await taskReview(actors.get('stb_manager'), 'stb_manager', deceased.id)).status).toBe(200);
    expect((await calendarReview(actors.get('stb_owner'), 'stb_owner', deceased.id)).status).toBe(200);
    for (const kind of ['task', 'calendar']) {
      const denied =
        kind === 'task'
          ? await taskReview(actors.get('stb_outsider'), 'stb_outsider', deceased.id)
          : await calendarReview(actors.get('stb_outsider'), 'stb_outsider', deceased.id);
      expect(denied.status).toBe(404);
      expect(JSON.stringify(denied.body)).not.toContain(deceased.givenName);
    }
    for (const [user, role] of [
      ['stb_viewer', 'viewer'],
      ['stb_editor', 'editor'],
    ]) {
      const member = (await good(page, `/trees/${tr.id}/members`)).items.find((item) => item.userId === user);
      await good(page, `/trees/${tr.id}/members`, 'POST', {
        userId: user,
        role,
        exportAllowed: true,
        revision: member.revision,
      });
    }
    const revision = (await good(page, `/trees/${tr.id}`)).revision;
    for (const user of ['stb_viewer', 'stb_editor']) {
      expect((await good(actors.get(user), family)).canExport).toBe(true);
      expect((await previewExport(actors.get(user))).status).toBe(200);
      expect((await taskReview(actors.get(user), user, deceased.id)).status).toBe(200);
      expect((await calendarReview(actors.get(user), user, deceased.id)).status).toBe(200);
      expect((await taskReview(actors.get(user), user, living.id)).status).toBe(422);
      expect((await taskReview(actors.get(user), user, living.id, { includeLiving: true })).status).toBe(200);
      expect((await taskReview(actors.get(user), user, hidden.id, { includeManagement: true })).status).toBe(
        404,
      );
      const hiddenEvent = await request(actors.get(user), `/trees/${tr.id}/calendar/review`, 'POST', {
        sourceType: 'event',
        sourceId: event.id,
        collection: collections.get(user).calendar,
        mode: 'appointment',
        date: '2027-01-12',
        title: 'Fictional private gathering',
        includeManagement: true,
      });
      expect(hiddenEvent.status).toBe(404);
      expect(JSON.stringify(hiddenEvent.body)).not.toContain(event.title);
    }
    for (const user of ['stb_owner', 'stb_manager']) {
      expect((await taskReview(actors.get(user), user, hidden.id)).status).toBe(422);
      expect((await taskReview(actors.get(user), user, hidden.id, { includeManagement: true })).status).toBe(
        200,
      );
      expect((await calendarReview(actors.get(user), user, living.id)).status).toBe(422);
      expect((await calendarReview(actors.get(user), user, living.id, { includeLiving: true })).status).toBe(
        200,
      );
    }
    expect((await good(page, `/trees/${tr.id}`)).revision).toBe(revision);
  } finally {
    for (const context of contexts) await context.close();
  }
});

test('denied integration source requests keep private labels out of responses and new log entries', async ({
  page,
  browser,
}) => {
  expect(fixture.container).toBe('stammbaum-iteration-nc');
  await login(page);
  const tr = await tree(page);
  const secret = `Fictional private source ${key()}`;
  const source = await good(
    page,
    `/trees/${tr.id}/sources`,
    'POST',
    { title: secret, visibility: 'management', requestId: key() },
    201,
  );
  await grant(page, tr.id, 'stb_viewer', 'viewer');
  const member = (await good(page, `/trees/${tr.id}/members`)).items.find(
    (item) => item.userId === 'stb_viewer',
  );
  await good(page, `/trees/${tr.id}/members`, 'POST', {
    userId: 'stb_viewer',
    role: 'viewer',
    exportAllowed: true,
    revision: member.revision,
  });
  const logPath = '/var/www/html/data/nextcloud.log';
  const before = Number(
    execFileSync('docker', ['exec', fixture.container, 'stat', '-c', '%s', logPath]).toString(),
  );
  for (const user of ['stb_viewer', 'stb_outsider']) {
    const context = await browser.newContext({ baseURL: fixture.baseURL });
    try {
      const actor = await context.newPage();
      await login(actor, user);
      const token = await actor.evaluate(() => window.OC.requestToken);
      const response = await actor.request.fetch(
        `/index.php/apps/stammbaum/api/v1/trees/${tr.id}/sources/${source.id}`,
        { headers: { requesttoken: token } },
      );
      expect(response.status()).toBe(404);
      expect(response.headers()['cache-control']).toContain('no-store');
      expect(response.headers()['x-content-type-options']).toBe('nosniff');
      expect(await response.text()).not.toContain(secret);
      const collections = await good(actor, '/integrations/tasks/collections');
      const denied = await request(actor, `/trees/${tr.id}/tasks/review`, 'POST', {
        sourceType: 'source',
        sourceId: source.id,
        collection: collections.items[0].uri,
        title: 'Fictional denied request',
        includeManagement: true,
      });
      expect(denied.status).toBe(404);
      expect(JSON.stringify(denied.body)).not.toContain(secret);
    } finally {
      await context.close();
    }
  }
  const appended = execFileSync(
    'docker',
    ['exec', fixture.container, 'tail', '-c', `+${before + 1}`, logPath],
    { maxBuffer: 4 * 1024 * 1024 },
  ).toString();
  expect(appended).not.toContain(secret);
});
