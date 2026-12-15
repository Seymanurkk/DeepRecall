<?php
/**
 * DeepRecall — DeepSeek Ara Yapay Zeka (Intermediary AI Engine)
 * Acts as the intelligent middleware layer between Raw User Data / Notes and the .md Synapse Vault:
 *   - action=status          : Check DeepSeek middleware configuration & connectivity
 *   - action=ask             : Second Brain Q&A powered by DeepSeek using lightweight _MASTER_CONTEXT.md
 *   - action=distill         : Distill raw text into ~1 KB Markdown tailored to the user's study model + [[WikiLinks]]
 *   - action=verify_ai       : AI-assisted factual consistency & citation review on a note
 *   - action=suggest_synapses: Discover hidden semantic [[WikiLink]] connections across vault notes
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/**
 * Shared reusable PHP helper to call DeepSeek Chat Completions API.
 * Can be called directly from api/notes.php, api/verify.php, or api/deepseek.php.
 */
function dr_call_deepseek(string $systemPrompt, string $userPrompt, float $temperature = 0.35, int $maxTokens = 1200): array
{
    $apiKey = DEEPRECALL_DEEPSEEK_API_KEY;
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'DEEPRECALL_DEEPSEEK_API_KEY tanımlı değil.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL eklentisi aktif değil.'];
    }

    $payload = [
        'model' => DEEPRECALL_DEEPSEEK_MODEL,
        'messages' => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt]
        ],
        'temperature' => $temperature,
        'max_tokens' => $maxTokens,
        'stream' => false
    ];

    $ch = curl_init(DEEPRECALL_DEEPSEEK_BASE_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
    ]);

    $rawResp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($rawResp === false || $curlErr !== '') {
        return ['ok' => false, 'error' => 'DeepSeek bağlantı hatası: ' . $curlErr];
    }

    $decoded = json_decode((string)$rawResp, true);
    if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded)) {
        $apiMsg = $decoded['error']['message'] ?? ("HTTP {$httpCode}");
        return ['ok' => false, 'error' => 'DeepSeek API hatası: ' . $apiMsg, 'http_code' => $httpCode];
    }

    $text = trim((string)($decoded['choices'][0]['message']['content'] ?? ''));
    $usage = $decoded['usage'] ?? [
        'prompt_tokens' => dr_estimate_tokens($systemPrompt . $userPrompt),
        'completion_tokens' => dr_estimate_tokens($text),
        'total_tokens' => dr_estimate_tokens($systemPrompt . $userPrompt . $text)
    ];

    return [
        'ok' => true,
        'model' => $decoded['model'] ?? DEEPRECALL_DEEPSEEK_MODEL,
        'content' => $text,
        'usage' => $usage
    ];
}

/**
 * Distills raw text/PDF extract into ultra-clean ~1 KB Markdown tailored to the user's 2nd Brain study model,
 * automatically connecting to existing vault notes using [[WikiLink]] syntax.
 */
function dr_deepseek_distill_markdown(string $rawText, string $studyModel, string $title, array $existingNotes = []): array
{
    $modelHints = [
        'analytical' => 'Akademik & Analitik: Temel tez, alt kavramlar, neden-sonuç ilişkileri ve kısa sonuç paragrafı.',
        'cornell' => 'Cornell Metodu: Anahtar Kavramlar (İpuçları), Yapılandırılmış Notlar ve en altta 2 cümlelik Sentez Özeti.',
        'visual' => 'Görsel & Sinaptik: ASCII kavram akış şeması (```text```), madde madde görsel ilişkiler ve hafıza kancaları.',
        'socratic' => 'Sokratik Sorgulama: Konuyu derinleştiren 3 kritik soru ve her sorunun altında net, kanıtlı yanıtlar.',
        'bullet' => 'Hızlı Madde İşaretli: Maksimum bilgi yoğunluğu, minimum kelime, net kısa maddeler.'
    ];
    $styleGuide = $modelHints[$studyModel] ?? $modelHints['analytical'];

    $existingList = [];
    foreach (array_slice($existingNotes, 0, 25) as $n) {
        $existingList[] = "- [[{$n['slug']}]] ({$n['title']} · {$n['domain']})";
    }
    $vaultContext = !empty($existingList)
        ? "Mevcut kasa düğümleri (ilgiliyse mutlaka [[slug]] biçiminde sinaps bağlantısı kur):\n" . implode("\n", $existingList)
        : "Kasa henüz yeni; en önemli 2-3 kavramı #etiket olarak işaretle.";

    $systemPrompt = "Sen DeepRecall sisteminin Ara Yapay Zeka (DeepSeek Middleware) motorusun.\n"
        . "ÖNEMLİ: Sistem, belgenin %100 eksiksiz tam metnini zaten bu özetin hemen altına kayıpsız olarak ekleyecektir.\n"
        . "Senin görevin, üstte yer alacak hızlı tarama indeksini ve çalışma modeline uygun yapılandırılmış 2. Beyin özetini üretmektir.\n"
        . "Kurallar:\n"
        . "1. Yalnızca temiz Markdown üret (YAML frontmatter veya ana # başlık ekleme; ### alt başlıklar kullan).\n"
        . "2. Çalışma modeline birebir uy: {$styleGuide}\n"
        . "3. Mevcut kasa düğümleriyle ilişkiliyse mutlaka [[slug]] biçiminde WikiLink sinapsı kur.\n"
        . "4. Kaynak metindeki önemli kavram, kişi, tarih ve tanımları atlamadan özetle.\n"
        . "5. Metin Türkçe ise Türkçe, İngilizce ise İngilizce üret.";

    // Provide generous context window to DeepSeek for summarizing long documents accurately
    $clippedRaw = mb_strlen($rawText, 'UTF-8') > 24000
        ? mb_substr($rawText, 0, 18000, 'UTF-8') . "\n\n[... orta bölüm tam veri kaydında eksiksiz saklandı ...]\n\n" . mb_substr($rawText, -6000, null, 'UTF-8')
        : $rawText;
    $userPrompt = "Başlık: {$title}\nToplam Eksiksiz Karakter: " . mb_strlen($rawText, 'UTF-8') . "\n\n{$vaultContext}\n\nKaynak İçeriği:\n{$clippedRaw}";

    $res = dr_call_deepseek($systemPrompt, $userPrompt, 0.3, 1100);
    if ($res['ok'] && $res['content'] !== '') {
        dr_log_audit('DEEPSEEK_DISTILL', "DeepSeek distilled '{$title}' ({$studyModel}, " . ($res['usage']['total_tokens'] ?? 0) . " tok)", 'deepseek-ai');
        return $res;
    }
    return $res;
}

