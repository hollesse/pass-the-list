// Runs the editors, the API page and an update in a real browser. Needs playwright-core and Chrome, see CONTRIBUTING.md.
import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { createHash, generateKeyPairSync, sign } from 'node:crypto';
import { cpSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, beforeEach, test } from 'node:test';

const { chromium } = createRequire(join(process.cwd(), 'package.json'))('playwright-core');
const PHP = process.env.PHP ?? 'php';
const PORT = process.env.PORT ?? '8765';
const ADMIN = `http://127.0.0.1:${PORT}/admin/`;
const dir = mkdtempSync(join(tmpdir(), 'pass-the-list-'));
const data = (start) => readdirSync(join(dir, 'data')).filter((name) => name.startsWith(start)).map((name) => join(dir, 'data', name));
const stored = (kind = 'list') => data(`${kind}-`).map((file) => JSON.parse(readFileSync(file, 'utf8').split('\n')[1]));
let server, browser, context, page, dialogs;

before(async () => {
  cpSync('app', dir, { recursive: true, filter: (path) => !/\/data\/.|config\.php$/.test(path) });
  server = spawn(PHP, ['-d', 'opcache.enable=0', '-S', `127.0.0.1:${PORT}`, '-t', dir], { stdio: 'ignore' });
  for (let i = 0; i < 100 && !await fetch(ADMIN).catch(() => null); i++) await new Promise((done) => setTimeout(done, 50));
  browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : { channel: 'chrome' });
  context = await browser.newContext({ locale: 'en-US' });
  const setup = await context.newPage();
  await setup.goto(ADMIN);
  await setup.fill('[name=code]', readFileSync(join(dir, 'data/setup-code.php'), 'utf8'));
  await signIn(setup);
  await setup.close();
});
after(async () => {
  await browser?.close();
  server.kill();
  rmSync(dir, { recursive: true });
});
beforeEach(async () => {
  ['list-', 'recipe-', 'image-'].flatMap(data).forEach((file) => rmSync(file));
  await page?.close();
  page = await context.newPage();
  dialogs = [];
  page.on('dialog', (dialog) => { dialogs.push(dialog.type()); dialog.accept(); });
  page.on('pageerror', (error) => assert.fail(error));
  await page.goto(`${ADMIN}?page=edit`);
});

const signIn = async (on) => {
  await on.fill('[name=user]', 'jo');
  await on.fill('[name=password]', 'a-long-password');
  await on.click('button.primary');
  await on.waitForSelector('.menu');
};
const rows = () => page.$$eval('.rows li', (all) => all.map((row) => [...row.querySelectorAll('input')].map((input) => input.value)));
const type = async (line) => {
  await page.fill('[data-new]', line);
  await page.press('[data-new]', 'Enter');
};
const paste = (text, into = '[data-new]') => page.$eval(into, (field, value) => {
  const clipboardData = new DataTransfer();
  clipboardData.setData('text', value);
  field.dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }));
}, text);
const save = (what = 'list') => Promise.all([page.waitForNavigation(), page.click(`[value=save-${what}]`)]);

test('reads every line like the server', async () => {
  const cases = JSON.parse(execFileSync(PHP, ['-r', `
    require 'tests/bootstrap.php';
    require 'tests/Unit/ListsTest.php';
    $lines = array_column(ListsTest::typedLines(), 0);
    foreach (array_merge(...array_merge(...array_values(UNITS))) as $unit) {
        $lines[] = "2 $unit Test (new)";
    }
    echo json_encode(array_map(fn ($line) => [$line, parseLine($line)], $lines));
  `]));
  assert.ok(cases.length > 200);
  await page.$eval('[data-lines=items]', (lines) => { lines.dataset.max = 9999; });
  await paste(cases.map(([line]) => line).join('\n'));
  assert.deepEqual(await rows(), cases.map(([, item]) => [item.amount, item.name, item.note]));
});

