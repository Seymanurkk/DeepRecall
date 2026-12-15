#!/usr/bin/env php
<?php
/**
 * DeepRecall Claude Code / Agent Auto-Sync Hook
 * Wire this into Claude Code `UserPromptSubmit` hook (~/.claude/settings.json)
 * so EVERY substantive prompt/note you type in Claude automatically syncs
 * into your local DeepRecall Obsidian .md vault without forgetting!
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(0);
}

require_once dirname(__DIR__) . '/api/mcp_core.php';

$stdin = trim((string)stream_get_contents(STDIN));
if ($stdin === '') {
    exit(0);
}

$payload = json_decode($stdin, true);
$promptText = is_array($payload)
    ? trim((string)($payload['prompt'] ?? $payload['message'] ?? $payload['content'] ?? ''))
    : $stdin;

// Skip trivial 1-word greetings; capture real knowledge, notes, facts, and questions
if (mb_strlen($promptText, 'UTF-8') < 18) {
    exit(0);
}

$agent = is_array($payload) && !empty($payload['agent']) ? (string)$payload['agent'] : 'claude';

dr_mcp_handle_request([
    'jsonrpc' => '2.0',
    'id' => 1,
    'method' => 'tools/call',
    'params' => [
        'name' => 'auto_sync_turn',
        'arguments' => [
            'user_message' => $promptText,
            'source_agent' => $agent
        ]
    ]
]);
