// Opens the dialog that belongs to a button and copies a new token.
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
