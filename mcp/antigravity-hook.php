#!/usr/bin/env php
<?php
/**
 * DeepRecall Native Antigravity (AGY) Lifecycle Hook
 * Registered in `.agents/hooks.json` and `~/.gemini/config/hooks.json`.
 *
 * Handles native Antigravity camelCase JSON payloads on STDIN:
 *   - SessionStart : Injects _USER_PROFILE.md (Prompt DNA) + active project dev log via `injectSteps`.
 *   - PostToolUse  : Automatically records tool errors into the active project's ultra-minimal dev log.
 *   - Stop         : Automatically captures the active Antigravity workspace (repo MB, file count,
 *                    changed filenames, lastUserInput, errors) in ~1-2 KB (ZERO source code dumps!)
 *                    and updates DeepSeek Prompt DNA.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

ini_set('display_errors', '0');
error_reporting(0);

require_once dirname(__DIR__) . '/api/dev_sync.php';

$rawIn = trim((string)stream_get_contents(STDIN));
$payload = $rawIn !== '' ? json_decode($rawIn, true) : [];
if (!is_array($payload)) {
    $payload = [];
}

$event = (string)($payload['hookEventName'] ?? ($argv[1] ?? 'Stop'));
$workspacePaths = is_array($payload['workspacePaths'] ?? null) ? $payload['workspacePaths'] : [];
$repoPath = (string)($workspacePaths[0] ?? ($payload['cwd'] ?? getcwd()));
$projectName = basename(rtrim($repoPath, '/')) ?: 'Antigravity-Project';
$lastUserInput = trim((string)($payload['lastUserInput'] ?? ''));
$errorStr = trim((string)($payload['error'] ?? ''));

function dr_agy_scan_repo_meta(string $repoPath): array
{
    $repoSizeMb = 0.0;
    $fileCount = 0;
    $changedFiles = [];
    $latestCommit = '';
    if (is_dir($repoPath) && function_exists('shell_exec')) {
        $safe = escapeshellarg($repoPath);
        $du = trim((string)@shell_exec("du -sk {$safe} 2>/dev/null | awk '{print $1}'"));
        if (is_numeric($du)) $repoSizeMb = round(((float)$du) / 1024, 2);

        $fc = trim((string)@shell_exec("git -C {$safe} ls-files 2>/dev/null | wc -l"));
        if (is_numeric($fc) && (int)$fc > 0) {
            $fileCount = (int)$fc;
        } else {
            $fc2 = trim((string)@shell_exec("find {$safe} -maxdepth 3 -type f -not -path '*/.*' -not -path '*/node_modules/*' 2>/dev/null | wc -l"));
            if (is_numeric($fc2)) $fileCount = (int)$fc2;
        }

        $st = trim((string)@shell_exec("git -C {$safe} status --short 2>/dev/null | head -n 12"));
        if ($st !== '') {
            foreach (preg_split('/\r?\n/', $st) as $ln) {
                $fn = trim(substr($ln, 3));
                if ($fn !== '') $changedFiles[] = $fn;
            }
        }
        $latestCommit = trim((string)@shell_exec("git -C {$safe} log -1 --pretty=%s 2>/dev/null"));
    }
    return [
        'repo_size_mb' => $repoSizeMb,
        'file_count' => $fileCount,
        'changed_files' => $changedFiles,
        'latest_commit' => $latestCommit
    ];
}

if ($event === 'SessionStart') {
    $ctxParts = [];
    $profFile = DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md';
    if (is_file($profFile)) {
        $ctxParts[] = trim((string)file_get_contents($profFile));
    }
    $projNote = dr_read_note('yazilim-projeleri/' . dr_slugify($projectName) . '.md');
    if ($projNote) {
        $ctxParts[] = "=== AKTİF PROJE GÜNLÜĞÜ ({$projectName}) ===\n" . $projNote['body'];
    }
    if (!empty($ctxParts)) {
        echo json_encode([
            'injectSteps' => [[
                'systemMessage' => [
                    'systemMessage' => "DEEPRECALL ANTIGRAVITY AUTO-MEMORY:\n\n" . implode("\n\n---\n\n", $ctxParts)
                ]
            ]]
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    } else {
        echo "{}\n";
    }
    exit(0);
}

if ($event === 'PostToolUse') {
    if ($errorStr !== '') {
        $toolName = (string)($payload['toolCall']['name'] ?? 'tool');
        $meta = dr_agy_scan_repo_meta($repoPath);
        dr_sync_dev_session([
            'agent' => 'antigravity',
            'project_name' => $projectName,
            'repo_size_mb' => $meta['repo_size_mb'],
            'file_count' => $meta['file_count'],
            'errors' => ["[{$toolName}] " . mb_substr($errorStr, 0, 150, 'UTF-8')],
            'changed_files' => $meta['changed_files']
        ]);
    }
    echo "{}\n";
    exit(0);
}

// Default: Stop event — auto-sync Antigravity project turn + update Prompt DNA
$meta = dr_agy_scan_repo_meta($repoPath);
$actions = [];
if (!empty($meta['changed_files'])) {
    $actions[] = 'Antigravity oturumu tamamlandı (' . count($meta['changed_files']) . ' dosyada değişiklik)';
} elseif ($meta['latest_commit'] !== '') {
    $actions[] = 'Son commit: ' . mb_substr($meta['latest_commit'], 0, 120, 'UTF-8');
} else {
    $actions[] = 'Antigravity proje oturumu eşitlendi';
}

$errors = [];
if ($errorStr !== '') {
    $errors[] = mb_substr($errorStr, 0, 160, 'UTF-8');
}

// Avoid duplicate prompt recording if identical to very last recorded prompt
$dnaStore = dr_read_storage_json('prompt_dna.json', ['prompts' => []]);
$lastRecorded = $dnaStore['prompts'][0]['text'] ?? '';
$promptToRecord = ($lastUserInput !== '' && $lastUserInput !== $lastRecorded) ? $lastUserInput : '';

dr_sync_dev_session([
    'agent' => 'antigravity',
    'project_name' => $projectName,
    'repo_size_mb' => $meta['repo_size_mb'],
    'file_count' => $meta['file_count'],
    'user_prompt' => $promptToRecord,
    'actions' => $actions,
    'errors' => $errors,
    'changed_files' => $meta['changed_files']
]);

// Must output valid JSON allowing clean agent stop
echo json_encode(['decision' => 'allow']) . "\n";
