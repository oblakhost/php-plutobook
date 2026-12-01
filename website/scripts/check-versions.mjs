// Check the "Added in X.Y.Z" and "Changed in X.Y.Z" notes in the user docs against the
// published releases (the repository's version tags).
//
//   node scripts/check-versions.mjs              each version is released or the next one
//   node scripts/check-versions.mjs --released   each version is released
//
// master describes the next release before it is out, so a pull request may name it. The
// docs workflow passes --released before it publishes, so the site never promises a version
// that isn't out, for example when a release fails, or semantic-release picked another number.
import {execFileSync} from 'node:child_process';
import {readdirSync, readFileSync} from 'node:fs';
import {join, relative} from 'node:path';
import {fileURLToPath} from 'node:url';

const root = fileURLToPath(new URL('../..', import.meta.url));
const released = process.argv.includes('--released');
const parse = (text) => text.split('.').map(Number);
const compare = (a, b) => a[0] - b[0] || a[1] - b[1] || a[2] - b[2];

const tags = execFileSync('git', ['ls-remote', '--tags', '--refs', 'origin'], {cwd: root, encoding: 'utf8'})
  .split('\n')
  .map((line) => line.split('refs/tags/')[1])
  .filter((tag) => /^\d+\.\d+\.\d+$/.test(tag ?? ''));
if (!tags.length) {
  throw new Error('origin has no release tags; cannot check the docs against releases');
}
const latest = tags.map(parse).sort(compare).at(-1);
const [major, minor, patch] = latest;
const next = new Set([`${major}.${minor}.${patch + 1}`, `${major}.${minor + 1}.0`, `${major + 1}.0.0`]);

const markdown = (dir) => readdirSync(dir, {withFileTypes: true}).flatMap((entry) => {
  const path = join(dir, entry.name);
  return entry.isDirectory() ? markdown(path) : /\.mdx?$/.test(entry.name) ? [path] : [];
});
const files = [join(root, 'README.md'), join(root, 'INSTALL.md'), ...markdown(join(root, 'docs'))];

const problems = [];
let notes = 0;
for (const file of files) {
  const text = readFileSync(file, 'utf8');
  // A note may wrap onto the next line.
  for (const match of text.matchAll(/\b(?:added|changed)\s+in\s+(\d+\.\d+\.\d+)\b/gi)) {
    notes++;
    const version = match[1];
    if (tags.includes(version) || (!released && next.has(version))) {
      continue;
    }
    const line = text.slice(0, match.index).split('\n').length;
    const why = next.has(version)
      ? 'is not out yet. The site is published once it is; if it came out under another number, change the note'
      : `is neither a release nor the next one (${[...next].join(', ')})`;
    problems.push(`${relative(root, file)}:${line}: "${match[0].replace(/\s+/g, ' ')}" ${why}.`);
  }
}
if (problems.length) {
  console.error(`The latest release is ${latest.join('.')}.\n${problems.join('\n')}`);
  process.exit(1);
}
console.log(`${notes} version notes match the releases (latest ${latest.join('.')}).`);
