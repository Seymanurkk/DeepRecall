<?php
/**
 * DeepRecall Live Agent Sync Feed & User Cognitive Profile API
 * Powers real-time UI updates whenever Claude, ChatGPT, Antigravity, or Gemini
 * automatically syncs a conversation turn or recalls memory via MCP.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $feed = dr_read_storage_json('mcp_sync_feed.json', []);
    $profile = dr_read_storage_json('profile.json', [
        'user_id' => 'default',
        'user_name' => '',
        'study_model' => 'analytical',
        'cognitive_notes' => '',
        'auto_sync_enabled' => true,
        'language' => 'tr'
    ]);
    $userProfileMd = DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md';
    dr_json_response([
        'ok' => true,
        'auto_sync_enabled' => (bool)($profile['auto_sync_enabled'] ?? true),
        'profile' => $profile,
        'user_profile_md' => is_file($userProfileMd) ? (string)file_get_contents($userProfileMd) : '',
        'events' => array_slice($feed, 0, 30),
        'total_synced' => count($feed)
    ]);
}

if ($method === 'POST') {
    $data = dr_get_json_body();
    $action = (string)($data['action'] ?? 'save_user_profile');

    if ($action === 'save_user_profile') {
        $profile = dr_read_storage_json('profile.json', []);
        $profile['user_id'] = dr_slugify((string)($data['user_id'] ?? ($profile['user_id'] ?? 'default')));
        $profile['user_name'] = trim((string)($data['user_name'] ?? ($profile['user_name'] ?? '')));
        $profile['study_model'] = (string)($data['study_model'] ?? ($profile['study_model'] ?? 'analytical'));
        $profile['cognitive_notes'] = trim((string)($data['cognitive_notes'] ?? ($profile['cognitive_notes'] ?? '')));
        $profile['auto_sync_enabled'] = isset($data['auto_sync_enabled']) ? (bool)$data['auto_sync_enabled'] : true;
        $profile['updated_at'] = date('Y-m-d H:i:s');
        dr_write_storage_json('profile.json', $profile);

        // Persist _USER_PROFILE.md inside vault so every MCP agent adapts to this specific user automatically
        $md = "---\ntitle: User Cognitive Profile\nuser_id: {$profile['user_id']}\nstudy_model: {$profile['study_model']}\nupdated: {$profile['updated_at']}\n---\n\n"
            . "# Kullanıcı Bilişsel Profili (" . ($profile['user_name'] !== '' ? $profile['user_name'] : $profile['user_id']) . ")\n\n"
            . "- **Çalışma & Özetleme Modeli:** `{$profile['study_model']}`\n"
            . "- **Otomatik MCP Bellek Eşitleme:** " . ($profile['auto_sync_enabled'] ? 'Aktif (Local-First)' : 'Kapalı') . "\n"
            . "- **Kişisel Bağlam & Hedefler:** " . ($profile['cognitive_notes'] !== '' ? $profile['cognitive_notes'] : 'Belirtilmedi') . "\n";
        file_put_contents(DEEPRECALL_VAULT_DIR . '/_USER_PROFILE.md', $md, LOCK_EX);
        dr_rebuild_master_context();
        dr_log_audit('USER_PROFILE_SAVED', "Updated cognitive profile for {$profile['user_id']}", 'user');
        dr_json_response(['ok' => true, 'profile' => $profile]);
    }

    dr_json_response(['ok' => false, 'error' => 'Unknown action'], 400);
}

dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
