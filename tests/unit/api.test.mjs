import { test } from 'node:test';
import assert from 'node:assert/strict';

test('browser API preserves status and retry guidance when the failure body is unusable', async (t) => {
  const events = [];
  globalThis.document = { getElementById: () => ({ dataset: { apiBase: '/api' } }) };
  globalThis.window = { dispatchEvent: (event) => events.push(event.type) };
  t.after(() => {
    delete globalThis.document;
    delete globalThis.window;
  });
  const { api } = await import('../../src/api.js');
  const fetch = t.mock.method(globalThis, 'fetch');

  for (const body of ['null', '', '<html>Unavailable</html>', '{']) {
    fetch.mock.mockImplementation(
      async () =>
        new Response(body, {
          status: 503,
          headers: { 'Retry-After': '60' },
        }),
    );
    await assert.rejects(api('/example'), {
      message: 'Loading failed. Please try again.',
      status: 503,
      retryAfter: '60',
    });
  }

  fetch.mock.mockImplementation(
    async () =>
      new Response(
        JSON.stringify({
          error: 'rate_limit',
          message: 'Try again later',
          details: { retryAfter: 30 },
        }),
        { status: 429, headers: { 'Retry-After': '30' } },
      ),
  );
  await assert.rejects(api('/example'), {
    message: 'Try again later',
    status: 429,
    code: 'rate_limit',
    details: { retryAfter: 30 },
    retryAfter: '30',
  });

  fetch.mock.mockImplementation(async () => new Response('null', { status: 401 }));
  await assert.rejects(api('/example'), { message: 'Sign in to continue.', status: 401 });
  assert.deepEqual(events, ['stammbaum:auth-expired']);
});
