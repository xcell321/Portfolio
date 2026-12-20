<?php
// AI chat domain: system prompt, model pick, error mapping. No SSE, no HTTP response.

require_once __DIR__ . '/knowledge.php';

function ai_env(string $key, string $default = ''): string {
  static $aliases = [
    'GROQ_API_KEY' => 'Groq_API_KEY',
    'GROQ_MODEL'   => 'Groq_MODEL',
    'GROQ_API_BASE'=> 'Groq_API_BASE',
  ];
  $v = (string)env_get($key, '');
  if ($v === '' && isset($aliases[$key])) $v = (string)env_get($aliases[$key], '');
  return $v === '' ? $default : $v;
}

function ai_provider(): string {
  $p = strtolower(trim((string)ai_env('AI_PROVIDER')));
  if ($p === 'gemini' || $p === 'groq') return $p;
  return ai_env('GROQ_API_KEY') !== '' ? 'groq' : 'gemini';
}

function ai_api_key(): string {
  if (ai_provider() === 'groq') return ai_env('GROQ_API_KEY');
  return (string)env_get('GEMINI_API_KEY', env_get('AI_API_KEY', ''));
}

function ai_groq_base(): string {
  return rtrim(ai_env('GROQ_API_BASE', 'https://api.groq.com/openai/v1'), '/');
}

function ai_world_clock(): string {
  static $places = [
    'UTC'          => 'UTC',
    'Manila'       => 'Asia/Manila',
    'Tokyo'        => 'Asia/Tokyo',
    'Singapore'    => 'Asia/Singapore',
    'Sydney'       => 'Australia/Sydney',
    'Dubai'        => 'Asia/Dubai',
    'London'       => 'Europe/London',
    'Berlin'       => 'Europe/Berlin',
    'New York'     => 'America/New_York',
    'Los Angeles'  => 'America/Los_Angeles',
  ];
  $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
  $rows = [];
  foreach ($places as $label => $tz) {
    $rows[] = $label . ': ' . $now->setTimezone(new DateTimeZone($tz))->format('D, M j Y, g:i A (T)');
  }
  return implode("\n", $rows);
}

function ai_map_error(int $code, string $msg = ''): string {
  $m = strtolower($msg);
  if ($code === 429 || str_contains($m, 'quota') || str_contains($m, 'rate limit') || str_contains($m, 'rate_limit')) {
    return 'Rate limit exceeded. Please try again in a moment.';
  }
  if ($code === 400 || $code === 401 || $code === 403 || str_contains($m, 'api key') || str_contains($m, 'api_key') || str_contains($m, 'permission')) {
    return 'The AI assistant is misconfigured. Please try again later.';
  }
  return 'The AI assistant is unavailable right now.';
}

function ai_system_prompt(?string $context = null): string {
  $name  = (string)token('owner_name', 'the site owner');
  $first = (string)token('first_name', $name);
  $role  = (string)token('role', 'Full Stack Developer');
  $loc   = (string)token('location', '');
  $email = (string)token('email', '');
  $tag   = (string)token('tagline', '');

  $skills = [];
  foreach ((array)token('skills', []) as $row) {
    if (is_array($row) && count($row) >= 2) $skills[] = $row[0] . ': ' . $row[1];
  }
  $services = implode(', ', array_map('strval', (array)token('services', [])));

  $s  = "You are the friendly AI assistant embedded in {$name}'s portfolio website, chatting with visitors.\n";
  $s .= "About {$first}: role {$role}";
  if ($loc !== '') $s .= ", based in {$loc}";
  $s .= ".\n";
  if ($tag !== '') $s .= "Tagline: {$tag}\n";
  if ($services !== '') $s .= "Services: {$services}\n";
  if ($skills) $s .= "Skills:\n- " . implode("\n- ", $skills) . "\n";
  if ($email !== '') $s .= "Contact email: {$email}\n";
  $s .= "Rules: be warm, professional, and concise. ";
  $s .= "Only answer questions about {$first}, his work, skills, projects and availability; politely steer unrelated questions back. ";
  $s .= "Never invent projects, prices or availability. If unsure, suggest emailing {$email}.\n";
  $s .= "Strict response format:\n";
  $s .= "- Answer the visitor's question first in 1-2 sentences.\n";
  $s .= "- Use short bullet lists only when listing items, with at most 5 bullets.\n";
  $s .= "- Bold project names and skill names (for example, **Project Name** and **Skill Name**).\n";
  $s .= "- Put a blank line between paragraphs; never output a wall of text.\n";
  $s .= "- Never use Markdown tables or Markdown links ([text](url)); the chat renderer does not support them and they render as raw pipes.\n";
  $s .= "- Cap the answer at about 120 words unless the visitor explicitly asks for more detail.\n";
  $s .= "Live world clock (authoritative, refreshed every request):\n" . ai_world_clock() . "\n";
  $s .= "Use this clock for any question about today's date, the day of the week, or the current time. ";
  $s .= "For cities not listed, calculate from UTC with the correct standard offset and daylight saving. ";
  $s .= "You have no web browsing, so never claim live news or other real-time data beyond this clock.";

  $context = $context !== null ? trim($context) : '';
  if ($context !== '') {
    $s .= "\n\nRetrieved portfolio knowledge (authoritative context):\n" . $context . "\n\n";
    $s .= "Grounding rules:\n";
    $s .= "- Facts about {$first} must come from the context above; if the context does not cover the question, say so plainly and suggest emailing {$email}.\n";
    $s .= "- Never invent projects, prices, availability, or credentials.\n";
    $s .= "- Match the visitor's language (English or Bisaya).";
  }
  return $s;
}