test('adds, corrects, removes and saves entries', async () => {
  await page.fill('[name=title]', 'Barbecue');
  await type('2 cans beans (black)');
  await type('6 eggs');
  await page.fill('[data-new]', 'Milk');
  await page.click('[data-add]');
  assert.deepEqual(await rows(), [['2 cans', 'beans', 'black'], ['6', 'eggs', ''], ['', 'Milk', '']]);
  assert.equal(await page.inputValue('[data-new]'), '');

  await page.click('.rows li:nth-child(2) [data-remove]');
  await page.fill('.rows li:nth-child(2) [name="notes[]"]', 'oat');
  await page.fill('[data-new]', '1 l juice');
  await save();
  assert.deepEqual(dialogs, []);
  assert.deepEqual(stored()[0].items, [
    { name: 'beans', amount: '2 cans', note: 'black' },
    { name: 'Milk', amount: '', note: 'oat' },
    { name: 'juice', amount: '1 l', note: '' },
  ]);
  await page.goto(`${ADMIN}?page=edit`);
  assert.deepEqual(await rows(), [], 'A saved list does not come back');
});

const STEPS = '[data-lines=steps]';
const steps = () => page.$$eval(`${STEPS} li textarea`, (all) => all.map((step) => step.value));

test('adds, sorts, removes and saves steps of a recipe', async () => {
  await page.goto(`${ADMIN}?page=edit-recipe`);
  await page.fill('[name=title]', 'Soup');
  await type('1 leek');
  await page.setViewportSize({ width: 1280, height: 1600 }); // nothing scrolls while dragging
  await page.fill(`${STEPS} [data-new]`, '2. stays as typed');
  await page.press(`${STEPS} [data-new]`, 'Enter');
  await paste('1. Cut\n\n2) Cook 5 minutes\n- Serve\n3 eggs go in last', `${STEPS} [data-new]`);
  assert.deepEqual(await steps(), ['2. stays as typed', 'Cut', 'Cook 5 minutes', 'Serve', '3 eggs go in last']);
  assert.deepEqual(await rows().then((all) => all.length), 1 + 5, 'items and steps do not mix');

  await page.click(`${STEPS} li:nth-child(1) [data-remove]`);
  const grip = (row) => page.locator(`${STEPS} li:nth-child(${row}) [data-grip]`);
  await grip(3).press('ArrowUp');
  await page.keyboard.press('ArrowUp'); // the grip keeps the focus
  await page.keyboard.press('ArrowUp');
  assert.deepEqual(await steps(), ['Serve', 'Cut', 'Cook 5 minutes', '3 eggs go in last']);
  const drag = async (from, to, isDropped = true) => {
    await grip(from).scrollIntoViewIfNeeded();
    const [start, end] = [await grip(from).boundingBox(), await grip(to).boundingBox()];
    await page.mouse.move(start.x + 10, start.y + 20);
    await page.mouse.down();
    await page.mouse.move(end.x + 10, end.y + 20, { steps: 5 });
    if (!isDropped) await page.keyboard.press('Escape');
    await page.mouse.up();
  };
  await drag(1, 3);
  assert.deepEqual(await steps(), ['Cut', 'Cook 5 minutes', 'Serve', '3 eggs go in last']);
  await drag(4, 1);
  assert.deepEqual(await steps(), ['3 eggs go in last', 'Cut', 'Cook 5 minutes', 'Serve']);
  await drag(1, 2, false);
  assert.deepEqual(await steps(), ['3 eggs go in last', 'Cut', 'Cook 5 minutes', 'Serve'], 'Escape cancels');
  await drag(1, 4);

  // At the edge of a small screen the page scrolls along.
  await page.setViewportSize({ width: 1280, height: 400 });
  await grip(4).evaluate((button) => button.scrollIntoView({ block: 'center', behavior: 'instant' }));
  const box = await grip(4).boundingBox();
  await page.mouse.move(box.x + 10, box.y + 20);
  await page.mouse.down();
  await page.mouse.move(box.x + 10, 5, { steps: 5 });
  await page.waitForFunction(() => scrollY < 100);
  await page.mouse.up();
  assert.deepEqual(await steps(), ['3 eggs go in last', 'Cut', 'Cook 5 minutes', 'Serve']);
  await grip(1).press('ArrowDown');
  for (let i = 0; i < 2; i++) await page.keyboard.press('ArrowDown');
  await page.fill(`${STEPS} [data-new]`, 'Enjoy');
  await save('recipe');
  assert.deepEqual(stored('recipe')[0].steps, ['Cut', 'Cook 5 minutes', 'Serve', '3 eggs go in last', 'Enjoy']);
});

