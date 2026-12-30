// Opens the dialog that belongs to a button, opens the menu on small screens and edits lists and recipes.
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
  document.querySelectorAll('.lang, .choice').forEach((details) => { if (!details.contains(event.target)) details.open = false; });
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
const isRejected = editor && !address.has('message') && document.querySelector('main > .message[role=alert]'); // still shows everything
const isOther = editor && (draft?.id !== editor.elements.id.value || draft.page !== editor.dataset.editor);
if (['listSaved', 'recipeSaved'].includes(address.get('message')) || isRejected || isOther) draft = null;
sessionStorage.removeItem(DRAFT);
if (draft && !editor) {
  if (draft.tried) draft.id = ''; // the list is gone, so it becomes a new one
  sessionStorage.setItem(DRAFT, JSON.stringify({ ...draft, tried: true }));
  location.replace(`./?page=${draft.page ?? 'edit'}${draft.id && `&id=${draft.id}`}`);
}

if (editor) {
  const PARTS = ['amount', 'name', 'note'];
  const pattern = new RegExp(editor.dataset.pattern, 'iu');
  const input = (row, part) => row.querySelector(`[name="${part}s[]"]`);
  let changed = Boolean(isRejected); // warns before entries get lost
  editor.addEventListener('input', () => { changed = true; });

  // Rows with a field for new ones. "read" turns a line into an entry, "fill" writes an entry into a new row.
  const editLines = (name, read, fill) => {
    const section = editor.querySelector(`[data-lines=${name}]`);
    const rows = section.querySelector('.rows');
    const field = section.querySelector('[data-new]');
    const addRow = (entry) => {
      const row = section.querySelector('template').content.cloneNode(true);
      fill(row, entry);
      rows.append(row);
    };
    const add = (lines) => lines.map((line) => line.replace(/\s+/g, ' ').trim()).filter(Boolean)
      .forEach((line) => addRow(read(line, lines.length > 1)));
    const addField = () => {
      add([field.value]);
      field.value = '';
      field.focus();
    };
    const isEntry = (target) => target === field || (rows.contains(target) && target.matches('input, textarea'));
    section.querySelector('[data-add]').addEventListener('click', addField);
    section.addEventListener('keydown', (event) => {
      if (event.key !== 'Enter' || event.isComposing || !isEntry(event.target)) return;
      event.preventDefault();
      if (event.target === field) addField();
      else field.focus();
    });
    section.addEventListener('paste', (event) => {
      const text = event.clipboardData.getData('text');
      if (!isEntry(event.target) || !text.trim().includes('\n')) return;
      if (event.target !== field && event.target.matches('textarea')) return; // stays in this step, new ones would be at the end
      event.preventDefault();
      add(text.split('\n'));
      field.focus();
    });
    section.addEventListener('click', (event) => {
      const button = event.target.closest('[data-remove]');
      if (!button) return;
      button.closest('li').remove();
      field.focus();
    });
    new MutationObserver(() => {
      changed = true;
      field.setCustomValidity(rows.children.length > Number(section.dataset.max) ? section.dataset.tooMany : '');
      field.reportValidity();
    }).observe(rows, { childList: true });
    return { rows, field, addRow };
  };
  const items = editLines('items', (line) => {
    const { amount, count, name = line, note = '' } = line.match(pattern)?.groups ?? {};
    return { amount: amount ?? count ?? '', name, note: note.trim() };
  }, (row, item) => PARTS.forEach((part) => { input(row, part).value = item[part]; }));
  // The page numbers the steps itself, so numbers and bullets of a pasted recipe are left out.
  const steps = editor.querySelector('[data-lines=steps]') && editLines('steps', (line, isPasted) => (isPasted ? line.replace(/^(?:\d+[.)]|[-–•*·])\s+(?=\S)/, '') : line),
    (row, step) => { row.querySelector('textarea').value = step; });

  if (steps) sortRows(steps.rows);

  // The picture of a recipe. It is made smaller here, which also removes data like the place where it was taken.
  const picture = editor.querySelector('[data-picture]');
  const showPicture = async () => {
    const canvas = picture.querySelector('canvas');
    const { value } = editor.elements.image;
    picture.querySelector('[data-clear]').hidden = canvas.hidden = !value;
    if (!value) return;
    let bitmap;
    if (value === 'keep') {
      const image = new Image();
      image.src = picture.dataset.stored;
      await image.decode();
      bitmap = image;
    } else {
      bitmap = await createImageBitmap(new Blob([Uint8Array.from(atob(value), (sign) => sign.charCodeAt(0))]));
    }
    draw(canvas, bitmap, 1400);
  };
  const draw = (canvas, image, max) => {
    const scale = Math.min(1, max / Math.max(image.width, image.height));
    canvas.width = Math.max(1, Math.round(image.width * scale));
    canvas.height = Math.max(1, Math.round(image.height * scale));
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff'; // behind transparent pictures
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
  };
  if (picture) {
    const file = picture.querySelector('[type=file]');
    const problem = picture.querySelector('[role=alert]');
    picture.hidden = false;
    picture.querySelector('[data-choose]').addEventListener('click', () => file.click());
    picture.querySelector('[data-clear]').addEventListener('click', () => {
      editor.elements.image.value = '';
      changed = true;
      showPicture();
      picture.querySelector('[data-choose]').focus();
    });
    file.addEventListener('change', async () => {
      if (!file.files[0]) return;
      try {
        const canvas = document.createElement('canvas');
        draw(canvas, await createImageBitmap(file.files[0]), 1400);
        editor.elements.image.value = canvas.toDataURL('image/jpeg', 0.82).split(',')[1];
        problem.hidden = true;
        await showPicture();
      } catch {
        problem.hidden = false;
      }
      changed = true;
      file.value = ''; // the same file can be chosen again
    });
    if (!draft) showPicture().catch(() => {});
  }

  addEventListener('beforeunload', (event) => {
    if (changed) event.preventDefault();
  });

  // Fields outside the rows, without those that belong to the session.
  const fields = [...editor.elements].filter((field) => field.name && !field.closest('.lines') && !['form', 'id', 'action'].includes(field.name));
  editor.addEventListener('submit', () => {
    changed = false;
    const entries = [...items.rows.children].map((row) => Object.fromEntries(PARTS.map((part) => [part, input(row, part).value])));
    const kept = {
      page: editor.dataset.editor, id: editor.elements.id.value, items: entries, next: items.field.value,
      fields: Object.fromEntries(fields.map((field) => [field.name, field.value])),
      steps: steps && [...steps.rows.querySelectorAll('textarea')].map((step) => step.value), nextStep: steps?.field.value,
    };
    try {
      sessionStorage.setItem(DRAFT, JSON.stringify(kept));
    } catch { // the picture is too large for the browser's storage
      delete kept.fields.image;
      sessionStorage.setItem(DRAFT, JSON.stringify(kept));
    }
  });
  if (draft) {
    fields.forEach((field) => {
      const value = draft.fields[field.name];
      if (value === undefined || (field.options && ![...field.options].some((option) => option.value === value))) return;
      field.value = value;
    });
    items.rows.replaceChildren();
    draft.items.forEach(items.addRow);
    items.field.value = draft.next;
    if (steps) {
      steps.rows.replaceChildren();
      draft.steps.forEach(steps.addRow);
      steps.field.value = draft.nextStep;
    }
    if (picture) {
      if (editor.elements.image.value === 'keep' && !picture.dataset.stored) editor.elements.image.value = '';
      showPicture().catch(() => {});
    }
    editor.querySelector('[data-restored]').hidden = false;
    changed = true;
  }
}

