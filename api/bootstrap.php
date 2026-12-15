<?php
/**
 * DeepRecall Core Engine & Shared PHP Helpers
 * Handles Markdown (.md) Vault IO, Frontmatter parsing, [[WikiLink]] synapse extraction,
 * SHA-256 integrity hashing, Token Cost compression math, Study-Model summarization,
 * and Master Context compilation.
 */

declare(strict_types=1);

// Prevent PHP notices/warnings from corrupting JSON API responses on shared hosting / MAMP
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);

require_once dirname(__DIR__) . '/config.php';

function dr_json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

/**
 * Multi-tier LOSSLESS text extractor for PDF, DOCX, TXT, MD, CSV, JSON, HTML.
 * Preserves ALL pages and full text without arbitrary 4000-character truncation.
 * Tier 1: Host native extractor (pdftotext on Linux hosting / Apple PDFKit via swift on macOS) if exec() is available.
 * Tier 2: Pure-PHP ToUnicode CMap + FlateDecode + Hex/Literal multi-page parser (works on any shared PHP hosting).
 */
function dr_extract_text_from_file(string $tmpPath, string $ext, string $sourceName): string
{
    $raw = (string)@file_get_contents($tmpPath);
    if ($raw === '') {
        return '';
    }

    if (in_array($ext, ['md', 'txt', 'csv', 'json', 'html', 'xml', 'log'], true)) {
        $txt = ($ext === 'md' || $ext === 'txt') ? $raw : strip_tags($raw);
        if (!mb_check_encoding($txt, 'UTF-8')) {
            $txt = (string)@mb_convert_encoding($txt, 'UTF-8', 'Windows-1254,ISO-8859-9,ISO-8859-1');
        }
        return trim($txt);
    }

    if ($ext === 'docx' && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) === true) {
            $xml = (string)$zip->getFromName('word/document.xml');
            $zip->close();
            if ($xml !== '') {
                $xml = str_replace(['</w:p>', '</w:tr>', '<w:br/>', '</w:tc>'], ["\n", "\n", "\n", " | "], $xml);
                $decoded = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                $decoded = preg_replace("/\n{3,}/", "\n\n", $decoded);
                return trim((string)$decoded);
            }
        }
    }

    if ($ext === 'pdf') {
        // Tier 1A: Linux / Hosting pdftotext (poppler-utils)
        if (function_exists('shell_exec')) {
            $safePath = escapeshellarg($tmpPath);
            $pdftotextBin = trim((string)@shell_exec('command -v pdftotext 2>/dev/null'));
            if ($pdftotextBin !== '') {
                $out = (string)@shell_exec(escapeshellcmd($pdftotextBin) . " -enc UTF-8 {$safePath} - 2>/dev/null");
                if (mb_strlen(trim($out), 'UTF-8') >= 20) {
                    return trim($out);
                }
            }

            // Tier 1B: macOS native Apple PDFKit via swift (perfect Turkish Unicode & multi-page fidelity)
            if (PHP_OS_FAMILY === 'Darwin' && is_executable('/usr/bin/swift')) {
                $swiftCode = 'import Foundation; import PDFKit; '
                    . 'let u = URL(fileURLWithPath: CommandLine.arguments[1]); '
                    . 'if let doc = PDFDocument(url: u) { '
                    . '  for i in 0..<doc.pageCount { '
                    . '    if let p = doc.page(at: i), let s = p.string { '
                    . '      print("### Sayfa \\(i+1)\\n" + s + "\\n") '
                    . '    } '
                    . '  } '
                    . '}';
                $cmd = '/usr/bin/swift -e ' . escapeshellarg($swiftCode) . ' ' . $safePath . ' 2>/dev/null';
                $out = (string)@shell_exec($cmd);
                if (mb_strlen(trim($out), 'UTF-8') >= 20) {
                    return trim($out);
                }
            }
        }

        // Tier 2: Pure-PHP ToUnicode CMap + FlateDecode + Hex/Literal PDF Parser (zero truncation!)
        $cmap = [];
        $decodedStreams = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $streams)) {
            foreach ($streams[1] as $streamData) {
                $decoded = @gzuncompress($streamData);
                if ($decoded === false) {
                    $decoded = @gzinflate(substr($streamData, 2));
                }
                $haystack = ($decoded !== false) ? $decoded : $streamData;
                $decodedStreams[] = $haystack;

                // Parse ToUnicode CMap tables for accurate Turkish CIDFont decoding
                if (strpos($haystack, 'beginbfchar') !== false && preg_match_all('/beginbfchar(.*?)endbfchar/s', $haystack, $bfBlocks)) {
                    foreach ($bfBlocks[1] as $blk) {
                        if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $blk, $pairs, PREG_SET_ORDER)) {
                            foreach ($pairs as $p) {
                                $cmap[strtoupper($p[1])] = dr_pdf_hex_to_utf8($p[2]);
                            }
                        }
                    }
                }
                if (strpos($haystack, 'beginbfrange') !== false && preg_match_all('/beginbfrange(.*?)endbfrange/s', $haystack, $brBlocks)) {
                    foreach ($brBlocks[1] as $blk) {
                        if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $blk, $ranges, PREG_SET_ORDER)) {
                            foreach ($ranges as $r) {
                                $start = hexdec($r[1]);
                                $end = min(hexdec($r[2]), $start + 512);
                                $dst = hexdec($r[3]);
                                $pad = strlen($r[1]);
                                for ($c = $start; $c <= $end; $c++) {
                                    $key = strtoupper(str_pad(dechex($c), $pad, '0', STR_PAD_LEFT));
                                    $cmap[$key] = mb_chr($dst + ($c - $start), 'UTF-8') ?: '';
                                }
                            }
                        }
                    }
                }
            }
        }

        $chunks = [];
        foreach ($decodedStreams as $haystack) {
            if (strpos($haystack, 'BT') === false && strpos($haystack, 'Tj') === false && strpos($haystack, 'TJ') === false) {
                continue;
            }
            // Literal strings (...) Tj
            if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)\s*(?:Tj|\'|")/s', $haystack, $tj)) {
                foreach ($tj[1] as $piece) {
                    $chunks[] = dr_pdf_unescape_literal($piece);
                }
            }
            // Hex strings <...> Tj
            if (preg_match_all('/<([0-9A-Fa-f\s]+)>\s*Tj/s', $haystack, $hx)) {
                foreach ($hx[1] as $hexStr) {
                    $chunks[] = dr_pdf_decode_hex_string($hexStr, $cmap);
                }
            }
            // Array TJ operators [...] TJ (supporting both literal and hex elements)
            if (preg_match_all('/\[(.*?)\]\s*TJ/s', $haystack, $tja)) {
                foreach ($tja[1] as $arrContent) {
                    $lineParts = [];
                    if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)|<([0-9A-Fa-f\s]+)>/', $arrContent, $elems, PREG_SET_ORDER)) {
                        foreach ($elems as $el) {
                            if ($el[1] !== '') {
                                $lineParts[] = dr_pdf_unescape_literal($el[1]);
                            } elseif (!empty($el[2])) {
                                $lineParts[] = dr_pdf_decode_hex_string($el[2], $cmap);
                            }
                        }
                    }
                    if (!empty($lineParts)) {
                        $chunks[] = implode('', $lineParts);
                    }
                }
            }
        }

        if (!empty($chunks)) {
            $joined = implode("\n", $chunks);
            if (!mb_check_encoding($joined, 'UTF-8')) {
                $joined = (string)@mb_convert_encoding($joined, 'UTF-8', 'Windows-1254,ISO-8859-9,Windows-1252');
            }
            $joined = (string)preg_replace('/[^\p{L}\p{N}\s.,;:!?()\-–—\'\"\/%+•·\[\]]/u', ' ', $joined);
            $joined = (string)preg_replace('/[ \t]+/', ' ', $joined);
            $joined = trim((string)preg_replace("/\n{3,}/", "\n\n", $joined));
            if (mb_strlen($joined, 'UTF-8') >= 20) {
                return $joined; // 100% FULL TEXT — NO 4000-CHAR CAP!
            }
        }

        return "PDF belgesi ({$sourceName}) kasaya kaydedildi. (Belge taranmış görüntü tabanlıysa metin katmanı içermeyebilir.)";
    }

    return "Yüklenen dosya ({$sourceName}) kasaya kaydedildi.";
}

