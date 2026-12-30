// Plays through the life of the keys with tools/ptl-keys: a repository with an "origin", a computer that seals versions,
// a second one, and the commands of the workflows. Needs OpenSSL 3.
import assert from 'node:assert/strict';
import { execFileSync, spawn, spawnSync } from 'node:child_process';
import { generateKeyPairSync } from 'node:crypto';
import { chmodSync, cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, test } from 'node:test';

const dir = mkdtempSync(join(tmpdir(), 'pass-the-list-keys-'));
const [origin, repo, tool] = [join(dir, 'origin'), join(dir, 'repo'), join(dir, 'bin/ptl-keys')];
const SEAL = 'seal password 1234';
const RESERVE = 'reserve password 1234';
const env = {
  ...process.env, PTL_REPO: origin, PTL_LANGUAGE: 'en', GIT_CONFIG_GLOBAL: '/dev/null', LANG: 'en_US.UTF-8',
  GIT_AUTHOR_NAME: 'Jo', GIT_AUTHOR_EMAIL: 'jo@example.org', GIT_COMMITTER_NAME: 'Jo', GIT_COMMITTER_EMAIL: 'jo@example.org',
  PATH: `${join(dir, 'fake')}:${process.env.PATH}`,
};
const git = (...args) => execFileSync('git', args, { cwd: repo, env, encoding: 'utf8' }).trim();
const push = (message) => { git('add', '-A'); git('commit', '-qm', message); git('push', '-q', 'origin', 'main'); };
const workflow = (...args) => spawnSync('tools/ptl-keys', args, { cwd: repo, env, encoding: 'utf8' });
const found = (text, start) => text.match(new RegExp(`${start}:\\S+`, 'g')).at(-1);

/** Starts the program and answers its questions in order. An answer can be a function of the output so far. */
const run = (device, steps, language = 'en') => new Promise((done, failed) => {
  const program = spawn(tool, { env: { ...env, PTL_HOME: join(dir, device), PTL_LANGUAGE: language } });
  let output = '', seen = 0;
  const waiting = [...steps];
  const timer = setTimeout(() => { program.kill(); failed(new Error(`Waiting for "${waiting[0]?.[0]}" after:\n${output}`)); }, 40000);
  const read = (data) => {
    output += data;
    while (waiting.length && output.indexOf(waiting[0][0], seen) >= 0) {
      const [question, answer] = waiting.shift();
      seen = output.indexOf(question, seen) + question.length;
      program.stdin.write(`${typeof answer === 'function' ? answer(output) : answer}\n`);
    }
  };
  program.stdout.on('data', read);
  program.stderr.on('data', read);
  program.on('close', (code) => {
    clearTimeout(timer);
    waiting.length ? failed(new Error(`Never asked "${waiting[0][0]}":\n${output}`)) : done({ code, output });
  });
});

const version = (number, text) => {
  const file = join(repo, 'app/versions/dev/src/app.php');
  writeFileSync(file, readFileSync(file, 'utf8').replace(/const VERSION = '.*'/, `const VERSION = '${number}'`));
  writeFileSync(join(repo, 'CHANGELOG.md'), `# Changelog\n\n## ${number} (2027-01-31)\n\n- ${text}\n`);
  push(text);
};
const seal = async (device, password = SEAL) => found((await run(device, [
  ['Your choice', '1'], ...(existsSync(join(dir, device, 'sealed')) || git('tag') ? [['Show all changes', 'no']] : []), ['shall', 'yes'], ['Password of the seal key', password],
])).output, 'ptl-seal');
const release = (line) => {
  const answer = workflow('check-seal', line, join(dir, 'sealed'));
  assert.equal(answer.status, 0, answer.stderr);
  git('tag', '-a', `v${line.split(':')[1]}`, '-F', join(dir, 'sealed/seal'), line.split(':')[2]);
  git('push', '-q', '--tags');
};
const publishList = (line) => {
  const answer = workflow('publish-list', line);
  assert.equal(answer.status, 0, answer.stderr);
  push(answer.stdout.trim());
};
const refused = (answer, reason) => {
  assert.notEqual(answer.status ?? answer.code, 0);
  assert.match(answer.stderr ?? answer.output, reason);
};
const check = async (device) => (await run(device, [['Your choice', '2']])).output;
let reserveKey, firstList, firstSeal;

