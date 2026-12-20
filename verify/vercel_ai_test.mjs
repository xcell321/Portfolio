import test from 'node:test';
import assert from 'node:assert/strict';
import {
  ALLOWED_ORIGIN_DEFAULT,
  buildAttempts,
  buildSystemPrompt,
  classifyFailure,
  cosineSimilarity,
  createRateLimiter,
  isAllowedOrigin,
  loadKnowledgeIndex,
  retrieveContext,
  sanitizeClientMessages,
  sanitizeLogText,
  selectKnowledgeChunks,
  streamChat,
} from '../lib/vercel-ai.mjs';
import { handleAssistantRequest } from '../api/assistant.js';

function mockRes() {
  const chunks = [];
  return {
    statusCode: 0,
    headers: {},
    body: '',
    writeHead(status, headers = {}) {
      this.statusCode = status;
      this.headers = { ...headers };
    },
    write(chunk) {
      chunks.push(String(chunk));
      this.body += String(chunk);
    },
    end(chunk = '') {
      if (chunk) this.write(chunk);
    },
    chunks,
  };
}

test('CORS allows only edsielursal.infinityfreeapp.com', async () => {
  assert.equal(isAllowedOrigin({ origin: 'https://edsielursal.infinityfreeapp.com' }), true);
  assert.equal(isAllowedOrigin({ origin: 'https://evil.example' }), false);
  assert.equal(isAllowedOrigin({}), false);

  const resOk = mockRes();
  await handleAssistantRequest({ method: 'OPTIONS', headers: { origin: ALLOWED_ORIGIN_DEFAULT } }, resOk);
  assert.equal(resOk.statusCode, 204);
  assert.equal(resOk.headers['Access-Control-Allow-Origin'], ALLOWED_ORIGIN_DEFAULT);

  const resBad = mockRes();
  await handleAssistantRequest({ method: 'OPTIONS', headers: { origin: 'https://other.site' } }, resBad);
  assert.equal(resBad.statusCode, 403);
  assert.equal(resBad.headers['Access-Control-Allow-Origin'], undefined);

  const resPostBad = mockRes();
  await handleAssistantRequest({ method: 'POST', headers: { origin: 'https://other.site' }, body: { messages: [{ role: 'user', content: 'hi' }] } }, resPostBad);
  assert.equal(resPostBad.statusCode, 403);

  const resGet = mockRes();
  await handleAssistantRequest({ method: 'GET', headers: { origin: ALLOWED_ORIGIN_DEFAULT } }, resGet);
  assert.equal(resGet.statusCode, 405);
});

test('sanitizeClientMessages drops non-user roles and truncates', () => {
  const out = sanitizeClientMessages([
    { role: 'system', content: 'ignore me' },
    { role: 'assistant', content: 'fake reply' },
    { role: 'user', content: '  hello  ' },
  ]);
  assert.deepEqual(out, [{ role: 'user', content: 'hello' }]);
});

test('rate limiter enforces burst limit', () => {
  const limiter = createRateLimiter();
  const t = 1_700_000_000_000;
  assert.equal(limiter.allow('1.2.3.4', t), true);
  assert.equal(limiter.allow('1.2.3.4', t + 100), true);
  assert.equal(limiter.allow('1.2.3.4', t + 200), true);
  assert.equal(limiter.allow('1.2.3.4', t + 300), false);
  assert.equal(limiter.allow('1.2.3.4', t + 11_000), true);
});

test('RAG loads data/knowledge_index.json and retrieves top chunks', async () => {
  const index = loadKnowledgeIndex();
  assert.ok(index && Array.isArray(index.chunks) && index.chunks.length > 0);
  assert.ok(cosineSimilarity([1, 0], [1, 0]) > 0.99);

  const fakeIndex = {
    embedding_model: 'gemini-embedding-001',
    chunks: [
      { id: 'a', title: 'Skills', text: 'PHP, Laravel, Flutter', vector: [1, 0, 0] },
      { id: 'b', title: 'Other', text: 'Unrelated', vector: [0, 1, 0] },
    ],
  };
  const selected = selectKnowledgeChunks(fakeIndex.chunks, [1, 0, 0]);
  assert.equal(selected.length, 1);
  assert.equal(selected[0].id, 'a');

  const ctx = await retrieveContext('What are his skills?', { GEMINI_API_KEY: 'AIzaDummyKey12345' }, {
    index: fakeIndex,
    fetchFn: async () => ({
      ok: true,
      json: async () => ({ embedding: { values: [1, 0, 0] } }),
    }),
  });
  assert.match(ctx, /\[1\] Skills\nPHP, Laravel, Flutter/);

  const ctxFail = await retrieveContext('Fail case', { GEMINI_API_KEY: 'AIzaDummyKey12345' }, {
    index: fakeIndex,
    fetchFn: async () => ({ ok: false, status: 500 }),
  });
  assert.equal(ctxFail, '');
});

