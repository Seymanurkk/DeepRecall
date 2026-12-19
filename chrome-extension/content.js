/**
 * DeepRecall Chrome Extension — Resilient Multi-Platform Content Script (v1.1)
 * Automatically synchronizes conversations, uploaded file contents, and AI responses from:
 *   - ChatGPT (chatgpt.com / chat.openai.com)
 *   - Claude (claude.ai)
 *   - Gemini (gemini.google.com)
 *
 * Engineered with 4-tier DOM + Shadow-DOM + structural fallback extraction so platform
 * UI redesigns never result in "0 mesaj algılandı", plus real-time heartbeat auto-sync.
 */

(() => {
  if (window.__DEEPRECALL_EXT_LOADED__) return;
  window.__DEEPRECALL_EXT_LOADED__ = true;

  const HOST = location.hostname;
  const PLATFORM = HOST.includes('claude.ai')
    ? 'claude'
    : (HOST.includes('gemini.google.com') ? 'gemini' : 'chatgpt');

  let settings = {
    autoSync: true,
    autoInject: true,
    domain: 'auto',
    showFloatingPill: true,
    serverUrl: 'http://127.0.0.1:8088'
  };

  const pendingAttachments = [];
  const capturedAttachmentNames = new Map();
  const injectedIdsByConv = new Map();
  const firstTurnDoneConvs = new Set();
  let bypassNextSend = false;
  let isInjecting = false;
  let lastSyncedSignature = '';
  let lastUrl = location.href;
  let debounceTimer = null;
  let isSyncing = false;
  let pillRefs = null;

  // =========================================================================
  // 1. DEEP DOM + OPEN SHADOW-DOM QUERY HELPER
  // =========================================================================

  function queryAllDeep(selector, root = document) {
    const results = [];
    const seen = new Set();
    const visit = (node) => {
      if (!node || !node.querySelectorAll) return;
      try {
        node.querySelectorAll(selector).forEach((el) => {
          if (!seen.has(el)) {
            seen.add(el);
            results.push(el);
          }
        });
      } catch (_) {}
      const all = node.querySelectorAll('*');
      for (let i = 0; i < all.length; i++) {
        if (all[i].shadowRoot) {
          visit(all[i].shadowRoot);
        }
      }
    };
    visit(root);
    return results;
  }

  function isInsideChromeOrComposer(el) {
    if (!el || !el.closest) return false;
    return Boolean(
      el.closest('#deeprecall-sync-host, nav, aside, header, footer, form, [role="navigation"], [contenteditable="true"], textarea')
    );
  }

  // =========================================================================
  // 2. LOCAL FILE INTERCEPTOR (TXT, MD, CODE, CSV, JSON, DOCX, PDF)
  // =========================================================================

  async function extractDocxText(arrayBuffer) {
    try {
      const bytes = new Uint8Array(arrayBuffer);
      const view = new DataView(arrayBuffer);
      let offset = 0;
      while (offset < bytes.length - 30) {
        if (view.getUint32(offset, true) !== 0x04034b50) { offset++; continue; }
        const compMethod = view.getUint16(offset + 8, true);
        const compSize = view.getUint32(offset + 18, true);
        const nameLen = view.getUint16(offset + 26, true);
        const extraLen = view.getUint16(offset + 28, true);
        const nameStart = offset + 30;
        const name = new TextDecoder().decode(bytes.subarray(nameStart, nameStart + nameLen));
        const dataStart = nameStart + nameLen + extraLen;
        if (name === 'word/document.xml' && compSize > 0) {
          const slice = bytes.subarray(dataStart, dataStart + compSize);
          let xmlText = '';
          if (compMethod === 0) {
            xmlText = new TextDecoder('utf-8').decode(slice);
          } else if (compMethod === 8 && typeof DecompressionStream !== 'undefined') {
            const ds = new DecompressionStream('deflate-raw');
            xmlText = await new Response(new Blob([slice]).stream().pipeThrough(ds)).text();
          }
          if (xmlText) {
            return xmlText
              .replace(/<\/w:p>/g, '\n').replace(/<\/w:tr>/g, '\n').replace(/<[^>]+>/g, '')
              .replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"')
              .replace(/\n{3,}/g, '\n\n').trim();
          }
        }
        offset = dataStart + Math.max(0, compSize);
      }
    } catch (_) {}
    return '';
  }

  async function extractPdfTextLight(arrayBuffer) {
    try {
      const bytes = new Uint8Array(arrayBuffer);
      const latin = new TextDecoder('latin1').decode(bytes);
      const chunks = [];
      const streamRe = /stream\r?\n([\s\S]*?)\r?\nendstream/g;
      let match;
      let count = 0;
      while ((match = streamRe.exec(latin)) !== null && count < 80) {
        count++;
        const rawStr = match[1];
        const rawBytes = new Uint8Array(rawStr.length);
        for (let i = 0; i < rawStr.length; i++) rawBytes[i] = rawStr.charCodeAt(i) & 0xff;
        let decoded = rawStr;
        if (typeof DecompressionStream !== 'undefined') {
          try {
            const ds = new DecompressionStream('deflate');
            const res = await new Response(new Blob([rawBytes]).stream().pipeThrough(ds)).arrayBuffer();
            decoded = new TextDecoder('latin1').decode(res);
          } catch (_) {}
        }
        const tjRe = /\(([^()\\]*(?:\\.[^()\\]*)*)\)\s*(?:Tj|TJ|')/g;
        let tm;
        while ((tm = tjRe.exec(decoded)) !== null) {
          const clean = tm[1]
            .replace(/\\n/g, '\n').replace(/\\r/g, ' ').replace(/\\t/g, ' ')
            .replace(/\\\(/g, '(').replace(/\\\)/g, ')').replace(/\\\\/g, '\\');
          if (clean.trim().length > 1) chunks.push(clean);
        }
      }
      if (chunks.length) {
        return chunks.join(' ').replace(/[^\p{L}\p{N}\s.,;:!?()\-–—'"/+%]/gu, ' ').replace(/\s+/g, ' ').trim();
      }
    } catch (_) {}
    return '';
  }

  async function captureUploadedFile(file) {
    if (!file || !file.name) return;
    const ext = (file.name.split('.').pop() || '').toLowerCase();
    const textExts = ['txt', 'md', 'markdown', 'csv', 'json', 'js', 'ts', 'tsx', 'jsx', 'php', 'py', 'html', 'css', 'xml', 'yaml', 'yml', 'sql', 'log', 'sh'];
    let extracted = '';
    try {
      if (textExts.includes(ext) || (file.type && file.type.startsWith('text/'))) {
        extracted = (await file.text()).trim();
      } else if (ext === 'docx') {
        extracted = await extractDocxText(await file.arrayBuffer());
      } else if (ext === 'pdf') {
        extracted = await extractPdfTextLight(await file.arrayBuffer());
      }
    } catch (_) {}

    const attObj = {
      name: file.name,
      type: file.type || ext,
      size: file.size || 0,
      extracted_text: extracted,
      captured_at: Date.now()
    };
    pendingAttachments.push(attObj);
    capturedAttachmentNames.set(file.name.toLowerCase(), attObj);
    updatePill(`Dosya yakalandı: ${file.name}`, 'syncing');
    scheduleSync(2200);
  }

  document.addEventListener('change', (e) => {
    const t = e.target;
    if (t && t.tagName === 'INPUT' && t.type === 'file' && t.files) {
      Array.from(t.files).forEach((f) => captureUploadedFile(f));
    }
  }, true);

  document.addEventListener('drop', (e) => {
    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
      Array.from(e.dataTransfer.files).forEach((f) => captureUploadedFile(f));
    }
  }, true);

  document.addEventListener('paste', (e) => {
    if (e.clipboardData && e.clipboardData.files && e.clipboardData.files.length) {
      Array.from(e.clipboardData.files).forEach((f) => captureUploadedFile(f));
    }
  }, true);

  // =========================================================================
  // 3. RESILIENT 4-TIER CONVERSATION SCRAPER (CHATGPT, CLAUDE, GEMINI)
  // =========================================================================

  function getConversationId() {
    const path = location.pathname;
    if (PLATFORM === 'claude') {
      const m = path.match(/\/chat\/([a-zA-Z0-9_-]+)/);
      return m ? m[1] : `claude-${path}`;
    }
    if (PLATFORM === 'chatgpt') {
      const m = path.match(/\/c\/([a-zA-Z0-9_-]+)/);
      return m ? m[1] : `chatgpt-${path}`;
    }
    if (PLATFORM === 'gemini') {
      const m = path.match(/\/app\/([a-zA-Z0-9_-]+)/);
      return m ? m[1] : `gemini-${path}`;
    }
    return path || 'root';
  }

  function getConversationTitle() {
    let raw = (document.title || '').trim();
    raw = raw
      .replace(/\s*[-|–—]\s*(Claude|ChatGPT|Gemini|Google Gemini).*$/i, '')
      .replace(/^(Claude|ChatGPT|Gemini)\s*[-|–—:]\s*/i, '')
      .trim();
    return raw;
  }

  function isAiCurrentlyStreaming() {
    if (PLATFORM === 'claude') {
      if (document.querySelector('[data-is-streaming="true"]')) return true;
      if (document.querySelector('button[aria-label*="Stop"], button[aria-label*="Durdur"]')) return true;
    } else if (PLATFORM === 'chatgpt') {
      if (document.querySelector('button[data-testid="stop-button"], .result-streaming, button[aria-label*="Stop generating"], button[aria-label*="Oluşturmayı durdur"]')) return true;
    } else if (PLATFORM === 'gemini') {
      if (document.querySelector('button[aria-label*="Stop"], .loading-indicator, mat-progress-bar')) return true;
    }
    return false;
  }

  function cleanElementText(el) {
    if (!el) return '';
    const clone = el.cloneNode(true);
    clone.querySelectorAll('button, svg, style, script, .sr-only, [aria-hidden="true"]').forEach((n) => n.remove());
    let txt = (clone.innerText || clone.textContent || '').trim();
    // Strip common invisible/SR turn prefixes, DeepRecall auto-injected header (prevent recursive duplication), & boilerplate
    txt = txt
      .replace(/\[DeepRecall Otomatik İkinci Beyin Bağlamı[\s\S]*?\[Bağlam Sonu[^\]]*\]\s*/g, '')
      .replace(/^(You said:|ChatGPT said:|Sen dedin ki:|ChatGPT dedi ki:|Claude said:|Gemini said:)\s*/i, '')
      .replace(/\n*(ChatGPT can make mistakes\.|ChatGPT hata yapabilir\.|Claude can make mistakes\.|Gemini hata yapabilir\.).*$/is, '')
      .replace(/\n{3,}/g, '\n\n')
      .trim();
    return txt;
  }

  function detectDomAttachmentsInTurn(el) {
    const found = [];
    if (!el || !el.querySelectorAll) return found;
    const candidates = el.querySelectorAll('[data-testid*="attachment"], [data-testid*="file"], a[download], .file-attachment, [class*="attachment"], [class*="file-chip"]');
    const seen = new Set();
    candidates.forEach((node) => {
      const name = (node.innerText || node.getAttribute('title') || node.getAttribute('aria-label') || '').trim().split('\n')[0];
      if (!name || name.length > 140 || seen.has(name.toLowerCase())) return;
      if (/\.(pdf|docx?|txt|md|csv|json|xlsx?|pptx?|png|jpe?g|py|js|php|html|zip)$/i.test(name)) {
        seen.add(name.toLowerCase());
        const cached = capturedAttachmentNames.get(name.toLowerCase());
        found.push(cached || { name, type: 'dom-detected', size: 0, extracted_text: '' });
      }
    });
    return found;
  }

  function deduplicateNestedNodes(nodes) {
    const filtered = nodes.filter((el) => el && !isInsideChromeOrComposer(el));
    const unique = [];
    for (const el of filtered) {
      if (!unique.some((u) => u === el || u.contains(el))) {
        // Remove any previously added children if this el is their ancestor
        for (let i = unique.length - 1; i >= 0; i--) {
          if (el.contains(unique[i])) unique.splice(i, 1);
        }
        unique.push(el);
      }
    }
    return unique;
  }

  function inferRoleFromNode(el, index) {
    const attrRole = (
      el.getAttribute?.('data-message-author-role') ||
      el.getAttribute?.('data-turn') ||
      el.getAttribute?.('data-author') ||
      el.getAttribute?.('data-testid') ||
      ''
    ).toLowerCase();

    if (attrRole.includes('user')) return 'user';
    if (attrRole.includes('assistant') || attrRole.includes('model') || attrRole.includes('claude') || attrRole.includes('bot')) return 'assistant';

    const tag = (el.tagName || '').toLowerCase();
    if (tag === 'user-query') return 'user';
    if (tag === 'model-response') return 'assistant';

    const cls = String(el.className || '').toLowerCase();
    if (cls.includes('user-message') || cls.includes('user-query') || cls.includes('human')) return 'user';
    if (cls.includes('assistant') || cls.includes('claude') || cls.includes('model-response') || cls.includes('markdown') || cls.includes('prose')) return 'assistant';

    // Check inner heading ("You said:" / "ChatGPT said:" / "Sen dedin ki:")
    const srHead = (el.querySelector?.('h5, h6, .sr-only')?.textContent || '').toLowerCase();
    if (srHead.includes('you') || srHead.includes('sen')) return 'user';
    if (srHead.includes('chatgpt') || srHead.includes('claude') || srHead.includes('gemini') || srHead.includes('assistant')) return 'assistant';

    // Check child attribute
    if (el.querySelector?.('[data-message-author-role="user"], [data-testid="user-message"], .user-message-bubble-color')) return 'user';
    if (el.querySelector?.('[data-message-author-role="assistant"], .markdown, .prose, .font-claude-response')) return 'assistant';

    // Alternating fallback (even = user, odd = assistant)
    return index % 2 === 0 ? 'user' : 'assistant';
  }

  function scrapeChatGPT(nowTime) {
    const turns = [];

    // Tier 1: Classic & 2025/2026 ChatGPT turn/message selectors
    const selectorGroups = [
      '[data-message-author-role="user"], [data-message-author-role="assistant"]',
      'article[data-testid^="conversation-turn"], section[data-testid^="conversation-turn"], div[data-testid^="conversation-turn"]',
      '[data-turn="user"], [data-turn="assistant"]',
      'main article',
      'main [data-message-id]',
      'main .markdown.prose, main [class*="user-message"]'
    ];

    for (const sel of selectorGroups) {
      const rawNodes = queryAllDeep(sel);
      const nodes = deduplicateNestedNodes(rawNodes);
      if (nodes.length > 0) {
        nodes.forEach((el, idx) => {
          const role = inferRoleFromNode(el, idx);
          const text = cleanElementText(el);
          const atts = detectDomAttachmentsInTurn(el);
          if (text.length > 0 || atts.length > 0) {
            turns.push({ role, text, attachments: atts, timestamp: nowTime });
          }
        });
        if (turns.length > 0) return turns;
      }
    }

    return turns;
  }

  function scrapeClaude(nowTime) {
    const turns = [];
    const selectorGroups = [
      '[data-testid="user-message"], [data-testid="assistant-message"], .font-claude-message, .font-claude-response',
      '[data-testid="user-message"], .standard-markdown, .progressive-markdown',
      'main [data-test-render-count]'
    ];
    for (const sel of selectorGroups) {
      const nodes = deduplicateNestedNodes(queryAllDeep(sel));
      if (nodes.length > 0) {
        nodes.forEach((el, idx) => {
          const role = inferRoleFromNode(el, idx);
          const text = cleanElementText(el);
          const container = el.closest?.('[data-test-render-count], .group, div') || el;
          const atts = role === 'user' ? detectDomAttachmentsInTurn(container) : [];
          if (text.length > 0 || atts.length > 0) {
            turns.push({ role, text, attachments: atts, timestamp: nowTime });
          }
        });
        if (turns.length > 0) return turns;
      }
    }
    return turns;
  }

  function scrapeGemini(nowTime) {
    const turns = [];
    const selectorGroups = [
      'user-query, model-response',
      '.user-query-container, .model-response-text, message-content',
      '[data-message-author-role="user"], [data-message-author-role="model"]'
    ];
    for (const sel of selectorGroups) {
      const nodes = deduplicateNestedNodes(queryAllDeep(sel));
      if (nodes.length > 0) {
        nodes.forEach((el, idx) => {
          const role = inferRoleFromNode(el, idx);
          const text = cleanElementText(el);
          const atts = role === 'user' ? detectDomAttachmentsInTurn(el) : [];
          if (text.length > 0 || atts.length > 0) {
            turns.push({ role, text, attachments: atts, timestamp: nowTime });
          }
        });
        if (turns.length > 0) return turns;
      }
    }
    return turns;
  }

  /**
   * Universal Structural Fallback:
   * If a platform changes ALL CSS classes/attributes, extract clean visible conversation
   * text blocks inside <main> (excluding composer, nav, header, buttons) so syncing NEVER fails!
   */
  function scrapeMainStructuralFallback(nowTime) {
    const main = document.querySelector('main') || document.body;
    if (!main) return [];
    const turns = [];

    // Find top-level message-like blocks or prose containers inside <main>
    const blocks = deduplicateNestedNodes(
      Array.from(main.querySelectorAll('article, section, .markdown, .prose, [dir="auto"]'))
        .filter((el) => {
          if (isInsideChromeOrComposer(el)) return false;
          const rect = el.getBoundingClientRect();
          if (rect.width < 120 || rect.height < 18) return false;
          const txt = cleanElementText(el);
          return txt.length >= 6;
        })
    );

    if (blocks.length > 0) {
      blocks.forEach((el, idx) => {
        const text = cleanElementText(el);
        if (text.length >= 4) {
          turns.push({
            role: inferRoleFromNode(el, idx),
            text,
            attachments: detectDomAttachmentsInTurn(el),
            timestamp: nowTime
          });
        }
      });
      return turns;
    }

    // Last-resort whole-<main> clean text snapshot (guarantees non-empty chat is always captured!)
    const mainText = cleanElementText(main);
    if (mainText.length >= 15) {
      turns.push({
        role: 'assistant',
        text: mainText,
        attachments: [],
        timestamp: nowTime
      });
    }
    return turns;
  }

  function scrapeTurns() {
    const nowTime = new Date().toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' });
    let turns = [];

    if (PLATFORM === 'chatgpt') turns = scrapeChatGPT(nowTime);
    else if (PLATFORM === 'claude') turns = scrapeClaude(nowTime);
    else if (PLATFORM === 'gemini') turns = scrapeGemini(nowTime);

    if (turns.length === 0) {
      turns = scrapeMainStructuralFallback(nowTime);
    }

    // Attach intercepted local files to the latest user turn (or create a user turn if needed)
    if (pendingAttachments.length > 0) {
      let lastUserIdx = -1;
      for (let i = turns.length - 1; i >= 0; i--) {
        if (turns[i].role === 'user') { lastUserIdx = i; break; }
      }
      if (lastUserIdx !== -1) {
        const existingNames = new Set((turns[lastUserIdx].attachments || []).map((a) => a.name.toLowerCase()));
        pendingAttachments.forEach((att) => {
          if (!existingNames.has(att.name.toLowerCase())) {
            turns[lastUserIdx].attachments.push(att);
          }
        });
      } else {
        turns.push({
          role: 'user',
          text: 'Yüklenen dosya eklendi.',
          attachments: [...pendingAttachments],
          timestamp: nowTime
        });
      }
    }

    return turns;
  }

  // =========================================================================
  // 4. SYNC EXECUTION, HEARTBEAT & STREAMING DEBOUNCE
  // =========================================================================

  async function runSync(force = false) {
    if (isSyncing) return { ok: false, error: 'Eşitleme sürüyor' };
    if (!force && !settings.autoSync) return { ok: true, skipped: true };
    if (!force && isAiCurrentlyStreaming()) {
      scheduleSync(2000);
      return { ok: true, deferred: true };
    }

    const turns = scrapeTurns();
    if (!turns.length) {
      if (force) updatePill('Sohbet mesajı bulunamadı', 'idle');
      return { ok: false, error: 'Henüz mesaj yok' };
    }

    const lastTurn = turns[turns.length - 1];
    const sig = `${getConversationId()}|${turns.length}|${lastTurn.text.length}|${lastTurn.text.slice(-100)}|${pendingAttachments.length}`;
    if (!force && sig === lastSyncedSignature) {
      return { ok: true, unchanged: true };
    }

    isSyncing = true;
    updatePill('Eşitleniyor…', 'syncing');

    const payload = {
      platform: PLATFORM,
      conversation_id: getConversationId(),
      conversation_title: getConversationTitle(),
      url: location.href,
      domain: settings.domain || 'auto',
      turns
    };

    try {
      const response = await chrome.runtime.sendMessage({
        type: 'DR_SYNC_CONVERSATION',
        payload
      });

      if (response && response.ok) {
        lastSyncedSignature = sig;
        pendingAttachments.length = 0;
        const d = response.data || {};
        if (d.new_turns > 0) {
          updatePill(`Eşitlendi (+${d.new_turns})`, 'ok');
        } else {
          updatePill(`DeepRecall · Güncel (${turns.length})`, 'ok');
        }
        return response;
      } else {
        updatePill('Sunucu kapalı', 'error');
        return response || { ok: false, error: 'Bilinmeyen hata' };
      }
    } catch (err) {
      updatePill('Bağlantı hatası', 'error');
      return { ok: false, error: err.message };
    } finally {
      isSyncing = false;
    }
  }

  function scheduleSync(delayMs = 2200) {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => runSync(false), delayMs);
  }

  // =========================================================================
  // 5. MINIMALIST SHADOW-DOM FLOATING STATUS PILL
  // =========================================================================

  function mountFloatingPill() {
    if (pillRefs || !document.body) return;
    const host = document.createElement('div');
    host.id = 'deeprecall-sync-host';
    host.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:2147483640;';
    const shadow = host.attachShadow({ mode: 'open' });

    shadow.innerHTML = `
      <style>
        .pill {
          display: inline-flex;
          align-items: center;
          gap: 8px;
          padding: 7px 12px;
          background: rgba(16, 16, 19, 0.92);
          backdrop-filter: blur(12px);
          -webkit-backdrop-filter: blur(12px);
          color: #F4F4F5;
          border: 1px solid rgba(255, 255, 255, 0.11);
          border-radius: 9px;
          font-family: "SF Pro Text", -apple-system, BlinkMacSystemFont, system-ui, sans-serif;
          font-size: 11.5px;
          font-weight: 500;
          letter-spacing: -0.01em;
          cursor: pointer;
          box-shadow: 0 10px 28px rgba(0, 0, 0, 0.45);
          transition: border-color 0.15s ease, transform 0.15s ease;
          user-select: none;
        }
        .pill:hover {
          border-color: rgba(255, 255, 255, 0.25);
          transform: translateY(-1px);
        }
        .dot {
          width: 7px;
          height: 7px;
          border-radius: 999px;
          background: #34D399;
          flex-shrink: 0;
        }
        .dot.syncing { background: #A78BFA; }
        .dot.error { background: #F87171; }
        .dot.idle { background: #71717A; }
        .tag {
          color: #71717A;
          font-family: "SF Mono", ui-monospace, monospace;
          font-size: 10px;
          border-left: 1px solid rgba(255, 255, 255, 0.1);
          padding-left: 7px;
        }
      </style>
      <button class="pill" id="drBtn" title="DeepRecall yerel kasasına şimdi eşitle">
        <span class="dot" id="drDot"></span>
        <span id="drLabel">DeepRecall · Auto</span>
        <span class="tag">${PLATFORM.toUpperCase()}</span>
      </button>
    `;

    const btn = shadow.getElementById('drBtn');
    const dot = shadow.getElementById('drDot');
    const label = shadow.getElementById('drLabel');
    btn.addEventListener('click', () => runSync(true));

    document.body.appendChild(host);
    pillRefs = { host, dot, label };
    applyPillVisibility();
  }

  function applyPillVisibility() {
    if (!pillRefs) return;
    pillRefs.host.style.display = settings.showFloatingPill === false ? 'none' : 'block';
  }

  function updatePill(text, state = 'ok') {
    if (!pillRefs) return;
    pillRefs.label.textContent = text;
    pillRefs.dot.className = `dot ${state}`;
  }

  // =========================================================================
  // 5B. ZERO-COMMAND AUTOMATIC CONTEXT INJECTION (DEEPRECALL -> CLAUDE/GPT/GEMINI)
  // =========================================================================

  function findActiveComposer() {
    if (PLATFORM === 'claude') {
      return document.querySelector('div.ProseMirror[contenteditable="true"], [data-testid="chat-input"], div[contenteditable="true"][role="textbox"]');
    }
    if (PLATFORM === 'chatgpt') {
      return document.querySelector('#prompt-textarea, div.ProseMirror[contenteditable="true"], main textarea');
    }
    if (PLATFORM === 'gemini') {
      return document.querySelector('.ql-editor[contenteditable="true"], rich-textarea [contenteditable="true"], div[contenteditable="true"][role="textbox"]');
    }
    return document.querySelector('[contenteditable="true"], textarea');
  }

  function findSendButton() {
    const selectors = [
      'button[data-testid="send-button"]',
      'button[aria-label*="Send" i]',
      'button[aria-label*="Gönder" i]',
      'button.send-button',
      'button[type="submit"]'
    ];
    for (const s of selectors) {
      const btn = document.querySelector(s);
      if (btn && !btn.disabled) return btn;
    }
    return null;
  }

  function getComposerText(el) {
    if (!el) return '';
    return (el.tagName === 'TEXTAREA' ? el.value : (el.innerText || el.textContent || '')).trim();
  }

  function setComposerText(el, fullText) {
    if (!el) return;
    el.focus();
    if (el.tagName === 'TEXTAREA') {
      const proto = Object.getOwnPropertyDescriptor(window.HTMLTextAreaElement.prototype, 'value');
      if (proto && proto.set) proto.set.call(el, fullText);
      else el.value = fullText;
      el.dispatchEvent(new Event('input', { bubbles: true }));
      return;
    }
    // ProseMirror (Claude / ChatGPT) & Quill (Gemini) safe native replacement
    try {
      const range = document.createRange();
      range.selectNodeContents(el);
      const sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(range);
      if (!document.execCommand('insertText', false, fullText)) {
        el.innerText = fullText;
      }
    } catch (_) {
      el.innerText = fullText;
    }
    el.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'insertText', data: fullText }));
  }

  function dispatchRealSend(composer) {
    bypassNextSend = true;
    const sendBtn = findSendButton();
    if (sendBtn) {
      sendBtn.click();
    } else if (composer) {
      composer.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', code: 'Enter', keyCode: 13, which: 13, bubbles: true, cancelable: true }));
    }
    setTimeout(() => { bypassNextSend = false; }, 350);
  }

  async function interceptAndInjectMemory(composer) {
    if (isInjecting) return;
    const userText = getComposerText(composer);
    if (!userText || userText.length < 3 || userText.includes('[DeepRecall Otomatik İkinci Beyin Bağlamı')) {
      dispatchRealSend(composer);
      return;
    }

    isInjecting = true;
    updatePill('Hafıza bağlanıyor…', 'syncing');

    const convId = getConversationId();
    const isFirstTurn = !firstTurnDoneConvs.has(convId) && scrapeTurns().length === 0;
    const alreadySet = injectedIdsByConv.get(convId) || new Set();

    try {
      const res = await chrome.runtime.sendMessage({
        type: 'DR_FETCH_CONTEXT',
        payload: {
          query: userText,
          platform: PLATFORM,
          is_first_turn: isFirstTurn,
          already_injected_ids: Array.from(alreadySet)
        }
      });

      if (res && res.ok && res.data && res.data.should_inject && res.data.context_block) {
        const merged = `${res.data.context_block}\n\n${userText}`;
        setComposerText(composer, merged);
        firstTurnDoneConvs.add(convId);
        (res.data.injected_ids || []).forEach((id) => alreadySet.add(id));
        injectedIdsByConv.set(convId, alreadySet);
        const count = (res.data.matched_notes || []).length;
        updatePill(`Hafıza eklendi (${count} not)`, 'ok');
      } else {
        firstTurnDoneConvs.add(convId);
      }
    } catch (_) {
      // Never block sending if local server is offline
    } finally {
      isInjecting = false;
      setTimeout(() => dispatchRealSend(composer), 60);
    }
  }

  // Intercept Enter key inside composer (without Shift) before Claude/GPT/Gemini submits
  document.addEventListener('keydown', (e) => {
    if (bypassNextSend || !settings.autoInject) return;
    if (e.key !== 'Enter' || e.shiftKey || e.metaKey || e.ctrlKey || e.isComposing) return;
    const composer = findActiveComposer();
    if (!composer || !(composer === e.target || composer.contains(e.target))) return;
    const txt = getComposerText(composer);
    if (!txt || txt.includes('[DeepRecall Otomatik İkinci Beyin Bağlamı')) return;

    e.preventDefault();
    e.stopImmediatePropagation();
    interceptAndInjectMemory(composer);
  }, true);

  // Intercept Send button clicks before Claude/GPT/Gemini submits
  document.addEventListener('click', (e) => {
    if (bypassNextSend || !settings.autoInject) return;
    const btn = e.target?.closest?.('button[data-testid="send-button"], button[aria-label*="Send" i], button[aria-label*="Gönder" i], button.send-button');
    if (!btn || btn.disabled) return;
    const composer = findActiveComposer();
    if (!composer) return;
    const txt = getComposerText(composer);
    if (!txt || txt.includes('[DeepRecall Otomatik İkinci Beyin Bağlamı')) return;

    e.preventDefault();
    e.stopImmediatePropagation();
    interceptAndInjectMemory(composer);
  }, true);

  // =========================================================================
  // 6. BOOTSTRAP, OBSERVERS, HEARTBEAT & POPUP BRIDGE
  // =========================================================================

  chrome.runtime.sendMessage({ type: 'DR_GET_SETTINGS' }, (res) => {
    if (res && res.ok && res.settings) {
      settings = { ...settings, ...res.settings };
    }
    mountFloatingPill();
    updatePill(settings.autoSync ? 'DeepRecall · Auto' : 'DeepRecall · Manuel', settings.autoSync ? 'ok' : 'idle');
    if (settings.autoSync) scheduleSync(1500);
  });

  chrome.storage.onChanged.addListener((changes) => {
    if (changes.dr_settings && changes.dr_settings.newValue) {
      settings = { ...settings, ...changes.dr_settings.newValue };
      applyPillVisibility();
      updatePill(settings.autoSync ? 'DeepRecall · Auto' : 'DeepRecall · Manuel', settings.autoSync ? 'ok' : 'idle');
    }
  });

  chrome.runtime.onMessage.addListener((msg, sender, sendResponse) => {
    if (msg && msg.type === 'DR_FORCE_SYNC_TAB') {
      runSync(true).then((r) => sendResponse(r));
      return true;
    }
    if (msg && msg.type === 'DR_GET_TAB_INFO') {
      const turns = scrapeTurns();
      sendResponse({
        ok: true,
        platform: PLATFORM,
        conversation_id: getConversationId(),
        title: getConversationTitle(),
        turns_count: turns.length,
        pending_files: pendingAttachments.length
      });
      return true;
    }
    return false;
  });

  const observer = new MutationObserver(() => {
    if (location.href !== lastUrl) {
      lastUrl = location.href;
      lastSyncedSignature = '';
    }
    if (settings.autoSync) {
      scheduleSync(2000);
    }
  });

  if (document.body) {
    observer.observe(document.body, { childList: true, subtree: true, characterData: true });
  }

  // Reliable 3.5s heartbeat so virtualized/Shadow-DOM updates & SPA route transitions always auto-sync
  setInterval(() => {
    if (location.href !== lastUrl) {
      lastUrl = location.href;
      lastSyncedSignature = '';
    }
    if (settings.autoSync && !isSyncing && !isAiCurrentlyStreaming()) {
      runSync(false);
    }
  }, 3500);
})();
