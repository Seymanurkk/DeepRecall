<?php
/**
 * DeepRecall Token Cost & Compression Savings Report API
 * Tracks raw file sizes (3-4 MB PDF/DOCX/Images) vs lightweight .md files (~1-3 KB),
 * compares multi-file LLM context window costs vs DeepRecall single-_MASTER_CONTEXT.md reads,
 * and supports CSV export for both users and Admin reporting.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$notes = dr_list_notes();
$master = dr_rebuild_master_context();
$ledger = dr_read_storage_json('token_ledger.json', ['events' => []]);

$rawBytesTotal = 0;
$mdBytesTotal = 0;
$rawTokensTotal = 0;
$mdTokensTotal = 0;
$byDomain = [];

foreach (DEEPRECALL_DOMAINS as $slug => $d) {
    $byDomain[$slug] = [
        'domain' => $slug,
        'color' => $d['color'],
        'count' => 0,
        'raw_mb' => 0.0,
        'md_kb' => 0.0,
        'raw_tokens' => 0,
        'md_tokens' => 0
    ];
}

$perNote = [];
foreach ($notes as $n) {
    $rawBytesTotal += $n['raw_source_bytes'];
    $mdBytesTotal += $n['bytes'];
    $rawTokensTotal += $n['raw_source_tokens'];
    $mdTokensTotal += $n['tokens'];

    $dom = $n['domain'];
    $byDomain[$dom]['count']++;
    $byDomain[$dom]['raw_mb'] += $n['raw_source_bytes'] / 1048576;
    $byDomain[$dom]['md_kb'] += $n['bytes'] / 1024;
    $byDomain[$dom]['raw_tokens'] += $n['raw_source_tokens'];
    $byDomain[$dom]['md_tokens'] += $n['tokens'];

    // Compare against Claude / GPT-4o standard $5 / 1M input tokens
    $rawCostUsd = ($n['raw_source_tokens'] / 1000000) * 5.0;
    $mdCostUsd = ($n['tokens'] / 1000000) * 5.0;

    $perNote[] = [
        'id' => $n['id'],
        'title' => $n['title'],
        'domain' => $dom,
        'source_type' => $n['source_type'],
        'raw_mb' => round($n['raw_source_bytes'] / 1048576, 2),
        'md_kb' => $n['kb'],
        'raw_tokens' => $n['raw_source_tokens'],
        'md_tokens' => $n['tokens'],
        'savings_percent' => $n['raw_source_tokens'] > 0 ? round((1 - ($n['tokens'] / $n['raw_source_tokens'])) * 100, 2) : 99.5,
        'raw_cost_usd' => round($rawCostUsd, 4),
        'md_cost_usd' => round($mdCostUsd, 5)
    ];
}

foreach ($byDomain as &$b) {
    $b['raw_mb'] = round($b['raw_mb'], 2);
    $b['md_kb'] = round($b['md_kb'], 2);
}
unset($b);

// Monthly projection: assuming 60 AI recall queries/month across the vault
$queriesPerMonth = 60;
$standardMonthlyCost = round((($rawTokensTotal * $queriesPerMonth) / 1000000) * 5.0, 2);
$deepRecallMonthlyCost = round((($master['master_tokens'] * $queriesPerMonth) / 1000000) * 5.0, 4);
$claudeLimit = 400000; // Reference from notebook: Claude 1M -> 400K context window shrinkage

if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="deeprecall-token-cost-report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Note ID', 'Title', 'Domain', 'Raw Size (MB)', 'MD Size (KB)', 'Raw Tokens', 'MD Tokens', 'Savings (%)', 'Raw Cost (USD)', 'MD Cost (USD)']);
    foreach ($perNote as $row) {
        fputcsv($out, [
            $row['id'], $row['title'], $row['domain'], $row['raw_mb'], $row['md_kb'],
            $row['raw_tokens'], $row['md_tokens'], $row['savings_percent'], $row['raw_cost_usd'], $row['md_cost_usd']
        ]);
    }
    fclose($out);
    exit;
}

dr_json_response([
    'ok' => true,
    'generated_at' => date('Y-m-d H:i:s'),
    'summary' => [
        'total_notes' => count($notes),
        'raw_total_mb' => round($rawBytesTotal / 1048576, 2),
        'md_total_kb' => round($mdBytesTotal / 1024, 2),
        'master_context_kb' => $master['master_kb'],
        'raw_total_tokens' => $rawTokensTotal,
        'md_total_tokens' => $mdTokensTotal,
        'master_context_tokens' => $master['master_tokens'],
        'tokens_saved_per_recall' => max(0, $rawTokensTotal - $master['master_tokens']),
        'savings_percent' => $rawTokensTotal > 0 ? round((1 - ($master['master_tokens'] / $rawTokensTotal)) * 100, 2) : 0,
        'standard_monthly_usd' => $standardMonthlyCost,
        'deeprecall_monthly_usd' => $deepRecallMonthlyCost,
        'monthly_usd_saved' => round(max(0, $standardMonthlyCost - $deepRecallMonthlyCost), 2),
        'claude_context_limit' => $claudeLimit,
        'raw_overflows_claude_400k' => $rawTokensTotal > $claudeLimit,
        'deeprecall_context_usage_pct' => round(($master['master_tokens'] / $claudeLimit) * 100, 2)
    ],
    'by_domain' => array_values($byDomain),
    'notes' => $perNote,
    'recent_events' => array_slice($ledger['events'] ?? [], 0, 25)
]);
