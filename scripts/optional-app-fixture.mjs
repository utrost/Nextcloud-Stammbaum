import assert from 'node:assert/strict';
import { setTimeout as delay } from 'node:timers/promises';
import { chromium } from '@playwright/test';
import { fixture, login } from '../tests/e2e/helpers.js';
import { fixtureExec, fixtureOcc } from '../tests/e2e/fixture-runtime.js';

export async function withFixturePage(scenario) {
  const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
  try {
    const context = await browser.newContext({ baseURL: fixture.baseURL });
    const page = await context.newPage();
    await login(page);
    await scenario(page);
  } finally {
    await browser.close();
  }
}

export async function withDisabledApps(apps, scenario) {
  const enabled = JSON.parse(fixtureOcc('app:list', '--output=json')).enabled;
  const disabled = [];
  const reload = () => fixtureExec(['apachectl', '-k', 'graceful'], { user: 'root' });
  try {
    for (const app of apps) {
      assert.ok(['tasks', 'calendar', 'contacts'].includes(app));
      assert.ok(enabled[app], `Expected fixture app ${app} to be enabled before disabling it`);
      fixtureOcc('app:disable', app);
      disabled.push(app);
    }
    reload();
    await scenario();
  } finally {
    const failures = [];
    for (const app of disabled.reverse()) {
      try {
        fixtureOcc('app:enable', app);
      } catch (error) {
        failures.push(error);
      }
    }
    if (disabled.length) reload();
    if (failures.length) throw new AggregateError(failures, 'Could not restore the optional fixture apps');
  }
}

export async function waitFor(probe, condition) {
  for (let attempt = 0; attempt < 10; attempt++) {
    const result = await probe();
    if (condition(result)) return result;
    await delay(1000);
  }
  throw new Error('Fixture condition did not become true');
}
