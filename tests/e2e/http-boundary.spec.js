import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { endpoint, key, login, tree } from './helpers.js';
import { sourcePhp } from './restore-fixture.js';

function expectPrivate(response) {
  expect(response.headers()['cache-control']).toBe('private, no-store');
  expect(response.headers()['x-content-type-options']).toBe('nosniff');
}

test('JSON routes, validation errors and private downloads share the HTTP response boundary', async ({
  page,
}) => {
  await login(page);
  const family = await tree(page);
  const base = `${endpoint}/trees/${family.id}`;
  const requestToken = await page.evaluate(() => window.OC.requestToken);
  const headers = { requesttoken: requestToken };
  for (const path of [
    '/trees',
    '/tool-credentials',
    `/trees/${family.id}/imports`,
    `/trees/${family.id}/connections`,
  ]) {
    const response = await page.request.get(endpoint + path);
    expect(response.status(), path).toBe(200);
    expectPrivate(response);
    expect((await response.json()).items).toEqual(expect.any(Array));
  }

  const invalid = await page.request.post(base + '/people', { headers, data: { unexpected: true } });
  expect(invalid.status()).toBe(422);
  expectPrivate(invalid);
  expect(await invalid.json()).toMatchObject({ error: 'unknown_field', details: [] });
  const withoutCsrf = await page.request.post(base + '/people', {
    data: { givenName: 'Fictional', requestId: key() },
  });
  expect(withoutCsrf.ok()).toBe(false);

  const pdf = readFileSync('tests/fixtures/media-two-pages.pdf');
  const upload = await page.request.post(base + '/media', {
    headers,
    multipart: {
      requestId: key(),
      file: { name: 'fictional.pdf', mimeType: 'application/pdf', buffer: pdf },
    },
  });
  expect(upload.status()).toBe(201);
  expectPrivate(upload);
  const { id } = await upload.json();
  const original = await page.request.get(`${base}/media/${id}/original`);
  expect(original.status()).toBe(200);
  expectPrivate(original);
  expect(original.headers()['content-disposition']).toContain('attachment');
  expect(original.headers()['content-type']).toContain('application/pdf');
  expect(await original.body()).toEqual(pdf);
});

test('unexpected API errors log exception type without including the private exception message', () => {
  const result = JSON.parse(
    sourcePhp(
      '-r',
      `
    define('OC_CONSOLE', true);
    require '/var/www/html/lib/base.php';
    new \\OCA\\Stammbaum\\AppInfo\\Application();
    $session = \\OCP\\Server::get(\\OCP\\IUserSession::class);
    $session->setVolatileActiveUser(\\OCP\\Server::get(\\OCP\\IUserManager::class)->get('stb_owner'));
    $logger = new class extends \\Psr\\Log\\AbstractLogger {
      public array $entries = [];
      public function log($level, string|Stringable $message, array $context = []): void {
        $this->entries[] = [$level, (string) $message, $context];
      }
    };
    $controller = new class('stammbaum', \\OCP\\Server::get(\\OCP\\IRequest::class), $session, $logger)
        extends \\OCA\\Stammbaum\\Controller\\SessionApiController {
      public function fail(): \\OCP\\AppFramework\\Http\\Response {
        return $this->respond(static fn() => throw new RuntimeException('Fictional private data'));
      }
    };
    $response = $controller->fail();
    echo json_encode([$response->getStatus(), $response->getData(), $logger->entries], JSON_THROW_ON_ERROR);
  `,
    ),
  );
  expect(result).toEqual([
    500,
    expect.objectContaining({ error: 'server_error' }),
    [
      [
        'error',
        'Stammbaum API operation failed',
        {
          app: 'stammbaum',
          controller: expect.any(String),
          exceptionType: 'RuntimeException',
        },
      ],
    ],
  ]);
});
