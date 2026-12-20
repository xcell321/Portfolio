import {
  ALLOWED_ORIGIN_DEFAULT,
  buildAttempts,
  buildSystemPrompt,
  clientIp,
  corsHeaders,
  createRateLimiter,
  envGet,
  isAllowedOrigin,
  logFailure,
  retrieveContext,
  sanitizeClientMessages,
  streamChat,
} from '../lib/vercel-ai.mjs';

const MAX_BODY_BYTES = 262144;
const sharedLimiter = createRateLimiter();

function sendJson(res, status, payload, extraHeaders = {}) {
  res.writeHead(status, {
    'Content-Type': 'application/json; charset=utf-8',
    ...extraHeaders,
  });
  res.end(JSON.stringify(payload));
}

async function readRawBody(req, maxBytes = MAX_BODY_BYTES) {
  if (typeof req.body === 'string') {
    return Buffer.byteLength(req.body, 'utf8') > maxBytes ? null : req.body;
  }
  if (req.body && typeof req.body === 'object' && !Buffer.isBuffer(req.body)) {
    const serialized = JSON.stringify(req.body);
    return Buffer.byteLength(serialized, 'utf8') > maxBytes ? null : serialized;
  }
  if (Buffer.isBuffer(req.body)) {
    return req.body.length > maxBytes ? null : req.body.toString('utf8');
  }
  const chunks = [];
  let total = 0;
  for await (const chunk of req) {
    const buf = Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk);
    total += buf.length;
    if (total > maxBytes) return null;
    chunks.push(buf);
  }
  return Buffer.concat(chunks).toString('utf8');
}

export async function handleAssistantRequest(req, res, opts = {}) {
  const env = opts.env || process.env;
  const limiter = opts.limiter || sharedLimiter;
  const allowedOrigin = envGet(env, 'ALLOWED_ORIGIN', ALLOWED_ORIGIN_DEFAULT);
  const cHeaders = corsHeaders(allowedOrigin);
  const method = String(req.method || 'GET').toUpperCase();

  if (method === 'OPTIONS') {
    if (!isAllowedOrigin(req.headers, env)) {
      sendJson(res, 403, { error: 'Forbidden' });
      return;
    }
    res.writeHead(204, cHeaders);
    res.end();
    return;
  }

  if (method !== 'POST') {
    sendJson(res, 405, { error: 'Method not allowed' }, isAllowedOrigin(req.headers, env) ? cHeaders : {});
    return;
  }

  if (!isAllowedOrigin(req.headers, env)) {
    sendJson(res, 403, { error: 'Forbidden' });
    return;
  }

  const rawBody = await readRawBody(req, MAX_BODY_BYTES);
  if (rawBody === null) {
    sendJson(res, 413, { error: 'Request body too large.' }, cHeaders);
    return;
  }

  let parsed = null;
  try {
    parsed = JSON.parse(rawBody);
  } catch {
    parsed = null;
  }
  const msgs = parsed && typeof parsed === 'object' && Array.isArray(parsed.messages) ? parsed.messages : [];
  const history = sanitizeClientMessages(msgs);
  const lastUser = history.length ? history[history.length - 1].content : '';
  if (!lastUser) {
    sendJson(res, 400, { error: 'Please type a message first.' }, cHeaders);
    return;
  }

  const ip = clientIp(req.headers, req.socket?.remoteAddress || '');
  if (!limiter.allow(ip)) {
    sendJson(res, 429, { error: 'Too many requests. Please wait a moment and try again.' }, cHeaders);
    return;
  }

  res.writeHead(200, {
    'Content-Type': 'text/event-stream; charset=utf-8',
    'Cache-Control': 'no-cache, no-transform',
    'X-Accel-Buffering': 'no',
    ...cHeaders,
  });

  const writeSse = (payload) => {
    const out = typeof payload === 'string' ? payload : JSON.stringify(payload);
    res.write(`data: ${out}\n\n`);
  };
  const sseText = (t) => writeSse({ t });
  const sseError = (m) => writeSse({ error: m });
  const sseDone = () => {
    res.write('data: [DONE]\n\n');
    res.end();
  };

  let aborted = false;
  if (typeof req.on === 'function') {
    req.on('close', () => { aborted = true; });
  }

  const attempts = buildAttempts(env);
  if (!attempts.length) {
    logFailure({ reason: 'no_api_key' }, [], opts.logger);
    sseError('The AI assistant is not configured yet.');
    sseDone();
    return;
  }

  const context = await (opts.retrieveContextFn
    ? opts.retrieveContextFn(lastUser, env)
    : retrieveContext(lastUser, env));
  const system = buildSystemPrompt(context);

  const result = await streamChat(attempts, system, history, sseText, {
    env,
    transport: opts.transport,
    logger: opts.logger,
    backoffMs: opts.backoffMs,
    budgetSeconds: opts.budgetSeconds,
    isAborted: () => aborted,
    onKeepAlive: () => {
      if (!aborted) res.write(': \n\n');
    },
  });

  if (!result.ok && result.error && !aborted) {
    sseError(result.error);
  }
  if (!aborted) sseDone();
}

export default async function handler(req, res) {
  return handleAssistantRequest(req, res);
}
