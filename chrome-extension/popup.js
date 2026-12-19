/**
 * DeepRecall Chrome Extension — Popup Controller
 */

const DEFAULTS = {
  serverUrl: 'http://127.0.0.1:8088',
  bearerToken: '',
  autoSync: true,
  autoInject: true,
  domain: 'auto',
  useAiSummary: true,
  showFloatingPill: true
};

let activeTabId = null;

async function loadState() {
  const data = await chrome.storage.local.get(['dr_settings', 'dr_history', 'dr_total_synced']);
  const s = { ...DEFAULTS, ...(data.dr_settings || {}) };

  document.getElementById('chkAutoSync').checked = s.autoSync !== false;
  document.getElementById('chkAutoInject').checked = s.autoInject !== false;
  document.getElementById('chkAiSummary').checked = s.useAiSummary !== false;
  document.getElementById('chkFloatingPill').checked = s.showFloatingPill !== false;
  document.getElementById('selDomain').value = s.domain || 'auto';
  document.getElementById('inpServerUrl').value = s.serverUrl || DEFAULTS.serverUrl;
  document.getElementById('inpToken').value = s.bearerToken || '';

  renderHistory(data.dr_history || [], data.dr_total_synced || 0);
  checkServerHealth();
  inspectActiveTab();
}

function renderHistory(history, total) {
  document.getElementById('totalSyncedLabel').textContent = `${total} mesaj`;
  const list = document.getElementById('historyList');
  if (!history.length) {
    list.innerHTML = '<div class="empty">Henüz eşitlenen sohbet yok.</div>';
    return;
  }
  list.innerHTML = history.slice(0, 8).map((h) => `
    <div class="history-item">
      <div style="min-width:0;flex:1">
        <div class="history-title">${escapeHtml(h.title || 'Sohbet')}</div>
        <div class="history-sub">${escapeHtml((h.platform || '').toUpperCase())} · +${h.new_turns} msg · ${h.kb || 0} KB${h.attachments ? ` · ${h.attachments} dosya` : ''}</div>
      </div>
      <div class="mono-muted">${escapeHtml(h.synced_at || '')}</div>
    </div>
  `).join('');
}

function escapeHtml(s) {
  return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function checkServerHealth() {
  const dot = document.getElementById('serverDot');
  const txt = document.getElementById('serverBadgeText');
  chrome.runtime.sendMessage({ type: 'DR_PING_SERVER' }, (res) => {
    if (res && res.ok) {
      dot.className = 'dot ok';
      txt.textContent = `Bağlı (${res.data?.total_notes ?? 0} .md)`;
    } else {
      dot.className = 'dot error';
      txt.textContent = 'Sunucu Kapalı';
    }
  });
}

async function inspectActiveTab() {
  const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
  const btnSync = document.getElementById('btnSyncNow');
  const pill = document.getElementById('tabPlatformPill');
  const titleEl = document.getElementById('tabTitle');
  const metaEl = document.getElementById('tabMeta');

  if (!tab || !tab.id || !tab.url) return;
  const supported = /https:\/\/(claude\.ai|chatgpt\.com|chat\.openai\.com|gemini\.google\.com)\//.test(tab.url);
  if (!supported) {
    pill.textContent = 'PASİF';
    titleEl.textContent = 'Claude, ChatGPT veya Gemini sekmesine geçin';
    metaEl.textContent = 'Otomatik eşitleme desteklenen AI sekmelerinde çalışır';
    btnSync.disabled = true;
    return;
  }

  activeTabId = tab.id;
  btnSync.disabled = false;
  chrome.tabs.sendMessage(tab.id, { type: 'DR_GET_TAB_INFO' }, (res) => {
    if (chrome.runtime.lastError || !res || !res.ok) {
      pill.textContent = 'YENİLE';
      titleEl.textContent = tab.title || 'AI Sohbeti';
      metaEl.textContent = 'Eklenti yeni kurulduysa sekmeyi yenileyin (⌘R)';
      return;
    }
    pill.textContent = (res.platform || 'AI').toUpperCase();
    titleEl.textContent = res.title || 'Aktif Sohbet';
    metaEl.textContent = `${res.turns_count} mesaj algılandı${res.pending_files ? ` · ${res.pending_files} ek dosya hazır` : ''}`;
  });
}

async function saveSettings(showToast = true) {
  const settings = {
    serverUrl: document.getElementById('inpServerUrl').value.trim().replace(/\/+$/, '') || DEFAULTS.serverUrl,
    bearerToken: document.getElementById('inpToken').value.trim(),
    autoSync: document.getElementById('chkAutoSync').checked,
    autoInject: document.getElementById('chkAutoInject').checked,
    useAiSummary: document.getElementById('chkAiSummary').checked,
    showFloatingPill: document.getElementById('chkFloatingPill').checked,
    domain: document.getElementById('selDomain').value
  };
  await chrome.storage.local.set({ dr_settings: settings });
  checkServerHealth();
  if (showToast) {
    setFeedback('Ayarlar kaydedildi ve sunucu kontrol edildi.', false);
  }
}

function setFeedback(msg, isError) {
  const el = document.getElementById('syncFeedback');
  el.textContent = msg;
  el.className = isError ? 'feedback err' : 'feedback';
}

document.addEventListener('DOMContentLoaded', () => {
  loadState();

  ['chkAutoSync', 'chkAutoInject', 'chkAiSummary', 'chkFloatingPill', 'selDomain'].forEach((id) => {
    document.getElementById(id).addEventListener('change', () => saveSettings(false));
  });

  document.getElementById('btnSaveSettings').addEventListener('click', () => saveSettings(true));

  document.getElementById('btnOpenApp').addEventListener('click', async () => {
    const url = document.getElementById('inpServerUrl').value.trim() || DEFAULTS.serverUrl;
    chrome.tabs.create({ url });
  });

  document.getElementById('btnSyncNow').addEventListener('click', () => {
    if (!activeTabId) return;
    const btn = document.getElementById('btnSyncNow');
    btn.disabled = true;
    btn.textContent = 'Eşitleniyor…';
    setFeedback('', false);

    chrome.tabs.sendMessage(activeTabId, { type: 'DR_FORCE_SYNC_TAB' }, async (res) => {
      btn.disabled = false;
      btn.textContent = 'Bu Sohbeti Şimdi Çek';
      if (chrome.runtime.lastError) {
        setFeedback('Sekmeyi yenileyin (⌘R) ve tekrar deneyin.', true);
        return;
      }
      if (res && res.ok) {
        const d = res.data || {};
        setFeedback(
          d.new_turns > 0
            ? `Eşitlendi: +${d.new_turns} mesaj (${d.note?.kb ?? 0} KB .md)`
            : 'Tüm mesajlar zaten DeepRecall kasasında güncel.',
          false
        );
        const stored = await chrome.storage.local.get(['dr_history', 'dr_total_synced']);
        renderHistory(stored.dr_history || [], stored.dr_total_synced || 0);
        checkServerHealth();
      } else {
        setFeedback(res?.error || 'Eşitleme başarısız (DeepRecall sunucusu açık mı?)', true);
      }
    });
  });
});
