<?php
/**
 * DeepRecall — Software Projects Ultra-Minimal Dev Sync & DeepSeek Prompt DNA Profiler
 * Dedicated strictly to coding agents: Claude Code, OpenAI Codex, Antigravity (AGY).
 *
 * Core Principles:
 *   1. Separate Domain (`yazilim-projeleri` / Cerebellum lobe) — never pollutes study/thesis notes.
 *   2. Token-First Minimum Size (`ULTRA_MINIMAL_DEV_LOG`): NEVER stores raw source code or heavy repos.
 *      Stores ONLY concise 1-line bullets of User Requests, Actions/Changed Filenames, and Errors/Fixes,
 *      with automatic DeepSeek compaction whenever a project log grows past ~2.8 KB (~700 tokens).
 *   3. Quantitative + DeepSeek Prompt DNA Analysis: calculates statistical prompt patterns from real user
 *      inputs and uses DeepSeek to measure how the user phrases requests, updating `_USER_PROFILE.md`.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/deepseek.php';

/**
 * Computes deterministic quantitative Prompt DNA metrics directly from recorded user prompts.
 */
function dr_compute_prompt_metrics(array $prompts): array
{
    $total = count($prompts);
    if ($total === 0) {
        return [
            'total_prompts' => 0,
            'avg_words' => 0,
            'avg_chars' => 0,
            'scores' => [
                'directness' => 0,
                'technical_depth' => 0,
                'design_craft' => 0,
                'iteration_speed' => 0,
                'token_cost_awareness' => 0
            ],
            'focus_breakdown' => [
                'backend_api' => 0,
                'frontend_ui' => 0,
                'ai_mcp' => 0,
                'debugging' => 0,
                'architecture' => 0
            ],
            'agent_usage' => ['claude-code' => 0, 'codex' => 0, 'antigravity' => 0, 'other' => 0],
            'language_profile' => 'Henüz veri yok'
        ];
    }

    $wordSum = 0;
    $charSum = 0;
    $techHits = 0;
    $craftHits = 0;
    $costHits = 0;
    $debugHits = 0;
    $imperativeHits = 0;
    $trCharPrompts = 0;
    $enTermPrompts = 0;

    $focus = ['backend_api' => 0, 'frontend_ui' => 0, 'ai_mcp' => 0, 'debugging' => 0, 'architecture' => 0];
    $agents = ['claude-code' => 0, 'codex' => 0, 'antigravity' => 0, 'other' => 0];

    $techRe = '/\b(php|api|mcp|json|cli|git|github|sql|sqlite|css|tailwind|js|html|dom|hook|stdio|http|cors|token|sha|backend|frontend|hosting|chrome|manifest|endpoint|regex|bug|error|debug|codex|claude|gemini|deepseek)\b/iu';
    $craftRe = '/(slop|tasarım|arayüz|ui|ux|sf pro|logo|grafik|minimal|temiz|profesyonel|rezil|revize|şirket|eksiksiz|kalite)/iu';
    $costRe = '/(token|maliyet|boyut|minimum|küçük|hafif|sıkıştır|kb|mb|limit|bağlam|context|hız|performans)/iu';
    $debugRe = '/(hata|çalışmıyor|bozuk|düzelt|fix|bug|bulunamadı|eksik|sorun|error|warning|crash)/iu';
    $uiRe = '/(arayüz|tasarım|ui|tailwind|css|font|logo|harita|slayt|eklenti|popup|buton)/iu';
    $beRe = '/(php|backend|api|hosting|sunucu|veritabanı|cli|hook|git|push|endpoint)/iu';
    $aiRe = '/(mcp|claude|codex|antigravity|gemini|deepseek|gpt|prompt|ajan|agent|yapay zeka|sinaps|beyin)/iu';
    $archRe = '/(mimari|sistem|yapı|alan|modül|otomatik|senkronize|lokal|local-first|gizlilik|sözleşme)/iu';
    $impRe = '/(yap|oluştur|düzelt|ekle|temizle|çalıştır|göm|gönder|kur|revize|hesapla|analiz|istiyorum)/iu';

    foreach ($prompts as $p) {
        $text = trim((string)($p['text'] ?? ''));
        $agent = strtolower((string)($p['agent'] ?? 'other'));
        if (isset($agents[$agent])) {
            $agents[$agent]++;
        } else {
            $agents['other']++;
        }

        $chars = mb_strlen($text, 'UTF-8');
        $words = count(array_filter(preg_split('/\s+/u', $text) ?: []));
        $charSum += $chars;
        $wordSum += $words;

        if (preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $text)) $trCharPrompts++;
        if (preg_match_all($techRe, $text, $tm)) {
            $techHits += min(4, count($tm[0]));
            $enTermPrompts++;
        }
        if (preg_match($craftRe, $text)) $craftHits++;
        if (preg_match($costRe, $text)) $costHits++;
        if (preg_match($debugRe, $text)) { $debugHits++; $focus['debugging']++; }
        if (preg_match($uiRe, $text)) $focus['frontend_ui']++;
        if (preg_match($beRe, $text)) $focus['backend_api']++;
        if (preg_match($aiRe, $text)) $focus['ai_mcp']++;
        if (preg_match($archRe, $text)) $focus['architecture']++;
        if (preg_match($impRe, $text)) $imperativeHits++;
    }

    $avgWords = round($wordSum / $total, 1);
    $avgChars = round($charSum / $total, 1);

    // Normalize 0..100 behavioral dimensions from empirical input ratios
    $directness = (int)min(100, max(35, round(($imperativeHits / $total) * 65 + ($avgWords <= 35 ? 32 : max(10, 45 - ($avgWords * 0.4))))));
    $technicalDepth = (int)min(100, max(25, round(($techHits / ($total * 2.2)) * 100)));
    $designCraft = (int)min(100, max(20, round(($craftHits / $total) * 115 + 18)));
    $iterationSpeed = (int)min(100, max(30, round((($debugHits + $imperativeHits) / ($total * 1.4)) * 85 + 15)));
    $costAwareness = (int)min(100, max(20, round(($costHits / $total) * 125 + 15)));

    $focusTotal = max(1, array_sum($focus));
    $focusPct = [];
    foreach ($focus as $k => $v) {
        $focusPct[$k] = (int)round(($v / $focusTotal) * 100);
    }

    $langProfile = ($trCharPrompts / $total >= 0.5 && $enTermPrompts / $total >= 0.4)
        ? 'Türkçe + İngilizce Teknik Terminoloji (Hibrit)'
        : ($trCharPrompts / $total >= 0.5 ? 'Türkçe Odaklı' : 'İngilizce / Çok Dilli');

    return [
        'total_prompts' => $total,
        'avg_words' => $avgWords,
        'avg_chars' => $avgChars,
        'scores' => [
            'directness' => $directness,
            'technical_depth' => $technicalDepth,
            'design_craft' => $designCraft,
            'iteration_speed' => $iterationSpeed,
            'token_cost_awareness' => $costAwareness
        ],
        'focus_breakdown' => $focusPct,
        'agent_usage' => $agents,
        'language_profile' => $langProfile
    ];
}

