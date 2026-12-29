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

const editor = document.querySelector('[data-editor]');
if (editor) {
  const rows = editor.querySelector('.rows');
  const field = editor.querySelector('[data-new]');
  const add = (lines) => lines.map((line) => line.trim()).filter(Boolean).forEach((line) => {
    if (rows.children.length >= Number(editor.dataset.max)) return;
    const row = editor.querySelector('template').content.cloneNode(true);
    row.querySelector('input').value = line;
    rows.append(row);
  });
  const addField = () => {
    add([field.value]);
    field.value = '';
    field.focus();
  };
  editor.querySelector('[data-add]').addEventListener('click', addField);
  editor.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || event.isComposing || event.target.name !== 'items[]') return;
    event.preventDefault();
    if (event.target === field) addField();
    else field.focus();
  });
  editor.addEventListener('paste', (event) => {
    const text = event.clipboardData.getData('text');
    if (event.target.name !== 'items[]' || !text.trim().includes('\n')) return;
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

  // Warns before entries get lost.
  let changed = false;
  editor.addEventListener('input', () => { changed = true; });
  new MutationObserver(() => { changed = true; }).observe(rows, { childList: true });
  editor.addEventListener('submit', () => { changed = false; });
  addEventListener('beforeunload', (event) => {
    if (changed) event.preventDefault();
  });
}