before(() => {
  for (const name of ['repo', 'bin', 'fake']) mkdirSync(join(dir, name));
  cpSync('app', join(repo, 'app'), { recursive: true, filter: (path) => !/\/data\/.|config\.php$/.test(path) });
  cpSync('tools', join(repo, 'tools'), { recursive: true });
  cpSync('composer.json', join(repo, 'composer.json'));
  cpSync('tools/ptl-keys', tool);
  // Never the real GitHub CLI. This one is only signed in if a test wants that.
  writeFileSync(join(dir, 'fake/gh'), `#!/bin/sh\n[ "$1" = auth ] && exec test -e '${dir}/signed-in'\nprintf '%s\\n' "$@" > '${dir}/gh-call'\n`);
  chmodSync(join(dir, 'fake/gh'), 0o755);
  if (process.platform === 'darwin') { // leaves the real clipboard alone, Linux has no such program
    writeFileSync(join(dir, 'fake/pbcopy'), '#!/bin/sh\ncat >/dev/null\n');
    chmodSync(join(dir, 'fake/pbcopy'), 0o755);
  }
  execFileSync('git', ['init', '-q', '--bare', '-b', 'main', origin], { env });
  git('init', '-q', '-b', 'main');
  git('remote', 'add', 'origin', origin);
  version('1.0.0', 'First version');
});
after(() => rmSync(dir, { recursive: true }));

test('does not run from the repository', () => {
  refused(spawnSync('tools/ptl-keys', { cwd: repo, env, encoding: 'utf8' }), /outside the repository/);
});

