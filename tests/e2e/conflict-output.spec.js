import { test, expect } from '@playwright/test';
import { good, key, login, person, tree } from './helpers.js';

const editCases = [
  { collection: 'sources', sourceLink: true, field: 'title', edit: ['Edit source', 'Quelle bearbeiten'] },
  {
    collection: 'records',
    tab: ['Timeline', 'Zeitverlauf'],
    field: 'title',
    edit: ['Edit record', 'Eintrag bearbeiten'],
  },
  { collection: 'contexts', field: 'label', edit: ['Edit context', 'Kontext bearbeiten'] },
];

for (const [language, index] of [
  ['en', 0],
  ['de', 1],
]) {
  test(`evidence, record and context conflicts render readable values in ${language}`, async ({ page }) => {
    test.setTimeout(120_000);
    page.setDefaultTimeout(12_000);
    await login(page);
    const preference = await good(page, '/preferences');
    const changedLocale = preference.locale !== language;
    if (changedLocale) {
      await good(page, '/preferences', 'PUT', { locale: language, revision: preference.revision });
    }
    await page.reload();
    try {
      const family = await tree(page);
      const p = await person(page, family.id, 'Fictional');
      const q = await person(page, family.id, 'Relative');
      for (const [caseIndex, { collection, sourceLink, tab, field, edit }] of editCases.entries()) {
        const base = `/trees/${family.id}/${collection}`;
        const details = {
          sources: { type: 'Register' },
          records: {
            originId: p.id,
            category: 'event',
            type: 'residence',
            participants: [{ personId: p.id, role: 'subject' }],
            confirmedParticipants: [p.id],
          },
          contexts: { members: [p, q].map(({ id }) => ({ personId: id, role: 'child' })) },
        }[collection];
        const record = await good(
          page,
          base,
          'POST',
          { [field]: 'Fictional original', ...details, requestId: key() },
          201,
        );
        const item = `${base}/${record.id}`;
        const hash = sourceLink
          ? `tree=${family.id}&view=sources&source=${record.id}`
          : `tree=${family.id}&view=people&person=${p.id}`;
        await page.goto(`/index.php/apps/stammbaum/#${hash}`);
        if (tab) await page.getByRole('tab', { name: tab[index], exact: true }).click();
        await page.getByRole('button', { name: edit[index], exact: true }).first().click();
        const dialog = page.getByRole('dialog');
        const label = field === 'label' ? (index ? 'Bezeichnung' : 'Label') : index ? 'Titel' : 'Title';
        const value = dialog.getByLabel(label, { exact: true });
        await expect(value).toHaveValue('Fictional original');
        await value.fill(`My fictional draft ${caseIndex}`);
        await good(page, item, 'PUT', {
          ...details,
          [field]: `Other fictional edit ${caseIndex}`,
          revision: record.revision,
          requestId: key(),
        });
        const save = dialog.getByRole('button', { name: index ? 'Speichern' : 'Save', exact: true });
        if (collection === 'records')
          await dialog.getByRole('checkbox', { name: /affected people|betroffenen Personen/i }).check();
        await save.click();
        await expect(save).toBeDisabled();
        const load = dialog.getByRole('button', {
          name: index ? 'Aktuelle Version laden' : 'Load current version',
        });
        const reconcile = dialog.getByRole('button', {
          name: index
            ? 'Beide Versionen verglichen; meinen Entwurf behalten'
            : 'I compared both versions; keep my draft',
        });
        const url = `**/apps/stammbaum/api/v1${item}`;
        await page.route(
          url,
          (route) =>
            route.fulfill({
              status: 404,
              json: { error: 'not_found', message: 'This information is not available.' },
            }),
          { times: 1 },
        );
        await load.focus();
        await page.keyboard.press('Enter');
        await expect(dialog.getByRole('alert')).toContainText(
          index ? 'Diese Information ist nicht verfügbar.' : 'This information is not available.',
        );
        await expect(reconcile).toHaveCount(0);
        await expect(value).toHaveValue(`My fictional draft ${caseIndex}`);
        await load.focus();
        await page.keyboard.press('Enter');
        const difference = dialog
          .locator('.conflict-changed')
          .filter({ hasText: `Other fictional edit ${caseIndex}` });
        await expect(difference).toContainText(index ? 'Deine Änderungen' : 'Your changes');
        await expect(difference).toContainText(index ? 'Gespeicherte Version' : 'Saved version');
        await expect(difference).toContainText(`My fictional draft ${caseIndex}`);
        await expect(dialog.locator('pre')).toHaveCount(0);
        await reconcile.focus();
        await page.keyboard.press('Enter');
        await expect(save).toBeEnabled();
        if (collection === 'records')
          await dialog.getByRole('checkbox', { name: /affected people|betroffenen Personen/i }).check();
        await save.click();
        await expect(dialog).toHaveCount(0);
        expect((await good(page, item))[field]).toBe(`My fictional draft ${caseIndex}`);
      }
    } finally {
      if (changedLocale) {
        const current = await good(page, '/preferences');
        await good(page, '/preferences', 'PUT', { locale: preference.locale, revision: current.revision });
      }
    }
  });
}