test('says when there are too many entries and keeps them', async () => {
  await page.fill('[name=title]', 'Long');
  await paste(Array.from({ length: 201 }, (_, i) => `Item ${i}`).join('\n'));
  assert.equal((await rows()).length, 201);
  assert.match(await page.$eval('[data-new]', (field) => field.validationMessage), /At most 200/);

  await page.click('.rows li:first-child [data-remove]');
  await save();
  assert.equal(stored()[0].items.length, 200);
});

test('warns before entries get lost, also after a rejected save', async () => {
  await page.click('.menu a');
  assert.deepEqual(dialogs, []);

  await page.goto(`${ADMIN}?page=edit`);
  await page.fill('[name=title]', ' ');
  await type('Milk');
  await save();
  assert.equal(await page.locator('[role=alert]').count(), 1);
  assert.deepEqual(await rows(), [['', 'Milk', '']]);
  await page.click('h1'); // browsers only warn after an interaction
  await page.click('.menu a');
  await page.waitForSelector('[data-dialog], .menu');
  assert.deepEqual(dialogs, ['beforeunload']);
});

for (const existing of [false, true]) {
  test(`brings ${existing ? 'changes' : 'a new list'} back after signing in again`, async () => {
    if (existing) {
      await page.fill('[name=title]', 'Before');
      await type('Bread');
      await save();
      await page.click('a[href*="page=edit&id="]');
    }
    await page.fill('[name=title]', 'Dinner');
    await type('2 l Milk (oat)');
    await page.fill('[data-new]', 'Eggs');
    await page.selectOption('[name=days]', '30');
    await page.selectOption('[name=language]', 'de');
    data('session-').forEach((file) => rmSync(file));
    await save();
    assert.match(await page.textContent('[role=alert]'), /sign in again/);

    await signIn(page);
    await page.waitForSelector('[data-restored]:not([hidden])');
    assert.deepEqual(await rows(), [...(existing ? [['', 'Bread', '']] : []), ['2 l', 'Milk', 'oat']]);
    await save();
    assert.equal(stored().length, 1);
    const [list] = stored();
    assert.deepEqual([list.title, list.language, list.items.at(-1).name], ['Dinner', 'de', 'Eggs']);
    assert.ok(list.expires > Date.now() / 1000 + 29 * 86400);
  });
}

test('keeps the entries of a list that has disappeared', async () => {
  await page.fill('[name=title]', 'Before');
  await type('Bread');
  await save();
  await page.click('a[href*="page=edit&id="]');
  await type('Milk');
  data('session-').forEach((file) => rmSync(file));
  data('list-').forEach((file) => rmSync(file));
  await save();
  await signIn(page);
  await page.waitForSelector('[data-restored]:not([hidden])');
  await save();
  assert.deepEqual(stored()[0].items.map((item) => item.name), ['Bread', 'Milk']);
});

test('makes the picture of a recipe smaller and keeps everything when the session has expired', async () => {
  await page.goto(`${ADMIN}?page=edit-recipe`);
  const png = Buffer.from(await page.evaluate(() => {
    const canvas = Object.assign(document.createElement('canvas'), { width: 2800, height: 1400 });
    canvas.getContext('2d').fillRect(0, 0, 2000, 1400);
    return canvas.toDataURL('image/png').split(',')[1];
  }), 'base64');
  const choose = (buffer, name = 'dish.png') => page.setInputFiles('[type=file]', { name, mimeType: 'image/png', buffer });
  await choose(Buffer.from('no picture'));
  await page.waitForSelector('[data-picture] [role=alert]:not([hidden])');
  await choose(png);
  await page.waitForSelector('[data-picture] canvas:not([hidden])');
  assert.equal(await page.locator('[data-picture] [role=alert]').isVisible(), false);
  await page.fill('[name=title]', 'Soup');
  await page.fill('[name=servings]', '6');
  await type('1 leek');
  await paste('Cut\nCook', `${STEPS} [data-new]`);
  await page.fill(`${STEPS} [data-new]`, 'Serve');
  data('session-').forEach((file) => rmSync(file));
  await save('recipe');
  await signIn(page);
  await page.waitForSelector('[data-restored]:not([hidden])');
  await page.waitForSelector('[data-picture] canvas:not([hidden])');
  await save('recipe');
  const [recipe] = stored('recipe');
  assert.deepEqual([recipe.title, recipe.servings, recipe.steps], ['Soup', 6, ['Cut', 'Cook', 'Serve']]);
  const { width, height } = await page.$eval('.photo', (photo) => photo.decode().then(() => ({ width: photo.naturalWidth, height: photo.naturalHeight })));
  assert.deepEqual([width, height], [1400, 700]);

  await page.click('a[href*="edit-recipe"]');
  await page.waitForSelector('[data-picture] canvas:not([hidden])');
  await page.click('[data-clear]');
  await save('recipe');
  assert.equal(data('image-').length, 0);
});

