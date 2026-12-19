#!/usr/bin/env php
<?php
/**
 * DeepRecall Universal Coding Agent Auto-Sync CLI Hook
 * Supports:
 *   - Claude Code (`UserPromptSubmit` / `Stop` hooks in ~/.claude/settings.json)
 *   - OpenAI Codex CLI (`notify` hook in ~/.codex/config.toml)
 *   - Antigravity / Manual Git Repo Sync (`php mcp/dev-agent-sync.php --agent=antigravity --repo=/path --prompt="..."`)
 *
 * Strictly Token-First: NEVER reads or stores full source files. Only measures repo size/file count,
 * changed filenames via git status/diff, user request, actions taken, and errors fixed!
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

ini_set('display_errors', '0');
error_reporting(0);

require_once dirname(__DIR__) . '/api/dev_sync.php';

$opts = getopt('', ['agent::', 'repo::', 'project::', 'prompt::', 'action::', 'error::', 'stack::']);
$stdinRaw = '';
if (!posix_isatty(STDIN)) {
    $stdinRaw = trim((string)stream_get_contents(STDIN));
}

$stdinJson = $stdinRaw !== '' ? json_decode($stdinRaw, true) : null;

// Support OpenAI Codex CLI passing a single JSON argument as $argv[1]
$codexArgJson = null;
if (isset($argv[1]) && strpos(trim($argv[1]), '{') === 0) {
    $codexArgJson = json_decode($argv[1], true);
}

$payload = is_array($codexArgJson) ? $codexArgJson : (is_array($stdinJson) ? $stdinJson : []);

$agent = (string)($opts['agent'] ?? ($codexArgJson ? 'codex' : ($payload['agent'] ?? 'claude-code')));
$repoPath = (string)($opts['repo'] ?? $payload['cwd'] ?? getcwd());
$projectName = (string)($opts['project'] ?? $payload['project_name'] ?? basename(rtrim($repoPath, '/')));

$userPrompt = (string)(
    $opts['prompt']
    ?? $payload['prompt']
    ?? $payload['last-assistant-message-prompt']
    ?? (is_array($payload['input-messages'] ?? null) ? end($payload['input-messages']) : '')
    ?? ''
);

$actions = [];
if (!empty($opts['action'])) $actions[] = (string)$opts['action'];
if (!empty($payload['last-assistant-message'])) {
    $actions[] = mb_substr(trim((string)$payload['last-assistant-message']), 0, 150, 'UTF-8');
}
if (!empty($payload['actions']) && is_array($payload['actions'])) {
    $actions = array_merge($actions, $payload['actions']);
}

$errors = [];
if (!empty($opts['error'])) $errors[] = (string)$opts['error'];
if (!empty($payload['errors']) && is_array($payload['errors'])) {
    $errors = array_merge($errors, $payload['errors']);
}

// Lightweight metadata-only repo scan (ZERO source file contents read!)
$repoSizeMb = 0.0;
$fileCount = 0;
$changedFiles = [];
if (is_dir($repoPath) && function_exists('shell_exec')) {
    $safeDir = escapeshellarg($repoPath);
    $duOut = trim((string)@shell_exec("du -sk {$safeDir} 2>/dev/null | awk '{print $1}'"));
    if (is_numeric($duOut)) {
        $repoSizeMb = round(((float)$duOut) / 1024, 2);
    }
    $gitFiles = trim((string)@shell_exec("git -C {$safeDir} ls-files 2>/dev/null | wc -l"));
    if (is_numeric($gitFiles) && (int)$gitFiles > 0) {
        $fileCount = (int)$gitFiles;
    }
    $statusOut = trim((string)@shell_exec("git -C {$safeDir} status --short 2>/dev/null | head -n 12"));
    if ($statusOut !== '') {
        foreach (preg_split('/\r?\n/', $statusOut) as $ln) {
            $fname = trim(substr($ln, 3));
            if ($fname !== '') $changedFiles[] = $fname;
        }
    }
}

$result = dr_sync_dev_session([
    'agent' => $agent,
    'project_name' => $projectName,
    'repo_size_mb' => $repoSizeMb,
    'file_count' => $fileCount,
    'stack' => (string)($opts['stack'] ?? ''),
    'user_prompt' => $userPrompt,
    'actions' => $actions,
    'errors' => $errors,
    'changed_files' => $changedFiles
]);

echo json_encode([
    'ok' => $result['ok'],
    'note' => $result['note'],
    'archetype' => $result['prompt_dna']['analysis']['archetype'] ?? ''
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
