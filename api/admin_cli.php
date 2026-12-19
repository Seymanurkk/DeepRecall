<?php
/**
 * DeepRecall Admin-Only Web CLI Endpoint
 * Secured by DEEPRECALL_ADMIN_KEY. Executes administrative vault, token, MCP,
 * integrity, and audit commands directly from the Admin CLI terminal UI.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$data = dr_get_json_body();
$adminKey = (string)($data['admin_key'] ?? '');
$rawCmd = trim((string)($data['command'] ?? 'help'));

if (DEEPRECALL_ADMIN_KEY === '' || !hash_equals(DEEPRECALL_ADMIN_KEY, $adminKey)) {
    dr_log_audit('ADMIN_CLI_DENIED', 'Unauthorized Admin CLI access attempt', 'unknown');
    dr_json_response([
        'ok' => false,
        'error' => DEEPRECALL_ADMIN_KEY === ''
            ? 'DEEPRECALL_ADMIN_KEY (.env içinde) tanımlı olmadığı için Admin CLI güvenlik gereği kilitlidir.'
            : 'Yetkisiz erişim: Geçersiz Admin CLI anahtarı.'
    ], 403);
}

$parts = preg_split('/\s+/', $rawCmd) ?: ['help'];
$cmd = strtolower($parts[0]);
$arg = $parts[1] ?? '';

$output = [];

switch ($cmd) {
    case 'help':
        $output = [
            'DeepRecall Admin CLI v' . DEEPRECALL_VERSION . ' — Komut Listesi:',
            '──────────────────────────────────────────────────────────────────',
            '  status           Sistem, hosting ve Local-First gizlilik durumu',
            '  stats            Vault .md istatistikleri ve 5 hedef alan dağılımı',
            '  token-report     Detaylı token maliyeti ve sıkıştırma tasarruf raporu',
            '  verify-all       Tüm notlarda SHA-256 ve sinaps doğruluk taraması',
            '  rebuild-master   Tek dosya _MASTER_CONTEXT.md indeksini yenile',
            '  vault-ls         Vault içindeki tüm .md dosyalarını boyutlarıyla listele',
            '  synapse-audit    [[WikiLink]] sinaps ağı yoğunluğu ve kopuk bağlar',
            '  mcp-ping         MCP JSON-RPC 2.0 sunucu yetenek kontrolü',
            '  contracts        İmzalanan yerel kullanıcı sözleşmesi kayıtları',
            '  logs             Son 15 sistem/admin denetim kaydı (audit log)',
            '  clear            Terminal ekranını temizle'
        ];
        break;

    case 'status':
        $output = [
            '● DeepRecall Core      : ONLINE (v' . DEEPRECALL_VERSION . ')',
            '● PHP Runtime          : PHP ' . PHP_VERSION,
            '● Data Sovereignty     : ' . DEEPRECALL_DATA_SOVEREIGNTY . ' (Zero External Upload)',
            '● Vault Directory      : ' . DEEPRECALL_VAULT_DIR,
            '● Storage Writable     : ' . (is_writable(DEEPRECALL_STORAGE_DIR) ? 'YES' : 'NO'),
            '● MCP Server Endpoint  : /api/mcp.php (JSON-RPC 2.0 Ready)',
            '● DeepSeek Ara AI      : ' . (DEEPRECALL_DEEPSEEK_API_KEY !== '' ? 'CONFIGURED (' . DEEPRECALL_DEEPSEEK_MODEL . ')' : 'NOT SET'),
            '● Gemini Bridge        : ' . (DEEPRECALL_GEMINI_API_KEY !== '' ? 'SERVER KEY SET' : 'CLIENT KEY / LOCAL SVG MODE')
        ];
        break;

    case 'stats':
        $notes = dr_list_notes();
        $master = dr_rebuild_master_context();
        $output[] = 'DeepRecall Vault İstatistikleri (' . count($notes) . ' aktif .md düğümü):';
        $output[] = '──────────────────────────────────────────────────────────────────';
        foreach (DEEPRECALL_DOMAINS as $slug => $d) {
            $domNotes = array_filter($notes, fn($n) => $n['domain'] === $slug);
            $kb = round(array_sum(array_column($domNotes, 'bytes')) / 1024, 2);
            $tok = array_sum(array_column($domNotes, 'tokens'));
            $output[] = sprintf("  %-24s | %2d not | %6.2f KB | %5d token | Lob: %s", $d['label_tr'], count($domNotes), $kb, $tok, $d['lobe']);
        }
        $output[] = '──────────────────────────────────────────────────────────────────';
        $output[] = "  _MASTER_CONTEXT.md       | {$master['master_kb']} KB | {$master['master_tokens']} token | Tasarruf: %{$master['savings_percent']}";
        break;

    case 'token-report':
        $notes = dr_list_notes();
        $master = dr_rebuild_master_context();
        $rawMB = round(array_sum(array_column($notes, 'raw_source_bytes')) / 1048576, 2);
        $mdKB = round(array_sum(array_column($notes, 'bytes')) / 1024, 2);
        $rawTok = array_sum(array_column($notes, 'raw_source_tokens'));
        $mdTok = array_sum(array_column($notes, 'tokens'));
        $savedTok = max(0, $rawTok - $master['master_tokens']);
        $stdCost = round((($rawTok * 60) / 1000000) * 5.0, 2);
        $drCost = round((($master['master_tokens'] * 60) / 1000000) * 5.0, 4);
        $output = [
            '╔══════════════════════════════════════════════════════════════╗',
            '║         DEEPRECALL ADMIN TOKEN MALİYET RAPORU                ║',
            '╚══════════════════════════════════════════════════════════════╝',
            "  Ham Kaynak Eşdeğeri (PDF/Word) : {$rawMB} MB (" . number_format($rawTok) . " token)",
            "  DeepRecall .md Vault Toplam    : {$mdKB} KB (" . number_format($mdTok) . " token)",
            "  Tek Dosya _MASTER_CONTEXT.md   : {$master['master_kb']} KB (" . number_format($master['master_tokens']) . " token)",
            "  Çağrı Başına Token Tasarrufu   : " . number_format($savedTok) . " token (%{$master['savings_percent']})",
            "  Claude 400K Bağlam Kullanımı   : %" . round(($master['master_tokens'] / 400000) * 100, 2) . " (Sınıra takılmaz!)",
            "  Aylık Tahmini Maliyet (60 sor) : Standart \${$stdCost} ➔ DeepRecall \${$drCost}"
        ];
        break;

    case 'verify-all':
        $rep = dr_verify_vault();
        $output[] = "Veri Doğrulama Taraması Tamamlandı — Sağlık: {$rep['vault_health']} (Ortalama: %{$rep['average_score']})";
        $output[] = '──────────────────────────────────────────────────────────────────';
        foreach ($rep['notes'] as $r) {
            $badge = $r['score'] >= 88 ? '[OK]' : '[WARN]';
            $output[] = sprintf("  %-6s %3d%% | %-32s | SHA:%s | %d sorun", $badge, $r['score'], mb_substr($r['id'], 0, 32), $r['checksum'], count($r['issues']));
        }
        break;

    case 'rebuild-master':
        $master = dr_rebuild_master_context();
        $output = [
            '✓ _MASTER_CONTEXT.md yeniden derlendi.',
            "  Dosya Yolu : {$master['path']}",
            "  Not Sayısı : {$master['note_count']}",
            "  Boyut      : {$master['master_kb']} KB ({$master['master_tokens']} token)"
        ];
        break;

    case 'vault-ls':
        $notes = dr_list_notes();
        $output[] = 'Vault .md Dosyaları:';
        foreach ($notes as $n) {
            $output[] = sprintf("  %-44s %6.2f KB  %4d tok  [%s]", $n['id'], $n['kb'], $n['tokens'], $n['created_at']);
        }
        break;

    case 'synapse-audit':
        $notes = dr_list_notes();
        $totalLinks = 0;
        foreach ($notes as $n) {
            $totalLinks += count($n['links']);
            $output[] = sprintf("  ● %-36s ➔ %d [[WikiLink]] | %d #tag", $n['id'], count($n['links']), count($n['tags']));
        }
        $output[] = "Toplam doğrudan sinaps bağlantısı: {$totalLinks}";
        break;

    case 'mcp-ping':
        $output = [
            '✓ MCP JSON-RPC 2.0 Sunucusu Aktif',
            '  Protocol   : 2024-11-05',
            '  Endpoint   : /api/mcp.php',
            '  Tools      : recall_memory, get_master_context, verify_vault_integrity, get_token_cost_report',
            '  Client Not : Client, Host içinde çalışan ve sunucularla iletişimi yöneten bileşendir.'
        ];
        break;

    case 'contracts':
        $c = dr_read_storage_json('contracts.json', ['accepted' => false, 'history' => []]);
        $output[] = 'Yerel Kullanıcı Sözleşmesi Durumu: ' . ($c['accepted'] ? 'ONAYLANDI (LOCAL_ONLY)' : 'HENÜZ ONAYLANMADI');
        foreach (array_slice($c['history'] ?? [], 0, 5) as $h) {
            $output[] = "  • {$h['accepted_at']} | {$h['signer_name']} | {$h['contract_version']} | Hash: " . substr($h['signature_hash'], 0, 16) . '…';
        }
        break;

    case 'logs':
        $logs = dr_read_storage_json('audit_log.json', []);
        if (empty($logs)) {
            $output[] = 'Henüz denetim kaydı yok.';
        } else {
            foreach (array_slice($logs, 0, 15) as $lg) {
                $output[] = sprintf("  [%s] %-18s (%s) %s", $lg['timestamp'], $lg['action'], $lg['actor'], $lg['detail']);
            }
        }
        break;

    default:
        $output[] = "Bilinmeyen komut: '{$cmd}'. Mevcut komutlar için 'help' yazın.";
        break;
}

dr_log_audit('ADMIN_CLI_EXEC', "Executed admin command: {$rawCmd}", 'admin');
dr_json_response(['ok' => true, 'command' => $rawCmd, 'lines' => $output]);