// Finds recipes by their name and ingredients. Every word has to match.
const search = document.querySelector('[data-search]');
if (search) {
  const plain = (text) => text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
  const tiles = [...document.querySelectorAll('[data-words]')].map((tile) => ({ tile, text: plain(tile.dataset.words) }));
  const show = () => {
    const words = plain(search.querySelector('input').value).split(/\s+/);
    tiles.forEach(({ tile, text }) => { tile.hidden = !words.every((word) => text.includes(word)); });
    document.querySelector('[data-no-match]').hidden = tiles.some(({ tile }) => !tile.hidden);
  };
  search.hidden = false;
  search.addEventListener('input', show);
  show(); // the browser keeps what was typed when coming back
}

// Changes the order: drag a row by its grip, or press the arrow keys on it.
function sortRows(rows) {
  const moveRow = (row, to) => {
    const others = [...rows.children].filter((other) => other !== row);
    if (to < 0 || to > others.length) return;
    rows.insertBefore(row, others[to] ?? null);
    row.querySelector('[data-grip]').focus();
  };
  rows.addEventListener('keydown', (event) => {
    const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
    if (!step || !event.target.matches('[data-grip]')) return;
    event.preventDefault();
    const row = event.target.closest('li');
    moveRow(row, [...rows.children].indexOf(row) + step);
  });
  rows.addEventListener('pointerdown', (event) => {
    const grip = event.target.closest('[data-grip]');
    if (!grip || event.button !== 0 || !event.isPrimary) return;
    event.preventDefault(); // selects no text
    grip.focus();
    grip.setPointerCapture(event.pointerId);
    const all = [...rows.children];
    const from = all.indexOf(grip.closest('li'));
    const boxes = all.map((row) => ({ top: row.offsetTop, bottom: row.offsetTop + row.offsetHeight }));
    const gap = all.length > 1 ? boxes[1].top - boxes[0].bottom : 0;
    const space = boxes[from].bottom - boxes[from].top + gap;
    const start = event.clientY + scrollY;
    let y = event.clientY;
    let to = from;
    let frame;
    all[from].classList.add('dragged');
    rows.classList.add('sorting');
    // The rows only move in the page when the drag ends, until then they are shifted.
    const draw = () => {
      const edge = 60;
      if (y < edge && y < event.clientY) scrollBy({ top: -12, behavior: 'instant' });
      if (y > innerHeight - edge && y > event.clientY) scrollBy({ top: 12, behavior: 'instant' });
      const offset = Math.min(Math.max(y + scrollY - start, boxes[0].top - boxes[from].top), boxes.at(-1).bottom - boxes[from].bottom);
      const middle = ({ top, bottom }) => (top + bottom) / 2;
      const isBefore = (box, i) => i < from && boxes[from].top + offset < middle(box);
      const isAfter = (box, i) => i > from && boxes[from].bottom + offset > middle(box);
      to = from - boxes.filter(isBefore).length + boxes.filter(isAfter).length;
      all.forEach((row, i) => {
        const shift = isBefore(boxes[i], i) ? space : isAfter(boxes[i], i) ? -space : 0;
        row.style.setProperty('--card', `${i === from ? offset : shift}px`);
      });
      // The numbers belong to the places, which only move because the texts have different heights.
      const order = boxes.filter((_, i) => i !== from);
      order.splice(to, 0, boxes[from]);
      let top = boxes[0].top;
      order.forEach((box, i) => {
        all[i].style.setProperty('--number', `${top - boxes[i].top}px`);
        top += box.bottom - box.top + gap;
      });
      frame = requestAnimationFrame(draw);
    };
    draw();
    const listeners = new AbortController();
    const end = (isDropped) => {
      cancelAnimationFrame(frame);
      listeners.abort();
      rows.classList.remove('sorting');
      all[from].classList.remove('dragged');
      all.forEach((row) => row.removeAttribute('style'));
      if (isDropped && to !== from) moveRow(all[from], to);
    };
    const on = (name, listener) => addEventListener(name, listener, { signal: listeners.signal });
    on('pointermove', (move) => { if (move.pointerId === event.pointerId) y = move.clientY; });
    on('pointerup', (up) => {
      if (up.pointerId !== event.pointerId) return;
      y = up.clientY;
      cancelAnimationFrame(frame);
      draw();
      end(true);
    });
    on('pointercancel', () => end(false));
    on('keydown', (key) => { if (key.key === 'Escape') end(false); });
  });
}

// Opens every kind of page of a new version before it becomes the active one, and tells the server whether they work.
const trial = document.querySelector('[data-trial]');
if (trial) {
  const secret = `trial=${trial.dataset.trial}`;
  const pages = [`./?page=settings&${secret}`, `./?${secret}`, `../lists/?${secret}`, `../api/lists.php?${secret}`, `../recipes/?${secret}`, `../api/recipes.php?${secret}`, `../assets/?file=ds.css&${secret}`];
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
