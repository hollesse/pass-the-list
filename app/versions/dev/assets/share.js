// Shares a link with the menu of the phone, elsewhere it copies it. Also copies a new token and changes the servings.
const copy = async (text, button, label = button) => {
  try {
    await navigator.clipboard.writeText(text);
    label.textContent = button.dataset.done;
  } catch {
    prompt('', text);
  }
};
document.querySelectorAll('[data-share]').forEach((button) => {
  button.hidden = false;
  button.addEventListener('click', async () => {
    const { share: url, title } = button.dataset;
    if (!navigator.share || !matchMedia('(pointer: coarse)').matches) return copy(url, button, button.querySelector('span'));
    await navigator.share({ title, url }).catch(() => {}); // closed without sharing
  });
});
document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', () => {
  copy(document.getElementById(button.dataset.copy).textContent, button);
}));
// Other servings replace the page, so "back" still leads to where you came from.
document.querySelectorAll('[data-replace]').forEach((link) => link.addEventListener('click', (event) => {
  if (event.ctrlKey || event.metaKey || event.shiftKey) return;
  event.preventDefault();
  location.replace(link.href);
}));
