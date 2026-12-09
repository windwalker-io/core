/**
 * Run: npx tsx tests/next/jsModulize.duplicate-macro.test.ts
 */
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import { resolve } from 'node:path';
import { jsModulize } from '../../src/next/fusion/processors/jsModulize';

const root = fs.mkdtempSync(resolve(os.tmpdir(), 'fusion-macro-'));
const tmpPath = resolve(root, 'tmp').replace(/\\/g, '/');

function blade(name: string, macro: string) {
  const file = resolve(root, 'views', name);
  fs.mkdirSync(resolve(root, 'views'), { recursive: true });
  fs.writeFileSync(file, `<script lang="ts" data-macro="${macro}">console.log('${name}');</script>`);
}

blade('a.blade.php', 'dup.macro');
blade('b.blade.php', 'dup.macro');
blade('c.blade.php', 'unique.macro');
// Same macro repeated within one blade file must not warn
fs.writeFileSync(
  resolve(root, 'views', 'd.blade.php'),
  `<script lang="ts" data-macro="same.file">console.log(1);</script>\n<script lang="ts" data-macro="same.file">console.log(1);</script>`
);

const entry = resolve(root, 'main.ts');
fs.writeFileSync(entry, `export const modules = defineJsModules();\n`);

function run(server: unknown) {
  const processor = jsModulize(entry, resolve(root, 'dest'), { tmpPath, cleanTmp: false })
    .parseBlades(resolve(root, 'views/*.blade.php').replace(/\\/g, '/'));

  const builder: any = {
    config: { build: { watch: false } },
    server,
    postBuildCallbacks: [],
    serverStopCallbacks: [],
    resolveIdCallbacks: [],
    loadCallbacks: [],
    watches: [],
    entryFileNamesCallbacks: [],
    addTask: (input: string) => ({ id: 'main', input }),
    merge() {},
    addWatch() {},
  };

  processor.config('test', builder);

  const warns: string[] = [];
  const orig = console.warn;
  console.warn = (...args: unknown[]) => void warns.push(args.join(' '));

  let output: string | undefined;
  try {
    for (const cb of builder.loadCallbacks) {
      output = (cb as any)(entry, {}) ?? output;
    }
  } finally {
    console.warn = orig;
  }

  return { output: output as string, warns };
}

try {
  // Build: terminal warning only
  const build = run(null);
  assert.equal(build.warns.length, 1);
  assert.match(build.warns[0], /Duplicate JS macro "dup\.macro"/);
  assert.doesNotMatch(build.output, /console\.warn/);

  // Dev server: also browser console warning
  const dev = run({});
  assert.equal(dev.warns.length, 1);
  assert.match(dev.output, /console\.warn\("\[fusion\] JS macro \\?"dup\.macro\\?"/);
  assert.match(dev.output, /'inline:unique\.macro'/);

  console.log('OK');
} finally {
  fs.rmSync(root, { recursive: true, force: true });
}
