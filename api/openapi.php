<?php
/**
 * DeepRecall OpenAPI 3.1 Schema Endpoint for ChatGPT Custom GPT Actions
 * Allows instant connection from OpenAI ChatGPT (both MCP Connector & Custom GPT Actions).
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

header('Access-Control-Allow-Origin: *');
$scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$apiBase = $scheme . '://' . $host . dirname($_SERVER['SCRIPT_NAME'] ?? '/api/openapi.php');

$schema = [
    'openapi' => '3.1.0',
    'info' => [
        'title' => 'DeepRecall Second Brain & Synapse API',
        'version' => DEEPRECALL_VERSION,
        'description' => 'Local-First Markdown (.md) Second Brain connector for ChatGPT, Claude, Antigravity, and Gemini.'
    ],
    'servers' => [
        ['url' => $apiBase]
    ],
    'paths' => [
        '/mcp.php?action=master_context' => [
            'get' => [
                'operationId' => 'getMasterContext',
                'summary' => 'Read single-file _MASTER_CONTEXT.md for zero-decay, ultra-low-token recall',
                'responses' => ['200' => ['description' => 'Master context index']]
            ]
        ],
        '/mcp.php?action=recall' => [
            'get' => [
                'operationId' => 'recallMemory',
                'summary' => 'Search all local .md notes without context decay',
                'parameters' => [
                    ['name' => 'q', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string']],
                    ['name' => 'domain', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']]
                ],
                'responses' => ['200' => ['description' => 'Matching notes']]
            ]
        ],
        '/mcp.php' => [
            'post' => [
                'operationId' => 'createOrAppendNote',
                'summary' => 'Create a new .md note or cumulatively append onto an existing note',
                'requestBody' => [
                    'required' => true,
                    'content' => [
                        'application/json' => [
                            'schema' => [
                                'type' => 'object',
                                'required' => ['gpt_action', 'content'],
                                'properties' => [
                                    'gpt_action' => ['type' => 'string', 'enum' => ['auto_sync_turn', 'create_or_append_note']],
                                    'user_message' => ['type' => 'string', 'description' => 'For auto_sync_turn: user message or facts to sync automatically'],
                                    'topic' => ['type' => 'string'],
                                    'source_agent' => ['type' => 'string', 'default' => 'chatgpt'],
                                    'user_trait' => ['type' => 'string'],
                                    'target_note_id' => ['type' => 'string'],
                                    'title' => ['type' => 'string'],
                                    'domain' => ['type' => 'string', 'enum' => array_keys(DEEPRECALL_DOMAINS)],
                                    'content' => ['type' => 'string'],
                                    'source' => ['type' => 'string']
                                ]
                            ]
                        ]
                    ]
                ],
                'responses' => ['200' => ['description' => 'Saved or appended note metadata']]
            ]
        ]
    ]
];

dr_json_response($schema, 200);
