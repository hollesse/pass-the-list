// Sends the requests of the page "API" and shows them as a command. The token stays in the field, it is not stored.
const token = document.querySelector('[data-token]');
const quote = (text) => `'${text.replaceAll("'", "'\\''")}'`;

document.querySelectorAll('[data-request]').forEach((form) => {
  const { request: method, url, address, public: isPublic } = form.dataset;
  const body = form.querySelector('[data-body]');
  const answer = form.querySelector('[data-answer]');
  const [title, content] = [answer.querySelector('.label'), answer.querySelector('code')];
  const query = () => {
    const values = [...form.querySelectorAll('[data-parameter]')].map((field) => [field.name, field.value.trim()]);
    return values.length ? `?${new URLSearchParams(values)}` : '';
  };
  const showCommand = () => {
    const parts = [`curl ${quote(address + query())}`];
    if (method !== 'GET' && !body) parts.push(`-X ${method}`);
    if (!isPublic) parts.push("-H 'Authorization: Bearer TOKEN'");
    if (body) parts.push("-H 'Content-Type: application/json'", `-d ${quote(body.value)}`);
    form.querySelector('[data-command]').textContent = parts.join(' \\\n  ');
  };
  form.querySelector('[data-examples]')?.addEventListener('change', (event) => { body.value = event.target.value; });
  form.addEventListener('input', showCommand);
  showCommand();

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = form.querySelector('button');
    button.disabled = true;
    const headers = isPublic ? {} : { Authorization: `Bearer ${token.value.trim()}` };
    if (body) headers['Content-Type'] = 'application/json';
    try {
      const response = await fetch(url + query(), { method, headers, body: body?.value, credentials: 'omit' });
      const text = await response.text();
      title.textContent = `${response.status} ${response.statusText}`;
      content.textContent = /json/.test(response.headers.get('Content-Type')) ? JSON.stringify(JSON.parse(text), null, 2) : text;
    } catch {
      title.textContent = answer.dataset.failed;
      content.textContent = '';
    }
    content.parentElement.hidden = content.textContent === '';
    answer.hidden = false;
    button.disabled = false;
  });
});
