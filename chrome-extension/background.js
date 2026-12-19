/**
 * DeepRecall Chrome Extension — Manifest V3 Background Service Worker
 * Handles CSP-safe communication with the user's DeepRecall PHP server (localhost or hosting),
 * maintains sync history, and updates the toolbar badge cleanly.
 */

const DEFAULT_SETTINGS = {
  serverUrl: 'http://127.0.0.1:8088',
  bearerToken: '',
  autoSync: true,
  autoInject: true,
  domain: 'auto',
  useAiSummary: true,
  showFloatingPill: true
};

async function getSettings() {
  const data = await chrome.storage.local.get(['dr_settings']);
  return { ...DEFAULT_SETTINGS, ...(data.dr_settings || {}) };
}

async function appendHistory(entry) {
  const data = await chrome.storage.local.get(['dr_history', 'dr_total_synced']);
  const history = Array.isArray(data.dr_history) ? data.dr_history : [];
  const total = (Number(data.dr_total_synced) || 0) + (entry.new_turns || 0);
  history.unshift({
    ...entry,
    synced_at: new Date().toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' })
  });
  await chrome.storage.local.set({
    dr_history: history.slice(0, 25),
    dr_total_synced: total
  });

  if (total > 0) {
    chrome.action.setBadgeBackgroundColor({ color: '#18181B' });
    chrome.action.setBadgeTextColor({ color: '#34D399' });
    chrome.action.setBadgeText({ text: String(total > 99 ? '99+' : total) });
  }
}

async function syncConversationToServer(payload) {
  const settings = await getSettings();
  const base = (settings.serverUrl || DEFAULT_SETTINGS.serverUrl).replace(/\/+$/, '');
  const endpoint = `${base}/api/extension_sync.php`;

  const headers = { 'Content-Type': 'application/json' };
  if (settings.bearerToken) {
    headers['Authorization'] = `Bearer ${settings.bearerToken}`;
  }

  const body = {
    ...payload,
    domain: payload.domain || settings.domain || 'auto',
    use_ai_summary: settings.useAiSummary !== false
  };

  const resp = await fetch(endpoint, {
    method: 'POST',
    headers,
    body: JSON.stringify(body)
  });

  const text = await resp.text();
  let json;
  try {
    json = JSON.parse(text);
  } catch (_) {
    throw new Error(`Sunucu geçersiz yanıt döndürdü (HTTP ${resp.status})`);
  }

  if (!resp.ok || !json.ok) {
    throw new Error(json.error || `HTTP ${resp.status}`);
  }

  if (json.new_turns > 0 && json.note) {
    await appendHistory({
      platform: payload.platform,
      title: json.note.title,
      note_id: json.note.id,
      domain: json.note.domain,
      new_turns: json.new_turns,
      attachments: json.attachments_captured || 0,
      kb: json.note.kb
    });
  }

  return json;
}

async function pingServer() {
  const settings = await getSettings();
  const base = (settings.serverUrl || DEFAULT_SETTINGS.serverUrl).replace(/\/+$/, '');
  const headers = {};
  if (settings.bearerToken) {
    headers['Authorization'] = `Bearer ${settings.bearerToken}`;
  }
  const resp = await fetch(`${base}/api/extension_sync.php`, { method: 'GET', headers });
  const json = await resp.json();
  if (!resp.ok || !json.ok) {
    throw new Error(json.error || `HTTP ${resp.status}`);
  }
  return json;
}

async function fetchContextForPrompt(payload) {
  const settings = await getSettings();
  const base = (settings.serverUrl || DEFAULT_SETTINGS.serverUrl).replace(/\/+$/, '');
  const headers = { 'Content-Type': 'application/json' };
  if (settings.bearerToken) {
    headers['Authorization'] = `Bearer ${settings.bearerToken}`;
  }
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 2200);
  try {
    const resp = await fetch(`${base}/api/context_inject.php`, {
      method: 'POST',
      headers,
      body: JSON.stringify(payload),
      signal: controller.signal
    });
    const json = await resp.json();
    return json;
  } finally {
    clearTimeout(timer);
  }
}

chrome.runtime.onMessage.addListener((message, sender, sendResponse) => {
  if (!message || !message.type) return false;

  if (message.type === 'DR_FETCH_CONTEXT') {
    fetchContextForPrompt(message.payload)
      .then((res) => sendResponse({ ok: true, data: res }))
      .catch((err) => sendResponse({ ok: false, error: err.message }));
    return true;
  }

  if (message.type === 'DR_SYNC_CONVERSATION') {
    syncConversationToServer(message.payload)
      .then((res) => sendResponse({ ok: true, data: res }))
      .catch((err) => sendResponse({ ok: false, error: err.message }));
    return true;
  }

  if (message.type === 'DR_PING_SERVER') {
    pingServer()
      .then((res) => sendResponse({ ok: true, data: res }))
      .catch((err) => sendResponse({ ok: false, error: err.message }));
    return true;
  }

  if (message.type === 'DR_GET_SETTINGS') {
    getSettings().then((s) => sendResponse({ ok: true, settings: s }));
    return true;
  }

  return false;
});
