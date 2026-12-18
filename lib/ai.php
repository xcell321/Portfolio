<?php
// AI chat domain: system prompt, model pick, error mapping. No SSE, no HTTP response.

function ai_map_error(int $code, string $msg = ''): string {
  $m = strtolower($msg);
  if ($code === 429 || str_contains($m, 'quota') || str_contains($m, 'rate limit')) {
    return 'Rate limit exceeded. Please try again in a moment.';
  }
  if ($code === 400 || $code === 403 || str_contains($m, 'api key') || str_contains($m, 'permission')) {
    return 'The AI assistant is misconfigured. Please try again later.';
  }
  return 'The AI assistant is unavailable right now.';
}

function ai_system_prompt(): string {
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
  $s .= "Rules: be concise (a few sentences), warm and professional. Use markdown for lists and code. ";
  $s .= "Only answer questions about {$first}, his work, skills, projects and availability; politely steer unrelated questions back. ";
  $s .= "Never invent projects, prices or availability. If unsure, suggest emailing {$email}.";
  return $s;
}

function ai_model(string $key): string {
  $forced = trim((string)env_get('GEMINI_MODEL', ''));
  if ($forced !== '' && strtolower($forced) !== 'auto') {
    return preg_replace('#^models/#', '', $forced);
  }
  $base  = rtrim((string)env_get('GEMINI_API_BASE', 'https://generativelanguage.googleapis.com/v1beta'), '/');
  $cache = sys_get_temp_dir() . '/portfolio_ai_model.json';
  if (is_file($cache)) {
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

  if ($best !== 'gemini-flash-latest') {
    @file_put_contents($cache, json_encode(['model' => $best, 'ts' => time()]));
  }
  return $best;
}
