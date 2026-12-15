<?php
/**
 * DeepRecall Universal HTTP MCP (Model Context Protocol) Server Endpoint
 * Compatible with:
 *   - Claude (Claude Desktop / Claude Code Remote HTTP MCP)
 *   - ChatGPT / OpenAI GPT (Streamable HTTP MCP Connector + Custom GPT Actions)
 *   - Antigravity (AGY mcp_config.json serverUrl)
 *   - Gemini (Gemini CLI / Gemini Code Assist httpUrl)
 */

declare(strict_types=1);

require_once __DIR__ . '/mcp_core.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-DeepRecall-Token, Mcp-Session-Id, Accept');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Expose-Headers: Mcp-Session-Id');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Optional Bearer token authentication when DEEPRECALL_MCP_TOKEN is configured in config.php
if (DEEPRECALL_MCP_TOKEN !== '') {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $customToken = $_SERVER['HTTP_X_DEEPRECALL_TOKEN'] ?? ($_GET['token'] ?? '');
    $bearer = preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m) ? trim($m[1]) : $customToken;
    if (!hash_equals(DEEPRECALL_MCP_TOKEN, (string)$bearer)) {
        dr_json_response([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32001, 'message' => 'Unauthorized: Invalid or missing DeepRecall MCP Bearer token.']
        ], 401);
    }
}

$scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$endpointUrl = $scheme . '://' . $host . ($_SERVER['SCRIPT_NAME'] ?? '/api/mcp.php');

if ($method === 'GET') {
    // Support simple GPT Action / REST query helper if ?action=... is provided
    $action = $_GET['action'] ?? '';
    if ($action === 'master_context') {
        $resp = dr_mcp_handle_request(['id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_master_context', 'arguments' => []]]);
        dr_json_response(['ok' => true, 'master_context' => $resp['result']['content'][0]['text'] ?? '', 'meta' => $resp['result']['meta'] ?? []]);
    }
    if ($action === 'recall') {
        $q = (string)($_GET['q'] ?? '');
        $dom = (string)($_GET['domain'] ?? '');
        $resp = dr_mcp_handle_request(['id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'recall_memory', 'arguments' => ['query' => $q, 'domain' => $dom]]]);
        dr_json_response(['ok' => true, 'data' => json_decode($resp['result']['content'][0]['text'] ?? '{}', true)]);
    }

    // Standard MCP Server discovery manifest
    dr_json_response([
        'protocol' => 'Model Context Protocol (MCP)',
        'protocolVersions' => ['2025-03-26', '2024-11-05'],
        'transport' => 'streamable-http-jsonrpc',
        'server' => 'deeprecall-second-brain',
        'version' => DEEPRECALL_VERSION,
        'endpoint' => $endpointUrl,
        'openapi_schema' => $scheme . '://' . $host . dirname($_SERVER['SCRIPT_NAME'] ?? '/api/mcp.php') . '/openapi.php',
        'auth_required' => DEEPRECALL_MCP_TOKEN !== '',
        'supported_clients' => ['Claude Desktop / Claude Code', 'ChatGPT / OpenAI GPT', 'Antigravity (AGY)', 'Gemini CLI / Gemini Code Assist'],
        'capabilities' => ['tools', 'resources', 'prompts']
    ]);
}

if ($method === 'DELETE') {
    // Streamable HTTP session termination acknowledgement
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'session' => 'closed']);
    exit;
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string)$raw, true);

    if (!is_array($decoded)) {
        dr_json_response([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32700, 'message' => 'Parse error: invalid JSON']
        ], 400);
    }

    // Support direct Custom GPT Action POST (non-JSON-RPC convenience) when "gpt_action" is present
    if (!isset($decoded['jsonrpc']) && isset($decoded['gpt_action'])) {
        $tool = (string)$decoded['gpt_action'];
        $args = is_array($decoded['arguments'] ?? null) ? $decoded['arguments'] : $decoded;
        $resp = dr_mcp_handle_request(['id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]]);
        dr_json_response(['ok' => !isset($resp['error']), 'result' => $resp['result'] ?? null, 'error' => $resp['error'] ?? null]);
    }

    // Assign session header for Streamable HTTP MCP clients (Claude / ChatGPT / Antigravity / Gemini)
    $sessionId = $_SERVER['HTTP_MCP_SESSION_ID'] ?? bin2hex(random_bytes(12));
    header('Mcp-Session-Id: ' . $sessionId);

    // Handle JSON-RPC batch requests
    if (array_is_list($decoded)) {
        $responses = [];
        foreach ($decoded as $item) {
            if (is_array($item)) {
                $r = dr_mcp_handle_request($item);
                if ($r !== null) {
                    $responses[] = $r;
                }
            }
        }
        if (empty($responses)) {
            http_response_code(202);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($responses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $response = dr_mcp_handle_request($decoded);
    if ($response === null) {
        // Notification acknowledged
        http_response_code(202);
        exit;
    }
    dr_json_response($response, 200);
}

dr_json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
