import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { parse } from '@babel/parser';
import de from '../../src/translations/de.js';
function files(dir) {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) =>
    entry.isDirectory() ? files(`${dir}/${entry.name}`) : [`${dir}/${entry.name}`],
  );
}
test('literal UI labels and server validation messages have a German catalog entry', () => {
  const missing = [];
  for (const path of files('src').filter((path) => !path.includes('/translations/'))) {
    for (const match of readFileSync(path, 'utf8').matchAll(/\bt\(\s*'([^']+)'\s*[,)]/g)) {
      if (!Object.hasOwn(de, match[1])) missing.push(`${path}: ${match[1]}`);
    }
  }
  for (const path of files('lib')) {
    for (const match of readFileSync(path, 'utf8').matchAll(/new Problem\(\s*'[^']+',\s*'([^']+)'/g)) {
      if (!Object.hasOwn(de, match[1])) missing.push(`${path}: ${match[1]}`);
    }
  }
  assert.deepEqual(missing, []);
  for (const category of ['note', 'event', 'attribute', 'contact']) {
    assert.ok(Object.hasOwn(de, `New ${category}`));
  }
});

test('German catalog source has one definition per translation', () => {
  const source = readFileSync('src/translations/de.js', 'utf8');
  const ast = parse(source, { sourceType: 'module' });
  const catalog = ast.program.body.find((node) => node.type === 'ExportDefaultDeclaration').declaration;
  assert.equal(catalog.type, 'ObjectExpression');
  const seen = new Set();
  for (const property of catalog.properties) {
    assert.equal(property.type, 'ObjectProperty');
    assert.equal(property.computed, false);
    const key = property.key.name ?? property.key.value;
    assert.equal(typeof key, 'string');
    assert.ok(!seen.has(key), `Duplicate translation: ${key}`);
    seen.add(key);
  }
});
