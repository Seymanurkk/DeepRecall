#!/usr/bin/env php
<?php
/**
 * DeepRecall Universal STDIO MCP Server (PHP)
 * Works natively with:
 *   - Claude Desktop (claude_desktop_config.json)
 *   - Antigravity (~/.gemini/antigravity/mcp_config.json)
 *   - Gemini CLI (~/.gemini/settings.json)
 *   - Cursor / VS Code / Windsurf
 *
 * Modes:
 *   1. Direct Local Vault Mode (default): reads/writes your local DeepRecall vault directly.
 *   2. Remote Hosting Bridge Mode: set DEEPRECALL_REMOTE_URL="https://yourdomain.com/api/mcp.php"
 *      (and optional DEEPRECALL_MCP_TOKEN="...") to tunnel stdio directly to your PHP hosting!
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI STDIO only.\n");
}

// Keep STDOUT clean for strict JSON-RPC 2.0 framing
ini_set('display_errors', '0');
error_reporting(0);

require_once dirname(__DIR__) . '/api/mcp_core.php';

$remoteUrl = trim((string)(getenv('DEEPRECALL_REMOTE_URL') ?: ''));
$remoteToken = trim((string)(getenv('DEEPRECALL_MCP_TOKEN') ?: ''));

function dr_stdio_forward_remote(string $url, string $token, string $rawLine): ?string
{
    if (!function_exists('curl_init')) {
        return json_encode([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32000, 'message' => 'PHP cURL extension required for remote MCP bridge mode.']
        ]);
    }
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $rawLine
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code === 202 || $resp === '' || $resp === false) {
        return null;
    }
    return (string)$resp;
}

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }

    if ($remoteUrl !== '') {
        $out = dr_stdio_forward_remote($remoteUrl, $remoteToken, $line);
        if ($out !== null) {
            fwrite(STDOUT, trim($out) . "\n");
            fflush(STDOUT);
        }
        continue;
    }

    $req = json_decode($line, true);
    if (!is_array($req)) {
        fwrite(STDOUT, json_encode([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32700, 'message' => 'Parse error']
        ]) . "\n");
        fflush(STDOUT);
        continue;
    }

    $resp = dr_mcp_handle_request($req);
    if ($resp !== null) {
        fwrite(STDOUT, json_encode($resp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        fflush(STDOUT);
    }
}