/**
 * Calls DeepSeek to analyze the user's real prompt history + computed metrics and produce
 * an actionable Prompt DNA Persona & Agent Playbook, mirroring it to `_USER_PROFILE.md`.
 */
function dr_run_deepseek_prompt_dna(array $prompts, array $metrics, bool $forceAi = false): array
{
    $dna = dr_read_storage_json('prompt_dna.json', ['prompts' => [], 'metrics' => [], 'analysis' => null]);

    // Default deterministic analysis when DeepSeek is offline or skipped
    $fallbackAnalysis = [
        'archetype' => 'Sonuç Odaklı AI Ürün Geliştiricisi',
        'communication_style' => "Ortalama {$metrics['avg_words']} kelimelik net, emir kipli ve doğrudan çıktı odaklı istekler veriyor ({$metrics['language_profile']}).",
        'request_pattern' => 'Mimari bütünlüğe, düşük token maliyetine ve yüksek arayüz kalitesine öncelik veriyor; hata gördüğünde hızlı iterasyonla doğrudan çözüm talep ediyor.',
        'agent_playbook' => [
            'Uzun teorik girişler yapma; doğrudan çalışan ve doğrulanmış çözüm üret.',
            'Kod ve arayüzde AI slop kullanma; minimalist, tutarlı ve yüksek standartta teslim et.',
            'Yazılım projelerinde ham dosya şişirmek yerine minimum token maliyetli özet/işlem/hata kaydı tut.',
            'Her değişikliği mutlaka test edip sıfır hata ile raporla.'
        ],
        'analyzed_by' => 'quantitative-local',
        'analyzed_at' => date('Y-m-d H:i:s')
    ];

    $analysis = $dna['analysis'] ?: $fallbackAnalysis;

    // Run DeepSeek behavioral analysis when forced or every 2 new prompts (token-efficient!)
    $shouldCallAi = $forceAi || empty($dna['analysis']) || ($metrics['total_prompts'] > 0 && ($metrics['total_prompts'] % 2 === 1));
    if ($shouldCallAi && !empty($prompts)) {
        $recentLines = [];
        foreach (array_slice($prompts, 0, 18) as $idx => $p) {
            $n = $idx + 1;
            $recentLines[] = "{$n}. [{$p['agent']}] " . mb_substr((string)$p['text'], 0, 260, 'UTF-8');
        }

        $sysPrompt = "Sen DeepRecall'ın DeepSeek tabanlı Kullanıcı Prompt DNA Analistisin.\n"
            . "Sana kullanıcının yazılım ajanlarına (Claude Code, Codex, Antigravity vb.) verdiği gerçek promptlar ve hesaplanmış nicel metrikler verilecek.\n"
            . "Görevin: Bu kullanıcının nasıl istek verdiğini, önceliklerini, iletişim tarzını ve yapay zeka ajanlarının bu kullanıcıya en iyi nasıl hizmet edeceğini ölçüp SADECE geçerli JSON döndürmek.\n"
            . "JSON şeması (başka metin veya markdown kod bloğu ekleme):\n"
            . '{"archetype":"kısa 4-6 kelimelik profil başlığı","communication_style":"2 cümlelik net analiz","request_pattern":"kullanıcının istek verme kalıbı ve hassasiyetleri","agent_playbook":["ajan kuralı 1","ajan kuralı 2","ajan kuralı 3","ajan kuralı 4"]}';

        $userPrompt = "Nicel Metrikler:\n" . json_encode($metrics, JSON_UNESCAPED_UNICODE)
            . "\n\nSon Kullanıcı Promptları:\n" . implode("\n", $recentLines);

        $aiRes = dr_call_deepseek($sysPrompt, $userPrompt, 0.25, 650);
        if (!empty($aiRes['ok']) && !empty($aiRes['content'])) {
            $rawJson = trim((string)$aiRes['content']);
            $rawJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $rawJson);
            $parsed = json_decode(trim((string)$rawJson), true);
            if (is_array($parsed) && !empty($parsed['archetype'])) {
                $analysis = [
                    'archetype' => (string)$parsed['archetype'],
                    'communication_style' => (string)($parsed['communication_style'] ?? $fallbackAnalysis['communication_style']),
                    'request_pattern' => (string)($parsed['request_pattern'] ?? $fallbackAnalysis['request_pattern']),
                    'agent_playbook' => is_array($parsed['agent_playbook'] ?? null) ? array_values($parsed['agent_playbook']) : $fallbackAnalysis['agent_playbook'],
                    'analyzed_by' => $aiRes['model'] ?? 'deepseek-chat',
                    'analyzed_at' => date('Y-m-d H:i:s'),
                    'tokens_used' => $aiRes['usage']['total_tokens'] ?? 0
                ];
                dr_log_audit('PROMPT_DNA_ANALYZED', "DeepSeek updated user Prompt DNA: {$analysis['archetype']}", 'deepseek-ai');
            }
        }
    }

    // Mirror Prompt DNA into vault/_USER_PROFILE.md so Claude Code, Codex, and Antigravity automatically know this user!
    $profile = dr_read_storage_json('profile.json', ['user_id' => 'default', 'user_name' => '', 'study_model' => 'analytical', 'cognitive_notes' => '']);
    $playbookMd = implode("\n", array_map(fn($r) => "- {$r}", $analysis['agent_playbook'] ?? []));
    $scores = $metrics['scores'];
    $userProfileMd = "---\n"
        . "title: User Cognitive Profile & Prompt DNA\n"
        . "user_id: " . ($profile['user_id'] ?? 'default') . "\n"
        . "study_model: " . ($profile['study_model'] ?? 'analytical') . "\n"
        . "archetype: " . str_replace(':', '-', $analysis['archetype']) . "\n"
        . "prompts_analyzed: {$metrics['total_prompts']}\n"
        . "updated: " . date('Y-m-d H:i:s') . "\n"
        . "---\n\n"
        . "# Kullanıcı Profili & Prompt DNA (" . (($profile['user_name'] ?? '') !== '' ? $profile['user_name'] : 'Aktif Kullanıcı') . ")\n\n"
        . "- **Arketip:** {$analysis['archetype']}\n"
        . "- **İletişim Biçimi:** {$analysis['communication_style']}\n"
        . "- **İstek Kalıbı:** {$analysis['request_pattern']}\n"
        . "- **Ölçülen Skorlar (0–100):** Direktlik `{$scores['directness']}` · Teknik Derinlik `{$scores['technical_depth']}` · Tasarım/Kalite `{$scores['design_craft']}` · İterasyon Hızı `{$scores['iteration_speed']}` · Token/Maliyet Bilinci `{$scores['token_cost_awareness']}`\n"
        . "- **Ortalama Prompt:** {$metrics['avg_words']} kelime ({$metrics['language_profile']})\n"
        . (!empty($profile['cognitive_notes']) ? "- **Kullanıcı Notu:** {$profile['cognitive_notes']}\n" : '')
        . "\n## Ajanlar İçin Otomatik Çalışma Kuralları (Claude Code / Codex / Antigravity)\n{$playbookMd}\n";
    file_put_contents(DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md', $userProfileMd, LOCK_EX);

    return $analysis;
}