test('installs a copy and shows changes before replacing it', () => {
  const home = join(dir, 'home');
  const installed = join(home, '.local/bin/ptl-keys');
  const install = (input) => spawnSync('tools/install-ptl-keys', { cwd: repo, env: { ...env, HOME: home }, encoding: 'utf8', input });
  assert.match(install('').stdout, /Installed: /);
  assert.equal(readFileSync(installed, 'utf8'), readFileSync(tool, 'utf8'));
  assert.match(install('').stdout, /already up to date/);

  writeFileSync(installed, '# an older version\n');
  const no = install('no\n');
  assert.equal(no.status, 1);
  assert.match(no.stdout, /-# an older version/);
  assert.equal(readFileSync(installed, 'utf8'), '# an older version\n');
  assert.equal(install('yes\n').status, 0);
  assert.equal(readFileSync(installed, 'utf8'), readFileSync(tool, 'utf8'));
});

test('sets up both keys and publishes the first list', async () => {
  const { output } = await run('mac', [
    ['Your choice', '1'],
    ['New password', 'too short'],
    ['New password', SEAL], ['Once more', 'something different'],
    ['New password', SEAL], ['Once more', SEAL],
    ['New password', SEAL], // the reserve key needs another one
    ['New password', RESERVE], ['Once more', RESERVE],
    ['Done?', (text) => { reserveKey = found(text, 'ptl-reserve-key'); return ''; }],
    ['Paste the reserve key', 'nonsense'],
    ['Paste the reserve key', () => reserveKey], ['Password of the reserve key', SEAL],
    ['Paste the reserve key', () => reserveKey], ['Password of the reserve key', RESERVE],
  ]);
  assert.match(output, /at least 16/);
  assert.match(output, /passwords are different/);
  assert.match(output, /different password for each key/);
  firstList = found(output, 'ptl-list');

  refused(workflow('check-seal', `ptl-seal:1.0.0:${git('rev-parse', 'main')}:AAAA`, join(dir, 'sealed')), /no key list/);
  publishList(firstList);
  assert.equal(git('ls-files', 'keys'), 'keys/keys.sig\nkeys/keys.txt\nkeys/reserve.pub');
  assert.equal(readFileSync(join(repo, 'app/versions/dev/src/reserve.pub'), 'utf8'), readFileSync(join(repo, 'keys/reserve.pub'), 'utf8'));
});

test('never stores the reserve key or an open key', () => {
  for (const name of readdirSync(join(dir, 'mac'))) {
    const content = readFileSync(join(dir, 'mac', name), 'utf8');
    assert.ok(!content.includes(reserveKey.split(':')[1]), name);
    assert.doesNotMatch(content, /PRIVATE KEY/);
  }
  const key = Buffer.from(readFileSync(join(dir, 'mac/seal.key'), 'utf8'), 'base64');
  assert.ok(key.includes(Buffer.from('2a864886f70d01050d', 'hex')), 'encrypted with PBES2');
});

test('refuses the same list again and a list of somebody else', async () => {
  refused(workflow('publish-list', firstList), /already a key list/);
  const theirs = 'their own password 1';
  let key;
  mkdirSync(join(dir, 'empty'));
  execFileSync('git', ['init', '-q', '--bare', '-b', 'main', join(dir, 'empty')], { env });
  git('push', '-q', join(dir, 'empty'), `${git('rev-list', '--max-parents=0', 'main')}:refs/heads/main`);
  env.PTL_REPO = join(dir, 'empty');
  const { output } = await run('thief', [
    ['Your choice', '1'], ['New password', SEAL], ['Once more', SEAL], ['New password', theirs], ['Once more', theirs],
    ['Done?', (text) => { key = found(text, 'ptl-reserve-key'); return ''; }], ['Paste', () => key], ['Password of', theirs],
  ]).finally(() => { env.PTL_REPO = origin; });
  const line = found(output, 'ptl-list');
  refused(workflow('publish-list', line), /not signed with the old one/);
  refused(workflow('publish-list', `${line}:AAAA`), /not signed with the old one/);
  const weak = generateKeyPairSync('ec', { namedCurve: 'P-256' }).publicKey.export({ type: 'spki', format: 'der' }).toString('base64');
  refused(workflow('publish-list', line.replace(/[^:]*$/, weak)), /not a line/);
  assert.equal(git('status', '--porcelain'), '');
});

test('seals a version', async () => {
  firstSeal = await seal('mac');
  release(firstSeal);
  const update = readFileSync(join(dir, 'sealed/update.txt'), 'utf8');
  assert.match(update, /^pass-the-list update 1\nversion 1\.0\.0\ncommit [0-9a-f]{40}\nphp 8\.1\n/);
  assert.equal(update.match(/^entry /gm).length, 7);
  assert.equal(update.match(/^file /gm).length, git('ls-files', 'app/versions/dev').split('\n').length);
  assert.match(await check('mac'), /Key list 1: genuine\n.*: valid\nv1\.0\.0: genuine\n/);
  refused(await run('mac', [['Your choice', '1']]), /already exists/);
});

test('starts the workflow with the GitHub CLI only after asking', async () => {
  version('1.0.1', 'Small change');
  writeFileSync(join(dir, 'signed-in'), '');
  const steps = [['Your choice', '1'], ['Show all changes', 'no'], ['shall', 'yes'], ['Password of the seal key', SEAL]];
  const no = await run('mac', [...steps, ['Start the workflow "Release"', 'no']]);
  assert.match(no.output, /Then paste it here/);
  assert.ok(!existsSync(join(dir, 'gh-call')));

  const { output } = await run('mac', [...steps, ['Start the workflow "Release"', 'yes']]);
  assert.match(output, /Started/);
  assert.equal(readFileSync(join(dir, 'gh-call'), 'utf8'),
    `workflow\nrun\nrelease.yml\n--repo\nhollesse/pass-the-list\n--ref\nmain\n--raw-field\nline=${found(output, 'ptl-seal')}\n`);
  rmSync(join(dir, 'signed-in'));
});

test('refuses a wrong password and an answer other than yes', async () => {
  version('1.1.0', 'Second \u001b[2Kversion');
  const wrong = await run('mac', [['Your choice', '1'], ['Show all', 'yes'], ['shall', 'yes'], ...Array(3).fill(['Password of', RESERVE])]);
  refused(wrong, /Three wrong passwords/);
  assert.match(wrong.output, /\+const VERSION = '1\.1\.0'/);
  assert.ok(!wrong.output.includes('\u001b'), 'texts cannot control the terminal');
  const no = await run('mac', [['Your choice', '1'], ['Show all', 'no'], ['shall', '']]);
  refused(no, /Nothing has been sealed/);
  assert.ok(!no.output.includes('ptl-seal'));
});

test('refuses changed releases', async () => {
  const line = await seal('mac');
  const [, number, commit, signature] = line.split(':');
  const to = join(dir, 'sealed');
  refused(workflow('check-seal', firstSeal.replace(/[^:]*$/, signature), to), /seal is wrong/);
  refused(workflow('check-seal', `ptl-seal:9.0.0:${commit}:${signature}`, to), /different version/);
  refused(workflow('check-seal', `ptl-seal:${number};id:${commit}:${signature}`, to), /not a line/);

  writeFileSync(join(repo, 'app/versions/dev/src/auth.php'), '<?php // changed');
  push('Changed later');
  refused(workflow('check-seal', `ptl-seal:${number}:${git('rev-parse', 'main')}:${signature}`, to), /seal is wrong/);

  git('checkout', '-q', '-b', 'other');
  git('commit', '-q', '--allow-empty', '-m', 'Not on main');
  const other = git('rev-parse', 'HEAD');
  git('checkout', '-q', 'main');
  refused(workflow('check-seal', `ptl-seal:${number}:${other}:${signature}`, to), /not on the branch main/);

  release(line); // the sealed commit itself is still fine, although main has moved on
});

test('does not seal a foreign reserve key', async () => {
  const file = join(repo, 'app/versions/dev/src/reserve.pub');
  const own = readFileSync(file, 'utf8');
  version('1.1.1', 'Harmless');
  writeFileSync(file, `${generateKeyPairSync('ec', { namedCurve: 'P-384' }).publicKey.export({ type: 'spki', format: 'der' }).toString('base64')}\n`);
  push('Key list 1');
  refused(await run('mac', [['Your choice', '1']]), /src\/reserve\.pub\) is not yours/);
  writeFileSync(file, own);
  push('Restored');
});

