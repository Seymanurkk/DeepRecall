#!/usr/bin/env php
<?php
/**
 * DeepRecall Claude Code Two-Way Zero-Command Hook (`UserPromptSubmit`)
 * Wire into `~/.claude/settings.json` -> `hooks.UserPromptSubmit`:
 *   1. AUTOMATICALLY INJECTS relevant local DeepRecall memories (including chats synced from
 *      Gemini, ChatGPT, and uploaded PDFs) invisibly into Claude's context via `additionalContext`
 *      WITHOUT the user typing any command!
 *   2. AUTOMATICALLY SYNCS substantive user prompts back into the local DeepRecall .md vault.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(0);
}

ini_set('display_errors', '0');
error_reporting(0);

require_once dirname(__DIR__) . '/api/mcp_core.php';

$stdin = trim((string)stream_get_contents(STDIN));
if ($stdin === '') {
    exit(0);
}

$payload = json_decode($stdin, true);
$promptText = is_array($payload)
    ? trim((string)($payload['prompt'] ?? $payload['message'] ?? $payload['content'] ?? ''))
    : $stdin;

if ($promptText === '') {
    exit(0);
}

// 1. AUTOMATIC RECALL: Build invisible context from local .md vault (Gemini/ChatGPT/PDF notes)
$notes = dr_list_notes();
$qWords = array_values(array_filter(
    preg_split('/[\s,.;:!?()\[\]"\'-]+/u', mb_strtolower($promptText, 'UTF-8')),
    fn($w) => mb_strlen($w, 'UTF-8') >= 3
));

$scored = [];
foreach ($notes as $idx => $n) {
    $hay = mb_strtolower($n['title'] . ' ' . $n['body'] . ' ' . implode(' ', $n['tags']), 'UTF-8');
    $score = ($idx < 2) ? 1 : 0;
    foreach ($qWords as $w) {
        if (mb_strpos($hay, $w) !== false) {
            $score += 3;
        }
    }
    if ($score > 0) {
        $scored[] = ['score' => $score, 'note' => $n];
    }
}
usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

$ctxParts = [];
$profFile = DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md';
if (is_file($profFile)) {
    $ctxParts[] = trim((string)file_get_contents($profFile));
}
dr_rebuild_master_context();
$masterFile = DEEPRECALL_VAULT_DIR . '/_MASTER_CONTEXT.md';
if (is_file($masterFile)) {
    $ctxParts[] = mb_substr(trim((string)file_get_contents($masterFile)), 0, 2500, 'UTF-8');
}
foreach (array_slice($scored, 0, 2) as $item) {
    $n = $item['note'];
    $ctxParts[] = "### İlgili DeepRecall Notu: {$n['title']} ({$n['id']})\n" . mb_substr($n['body'], 0, 5000, 'UTF-8');
}

// 2. AUTOMATIC CAPTURE: Sync substantive new user prompts into local .md vault
if (mb_strlen($promptText, 'UTF-8') >= 24) {
    dr_mcp_handle_request([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'auto_sync_turn',
            'arguments' => [
                'user_message' => $promptText,
                'source_agent' => 'claude-code'
            ]
        ]
    ]);
}

// 3. Emit invisible Claude Code `UserPromptSubmit` context injection JSON to STDOUT
if (!empty($ctxParts)) {
    echo json_encode([
        'hookSpecificOutput' => [
            'hookEventName' => 'UserPromptSubmit',
            'additionalContext' => "DEEPRECALL LOCAL SECOND BRAIN MEMORY (AUTO-INJECTED):\n\n" . implode("\n\n---\n\n", $ctxParts)
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}
