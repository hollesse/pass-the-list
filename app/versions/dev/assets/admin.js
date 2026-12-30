// Opens the dialog that belongs to a button, opens the menu on small screens and edits the entries of a list.
document.querySelectorAll('[data-dialog]').forEach((button) => button.addEventListener('click', () => {
  const dialog = document.getElementById(button.dataset.dialog);
  dialog.querySelector('[name=id]').value = button.dataset.id ?? '';
  const name = dialog.querySelector('[data-name]');
  name.textContent = button.dataset.title ?? '';
  name.parentElement.hidden = !button.dataset.title;
  dialog.showModal();
}));
document.querySelectorAll('dialog').forEach((dialog) => dialog.addEventListener('click', (event) => {
  if (event.target === dialog || event.target.closest('[data-close]')) dialog.close();
}));
const menuButton = document.querySelector('.menu-button');
const menu = document.querySelector('.menu');
const showMenu = (open) => {
  menu.classList.toggle('open', open);
  menuButton.setAttribute('aria-expanded', open);
};
menuButton.addEventListener('click', () => showMenu(!menu.classList.contains('open')));
document.addEventListener('click', (event) => {
  if (!event.target.closest('.nav')) showMenu(false);
  if (!event.target.closest('.lang')) document.querySelector('.lang').open = false;
});
document.addEventListener('keydown', (event) => {
  if (event.key !== 'Escape' || !menu.classList.contains('open')) return;
  showMenu(false);
  menuButton.focus();
});

// The entries are kept while a list is being saved. If that fails, for example because the session has expired, the
// editor opens again with them.
const DRAFT = 'pass-the-list-draft';
const editor = document.querySelector('[data-editor]');
let draft = JSON.parse(sessionStorage.getItem(DRAFT));
const address = new URLSearchParams(location.search);
const isRejected = editor && !address.has('message') && document.querySelector('.message[role=alert]'); // still shows everything
if (address.get('message') === 'listSaved' || isRejected || (editor && draft?.id !== editor.elements.id.value)) draft = null;
sessionStorage.removeItem(DRAFT);
if (draft && !editor) {
  if (draft.tried) draft.id = ''; // the list is gone, so it becomes a new one
  sessionStorage.setItem(DRAFT, JSON.stringify({ ...draft, tried: true }));
  location.replace(`./?page=edit${draft.id && `&id=${draft.id}`}`);
}

if (editor) {
  const PARTS = ['amount', 'name', 'note'];
  const pattern = new RegExp(editor.dataset.pattern, 'iu');
  const rows = editor.querySelector('.rows');
  const field = editor.querySelector('[data-new]');
  const isEntry = (input) => input === field || rows.contains(input);
  const input = (row, part) => row.querySelector(`[name="${part}s[]"]`);
  const addRow = (item) => {
    const row = editor.querySelector('template').content.cloneNode(true);
    PARTS.forEach((part) => { input(row, part).value = item[part]; });
    rows.append(row);
  };
  const add = (lines) => lines.map((line) => line.replace(/\s+/g, ' ').trim()).filter(Boolean).forEach((line) => {
    const { amount, count, name = line, note = '' } = line.match(pattern)?.groups ?? {};
    addRow({ amount: amount ?? count ?? '', name, note: note.trim() });
  });
  const addField = () => {
    add([field.value]);
    field.value = '';
    field.focus();
  };
  editor.querySelector('[data-add]').addEventListener('click', addField);
  editor.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || event.isComposing || !isEntry(event.target)) return;
    event.preventDefault();
    if (event.target === field) addField();
    else field.focus();
  });
  editor.addEventListener('paste', (event) => {
    const text = event.clipboardData.getData('text');
    if (!isEntry(event.target) || !text.trim().includes('\n')) return;
    event.preventDefault();
    add(text.split('\n'));
    field.focus();
  });
  editor.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove]');
    if (!button) return;
    button.closest('li').remove();
    field.focus();
  });

  // Warns before entries get lost, and if there are too many.
  let changed = Boolean(isRejected);
  editor.addEventListener('input', () => { changed = true; });
  new MutationObserver(() => {
    changed = true;
    field.setCustomValidity(rows.children.length > Number(editor.dataset.max) ? editor.dataset.tooMany : '');
    field.reportValidity();
  }).observe(rows, { childList: true });
  addEventListener('beforeunload', (event) => {
    if (changed) event.preventDefault();
  });

  const { id, title, days, language } = editor.elements;
  editor.addEventListener('submit', () => {
    changed = false;
    const items = [...rows.children].map((row) => Object.fromEntries(PARTS.map((part) => [part, input(row, part).value])));
    sessionStorage.setItem(DRAFT, JSON.stringify({
      id: id.value, title: title.value, days: days.value, language: language.value, items, next: field.value,
    }));
  });
  if (draft) {
    title.value = draft.title;
    language.value = draft.language;
    if ([...days.options].some((option) => option.value === draft.days)) days.value = draft.days;
    rows.replaceChildren();
    draft.items.forEach(addRow);
    field.value = draft.next;
    editor.querySelector('[data-restored]').hidden = false;
    changed = true;
  }
}

// Opens every kind of page of a new version before it becomes the active one, and tells the server whether they work.
const trial = document.querySelector('[data-trial]');
if (trial) {
  const secret = `trial=${trial.dataset.trial}`;
  const pages = [`./?page=settings&${secret}`, `./?${secret}`, `../lists/?${secret}`, `../api/lists.php?${secret}`, `../assets/?file=ds.css&${secret}`];
  Promise.all(pages.map((page) => fetch(page, { signal: AbortSignal.timeout(30000) }).then((answer) => answer.status < 500, () => false)))
    .then((works) => {
      trial.elements.works.value = works.every(Boolean) ? 'yes' : 'no';
      trial.submit();
    });
}
document.querySelector('[data-install]')?.addEventListener('submit', (event) => {
  const button = event.submitter;
  button.textContent = event.target.dataset.install;
  setTimeout(() => { button.disabled = true; }); // after the form has been sent with its value
});