test('shows the changes even if the history was rewritten', async () => {
  const head = git('rev-parse', 'main');
  git('checkout', '-q', '--orphan', 'rewritten');
  writeFileSync(join(repo, 'app/versions/dev/src/auth.php'), '<?php // hidden change');
  git('add', '-A');
  git('commit', '-qm', 'Harmless');
  git('push', '-qf', 'origin', 'rewritten:main');
  const { output } = await run('mac', [['Your choice', '1'], ['Show all changes', 'yes'], ['shall', 'no']]);
  assert.match(output, /no longer part of the history/);
  assert.match(output, /\+<\?php \/\/ hidden change/);
  git('checkout', '-qf', 'main');
  assert.equal(git('rev-parse', 'HEAD'), head);
  git('push', '-qf', 'origin', 'main');
});

test('seals with a long changelog', async () => {
  const file = join(repo, 'CHANGELOG.md');
  writeFileSync(file, readFileSync(file, 'utf8') + '- another line of an older version\n'.repeat(10000));
  push('Long changelog');
  assert.equal(workflow('check-seal', await seal('mac'), join(dir, 'sealed')).status, 0);
});

test('brings the seal key to another device', async () => {
  const line = found((await run('mac', [['Your choice', '3']])).output, 'ptl-device');
  refused(await run('linux', [['Your choice', '2'], ['Paste the line', line], ['Password of', RESERVE]]), /Wrong password/);
  assert.ok(!existsSync(join(dir, 'linux')));
  const half = line.length / 2;
  await run('linux', [['Your choice', '2'], ['Paste the line', `${line.slice(0, half)}\n${line.slice(half)}`], ['Password of', SEAL]]);
  version('1.2.0', 'Third version');
  release(await seal('linux'));
  assert.match(await check('mac'), /v1\.2\.0: genuine\nv1\.1\.0: genuine\nv1\.0\.0: genuine/);
});