// Direct HTTP API handling (only execute when called directly as an endpoint, not when required by notes.php)
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $key = DEEPRECALL_DEEPSEEK_API_KEY;
        dr_json_response([
            'ok' => true,
            'configured' => $key !== '',
            'model' => DEEPRECALL_DEEPSEEK_MODEL,
            'endpoint' => DEEPRECALL_DEEPSEEK_BASE_URL,
            'key_preview' => $key !== '' ? substr($key, 0, 6) . '••••••••' . substr($key, -4) : null,
            'role' => 'Ara Yapay Zeka (DeepSeek Middleware: Damıtma, 2. Beyin Sohbeti, Sinaps Keşfi, Doğruluk Kontrolü)'
        ]);
    }

    if ($method !== 'POST') {
        dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
    }

    $data = dr_get_json_body();
    $action = (string)($data['action'] ?? 'ask');

    if ($action === 'ping') {
        $res = dr_call_deepseek(
            'You are DeepRecall middleware AI. Reply in one short Turkish sentence confirming connection.',
            'DeepRecall DeepSeek Ara Yapay Zeka bağlantı testi. Kısaca aktif olduğunu onayla.',
            0.2,
            80
        );
        dr_json_response($res, $res['ok'] ? 200 : 502);
    }

    if ($action === 'ask') {
        $question = trim((string)($data['question'] ?? ''));
        if ($question === '') {
            dr_json_response(['ok' => false, 'error' => 'Soru boş olamaz.'], 400);
        }

        $notes = dr_list_notes();
        $master = dr_rebuild_master_context();
        $masterTxt = (string)@file_get_contents(DEEPRECALL_VAULT_DIR . '/_MASTER_CONTEXT.md');
        $profile = dr_read_storage_json('profile.json', ['study_model' => 'analytical']);

        // Also pull top 3 most relevant full notes by keyword overlap so recall is deep & exact
        $qWords = array_values(array_filter(preg_split('/[\s,.;:!?]+/u', mb_strtolower($question, 'UTF-8')), fn($w) => mb_strlen($w, 'UTF-8') >= 3));
        $scored = [];
        foreach ($notes as $n) {
            $hay = mb_strtolower($n['title'] . ' ' . $n['body'] . ' ' . implode(' ', $n['tags']), 'UTF-8');
            $hits = 0;
            foreach ($qWords as $w) {
                if (mb_strpos($hay, $w) !== false) {
                    $hits++;
                }
            }
            if ($hits > 0) {
                $scored[] = ['hits' => $hits, 'note' => $n];
            }
        }
        usort($scored, fn($a, $b) => $b['hits'] <=> $a['hits']);
        $topNotesTxt = '';
        foreach (array_slice($scored, 0, 3) as $item) {
            $n = $item['note'];
            // Provide full lossless note body (up to 28K chars per note) so zero details are missed!
            $topNotesTxt .= "\n\n### Düğüm: [[{$n['slug']}]] ({$n['title']})\n" . mb_substr($n['body'], 0, 28000, 'UTF-8');
        }

        $systemPrompt = "Sen DeepRecall İkinci Beyin sisteminin DeepSeek tabanlı Ara Yapay Zeka asistanısın.\n"
            . "Kullanıcının çalışma modeli: {$profile['study_model']}.\n"
            . "Aşağıdaki tek dosya _MASTER_CONTEXT.md indeksini ve eşleşen .md notlarını kullanarak cevap ver.\n"
            . "Atıf yaparken mutlaka [[slug]] biçiminde sinaps bağlantısı kullan. Kasa boşsa bunu nazikçe belirtip yine de faydalı yanıt ver.";

        $userPrompt = "=== _MASTER_CONTEXT.md ({$master['master_kb']} KB / {$master['master_tokens']} tok) ===\n"
            . mb_substr($masterTxt, 0, 5000, 'UTF-8')
            . ($topNotesTxt !== '' ? "\n\n=== İlgili Tam .md Düğümleri ===" . $topNotesTxt : '')
            . "\n\n=== Kullanıcı Sorusu ===\n{$question}";

        $res = dr_call_deepseek($systemPrompt, $userPrompt, 0.4, 1300);
        if ($res['ok']) {
            dr_log_audit('DEEPSEEK_ASK', "DeepSeek answered query (" . ($res['usage']['total_tokens'] ?? 0) . " tokens)", 'deepseek-ai');
        }
        $res['context_meta'] = [
            'master_kb' => $master['master_kb'],
            'master_tokens' => $master['master_tokens'],
            'matched_notes' => count(array_slice($scored, 0, 3))
        ];
        dr_json_response($res, $res['ok'] ? 200 : 502);
    }

    if ($action === 'distill') {
        $text = trim((string)($data['text'] ?? ''));
        $title = trim((string)($data['title'] ?? 'Damıtılmış Not'));
        $model = (string)($data['study_model'] ?? 'analytical');
        if ($text === '') {
            dr_json_response(['ok' => false, 'error' => 'Damıtılacak metin boş olamaz.'], 400);
        }
        $res = dr_deepseek_distill_markdown($text, $model, $title, dr_list_notes());
        dr_json_response($res, $res['ok'] ? 200 : 502);
    }

    if ($action === 'verify_ai') {
        $noteId = trim((string)($data['note_id'] ?? ''));
        $note = $noteId !== '' ? dr_read_note($noteId) : null;
        if (!$note) {
            dr_json_response(['ok' => false, 'error' => 'Doğrulanacak not bulunamadı.'], 404);
        }
        $systemPrompt = "Sen DeepRecall Veri Doğruluk Denetçisisin (DeepSeek AI). "
            . "Verilen Markdown notunu olgusal doğruluk, mantıksal tutarlılık, eksik kaynak/atıf ve bağlam bütünlüğü açısından kısa ve net biçimde incele. "
            . "En üstte 0-100 arası 'Güven Skoru', ardından madde madde bulgular ve önerilen iyileştirmeleri yaz.";
        $res = dr_call_deepseek($systemPrompt, "Başlık: {$note['title']}\n\n{$note['body']}", 0.2, 850);
        if ($res['ok']) {
            dr_log_audit('DEEPSEEK_VERIFY', "AI accuracy review on {$note['id']}", 'deepseek-ai');
        }
        dr_json_response($res, $res['ok'] ? 200 : 502);
    }

    if ($action === 'suggest_synapses') {
        $noteId = trim((string)($data['note_id'] ?? ''));
        $note = $noteId !== '' ? dr_read_note($noteId) : null;
        if (!$note) {
            dr_json_response(['ok' => false, 'error' => 'Not bulunamadı.'], 404);
        }
        $all = dr_list_notes();
        $others = [];
        foreach ($all as $o) {
            if ($o['id'] === $note['id']) {
                continue;
            }
            $others[] = "- [[{$o['slug']}]] ({$o['title']} · {$o['domain']} · Etiketler: " . implode(', ', $o['tags']) . ")";
        }
        $systemPrompt = "Sen DeepRecall Sinaps Keşif Motorusun. Verilen not ile mevcut diğer notlar arasındaki anlamlı sinaps ilişkilerini tespit et, eklenecek [[slug]] bağlantılarını ve neden bağlantılı olduklarını kısa maddelerle öner.";
        $userPrompt = "Aktif Not: {$note['title']}\n{$note['body']}\n\nDiğer Kasa Düğümleri:\n" . (!empty($others) ? implode("\n", $others) : 'Henüz başka not yok; bu not için geleceğe dönük 3 yeni sinaps düğümü öner.');
        $res = dr_call_deepseek($systemPrompt, $userPrompt, 0.35, 700);
        dr_json_response($res, $res['ok'] ? 200 : 502);
    }

    dr_json_response(['ok' => false, 'error' => 'Bilinmeyen DeepSeek aksiyonu: ' . $action], 400);
}
