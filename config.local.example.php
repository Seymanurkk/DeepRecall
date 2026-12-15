<?php
/**
 * DeepRecall Local Secrets Template
 * Copy this file to `config.local.php` and fill in your own keys.
 * `config.local.php` is listed in `.gitignore` so your keys are never committed to GitHub.
 */

declare(strict_types=1);

define('DEEPRECALL_DEEPSEEK_API_KEY', 'YOUR_DEEPSEEK_API_KEY');
define('DEEPRECALL_GEMINI_API_KEY', ''); // Optional: for live Gemini / Imagen 3 visual generation
define('DEEPRECALL_ADMIN_KEY', 'change-this-admin-key');
define('DEEPRECALL_MCP_TOKEN', ''); // Recommended on public hosting: Bearer token for MCP & Chrome Extension