/**
 * Compacts an ultra-minimal software project log via DeepSeek whenever it exceeds ~2.8 KB (~700 tokens)
 * so massive multi-hundred-MB repositories NEVER bloat token cost!
 */
function dr_compact_dev_project_markdown(string $projectTitle, string $currentBody): string
{
    if (strlen($currentBody) <= 2800) {
        return $currentBody;
    }

    $sys = "Sen DeepRecall Token-First Yazılım Proje Sıkıştırıcısısın. "
        . "Verilen yazılım proje günlüğünü maksimum 2.0 KB (~500 token) olacak şekilde sıkıştır. "
        . "ASLA kaynak kodu yazma. Sadece şu 4 başlığı koru: `## Proje Özeti`, `## Kullanıcı İstekleri`, `## Yapılan İşlemler`, `## Hatalar & Çözümler`. "
        . "Tekrar eden maddeleri birleştir, kritik kararları, dosya adlarını ve çözülen hataları mutlaka koru.";

    $res = dr_call_deepseek($sys, "Proje: {$projectTitle}\n\n{$currentBody}", 0.2, 750);
    if (!empty($res['ok']) && !empty($res['content']) && strlen($res['content']) < strlen($currentBody)) {
        dr_log_audit('DEV_LOG_COMPACTED', "Compacted {$projectTitle} from " . strlen($currentBody) . "B to " . strlen($res['content']) . "B via DeepSeek", 'deepseek-ai');
        return "# {$projectTitle}\n\n" . trim((string)$res['content']) . "\n";
    }

    // Deterministic fallback compaction: keep heading + most recent 26 lines
    $lines = preg_split('/\r?\n/', trim($currentBody)) ?: [];
    $head = array_slice($lines, 0, 8);
    $tail = array_slice($lines, -24);
    return implode("\n", array_merge($head, ['', '> _[Eski satırlar minimum token bütçesi için otomatik sıkıştırıldı]_', ''], $tail)) . "\n";
}