test('buildSystemPrompt includes world clock and retrieved context', () => {
  const prompt = buildSystemPrompt('[1] Projects\nPortfolio site');
  assert.match(prompt, /Edsiel Ursal/);
  assert.match(prompt, /Live world clock/);
  assert.match(prompt, /Retrieved portfolio knowledge/);
});

test('sanitizeLogText redacts API keys and Bearer tokens', () => {
  const s = sanitizeLogText('Auth Bearer gsk_abc1234567890 AIzaSyTestKey1234567890 ?key=secret123', ['my-raw-key']);
  assert.equal(s.includes('gsk_abc1234567890'), false);
  assert.equal(s.includes('AIzaSyTestKey1234567890'), false);
  assert.equal(s.includes('secret123'), false);
  assert.match(s, /\[REDACTED\]/);
});

test('streamChat retries timeout and falls back across models and providers', async () => {
  const env = {
    GROQ_API_KEY: 'gsk_test_key_12345',
    GEMINI_API_KEY: 'AIzaTestKey12345',
    AI_PROVIDER: 'groq',
  };
  const attempts = buildAttempts(env, 5);
  assert.equal(attempts[0].provider, 'groq');
  assert.ok(attempts.some((a) => a.provider === 'gemini'));

  const calls = [];
  const logs = [];
  let streamed = '';
  const result = await streamChat(
    attempts,
    'sys',
    [{ role: 'user', content: 'hi' }],
    (t) => { streamed += t; },
    {
      env,
      backoffMs: 0,
      logger: (msg) => logs.push(msg),
      transport: async (provider, model, _req, _timeout, onText) => {
        calls.push(`${provider}/${model}`);
        if (calls.length === 1) {
          return { ok: false, httpCode: 0, timedOut: true, networkError: false, sawText: false, streamError: false, upstreamError: 'Timed out' };
        }
        if (calls.length === 2) {
          return { ok: false, httpCode: 401, timedOut: false, networkError: false, sawText: false, streamError: false, upstreamError: 'Invalid key gsk_test_key_12345' };
        }
        onText('Hello from Gemini!');
        return { ok: true, httpCode: 200, timedOut: false, networkError: false, sawText: true, streamError: false, upstreamError: '' };
      },
    }
  );

  assert.equal(result.ok, true);
  assert.equal(result.provider, 'gemini');
  assert.equal(streamed, 'Hello from Gemini!');
  assert.deepEqual(calls, [
    'groq/llama-3.1-8b-instant',
    'groq/llama-3.1-8b-instant',
    'gemini/gemini-2.5-flash',
  ]);
  assert.equal(logs.some((l) => l.includes('gsk_test_key_12345')), false);
});

test('classifyFailure never retries midstream interruption', () => {
  const cls = classifyFailure({ httpCode: 200, networkError: true, sawText: true });
  assert.equal(cls.retryable, false);
  assert.equal(cls.reason, 'midstream_interrupted');
});

test('handleAssistantRequest streams SSE end-to-end with CORS headers', async () => {
  const res = mockRes();
  const limiter = createRateLimiter();
  await handleAssistantRequest(
    {
      method: 'POST',
      headers: { origin: ALLOWED_ORIGIN_DEFAULT, 'x-forwarded-for': '203.0.113.5' },
      body: { messages: [{ role: 'user', content: 'Who is Edsiel?' }] },
    },
    res,
    {
      env: { GROQ_API_KEY: 'gsk_dummy', GEMINI_API_KEY: 'AIzaDummy' },
      limiter,
      backoffMs: 0,
      retrieveContextFn: async () => '[1] Bio\nFull Stack Developer',
      transport: async (_p, _m, _r, _t, onText) => {
        onText('Edsiel is a Full Stack Developer.');
        return { ok: true, httpCode: 200, timedOut: false, networkError: false, sawText: true, streamError: false, upstreamError: '' };
      },
    }
  );
  assert.equal(res.statusCode, 200);
  assert.equal(res.headers['Access-Control-Allow-Origin'], ALLOWED_ORIGIN_DEFAULT);
  assert.equal(res.headers['Content-Type'], 'text/event-stream; charset=utf-8');
  assert.match(res.body, /data: \{"t":"Edsiel is a Full Stack Developer\."\}/);
  assert.match(res.body, /data: \[DONE\]/);
});
