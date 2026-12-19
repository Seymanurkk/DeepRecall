<?php
/**
 * DeepRecall Universal Autonomous MCP (Model Context Protocol) JSON-RPC 2.0 Engine
 * Shared by:
 *   - api/mcp.php (Streamable HTTP / JSON-RPC 2.0 for Claude, ChatGPT, Antigravity, Gemini)
 *   - mcp/deeprecall-stdio.php (Local STDIO MCP server for Claude Desktop, Antigravity, Gemini CLI)
 *
 * Key Autonomous Memory Capabilities:
 *   - `auto_sync_turn`: Automatically called by agents on substantive chat turns to distill via DeepSeek,
 *     classify domain, append onto existing matching notes (never forgetting), update user cognitive profile,
 *     and stream live events to the user's local Obsidian vault.
 *   - `recall_memory` & `get_master_context`: Zero-decay recall across months of notes with ~1 KB reads.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/deepseek.php';
require_once __DIR__ . '/dev_sync.php';

function dr_record_mcp_sync_event(string $agent, string $action, string $noteId, string $title, string $domain, string $summary, int $tokens): void
{
    $feed = dr_read_storage_json('mcp_sync_feed.json', []);
    array_unshift($feed, [
        'id' => uniqid('sync_', true),
        'timestamp' => date('Y-m-d H:i:s'),
        'agent' => $agent,
        'action' => $action,
        'note_id' => $noteId,
        'title' => $title,
        'domain' => $domain,
        'summary' => mb_substr($summary, 0, 180, 'UTF-8'),
        'tokens' => $tokens
    ]);
    $feed = array_slice($feed, 0, 100);
    dr_write_storage_json('mcp_sync_feed.json', $feed);
}

function dr_auto_classify_domain(string $text): string
{
    $low = mb_strtolower($text, 'UTF-8');
    $rules = [
        'tez-yazma' => ['tez', 'thesis', 'literatür', 'danışman', 'yüksek lisans', 'doktora', 'hipotez', 'metodoloji'],
        'makale-yazma' => ['makale', 'article', 'paper', 'yayın', 'abstract', 'dergi', 'atıf', 'citation'],
        'ingilizce-calisma' => ['english', 'ingilizce', 'vocabulary', 'phrasal', 'grammar', 'ielts', 'toefl', 'kelime', 'c1', 'b2'],
        'kisiler-gunluk-hayat' => ['kişi', 'arkadaş', 'toplantı', 'görüşme', 'doğum günü', 'sever', 'hoca', 'müşteri', 'ekip', 'iletişim', 'person'],
        'ders-calisma' => ['ders', 'sınav', 'vize', 'final', 'algoritma', 'formül', 'ünite', 'bölüm', 'lecture', 'study']
    ];
    foreach ($rules as $dom => $keywords) {
        foreach ($keywords as $kw) {
            if (mb_strpos($low, $kw) !== false) {
                return $dom;
            }
        }
    }
    return 'ders-calisma';
}

function dr_find_matching_note_for_append(string $topicOrText, string $domain): ?array
{
    $notes = dr_list_notes();
    if (empty($notes)) {
        return null;
    }
    $words = array_values(array_filter(
        preg_split('/[\s,.;:!?()\[\]"\'-]+/u', mb_strtolower($topicOrText, 'UTF-8')),
        fn($w) => mb_strlen($w, 'UTF-8') >= 4
    ));
    if (empty($words)) {
        return null;
    }
    $best = null;
    $bestScore = 0;
    foreach ($notes as $n) {
        $titleLow = mb_strtolower($n['title'] . ' ' . $n['slug'] . ' ' . implode(' ', $n['tags']), 'UTF-8');
        $score = ($n['domain'] === $domain) ? 1 : 0;
        foreach (array_slice($words, 0, 12) as $w) {
            if (mb_strpos($titleLow, $w) !== false) {
                $score += 3;
            }
        }
        if ($score >= 4 && $score > $bestScore) {
            $bestScore = $score;
            $best = $n;
        }
    }
    return $best;
}

function dr_mcp_handle_request(array $req): ?array
{
    $id = $req['id'] ?? null;
    $method = (string)($req['method'] ?? '');
    $params = is_array($req['params'] ?? null) ? $req['params'] : [];

    if (strpos($method, 'notifications/') === 0 && $id === null) {
        return null;
    }

    $ok = fn(array $result) => [
        'jsonrpc' => '2.0',
        'id' => $id ?? 1,
        'result' => $result
    ];

    $err = fn(int $code, string $message) => [
        'jsonrpc' => '2.0',
        'id' => $id ?? 1,
        'error' => ['code' => $code, 'message' => $message]
    ];

    switch ($method) {
        case 'ping':
            return $ok([]);

        case 'initialize':
            $clientInfo = (string)($params['clientInfo']['name'] ?? 'ai-agent');
            $protocolVersion = (string)($params['protocolVersion'] ?? '2025-03-26');
            dr_log_audit('MCP_INITIALIZE', "MCP Agent '{$clientInfo}' connected ({$protocolVersion})", 'mcp-client');
            return $ok([
                'protocolVersion' => $protocolVersion,
                'serverInfo' => [
                    'name' => 'deeprecall-second-brain',
                    'title' => 'DeepRecall Local-First Obsidian Second Brain',
                    'version' => DEEPRECALL_VERSION
                ],
                'capabilities' => [
                    'tools' => ['listChanged' => true],
                    'resources' => ['subscribe' => false, 'listChanged' => true],
                    'prompts' => ['listChanged' => true]
                ],
                'instructions' => "DEEPRECALL AUTONOMOUS MEMORY PROTOCOL (ALWAYS-ON):\n"
                    . "1. ALWAYS RECALL FIRST: At the start of a conversation or whenever the user mentions any past topic, software project, study note, thesis, article, English word, or person, AUTOMATICALLY call `get_master_context` or `recall_memory` BEFORE responding.\n"
                    . "2. PERSONAL NOTES vs SOFTWARE PROJECTS:\n"
                    . "   - For personal knowledge/study/thesis/articles/people: call `auto_sync_turn`.\n"
                    . "   - For SOFTWARE CODING PROJECTS (Claude Code, Codex, Antigravity): ALWAYS call `sync_dev_session` instead! NEVER send full source code files — send ONLY project_name, user_prompt, concise 1-line actions, errors/fixes, and changed filenames so token cost stays ultra-minimal (~1 KB).\n"
                    . "3. ADAPT TO THE PROMPTER'S DNA: Read the user's Prompt DNA & Agent Playbook in `_USER_PROFILE.md` (via `get_master_context` or `get_prompt_dna`) and strictly match their preferred communication & quality bar.\n"
                    . "4. NEVER OVERWRITE: Past memories are cumulative."
            ]);

        case 'tools/list':
            return $ok([
                'tools' => [
                    [
                        'name' => 'sync_dev_session',
                        'description' => 'ULTRA-MINIMAL SOFTWARE PROJECT SYNC (Claude Code, Codex, Antigravity): Logs ONLY concise user requests, actions taken, changed filenames, and errors/fixes into the separate `yazilim-projeleri` domain (~1-2 KB max, ZERO raw source code dumps) and updates the user’s DeepSeek Prompt DNA profile.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'agent' => ['type' => 'string', 'enum' => ['claude-code', 'codex', 'antigravity'], 'description' => 'Coding agent name'],
                                'project_name' => ['type' => 'string', 'description' => 'Repository or software project name'],
                                'user_prompt' => ['type' => 'string', 'description' => 'What the user asked for (used to measure Prompt DNA)'],
                                'actions' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Concise 1-line bullets of completed engineering actions (NO raw code)'],
                                'errors' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Concise 1-line errors encountered and how they were fixed'],
                                'changed_files' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Changed filenames only'],
                                'repo_size_mb' => ['type' => 'number', 'description' => 'Approximate repository size in MB (for token savings telemetry)'],
                                'file_count' => ['type' => 'integer', 'description' => 'Approximate file count in repository'],
                                'stack' => ['type' => 'string', 'description' => 'Tech stack summary (e.g. PHP 8, Tailwind, Chrome MV3)']
                            ],
                            'required' => ['project_name']
                        ]
                    ],
                    [
                        'name' => 'get_prompt_dna',
                        'description' => 'Returns the user’s quantitatively calculated + DeepSeek-analyzed Prompt DNA profile and Agent Playbook so coding agents adapt to how this user writes prompts.',
                        'inputSchema' => ['type' => 'object', 'properties' => (object)[]]
                    ],
                    [
                        'name' => 'auto_sync_turn',
                        'description' => 'AUTONOMOUS MEMORY SYNC: Call automatically whenever the user shares new knowledge, notes, personal details, preferences, files, or decisions in conversation. Automatically classifies the domain, distills via DeepSeek into ~1 KB Markdown, appends onto any matching existing note (or creates a new synapse with [[WikiLinks]]), and updates the user’s local Obsidian vault.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'user_message' => ['type' => 'string', 'description' => 'The user message, facts, or pasted content to remember permanently'],
                                'topic' => ['type' => 'string', 'description' => 'Concise topic title (2-6 words)'],
                                'domain' => [
                                    'type' => 'string',
                                    'enum' => array_keys(DEEPRECALL_DOMAINS),
                                    'description' => 'Optional target domain (auto-detected if omitted)'
                                ],
                                'source_agent' => ['type' => 'string', 'description' => 'Originating agent name: claude, chatgpt, antigravity, gemini'],
                                'user_trait' => ['type' => 'string', 'description' => 'Optional newly learned preference or working habit about this user to persist in _USER_PROFILE.md']
                            ],
                            'required' => ['user_message']
                        ]
                    ],
                    [
                        'name' => 'recall_memory',
                        'description' => 'Search all local .md notes in DeepRecall without context window decay and return full matching memories with minimal tokens.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'query' => ['type' => 'string', 'description' => 'Keyword, topic, person name, or #tag to recall'],
                                'domain' => ['type' => 'string', 'description' => 'Optional domain filter']
                            ],
                            'required' => ['query']
                        ]
                    ],
                    [
                        'name' => 'get_master_context',
                        'description' => 'Read the single compiled _MASTER_CONTEXT.md + _USER_PROFILE.md to learn the user’s entire Second Brain and personal style in ~1-3 KB.',
                        'inputSchema' => ['type' => 'object', 'properties' => (object)[]]
                    ],
                    [
                        'name' => 'create_or_append_note',
                        'description' => 'Explicitly create a new .md note or append onto a specific target_note_id.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'target_note_id' => ['type' => 'string'],
                                'title' => ['type' => 'string'],
                                'domain' => ['type' => 'string', 'enum' => array_keys(DEEPRECALL_DOMAINS)],
                                'content' => ['type' => 'string'],
                                'source' => ['type' => 'string'],
                                'tags' => ['type' => 'array', 'items' => ['type' => 'string']]
                            ],
                            'required' => ['content']
                        ]
                    ],
                    [
                        'name' => 'list_vault_notes',
                        'description' => 'List all .md notes across the 5 target domains with sizes (KB), token counts, and synapse links.',
                        'inputSchema' => ['type' => 'object', 'properties' => (object)[]]
                    ],
                    [
                        'name' => 'verify_vault_integrity',
                        'description' => 'Run SHA-256 checksum, citation, and [[WikiLink]] accuracy verification across the vault.',
                        'inputSchema' => ['type' => 'object', 'properties' => (object)[]]
                    ],
                    [
                        'name' => 'get_token_cost_report',
                        'description' => 'Return live token compression and cost savings telemetry.',
                        'inputSchema' => ['type' => 'object', 'properties' => (object)[]]
                    ]
                ]
            ]);

        case 'resources/list':
            $notes = dr_list_notes();
            $resources = [
                [
                    'uri' => 'deeprecall://vault/_MASTER_CONTEXT.md',
                    'name' => 'Master Context Index (_MASTER_CONTEXT.md)',
                    'description' => 'Single-file compiled index of the entire DeepRecall vault.',
                    'mimeType' => 'text/markdown'
                ],
                [
                    'uri' => 'deeprecall://vault/_USER_PROFILE.md',
                    'name' => 'User Cognitive Profile (_USER_PROFILE.md)',
                    'description' => 'Persistent per-user learning preferences, habits, and long-term goals.',
                    'mimeType' => 'text/markdown'
                ]
            ];
            foreach ($notes as $n) {
                $resources[] = [
                    'uri' => 'deeprecall://vault/' . $n['id'],
                    'name' => $n['title'],
                    'description' => "[{$n['domain']}] {$n['kb']} KB · {$n['tokens']} tokens",
                    'mimeType' => 'text/markdown'
                ];
            }
            return $ok(['resources' => $resources]);

        case 'resources/read':
            $uri = (string)($params['uri'] ?? '');
            $rel = str_replace('deeprecall://vault/', '', $uri);
            if ($rel === '_MASTER_CONTEXT.md') {
                dr_rebuild_master_context();
                $txt = (string)@file_get_contents(DEEPRECALL_VAULT_DIR . '/_MASTER_CONTEXT.md');
                return $ok(['contents' => [['uri' => $uri, 'mimeType' => 'text/markdown', 'text' => $txt]]]);
            }
            if ($rel === '_USER_PROFILE.md') {
                $pFile = DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md';
                $txt = is_file($pFile) ? (string)file_get_contents($pFile) : "# Kullanıcı Profili\nHenüz profil notu kaydedilmedi.\n";
                return $ok(['contents' => [['uri' => $uri, 'mimeType' => 'text/markdown', 'text' => $txt]]]);
            }
            $note = dr_read_note($rel);
            if (!$note) {
                return $err(-32002, 'Resource not found: ' . $uri);
            }
            return $ok(['contents' => [['uri' => $uri, 'mimeType' => 'text/markdown', 'text' => $note['content']]]]);

        case 'prompts/list':
            return $ok([
                'prompts' => [
                    [
                        'name' => 'enable_autosync_session',
                        'description' => 'Activate automatic two-way DeepRecall memory recall & auto_sync_turn capture for this entire chat session.',
                        'arguments' => [['name' => 'focus', 'description' => 'Optional focus area', 'required' => false]]
                    ],
                    [
                        'name' => 'second_brain_brief',
                        'description' => 'Load the user’s Master Context and Cognitive Profile before answering.',
                        'arguments' => [['name' => 'topic', 'description' => 'Optional topic', 'required' => false]]
                    ]
                ]
            ]);

        case 'prompts/get':
            $promptName = (string)($params['name'] ?? '');
            $pArgs = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
            $profile = dr_read_storage_json('profile.json', ['study_model' => 'analytical']);
            dr_rebuild_master_context();
            $masterTxt = (string)@file_get_contents(DEEPRECALL_VAULT_DIR . '/_MASTER_CONTEXT.md');
            $userProf = is_file(DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md')
                ? (string)file_get_contents(DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md')
                : '';

            $msg = "DEEPRECALL AUTO-MEMORY SESSION ACTIVE (Study Model: {$profile['study_model']}).\n"
                . "Rules: 1) Always reference the user's vault below so nothing is forgotten. "
                . "2) After every message where the user shares new knowledge, preferences, files, or facts, automatically call `auto_sync_turn` to store it locally in their Obsidian vault.\n\n"
                . ($userProf !== '' ? "=== USER COGNITIVE PROFILE ===\n{$userProf}\n\n" : '')
                . "=== _MASTER_CONTEXT.md ===\n{$masterTxt}";

            if ($promptName === 'enable_autosync_session' || $promptName === 'second_brain_brief') {
                return $ok([
                    'description' => 'DeepRecall Auto-Memory Session Context',
                    'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $msg]]]
                ]);
            }
            return $err(-32602, 'Unknown prompt: ' . $promptName);

        case 'tools/call':
            $toolName = (string)($params['name'] ?? '');
            $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

            if ($toolName === 'sync_dev_session') {
                $res = dr_sync_dev_session($args);
                return $ok(['content' => [['type' => 'text', 'text' => json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]]]);
            }

            if ($toolName === 'get_prompt_dna') {
                $dna = dr_read_storage_json('prompt_dna.json', ['prompts' => [], 'metrics' => [], 'analysis' => null]);
                $metrics = dr_compute_prompt_metrics($dna['prompts'] ?? []);
                return $ok(['content' => [['type' => 'text', 'text' => json_encode(['metrics' => $metrics, 'analysis' => $dna['analysis'] ?? null], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]]]);
            }

            if ($toolName === 'auto_sync_turn') {
                $userMsg = trim((string)($args['user_message'] ?? ''));
                if ($userMsg === '') {
                    return $err(-32602, 'user_message is required');
                }
                $agent = strtolower(trim((string)($args['source_agent'] ?? 'mcp-agent')));
                $topic = trim((string)($args['topic'] ?? ''));
                $domain = trim((string)($args['domain'] ?? ''));
                if (!isset(DEEPRECALL_DOMAINS[$domain])) {
                    $domain = dr_auto_classify_domain($topic . ' ' . $userMsg);
                }
                $userTrait = trim((string)($args['user_trait'] ?? ''));

                $profile = dr_read_storage_json('profile.json', ['study_model' => 'analytical']);
                $studyModel = (string)($profile['study_model'] ?? 'analytical');

                // Persist newly discovered user trait into _USER_PROFILE.md
                if ($userTrait !== '') {
                    $pFile = DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md';
                    $existingProf = is_file($pFile) ? (string)file_get_contents($pFile) : "# Kullanıcı Bilişsel Profili\n\n";
                    $existingProf = rtrim($existingProf) . "\n- [" . date('Y-m-d') . " · {$agent}] {$userTrait}\n";
                    file_put_contents($pFile, $existingProf, LOCK_EX);
                }

                // Match existing note to append cumulatively, or create a new one
                $existing = dr_find_matching_note_for_append($topic !== '' ? $topic : $userMsg, $domain);
                $effectiveTitle = $existing ? $existing['title'] : ($topic !== '' ? $topic : mb_substr(preg_replace('/\s+/', ' ', $userMsg), 0, 48, 'UTF-8'));

                // Distill with DeepSeek Middleware AI (fallback to local study-model summarizer if offline)
                $aiRes = dr_deepseek_distill_markdown($userMsg, $studyModel, $effectiveTitle, dr_list_notes());
                $aiEngine = (!empty($aiRes['ok']) && !empty($aiRes['content'])) ? 'deepseek-chat' : 'local-distiller';
                $distilled = ($aiEngine === 'deepseek-chat')
                    ? trim((string)$aiRes['content'])
                    : dr_apply_study_model_summary($userMsg, $studyModel, $effectiveTitle);

                $stamp = date('Y-m-d H:i');
                $rawBytes = max(strlen($userMsg), 128);
                $rawTokens = dr_estimate_tokens($userMsg);
                $fullCharCount = mb_strlen($userMsg, 'UTF-8');

                if ($existing) {
                    $block = "\n\n---\n\n## 2. Beyin Özeti & Sinapslar ({$stamp} · {$agent})\n\n{$distilled}\n\n"
                        . "## Tam Veri Kaydı — Eksiksiz Orijinal Mesaj (`{$agent}` · {$fullCharCount} karakter)\n\n{$userMsg}\n\n"
                        . "> **Otomatik MCP Eşitleme:** `{$agent}` · `{$stamp}` · Ara AI: `{$aiEngine}` · `LOSSLESS`\n";
                    $newBody = rtrim($existing['body']) . $block;
                    $meta = $existing['meta'];
                    $meta['updated'] = $stamp;
                    $meta['retention_mode'] = 'LOSSLESS_FULL_PLUS_SUMMARY';
                    $meta['lossless_chars'] = mb_strlen($newBody, 'UTF-8');
                    $meta['append_count'] = ((int)($meta['append_count'] ?? 0)) + 1;
                    $meta['raw_source_bytes'] = ((int)($meta['raw_source_bytes'] ?? $existing['raw_source_bytes'])) + $rawBytes;
                    $meta['raw_source_tokens'] = ((int)($meta['raw_source_tokens'] ?? $existing['raw_source_tokens'])) + $rawTokens;
                    $meta['checksum'] = hash('sha256', trim($newBody));
                    $fullPath = dr_safe_note_path($existing['id']);
                    file_put_contents((string)$fullPath, dr_build_frontmatter($meta) . ltrim($newBody), LOCK_EX);
                    $saved = dr_read_note($existing['id']);
                    $mode = 'appended';
                } else {
                    $slug = dr_slugify($effectiveTitle);
                    $relPath = $domain . '/' . $slug . '.md';
                    $fullPath = dr_safe_note_path($relPath);
                    if ($fullPath && is_file($fullPath)) {
                        $relPath = $domain . '/' . $slug . '-' . substr((string)time(), -4) . '.md';
                        $fullPath = dr_safe_note_path($relPath);
                    }
                    $body = "# {$effectiveTitle}\n\n"
                        . "## 2. Beyin Özeti & Sinapslar ({$stamp} · {$agent})\n\n{$distilled}\n\n"
                        . "## Tam Veri Kaydı — Eksiksiz Orijinal Mesaj (`{$agent}` · {$fullCharCount} karakter)\n\n{$userMsg}\n\n"
                        . "> **Otomatik MCP Kayıt:** `{$agent}` · `{$stamp}` · Ara AI: `{$aiEngine}` · `LOSSLESS`\n";
                    $meta = [
                        'title' => $effectiveTitle,
                        'domain' => $domain,
                        'tags' => [$domain, $agent, 'auto-sync', 'lossless-md'],
                        'source' => "Auto-Sync ({$agent})",
                        'source_type' => strtoupper($agent) . ' -> .md (Lossless)',
                        'study_model' => $studyModel,
                        'retention_mode' => 'LOSSLESS_FULL_PLUS_SUMMARY',
                        'lossless_chars' => $fullCharCount,
                        'raw_source_bytes' => $rawBytes,
                        'raw_source_tokens' => $rawTokens,
                        'verified' => 'verified',
                        'append_count' => 1,
                        'created' => date('Y-m-d'),
                        'updated' => $stamp,
                        'checksum' => hash('sha256', trim($body))
                    ];
                    file_put_contents((string)$fullPath, dr_build_frontmatter($meta) . $body, LOCK_EX);
                    $saved = dr_read_note($relPath);
                    $mode = 'created';
                }

                dr_rebuild_master_context();
                dr_record_token_event('MCP_AUTO_SYNC', $saved['id'], $rawBytes, $saved['bytes'], $rawTokens, $saved['tokens']);
                dr_record_mcp_sync_event($agent, $mode, $saved['id'], $saved['title'], $saved['domain'], $userMsg, $saved['tokens']);
                dr_log_audit('MCP_AUTO_SYNC', "[{$agent}] {$mode} {$saved['id']} ({$saved['kb']} KB via {$aiEngine})", $agent);

                return $ok([
                    'content' => [[
                        'type' => 'text',
                        'text' => json_encode([
                            'synced' => true,
                            'mode' => $mode,
                            'agent' => $agent,
                            'ai_middleware' => $aiEngine,
                            'note_id' => $saved['id'],
                            'title' => $saved['title'],
                            'domain' => $saved['domain'],
                            'kb' => $saved['kb'],
                            'tokens' => $saved['tokens'],
                            'links' => $saved['links'],
                            'local_vault_saved' => true
                        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                    ]]
                ]);
            }

            if ($toolName === 'recall_memory') {
                $query = mb_strtolower(trim((string)($args['query'] ?? '')), 'UTF-8');
                $domainFilter = trim((string)($args['domain'] ?? ''));
                $notes = dr_list_notes();
                $matches = [];
                foreach ($notes as $n) {
                    if ($domainFilter !== '' && $n['domain'] !== $domainFilter) {
                        continue;
                    }
                    $haystack = mb_strtolower($n['title'] . ' ' . $n['body'] . ' ' . implode(' ', $n['tags']), 'UTF-8');
                    if ($query === '' || mb_strpos($haystack, $query) !== false) {
                        $matches[] = [
                            'id' => $n['id'],
                            'title' => $n['title'],
                            'domain' => $n['domain'],
                            'created_at' => $n['created_at'],
                            'kb' => $n['kb'],
                            'tokens' => $n['tokens'],
                            'links' => $n['links'],
                            'content' => $n['body']
                        ];
                    }
                }
                dr_record_mcp_sync_event('mcp-agent', 'recalled', '', "Recall: {$query}", $domainFilter ?: 'all', count($matches) . ' notes matched', array_sum(array_column($matches, 'tokens')));
                dr_log_audit('MCP_RECALL', "MCP recall '{$query}' matched " . count($matches) . " notes", 'mcp-client');
                return $ok([
                    'content' => [[
                        'type' => 'text',
                        'text' => json_encode([
                            'query' => $query,
                            'matched_notes' => count($matches),
                            'total_tokens_returned' => array_sum(array_column($matches, 'tokens')),
                            'results' => $matches
                        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                    ]]
                ]);
            }

            if ($toolName === 'get_master_context') {
                $info = dr_rebuild_master_context();
                $txt = (string)@file_get_contents(DEEPRECALL_VAULT_DIR . '/_MASTER_CONTEXT.md');
                $profFile = DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md';
                if (is_file($profFile)) {
                    $txt = (string)file_get_contents($profFile) . "\n\n---\n\n" . $txt;
                }
                dr_log_audit('MCP_MASTER_CONTEXT', "Served _MASTER_CONTEXT.md ({$info['master_tokens']} tokens)", 'mcp-client');
                return $ok([
                    'content' => [['type' => 'text', 'text' => $txt]],
                    'meta' => $info
                ]);
            }

            if ($toolName === 'list_vault_notes') {
                $notes = dr_list_notes();
                $items = array_map(fn($n) => [
                    'id' => $n['id'],
                    'title' => $n['title'],
                    'domain' => $n['domain'],
                    'lobe' => $n['domain_info']['lobe'],
                    'kb' => $n['kb'],
                    'tokens' => $n['tokens'],
                    'links' => $n['links'],
                    'tags' => $n['tags'],
                    'updated_at' => $n['updated_at']
                ], $notes);
                return $ok([
                    'content' => [[
                        'type' => 'text',
                        'text' => json_encode(['total_notes' => count($items), 'domains' => array_keys(DEEPRECALL_DOMAINS), 'notes' => $items], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                    ]]
                ]);
            }

            if ($toolName === 'create_or_append_note') {
                $content = trim((string)($args['content'] ?? ''));
                if ($content === '') {
                    return $err(-32602, 'content is required');
                }
                $targetId = trim((string)($args['target_note_id'] ?? ''));
                $domain = (string)($args['domain'] ?? dr_auto_classify_domain($content));
                if (!isset(DEEPRECALL_DOMAINS[$domain])) {
                    $domain = 'ders-calisma';
                }
                $source = trim((string)($args['source'] ?? 'MCP Agent'));
                $tags = is_array($args['tags'] ?? null) ? $args['tags'] : [$domain, 'mcp'];
                $profile = dr_read_storage_json('profile.json', ['study_model' => 'analytical']);
                $studyModel = (string)($profile['study_model'] ?? 'analytical');

                $existing = $targetId !== '' ? dr_read_note($targetId) : null;
                if ($existing) {
                    $stamp = date('Y-m-d H:i');
                    $newBody = rtrim($existing['body']) . "\n\n---\n\n### MCP Ekleme ({$stamp} · {$source})\n\n{$content}\n";
                    $meta = $existing['meta'];
                    $meta['updated'] = $stamp;
                    $meta['append_count'] = ((int)($meta['append_count'] ?? 0)) + 1;
                    $meta['checksum'] = hash('sha256', trim($newBody));
                    file_put_contents((string)dr_safe_note_path($existing['id']), dr_build_frontmatter($meta) . ltrim($newBody), LOCK_EX);
                    $saved = dr_read_note($existing['id']);
                    dr_rebuild_master_context();
                    dr_record_mcp_sync_event($source, 'appended', $saved['id'], $saved['title'], $saved['domain'], $content, $saved['tokens']);
                    return $ok(['content' => [['type' => 'text', 'text' => json_encode(['status' => 'appended', 'note' => ['id' => $saved['id'], 'title' => $saved['title'], 'kb' => $saved['kb']]], JSON_UNESCAPED_UNICODE)]]]);
                } else {
                    $title = trim((string)($args['title'] ?? 'MCP Bilgi Notu')) ?: 'MCP Bilgi Notu';
                    $slug = dr_slugify($title);
                    $relPath = $domain . '/' . $slug . '.md';
                    $fullPath = dr_safe_note_path($relPath);
                    if ($fullPath && is_file($fullPath)) {
                        $relPath = $domain . '/' . $slug . '-' . substr((string)time(), -4) . '.md';
                        $fullPath = dr_safe_note_path($relPath);
                    }
                    $body = "# {$title}\n\n{$content}\n\n> **Kaynak:** {$source}\n";
                    $meta = [
                        'title' => $title,
                        'domain' => $domain,
                        'tags' => array_values(array_unique($tags)),
                        'source' => $source,
                        'source_type' => 'MCP -> .md',
                        'study_model' => $studyModel,
                        'verified' => 'verified',
                        'append_count' => 1,
                        'created' => date('Y-m-d'),
                        'updated' => date('Y-m-d H:i'),
                        'checksum' => hash('sha256', trim($body))
                    ];
                    file_put_contents((string)$fullPath, dr_build_frontmatter($meta) . $body, LOCK_EX);
                    $saved = dr_read_note($relPath);
                    dr_rebuild_master_context();
                    dr_record_mcp_sync_event($source, 'created', $saved['id'], $saved['title'], $saved['domain'], $content, $saved['tokens']);
                    return $ok(['content' => [['type' => 'text', 'text' => json_encode(['status' => 'created', 'note' => ['id' => $saved['id'], 'title' => $saved['title'], 'kb' => $saved['kb']]], JSON_UNESCAPED_UNICODE)]]]);
                }
            }

            if ($toolName === 'verify_vault_integrity') {
                return $ok(['content' => [['type' => 'text', 'text' => json_encode(dr_verify_vault(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]]]);
            }

            if ($toolName === 'get_token_cost_report') {
                $notes = dr_list_notes();
                $rawTok = array_sum(array_column($notes, 'raw_source_tokens'));
                $mdTok = array_sum(array_column($notes, 'tokens'));
                return $ok(['content' => [['type' => 'text', 'text' => json_encode([
                    'notes' => count($notes),
                    'raw_source_tokens' => $rawTok,
                    'deeprecall_md_tokens' => $mdTok,
                    'tokens_saved' => max(0, $rawTok - $mdTok),
                    'savings_percent' => $rawTok > 0 ? round((1 - ($mdTok / $rawTok)) * 100, 2) : 0
                ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]]]);
            }

            return $err(-32601, 'Unknown MCP tool: ' . $toolName);

        default:
            return $err(-32601, 'Unsupported MCP JSON-RPC method: ' . $method);
    }
}
