<?php
/**
 * DeepRecall Data Integrity & Accuracy Verification API
 * Verifies SHA-256 content hashes, broken [[WikiLink]] synapses, citations,
 * orphan nodes, and provides one-click checksum resealing.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    $data = dr_get_json_body();
    $action = (string)($data['action'] ?? 'verify');

    if ($action === 'reseal_all') {
        $notes = dr_list_notes();
        $resealed = 0;
        foreach ($notes as $n) {
            $meta = $n['meta'];
            $meta['checksum'] = hash('sha256', trim($n['body']));
            $meta['verified'] = 'verified';
            $meta['updated'] = date('Y-m-d H:i');
            $fullPath = dr_safe_note_path($n['id']);
            if ($fullPath) {
                file_put_contents($fullPath, dr_build_frontmatter($meta) . ltrim($n['body']), LOCK_EX);
                $resealed++;
            }
        }
        dr_log_audit('INTEGRITY_RESEAL', "Resealed SHA-256 checksums for {$resealed} notes", 'user');
        $report = dr_verify_vault();
        dr_json_response(['ok' => true, 'resealed' => $resealed, 'report' => $report]);
    }
}

$report = dr_verify_vault();
dr_log_audit('INTEGRITY_CHECK', "Vault verification completed: avg score {$report['average_score']}% ({$report['total_issues']} issues)", 'system');
dr_json_response(['ok' => true, 'report' => $report]);
