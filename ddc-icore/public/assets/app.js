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

// Sidebar accordion: one section open at a time.
document.addEventListener('click', (ev) => {
  const head = ev.target.closest('.group-head');
  if (!head) return;
  const group = head.closest('[data-group]');
  const open = !group.classList.contains('open');
  for (const g of document.querySelectorAll('[data-group]')) {
    const on = g === group && open;
    g.classList.toggle('open', on);
    g.querySelector('.group-head').setAttribute('aria-expanded', on);
    g.querySelector('.group-body').toggleAttribute('inert', !on);
  }
});

// Equipment form: show the fields that belong to the chosen category.
function fillCategory(form) {
  const sel = form.querySelector('select[name="category"]');
  if (!sel) return;
  for (const fs of form.querySelectorAll('fieldset[data-category]')) {
    const on = fs.dataset.category === sel.value;
    fs.hidden = !on;
    for (const el of fs.querySelectorAll('input, select, textarea')) el.disabled = !on;
  }
  const types = form.querySelector('datalist[data-types]');
  if (types) types.replaceChildren(...(JSON.parse(types.dataset.types)[sel.value] || []).map((t) => new Option(t)));
}
document.addEventListener('change', (ev) => {
  if (ev.target.name === 'category') fillCategory(ev.target.form);
  if (['building', 'room', 'project'].includes(ev.target.name) && ev.target.closest('[data-place]')) refreshPlace(ev.target.form);
});

// Equipment location: building > room / project lists, or "Others…" to type one in.
const PLACE_OTHER = '__other__';
function refreshPlace(form) {
  const box = form.querySelector('[data-place]');
  if (!box) return;
  const catalog = JSON.parse(box.dataset.catalog || '{}');
  const f = form.elements;
  const custom = f.building.value === PLACE_OTHER;
  const fill = (sel, first, items) => {
    const keep = sel.value;
    sel.replaceChildren(new Option(first, ''), ...items.map((t) => new Option(t)), new Option('Others…', PLACE_OTHER));
    sel.value = [...sel.options].some((o) => o.value === keep) ? keep : '';
  };
  const b = catalog[f.building.value] || { rooms: [], projects: [] };
  fill(f.room, 'Choose a room…', b.rooms);
  fill(f.project, '—', b.projects);
  if (custom) { f.room.value = PLACE_OTHER; f.project.value = PLACE_OTHER; }   // a building that is not listed has no list of rooms
  f.room.hidden = f.project.hidden = custom;
  for (const k of ['building', 'room', 'project']) f[k + '_other'].hidden = f[k].value !== PLACE_OTHER;
  f.building_other.required = !f.building_other.hidden;
  f.room_other.required = !f.room_other.hidden;
}
function fillPlace(form, want = {}) {
  const box = form.querySelector('[data-place]');
  if (!box) return;
  const f = form.elements;
  const catalog = JSON.parse(box.dataset.catalog || '{}');
  f.building.replaceChildren(new Option('Choose a building…', ''), ...Object.keys(catalog).map((t) => new Option(t)), new Option('Others…', PLACE_OTHER));
  const set = (key, value) => {
    const sel = f[key];
    if (!value) { sel.value = ''; return; }
    if ([...sel.options].some((o) => o.value === value)) sel.value = value;
    else { sel.value = PLACE_OTHER; f[key + '_other'].value = value; }
  };
  f.building_other.value = f.room_other.value = f.project_other.value = '';
  if (!want.building && want.legacy) { set('building', want.legacy); }      // saved before buildings existed: shown as typed text
  else set('building', want.building || '');
  refreshPlace(form);
  if (want.building || !want.legacy) { set('room', want.room || ''); set('project', want.project || ''); }
  refreshPlace(form);
}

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
    fillCategory(dlg.querySelector('form'));
    fillPlace(dlg.querySelector('form'), opener.dataset);
    dlg.querySelector('[data-text="label"]').textContent = opener.dataset.label || '';
    dlg.showModal();
  }
  const fill = ev.target.closest('[data-fill]');
  if (fill) fill.closest('form').querySelector(`[name="${fill.dataset.fill}"]`).value = fill.dataset.value;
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
  if (info) Swal.fire({ ...swalBase, icon: 'warning', titleText: 'Forgot password?', text: info.dataset.info });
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
    } else if (type === 'blocked') {
      await Swal.fire({ ...swalBase, icon: 'warning', titleText: 'Unauthorized connection', text: message, confirmButtonColor: '#c02626' });
    } else if (type === 'credential') {
      const [name, user, pass] = JSON.parse(message);
      await Swal.fire({ ...swalBase, titleText: 'Login details', width: 440,
        html: '<p class="muted"></p><div class="cred"><span>Username</span><code data-u></code><button type="button" class="btn small" data-c="u">Copy</button><span>Password</span><code data-p></code><button type="button" class="btn small" data-c="p">Copy</button></div>',
        didOpen: (el) => {
          el.querySelector('p').textContent = name;
          el.querySelector('[data-u]').textContent = user || '—';
          el.querySelector('[data-p]').textContent = pass || '—';
          el.addEventListener('click', async (e) => {
            const b = e.target.closest('[data-c]');
            if (!b) return;
            try { await navigator.clipboard.writeText(b.dataset.c === 'u' ? user : pass); b.textContent = 'Copied'; } catch { b.textContent = 'Not copied'; }
          });
        }, confirmButtonText: 'Close' });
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
  // Remember the page for this table, so a reload (or coming back after an action) stays put.
  const key = `page:${location.pathname}${location.search}:${[...document.querySelectorAll('[data-table]')].indexOf(box)}`;
  let page = 0;
  try { page = parseInt(sessionStorage.getItem(key), 10) || 0; } catch {}

  function render() {
    const q = (search?.value || '').toLowerCase();
    const rows = all.filter((r) => [...r.cells].filter((c) => !c.classList.contains('row-actions'))
      .some((c) => c.textContent.toLowerCase().includes(q)));
    const pages = Math.max(1, Math.ceil(rows.length / size));
    page = Math.max(0, Math.min(page, pages - 1));
    try { sessionStorage.setItem(key, page); } catch {}
    body.replaceChildren(...rows.slice(page * size, (page + 1) * size));
    pager?.replaceChildren();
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

  // document.addEventListener('contextmenu', (event) => {
  //   event.preventDefault();
  // });
  render();
});