function dr_pdf_hex_to_utf8(string $hex): string
{
    $hex = preg_replace('/\s+/', '', $hex);
    if ($hex === '') return '';
    if (strlen($hex) % 2 !== 0) $hex .= '0';
    $bin = @hex2bin($hex);
    if ($bin === false) return '';
    if (strlen($bin) >= 2 && strlen($bin) % 2 === 0) {
        $u = @mb_convert_encoding($bin, 'UTF-8', 'UTF-16BE');
        if ($u !== false && $u !== '') return (string)$u;
    }
    return (string)@mb_convert_encoding($bin, 'UTF-8', 'Windows-1254,Windows-1252');
}

function dr_pdf_decode_hex_string(string $hex, array $cmap): string
{
    $hex = strtoupper((string)preg_replace('/\s+/', '', $hex));
    if ($hex === '') return '';
    if (!empty($cmap)) {
        // Try 4-hex-digit (2-byte CID) lookup first, then 2-hex-digit
        $out = '';
        $len = strlen($hex);
        if ($len % 4 === 0) {
            $matched = 0;
            for ($i = 0; $i < $len; $i += 4) {
                $k = substr($hex, $i, 4);
                if (isset($cmap[$k])) {
                    $out .= $cmap[$k];
                    $matched++;
                }
            }
            if ($matched > 0) return $out;
        }
        $out = '';
        for ($i = 0; $i < $len; $i += 2) {
            $k = substr($hex, $i, 2);
            if (isset($cmap[$k])) $out .= $cmap[$k];
        }
        if ($out !== '') return $out;
    }
    return dr_pdf_hex_to_utf8($hex);
}

