// Asks before a list is deleted.
const dialog = document.querySelector('dialog');
document.querySelectorAll('[data-delete]').forEach((button) => button.addEventListener('click', () => {
  dialog.querySelector('[name=id]').value = button.dataset.delete;
  dialog.querySelector('[data-name]').textContent = button.dataset.title;
  dialog.showModal();
}));
dialog?.addEventListener('click', (event) => {
  if (event.target === dialog || event.target.closest('[data-close]')) dialog.close();
});