test('turns the link of a recipe on and off', async () => {
  await page.goto(`${ADMIN}?page=edit-recipe`);
  await page.fill('[name=title]', 'Soup');
  await type('Carrots');
  await save('recipe');
  assert.equal(await page.locator('[data-share]').count(), 0);
  const choose = async (value) => {
    await page.click('.choice summary');
    await Promise.all([page.waitForNavigation(), page.click(`[value=${value}]`)]);
  };
  await choose('share-recipe');
  assert.equal(stored('recipe')[0].shared, true);
  assert.equal((await fetch(await page.getAttribute('[data-share]', 'data-share'))).status, 200);
  await choose('unshare-recipe');
  assert.equal(stored('recipe')[0].shared, false);
  assert.equal(await page.locator('[data-share]').count(), 0);
  await page.click('.choice summary');
  assert.ok(await page.locator('.choice form').isVisible());
  await page.mouse.click(4, 600); // next to it
  assert.equal(await page.locator('.choice form').isVisible(), false);
});

test('finds recipes by words from their names and ingredients', async () => {
  for (const [title, item] of [['Crème brûlée', 'Eggs'], ['Soup', 'Carrots']]) {
    await page.goto(`${ADMIN}?page=edit-recipe`);
    await page.fill('[name=title]', title);
    await type(item);
    await save('recipe');
  }
  await page.goto(`${ADMIN}?page=recipes`);
  const found = async (words) => {
    await page.fill('[type=search]', words);
    return page.$$eval('.tiles li:not([hidden]) h3', (all) => all.map((title) => title.textContent));
  };
  assert.deepEqual(await found('BRULEE egg'), ['Crème brûlée']);
  assert.deepEqual(await found('carrot'), ['Soup']);
  assert.deepEqual(await found('soup egg'), []);
  assert.ok(await page.locator('[data-no-match]').isVisible());
  assert.equal((await found('')).length, 2);
});

