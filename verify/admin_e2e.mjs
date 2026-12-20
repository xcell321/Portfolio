// HTTP e2e tests for /admin/. Admin password comes from env:
// ADMIN_PASSWORD (never stored in this file).
const base = process.argv[2] || 'http://127.0.0.1:8099/admin/';
const adminUrl = new URL(base).href;

const password = process.env.ADMIN_PASSWORD;
if (!password) {
  console.error('set ADMIN_PASSWORD');
  process.exit(2);
}

let pass = 0;
let fail = 0;
const t = (name, cond) => {
  if (cond) { pass++; console.log(`PASS  ${name}`); }
  else { fail++; console.log(`FAIL  ${name}`); }
};

let cookie = '';
function remember(res) {
  const list = res.headers.getSetCookie ? res.headers.getSetCookie() : [];
  for (const c of list) {
    const pair = c.split(';')[0];
    const i = pair.indexOf('=');
    if (i < 0) continue;
    if (pair.slice(0, i) === 'PHPSESSID') cookie = pair;
  }
}

async function req(url, form) {
  const headers = {};
  if (cookie) headers.cookie = cookie;
  if (form) headers['content-type'] = 'application/x-www-form-urlencoded';
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), 10000);
  let res;
  try {
    res = await fetch(url, {
      method: form ? 'POST' : 'GET',
      headers,
      body: form ? new URLSearchParams(form).toString() : undefined,
      redirect: 'manual',
      signal: ctrl.signal,
    });
  } finally {
    clearTimeout(timer);
  }
  remember(res);
  const text = await res.text();
  return { status: res.status, text, location: res.headers.get('location') || '' };
}

const csrfOf = (html) => (html.match(/name="csrf" value="([a-f0-9]+)"/) || [])[1] || '';

// 1. direct visit without session shows only the login form
const g1 = await req(adminUrl);
t('unauth_shows_login_only',
  g1.status === 200
  && g1.text.includes('name="password"')
  && !g1.text.includes('value="logout"')
  && !g1.text.includes('value="delete"'));

// 2. login POST without CSRF is rejected
const r2 = await req(adminUrl, { action: 'login', password });
t('login_without_csrf_403',
  r2.status === 403 && r2.text.includes('name="password"') && !r2.text.includes('value="logout"'));

// 3. wrong password shows the generic message and no notes panel
const g3 = await req(adminUrl);
const r3 = await req(adminUrl, {
  action: 'login', csrf: csrfOf(g3.text), password: 'definitely-wrong',
});
t('wrong_password_rejected',
  r3.status === 401 && r3.text.includes('Wrong password') && !r3.text.includes('value="logout"'));

// 4. right password logs in
const g4 = await req(adminUrl);
const r4 = await req(adminUrl, { action: 'login', csrf: csrfOf(g4.text), password });
const g4b = await req(adminUrl);
t('login_success',
  r4.status === 302 && !!r4.location
  && g4b.status === 200
  && g4b.text.includes('Admin · Guest notes')
  && g4b.text.includes('value="logout"'));

// 5. logout clears the session
const g5 = await req(adminUrl);
const r5 = await req(adminUrl, { action: 'logout', csrf: csrfOf(g5.text) });
const g5b = await req(adminUrl);
t('logout_clears_session',
  r5.status === 302 && g5b.status === 200
  && g5b.text.includes('name="password"')
  && !g5b.text.includes('Admin · Guest notes'));

const siteUrl = new URL('../index.php', adminUrl).href;

async function login() {
  const g = await req(adminUrl);
  const r = await req(adminUrl, { action: 'login', csrf: csrfOf(g.text), password });
  return r.status === 302;
}

async function createTestNote(token) {
  const home = await req(siteUrl);
  const r = await req(siteUrl, {
    csrf: csrfOf(home.text),
    website: '',
    gmsg: `e2e <b>bold</b> <script>alert(1)</script> ${token}`,
    gname: 'e2e-test',
    gcolor: 'lime',
    gbook: '',
  });
  return r.status;
}

function noteId(html, needle) {
  for (const part of html.split('<li class="note-row"').slice(1)) {
    const block = part.split('</li>')[0];
    if (block.includes(needle)) {
      const m = block.match(/data-id="(\d+)"/);
      if (m) return m[1];
    }
  }
  return '';
}

// 6. a note with HTML renders escaped in the admin list
const stamp = Date.now();
const token = `e2e${stamp}`;
const keepToken = `keep${stamp}`;

async function cleanupTestNotes(needles) {
  try {
    let page = await req(adminUrl);
    if (!page.text.includes('Admin · Guest notes')) {
      const g = await req(adminUrl);
      const r = await req(adminUrl, { action: 'login', csrf: csrfOf(g.text), password });
      if (r.status !== 302) return;
      page = await req(adminUrl);
    }
    for (const needle of needles) {
      const id = noteId(page.text, needle);
      if (id) await req(adminUrl, { action: 'delete', id, csrf: csrfOf(page.text) });
    }
  } catch (e) {
    console.error('cleanup failed:', e instanceof Error ? e.message : e);
  }
}

try {
  await createTestNote(token);
  const cookieA = cookie;
  cookie = '';
  await createTestNote(keepToken);
  cookie = cookieA;
  await login();
  const g6 = await req(adminUrl);
  t('note_escaped',
    g6.status === 200
    && g6.text.includes('&lt;b&gt;bold&lt;/b&gt;')
    && g6.text.includes('&lt;script&gt;alert(1)&lt;/script&gt;')
    && !g6.text.includes('<script>alert(1)</script>'));
  const id = noteId(g6.text, token);
  const keepId = noteId(g6.text, keepToken);

  // 7. delete without CSRF is rejected
  const r7 = await req(adminUrl, { action: 'delete', id });
  const g7 = await req(adminUrl);
  t('delete_without_csrf_403', id !== '' && r7.status === 403 && g7.text.includes(token));

  // 8. delete removes only that note
  const g8 = await req(adminUrl);
  const r8 = await req(adminUrl, { action: 'delete', id, csrf: csrfOf(g8.text) });
  const g8b = await req(adminUrl);
  t('delete_removes_only_that_note',
    r8.status === 302 && !g8b.text.includes(token) && g8b.text.includes(keepToken));

  // 9. delete with a missing id is reported as an error and leaves notes intact
  const g9 = await req(adminUrl);
  const r9 = await req(adminUrl, { action: 'delete', id: '999999999', csrf: csrfOf(g9.text) });
  const g9b = await req(adminUrl);
  t('delete_missing_id_harmless', r9.status === 500 && g9b.status === 200 && g9b.text.includes(keepToken));

  // 10. delete-all button is present
  const g10 = await req(adminUrl);
  t('delete_all_button_present',
    g10.status === 200 && g10.text.includes('value="delete_all"') && g10.text.includes('Delete all notes'));

  // 11. delete-all without CSRF is rejected and changes nothing
  const r11 = await req(adminUrl, { action: 'delete_all' });
  const g11 = await req(adminUrl);
  t('delete_all_without_csrf_403', r11.status === 403 && g11.text.includes(keepToken));
} finally {
  await cleanupTestNotes([token, keepToken]);
}

console.log(`${pass} passed, ${fail} failed`);
process.exit(fail === 0 ? 0 : 1);
