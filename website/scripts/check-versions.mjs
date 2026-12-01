// Check the "Added in X.Y.Z" and "Changed in X.Y.Z" notes in the user docs.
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

const options = {cwd: root, encoding: 'utf8'};
// semantic-release pushes the tag before uploading the packages and publishing the release.
const names = released
  ? execFileSync('gh', ['api', '--paginate', 'repos/{owner}/{repo}/releases?per_page=100',
      '--jq', '.[] | select(.draft == false and .prerelease == false) | .tag_name'], options).split('\n')
  : execFileSync('git', ['ls-remote', '--tags', '--refs', 'origin'], options)
      .split('\n').map((line) => line.split('refs/tags/')[1]);
const versions = names.filter((name) => /^\d+\.\d+\.\d+$/.test(name ?? ''));
if (!versions.length) {
  throw new Error(released ? 'No published stable GitHub releases found' : 'No release tags found on origin');
}
const latest = versions.map(parse).sort(compare).at(-1);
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
    if (versions.includes(version) || (!released && next.has(version))) {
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
