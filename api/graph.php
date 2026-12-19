<?php
/**
 * DeepRecall Brain & Synapse Graph + Data-Flow Telemetry API
 * Returns structured nodes (mapped to brain lobes), synaptic links ([[WikiLink]] & shared #tags),
 * and real-time Data-to-Synapse pipeline metrics for the interactive Canvas visualizer.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$notes = dr_list_notes();
$slugToId = [];
$titleToId = [];
foreach ($notes as $n) {
    $slugToId[strtolower($n['slug'])] = $n['id'];
    $titleToId[strtolower($n['title'])] = $n['id'];
}

// Cortical coordinates (normalized 0..1 on the anatomical brain silhouette)
$lobeAnchors = [
    'prefrontal' => ['x' => 0.25, 'y' => 0.42, 'rx' => 0.08, 'ry' => 0.09], // Tez Yazma (Frontal)
    'broca'      => ['x' => 0.35, 'y' => 0.62, 'rx' => 0.07, 'ry' => 0.06], // İngilizce (Broca/Wernicke)
    'parietal'   => ['x' => 0.56, 'y' => 0.28, 'rx' => 0.11, 'ry' => 0.08], // Ders Çalışma (Parietal)
    'temporal'   => ['x' => 0.52, 'y' => 0.61, 'rx' => 0.11, 'ry' => 0.07], // Kişiler & Anılar (Temporal/Hippocampus)
    'occipital'  => ['x' => 0.74, 'y' => 0.47, 'rx' => 0.08, 'ry' => 0.09], // Makale Yazma (Occipital/Association)
    'cerebellum' => ['x' => 0.64, 'y' => 0.76, 'rx' => 0.09, 'ry' => 0.06], // Yazılım Projeleri (Cerebellum / Motor)
];

$lobeCounters = [];
$nodes = [];
$edges = [];
$edgeKeys = [];

foreach ($notes as $idx => $n) {
    $lobe = $n['domain_info']['lobe'];
    $lobeCounters[$lobe] = ($lobeCounters[$lobe] ?? 0) + 1;
    $k = $lobeCounters[$lobe];
    $anchor = $lobeAnchors[$lobe] ?? ['x' => 0.5, 'y' => 0.5, 'rx' => 0.1, 'ry' => 0.1];

    // Deterministic organic offset inside the anatomical lobe
    $angle = ($k * 2.39996) + ($idx * 0.4);
    $radius = ($k === 1) ? 0.15 : min(0.95, 0.42 + ($k * 0.18));
    $bx = $anchor['x'] + cos($angle) * $anchor['rx'] * $radius;
    $by = $anchor['y'] + sin($angle) * $anchor['ry'] * $radius;

    $nodes[] = [
        'id' => $n['id'],
        'slug' => $n['slug'],
        'title' => $n['title'],
        'domain' => $n['domain'],
        'lobe' => $lobe,
        'color' => $n['domain_info']['color'],
        'glow' => $n['domain_info']['glow'],
        'kb' => $n['kb'],
        'tokens' => $n['tokens'],
        'raw_source_bytes' => $n['raw_source_bytes'],
        'compression_ratio' => $n['compression_ratio'],
        'source_type' => $n['source_type'],
        'tags' => $n['tags'],
        'links_count' => count($n['links']),
        'append_count' => $n['append_count'],
        'created_at' => $n['created_at'],
        'verified_status' => $n['verified_status'],
        'brain_x' => round($bx, 4),
        'brain_y' => round($by, 4)
    ];
}

// Explicit [[WikiLink]] Synapses (strong neural pathways)
foreach ($notes as $n) {
    foreach ($n['links'] as $link) {
        $targetId = $slugToId[strtolower(dr_slugify($link))] ?? $titleToId[strtolower(trim($link))] ?? null;
        if ($targetId && $targetId !== $n['id']) {
            $pair = [$n['id'], $targetId];
            sort($pair);
            $key = 'wiki:' . implode('->', $pair);
            if (!isset($edgeKeys[$key])) {
                $edgeKeys[$key] = true;
                $edges[] = [
                    'source' => $n['id'],
                    'target' => $targetId,
                    'type' => 'wikilink',
                    'weight' => 1.0,
                    'label' => '[[' . $link . ']]'
                ];
            }
        }
    }
}

// Shared #tag Associative Synapses (secondary neural connections)
$count = count($notes);
for ($i = 0; $i < $count; $i++) {
    for ($j = $i + 1; $j < $count; $j++) {
        $shared = array_values(array_intersect($notes[$i]['tags'], $notes[$j]['tags']));
        if (!empty($shared)) {
            $pair = [$notes[$i]['id'], $notes[$j]['id']];
            sort($pair);
            $wikiKey = 'wiki:' . implode('->', $pair);
            $tagKey = 'tag:' . implode('->', $pair);
            if (!isset($edgeKeys[$wikiKey]) && !isset($edgeKeys[$tagKey])) {
                $edgeKeys[$tagKey] = true;
                $edges[] = [
                    'source' => $notes[$i]['id'],
                    'target' => $notes[$j]['id'],
                    'type' => 'tag',
                    'weight' => 0.55,
                    'label' => '#' . $shared[0]
                ];
            }
        }
    }
}

// Data-Flow pipeline summary
$totalRawMB = round(array_sum(array_column($notes, 'raw_source_bytes')) / 1048576, 2);
$totalMdKB = round(array_sum(array_column($notes, 'bytes')) / 1024, 2);
$totalMdTokens = array_sum(array_column($notes, 'tokens'));
$totalRawTokens = array_sum(array_column($notes, 'raw_source_tokens'));

dr_json_response([
    'ok' => true,
    'nodes' => $nodes,
    'edges' => $edges,
    'lobes' => $lobeAnchors,
    'domains' => DEEPRECALL_DOMAINS,
    'data_flow' => [
        'raw_sources_mb' => $totalRawMB,
        'md_vault_kb' => $totalMdKB,
        'raw_tokens' => $totalRawTokens,
        'md_tokens' => $totalMdTokens,
        'synapse_count' => count($edges),
        'node_count' => count($nodes),
        'savings_percent' => $totalRawTokens > 0 ? round((1 - ($totalMdTokens / $totalRawTokens)) * 100, 2) : 0
    ]
]);