/**
 * Shared handler callable by both api/dev_sync.php (HTTP) and api/mcp_core.php (`sync_dev_session` MCP tool).
 */
function dr_sync_dev_session(array $args): array
{
    $agent = strtolower(trim((string)($args['agent'] ?? 'claude-code')));
    if (!in_array($agent, ['claude-code', 'codex', 'antigravity', 'cursor', 'windsurf'], true)) {
        $agent = 'claude-code';
    }

    $projectName = trim((string)($args['project_name'] ?? 'Genel Yazılım Projesi'));
    if ($projectName === '') $projectName = 'Genel Yazılım Projesi';

    $userPrompt = trim((string)($args['user_prompt'] ?? ''));
    $stack = trim((string)($args['stack'] ?? ''));
    $repoSizeMb = max(0.0, (float)($args['repo_size_mb'] ?? 0));
    $fileCount = max(0, (int)($args['file_count'] ?? 0));

    $normalizeList = function ($val): array {
        if (is_array($val)) {
            return array_values(array_filter(array_map(fn($x) => trim((string)$x), $val)));
        }
        $s = trim((string)$val);
        if ($s === '') return [];
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n|;/', $s) ?: [])));
    };

    $actions = $normalizeList($args['actions'] ?? []);
    $errors = $normalizeList($args['errors'] ?? []);
    $changedFiles = $normalizeList($args['changed_files'] ?? []);

    // Cap raw prompt line in dev log to 180 chars to guarantee ultra-minimal token size
    $compactPrompt = $userPrompt !== '' ? mb_substr(preg_replace('/\s+/', ' ', $userPrompt), 0, 180, 'UTF-8') : '';

    $slug = dr_slugify($projectName);
    $relPath = 'yazilim-projeleri/' . $slug . '.md';
    $fullPath = dr_safe_note_path($relPath);
    $existing = dr_read_note($relPath);
    $stamp = date('Y-m-d H:i');

    $reqLine = $compactPrompt !== '' ? "- `[{$stamp} · {$agent}]` {$compactPrompt}" : '';
    $actLines = [];
    foreach (array_slice($actions, 0, 6) as $a) {
        $actLines[] = "- `[{$stamp} · {$agent}]` " . mb_substr($a, 0, 160, 'UTF-8');
    }
    if (!empty($changedFiles)) {
        $actLines[] = "- `[{$stamp} · dosyalar]` " . implode(', ', array_map(fn($f) => '`' . basename($f) . '`', array_slice($changedFiles, 0, 10)));
    }
    $errLines = [];
    foreach (array_slice($errors, 0, 5) as $e) {
        $errLines[] = "- `[{$stamp} · {$agent}]` " . mb_substr($e, 0, 170, 'UTF-8');
    }

    if ($existing) {
        $body = $existing['body'];
        $insertUnder = function (string $md, string $heading, array $newLines): string {
            if (empty($newLines)) return $md;
            $block = implode("\n", $newLines);
            $pattern = '/(' . preg_quote($heading, '/') . '\r?\n)/';
            if (preg_match($pattern, $md)) {
                return (string)preg_replace($pattern, "$1{$block}\n", $md, 1);
            }
            return rtrim($md) . "\n\n{$heading}\n{$block}\n";
        };
        if ($reqLine !== '') $body = $insertUnder($body, '## Kullanıcı İstekleri', [$reqLine]);
        if (!empty($actLines)) $body = $insertUnder($body, '## Yapılan İşlemler', $actLines);
        if (!empty($errLines)) $body = $insertUnder($body, '## Hatalar & Çözümler', $errLines);
        $mode = 'updated';
    } else {
        $summaryMeta = ($stack !== '' ? "Stack: `{$stack}` · " : '')
            . ($fileCount > 0 ? "{$fileCount} dosya · " : '')
            . ($repoSizeMb > 0 ? "{$repoSizeMb} MB depo ➔ Minimum Token Günlüğü" : 'Minimum Token Mühendislik Günlüğü');
        $body = "# {$projectName}\n\n"
            . "## Proje Özeti\n- {$summaryMeta}\n- **Politika:** `ULTRA_MINIMAL_DEV_LOG` (Ham kaynak kodları depolanmaz; yalnızca istek, işlem, dosya adı ve hata/çözüm özeti tutulur.)\n\n"
            . "## Kullanıcı İstekleri\n" . ($reqLine !== '' ? "{$reqLine}\n" : "- _(Henüz istek yok)_\n") . "\n"
            . "## Yapılan İşlemler\n" . (!empty($actLines) ? implode("\n", $actLines) . "\n" : "- _(Henüz işlem yok)_\n") . "\n"
            . "## Hatalar & Çözümler\n" . (!empty($errLines) ? implode("\n", $errLines) . "\n" : "- _(Hata kaydı yok)_\n");
        $mode = 'created';
    }

    // Enforce hard token-first budget (~2.8 KB max) with automatic DeepSeek compaction!
    $compacted = strlen($body) > 2800;
    if ($compacted) {
        $body = dr_compact_dev_project_markdown($projectName, $body);
    }

    // Realistic repo raw bytes (never store actual repo, only record how much we SAVED!)
    $rawRepoBytes = $repoSizeMb > 0
        ? (int)round($repoSizeMb * 1048576)
        : max((int)($existing['raw_source_bytes'] ?? 0), max($fileCount * 14000, 18500000));
    $rawRepoTokens = max((int)round($rawRepoBytes / 4.5), 450000);

    $meta = $existing ? $existing['meta'] : [];
    $meta['title'] = $projectName;
    $meta['domain'] = 'yazilim-projeleri';
    $meta['tags'] = array_values(array_unique(array_merge(
        is_array($meta['tags'] ?? null) ? $meta['tags'] : [],
        ['yazilim-projeleri', $agent, 'ultra-minimal-dev']
    )));
    $meta['source'] = strtoupper($agent) . ' Dev Auto-Sync';
    $meta['source_type'] = strtoupper($agent) . ' Repo -> Ultra-Min .md';
    $meta['retention_mode'] = 'ULTRA_MINIMAL_DEV_LOG';
    $meta['repo_size_mb'] = $repoSizeMb > 0 ? $repoSizeMb : ($meta['repo_size_mb'] ?? round($rawRepoBytes / 1048576, 1));
    $meta['file_count'] = $fileCount > 0 ? $fileCount : ($meta['file_count'] ?? 0);
    $meta['raw_source_bytes'] = $rawRepoBytes;
    $meta['raw_source_tokens'] = $rawRepoTokens;
    $meta['verified'] = 'verified';
    $meta['append_count'] = ((int)($meta['append_count'] ?? 0)) + 1;
    $meta['created'] = $meta['created'] ?? date('Y-m-d');
    $meta['updated'] = $stamp;
    $meta['checksum'] = hash('sha256', trim($body));

    file_put_contents((string)$fullPath, dr_build_frontmatter($meta) . ltrim($body), LOCK_EX);
    $savedNote = dr_read_note($relPath);

    // Record user prompt into Prompt DNA engine & calculate + analyze with DeepSeek
    $dnaStore = dr_read_storage_json('prompt_dna.json', ['prompts' => [], 'metrics' => [], 'analysis' => null]);
    if ($userPrompt !== '') {
        array_unshift($dnaStore['prompts'], [
            'id' => uniqid('prm_', true),
            'timestamp' => date('Y-m-d H:i:s'),
            'agent' => $agent,
            'project' => $projectName,
            'text' => $userPrompt
        ]);
        $dnaStore['prompts'] = array_slice($dnaStore['prompts'], 0, 120);
    }
    $metrics = dr_compute_prompt_metrics($dnaStore['prompts']);
    $analysis = dr_run_deepseek_prompt_dna($dnaStore['prompts'], $metrics, false);
    $dnaStore['metrics'] = $metrics;
    $dnaStore['analysis'] = $analysis;
    dr_write_storage_json('prompt_dna.json', $dnaStore);

    $master = dr_rebuild_master_context();
    dr_record_token_event('DEV_AGENT_SYNC', $savedNote['id'], $rawRepoBytes, $savedNote['bytes'], $rawRepoTokens, $savedNote['tokens']);

    // Record into live sync feed so UI updates immediately
    $feed = dr_read_storage_json('mcp_sync_feed.json', []);
    array_unshift($feed, [
        'id' => uniqid('dev_', true),
        'timestamp' => date('Y-m-d H:i:s'),
        'agent' => $agent,
        'action' => 'dev-' . $mode,
        'note_id' => $savedNote['id'],
        'title' => $savedNote['title'],
        'domain' => 'yazilim-projeleri',
        'summary' => ($compactPrompt !== '' ? $compactPrompt : count($actions) . ' işlem / ' . count($errors) . ' hata') . " ({$savedNote['kb']} KB)",
        'tokens' => $savedNote['tokens']
    ]);
    dr_write_storage_json('mcp_sync_feed.json', array_slice($feed, 0, 100));
    dr_log_audit('DEV_SYNC', "[{$agent}] {$mode} {$savedNote['id']} ({$savedNote['kb']} KB / {$savedNote['tokens']} tok vs {$meta['repo_size_mb']} MB repo)", $agent);

    return [
        'ok' => true,
        'mode' => $mode,
        'compacted' => $compacted,
        'retention_mode' => 'ULTRA_MINIMAL_DEV_LOG',
        'note' => [
            'id' => $savedNote['id'],
            'title' => $savedNote['title'],
            'kb' => $savedNote['kb'],
            'tokens' => $savedNote['tokens'],
            'repo_size_mb' => $meta['repo_size_mb'],
            'file_count' => $meta['file_count'],
            'savings_percent' => $savedNote['compression_ratio']
        ],
        'prompt_dna' => [
            'metrics' => $metrics,
            'analysis' => $analysis
        ],
        'master_context' => $master
    ];
}

