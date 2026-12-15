<?php
/**
 * DeepRecall — Hosting-Ready Configuration
 * Local-First Markdown (.md) Second Brain & Synapse System
 * Compatible with PHP 7.4+ / 8.x on any standard shared hosting (cPanel, Plesk, Apache, Nginx, MAMP).
 */

declare(strict_types=1);

define('DEEPRECALL_VERSION', '1.0.0');
define('DEEPRECALL_ROOT', __DIR__);
define('DEEPRECALL_VAULT_DIR', DEEPRECALL_ROOT . '/vault');
define('DEEPRECALL_ASSETS_VAULT_DIR', DEEPRECALL_VAULT_DIR . '/assets');
define('DEEPRECALL_STORAGE_DIR', DEEPRECALL_ROOT . '/storage');

// Storage mode: 'local-hosting' means data stays strictly on the user's own device/hosting, never sent to any external developer server.
define('DEEPRECALL_DATA_SOVEREIGNTY', 'LOCAL_ONLY');

// Load optional local secrets file (gitignored — keeps API keys out of Git)
if (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// Admin CLI key (Set in config.local.php or DEEPRECALL_ADMIN_KEY env var)
if (!defined('DEEPRECALL_ADMIN_KEY')) {
    define('DEEPRECALL_ADMIN_KEY', getenv('DEEPRECALL_ADMIN_KEY') ?: 'deeprecall-admin');
}

// Optional MCP / Chrome Extension Bearer Token for securing public hosting access
if (!defined('DEEPRECALL_MCP_TOKEN')) {
    define('DEEPRECALL_MCP_TOKEN', getenv('DEEPRECALL_MCP_TOKEN') ?: '');
}

// Optional Gemini API key for live AI image generation (can also be supplied per-session in UI)
if (!defined('DEEPRECALL_GEMINI_API_KEY')) {
    define('DEEPRECALL_GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: '');
}

// DeepSeek Middleware AI ("Ara Yapay Zeka") — set your key in config.local.php or DEEPSEEK_API_KEY env var
if (!defined('DEEPRECALL_DEEPSEEK_API_KEY')) {
    define('DEEPRECALL_DEEPSEEK_API_KEY', getenv('DEEPSEEK_API_KEY') ?: '');
}
if (!defined('DEEPRECALL_DEEPSEEK_BASE_URL')) {
    define('DEEPRECALL_DEEPSEEK_BASE_URL', getenv('DEEPSEEK_BASE_URL') ?: 'https://api.deepseek.com/chat/completions');
}
if (!defined('DEEPRECALL_DEEPSEEK_MODEL')) {
    define('DEEPRECALL_DEEPSEEK_MODEL', getenv('DEEPSEEK_MODEL') ?: 'deepseek-chat');
}

// Target domains (5 Hedef Alan) mapped to anatomical brain lobes
const DEEPRECALL_DOMAINS = [
    'ders-calisma' => [
        'slug' => 'ders-calisma',
        'color' => '#38BDF8',
        'glow' => 'rgba(56, 189, 248, 0.45)',
        'lobe' => 'parietal',
        'lobe_tr' => 'Parietal Lob (Öğrenme & Mantık)',
        'lobe_en' => 'Parietal Lobe (Learning & Logic)',
        'lobe_de' => 'Parietallappen (Lernen & Logik)',
        'label_tr' => 'Ders Çalışma',
        'label_en' => 'Studying',
        'label_de' => 'Studium & Lernen',
        'icon' => 'book-open'
    ],
    'makale-yazma' => [
        'slug' => 'makale-yazma',
        'color' => '#A78BFA',
        'glow' => 'rgba(167, 139, 250, 0.45)',
        'lobe' => 'occipital',
        'lobe_tr' => 'Oksipital / Asosiyasyon (Sentez & Yazım)',
        'lobe_en' => 'Occipital / Association (Synthesis & Writing)',
        'lobe_de' => 'Okzipital / Assoziation (Synthese & Schreiben)',
        'label_tr' => 'Makale Yazma',
        'label_en' => 'Article Writing',
        'label_de' => 'Artikelschreiben',
        'icon' => 'file-text'
    ],
    'tez-yazma' => [
        'slug' => 'tez-yazma',
        'color' => '#F472B6',
        'glow' => 'rgba(244, 114, 182, 0.45)',
        'lobe' => 'prefrontal',
        'lobe_tr' => 'Prefrontal Korteks (Derin Araştırma & Tez)',
        'lobe_en' => 'Prefrontal Cortex (Deep Research & Thesis)',
        'lobe_de' => 'Präfrontaler Kortex (Forschung & These)',
        'label_tr' => 'Tez Yazma',
        'label_en' => 'Thesis Writing',
        'label_de' => 'Masterarbeit / These',
        'icon' => 'graduation-cap'
    ],
    'ingilizce-calisma' => [
        'slug' => 'ingilizce-calisma',
        'color' => '#34D399',
        'glow' => 'rgba(52, 211, 153, 0.45)',
        'lobe' => 'broca',
        'lobe_tr' => 'Broca & Wernicke Alanı (Dil & İngilizce)',
        'lobe_en' => 'Broca & Wernicke Area (Language & English)',
        'lobe_de' => 'Broca- & Wernicke-Areal (Sprache & Englisch)',
        'label_tr' => 'İngilizce Çalışma',
        'label_en' => 'English Learning',
        'label_de' => 'Englisch lernen',
        'icon' => 'languages'
    ],
    'kisiler-gunluk-hayat' => [
        'slug' => 'kisiler-gunluk-hayat',
        'color' => '#FBBF24',
        'glow' => 'rgba(251, 191, 36, 0.45)',
        'lobe' => 'temporal',
        'lobe_tr' => 'Temporal Lob & Hipokampus (Kişiler & Anılar)',
        'lobe_en' => 'Temporal Lobe & Hippocampus (People & Memory)',
        'lobe_de' => 'Temporallappen & Hippocampus (Personen & Alltag)',
        'label_tr' => 'Kişiler & Günlük Hayat',
        'label_en' => 'People & Daily Life',
        'label_de' => 'Personen & Alltag',
        'icon' => 'users'
    ]
];

// Ensure required directories exist
foreach ([DEEPRECALL_VAULT_DIR, DEEPRECALL_ASSETS_VAULT_DIR, DEEPRECALL_STORAGE_DIR] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}
foreach (array_keys(DEEPRECALL_DOMAINS) as $domainSlug) {
    $dPath = DEEPRECALL_VAULT_DIR . '/' . $domainSlug;
    if (!is_dir($dPath)) {
        @mkdir($dPath, 0755, true);
    }
}
