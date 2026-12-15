#!/usr/bin/env php
<?php
/**
 * DeepRecall Admin-Only Standalone PHP CLI
 * Usage on hosting/SSH:
 *   php cli/deeprecall-admin.php help
 *   php cli/deeprecall-admin.php stats
 *   php cli/deeprecall-admin.php token-report
 *   php cli/deeprecall-admin.php verify
 *   php cli/deeprecall-admin.php rebuild-master
 *   php cli/deeprecall-admin.php backup
 *   php cli/deeprecall-admin.php audit
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: Admin CLI can only be executed from command line.\n");
}

require_once dirname(__DIR__) . '/api/bootstrap.php';

$cmd = $argv[1] ?? 'help';

function dr_cli_banner(): void
{
    echo "\n";
    echo "  ╔═══════════════════════════════════════════════════════════╗\n";
    echo "  ║   DeepRecall (DR) — Admin-Only CLI v" . DEEPRECALL_VERSION . "               ║\n";
    echo "  ║   Local-First Markdown Second Brain & Synapse Engine      ║\n";
    echo "  ╚═══════════════════════════════════════════════════════════╝\n\n";
}

dr_cli_banner();

switch ($cmd) {
    case 'stats':
        $notes = dr_list_notes();
        $master = dr_rebuild_master_context();
        echo "  Toplam .md Not Sayısı : " . count($notes) . "\n";
        echo "  Master Context Boyutu : {$master['master_kb']} KB ({$master['master_tokens']} token)\n";
        echo "  Gizlilik Modu         : " . DEEPRECALL_DATA_SOVEREIGNTY . "\n\n";
        foreach (DEEPRECALL_DOMAINS as $slug => $d) {
            $domNotes = array_filter($notes, fn($n) => $n['domain'] === $slug);
            printf("  • %-24s : %2d not\n", $d['label_tr'], count($domNotes));
        }
        echo "\n";
        break;

    case 'token-report':
        $notes = dr_list_notes();
        $master = dr_rebuild_master_context();
        $rawMB = round(array_sum(array_column($notes, 'raw_source_bytes')) / 1048576, 2);
        $mdKB = round(array_sum(array_column($notes, 'bytes')) / 1024, 2);
        $rawTok = array_sum(array_column($notes, 'raw_source_tokens'));
        echo "  Ham Dosya Eşdeğeri    : {$rawMB} MB (" . number_format($rawTok) . " token)\n";
        echo "  DeepRecall .md Vault  : {$mdKB} KB\n";
        echo "  Tek Dosya Okuma       : {$master['master_kb']} KB (" . number_format($master['master_tokens']) . " token)\n";
        echo "  Token Tasarruf Oranı  : %{$master['savings_percent']}\n\n";
        break;

    case 'verify':
        $rep = dr_verify_vault();
        echo "  Vault Sağlık Durumu   : {$rep['vault_health']} (Ortalama: %{$rep['average_score']})\n";
        echo "  Toplam Tespit Sorun   : {$rep['total_issues']}\n\n";
        foreach ($rep['notes'] as $n) {
            printf("  [%3d%%] %-40s (SHA:%s)\n", $n['score'], $n['id'], $n['checksum']);
        }
        echo "\n";
        break;

    case 'rebuild-master':
        $master = dr_rebuild_master_context();
        echo "  ✓ {$master['path']} başarıyla yeniden derlendi ({$master['master_kb']} KB / {$master['master_tokens']} token).\n\n";
        break;

    case 'backup':
        $backupName = 'vault-backup-' . date('Ymd-His') . '.json';
        $notes = dr_list_notes();
        $dest = DEEPRECALL_STORAGE_DIR . '/' . $backupName;
        file_put_contents($dest, json_encode($notes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        dr_log_audit('CLI_BACKUP', "Created vault snapshot {$backupName}", 'admin-cli');
        echo "  ✓ Yerel yedek oluşturuldu: storage/{$backupName}\n\n";
        break;

    case 'audit':
        $logs = dr_read_storage_json('audit_log.json', []);
        foreach (array_slice($logs, 0, 20) as $l) {
            printf("  [%s] %-18s | %s\n", $l['timestamp'], $l['action'], $l['detail']);
        }
        echo "\n";
        break;

    case 'help':
    default:
        echo "  Komutlar:\n";
        echo "    stats           Vault ve 5 hedef alan istatistiklerini göster\n";
        echo "    token-report    Token maliyeti ve sıkıştırma raporunu yazdır\n";
        echo "    verify          SHA-256 ve sinaps veri doğruluğunu kontrol et\n";
        echo "    rebuild-master  Tek dosya _MASTER_CONTEXT.md indeksini yeniden oluştur\n";
        echo "    backup          Tüm .md notlarının yerel JSON yedeğini al\n";
        echo "    audit           Son denetim kayıtlarını görüntüle\n\n";
        break;
}