const NEW_SEAL = 'the new seal password';
test('revokes the seal key and keeps the newest genuine version', async () => {
  version('1.3.0', 'Sealed with the stolen key');
  const stolen = await seal('linux');
  const { output } = await run('mac', [
    ['Your choice', '7'], ['Done?', 'yes'], ['Paste the reserve key', reserveKey], ['Password of', RESERVE],
    ['Is this version genuine', 'yes'], ['New password', NEW_SEAL], ['Once more', NEW_SEAL], ['Type REVOKE', 'REVOKE'],
  ]);
  assert.match(output, /NOT sealed on this device/);
  assert.match(await check('mac'), /Key list 2 is not published yet/);
  refused(await run('mac', [['Your choice', '1']]), /not the published one/);
  for (const choice of ['5', '6']) refused(await run('mac', [['Your choice', choice]]), /Publish the newest key list first/);
  publishList(found(output, 'ptl-list'));

  refused(workflow('check-seal', stolen, join(dir, 'sealed')), /not valid any more/);
  assert.match(await check('mac'), /: valid\nv1\.2\.0: genuine, on the key list\nv1\.1\.0: sealed with a key that is not valid/);
  assert.match(await check('linux'), /REPLACED/);
  refused(await run('linux', [['Your choice', '1']]), /not the published one/);
  release(await seal('mac', NEW_SEAL));
  refused(workflow('publish-list', firstList), /already a key list/);
});

test('replaces the reserve key', async () => {
  const password = 'the new reserve password';
  let key;
  const { output } = await run('mac', [
    ['Your choice', '6'], ['Paste', reserveKey], ['Password of', RESERVE],
    ['New password', password], ['Once more', password], ['Done?', (text) => { key = found(text, 'ptl-reserve-key'); return ''; }],
    ['Paste', () => key], ['Password of', password], ['Create key list 3', 'yes'],
  ]);
  assert.match(await check('mac'), /Key list 3 is not published yet/);
  for (const steps of [[['Your choice', '6']], [['Your choice', '7'], ['Done?', 'yes']]]) refused(await run('mac', steps), /Publish the newest key list first/);
  publishList(found(output, 'ptl-list'));
  assert.match(await check('mac'), /Key list 3: genuine\n.*: valid\nv1\.3\.0: genuine\nv1\.2\.0: genuine, on the key list/);
  assert.equal(git('ls-files', 'keys/handover.txt'), 'keys/handover.txt');
  refused(await run('linux', [['Your choice', '2']]), /not signed with your reserve key/);

  const line = found((await run('mac', [['Your choice', '3']])).output, 'ptl-device');
  await run('linux', [['Your choice', '4'], ['Paste the line', line], ['Password of', NEW_SEAL]]);
  assert.match(await check('linux'), /Key list 3: genuine\n.*: valid/);
});

test('notices a list that was changed or taken back', async () => {
  const list = join(repo, 'keys/keys.txt');
  const content = readFileSync(list, 'utf8');
  writeFileSync(list, content.replace('number 3', 'number 4'));
  push('Changed list');
  refused(await run('mac', [['Your choice', '2']]), /not signed with your reserve key/);
  writeFileSync(list, content);
  push('Restored');
  assert.match(await check('mac'), /Key list 3: genuine/);
});

test('asks for the language once and remembers it', async () => {
  const german = await run('mac', [['Language:', '2'], ['Deine Wahl', '2']], '');
  assert.match(german.output, /Schlüsselliste 3: echt/);
  const english = await run('mac', [['Deine Wahl', '8'], ['Sprache:', '1'], ['Your choice', '2']], '');
  assert.match(english.output, /Key list 3: genuine/);
  assert.match((await run('mac', [['Your choice', '']], '')).output, /Seal a version/);
});
