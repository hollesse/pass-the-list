// Opens the dialog that belongs to a button, copies a new token and opens the menu on small screens.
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
document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
  const source = document.getElementById(button.dataset.copy);
  try {
    await navigator.clipboard.writeText(source.textContent);
    button.textContent = button.dataset.done;
  } catch {
    getSelection().selectAllChildren(source);
  }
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
});
document.addEventListener('keydown', (event) => {
  if (event.key !== 'Escape' || !menu.classList.contains('open')) return;
  showMenu(false);
  menuButton.focus();
});