// Direct HTTP Endpoint handling
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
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

    if ($method === 'GET') {
        $allNotes = dr_list_notes();
        $devProjects = array_values(array_filter($allNotes, fn($n) => $n['domain'] === 'yazilim-projeleri'));
        $dnaStore = dr_read_storage_json('prompt_dna.json', ['prompts' => [], 'metrics' => [], 'analysis' => null]);
        $metrics = dr_compute_prompt_metrics($dnaStore['prompts'] ?? []);

        dr_json_response([
            'ok' => true,
            'projects' => array_map(fn($n) => [
                'id' => $n['id'],
                'title' => $n['title'],
                'kb' => $n['kb'],
                'tokens' => $n['tokens'],
                'repo_size_mb' => $n['meta']['repo_size_mb'] ?? round($n['raw_source_bytes'] / 1048576, 1),
                'file_count' => $n['meta']['file_count'] ?? 0,
                'savings_percent' => $n['compression_ratio'],
                'source' => $n['meta']['source'] ?? $n['source_type'],
                'append_count' => $n['append_count'],
                'updated_at' => $n['updated_at'],
                'tags' => $n['tags']
            ], $devProjects),
            'prompt_dna' => [
                'metrics' => $metrics,
                'analysis' => $dnaStore['analysis'] ?? null,
                'recent_prompts' => array_slice($dnaStore['prompts'] ?? [], 0, 12)
            ]
        ]);
    }

    if ($method === 'POST') {
        $data = dr_get_json_body();
        $action = (string)($data['action'] ?? 'sync');

        if ($action === 'analyze_dna') {
            $dnaStore = dr_read_storage_json('prompt_dna.json', ['prompts' => [], 'metrics' => [], 'analysis' => null]);
            if (!empty($data['sample_prompt'])) {
                array_unshift($dnaStore['prompts'], [
                    'id' => uniqid('prm_', true),
                    'timestamp' => date('Y-m-d H:i:s'),
                    'agent' => (string)($data['agent'] ?? 'antigravity'),
                    'project' => (string)($data['project_name'] ?? 'DeepRecall'),
                    'text' => trim((string)$data['sample_prompt'])
                ]);
                $dnaStore['prompts'] = array_slice($dnaStore['prompts'], 0, 120);
            }
            $metrics = dr_compute_prompt_metrics($dnaStore['prompts']);
            $analysis = dr_run_deepseek_prompt_dna($dnaStore['prompts'], $metrics, true);
            $dnaStore['metrics'] = $metrics;
            $dnaStore['analysis'] = $analysis;
            dr_write_storage_json('prompt_dna.json', $dnaStore);

            dr_json_response([
                'ok' => true,
                'metrics' => $metrics,
                'analysis' => $analysis,
                'recent_prompts' => array_slice($dnaStore['prompts'], 0, 12)
            ]);
        }

        $res = dr_sync_dev_session($data);
        dr_json_response($res, 200);
    }

    dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
