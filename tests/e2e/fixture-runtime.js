import { execFileSync } from 'node:child_process';
import { fixture } from './helpers.js';

export function fixtureExec(args, { user = 'www-data', env = {}, input } = {}) {
  if (
    fixture.container !== 'stammbaum-iteration-nc' ||
    fixture.network !== 'stammbaum-iteration' ||
    fixture.baseURL !== 'http://127.0.0.1:9096'
  ) {
    throw new Error('Expected the dedicated fictional Nextcloud fixture.');
  }
  try {
    return execFileSync(
      'docker',
      [
        'exec',
        ...(input === undefined ? [] : ['-i']),
        '-u',
        user,
        ...Object.keys(env).flatMap((key) => ['-e', key]),
        fixture.container,
        ...args,
      ],
      {
        env: { ...process.env, ...env },
        input,
        encoding: 'utf8',
        timeout: 60_000,
        stdio: [input === undefined ? 'ignore' : 'pipe', 'pipe', 'pipe'],
      },
    );
  } catch (error) {
    throw new Error(`Fixture ${args[0]} command failed (${error.code || error.signal || error.status})`);
  }
}

export const fixtureOcc = (...args) => fixtureExec(['php', 'occ', ...args]);

export function fixtureAccountPassword(command, uid) {
  if (!['user:add', 'user:resetpassword'].includes(command) || !/^stb_[a-z0-9_]+$/.test(uid)) {
    throw new Error('Expected a fictional fixture account.');
  }
  return fixtureExec(['php', 'occ', command, '--password-from-env', uid], {
    env: { OC_PASS: fixture.password },
  });
}
