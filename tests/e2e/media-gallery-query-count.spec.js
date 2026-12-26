import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { endpoint, good, key, login, person, tree } from './helpers.js';
import { sourcePhpWithInput } from './restore-fixture.js';

test('a full authorized gallery page hydrates media and people with bounded queries', async ({ page }) => {
  await login(page);
  const family = await tree(page);
  const member = await person(page, family.id, 'Fictional attachment');
  const bytes = readFileSync('tests/fixtures/exif-orientation-1.jpg');
  const base = `/trees/${family.id}/media`;
  const token = await page.evaluate(() => window.OC.requestToken);
  for (let index = 0; index < 25; index++) {
    const response = await page.request.post(endpoint + base, {
      headers: { requesttoken: token },
      multipart: {
        file: { name: 'fictional-gallery.jpg', mimeType: 'image/jpeg', buffer: bytes },
        requestId: key(),
        title: `Fictional attachment ${index}`,
        personId: member.id,
        visibility: 'members',
      },
    });
    expect(response.status(), await response.text()).toBe(201);
  }
  const code = `
    define('OC_CONSOLE', true);
    require '/var/www/html/lib/base.php';
    $app = new \\OCA\\Stammbaum\\AppInfo\\Application();
    $store = $app->getContainer()->get(\\OCA\\Stammbaum\\Service\\Store::class);
    $media = $app->getContainer()->get(\\OCA\\Stammbaum\\Service\\Media::class);
    $count = static fn() => (int) $store->one("SHOW SESSION STATUS LIKE 'Com_select'")['Value'];
    $start = $count();
    $items = $media->list(trim(file_get_contents('php://stdin')), 'stb_owner')['items'];
    echo json_encode(['selects' => $count() - $start, 'items' => count($items)]);
  `;
  const { selects, items } = JSON.parse(sourcePhpWithInput(['-r', code], family.id));
  test.info().annotations.push({ type: 'MariaDB SELECTs', description: String(selects) });
  expect(items).toBe(25);
  // Sequential DTO hydration used at least 102 SELECTs on this fixture before batching.
  expect(selects).toBeLessThanOrEqual(10);
  const gallery = await good(page, base);
  expect(gallery.nextPage).toBeNull();
  expect(gallery.items).toHaveLength(25);
  for (const medium of gallery.items) expect(medium.assignments[0].person.id).toBe(member.id);
  expect(await good(page, `${base}/${gallery.items[0].id}`)).toEqual(gallery.items[0]);
});
