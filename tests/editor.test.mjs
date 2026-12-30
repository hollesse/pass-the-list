// Runs the list editor and the API page in a real browser. Needs playwright-core and Chrome, see CONTRIBUTING.md.
import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { cpSync, mkdtempSync, readFileSync, readdirSync, rmSync } from 'node:fs';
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
const stored = () => data('list-').map((file) => JSON.parse(readFileSync(file, 'utf8').split('\n')[1]));
let server, browser, context, page, dialogs;

before(async () => {
  cpSync('app', dir, { recursive: true, filter: (path) => !/\/data\/.|config\.php$/.test(path) });
  server = spawn(PHP, ['-S', `127.0.0.1:${PORT}`, '-t', dir], { stdio: 'ignore' });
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
  data('list-').forEach((file) => rmSync(file));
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
const paste = (text) => page.$eval('[data-new]', (field, value) => {
  const clipboardData = new DataTransfer();
  clipboardData.setData('text', value);
  field.dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }));
}, text);
const save = () => Promise.all([page.waitForNavigation(), page.click('[value=save-list]')]);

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
  await page.$eval('[data-editor]', (editor) => { editor.dataset.max = 9999; });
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
