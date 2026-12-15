<?php
/**
 * DeepRecall Notes & Incremental File Ingestion API
 * Supports:
 * - GET: list all .md notes + master context stats + study profile
 * - GET ?id=domain/slug.md: fetch single note + backlinks
 * - POST action=create|save: create or update .md note with SHA-256 checksum
 * - POST action=append_ingest: upload/ingest file or raw text -> distill to lightweight .md -> append onto existing note or create new synapse!
 * - POST action=delete: delete a note
 * - POST action=save_profile: save user's personalized 2nd Brain study model
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/deepseek.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $id = $_GET['id'] ?? '';
    if ($id !== '') {
        $note = dr_read_note($id);
        if (!$note) {
            dr_json_response(['ok' => false, 'error' => 'Note not found'], 404);
        }
        // Compute backlinks
        $all = dr_list_notes();
        $backlinks = [];
        foreach ($all as $other) {
            if ($other['id'] === $note['id']) {
                continue;
            }
            foreach ($other['links'] as $lk) {
                if (
                    strtolower(dr_slugify($lk)) === strtolower($note['slug']) ||
                    strtolower(trim($lk)) === strtolower($note['title'])
                ) {
                    $backlinks[] = [
                        'id' => $other['id'],
                        'title' => $other['title'],
                        'domain' => $other['domain'],
                        'color' => $other['domain_info']['color']
                    ];
                    break;
                }
            }
        }
        $note['backlinks'] = $backlinks;
        dr_json_response(['ok' => true, 'note' => $note]);
    }

    $notes = dr_list_notes();
    $master = dr_rebuild_master_context();
    $profile = dr_read_storage_json('profile.json', [
        'user_name' => '',
        'study_model' => 'analytical',
        'auto_summarize' => true,
        'local_first_shield' => true,
        'language' => 'tr'
    ]);

    dr_json_response([
        'ok' => true,
        'domains' => DEEPRECALL_DOMAINS,
        'notes' => $notes,
        'master_context' => $master,
        'profile' => $profile,
        'sovereignty' => DEEPRECALL_DATA_SOVEREIGNTY
    ]);
}

if ($method === 'POST') {
    // Handle multipart file upload OR JSON body
    $isMultipart = !empty($_FILES) || (isset($_POST['action']) && $_POST['action'] !== '');
    $data = $isMultipart ? $_POST : dr_get_json_body();
    $action = $data['action'] ?? 'save';

    if ($action === 'save_profile') {
        $profile = [
            'user_name' => trim((string)($data['user_name'] ?? 'Kullanıcı')),
            'study_model' => (string)($data['study_model'] ?? 'analytical'),
            'auto_summarize' => (bool)($data['auto_summarize'] ?? true),
            'local_first_shield' => true,
            'language' => in_array(($data['language'] ?? 'tr'), ['tr', 'en', 'de'], true) ? $data['language'] : 'tr',
            'updated_at' => date('Y-m-d H:i:s')
        ];
        dr_write_storage_json('profile.json', $profile);
        dr_log_audit('PROFILE_UPDATE', '2nd Brain study model set to: ' . $profile['study_model'], 'user');
        dr_json_response(['ok' => true, 'profile' => $profile]);
    }

    if ($action === 'delete') {
        $id = (string)($data['id'] ?? '');
        $fullPath = dr_safe_note_path($id);
        if (!$fullPath || !is_file($fullPath)) {
            dr_json_response(['ok' => false, 'error' => 'Note not found'], 404);
        }
        unlink($fullPath);
        $master = dr_rebuild_master_context();
        dr_log_audit('NOTE_DELETE', "Deleted note {$id}", 'user');
        dr_json_response(['ok' => true, 'deleted' => $id, 'master_context' => $master]);
    }

    if ($action === 'append_ingest') {
        // Incremental ingestion: upload a file (or raw text) -> distill into lightweight .md -> append onto existing note or create new one!
        $targetNoteId = trim((string)($data['target_note_id'] ?? ''));
        $domain = (string)($data['domain'] ?? 'ders-calisma');
        if (!isset(DEEPRECALL_DOMAINS[$domain])) {
            $domain = 'ders-calisma';
        }
        $studyModel = (string)($data['study_model'] ?? 'analytical');
        $rawText = trim((string)($data['raw_text'] ?? ''));
        $clientExtractedText = trim((string)($data['extracted_full_text'] ?? ''));
        $sourceName = trim((string)($data['source_name'] ?? 'Manuel Kaynak'));
        $simulatedRawBytes = (int)($data['raw_bytes'] ?? 0);

        // If an actual file was uploaded
        if (!empty($_FILES['file'])) {
            $uploadErr = (int)($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadErr !== UPLOAD_ERR_OK && $uploadErr !== UPLOAD_ERR_NO_FILE) {
                $errMap = [
                    UPLOAD_ERR_INI_SIZE => 'Dosya boyutu PHP upload_max_filesize sınırını aşıyor.',
                    UPLOAD_ERR_FORM_SIZE => 'Dosya boyutu form sınırını aşıyor.',
                    UPLOAD_ERR_PARTIAL => 'Dosya kısmen yüklendi, lütfen tekrar deneyin.',
                    UPLOAD_ERR_NO_TMP_DIR => 'Geçici yükleme dizini bulunamadı.',
                    UPLOAD_ERR_CANT_WRITE => 'Dosya diske yazılamadı.'
                ];
                dr_json_response(['ok' => false, 'error' => $errMap[$uploadErr] ?? 'Dosya yükleme hatası (kod: ' . $uploadErr . ')'], 400);
            }
            if ($uploadErr === UPLOAD_ERR_OK) {
                $tmpPath = $_FILES['file']['tmp_name'];
                $sourceName = basename((string)$_FILES['file']['name']);
                $simulatedRawBytes = max((int)$_FILES['file']['size'], 1024);
                $ext = strtolower(pathinfo($sourceName, PATHINFO_EXTENSION));

                // Prefer lossless client-side PDF.js full multi-page text when provided, otherwise run server lossless extractor
                $extracted = ($clientExtractedText !== '' && mb_strlen($clientExtractedText, 'UTF-8') >= 20)
                    ? $clientExtractedText
                    : dr_extract_text_from_file($tmpPath, $ext, $sourceName);

                if ($extracted !== '') {
                    $rawText = ($rawText !== '' && $rawText !== '.')
                        ? $rawText . "\n\n" . $extracted
                        : $extracted;
                }
            }
        } elseif ($clientExtractedText !== '') {
            $rawText = ($rawText !== '' && $rawText !== '.')
                ? $rawText . "\n\n" . $clientExtractedText
                : $clientExtractedText;
        }

        if ($rawText === '' || $rawText === '.') {
            dr_json_response(['ok' => false, 'error' => 'İçerik veya dosya gerekli'], 400);
        }

        // Typical raw PDF/DOCX equivalent if user pasted notes from a heavy doc
        $rawBytes = $simulatedRawBytes > 0 ? $simulatedRawBytes : max(strlen($rawText) * 24, 1024);
        $rawTokens = max(dr_estimate_tokens($rawText), (int)round($rawBytes / 4.2));

        // Fix empty title fallback: use uploaded filename cleanly when user leaves Title empty
        $providedTitle = trim((string)($data['title'] ?? ''));
        $fallbackFileTitle = trim((string)pathinfo($sourceName, PATHINFO_FILENAME));
        $effectiveTitle = $providedTitle !== '' ? $providedTitle : ($fallbackFileTitle !== '' ? $fallbackFileTitle : 'Yeni Bilgi Düğümü');

        $existingNote = $targetNoteId !== '' ? dr_read_note($targetNoteId) : null;
        $titleForSummary = $existingNote ? $existingNote['title'] : $effectiveTitle;

        // TWO-LAYER LOSSLESS ARCHITECTURE:
        // Layer 1: Compact AI Summary & [[WikiLink]] Synapses (fast indexing for _MASTER_CONTEXT.md)
        // Layer 2: 100% LOSSLESS COMPLETE FULL DATA (zero omitted words, paragraphs, or pages!)
        $aiEngineUsed = 'local-summarizer';
        $aiDistill = dr_deepseek_distill_markdown($rawText, $studyModel, $titleForSummary, dr_list_notes());
        if (!empty($aiDistill['ok']) && !empty($aiDistill['content'])) {
            $aiEngineUsed = 'deepseek-chat';
            $summaryLayer = trim((string)$aiDistill['content']);
        } else {
            $summaryLayer = dr_apply_study_model_summary($rawText, $studyModel, $titleForSummary);
        }

        $stamp = date('Y-m-d H:i');
        $fullCharCount = mb_strlen($rawText, 'UTF-8');
        $losslessBlock = "\n\n---\n\n"
            . "## 2. Beyin Özeti & Sinaps İndeksi ({$stamp})\n\n"
            . $summaryLayer
            . "\n\n## Tam Veri Kaydı — Eksiksiz Orijinal İçerik (`{$sourceName}` · {$fullCharCount} karakter)\n\n"
            . $rawText
            . "\n\n> **Eklenen Kaynak:** `{$sourceName}` · **Ara AI:** `{$aiEngineUsed}` · **Kayıt Modu:** `LOSSLESS (%100 Eksiksiz Tam Veri + Özet)` · **Ham Boyut:** " . round($rawBytes / 1048576, 2) . " MB ➔ **Kümülatif Bellek Koruma Aktif**\n";

        if ($existingNote) {
            // APPEND onto existing note so older memories AND new full text are NEVER lost!
            $meta = $existingNote['meta'];
            $newBody = rtrim($existingNote['body']) . $losslessBlock;
            $meta['updated'] = $stamp;
            $meta['retention_mode'] = 'LOSSLESS_FULL_PLUS_SUMMARY';
            $meta['lossless_chars'] = mb_strlen($newBody, 'UTF-8');
            $meta['append_count'] = ((int)($meta['append_count'] ?? 0)) + 1;
            $meta['raw_source_bytes'] = ((int)($meta['raw_source_bytes'] ?? $existingNote['raw_source_bytes'])) + $rawBytes;
            $meta['raw_source_tokens'] = ((int)($meta['raw_source_tokens'] ?? $existingNote['raw_source_tokens'])) + $rawTokens;
            $meta['checksum'] = hash('sha256', trim($newBody));

            $finalContent = dr_build_frontmatter($meta) . ltrim($newBody);
            $fullPath = dr_safe_note_path($existingNote['id']);
            file_put_contents((string)$fullPath, $finalContent, LOCK_EX);

            $mdBytes = strlen($losslessBlock);
            $mdTokens = dr_estimate_tokens($losslessBlock);
            dr_record_token_event('INCREMENTAL_APPEND', $existingNote['id'], $rawBytes, $mdBytes, $rawTokens, $mdTokens);
            dr_log_audit('INCREMENTAL_APPEND', "Losslessly appended {$sourceName} ({$fullCharCount} chars) onto {$existingNote['id']}", 'user');
            $master = dr_rebuild_master_context();

            dr_json_response([
                'ok' => true,
                'mode' => 'appended',
                'retention_mode' => 'LOSSLESS_FULL_PLUS_SUMMARY',
                'lossless_chars' => $fullCharCount,
                'ai_engine' => $aiEngineUsed,
                'note' => dr_read_note($existingNote['id']),
                'compression' => [
                    'source_name' => $sourceName,
                    'raw_bytes' => $rawBytes,
                    'md_bytes' => $mdBytes,
                    'raw_tokens' => $rawTokens,
                    'md_tokens' => $mdTokens,
                    'tokens_saved' => max(0, $rawTokens - $mdTokens),
                    'reduction_percent' => round((1 - ($mdBytes / max(1, $rawBytes))) * 100, 2)
                ],
                'master_context' => $master
            ]);
        } else {
            // Create a brand new LOSSLESS .md note (Summary + 100% Complete Original Content)
            $title = $effectiveTitle;
            $slug = dr_slugify($title);
            $relPath = $domain . '/' . $slug . '.md';
            $fullPath = dr_safe_note_path($relPath);
            if ($fullPath && is_file($fullPath)) {
                $relPath = $domain . '/' . $slug . '-' . substr((string)time(), -4) . '.md';
                $fullPath = dr_safe_note_path($relPath);
            }
            $body = "# {$title}\n\n" . ltrim($losslessBlock, "\n- ");
            $meta = [
                'title' => $title,
                'domain' => $domain,
                'tags' => [$domain, 'lossless-md', 'local-first'],
                'source' => $sourceName,
                'source_type' => strtoupper(pathinfo($sourceName, PATHINFO_EXTENSION) ?: 'DOC') . ' -> .md (Lossless)',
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
            $finalContent = dr_build_frontmatter($meta) . $body;
            file_put_contents((string)$fullPath, $finalContent, LOCK_EX);

            $mdBytes = strlen($finalContent);
            $mdTokens = dr_estimate_tokens($finalContent);
            dr_record_token_event('INGEST_NEW_MD', $relPath, $rawBytes, $mdBytes, $rawTokens, $mdTokens);
            dr_log_audit('INGEST_NEW_MD', "Losslessly stored {$sourceName} ({$fullCharCount} chars) into {$relPath}", 'user');
            $master = dr_rebuild_master_context();

            dr_json_response([
                'ok' => true,
                'mode' => 'created',
                'retention_mode' => 'LOSSLESS_FULL_PLUS_SUMMARY',
                'lossless_chars' => $fullCharCount,
                'ai_engine' => $aiEngineUsed,
                'note' => dr_read_note($relPath),
                'compression' => [
                    'source_name' => $sourceName,
                    'raw_bytes' => $rawBytes,
                    'md_bytes' => $mdBytes,
                    'raw_tokens' => $rawTokens,
                    'md_tokens' => $mdTokens,
                    'tokens_saved' => max(0, $rawTokens - $mdTokens),
                    'reduction_percent' => round((1 - ($mdBytes / max(1, $rawBytes))) * 100, 2)
                ],
                'master_context' => $master
            ]);
        }
    }

    // Standard create / save
    $id = trim((string)($data['id'] ?? ''));
    $title = trim((string)($data['title'] ?? ''));
    $domain = (string)($data['domain'] ?? 'ders-calisma');
    if (!isset(DEEPRECALL_DOMAINS[$domain])) {
        $domain = 'ders-calisma';
    }
    $content = (string)($data['content'] ?? '');
    $studyModel = (string)($data['study_model'] ?? 'analytical');

    if ($id === '') {
        if ($title === '') {
            $title = 'Yeni Sinaps Notu';
        }
        $slug = dr_slugify($title);
        $id = $domain . '/' . $slug . '.md';
        $checkPath = dr_safe_note_path($id);
        if ($checkPath && is_file($checkPath)) {
            $id = $domain . '/' . $slug . '-' . substr((string)time(), -4) . '.md';
        }
    }

    $fullPath = dr_safe_note_path($id);
    if (!$fullPath) {
        dr_json_response(['ok' => false, 'error' => 'Invalid note path'], 400);
    }

    $parsed = dr_parse_frontmatter($content);
    $meta = $parsed['meta'];
    $body = $parsed['body'];

    if ($title !== '') {
        $meta['title'] = $title;
    } elseif (empty($meta['title'])) {
        $meta['title'] = ucwords(str_replace('-', ' ', basename($id, '.md')));
    }
    $meta['domain'] = $domain;
    $meta['study_model'] = $meta['study_model'] ?? $studyModel;
    $meta['verified'] = $meta['verified'] ?? 'verified';
    $meta['created'] = $meta['created'] ?? date('Y-m-d');
    $meta['updated'] = date('Y-m-d H:i');
    $meta['checksum'] = hash('sha256', trim($body));

    $finalContent = dr_build_frontmatter($meta) . ltrim($body);
    file_put_contents($fullPath, $finalContent, LOCK_EX);

    $savedNote = dr_read_note($id);
    dr_record_token_event('NOTE_SAVE', $id, $savedNote['raw_source_bytes'], $savedNote['bytes'], $savedNote['raw_source_tokens'], $savedNote['tokens']);
    dr_log_audit('NOTE_SAVE', "Saved note {$id} ({$savedNote['kb']} KB, {$savedNote['tokens']} tokens)", 'user');
    $master = dr_rebuild_master_context();

    dr_json_response(['ok' => true, 'note' => $savedNote, 'master_context' => $master]);
}

dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
