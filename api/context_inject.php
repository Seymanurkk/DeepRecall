<?php
/**
 * DeepRecall Zero-Command Automatic Context Injection API
 * Given a user's outgoing prompt on Claude, ChatGPT, or Gemini, returns a compact,
 * high-signal memory packet drawn from the user's local .md vault (including conversations
 * captured from OTHER AI platforms like Gemini/ChatGPT and uploaded PDFs) so the target AI
 * automatically remembers everything WITHOUT the user giving any manual command!
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-DeepRecall-Token');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (DEEPRECALL_MCP_TOKEN !== '') {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $customToken = $_SERVER['HTTP_X_DEEPRECALL_TOKEN'] ?? '';
    $bearer = preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m) ? trim($m[1]) : $customToken;
    if (!hash_equals(DEEPRECALL_MCP_TOKEN, (string)$bearer)) {
        dr_json_response(['ok' => false, 'error' => 'Unauthorized'], 401);
    }
}

$data = $method === 'POST' ? dr_get_json_body() : $_GET;
$query = trim((string)($data['query'] ?? ''));
$platform = strtolower(trim((string)($data['platform'] ?? 'claude')));
$isFirstTurn = !isset($data['is_first_turn']) || filter_var($data['is_first_turn'], FILTER_VALIDATE_BOOLEAN);
$alreadyInjected = is_array($data['already_injected_ids'] ?? null) ? $data['already_injected_ids'] : [];

$notes = dr_list_notes();
if (empty($notes)) {
    dr_json_response([
        'ok' => true,
        'should_inject' => false,
        'context_block' => '',
        'matched_notes' => [],
        'tokens' => 0
    ]);
}

// Score every local .md note against the user's prompt + recency bonus
$stopWords = ['bir', 've', 'ile', 'için', 'bu', 'şu', 'nasıl', 'nedir', 'bana', 'benim', 'hakkında', 'daha', 'gibi', 'olan', 'the', 'and', 'for', 'with', 'that', 'this', 'what', 'about', 'from'];
$qWords = array_values(array_filter(
    preg_split('/[\s,.;:!?()\[\]"\'-]+/u', mb_strtolower($query, 'UTF-8')),
    fn($w) => mb_strlen($w, 'UTF-8') >= 3 && !in_array($w, $stopWords, true)
));

$scored = [];
foreach ($notes as $idx => $n) {
    $titleLow = mb_strtolower($n['title'] . ' ' . implode(' ', $n['tags']), 'UTF-8');
    $bodyLow = mb_strtolower($n['body'], 'UTF-8');
    $score = 0;

    foreach ($qWords as $w) {
        if (mb_strpos($titleLow, $w) !== false) {
            $score += 6;
        }
        if (mb_strpos($bodyLow, $w) !== false) {
            $score += 2;
        }
    }

    // Cross-platform boost: if user is now in Claude and asks generally on turn 1, prioritize recent notes from Gemini/ChatGPT/PDFs
    if ($isFirstTurn && $idx < 3) {
        $score += (3 - $idx);
    }

    if ($score > 0 && !in_array($n['id'], $alreadyInjected, true)) {
        $scored[] = ['score' => $score, 'note' => $n];
    }
}

usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

// On follow-up turns, only inject if there is a genuine semantic keyword match (score >= 4)
$minThreshold = $isFirstTurn ? 1 : 4;
$selected = array_values(array_filter($scored, fn($item) => $item['score'] >= $minThreshold));
$selected = array_slice($selected, 0, 2);

// Even if no specific note matched on turn 1, still inject compact _MASTER_CONTEXT + _USER_PROFILE
if (empty($selected) && !$isFirstTurn) {
    dr_json_response([
        'ok' => true,
        'should_inject' => false,
        'context_block' => '',
        'matched_notes' => [],
        'tokens' => 0
    ]);
}

$parts = [];
$parts[] = "[DeepRecall Otomatik İkinci Beyin Bağlamı — Kullanıcıdan komut almadan yerel .md kasasından otomatik aktarıldı]";

$profFile = DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md';
if ($isFirstTurn && is_file($profFile)) {
    $profTxt = trim(preg_replace('/\A---\r?\n.*?\r?\n---\r?\n?/s', '', (string)file_get_contents($profFile)));
    if ($profTxt !== '') {
        $parts[] = "## Kullanıcı Bilişsel Profili\n" . mb_substr($profTxt, 0, 700, 'UTF-8');
    }
}

if ($isFirstTurn) {
    dr_rebuild_master_context();
    $masterPath = DEEPRECALL_VAULT_DIR . '/_MASTER_CONTEXT.md';
    if (is_file($masterPath)) {
        $masterBody = trim(preg_replace('/\A---\r?\n.*?\r?\n---\r?\n?/s', '', (string)file_get_contents($masterPath)));
        $parts[] = "## Kasa İndeksi (_MASTER_CONTEXT.md)\n" . mb_substr($masterBody, 0, 2200, 'UTF-8');
    }
}

$matchedMeta = [];
foreach ($selected as $item) {
    $n = $item['note'];
    $matchedMeta[] = [
        'id' => $n['id'],
        'title' => $n['title'],
        'domain' => $n['domain'],
        'source' => $n['meta']['source'] ?? $n['source_type'],
        'kb' => $n['kb']
    ];
    // Include generous lossless body (up to 6,000 chars per matched note so details from Gemini/PDFs are intact!)
    $snippet = mb_substr(trim($n['body']), 0, 6000, 'UTF-8');
    $parts[] = "## İlgili Kayıt: {$n['title']} (`{$n['id']}` · Kaynak: " . ($n['meta']['source'] ?? $n['source_type']) . ")\n{$snippet}";
}

$parts[] = "[Bağlam Sonu — Yukarıdaki DeepRecall hafızasını doğal biçimde kullanarak aşağıdaki kullanıcı mesajına yanıt ver:]";
$contextBlock = implode("\n\n", $parts);
$tokens = dr_estimate_tokens($contextBlock);

dr_log_audit('AUTO_CONTEXT_INJECT', "Injected " . count($matchedMeta) . " note(s) ({$tokens} tok) into {$platform}", 'chrome-ext');

dr_json_response([
    'ok' => true,
    'should_inject' => true,
    'platform' => $platform,
    'matched_notes' => $matchedMeta,
    'injected_ids' => array_column($matchedMeta, 'id'),
    'tokens' => $tokens,
    'context_block' => $contextBlock
]);
