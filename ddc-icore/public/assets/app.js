// heightAuto off keeps the sign-in page layout still while a popup is open.
const swalBase = { heightAuto: false, confirmButtonColor: '#0f766e' };

// The unit list depends on the chosen measurement.
function fillUnits(form) {
  const unit = form.querySelector('select[data-units]');
  if (!unit) return;
  const list = JSON.parse(unit.dataset.units)[form.querySelector('[name="measurement_type"]').value] || [];
  unit.replaceChildren(new Option('-- Select Unit --', ''), ...list.map((u) => new Option(u, u)));
}
document.addEventListener('change', (ev) => {
  if (ev.target.name === 'measurement_type') fillUnits(ev.target.form);
});

// Dialogs: copy the button's data-* values into the dialog's fields.
document.addEventListener('click', (ev) => {
  const opener = ev.target.closest('[data-open]');
  if (opener) {
    const dlg = document.getElementById(opener.dataset.open);
    dlg.querySelector('form').reset();
    fillUnits(dlg.querySelector('form'));
    for (const el of dlg.querySelectorAll('input[name], select[name], textarea[name]')) {
      if (el.name === 'csrf' || el.name === 'action') continue;
      if (el.name === 'id') el.value = opener.dataset.id || '';
      else if (el.name in opener.dataset) el.value = opener.dataset[el.name];
      if (el.name === 'measurement_type') fillUnits(el.form);
    }
    dlg.querySelector('[data-text="label"]').textContent = opener.dataset.label || '';
    dlg.showModal();
  }
  if (ev.target.closest('[data-close]')) ev.target.closest('dialog').close();
  const reveal = ev.target.closest('[data-reveal]');
  if (reveal) {
    const input = reveal.parentElement.querySelector('input');
    input.type = input.type === 'password' ? 'text' : 'password';
    reveal.textContent = input.type === 'password' ? 'Show' : 'Hide';
  }
});

// Sign-in page: show/hide password and the "Forgot password?" note.
document.addEventListener('click', (ev) => {
  const eye = ev.target.closest('[data-eye]');
  if (eye) {
    const input = eye.parentElement.querySelector('input');
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    eye.setAttribute('aria-pressed', show);
    eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  }
  const info = ev.target.closest('[data-info]');
  if (info) Swal.fire({ ...swalBase, icon: 'info', titleText: 'Forgot password?', text: info.dataset.info });
});

// Sign-in page: Caps Lock warning and a busy state while signing in.
const loginForm = document.querySelector('.login-card');
if (loginForm) {
  const caps = loginForm.querySelector('.caps');
  const pass = loginForm.querySelector('#password');
  for (const type of ['keydown', 'keyup']) {
    pass.addEventListener(type, (ev) => { caps.hidden = !ev.getModifierState?.('CapsLock'); });
  }
  pass.addEventListener('blur', () => { caps.hidden = true; });
  loginForm.addEventListener('submit', () => {
    loginForm.classList.add('busy');
    loginForm.querySelector('.login-btn span').textContent = 'Signing in…';
  });
}

// Confirm where asked (sign out), and stop double submits.
document.addEventListener('submit', (ev) => {
  const form = ev.target;
  if (form.method !== 'post') return;
  if (form.dataset.confirm) {
    ev.preventDefault();
    Swal.fire({
      ...swalBase,
      icon: 'question',
      titleText: 'Sign out?',
      text: form.dataset.confirm,
      showCancelButton: true,
      confirmButtonText: 'Yes, sign out',
      cancelButtonText: 'Stay signed in',
      focusCancel: true,
    }).then((result) => { if (result.isConfirmed) form.submit(); });
    return;
  }
  if (form.dataset.sent) ev.preventDefault();
  form.dataset.sent = '1';
});

// Server messages: greeting after sign in, a corner toast for success, a dialog for errors.
async function showMessages() {
  const holder = document.getElementById('flash-data');
  if (!holder) return;
  for (const [type, message] of JSON.parse(holder.dataset.messages)) {
    if (type === 'welcome') {
      await Swal.fire({ ...swalBase, icon: 'success', titleText: message, text: `Welcome to ${holder.dataset.app}.`, timer: 3000, timerProgressBar: true });
    } else if (type === 'error') {
      await Swal.fire({ ...swalBase, icon: 'error', titleText: 'Please check', text: message });
    } else {
      await Swal.fire({ toast: true, position: 'top-end', icon: 'success', titleText: message, showConfirmButton: false, timer: 3000, timerProgressBar: true });
    }
  }
}
showMessages();

document.querySelectorAll('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));

// Tables: search, sort, paging.
document.querySelectorAll('[data-table]').forEach((box) => {
  const body = box.querySelector('tbody');
  const search = box.querySelector('[data-search]');
  const pager = box.querySelector('[data-pager]');
  const all = [...body.rows];
  const size = 15;
  let page = 0;

  function render() {
    const q = (search?.value || '').toLowerCase();
    const rows = all.filter((r) => [...r.cells].filter((c) => !c.classList.contains('row-actions'))
      .some((c) => c.textContent.toLowerCase().includes(q)));
    const pages = Math.max(1, Math.ceil(rows.length / size));
    page = Math.min(page, pages - 1);
    body.replaceChildren(...rows.slice(page * size, (page + 1) * size));
    pager.replaceChildren();
    if (!all.length) return;
    const info = document.createElement('span');
    info.textContent = rows.length ? `Showing ${page * size + 1}–${Math.min(rows.length, (page + 1) * size)} of ${rows.length}` : 'No matches';
    pager.append(info);
    for (const [label, step] of [['‹ Previous', -1], ['Next ›', 1]]) {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'btn small'; b.textContent = label;
      b.disabled = page + step < 0 || page + step >= pages;
      b.onclick = () => { page += step; render(); };
      pager.append(b);
    }
  }
  search?.addEventListener('input', () => { page = 0; render(); });
  box.querySelectorAll('th[data-sort]').forEach((th) => th.addEventListener('click', () => {
    const i = th.cellIndex;
    const dir = th.dataset.dir === 'asc' ? -1 : 1;
    box.querySelectorAll('th').forEach((h) => delete h.dataset.dir);
    th.dataset.dir = dir === 1 ? 'asc' : 'desc';
    const val = (r) => r.cells[i].dataset.value ?? r.cells[i].textContent.trim();
    all.sort((a, b) => dir * val(a).localeCompare(val(b), undefined, { numeric: true }));
    render();
  }));
  render();
});
