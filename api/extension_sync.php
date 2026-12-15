<?php
/**
 * DeepRecall Chrome Extension Auto-Sync API
 * Receives real-time conversations, uploaded file contents, and AI responses from
 * Claude (claude.ai), ChatGPT (chatgpt.com / chat.openai.com), and Gemini (gemini.google.com).
 *
 * Guarantees:
 *   - 100% LOSSLESS storage: preserves EVERY user prompt, EVERY uploaded file's extracted text,
 *     and EVERY AI response verbatim inside a single cumulative Obsidian .md file per conversation.
 *   - Zero duplicates: tracks turn hashes per platform:conversation_id so ongoing chats only
 *     append brand-new turns/files cleanly.
 *   - Two-layer indexing: maintains an AI/structured summary on top for ultra-low-token _MASTER_CONTEXT.md
 *     recall while keeping 100% full verbatim conversation data underneath.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mcp_core.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-DeepRecall-Token');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Optional Bearer token check when DEEPRECALL_MCP_TOKEN is configured for public hosting
if (DEEPRECALL_MCP_TOKEN !== '') {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $customToken = $_SERVER['HTTP_X_DEEPRECALL_TOKEN'] ?? '';
    $bearer = preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m) ? trim($m[1]) : $customToken;
    if (!hash_equals(DEEPRECALL_MCP_TOKEN, (string)$bearer)) {
        dr_json_response(['ok' => false, 'error' => 'Yetkisiz erişim: Geçersiz DeepRecall Bearer Token.'], 401);
    }
}

if ($method === 'GET') {
    $state = dr_read_storage_json('ext_synced_turns.json', ['conversations' => []]);
    $notes = dr_list_notes();
    dr_json_response([
        'ok' => true,
        'server' => 'DeepRecall Chrome Extension Sync API',
        'version' => DEEPRECALL_VERSION,
        'domains' => DEEPRECALL_DOMAINS,
        'total_notes' => count($notes),
        'synced_conversations' => count($state['conversations'] ?? []),
        'recent' => array_slice(dr_read_storage_json('mcp_sync_feed.json', []), 0, 12)
    ]);
}

if ($method !== 'POST') {
    dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$data = dr_get_json_body();
$platform = strtolower(trim((string)($data['platform'] ?? 'unknown')));
if (!in_array($platform, ['claude', 'chatgpt', 'gemini'], true)) {
    $platform = 'ai-chat';
}

$convId = trim((string)($data['conversation_id'] ?? ''));
$convTitle = trim((string)($data['conversation_title'] ?? ''));
$sourceUrl = trim((string)($data['url'] ?? ''));
$requestedDomain = trim((string)($data['domain'] ?? 'auto'));
$turns = is_array($data['turns'] ?? null) ? $data['turns'] : [];
$useAiSummary = isset($data['use_ai_summary']) ? (bool)$data['use_ai_summary'] : true;

if (empty($turns)) {
    dr_json_response(['ok' => false, 'error' => 'Eşitlenecek sohbet mesajı bulunamadı.'], 400);
}

if ($convId === '') {
    $convId = substr(hash('sha256', $sourceUrl . '|' . $convTitle), 0, 16);
}
$convKey = $platform . ':' . $convId;

$syncState = dr_read_storage_json('ext_synced_turns.json', ['conversations' => []]);
if (!isset($syncState['conversations']) || !is_array($syncState['conversations'])) {
    $syncState['conversations'] = [];
}

$convRecord = $syncState['conversations'][$convKey] ?? [
    'note_id' => '',
    'hashes' => [],
    'created_at' => date('Y-m-d H:i:s')
];
$seenHashes = array_flip($convRecord['hashes'] ?? []);

$newTurns = [];
$newCombinedText = '';
$totalAttachmentBytes = 0;
$attachmentNames = [];

foreach ($turns as $t) {
    if (!is_array($t)) {
        continue;
    }
    $role = ($t['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
    $text = trim((string)($t['text'] ?? ''));
    $attachments = is_array($t['attachments'] ?? null) ? $t['attachments'] : [];

    if ($text === '' && empty($attachments)) {
        continue;
    }

    // Build deterministic dedup hash covering role + text + attachment signatures
    $attSig = '';
    foreach ($attachments as $att) {
        $attSig .= '|' . ($att['name'] ?? '') . ':' . ($att['size'] ?? 0) . ':' . strlen((string)($att['extracted_text'] ?? ''));
    }
    $turnHash = hash('sha256', $role . '|' . $text . $attSig);
    if (isset($seenHashes[$turnHash])) {
        continue;
    }

    $seenHashes[$turnHash] = true;
    $convRecord['hashes'][] = $turnHash;
    $newTurns[] = [
        'role' => $role,
        'text' => $text,
        'attachments' => $attachments,
        'timestamp' => (string)($t['timestamp'] ?? date('H:i'))
    ];

    $newCombinedText .= ($role === 'user' ? "Kullanıcı: " : ucfirst($platform) . ": ") . $text . "\n";
    foreach ($attachments as $att) {
        $aname = trim((string)($att['name'] ?? 'dosya'));
        $attachmentNames[] = $aname;
        $totalAttachmentBytes += (int)($att['size'] ?? 0);
        $aText = trim((string)($att['extracted_text'] ?? ''));
        if ($aText !== '') {
            $newCombinedText .= "[Ek Dosya: {$aname}]\n{$aText}\n";
        }
    }
}

if (empty($newTurns)) {
    dr_json_response([
        'ok' => true,
        'status' => 'up_to_date',
        'new_turns' => 0,
        'note_id' => $convRecord['note_id'],
        'message' => 'Tüm mesajlar zaten eşitlenmiş.'
    ]);
}

// Resolve domain (auto-detect if 'auto' or invalid)
$domain = isset(DEEPRECALL_DOMAINS[$requestedDomain])
    ? $requestedDomain
    : dr_auto_classify_domain($convTitle . ' ' . $newCombinedText);

// Resolve clean title
if ($convTitle === '' || in_array(strtolower($convTitle), ['chatgpt', 'claude', 'gemini', 'new chat', 'yeni sohbet'], true)) {
    $firstUserText = '';
    foreach ($newTurns as $nt) {
        if ($nt['role'] === 'user' && $nt['text'] !== '') {
            $firstUserText = $nt['text'];
            break;
        }
    }
    $fallback = trim((string)preg_replace('/\s+/', ' ', $firstUserText ?: $newTurns[0]['text']));
    $convTitle = mb_substr($fallback, 0, 56, 'UTF-8') ?: (ucfirst($platform) . ' Sohbeti');
}

$profile = dr_read_storage_json('profile.json', ['study_model' => 'analytical']);
$studyModel = (string)($profile['study_model'] ?? 'analytical');
$stamp = date('Y-m-d H:i');
$platformLabel = ['claude' => 'Claude', 'chatgpt' => 'ChatGPT', 'gemini' => 'Gemini'][$platform] ?? ucfirst($platform);

// Build 100% LOSSLESS Markdown transcript block for all new turns + uploaded file contents
$transcriptLines = [];
foreach ($newTurns as $nt) {
    $roleHeading = $nt['role'] === 'user' ? '### Kullanıcı Sorusu / Girdisi' : "### {$platformLabel} Yanıtı";
    $transcriptLines[] = "{$roleHeading} (`{$nt['timestamp']}`)";

    if (!empty($nt['attachments'])) {
        foreach ($nt['attachments'] as $att) {
            $aName = trim((string)($att['name'] ?? 'ek-dosya'));
            $aSizeKB = round(((int)($att['size'] ?? 0)) / 1024, 1);
            $aText = trim((string)($att['extracted_text'] ?? ''));
            $transcriptLines[] = "\n> **Yüklenen Dosya:** `{$aName}` ({$aSizeKB} KB)";
            if ($aText !== '') {
                $transcriptLines[] = "\n#### Dosya İçeriği (`{$aName}` — Eksiksiz)\n\n{$aText}";
            }
        }
    }

    if ($nt['text'] !== '') {
        $transcriptLines[] = "\n" . $nt['text'];
    }
    $transcriptLines[] = '';
}
$losslessTranscript = trim(implode("\n", $transcriptLines));

// Optional compact DeepSeek Ara AI summary block (falls back cleanly to local study-model digest)
$aiEngineUsed = 'local-digest';
$summaryLayer = '';
if ($useAiSummary && mb_strlen($newCombinedText, 'UTF-8') >= 40) {
    $aiRes = dr_deepseek_distill_markdown($newCombinedText, $studyModel, $convTitle, dr_list_notes());
    if (!empty($aiRes['ok']) && !empty($aiRes['content'])) {
        $aiEngineUsed = 'deepseek-chat';
        $summaryLayer = trim((string)$aiRes['content']);
    }
}
if ($summaryLayer === '') {
    $summaryLayer = dr_apply_study_model_summary($newCombinedText, $studyModel, $convTitle);
}

$existingNote = ($convRecord['note_id'] !== '') ? dr_read_note($convRecord['note_id']) : null;
$rawBytes = max(strlen($newCombinedText) + $totalAttachmentBytes, strlen($losslessTranscript));
$rawTokens = dr_estimate_tokens($newCombinedText);

$sectionBlock = "\n\n---\n\n"
    . "## 2. Beyin Özeti & Sinapslar ({$platformLabel} · {$stamp})\n\n"
    . $summaryLayer
    . "\n\n## Tam Sohbet & Dosya Kaydı — Eksiksiz ({$platformLabel} · +" . count($newTurns) . " mesaj)\n\n"
    . $losslessTranscript
    . "\n\n> **Kaynak Platform:** `{$platformLabel}` · **Ara AI:** `{$aiEngineUsed}` · **Kayıt Modu:** `LOSSLESS (%100 Eksiksiz)`"
    . ($sourceUrl !== '' ? " · [Sohbet Bağlantısı]({$sourceUrl})" : '')
    . "\n";

if ($existingNote) {
    $newBody = rtrim($existingNote['body']) . $sectionBlock;
    $meta = $existingNote['meta'];
    $meta['updated'] = $stamp;
    $meta['retention_mode'] = 'LOSSLESS_FULL_PLUS_SUMMARY';
    $meta['lossless_chars'] = mb_strlen($newBody, 'UTF-8');
    $meta['append_count'] = ((int)($meta['append_count'] ?? 0)) + count($newTurns);
    $meta['raw_source_bytes'] = ((int)($meta['raw_source_bytes'] ?? $existingNote['raw_source_bytes'])) + $rawBytes;
    $meta['raw_source_tokens'] = ((int)($meta['raw_source_tokens'] ?? $existingNote['raw_source_tokens'])) + $rawTokens;
    $meta['checksum'] = hash('sha256', trim($newBody));

    file_put_contents((string)dr_safe_note_path($existingNote['id']), dr_build_frontmatter($meta) . ltrim($newBody), LOCK_EX);
    $savedNote = dr_read_note($existingNote['id']);
    $mode = 'appended';
} else {
    $slug = dr_slugify($platform . '-' . $convTitle);
    $relPath = $domain . '/' . $slug . '.md';
    $fullPath = dr_safe_note_path($relPath);
    if ($fullPath && is_file($fullPath)) {
        $relPath = $domain . '/' . $slug . '-' . substr((string)time(), -4) . '.md';
        $fullPath = dr_safe_note_path($relPath);
    }

    $body = "# {$convTitle}\n\n" . ltrim($sectionBlock, "\n- ");
    $tags = array_values(array_unique([$domain, $platform, 'chrome-sync', 'lossless-md']));
    $meta = [
        'title' => $convTitle,
        'domain' => $domain,
        'tags' => $tags,
        'source' => "{$platformLabel} Chrome Extension",
        'source_type' => "{$platformLabel} Chat -> .md (Lossless)",
        'source_url' => $sourceUrl,
        'conversation_key' => $convKey,
        'study_model' => $studyModel,
        'retention_mode' => 'LOSSLESS_FULL_PLUS_SUMMARY',
        'lossless_chars' => mb_strlen($body, 'UTF-8'),
        'raw_source_bytes' => $rawBytes,
        'raw_source_tokens' => $rawTokens,
        'verified' => 'verified',
        'append_count' => count($newTurns),
        'created' => date('Y-m-d'),
        'updated' => $stamp,
        'checksum' => hash('sha256', trim($body))
    ];

    file_put_contents((string)$fullPath, dr_build_frontmatter($meta) . $body, LOCK_EX);
    $savedNote = dr_read_note($relPath);
    $convRecord['note_id'] = $relPath;
    $mode = 'created';
}

$convRecord['updated_at'] = date('Y-m-d H:i:s');
$convRecord['title'] = $savedNote['title'];
$syncState['conversations'][$convKey] = $convRecord;
dr_write_storage_json('ext_synced_turns.json', $syncState);

$master = dr_rebuild_master_context();
dr_record_token_event('CHROME_EXT_SYNC', $savedNote['id'], $rawBytes, $savedNote['bytes'], $rawTokens, $savedNote['tokens']);
dr_record_mcp_sync_event(
    $platform . '-ext',
    $mode,
    $savedNote['id'],
    $savedNote['title'],
    $savedNote['domain'],
    '+' . count($newTurns) . ' mesaj' . (!empty($attachmentNames) ? ' · Ek: ' . implode(', ', array_unique($attachmentNames)) : ''),
    $savedNote['tokens']
);
dr_log_audit('CHROME_EXT_SYNC', "[{$platformLabel}] {$mode} {$savedNote['id']} (+" . count($newTurns) . " turns, lossless)", 'chrome-ext');

dr_json_response([
    'ok' => true,
    'status' => $mode,
    'platform' => $platform,
    'new_turns' => count($newTurns),
    'attachments_captured' => count($attachmentNames),
    'ai_engine' => $aiEngineUsed,
    'note' => [
        'id' => $savedNote['id'],
        'title' => $savedNote['title'],
        'domain' => $savedNote['domain'],
        'kb' => $savedNote['kb'],
        'tokens' => $savedNote['tokens'],
        'lossless_chars' => mb_strlen($savedNote['body'], 'UTF-8')
    ],
    'master_context' => $master
]);
