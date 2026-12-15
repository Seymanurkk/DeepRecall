<?php
/**
 * DeepRecall User Agreement & Local-First Data Sovereignty Contract API
 * Explicitly records local acceptance without sending any user data to external developer servers.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $records = dr_read_storage_json('contracts.json', ['accepted' => false, 'history' => []]);
    dr_json_response([
        'ok' => true,
        'sovereignty_guarantee' => DEEPRECALL_DATA_SOVEREIGNTY,
        'contract_version' => 'v1.0-LOCAL-FIRST',
        'accepted' => (bool)($records['accepted'] ?? false),
        'latest' => $records['history'][0] ?? null,
        'history_count' => count($records['history'] ?? [])
    ]);
}

if ($method === 'POST') {
    $data = dr_get_json_body();
    $signer = trim((string)($data['signer_name'] ?? 'DeepRecall Kullanıcısı'));
    $lang = in_array(($data['language'] ?? 'tr'), ['tr', 'en', 'de'], true) ? $data['language'] : 'tr';

    $records = dr_read_storage_json('contracts.json', ['accepted' => false, 'history' => []]);
    $entry = [
        'contract_version' => 'v1.0-LOCAL-FIRST',
        'signer_name' => $signer !== '' ? $signer : 'DeepRecall Kullanıcısı',
        'language' => $lang,
        'accepted_at' => date('Y-m-d H:i:s'),
        'storage_guarantee' => 'LOCAL_ONLY_NO_EXTERNAL_UPLOAD',
        'signature_hash' => hash('sha256', $signer . '|' . date('Y-m-d H:i:s') . '|v1.0-LOCAL-FIRST')
    ];

    $records['accepted'] = true;
    array_unshift($records['history'], $entry);
    $records['history'] = array_slice($records['history'], 0, 20);
    dr_write_storage_json('contracts.json', $records);
    dr_log_audit('CONTRACT_SIGNED', "Local-First agreement signed by {$entry['signer_name']} ({$lang})", 'user');

    dr_json_response(['ok' => true, 'accepted' => true, 'latest' => $entry]);
}

dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