// Theme page: explain why decorations may be hidden (the device asks for reduced motion).
document.querySelectorAll('[data-motion-note]').forEach((n) => { if (matchMedia('(prefers-reduced-motion: reduce)').matches) n.hidden = false; });

// Seasonal decorations (snow, hearts, leaves…). Purely visual: ignored by the mouse, off for reduced motion or when switched off.
(() => {
  const root = document.documentElement;
  const sets = {
    christmas:  { dir: 'fall',  glyphs: ['❄', '❅', '❆', '🎄'] },
    newyear:    { dir: 'fall',  glyphs: ['🎉', '✨', '🎊', '⭐'] },
    valentines: { dir: 'rise',  glyphs: ['❤️', '💕', '💖', '💗'] },
    sakura:     { dir: 'fall',  glyphs: ['🌸', '🌸', '💮'] },
    summer:     { dir: 'drift', glyphs: ['☀️', '🌴', '🍉', '🌊'] },
    autumn:     { dir: 'fall',  glyphs: ['🍂', '🍁', '🍂'] },
    halloween:  { dir: 'drift', glyphs: ['🦇', '🎃', '🕸️'] },
    cloud:      { dir: 'drift', glyphs: ['☁️', '☁️', '⛅'] },
    ocean:      { dir: 'rise',  glyphs: ['🫧', '🫧', '🐚'] },
    space:      { dir: 'space' },
  };
  const set = sets[root.dataset.theme];
  if (!set || root.dataset.fx === '0') return;
  if (root.dataset.fx !== '2' && matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const layer = document.createElement('div');
  layer.className = 'fx ' + set.dir;
  layer.setAttribute('aria-hidden', 'true');
  const rnd = (a, b) => a + Math.random() * (b - a);
  if (set.dir === 'space') {
    // rockets, shooting stars, an asteroid belt, twinkling stars and the odd planet or saucer
    const small = innerWidth < 700, add = (txt, cls, css) => {
      const s = document.createElement('span');
      s.className = cls; s.textContent = txt;
      for (const [k, v] of Object.entries(css)) k.startsWith('--') ? s.style.setProperty(k, v) : (s.style[k] = v);
      layer.append(s); return s;
    };
    for (let i = 0; i < (small ? 2 : 3); i++) {
      const d = rnd(26, 44);
      add('🚀', 'sp-rocket', { fontSize: rnd(26, 38) + 'px', bottom: rnd(-4, 40) + 'vh', animationDuration: d + 's', animationDelay: -rnd(0, d) + 's' });
    }
    for (let i = 0; i < (small ? 4 : 7); i++) {
      const d = rnd(7, 16);
      add('', 'sp-star', { left: rnd(0, 80) + '%', top: rnd(0, 55) + '%', '--d': rnd(420, 760) + 'px', animationDuration: d + 's', animationDelay: -rnd(0, d) + 's' });
    }
    for (let i = 0; i < (small ? 8 : 16); i++) {   // the belt: slow rocks in a band that climbs across the screen
      const d = rnd(45, 95);
      add(i % 6 === 5 ? '☄️' : '🪨', 'sp-rock', { fontSize: rnd(14, 30) + 'px', top: rnd(58, 82) + '%', '--dy': rnd(-26, -8) + 'vh', '--rot': rnd(-540, 540) + 'deg', animationDuration: d + 's', animationDelay: -rnd(0, d) + 's' });
    }
    for (let i = 0; i < (small ? 8 : 18); i++) {
      const d = rnd(2.5, 6);
      add('✦', 'sp-twinkle', { left: rnd(0, 100) + '%', top: rnd(0, 100) + '%', fontSize: rnd(8, 15) + 'px', animationDuration: d + 's', animationDelay: -rnd(0, d) + 's' });
    }
    for (const [g, top, d] of [['🪐', rnd(6, 25), 150], ['🛸', rnd(10, 40), 70]]) {
      add(g, 'sp-rock', { fontSize: g === '🪐' ? '46px' : '30px', top: top + '%', '--dy': rnd(-6, 6) + 'vh', '--rot': '0deg', animationDuration: d + 's', animationDelay: -rnd(0, d) + 's' });
    }
    document.body.append(layer);
    return;
  }
  const count = innerWidth < 700 ? 10 : 20;
  for (let i = 0; i < count; i++) {
    const s = document.createElement('span');
    const dur = set.dir === 'drift' ? 38 + Math.random() * 40 : 12 + Math.random() * 14;
    s.textContent = set.glyphs[i % set.glyphs.length];
    s.style.fontSize = (set.dir === 'drift' ? 22 + Math.random() * 26 : 14 + Math.random() * 16) + 'px';
    s.style.left = Math.random() * 100 + '%';
    s.style.setProperty('--y', Math.random() * 80 + '%');
    s.style.setProperty('--dx', (Math.random() * 120 - 60) + 'px');
    s.style.setProperty('--rot', (Math.random() * 360 - 180) + 'deg');
    s.style.animationDuration = dur + 's';
    s.style.animationDelay = -Math.random() * dur + 's';
    layer.append(s);
  }
  document.body.append(layer);
})();