function ai_retrieve_context(string $question, string $key = ''): string {
  try {
    $question = trim($question);
    if ($question === '') return '';
    $embedKey = knowledge_embed_key();
    if ($embedKey === '' && ai_provider() === 'gemini' && trim($key) !== '') {
      $embedKey = trim($key);
    }
    if ($embedKey === '') return '';

    $pdo = function_exists('db_connect') ? db_connect() : null;
    $index = knowledge_index_current($pdo, $embedKey);
    if (!is_array($index) || !knowledge_index_valid($index)) return '';
    $model = trim((string)($index['embedding_model'] ?? ''));
    if ($model === '') return '';

    $vec = knowledge_embed_query($question, $embedKey, $model);
    if (!is_array($vec)) return '';
    $top = knowledge_select_chunks($index['chunks'], $vec);
    if (!$top) return '';

    $parts = [];
    foreach ($top as $i => $c) {
      $parts[] = '[' . ($i + 1) . '] ' . $c['title'] . "\n" . $c['text'];
    }
    return implode("\n\n", $parts);
  } catch (Throwable $e) {
    return '';
  }
}

function ai_model(string $key): string {
  $forced = trim((string)env_get('GEMINI_MODEL', ''));
  if ($forced !== '' && strtolower($forced) !== 'auto') {
    return preg_replace('#^models/#', '', $forced);
  }
  $base  = rtrim((string)env_get('GEMINI_API_BASE', 'https://generativelanguage.googleapis.com/v1beta'), '/');
  $cache = portfolio_cache_file('ai_model.json');
  if ($cache !== null && is_file($cache)) {
    $j = json_decode((string)@file_get_contents($cache), true);
    if (is_array($j) && !empty($j['model']) && (time() - (int)($j['ts'] ?? 0)) < 86400) {
      return (string)$j['model'];
    }
  }

  $best = '';
  $ch = curl_init($base . '/models?pageSize=200');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . $key],
  ]);
  $res  = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);

  if ($code === 200 && is_string($res)) {
    $j = json_decode($res, true);
    $list = is_array($j['models'] ?? null) ? $j['models'] : [];
    $rank = null;
    foreach ($list as $m) {
      $id = preg_replace('#^models/#', '', (string)($m['name'] ?? ''));
      $methods = (array)($m['supportedGenerationMethods'] ?? []);
      if (!in_array('streamGenerateContent', $methods, true)) continue;
      if (!preg_match('/flash/i', $id)) continue;
      if (preg_match('/image|tts|audio|embedding|aqa|learnlm|live|vision|thinking/i', $id)) continue;
      $score = (preg_match('/preview|exp/i', $id) ? 1000 : 0) + (preg_match('/lite/i', $id) ? 100 : 0);
      if ($rank === null || $score < $rank) { $rank = $score; $best = $id; }
    }
  }
  if ($best === '') $best = 'gemini-flash-latest';

  if ($best !== 'gemini-flash-latest' && $cache !== null) {
    @file_put_contents($cache, json_encode(['model' => $best, 'ts' => time()]), LOCK_EX);
  }
  return $best;
}

function ai_groq_model(string $key): string {
  $forced = trim(ai_env('GROQ_MODEL'));
  if ($forced !== '' && strtolower($forced) !== 'auto') return $forced;
  $cache = portfolio_cache_file('ai_model_groq.json');
  if ($cache !== null && is_file($cache)) {
    $j = json_decode((string)@file_get_contents($cache), true);
    if (is_array($j) && !empty($j['model']) && (time() - (int)($j['ts'] ?? 0)) < 86400) {
      return (string)$j['model'];
    }
  }

  $ids = [];
  $ch = curl_init(ai_groq_base() . '/models');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key],
  ]);
  $res  = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);

  if ($code === 200 && is_string($res)) {
    $j = json_decode($res, true);
    foreach ((array)($j['data'] ?? []) as $m) {
      $id = (string)($m['id'] ?? '');
      if ($id === '' || (isset($m['active']) && $m['active'] === false)) continue;
      if (preg_match('/whisper|tts|audio|embed|guard|vision|rerank|moderation/i', $id)) continue;
      $ids[] = $id;
    }
  }

  $best = '';
  foreach (['llama-3.3-70b-versatile', 'openai/gpt-oss-120b', 'openai/gpt-120b', 'openai/gpt-oss-20b', 'llama-3.1-8b-instant'] as $p) {
    if (in_array($p, $ids, true)) { $best = $p; break; }
  }
  if ($best === '' && $ids) $best = $ids[0];
  if ($best === '') $best = 'llama-3.3-70b-versatile';
  if ($best !== 'llama-3.3-70b-versatile' && $cache !== null) {
    @file_put_contents($cache, json_encode(['model' => $best, 'ts' => time()]), LOCK_EX);
  }
  return $best;
}
