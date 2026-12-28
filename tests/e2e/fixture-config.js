import { readFileSync } from 'node:fs';

const profiles = JSON.parse(readFileSync(new URL('../fixtures/nextcloud-containers.json', import.meta.url)));
export const fixture = JSON.parse(readFileSync('build/test-instance.json', 'utf8'));
export const nextcloudMajor = Object.keys(profiles).find((major) =>
  ['container', 'database', 'network', 'baseURL'].every((key) => fixture[key] === profiles[major][key]),
);
if (!nextcloudMajor || fixture.user !== 'stb_owner') {
  throw new Error('Expected the dedicated fictional Nextcloud fixture.');
}