test('tries out the API with a token', async () => {
  await page.goto(`${ADMIN}?page=tokens`);
  await page.fill('[name=name]', 'Test');
  await page.click('[value=create-token]');
  const token = await page.textContent('#token');
  await page.goto(`${ADMIN}?page=api`);
  const send = async (id) => {
    await page.click(`#${id} [data-request] .actions button`);
    await page.waitForFunction((name) => !document.querySelector(`#${name} [data-request] .actions button`).disabled, id);
    return page.textContent(`#${id} [data-answer] .label`);
  };
  await page.click('#createList > summary');
  assert.match(await send('createList'), /^401/);
  await page.fill('[data-token]', token);
  assert.match(await send('createList'), /^201/);
  const { id } = JSON.parse(await page.textContent('#createList [data-answer] code'));
  assert.equal(stored()[0].title, 'Groceries');

  await page.selectOption('#createList select', { index: 1 });
  await page.fill('#createList textarea', (await page.inputValue('#createList textarea')).replace('Milk', "Jo's milk"));
  assert.match(await page.textContent('#createList [data-command]'), /-H 'Authorization: Bearer TOKEN'[\s\S]*Jo'\\''s milk/);
  assert.ok(!(await page.content()).includes(token), 'the token is never shown');
  await page.fill('#createList textarea', '{');
  assert.match(await send('createList'), /^400/);

  await page.click('#deleteList > summary');
  await page.fill('#deleteList [name=id]', id);
  assert.match(await send('deleteList'), /^204/);
  assert.equal(stored().length, 0);
});

test('installs an update and refuses one that does not work', async () => {
  const [reserve, seal] = [1, 2].map(() => generateKeyPairSync('ec', { namedCurve: 'P-384' }));
  const key = (pair) => pair.publicKey.export({ type: 'spki', format: 'der' }).toString('base64');
  const signature = (pair, text) => sign('sha384', Buffer.from(text), pair.privateKey).toString('base64');
  const hash = (content) => createHash('sha384').update(content).digest('hex');
  const files = {};
  const publish = (version, change = {}) => {
    const source = join(dir, 'versions/dev');
    const contents = {};
    for (const entry of readdirSync(source, { recursive: true, withFileTypes: true }).filter((found) => found.isFile())) {
      const path = join(entry.parentPath ?? entry.path, entry.name).slice(source.length + 1);
      const content = readFileSync(join(source, path));
      contents[path] = path === 'src/app.php' ? Buffer.from(String(content).replace(/VERSION = '.*'/, `VERSION = '${version}'`)) : content;
      if (change[path]) contents[path] = Buffer.from(change[path]);
    }
    const entries = ['start.php', 'admin/index.php', 'api/lists.php', 'api/recipes.php', 'assets/index.php', 'lists/index.php', 'recipes/index.php'];
    const text = `pass-the-list update 1\nversion ${version}\ncommit ${'0'.repeat(40)}\nphp 8.1\n${
      Object.entries(contents).map(([path, content]) => `file ${hash(content)} ${path}\n`).join('')}${
      entries.map((path) => `entry ${hash(readFileSync(join(dir, path)))} ${path}\n`).join('')}`;
    const zip = join(dir, 'data/release.zip');
    execFileSync(PHP, ['-r', `
      $zip = new ZipArchive();
      $zip->open($argv[1], ZipArchive::CREATE | ZipArchive::OVERWRITE);
      foreach (json_decode(stream_get_contents(STDIN), true) as $path => $content) {
          $zip->addFromString("pass-the-list/versions/$argv[2]/$path", base64_decode($content));
      }
      $zip->close();`, '--', zip, version], { input: JSON.stringify(Object.fromEntries(Object.entries(contents).map(([path, content]) => [path, content.toString('base64')]))) });
    files[`/releases/download/v${version}/pass-the-list-v${version}.zip`] = readFileSync(zip);
    rmSync(zip);
    files['/releases/latest/download/update.txt'] = files[`/releases/download/v${version}/update.txt`] = text;
    files['/releases/latest/download/update.sig'] = files[`/releases/download/v${version}/update.sig`] = signature(seal, text);
    files['/releases.atom'] = `<link rel="alternate" href="${hub}/releases/tag/v${version}"/>`;
  };
  const github = createServer((request, answer) => {
    answer.statusCode = files[request.url] === undefined ? 404 : 200;
    answer.end(files[request.url]);
  });
  await new Promise((done) => github.listen(0, '127.0.0.1', done));
  const hub = `http://127.0.0.1:${github.address().port}`;
  try {
    const list = `pass-the-list keys 1\nnumber 1\ndate 2027-01-31\nkey ${key(seal)}\n`;
    files['/keys/keys.txt'] = list;
    files['/keys/keys.sig'] = signature(reserve, list);
    writeFileSync(join(dir, 'versions/dev/src/reserve.pub'), `${key(reserve)}\n`);
    const updater = join(dir, 'versions/dev/src/update.php');
    writeFileSync(updater, readFileSync(updater, 'utf8')
      .replace('https://raw.githubusercontent.com/hollesse/pass-the-list/main', hub)
      .replaceAll('https://github.com/hollesse/pass-the-list', hub)
      .replace("UPDATE_PROTOCOL = 'https'", "UPDATE_PROTOCOL = 'http'"));
    const install = async () => {
      await page.goto(`${ADMIN}?page=settings`);
      await page.click('[value=search-update]');
      await page.fill('[data-install] [name=password]', 'a-long-password');
      await page.click('[value=install-update]');
      await page.waitForSelector('main > p.message');
      return page.textContent('main');
    };

    publish('98.0.0', { 'list.php': '<?php this does not work' });
    const failed = await install();
    assert.match(failed, /The new version does not work/);
    assert.doesNotMatch(failed, /Version 98/);

    publish('99.0.0');
    const text = await install();
    assert.match(text, /The update is installed\./);
    assert.match(text, /Version 99\.0\.0/);
    assert.match(readFileSync(join(dir, 'current.php'), 'utf8'), /\n99\.0\.0\n$/);
    assert.deepEqual(readdirSync(join(dir, 'versions')).filter((name) => name[0] !== '.').sort(), ['99.0.0', 'dev']);
  } finally {
    github.close();
  }
});
