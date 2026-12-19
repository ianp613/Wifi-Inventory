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

// Dependent selects: <select data-parent="network_id" data-options='{"1":[["val","Label"]]}'>
function fillChild(child) {
  const parent = child.form.querySelector(`[name="${child.dataset.parent}"]`);
  const list = JSON.parse(child.dataset.options)[parent.value] || [];
  child.replaceChildren(new Option(list.length || !parent.value ? '-- Select SSID --' : 'No SSID with MAC filtering', ''), ...list.map(([v, l]) => new Option(l, v)));
}
document.addEventListener('change', (ev) => {
  for (const child of ev.target.form?.querySelectorAll(`select[data-parent="${ev.target.name}"]`) || []) fillChild(child);
});

// Copy buttons.
async function copyText(text) {
  try { await navigator.clipboard.writeText(text); return true; } catch {}
  const t = document.createElement('textarea');
  t.value = text; t.style.position = 'fixed'; t.style.opacity = '0';
  document.body.append(t); t.select();
  let ok = false;
  try { ok = document.execCommand('copy'); } catch {}
  t.remove();
  return ok;
}
document.addEventListener('click', async (ev) => {
  const b = ev.target.closest('[data-copy]');
  if (!b) return;
  const ok = await copyText(b.dataset.copy);
  Swal.fire({ toast: true, position: 'top-end', icon: ok ? 'success' : 'error', titleText: ok ? 'Copied' : 'Could not copy', showConfirmButton: false, timer: 1500 });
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
      else if (el.type === 'checkbox') el.checked = !!opener.dataset[el.name];
      else if (el.name in opener.dataset) el.value = opener.dataset[el.name];
      if (el.name === 'measurement_type') fillUnits(el.form);
    }
    for (const child of dlg.querySelectorAll('select[data-parent]')) fillChild(child);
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
  if (form.dataset.confirmText && !form.dataset.ok) {
    ev.preventDefault();
    Swal.fire({ ...swalBase, icon: 'warning', text: form.dataset.confirmText, showCancelButton: true, confirmButtonText: 'Yes, continue', cancelButtonText: 'Cancel', focusCancel: true })
      .then((r) => { if (r.isConfirmed) { form.dataset.ok = '1'; form.requestSubmit(); } });
    return;
  }
  if (form.dataset.sent) { ev.preventDefault(); return; }
  form.dataset.sent = '1';
  if (form.dataset.busy) {
    // A modal <dialog> sits above SweetAlert, so close it first.
    form.closest('dialog')?.close();
    Swal.fire({ ...swalBase, titleText: form.dataset.busy, text: 'Please wait, this can take a few seconds.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, didOpen: () => Swal.showLoading() });
  }
});

// Server messages: greeting after sign in, a corner toast for success, a dialog for errors.
async function showMessages() {
  const holder = document.getElementById('flash-data');
  if (!holder) return;
  for (const [type, message] of JSON.parse(holder.dataset.messages)) {
    if (type === 'welcome') {
      await Swal.fire({ ...swalBase, icon: 'success', titleText: message, text: `Welcome to ${holder.dataset.app}.`, timer: 3000, timerProgressBar: true });
    } else if (type === 'voucher') {
      const [code, net, valid] = message.split('|');
      const r = await Swal.fire({ ...swalBase, icon: 'success', titleText: 'Voucher ready', html: `<div class="vcode">${code.replace(/[^0-9-]/g, '')}</div><p class="vinfo"></p>`,
        didOpen: (el) => { el.querySelector('.vinfo').textContent = `${net} · valid for ${valid}`; },
        showDenyButton: true, denyButtonText: 'Copy code', denyButtonColor: '#475569', confirmButtonText: 'Done', allowOutsideClick: false,
        preDeny: async () => { await copyText(code); Swal.showValidationMessage('Copied'); return false; } });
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

// Log filters apply as soon as one changes (no Filter button).
document.querySelectorAll('form.filters').forEach((f) => f.addEventListener('change', () => f.requestSubmit()));

// Add-voucher dialog: "Number of uses" only matters for multi-use vouchers.
document.querySelectorAll('input[name=type]').forEach(r => r.addEventListener('change', () => {
  const u = document.querySelector('[data-uses]'); if (!u) return;
  u.hidden = document.querySelector('input[name=type]:checked').value !== 'multi';
}));
