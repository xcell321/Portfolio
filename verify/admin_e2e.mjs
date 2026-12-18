// HTTP e2e tests for /admin/. Admin answers come from env:
// ADMIN_FIRST, ADMIN_LAST, ADMIN_MIDDLE, ADMIN_LIKES (never stored in this file).
const base = process.argv[2] || 'http://127.0.0.1:8099/admin/';
const adminUrl = new URL(base).href;

const answers = {
  first: process.env.ADMIN_FIRST,
  last: process.env.ADMIN_LAST,
  middle: process.env.ADMIN_MIDDLE,
  likes: process.env.ADMIN_LIKES,
};
if (Object.values(answers).some((v) => !v)) {
  console.error('set ADMIN_FIRST, ADMIN_LAST, ADMIN_MIDDLE, ADMIN_LIKES');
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
  const res = await fetch(url, {
    method: form ? 'POST' : 'GET',
    headers,
    body: form ? new URLSearchParams(form).toString() : undefined,
    redirect: 'manual',
  });
  remember(res);
  const text = await res.text();
  return { status: res.status, text, location: res.headers.get('location') || '' };
}

const csrfOf = (html) => (html.match(/name="csrf" value="([a-f0-9]+)"/) || [])[1] || '';

// 1. direct visit without session shows only the login form
const g1 = await req(adminUrl);
t('unauth_shows_login_only',
  g1.status === 200
  && g1.text.includes('name="first"')
  && g1.text.includes('name="middle"')
  && !g1.text.includes('value="logout"')
  && !g1.text.includes('value="delete"'));

// 2. login POST without CSRF is rejected
const r2 = await req(adminUrl, {
  action: 'login',
  first: answers.first, last: answers.last, middle: answers.middle, likes: answers.likes,
});
t('login_without_csrf_403',
  r2.status === 403 && r2.text.includes('name="first"') && !r2.text.includes('value="logout"'));

// 3. wrong answers show the generic message and no notes panel
const g3 = await req(adminUrl);
const r3 = await req(adminUrl, {
  action: 'login', csrf: csrfOf(g3.text),
  first: answers.first, last: answers.last, middle: 'nope', likes: answers.likes,
});
t('wrong_answers_rejected',
  r3.status === 401 && r3.text.includes('Wrong answers') && !r3.text.includes('value="logout"'));

// 4. right answers with different case and extra spaces log in
const g4 = await req(adminUrl);
const r4 = await req(adminUrl, {
  action: 'login', csrf: csrfOf(g4.text),
  first: ` ${answers.first.toUpperCase()}  `,
  last: answers.last.toUpperCase(),
  middle: ` ${answers.middle.toUpperCase()}`,
  likes: `${answers.likes.toUpperCase()}  `,
});
const g4b = await req(adminUrl);
t('login_case_space_variation',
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
  && g5b.text.includes('name="first"')
  && !g5b.text.includes('Admin · Guest notes'));

console.log(`${pass} passed, ${fail} failed`);
process.exit(fail === 0 ? 0 : 1);