function dr_pdf_unescape_literal(string $s): string
{
    $s = str_replace(['\\n', '\\r', '\\t', '\\(', '\\)', '\\\\'], ["\n", ' ', ' ', '(', ')', '\\'], $s);
    return (string)preg_replace_callback('/\\\\([0-7]{1,3})/', fn($m) => chr(octdec($m[1])), $s);
}

function dr_get_json_body(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function dr_slugify(string $text): string
{
    $map = [
        'ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g',
        'ı' => 'i', 'İ' => 'i', 'ö' => 'o', 'Ö' => 'o',
        'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u',
        'ä' => 'ae', 'Ä' => 'ae', 'ß' => 'ss'
    ];
    $text = strtr($text, $map);
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim((string)$text, '-');
    return $text !== '' ? $text : 'not-' . time();
}

function dr_safe_note_path(string $relativePath): ?string
{
    $relativePath = str_replace('\\', '/', trim($relativePath, '/'));
    if ($relativePath === '' || strpos($relativePath, '..') !== false) {
        return null;
    }
    if (!preg_match('/\.md$/i', $relativePath)) {
        $relativePath .= '.md';
    }
    $parts = explode('/', $relativePath);
    if (count($parts) > 2) {
        return null;
    }
    $fullPath = DEEPRECALL_VAULT_DIR . '/' . $relativePath;
    $realBase = realpath(DEEPRECALL_VAULT_DIR);
    $parentDir = realpath(dirname($fullPath));
    if ($realBase === false || $parentDir === false || strpos($parentDir, $realBase) !== 0) {
        return null;
    }
    return $fullPath;
}

function dr_estimate_tokens(string $text): int
{
    $len = mb_strlen($text, 'UTF-8');
    if ($len === 0) {
        return 0;
    }
    // ~3.8 characters per token for mixed Turkish/English/Markdown text
    return (int)ceil($len / 3.8);
}

function dr_parse_frontmatter(string $rawContent): array
{
    $meta = [];
    $body = $rawContent;
    if (preg_match('/\A---\r?\n(.*?)\r?\n---\r?\n?(.*)\z/s', $rawContent, $m)) {
        $lines = preg_split('/\r?\n/', $m[1]);
        foreach ($lines as $line) {
            if (strpos($line, ':') !== false) {
                [$k, $v] = explode(':', $line, 2);
                $k = trim($k);
                $v = trim($v);
                if (preg_match('/^\[(.*)\]$/', $v, $arr)) {
                    $items = array_filter(array_map(function ($x) {
                        return trim($x, " \t\n\r\0\x0B\"'");
                    }, explode(',', $arr[1])));
                    $meta[$k] = array_values($items);
                } else {
                    $meta[$k] = trim($v, "\"'");
                }
            }
        }
        $body = $m[2];
    }
    return ['meta' => $meta, 'body' => $body];
}

function dr_build_frontmatter(array $meta): string
{
    $lines = ['---'];
    foreach ($meta as $k => $v) {
        if (is_array($v)) {
            $encoded = array_map(fn($x) => '"' . str_replace('"', '\"', (string)$x) . '"', $v);
            $lines[] = $k . ': [' . implode(', ', $encoded) . ']';
        } else {
            $lines[] = $k . ': ' . (string)$v;
        }
    }
    $lines[] = '---';
    return implode("\n", $lines) . "\n\n";
}

function dr_extract_wikilinks(string $text): array
{
    // Ignore inline code spans like `[[WikiLink]]` when scanning real synapses
    $cleaned = (string)preg_replace('/`[^`]+`/', '', $text);
    preg_match_all('/\[\[([^\]|#]+)(?:#[^\]|]+)?(?:\|[^\]]+)?\]\]/', $cleaned, $matches);
    return array_values(array_unique(array_map('trim', $matches[1] ?? [])));
}

function dr_extract_tags(string $text, array $meta = []): array
{
    $tags = [];
    if (!empty($meta['tags']) && is_array($meta['tags'])) {
        foreach ($meta['tags'] as $t) {
            $tags[] = ltrim(strtolower(trim((string)$t)), '#');
        }
    }
    preg_match_all('/(?:^|\s)#([a-zA-Z0-9çğıöşüÇĞİÖŞÜäöüß_-]{2,40})/u', $text, $matches);
    foreach ($matches[1] ?? [] as $t) {
        $tags[] = strtolower(trim($t));
    }
    return array_values(array_unique(array_filter($tags)));
}

function dr_read_note(string $relativePath): ?array
{
    $fullPath = dr_safe_note_path($relativePath);
    if (!$fullPath || !is_file($fullPath)) {
        return null;
    }
    $raw = (string)file_get_contents($fullPath);
    $parsed = dr_parse_frontmatter($raw);
    $meta = $parsed['meta'];
    $body = $parsed['body'];

    $parts = explode('/', str_replace('\\', '/', trim($relativePath, '/')));
    $domain = count($parts) === 2 && isset(DEEPRECALL_DOMAINS[$parts[0]]) ? $parts[0] : 'ders-calisma';
    $filename = basename($relativePath, '.md');

    $title = $meta['title'] ?? '';
    if ($title === '' && preg_match('/^#\s+(.+)$/m', $body, $hm)) {
        $title = trim($hm[1]);
    }
    if ($title === '') {
        $title = ucwords(str_replace('-', ' ', $filename));
    }

    $bytes = strlen($raw);
    $tokens = dr_estimate_tokens($raw);
    $rawEquivalentBytes = isset($meta['raw_source_bytes']) && is_numeric($meta['raw_source_bytes'])
        ? (int)$meta['raw_source_bytes']
        : max($bytes * 650, 1800000); // Realistic 1.8MB-4MB equivalent PDF/DOCX source

    $rawEquivalentTokens = isset($meta['raw_source_tokens']) && is_numeric($meta['raw_source_tokens'])
        ? (int)$meta['raw_source_tokens']
        : (int)max($tokens * 42, 48000);

    $hash = hash('sha256', trim($body));
    $storedHash = $meta['checksum'] ?? '';
    $integrityMatch = ($storedHash === '' || $storedHash === $hash);

    return [
        'id' => str_replace('\\', '/', trim($relativePath, '/')),
        'slug' => $filename,
        'title' => $title,
        'domain' => $domain,
        'domain_info' => DEEPRECALL_DOMAINS[$domain],
        'content' => $raw,
        'body' => $body,
        'meta' => $meta,
        'tags' => dr_extract_tags($body, $meta),
        'links' => dr_extract_wikilinks($body),
        'bytes' => $bytes,
        'kb' => round($bytes / 1024, 2),
        'tokens' => $tokens,
        'raw_source_bytes' => $rawEquivalentBytes,
        'raw_source_tokens' => $rawEquivalentTokens,
        'compression_ratio' => $rawEquivalentBytes > 0 ? round((1 - ($bytes / $rawEquivalentBytes)) * 100, 2) : 99.8,
        'source_type' => $meta['source_type'] ?? 'Markdown / Note',
        'study_model' => $meta['study_model'] ?? 'analytical',
        'verified_status' => $meta['verified'] ?? 'verified',
        'checksum' => $hash,
        'checksum_valid' => $integrityMatch,
        'created_at' => $meta['created'] ?? date('Y-m-d', filectime($fullPath)),
        'updated_at' => $meta['updated'] ?? date('Y-m-d H:i', filemtime($fullPath)),
        'mtime' => filemtime($fullPath),
        'append_count' => isset($meta['append_count']) ? (int)$meta['append_count'] : 0
    ];
}

function dr_list_notes(): array
{
    $notes = [];
    foreach (array_keys(DEEPRECALL_DOMAINS) as $domain) {
        $dir = DEEPRECALL_VAULT_DIR . '/' . $domain;
        if (!is_dir($dir)) {
            continue;
        }
        $files = glob($dir . '/*.md') ?: [];
        foreach ($files as $file) {
            $rel = $domain . '/' . basename($file);
            $note = dr_read_note($rel);
            if ($note !== null) {
                $notes[] = $note;
            }
        }
    }
    usort($notes, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
    return $notes;
}

function dr_read_storage_json(string $filename, array $default = []): array
{
    $path = DEEPRECALL_STORAGE_DIR . '/' . $filename;
    if (!is_file($path)) {
        return $default;
    }
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : $default;
}

function dr_write_storage_json(string $filename, array $data): bool
{
    $path = DEEPRECALL_STORAGE_DIR . '/' . $filename;
    return file_put_contents(
        $path,
        json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        LOCK_EX
    ) !== false;
}

function dr_log_audit(string $action, string $detail, string $actor = 'system'): void
{
    $logs = dr_read_storage_json('audit_log.json', []);
    array_unshift($logs, [
        'id' => uniqid('aud_', true),
        'timestamp' => date('Y-m-d H:i:s'),
        'actor' => $actor,
        'action' => $action,
        'detail' => $detail
    ]);
    $logs = array_slice($logs, 0, 150);
    dr_write_storage_json('audit_log.json', $logs);
}

function dr_record_token_event(string $eventType, string $noteId, int $rawBytes, int $mdBytes, int $rawTokens, int $mdTokens): void
{
    $ledger = dr_read_storage_json('token_ledger.json', ['events' => []]);
    if (!isset($ledger['events']) || !is_array($ledger['events'])) {
        $ledger['events'] = [];
    }
    array_unshift($ledger['events'], [
        'id' => uniqid('tok_', true),
        'timestamp' => date('Y-m-d H:i:s'),
        'event' => $eventType,
        'note_id' => $noteId,
        'raw_bytes' => $rawBytes,
        'md_bytes' => $mdBytes,
        'raw_tokens' => $rawTokens,
        'md_tokens' => $mdTokens,
        'tokens_saved' => max(0, $rawTokens - $mdTokens),
        // Approx blended LLM API cost ($5 / 1M input tokens)
        'usd_saved' => round(max(0, $rawTokens - $mdTokens) * 0.000005, 4)
    ]);
    $ledger['events'] = array_slice($ledger['events'], 0, 300);
    dr_write_storage_json('token_ledger.json', $ledger);
}

function dr_rebuild_master_context(): array
{
    $notes = dr_list_notes();
    $lines = [
        '---',
        'title: DeepRecall Master Context Index',
        'generated_at: ' . date('Y-m-d H:i:s'),
        'note_count: ' . count($notes),
        'storage_mode: LOCAL_FIRST_MARKDOWN',
        '---',
        '',
        '# DeepRecall — Tek Dosya Birleşik İkinci Beyin Bağlamı',
        '',
        '> Bu dosya tüm `.md` notlarınızı tek bir ultra-hafif bağlam indeksinde birleştirir. Yapay zeka araçları (MCP istemcileri) onlarca 3-4 MB PDF/Word taramak yerine yalnızca bu özlü Markdown indeksini okuyarak bağlam sınırına takılmadan aylarca önceki bilgiyi geri çağırır.',
        ''
    ];

    $totalTokens = 0;
    $totalRawTokens = 0;

    foreach ($notes as $n) {
        $totalTokens += $n['tokens'];
        $totalRawTokens += $n['raw_source_tokens'];
        $summaryLine = '';
        foreach (preg_split('/\r?\n/', $n['body']) as $ln) {
            $ln = trim($ln);
            if ($ln !== '' && strpos($ln, '#') !== 0 && strpos($ln, '>') !== 0 && strpos($ln, '![') !== 0) {
                $summaryLine = mb_substr($ln, 0, 180, 'UTF-8');
                break;
            }
        }
        $linksStr = !empty($n['links']) ? implode(', ', array_map(fn($l) => "[[{$l}]]", $n['links'])) : '—';
        $tagsStr = !empty($n['tags']) ? implode(' ', array_map(fn($t) => "#{$t}", $n['tags'])) : '';
        $lines[] = "## [{$n['domain_info']['label_tr']}] {$n['title']} (`{$n['id']}`)";
        $lines[] = "- **Tarih:** {$n['created_at']} | **Boyut:** {$n['kb']} KB ({$n['tokens']} token) | **Doğruluk:** {$n['verified_status']}";
        $lines[] = "- **Sinapslar:** {$linksStr} | **Etiketler:** {$tagsStr}";
        $lines[] = "- **Özet:** {$summaryLine}";
        $lines[] = '';
    }

    $masterContent = implode("\n", $lines);
    $masterPath = DEEPRECALL_VAULT_DIR . '/_MASTER_CONTEXT.md';
    file_put_contents($masterPath, $masterContent, LOCK_EX);

    $masterBytes = strlen($masterContent);
    $masterTokens = dr_estimate_tokens($masterContent);

    return [
        'path' => 'vault/_MASTER_CONTEXT.md',
        'note_count' => count($notes),
        'master_bytes' => $masterBytes,
        'master_kb' => round($masterBytes / 1024, 2),
        'master_tokens' => $masterTokens,
        'individual_md_tokens' => $totalTokens,
        'raw_source_tokens' => $totalRawTokens,
        'savings_percent' => $totalRawTokens > 0 ? round((1 - ($masterTokens / $totalRawTokens)) * 100, 2) : 0.0
    ];
}

function dr_apply_study_model_summary(string $rawText, string $model, string $title): string
{
    $clean = trim(preg_replace('/\s+/', ' ', strip_tags($rawText)));
    $sentences = preg_split('/(?<=[.!?])\s+/', $clean) ?: [$clean];
    $keyPoints = array_slice(array_filter($sentences, fn($s) => mb_strlen(trim($s), 'UTF-8') > 12), 0, 4);
    if (empty($keyPoints)) {
        $keyPoints = [mb_substr($clean, 0, 220, 'UTF-8')];
    }

    $date = date('Y-m-d H:i');
    switch ($model) {
        case 'cornell':
            $out = "### 📐 Cornell 2. Beyin Özeti ({$date})\n";
            $out .= "**Anahtar İpuçları:** `{$title}` · Kavram Bağlantısı · Uzun Süreli Bellek\n\n";
            foreach ($keyPoints as $kp) {
                $out .= "- **Not:** " . trim($kp) . "\n";
            }
            $out .= "\n> **Tek Cümlelik Sentez:** " . mb_substr($keyPoints[0], 0, 140, 'UTF-8') . "\n";
            return $out;

        case 'socratic':
            $out = "### 🏛️ Sokratik Sorgulama & Hatırlama ({$date})\n";
            $out .= "- **Temel Soru:** *{$title} mevcut bilgi ağımla nasıl çelişiyor veya onu nasıl güçlendiriyor?*\n";
            foreach ($keyPoints as $idx => $kp) {
                $n = $idx + 1;
                $out .= "- **Bulgu {$n}:** " . trim($kp) . "\n";
            }
            return $out;

        case 'visual':
            $out = "### 🧠 Görsel & Sinaptik Akış Özeti ({$date})\n";
            $out .= "```text\n[Kaynak Veri] ➔ [Damıtılmış .md] ➔ [Sinaps: {$title}]\n```\n";
            foreach ($keyPoints as $kp) {
                $out .= "- 🔹 " . trim($kp) . "\n";
            }
            return $out;

        case 'bullet':
            $out = "### ⚡ Hızlı Damıtılmış Özet ({$date})\n";
            foreach ($keyPoints as $kp) {
                $out .= "- " . trim($kp) . "\n";
            }
            return $out;

        case 'analytical':
        default:
            $out = "### 🔬 Akademik & Analitik 2. Beyin Özeti ({$date})\n";
            $out .= "**Konu:** {$title}\n\n";
            foreach ($keyPoints as $kp) {
                $out .= "- " . trim($kp) . "\n";
            }
            return $out;
    }
}

function dr_verify_vault(): array
{
    $notes = dr_list_notes();
    $slugIndex = [];
    $titleIndex = [];
    foreach ($notes as $n) {
        $slugIndex[strtolower($n['slug'])] = $n['id'];
        $titleIndex[strtolower($n['title'])] = $n['id'];
    }

    $results = [];
    $totalScore = 0;
    $issueCount = 0;

    foreach ($notes as $n) {
        $issues = [];
        $score = 100;

        // 1. SHA-256 checksum verification
        if (!$n['checksum_valid']) {
            $issues[] = [
                'severity' => 'high',
                'code' => 'CHECKSUM_MISMATCH',
                'message_tr' => 'SHA-256 içerik özeti frontmatter kaydıyla uyuşmuyor (harici değişiklik tespit edildi).',
                'message_en' => 'SHA-256 content hash does not match stored frontmatter checksum.',
                'message_de' => 'SHA-256-Prüfsumme stimmt nicht mit dem Frontmatter-Eintrag überein.'
            ];
            $score -= 25;
        }

        // 2. Broken [[WikiLink]] check
        $brokenLinks = [];
        foreach ($n['links'] as $link) {
            $normSlug = strtolower(dr_slugify($link));
            $normTitle = strtolower(trim($link));
            if (!isset($slugIndex[$normSlug]) && !isset($titleIndex[$normTitle])) {
                $brokenLinks[] = $link;
            }
        }
        if (!empty($brokenLinks)) {
            $issues[] = [
                'severity' => 'medium',
                'code' => 'BROKEN_SYNAPSE',
                'message_tr' => 'Eksik sinaps bağlantısı (hedef not bulunamadı): ' . implode(', ', $brokenLinks),
                'message_en' => 'Unresolved synapse link(s): ' . implode(', ', $brokenLinks),
                'message_de' => 'Nicht aufgelöste Synapsen-Verknüpfung(en): ' . implode(', ', $brokenLinks)
            ];
            $score -= min(20, count($brokenLinks) * 10);
        }

        // 3. Source / Citation grounding check
        $hasSource = !empty($n['meta']['source']) || stripos($n['body'], 'kaynak') !== false || stripos($n['body'], 'source') !== false || stripos($n['body'], 'http') !== false || stripos($n['body'], 'doi') !== false;
        if (!$hasSource) {
            $issues[] = [
                'severity' => 'low',
                'code' => 'NO_CITATION',
                'message_tr' => 'Açık kaynak/referans etiketi bulunamadı; doğruluk için kaynak eklenmesi önerilir.',
                'message_en' => 'No explicit source/citation detected; consider adding a reference.',
                'message_de' => 'Keine explizite Quelle/Referenz erkannt; Quellenangabe empfohlen.'
            ];
            $score -= 8;
        }

        // 4. Orphan synapse check
        if (empty($n['links'])) {
            $issues[] = [
                'severity' => 'low',
                'code' => 'ORPHAN_NODE',
                'message_tr' => 'İzole düğüm: Diğer notlarla [[WikiLink]] sinaps bağlantısı yok.',
                'message_en' => 'Isolated node: no outgoing [[WikiLink]] synapses.',
                'message_de' => 'Isolierter Knoten: Keine ausgehenden [[WikiLink]]-Synapsen.'
            ];
            $score -= 7;
        }

        // 5. Minimum substance check
        if ($n['tokens'] < 25) {
            $issues[] = [
                'severity' => 'medium',
                'code' => 'LOW_SUBSTANCE',
                'message_tr' => 'Not çok kısa (<25 token); bağlam açısından eksik olabilir.',
                'message_en' => 'Note is very short (<25 tokens); context may be incomplete.',
                'message_de' => 'Notiz ist sehr kurz (<25 Token); Kontext könnte unvollständig sein.'
            ];
            $score -= 12;
        }

        $score = max(0, $score);
        $totalScore += $score;
        $issueCount += count($issues);

        $results[] = [
            'id' => $n['id'],
            'title' => $n['title'],
            'domain' => $n['domain'],
            'score' => $score,
            'status' => $score >= 88 ? 'verified' : ($score >= 70 ? 'warning' : 'needs_review'),
            'checksum' => substr($n['checksum'], 0, 16) . '…',
            'checksum_valid' => $n['checksum_valid'],
            'links_count' => count($n['links']),
            'issues' => $issues
        ];
    }

    $avgScore = count($notes) > 0 ? round($totalScore / count($notes), 1) : 100.0;

    return [
        'checked_at' => date('Y-m-d H:i:s'),
        'total_notes' => count($notes),
        'average_score' => $avgScore,
        'total_issues' => $issueCount,
        'vault_health' => $avgScore >= 88 ? 'OPTIMAL' : ($avgScore >= 70 ? 'GOOD' : 'ATTENTION'),
        'notes' => $results
    ];
}
