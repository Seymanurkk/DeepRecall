<?php
/**
 * DeepRecall Gemini Image Generation Bridge
 * Supports real Google Gemini / Imagen 3 image generation via PHP cURL when a Gemini API key is configured,
 * saves generated images locally inside vault/assets/ (Local-First), and provides an instant high-craft
 * Neural Visual SVG generator fallback when no API key is set yet so users can visualize concepts immediately.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $files = glob(DEEPRECALL_ASSETS_VAULT_DIR . '/*.{png,jpg,jpeg,webp,svg}', GLOB_BRACE) ?: [];
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
    $gallery = [];
    foreach ($files as $f) {
        $gallery[] = [
            'filename' => basename($f),
            'url' => 'vault/assets/' . basename($f),
            'kb' => round(filesize($f) / 1024, 1),
            'created_at' => date('Y-m-d H:i', filemtime($f))
        ];
    }
    dr_json_response([
        'ok' => true,
        'has_server_key' => DEEPRECALL_GEMINI_API_KEY !== '',
        'gallery' => $gallery
    ]);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$data = dr_get_json_body();
$prompt = trim((string)($data['prompt'] ?? ''));
$style = (string)($data['style'] ?? 'neural-diagram');
$domain = (string)($data['domain'] ?? 'ders-calisma');
$apiKey = trim((string)($data['api_key'] ?? '')) ?: DEEPRECALL_GEMINI_API_KEY;

if ($prompt === '') {
    dr_json_response(['ok' => false, 'error' => 'Görsel açıklaması (prompt) boş olamaz.'], 400);
}

$stylePrompts = [
    'neural-diagram' => 'Clean futuristic dark obsidian scientific mind-map diagram with glowing indigo and cyan synapses, Apple keynote aesthetic, high clarity: ',
    'thesis-figure' => 'Publication-grade academic conceptual illustration, dark sleek background, crisp geometric nodes and clean luminous vectors: ',
    'english-flashcard' => 'Minimalist visual memory mnemonic illustration, vivid memorable iconography, modern editorial style: ',
    'synapse-art' => 'Luminous crystalline neural pathways and golden data flow impulses in deep obsidian space: '
];
$enhancedPrompt = ($stylePrompts[$style] ?? '') . $prompt;

$slug = dr_slugify(mb_substr($prompt, 0, 36, 'UTF-8')) . '-' . substr((string)time(), -5);

// 1. Try REAL Google Gemini / Imagen 3 API when API key is provided
if ($apiKey !== '' && function_exists('curl_init')) {
    // First attempt Gemini 2.0 Flash Image Generation endpoint
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp-image-generation:generateContent?key=' . urlencode($apiKey);
    $payload = [
        'contents' => [
            ['parts' => [['text' => $enhancedPrompt]]]
        ],
        'generationConfig' => [
            'responseModalities' => ['TEXT', 'IMAGE']
        ]
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload)
    ]);
    $resp = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && $resp) {
        $json = json_decode($resp, true);
        $parts = $json['candidates'][0]['content']['parts'] ?? [];
        foreach ($parts as $part) {
            if (!empty($part['inlineData']['data'])) {
                $mime = $part['inlineData']['mimeType'] ?? 'image/png';
                $ext = strpos($mime, 'jpeg') !== false ? 'jpg' : 'png';
                $filename = "gemini-{$slug}.{$ext}";
                $savePath = DEEPRECALL_ASSETS_VAULT_DIR . '/' . $filename;
                file_put_contents($savePath, base64_decode($part['inlineData']['data']), LOCK_EX);
                dr_log_audit('GEMINI_IMAGE_GEN', "Generated real Gemini image {$filename}", 'user');
                dr_json_response([
                    'ok' => true,
                    'engine' => 'gemini-live',
                    'filename' => $filename,
                    'url' => 'vault/assets/' . $filename,
                    'markdown' => "![{$prompt}](vault/assets/{$filename})"
                ]);
            }
        }
    }

    // Fallback to Imagen 3 endpoint
    $imagenUrl = 'https://generativelanguage.googleapis.com/v1beta/models/imagen-3.0-generate-002:predict?key=' . urlencode($apiKey);
    $imagenPayload = [
        'instances' => [['prompt' => $enhancedPrompt]],
        'parameters' => ['sampleCount' => 1, 'aspectRatio' => '16:9']
    ];
    $ch2 = curl_init($imagenUrl);
    curl_setopt_array($ch2, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($imagenPayload)
    ]);
    $resp2 = curl_exec($ch2);
    $httpCode2 = (int)curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    curl_close($ch2);

    if ($httpCode2 === 200 && $resp2) {
        $json2 = json_decode($resp2, true);
        $b64 = $json2['predictions'][0]['bytesBase64Encoded'] ?? '';
        if ($b64 !== '') {
            $filename = "imagen-{$slug}.png";
            $savePath = DEEPRECALL_ASSETS_VAULT_DIR . '/' . $filename;
            file_put_contents($savePath, base64_decode($b64), LOCK_EX);
            dr_log_audit('GEMINI_IMAGEN_GEN', "Generated Imagen 3 image {$filename}", 'user');
            dr_json_response([
                'ok' => true,
                'engine' => 'imagen-3-live',
                'filename' => $filename,
                'url' => 'vault/assets/' . $filename,
                'markdown' => "![{$prompt}](vault/assets/{$filename})"
            ]);
        }
    }
}

// 2. Local-First Neural Concept Card Generator (Instant zero-key preview saved locally as crisp SVG)
$domainMeta = DEEPRECALL_DOMAINS[$domain] ?? DEEPRECALL_DOMAINS['ders-calisma'];
$accent = $domainMeta['color'];
$safeTitle = htmlspecialchars(mb_substr($prompt, 0, 58, 'UTF-8'), ENT_QUOTES, 'UTF-8');
$safeDomain = htmlspecialchars($domainMeta['label_tr'], ENT_QUOTES, 'UTF-8');
$safeLobe = htmlspecialchars($domainMeta['lobe_tr'], ENT_QUOTES, 'UTF-8');
$dateStr = date('Y-m-d H:i');

// Extract up to 4 concept keywords from prompt for visual synapse nodes
$words = array_values(array_filter(preg_split('/[\s,.;:!?]+/u', $prompt), fn($w) => mb_strlen($w, 'UTF-8') >= 4));
$nodes = array_slice($words, 0, 4);
while (count($nodes) < 4) {
    $nodes[] = ['Sinaps', 'Bellek', '.md Veri', 'Bağlam'][count($nodes)];
}
$n1 = htmlspecialchars(mb_substr($nodes[0], 0, 16, 'UTF-8'), ENT_QUOTES, 'UTF-8');
$n2 = htmlspecialchars(mb_substr($nodes[1], 0, 16, 'UTF-8'), ENT_QUOTES, 'UTF-8');
$n3 = htmlspecialchars(mb_substr($nodes[2], 0, 16, 'UTF-8'), ENT_QUOTES, 'UTF-8');
$n4 = htmlspecialchars(mb_substr($nodes[3], 0, 16, 'UTF-8'), ENT_QUOTES, 'UTF-8');

$svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 960 540" fill="none">
  <defs>
    <radialGradient id="bgGlow" cx="50%" cy="45%" r="60%">
      <stop offset="0%" stop-color="{$accent}" stop-opacity="0.24"/>
      <stop offset="60%" stop-color="#1E1B4B" stop-opacity="0.16"/>
      <stop offset="100%" stop-color="#070A10" stop-opacity="1"/>
    </radialGradient>
    <linearGradient id="lineGrad" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="#A855F7"/>
      <stop offset="50%" stop-color="{$accent}"/>
      <stop offset="100%" stop-color="#22D3EE"/>
    </linearGradient>
    <filter id="softGlow" x="-30%" y="-30%" width="160%" height="160%">
      <feGaussianBlur stdDeviation="6" result="b"/>
      <feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge>
    </filter>
  </defs>
  <rect width="960" height="540" rx="24" fill="#070A10"/>
  <rect width="960" height="540" rx="24" fill="url(#bgGlow)"/>
  <g opacity="0.14" stroke="#94A3B8" stroke-width="0.7">
    <line x1="0" y1="135" x2="960" y2="135"/>
    <line x1="0" y1="270" x2="960" y2="270"/>
    <line x1="0" y1="405" x2="960" y2="405"/>
    <line x1="240" y1="0" x2="240" y2="540"/>
    <line x1="480" y1="0" x2="480" y2="540"/>
    <line x1="720" y1="0" x2="720" y2="540"/>
  </g>
  <!-- Synaptic pathways -->
  <g filter="url(#softGlow)" stroke="url(#lineGrad)" stroke-width="2.5" opacity="0.85">
    <path d="M220 210 C 330 210, 380 280, 480 280"/>
    <path d="M250 385 C 360 385, 390 295, 480 280"/>
    <path d="M480 280 C 580 280, 620 195, 740 195"/>
    <path d="M480 280 C 580 280, 620 375, 730 375"/>
    <path d="M220 210 C 380 120, 580 120, 740 195" stroke-dasharray="6 6" opacity="0.5"/>
  </g>
  <!-- Central Core -->
  <circle cx="480" cy="280" r="64" fill="#0F172A" stroke="{$accent}" stroke-width="2.5" filter="url(#softGlow)"/>
  <circle cx="480" cy="280" r="46" fill="{$accent}" fill-opacity="0.14"/>
  <text x="480" y="275" text-anchor="middle" fill="#F8FAFC" font-family="-apple-system, BlinkMacSystemFont, 'SF Pro Text', sans-serif" font-size="16" font-weight="700">DeepRecall</text>
  <text x="480" y="297" text-anchor="middle" fill="{$accent}" font-family="-apple-system, BlinkMacSystemFont, 'SF Pro Text', sans-serif" font-size="12" font-weight="500">.md Core Synapse</text>
  <!-- Satellite Nodes -->
  <g font-family="-apple-system, BlinkMacSystemFont, 'SF Pro Text', sans-serif">
    <rect x="130" y="184" width="160" height="52" rx="14" fill="#0F172A" stroke="#A855F7" stroke-opacity="0.7" stroke-width="1.5"/>
    <text x="210" y="215" text-anchor="middle" fill="#E2E8F0" font-size="14" font-weight="600">{$n1}</text>
    <rect x="155" y="359" width="160" height="52" rx="14" fill="#0F172A" stroke="#38BDF8" stroke-opacity="0.7" stroke-width="1.5"/>
    <text x="235" y="390" text-anchor="middle" fill="#E2E8F0" font-size="14" font-weight="600">{$n2}</text>
    <rect x="670" y="169" width="165" height="52" rx="14" fill="#0F172A" stroke="#22D3EE" stroke-opacity="0.7" stroke-width="1.5"/>
    <text x="752" y="200" text-anchor="middle" fill="#E2E8F0" font-size="14" font-weight="600">{$n3}</text>
    <rect x="660" y="349" width="165" height="52" rx="14" fill="#0F172A" stroke="#34D399" stroke-opacity="0.7" stroke-width="1.5"/>
    <text x="742" y="380" text-anchor="middle" fill="#E2E8F0" font-size="14" font-weight="600">{$n4}</text>
  </g>
  <!-- Header & Footer Metadata -->
  <text x="48" y="64" fill="{$accent}" font-family="-apple-system, BlinkMacSystemFont, 'SF Pro Text', sans-serif" font-size="13" font-weight="600" letter-spacing="1.2">DEEPRECALL GEMINI VISUAL STUDIO · {$safeDomain}</text>
  <text x="48" y="100" fill="#F8FAFC" font-family="-apple-system, BlinkMacSystemFont, 'SF Pro Display', sans-serif" font-size="24" font-weight="700">{$safeTitle}</text>
  <text x="48" y="504" fill="#94A3B8" font-family="-apple-system, BlinkMacSystemFont, 'SF Pro Text', sans-serif" font-size="12">{$safeLobe} · Local-First Vault Asset · {$dateStr}</text>
</svg>
SVG;

$filename = "neural-{$slug}.svg";
$savePath = DEEPRECALL_ASSETS_VAULT_DIR . '/' . $filename;
file_put_contents($savePath, $svg, LOCK_EX);

dr_log_audit('VISUAL_GEN_LOCAL', "Generated local neural concept visual {$filename}", 'user');

dr_json_response([
    'ok' => true,
    'engine' => $apiKey !== '' ? 'local-fallback' : 'local-neural-svg',
    'note' => $apiKey === ''
        ? 'Gemini API anahtarı girilmediği için Yerel Sinaptik Görsel Motoru ile oluşturuldu. Gerçek Gemini/Imagen 3 görselleri için Ayarlar bölümünden API anahtarınızı ekleyin.'
        : 'Gemini API yanıt vermediği için yerel sinaptik görsel oluşturuldu.',
    'filename' => $filename,
    'url' => 'vault/assets/' . $filename,
    'markdown' => "![{$prompt}](vault/assets/{$filename})"
]);
