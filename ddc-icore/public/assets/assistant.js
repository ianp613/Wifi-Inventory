// Sign-in page helper. It answers common questions from a fixed list of answers written into this file.
// It does not talk to the server or the database, so it cannot see or share any account, password or data.
(() => {
  const root = document.querySelector('[data-assistant]');
  if (!root) return;
  const cfg = root.dataset;
  const app = cfg.app || 'this system';
  const idle = cfg.idle || '30';
  const minPw = cfg.minpw || '8';

  const log = root.querySelector('[data-log]');
  const form = root.querySelector('form');
  const input = root.querySelector('input');
  const panel = root.querySelector('[data-panel]');
  const toggle = root.querySelector('[data-toggle]');

  const norm = (s) => s.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9\s@]/g, ' ').replace(/\s+/g, ' ').trim();

  // Edit distance, so small typing mistakes ("pasword", "forgto") still match.
  function dist(a, b) {
    if (Math.abs(a.length - b.length) > 2) return 3;
    const d = Array.from({ length: a.length + 1 }, (_, i) => [i]);
    for (let j = 1; j <= b.length; j++) d[0][j] = j;
    for (let i = 1; i <= a.length; i++) for (let j = 1; j <= b.length; j++)
      d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    return d[a.length][b.length];
  }
  // A keyword matches when the text contains it ("forgotmy" has "forgot"), or a word is a near spelling of it.
  function hit(text, words, kw) {
    if (kw.includes(' ')) return text.includes(kw);
    if (kw.length <= 3) return words.includes(kw);                       // "hi", "pw": whole word only
    if (kw.length >= 6 && text.replace(/\s/g, '').includes(kw)) return true;
    const tol = kw.length > 6 ? 2 : 1;
    return words.some((w) => w.length > 3 && dist(w, kw) <= tol);
  }

  const chips = ['I forgot my password', 'Why can’t I sign in?', 'What is this system?'];

  const topics = [
    { id: 'data', keys: ['show me the password', 'list of users', 'list users', 'all users', 'all accounts', 'user list', 'database', 'admin password', 'password of', 'password for', 'give me the', 'dump', 'sql', 'who is the admin', 'admin account', 'their password', 'his password', 'her password', 'other account', 'someone else', 'someone s'], weight: 3,
      say: ['I can’t share any account details, passwords or information from the system. I don’t have access to the database, and I only answer general questions about signing in.', 'If you need access, please ask your system administrator.'] },
    { id: 'greet', keys: ['hello', 'hi', 'hey', 'high', 'helo', 'hallo', 'good morning', 'good afternoon', 'good evening', 'kumusta', 'kamusta', 'musta', 'yo', 'greetings', 'sup'], weight: 2,
      say: [`Hello! 👋 I’m the sign-in assistant for ${app}.`, `${app} is the system your office uses to manage consumable supplies (stock, requests and usage) and equipment such as network devices and furniture, with a record of who did what.`, 'I can help with signing in, forgotten passwords and locked or blocked accounts. What do you need?'] },
    { id: 'forgot', keys: ['forgot', 'forget', 'forgotten', 'password', 'pasword', 'passwrd', 'pass word', 'passcode', 'reset', 'change password', 'new password', 'lost password', 'nakalimutan', 'nalimutan', 'pw', 'pwd'], weight: 2,
      say: ['If you forgot your password:', '1. Ask your system administrator to reset it. For safety, only an administrator can do that, and I can’t see or change passwords.', '2. They will give you a new password. Sign in with it.', `3. Passwords need at least ${minPw} characters. Pick one that only you know.`, 'Tip: check that Caps Lock is off, and use the eye icon in the password box to see what you typed.'] },
    { id: 'wrong', keys: ['wrong password', 'incorrect', 'invalid', 'not working', 'doesn t work', 'doesnt work', 'cant login', 'can t login', 'cant log in', 'cannot login', 'cannot log in', 'cant sign in', 'can t sign in', 'cannot sign in', 'unable to', 'wont login', 'won t', 'locked', 'too many attempts', 'lock', 'error', 'failed', 'login problem', 'sign in problem', 'trouble', 'login', 'log in', 'signin', 'sign in', 'cant', 'cannot', 'unable', 'deactivated', 'disabled', 'inactive'], weight: 2,
      say: ['If you cannot sign in, check these:', '• Enter your User ID (or the email on your account) exactly, with no extra spaces.', '• Passwords are case-sensitive. Make sure Caps Lock is off.', '• After 5 wrong passwords the account pauses for 5 minutes. Wait, then try again.', '• Your account may be deactivated. Your administrator can check.', '• Still stuck? Ask your administrator to reset your password.'] },
    { id: 'blocked', keys: ['unauthorized', 'unauthorised', 'not authorized', 'authorized connection', 'blocked', 'ip address', 'whitelist', 'whitelisted', 'network', 'wifi', 'wi fi', 'connection', 'outside', 'vpn', 'public ip', 'access denied'], weight: 2,
      say: ['If you see “unauthorized connection”, your administrator allows sign-ins only from approved networks, such as the office.', '• Connect to the office network and try again.', '• If you need to sign in from somewhere else, ask your administrator to whitelist your account.', 'The attempt is recorded in the system logs.'] },
    { id: 'account', keys: ['account', 'an account', 'get account', 'no account', 'new account', 'create account', 'register', 'sign up', 'signup', 'how to get an account', 'apply', 'access request', 'dont have an account', 'don t have an account', 'user id', 'userid', 'username', 'user name', 'what is my user', 'my id', 'email'], weight: 2,
      say: ['Accounts are created by your system administrator, so there is no sign-up here.', 'Ask them for an account, or for your User ID if you forgot it. You can sign in with your User ID, or with your email if it is the only account using that address.'] },
    { id: 'idle', keys: ['logged out', 'signed out', 'session', 'timeout', 'time out', 'expired', 'kicked out', 'idle', 'automatically'], weight: 2,
      say: [`For safety you are signed out automatically after ${idle} minutes without activity, or when your administrator changes your password or access. Just sign in again.`] },
    { id: 'purpose', keys: ['what is this', 'what is it', 'about', 'purpose', 'what does', 'what do you do', 'what can you do', 'who are you', 'what are you', 'help', 'assist', 'ddc', 'icore', 'system', 'inventory', 'ano ito', 'saan', 'features'], weight: 1,
      say: [`${app} helps the office keep track of supplies and equipment:`, '• Consumables: stock levels, requests and approvals, usage reports.', '• Equipments: devices and furniture, where they are, and who has them.', '• Logs: a record of who did what and when.', 'I’m only the sign-in helper: I can explain how to sign in, what to do about a forgotten password or a blocked account. I can’t look up or show any data.'] },
    { id: 'display', keys: ['page', 'loading', 'blank', 'broken', 'looks wrong', 'not showing', 'refresh', 'cache', 'browser', 'chrome', 'firefox', 'edge', 'phone', 'mobile'], weight: 1,
      say: ['If the page looks wrong or a button does nothing, refresh with Ctrl + F5 (or Cmd + Shift + R on a Mac) to reload the newest version, and use an up-to-date browser such as Chrome, Edge or Firefox.'] },
    { id: 'thanks', keys: ['thanks', 'thank you', 'thankyou', 'salamat', 'ty', 'tnx', 'thx', 'appreciate', 'great', 'awesome', 'cool'], weight: 2,
      say: ['You’re welcome! 😊 Anything else I can help with?'] },
    { id: 'bye', keys: ['bye', 'goodbye', 'see you', 'later', 'ok bye', 'paalam'], weight: 2,
      say: ['Goodbye! Have a good day.'] },
  ];

  function answer(raw) {
    const text = norm(raw), words = text.split(' ').filter(Boolean);
    if (!words.length) return null;
    let best = null, bestScore = 0;
    for (const t of topics) {
      let score = 0;
      for (const kw of t.keys) if (hit(text, words, kw)) score += t.weight + (kw.includes(' ') ? 1 : 0);
      if (score > bestScore) { best = t; bestScore = score; }
    }
    // A private-data request always wins over a general topic.
    const data = topics[0];
    if (data.keys.some((kw) => hit(text, words, kw))) return data.say;
    return best ? best.say : null;
  }

  function add(kind, lines) {
    const b = document.createElement('div');
    b.className = 'asst-msg ' + kind;
    for (const l of [].concat(lines)) { const p = document.createElement('p'); p.textContent = l; b.append(p); }   // text only, never HTML
    log.append(b);
    log.scrollTop = log.scrollHeight;
    return b;
  }
  function suggest() {
    const row = document.createElement('div');
    row.className = 'asst-chips';
    for (const c of chips) {
      const b = document.createElement('button');
      b.type = 'button'; b.textContent = c;
      b.addEventListener('click', () => { row.remove(); say(c); });
      row.append(b);
    }
    log.append(row);
    log.scrollTop = log.scrollHeight;
  }
  function say(text) {
    add('me', text);
    const typing = add('bot typing', '…');
    setTimeout(() => {
      typing.remove();
      const a = answer(text);
      if (a) add('bot', a);
      else { add('bot', ['I’m not sure about that one. I can help with forgotten passwords, sign-in problems, blocked connections and what this system is for.', 'For anything else, please ask your system administrator.']); suggest(); }
    }, 350);
  }

  let started = false;
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  let closer = 0;
  function open(on) {
    clearTimeout(closer);
    toggle.setAttribute('aria-expanded', String(on));
    toggle.classList.add('seen');
    root.classList.toggle('open', on);
    if (on) {
      panel.classList.remove('closing');
      panel.hidden = false;                      // showing it starts the pop-up animation in the CSS
      if (!started) { started = true; add('bot', [`Hi! I\u2019m the sign-in assistant. Ask me anything about signing in to ${app}.`]); suggest(); }
      input.focus();
    } else {
      panel.classList.add('closing');            // play the closing animation, then hide it
      closer = setTimeout(() => { panel.hidden = true; panel.classList.remove('closing'); }, calm.matches ? 160 : 190);
    }
  }
  toggle.addEventListener('click', () => open(panel.hidden || panel.classList.contains('closing')));
  root.querySelector('[data-asst-close]').addEventListener('click', () => { open(false); toggle.focus(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !panel.hidden && !panel.classList.contains('closing')) open(false); });
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const v = input.value.trim().slice(0, 200);
    if (!v) return;
    input.value = '';
    log.querySelector('.asst-chips')?.remove();
    say(v);
  });
})();
