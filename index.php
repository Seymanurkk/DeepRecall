<?php
require_once __DIR__ . '/config.php';
$baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
?>
<!DOCTYPE html>
<html lang="tr" class="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <meta name="description" content="DeepRecall — Local-First Markdown (.md) Second Brain, Synapse Graph &amp; MCP Memory Engine." />
  <meta name="theme-color" content="#101012" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
  <meta name="apple-mobile-web-app-title" content="DeepRecall" />
  <title>DeepRecall — Local-First Second Brain &amp; MCP Memory Engine</title>
  <link rel="manifest" href="manifest.webmanifest" />
  <link rel="icon" type="image/svg+xml" href="assets/img/logo.svg" />
  <link rel="icon" type="image/png" sizes="192x192" href="assets/img/icons/icon-192.png" />
  <link rel="apple-touch-icon" sizes="180x180" href="assets/img/icons/apple-touch-icon.png" />
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      darkMode: 'class',
      theme: {
        extend: {
          fontFamily: {
            sans: ['"SF Pro Text"', '-apple-system', 'BlinkMacSystemFont', '"SF Pro Display"', 'system-ui', 'sans-serif'],
            mono: ['"SF Mono"', 'ui-monospace', 'SFMono-Regular', 'Menlo', 'monospace']
          }
        }
      }
    };
  </script>
  <link rel="stylesheet" href="assets/css/app.css" />
</head>
<body class="bg-[#0A0A0C] text-[#F4F4F5] min-h-screen overflow-hidden select-none">

  <!-- TOP APPLICATION BAR (48px — macOS / Linear / Obsidian precision) -->
  <header class="h-12 border-b border-white/[0.075] bg-[#101012] px-3 flex items-center justify-between gap-3 z-30 relative">
    <!-- Left: Brand & Active Workspace Breadcrumb -->
    <div class="flex items-center gap-2.5 min-w-0">
      <button onclick="DRApp.switchView('brain')" class="flex items-center gap-2.5 group focus:outline-none">
        <img src="assets/img/logo.jpg" alt="DeepRecall" class="w-7 h-7 rounded-lg object-cover ring-1 ring-white/15" />
        <span class="text-[14px] font-semibold tracking-tight text-white">DeepRecall</span>
      </button>
      <span class="text-zinc-700 text-xs">/</span>
      <span id="headerBreadcrumb" class="text-[12.5px] text-zinc-400 truncate font-medium">Beyin &amp; Sinaps Haritası</span>
    </div>

    <!-- Center: Command Search (⌘K) -->
    <div class="flex-1 max-w-md hidden md:block">
      <div class="relative">
        <svg class="w-3.5 h-3.5 text-zinc-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <input id="globalSearchInput" type="text"
          class="w-full bg-[#0A0A0C] border border-white/[0.08] focus:border-white/25 rounded-lg pl-8 pr-14 py-1.5 text-[12.5px] text-zinc-100 placeholder-zinc-500 outline-none transition"
          data-i18n-placeholder="search_placeholder"
          placeholder="Hafızada ara (0 bağlam kaybı)…" />
        <kbd class="absolute right-2 top-1/2 -translate-y-1/2 text-[10px] font-mono text-zinc-500 bg-white/[0.04] border border-white/[0.08] px-1.5 py-0.5 rounded">⌘K</kbd>
        <div id="globalSearchResults" class="hidden absolute left-0 right-0 top-10 dr-modal rounded-xl p-1.5 max-h-72 overflow-y-auto z-50"></div>
      </div>
    </div>

    <!-- Right: Local-First Status, PWA Controls, Primary CTA, Language Segmented Control -->
    <div class="flex items-center gap-2">
      <span id="pwaOfflineBadge" class="hidden items-center gap-1.5 px-2.5 py-1 rounded-md bg-amber-500/10 border border-amber-500/30 text-[11px] text-amber-300">
        <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
        <span data-i18n="pwa_offline">Çevrimdışı</span>
      </span>

      <button id="pwaInstallBtn" onclick="DRApp.installPwa()" title="PWA Uygulamasını Kur" class="hidden items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-[#7C5CFC]/15 border border-[#7C5CFC]/35 hover:bg-[#7C5CFC]/25 text-[11.5px] font-medium text-[#DDD6FE] transition">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m0 0-4-4m4 4 4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
        <span data-i18n="btn_install_pwa">Uygulamayı Kur</span>
      </button>

      <button onclick="DRApp.switchView('mcp')" title="MCP Otomatik Ajan Eşitleme" class="hidden xl:flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-white/[0.03] border border-white/[0.07] hover:border-white/15 text-[11px] text-zinc-300 transition">
        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
        <span>Local-First · MCP Auto-Sync</span>
      </button>

      <button onclick="DRApp.openIngestModal()" class="btn-primary flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[12px]">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
        <span data-i18n="btn_ingest">İçe Aktar / Damıt</span>
      </button>

      <div class="seg-group flex items-center text-[11px] font-medium">
        <button data-lang="tr" onclick="DRApp.setLanguage('tr')" class="lang-btn seg-item px-2 py-0.5">TR</button>
        <button data-lang="en" onclick="DRApp.setLanguage('en')" class="lang-btn seg-item px-2 py-0.5">EN</button>
        <button data-lang="de" onclick="DRApp.setLanguage('de')" class="lang-btn seg-item px-2 py-0.5">DE</button>
      </div>
    </div>
  </header>

  <!-- 3-PANE OBSIDIAN DESKTOP WORKSPACE -->
  <div class="flex h-[calc(100vh-3rem)] overflow-hidden">

    <!-- PANE 1: SLIM ACTIVITY RIBBON (48px — Monochrome SVG Icons) -->
    <nav aria-label="Workspace Navigation" class="w-12 border-r border-white/[0.075] bg-[#101012] flex flex-col items-center py-2.5 gap-1.5 shrink-0">
      <button data-view="brain" onclick="DRApp.switchView('brain')" title="Beyin & Sinaps Haritası" class="ribbon-btn active w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="2.5"/><circle cx="5" cy="7" r="2"/><circle cx="19" cy="7" r="2"/><circle cx="5" cy="17" r="2"/><circle cx="19" cy="17" r="2"/><path d="M6.8 8.2 10 10.6M17.2 8.2 14 10.6M6.8 15.8 10 13.4M17.2 15.8 14 13.4"/></svg>
      </button>

      <button data-view="flow" onclick="DRApp.switchView('flow')" title="Veri ➔ Sinaps Akışı" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="5" height="5" rx="1"/><rect x="16" y="5" width="5" height="5" rx="1"/><rect x="16" y="14" width="5" height="5" rx="1"/><path d="M8 7.5h8M12 7.5v9h4"/></svg>
      </button>

      <button data-view="vault" onclick="DRApp.switchView('vault')" title="Obsidian Notlar (.md)" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
      </button>

      <button data-view="mcp" onclick="DRApp.switchView('mcp')" title="MCP Otomatik Ajan Eşitleme (Claude, GPT, AGY, Gemini)" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 17H7A5 5 0 0 1 7 7h2M15 7h2a5 5 0 1 1 0 10h-2M8 12h8"/></svg>
      </button>

      <button data-view="dev" onclick="DRApp.switchView('dev')" title="Yazılım Projeleri & Prompt DNA (Claude Code · Codex · Antigravity)" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
      </button>

      <button data-view="deepseek" onclick="DRApp.switchView('deepseek')" title="DeepSeek Ara AI" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/></svg>
      </button>

      <button data-view="tokens" onclick="DRApp.switchView('tokens')" title="Token Maliyet & Doğruluk Raporu" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
      </button>

      <button data-view="verify" onclick="DRApp.switchView('verify')" title="Veri Doğrulama (SHA-256)" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
      </button>

      <button data-view="gemini" onclick="DRApp.switchView('gemini')" title="Gemini Görsel Stüdyo" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
      </button>

      <div class="mt-auto flex flex-col items-center gap-1.5 pt-2 border-t border-white/[0.06] w-8">
        <button data-view="contract" onclick="DRApp.switchView('contract')" title="Yerel Veri Sözleşmesi" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
          <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 15l2 2 4-4"/></svg>
        </button>
        <button data-view="cli" onclick="DRApp.switchView('cli')" title="Admin CLI Konsolu" class="ribbon-btn w-9 h-9 rounded-lg flex items-center justify-center">
          <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/></svg>
        </button>
      </div>
    </nav>

    <!-- PANE 2: OBSIDIAN VAULT EXPLORER SIDEBAR (248px) -->
    <aside class="w-60 border-r border-white/[0.075] bg-[#101012] flex flex-col shrink-0 overflow-hidden">
      <!-- Domains Section -->
      <div class="p-3 border-b border-white/[0.06]">
        <div class="flex items-center justify-between mb-2 px-1">
          <span class="text-[10.5px] uppercase tracking-wider font-medium text-zinc-500" data-i18n="domains_title">Hedef Alanlar</span>
          <span id="sidebarNoteCount" class="text-[10.5px] font-mono text-zinc-500 tabular-nums">0</span>
        </div>
        <div id="domainFilterList" class="space-y-0.5"></div>
      </div>

      <!-- Vault .md Files -->
      <div class="flex-1 flex flex-col min-h-0 p-3">
        <div class="flex items-center justify-between mb-2 px-1">
          <span class="text-[10.5px] uppercase tracking-wider font-medium text-zinc-500">Yerel Kasa (.md)</span>
          <button onclick="DRApp.createNewNote()" class="text-[11px] text-zinc-400 hover:text-white transition font-medium">+ Yeni</button>
        </div>
        <div id="vaultFileTree" class="flex-1 overflow-y-auto space-y-0.5 pr-0.5"></div>
      </div>

      <!-- Bottom: 2nd Brain Study Model & Master Context Telemetry -->
      <div class="p-3 border-t border-white/[0.06] bg-[#0D0D10] space-y-2.5">
        <div>
          <label class="block text-[10px] uppercase tracking-wider font-medium text-zinc-500 mb-1" data-i18n="study_model_title">Çalışma Modeli</label>
          <select id="studyModelSelect" onchange="DRApp.updateStudyModel(this.value)" class="w-full bg-[#151518] border border-white/[0.08] rounded-md px-2 py-1.5 text-[12px] text-zinc-200 outline-none focus:border-white/25">
            <option value="analytical" data-i18n="study_analytical">Akademik &amp; Analitik</option>
            <option value="cornell" data-i18n="study_cornell">Cornell Özetleme</option>
            <option value="visual" data-i18n="study_visual">Görsel &amp; Sinaptik</option>
            <option value="socratic" data-i18n="study_socratic">Sokratik Sorgulama</option>
            <option value="bullet" data-i18n="study_bullet">Hızlı Madde İşaretli</option>
          </select>
        </div>

        <div class="flex items-center justify-between text-[10.5px] font-mono text-zinc-500 tabular-nums">
          <span>_MASTER_CONTEXT</span>
          <span id="masterContextMini" class="text-zinc-300">0 KB</span>
        </div>
        <div class="flex items-center justify-between text-[10.5px] font-mono text-zinc-500">
          <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span><span>MCP Sync</span></span>
          <span id="sidebarSyncCounter" class="text-zinc-300 tabular-nums">0 olay</span>
        </div>
      </div>
    </aside>

    <!-- PANE 3: MAIN CONTENT STAGE -->
    <main class="flex-1 overflow-y-auto bg-[#0A0A0C] relative">

      <!-- VIEW: BRAIN & SYNAPSE MAP + DATA FLOW CANVAS -->
      <section id="view-brain" class="view-section h-full flex flex-col">
        <div class="min-h-11 py-1.5 px-4 border-b border-white/[0.075] bg-[#0D0D10] flex flex-wrap items-center justify-between gap-2 shrink-0">
          <div class="seg-group flex items-center text-[11.5px] font-medium">
            <button id="btnModeBrain" onclick="DRApp.setCanvasMode('brain')" class="canvas-mode-btn seg-item active px-2.5 py-1 whitespace-nowrap" data-i18n="mode_brain_cortex">Beyin Haritası</button>
            <button id="btnModeFlow" onclick="DRApp.setCanvasMode('flow')" class="canvas-mode-btn seg-item px-2.5 py-1 whitespace-nowrap" data-i18n="mode_data_flow">Veri Akışı</button>
            <button id="btnModeGraph" onclick="DRApp.setCanvasMode('graph')" class="canvas-mode-btn seg-item px-2.5 py-1 whitespace-nowrap" data-i18n="mode_force_graph">Sinaps Grafı</button>
          </div>
          <div class="flex items-center gap-1.5">
            <button onclick="DRApp.fireSynapsePulse()" class="btn-secondary px-2.5 py-1 rounded-md text-[11.5px] whitespace-nowrap" data-i18n="btn_fire_pulse">Akışı Tetikle</button>
            <button onclick="DRApp.toggleTour()" class="btn-secondary px-2.5 py-1 rounded-md text-[11.5px] whitespace-nowrap" data-i18n="btn_tour">Anlatım Modu</button>
          </div>
        </div>

        <div class="flex-1 relative min-h-[460px] overflow-hidden">
          <canvas id="brainCanvas" class="w-full h-full block"></canvas>

          <!-- Selected Node Inspector -->
          <div id="nodeInspector" class="hidden absolute top-4 right-4 w-72 dr-modal rounded-xl p-4 z-20">
            <div class="flex items-start justify-between gap-2 mb-3">
              <div>
                <span id="inspDomain" class="text-[10px] font-mono uppercase tracking-wider text-zinc-400"></span>
                <h3 id="inspTitle" class="text-[14px] font-semibold text-white mt-0.5 leading-snug"></h3>
              </div>
              <button onclick="document.getElementById('nodeInspector').classList.add('hidden')" class="text-zinc-500 hover:text-white text-xs">✕</button>
            </div>
            <div id="inspStats" class="grid grid-cols-2 gap-1.5 mb-3 text-[11px] font-mono tabular-nums"></div>
            <div id="inspTags" class="flex flex-wrap gap-1 mb-3"></div>
            <button id="inspOpenBtn" class="btn-primary w-full py-1.5 rounded-lg text-[12px]">Editörde Aç</button>
          </div>

          <!-- Guided Presentation Overlay -->
          <div id="presentationBar" class="hidden absolute bottom-5 left-1/2 -translate-x-1/2 w-[92%] max-w-xl dr-modal rounded-xl p-4 z-20">
            <div class="flex items-center justify-between gap-3 mb-1.5">
              <span id="tourStepBadge" class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">ANLATIM · 1 / 6</span>
              <button onclick="DRApp.toggleTour(false)" class="text-zinc-500 hover:text-white text-xs">Kapat</button>
            </div>
            <h4 id="tourTitle" class="text-[14px] font-semibold text-white mb-1"></h4>
            <p id="tourBody" class="text-[12.5px] text-zinc-400 leading-relaxed mb-3"></p>
            <div class="flex items-center justify-between">
              <button onclick="DRApp.stepTour(-1)" class="btn-secondary px-2.5 py-1 rounded-md text-[11.5px]">Önceki</button>
              <div id="tourDots" class="flex items-center gap-1.5"></div>
              <button onclick="DRApp.stepTour(1)" class="btn-primary px-3 py-1 rounded-md text-[11.5px]">Sonraki</button>
            </div>
          </div>
        </div>
      </section>

      <!-- VIEW: OBSIDIAN MARKDOWN VAULT EDITOR -->
      <section id="view-vault" class="view-section hidden h-full flex flex-col">
        <div class="h-11 px-4 border-b border-white/[0.075] bg-[#0D0D10] flex items-center justify-between gap-3 shrink-0">
          <div class="flex items-center gap-2.5 flex-1 min-w-0">
            <input id="editorTitle" type="text" placeholder="Başlıksız Not" class="bg-transparent text-[14px] font-semibold text-white outline-none flex-1 max-w-md placeholder-zinc-600 select-text" />
            <select id="editorDomain" class="bg-[#151518] border border-white/[0.08] rounded-md px-2 py-1 text-[11.5px] text-zinc-300 outline-none">
              <option value="ders-calisma">Ders Çalışma</option>
              <option value="makale-yazma">Makale Yazma</option>
              <option value="tez-yazma">Tez Yazma</option>
              <option value="ingilizce-calisma">İngilizce Çalışma</option>
              <option value="kisiler-gunluk-hayat">Kişiler &amp; Günlük Hayat</option>
              <option value="yazilim-projeleri">Yazılım Projeleri (Min. Token)</option>
            </select>
          </div>
          <div class="flex items-center gap-2">
            <span id="editorMetaPill" class="hidden sm:inline-block text-[11px] font-mono text-zinc-500 tabular-nums">0 KB · 0 tok</span>
            <button onclick="DRApp.saveActiveNote()" class="btn-primary px-3 py-1 rounded-md text-[12px]" data-i18n="btn_save">Kaydet</button>
            <button onclick="DRApp.deleteActiveNote()" class="btn-secondary px-2.5 py-1 rounded-md text-[12px] text-zinc-400 hover:text-rose-300" data-i18n="btn_delete">Sil</button>
          </div>
        </div>

        <div class="flex-1 grid grid-cols-1 lg:grid-cols-12 overflow-hidden">
          <div class="lg:col-span-5 border-r border-white/[0.075] flex flex-col bg-[#0A0A0C]">
            <div class="px-4 py-1.5 border-b border-white/[0.05] flex items-center justify-between text-[10.5px] font-mono text-zinc-500">
              <span>MARKDOWN (.md)</span>
              <span>[[WikiLink]] · #tag</span>
            </div>
            <textarea id="editorTextarea" spellcheck="false" class="flex-1 w-full bg-transparent p-4 text-[13px] font-mono text-zinc-200 leading-relaxed resize-none outline-none select-text"></textarea>
          </div>

          <div class="lg:col-span-5 border-r border-white/[0.075] flex flex-col bg-[#0D0D10] overflow-hidden">
            <div class="px-4 py-1.5 border-b border-white/[0.05] flex items-center justify-between text-[10.5px] font-mono text-zinc-500">
              <span>ÖNİZLEME</span>
              <span>SHA-256 Verified</span>
            </div>
            <div id="editorPreview" class="flex-1 p-5 overflow-y-auto md-preview select-text"></div>
          </div>

          <div class="lg:col-span-2 bg-[#101012] p-3.5 overflow-y-auto space-y-5">
            <div>
              <h4 class="text-[10px] uppercase tracking-wider font-medium text-zinc-500 mb-2">Giden Sinapslar</h4>
              <div id="outgoingLinksList" class="space-y-1 text-[12px]"></div>
            </div>
            <div class="pt-3 border-t border-white/[0.06]">
              <h4 class="text-[10px] uppercase tracking-wider font-medium text-zinc-500 mb-2">Geri Bağlantılar</h4>
              <div id="backlinksList" class="space-y-1 text-[12px]"></div>
            </div>
            <div class="pt-3 border-t border-white/[0.06] space-y-1.5">
              <h4 class="text-[10px] uppercase tracking-wider font-medium text-zinc-500 mb-2">Aksiyonlar</h4>
              <button onclick="DRApp.openIngestModal(true)" class="btn-secondary w-full py-1.5 px-2.5 rounded-md text-[11.5px] text-left">Üzerine Dosya Ekle</button>
              <button onclick="DRApp.runDeepSeekEditorAction('suggest_synapses')" class="btn-secondary w-full py-1.5 px-2.5 rounded-md text-[11.5px] text-left">DeepSeek Sinaps Öner</button>
              <button onclick="DRApp.runDeepSeekEditorAction('verify_ai')" class="btn-secondary w-full py-1.5 px-2.5 rounded-md text-[11.5px] text-left">DeepSeek Doğruluk Testi</button>
            </div>
            <div id="editorDeepSeekBox" class="hidden pt-3 border-t border-white/[0.06]">
              <div class="text-[10px] font-mono text-zinc-500 mb-1.5">DEEPSEEK ÇIKTISI</div>
              <div id="editorDeepSeekOutput" class="text-[11.5px] text-zinc-300 bg-[#0A0A0C] border border-white/[0.07] rounded-lg p-2.5 max-h-56 overflow-y-auto whitespace-pre-wrap select-text"></div>
            </div>
          </div>
        </div>
      </section>

      <!-- VIEW: ALWAYS-ON MCP AUTO-MEMORY & AGENT SYNC HUB -->
      <section id="view-mcp" class="view-section hidden p-6 max-w-6xl mx-auto space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/[0.075] pb-4">
          <div>
            <div class="text-[11px] font-mono uppercase tracking-wider text-zinc-500">MODEL CONTEXT PROTOCOL · 2025-03-26</div>
            <h2 class="text-[20px] font-semibold tracking-tight text-white mt-0.5">Otomatik Ajan Bellek Eşitleme (MCP)</h2>
            <p class="text-[13px] text-zinc-400 mt-1">Claude, ChatGPT, Antigravity veya Gemini'ye tek sefer kurun; sohbette paylaştığınız her bilgi otomatik damıtılıp yerel Obsidian kasanızda kullanıcıya özel saklansın.</p>
          </div>
          <div class="flex items-center gap-2">
            <button onclick="DRApp.simulateAgentAutoSync()" class="btn-secondary px-3 py-1.5 rounded-lg text-[12px]">Otomatik Eşitleme Testi (auto_sync_turn)</button>
            <button onclick="DRApp.testMcpLive()" class="btn-primary px-3.5 py-1.5 rounded-lg text-[12px]">MCP Sunucusunu Doğrula</button>
          </div>
        </div>

        <!-- Chrome Extension Quick Install Banner (Claude / ChatGPT / Gemini Auto-Sync) -->
        <div class="dr-surface rounded-xl p-4 flex flex-wrap items-center justify-between gap-4">
          <div class="space-y-1">
            <div class="flex items-center gap-2">
              <span class="text-[10.5px] font-mono uppercase tracking-wider px-2 py-0.5 rounded bg-white/[0.06] text-zinc-200">CHROME EXTENSION · MANIFEST V3</span>
              <span class="text-[11px] text-emerald-400 font-mono">Claude · ChatGPT · Gemini</span>
            </div>
            <div class="text-[13px] font-medium text-white">Tarayıcı Eklentisi ile Sıfır Tık Sohbet &amp; Dosya Senkronizasyonu</div>
            <div class="text-[12px] text-zinc-400">
              Chrome'da <code class="text-zinc-200">chrome://extensions</code> açın ➔ <strong>Geliştirici Modu</strong> ➔ <strong>Paketlenmemiş Öğe Yükle</strong> ➔ <code class="text-zinc-200"><?= htmlspecialchars(DEEPRECALL_ROOT . '/chrome-extension', ENT_QUOTES, 'UTF-8') ?></code> klasörünü seçin.
            </div>
          </div>
          <div class="text-[11px] font-mono text-zinc-500">Endpoint: /api/extension_sync.php</div>
        </div>

        <!-- Per-User Cognitive Profile Card (Adapts memory & answers per user!) -->
        <div class="dr-surface rounded-xl p-5 grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
          <div class="lg:col-span-3">
            <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Kullanıcı Profili (Yerel)</label>
            <input id="userProfileName" type="text" placeholder="Örn: Şeyma" class="w-full bg-[#0A0A0C] border border-white/[0.09] rounded-lg px-3 py-1.5 text-[12.5px] text-white outline-none focus:border-white/25 select-text" />
          </div>
          <div class="lg:col-span-6">
            <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Kişisel Bağlam &amp; Çalışma Tercihleri (_USER_PROFILE.md — Tüm Ajanlar Otomatik Okur)</label>
            <input id="userCognitiveNotes" type="text" placeholder="Örn: Kısa madde özetleri severim, yüksek lisans tezi ve C1 İngilizce çalışıyorum…" class="w-full bg-[#0A0A0C] border border-white/[0.09] rounded-lg px-3 py-1.5 text-[12.5px] text-white outline-none focus:border-white/25 select-text" />
          </div>
          <div class="lg:col-span-3 flex items-center gap-2">
            <button onclick="DRApp.saveUserCognitiveProfile()" class="btn-primary w-full py-1.5 rounded-lg text-[12px]">Profili Kaydet</button>
          </div>
        </div>

        <!-- Dynamic Endpoint Config -->
        <div class="dr-surface rounded-xl p-4 grid grid-cols-1 md:grid-cols-3 gap-3">
          <div>
            <label class="block text-[10px] uppercase tracking-wider text-zinc-500 mb-1">Hosting / Sunucu URL</label>
            <input id="mcpBaseUrlInput" type="text" value="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>" oninput="DRApp.renderMcpPlatformConfig()" class="w-full bg-[#0A0A0C] border border-white/[0.08] rounded-lg px-3 py-1.5 text-[12px] font-mono text-zinc-200 outline-none focus:border-white/25 select-text" />
          </div>
          <div>
            <label class="block text-[10px] uppercase tracking-wider text-zinc-500 mb-1">Yerel Klasör Yolu (STDIO)</label>
            <input id="mcpLocalRootInput" type="text" value="<?= htmlspecialchars(DEEPRECALL_ROOT, ENT_QUOTES, 'UTF-8') ?>" oninput="DRApp.renderMcpPlatformConfig()" class="w-full bg-[#0A0A0C] border border-white/[0.08] rounded-lg px-3 py-1.5 text-[12px] font-mono text-zinc-200 outline-none focus:border-white/25 select-text" />
          </div>
          <div>
            <label class="block text-[10px] uppercase tracking-wider text-zinc-500 mb-1">MCP Bearer Token (İsteğe Bağlı)</label>
            <input id="mcpTokenInput" type="text" placeholder="config.php -> DEEPRECALL_MCP_TOKEN" oninput="DRApp.renderMcpPlatformConfig()" class="w-full bg-[#0A0A0C] border border-white/[0.08] rounded-lg px-3 py-1.5 text-[12px] font-mono text-zinc-200 outline-none focus:border-white/25 select-text" />
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
          <!-- Left: 4-Platform Config & Auto-Memory Instructions -->
          <div class="lg:col-span-7 dr-surface rounded-xl p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="seg-group flex items-center text-[12px] font-medium">
                <button data-mcp-client="claude" onclick="DRApp.selectMcpClient('claude')" class="mcp-tab-btn seg-item active px-3 py-1">Claude</button>
                <button data-mcp-client="gpt" onclick="DRApp.selectMcpClient('gpt')" class="mcp-tab-btn seg-item px-3 py-1">ChatGPT / GPT</button>
                <button data-mcp-client="antigravity" onclick="DRApp.selectMcpClient('antigravity')" class="mcp-tab-btn seg-item px-3 py-1">Antigravity</button>
                <button data-mcp-client="gemini" onclick="DRApp.selectMcpClient('gemini')" class="mcp-tab-btn seg-item px-3 py-1">Gemini</button>
              </div>
              <button onclick="DRApp.copyMcpConfig()" class="btn-secondary px-2.5 py-1 rounded-md text-[11.5px]">Yapılandırmayı Kopyala</button>
            </div>

            <div id="mcpClientGuide" class="text-[12.5px] text-zinc-400 leading-relaxed"></div>

            <div>
              <div class="flex items-center justify-between text-[10.5px] font-mono text-zinc-500 mb-1.5">
                <span id="mcpConfigLabel">CONFIG</span>
                <span>7 Tools · Auto-Sync Ready</span>
              </div>
              <pre id="mcpConfigCode" class="bg-[#0A0A0C] border border-white/[0.075] rounded-lg p-3.5 text-[11.5px] font-mono text-zinc-200 overflow-x-auto max-h-56 select-text"></pre>
            </div>

            <div id="mcpAutoRuleBox">
              <div class="flex items-center justify-between text-[10.5px] font-mono text-zinc-500 mb-1.5">
                <span id="mcpRuleLabel">OTOMATİK BELLEK KURALI (HER SOHBETTE OTOMATİK EŞİTLEME)</span>
                <button onclick="DRApp.copyAutoRule()" class="text-zinc-300 hover:text-white">Kopyala</button>
              </div>
              <pre id="mcpAutoRuleCode" class="bg-[#0A0A0C] border border-white/[0.075] rounded-lg p-3 text-[11px] font-mono text-zinc-300 overflow-x-auto whitespace-pre-wrap select-text"></pre>
            </div>

            <div id="mcpCliSnippetBox" class="hidden">
              <div class="text-[10.5px] font-mono text-zinc-500 mb-1">TERMİNAL KOMUTU</div>
              <pre id="mcpCliSnippet" class="bg-[#0A0A0C] border border-white/[0.075] rounded-lg p-3 text-[11px] font-mono text-zinc-200 overflow-x-auto select-text"></pre>
            </div>
          </div>

          <!-- Right: Live Agent Sync Feed + Protocol Output -->
          <div class="lg:col-span-5 flex flex-col gap-5">
            <div class="dr-surface rounded-xl p-5 flex-1 flex flex-col">
              <div class="flex items-center justify-between mb-3">
                <h3 class="text-[13px] font-semibold text-white">Canlı Ajan Eşitleme Akışı</h3>
                <span class="flex items-center gap-1.5 text-[10.5px] font-mono text-emerald-400"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>DINLIYOR</span>
              </div>
              <div id="liveSyncFeedList" class="space-y-2 flex-1 max-h-60 overflow-y-auto pr-1 text-[12px]"></div>
            </div>

            <div class="dr-surface rounded-xl p-5">
              <div class="text-[11px] font-mono text-zinc-500 mb-2">CANLI JSON-RPC 2.0 ÇIKTISI</div>
              <pre id="mcpLiveOutput" class="bg-[#0A0A0C] border border-white/[0.075] rounded-lg p-3 text-[11px] font-mono text-zinc-300 h-44 overflow-auto select-text">// Doğrulamak için "MCP Sunucusunu Doğrula" butonuna tıklayın.</pre>
            </div>
          </div>
        </div>
      </section>

      <!-- VIEW: DEDICATED SOFTWARE PROJECTS & DEEPSEEK PROMPT DNA (CLAUDE CODE · CODEX · ANTIGRAVITY) -->
      <section id="view-dev" class="view-section hidden p-6 max-w-6xl mx-auto space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/[0.075] pb-4">
          <div>
            <div class="text-[11px] font-mono uppercase tracking-wider text-zinc-500">ULTRA-MINIMAL DEV MEMORY · TOKEN-FIRST · PROMPT DNA</div>
            <h2 class="text-[20px] font-semibold tracking-tight text-white mt-0.5">Yazılım Projeleri &amp; Kullanıcı Prompt DNA</h2>
            <p class="text-[13px] text-zinc-400 mt-1">Claude Code, Codex ve Antigravity projeleri için ayrı izole alan: ham kaynak kodu asla depolanmaz; yalnızca istekler, yapılan işlemler, dosya adları ve hatalar minimum token (~1–2 KB) boyutunda tutulur.</p>
          </div>
          <div class="flex items-center gap-2">
            <button onclick="DRApp.runSampleDevSync()" class="btn-secondary px-3 py-1.5 rounded-lg text-[12px]">Test: Kodlama Oturumu Aktar</button>
            <button onclick="DRApp.refreshPromptDna(true)" class="btn-primary px-3.5 py-1.5 rounded-lg text-[12px]">DeepSeek ile Prompt DNA Ölç</button>
          </div>
        </div>

        <!-- Top Grid: DeepSeek Prompt DNA Profiler + Isolated Software Projects Ledger -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
          <!-- Left (7 cols): Prompt DNA & Behavioral Measurement -->
          <div class="lg:col-span-7 dr-surface rounded-xl p-5 space-y-4">
            <div class="flex items-center justify-between border-b border-white/[0.06] pb-3">
              <div>
                <div class="text-[10.5px] font-mono uppercase tracking-wider text-zinc-500">DEEPSEEK PROMPT DNA ANALİZİ</div>
                <h3 id="dnaArchetype" class="text-[15px] font-semibold text-white mt-0.5">Henüz prompt verisi ölçülmedi</h3>
              </div>
              <span id="dnaPromptCount" class="text-[11px] font-mono text-zinc-400 px-2 py-0.5 rounded bg-white/[0.05] tabular-nums">0 prompt</span>
            </div>

            <div id="dnaSummaryBox" class="text-[12.5px] text-zinc-400 leading-relaxed">
              Kullanıcı girdilerinden nicel metrikler (kelime yoğunluğu, teknik terim oranı, tasarım/maliyet hassasiyeti, iterasyon hızı) hesaplanıp DeepSeek ile analiz edilir ve <code>_USER_PROFILE.md</code> içine yazılarak tüm kodlama ajanlarına otomatik aktarılır.
            </div>

            <!-- 5 Precision Behavioral Metric Bars -->
            <div id="dnaMetricBars" class="space-y-2.5 tabular-nums"></div>

            <!-- Auto-Playbook for Coding Agents -->
            <div class="pt-3 border-t border-white/[0.06]">
              <div class="text-[10.5px] font-mono uppercase tracking-wider text-zinc-500 mb-2">AJANLAR İÇİN OTOMATİK ÇALIŞMA KURALLARI (_USER_PROFILE.md)</div>
              <ul id="dnaPlaybookList" class="space-y-1.5 text-[12px] text-zinc-300"></ul>
            </div>

            <!-- Quick Custom Prompt Measurement Box -->
            <form onsubmit="event.preventDefault(); DRApp.analyzeCustomPromptDna();" class="flex items-center gap-2 pt-3 border-t border-white/[0.06]">
              <input id="dnaCustomPromptInput" type="text" placeholder="Örnek bir promptunu girerek anında nicel + DeepSeek analizi ekle…" class="flex-1 bg-[#0A0A0C] border border-white/[0.09] focus:border-white/25 rounded-lg px-3 py-1.5 text-[12px] text-white outline-none select-text" />
              <button type="submit" class="btn-secondary px-3 py-1.5 rounded-lg text-[11.5px] whitespace-nowrap">Analize Ekle</button>
            </form>
          </div>

          <!-- Right (5 cols): Isolated Ultra-Minimal Software Projects Ledger -->
          <div class="lg:col-span-5 dr-surface rounded-xl p-5 flex flex-col justify-between space-y-4">
            <div>
              <div class="flex items-center justify-between border-b border-white/[0.06] pb-3 mb-3">
                <div>
                  <div class="text-[10.5px] font-mono uppercase tracking-wider text-zinc-500">İZOLASYONLU ALAN: YAZILIM PROJELERİ</div>
                  <h3 class="text-[14px] font-semibold text-white mt-0.5">Minimum Token Proje Günlükleri</h3>
                </div>
                <span class="text-[10.5px] font-mono text-teal-400">MAX ~2.8 KB</span>
              </div>
              <div id="devProjectsList" class="space-y-2.5 max-h-[340px] overflow-y-auto pr-1"></div>
            </div>

            <div class="p-3 rounded-lg bg-[#0A0A0C] border border-white/[0.06] text-[11.5px] text-zinc-400">
              <strong class="text-zinc-200">Otomatik Sıkıştırma Politikası:</strong> Her proje günlüğü <code>2.8 KB</code> (~700 token) sınırını aştığında DeepSeek eski satırları otomatik sıkıştırır; ham kaynak kodu asla depolanmaz.
            </div>
          </div>
        </div>

        <!-- 3-Agent Coding Auto-Sync Setup (Claude Code · OpenAI Codex · Antigravity) -->
        <div class="dr-surface rounded-xl p-5 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <div class="text-[10.5px] font-mono uppercase tracking-wider text-zinc-500">OTOMATİK KODLAMA AJANI KURULUMU</div>
              <h3 class="text-[14px] font-semibold text-white mt-0.5">Claude Code · OpenAI Codex · Antigravity</h3>
            </div>
            <div class="flex items-center gap-2">
              <div class="seg-group flex items-center text-[11.5px] font-medium">
                <button data-dev-agent="claude-code" onclick="DRApp.selectDevAgent('claude-code')" class="dev-agent-btn seg-item active px-3 py-1">Claude Code</button>
                <button data-dev-agent="codex" onclick="DRApp.selectDevAgent('codex')" class="dev-agent-btn seg-item px-3 py-1">OpenAI Codex</button>
                <button data-dev-agent="antigravity" onclick="DRApp.selectDevAgent('antigravity')" class="dev-agent-btn seg-item px-3 py-1">Antigravity</button>
              </div>
              <button onclick="DRApp.copyDevAgentConfig()" class="btn-secondary px-2.5 py-1 rounded-md text-[11.5px]">Kopyala</button>
            </div>
          </div>
          <div id="devAgentGuide" class="text-[12.5px] text-zinc-400"></div>
          <pre id="devAgentConfigCode" class="bg-[#0A0A0C] border border-white/[0.075] rounded-lg p-3.5 text-[11.5px] font-mono text-zinc-200 overflow-x-auto select-text"></pre>
        </div>
      </section>

      <!-- VIEW: DEEPSEEK MIDDLEWARE AI COPILOT -->
      <section id="view-deepseek" class="view-section hidden p-6 max-w-5xl mx-auto space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-white/[0.075] pb-4">
          <div>
            <div class="text-[11px] font-mono uppercase tracking-wider text-zinc-500">MIDDLEWARE AI ENGINE</div>
            <h2 class="text-[20px] font-semibold tracking-tight text-white mt-0.5">DeepSeek Ara Yapay Zeka</h2>
            <p class="text-[13px] text-zinc-400 mt-1">Tüm kasanızı yalnızca tek dosya _MASTER_CONTEXT.md üzerinden okuyarak düşük token maliyetiyle yanıtlar ve yeni notları damıtır.</p>
          </div>
          <div class="flex items-center gap-2">
            <span id="deepseekStatusPill" class="text-[11px] font-mono text-zinc-400 px-2.5 py-1 rounded-md bg-[#151518] border border-white/[0.08]">deepseek-chat</span>
            <button onclick="DRApp.pingDeepSeek()" class="btn-secondary px-3 py-1.5 rounded-lg text-[12px]">Bağlantıyı Test Et</button>
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
          <div class="lg:col-span-8 dr-surface rounded-xl p-5 flex flex-col justify-between min-h-[460px]">
            <div class="flex items-center justify-between pb-3 border-b border-white/[0.06]">
              <span class="text-[12.5px] font-medium text-zinc-200">İkinci Beyin Sohbeti</span>
              <span id="deepseekUsagePill" class="text-[11px] font-mono text-zinc-500 tabular-nums">0 token</span>
            </div>
            <div id="deepseekChatLog" class="flex-1 py-4 space-y-3 overflow-y-auto max-h-[340px] select-text">
              <div class="text-[12.5px] text-zinc-400">Kasanızdaki notlar hakkında soru sorabilir veya sentez talep edebilirsiniz. DeepSeek yanıt verirken ilgili [[WikiLink]] sinapslarına atıf yapar.</div>
            </div>
            <form onsubmit="event.preventDefault(); DRApp.askDeepSeek();" class="flex items-center gap-2 pt-3 border-t border-white/[0.06]">
              <input id="deepseekPromptInput" type="text" placeholder="Kasanız üzerinden bir soru sorun…" class="flex-1 bg-[#0A0A0C] border border-white/[0.09] focus:border-white/25 rounded-lg px-3.5 py-2 text-[13px] text-white outline-none select-text" />
              <button id="btnDeepSeekAsk" type="submit" class="btn-primary px-4 py-2 rounded-lg text-[12.5px]">Gönder</button>
            </form>
          </div>

          <div class="lg:col-span-4 space-y-4">
            <div class="dr-surface rounded-xl p-4 space-y-2.5">
              <div class="text-[10.5px] font-mono uppercase tracking-wider text-zinc-500">ARA KATMAN GÖREVLERİ</div>
              <ul class="text-[12px] text-zinc-400 space-y-2">
                <li>• PDF/DOCX yüklemede otomatik ~1 KB .md damıtma</li>
                <li>• MCP üzerinden gelen sohbetleri otomatik özetleme</li>
                <li>• Çalışma modeline göre kişiselleştirilmiş yapı</li>
                <li>• Otomatik [[WikiLink]] sinaps keşfi</li>
              </ul>
            </div>
            <div class="dr-surface rounded-xl p-4 space-y-3">
              <div class="text-[12.5px] font-medium text-white">Son Yanıtı Kasaya Kaydet</div>
              <select id="deepseekSaveDomain" class="w-full bg-[#0A0A0C] border border-white/[0.08] rounded-lg px-3 py-1.5 text-[12px] text-zinc-200 outline-none">
                <option value="ders-calisma">Ders Çalışma</option>
                <option value="makale-yazma">Makale Yazma</option>
                <option value="tez-yazma">Tez Yazma</option>
                <option value="ingilizce-calisma">İngilizce Çalışma</option>
                <option value="kisiler-gunluk-hayat">Kişiler &amp; Günlük Hayat</option>
              </select>
              <button onclick="DRApp.saveLastDeepSeekAsNote()" class="btn-secondary w-full py-1.5 rounded-lg text-[12px]">.md Not Olarak Kaydet</button>
            </div>
          </div>
        </div>
      </section>

      <!-- VIEW: TOKEN COST & COMPRESSION TELEMETRY -->
      <section id="view-tokens" class="view-section hidden p-6 max-w-6xl mx-auto space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/[0.075] pb-4">
          <div>
            <div class="text-[11px] font-mono uppercase tracking-wider text-zinc-500">COST &amp; CONTEXT EFFICIENCY</div>
            <h2 class="text-[20px] font-semibold tracking-tight text-white mt-0.5" data-i18n="token_title">Token Maliyet &amp; Sıkıştırma Raporu</h2>
            <p class="text-[13px] text-zinc-400 mt-1" data-i18n="token_subtitle">Ham dosyalar yerine tek bir .md indeksinden okuma ile bağlam sınırına takılmadan maliyet kontrolü.</p>
          </div>
          <a href="api/tokens.php?format=csv" class="btn-secondary px-3.5 py-1.5 rounded-lg text-[12px]" data-i18n="btn_export_csv">CSV İndir</a>
        </div>

        <div id="tokenKpiGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 tabular-nums"></div>

        <div class="dr-surface rounded-xl p-5 space-y-4">
          <h3 class="text-[13.5px] font-semibold text-white">Bağlam Penceresi Kullanımı (400K Limit Kıyaslaması)</h3>
          <div id="tokenBarChart" class="space-y-4"></div>
        </div>

        <div class="dr-surface rounded-xl overflow-hidden">
          <div class="px-5 py-3 border-b border-white/[0.07] flex items-center justify-between">
            <h3 class="text-[13px] font-semibold text-white">Not Bazlı Token Defteri</h3>
            <span class="text-[11px] font-mono text-zinc-500">$5 / 1M Input Token Referansı</span>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-[12px] tabular-nums">
              <thead class="bg-[#0D0D10] text-zinc-500 font-mono text-[10.5px] uppercase">
                <tr>
                  <th class="px-4 py-2.5 font-medium">Not</th>
                  <th class="px-4 py-2.5 font-medium">Alan</th>
                  <th class="px-4 py-2.5 font-medium">Ham</th>
                  <th class="px-4 py-2.5 font-medium">.md</th>
                  <th class="px-4 py-2.5 font-medium">Ham Token</th>
                  <th class="px-4 py-2.5 font-medium">.md Token</th>
                  <th class="px-4 py-2.5 font-medium">Tasarruf</th>
                </tr>
              </thead>
              <tbody id="tokenTableBody" class="divide-y divide-white/[0.05]"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- VIEW: DATA ACCURACY & INTEGRITY VERIFICATION -->
      <section id="view-verify" class="view-section hidden p-6 max-w-6xl mx-auto space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/[0.075] pb-4">
          <div>
            <div class="text-[11px] font-mono uppercase tracking-wider text-zinc-500">INTEGRITY &amp; ACCURACY AUDIT</div>
            <h2 class="text-[20px] font-semibold tracking-tight text-white mt-0.5" data-i18n="verify_title">Veri Doğruluğu &amp; Bütünlük Merkezi</h2>
            <p class="text-[13px] text-zinc-400 mt-1" data-i18n="verify_subtitle">Her .md düğümü SHA-256 özeti, [[WikiLink]] tutarlılığı ve kaynak referansı açısından denetlenir.</p>
          </div>
          <div class="flex items-center gap-2">
            <button onclick="DRApp.loadVerification(false)" class="btn-secondary px-3 py-1.5 rounded-lg text-[12px]" data-i18n="btn_verify_now">Denetle</button>
            <button onclick="DRApp.loadVerification(true)" class="btn-primary px-3.5 py-1.5 rounded-lg text-[12px]" data-i18n="btn_reseal">SHA-256 Mühürle</button>
          </div>
        </div>
        <div id="verifySummaryCards" class="grid grid-cols-1 sm:grid-cols-3 gap-4 tabular-nums"></div>
        <div id="verifyNotesList" class="space-y-2.5"></div>
      </section>

      <!-- VIEW: GEMINI VISUAL STUDIO -->
      <section id="view-gemini" class="view-section hidden p-6 max-w-6xl mx-auto space-y-6">
        <div class="border-b border-white/[0.075] pb-4">
          <div class="text-[11px] font-mono uppercase tracking-wider text-zinc-500">VISUAL KNOWLEDGE SYNTHESIS</div>
          <h2 class="text-[20px] font-semibold tracking-tight text-white mt-0.5" data-i18n="gemini_title">Gemini Görsel Stüdyosu</h2>
          <p class="text-[13px] text-zinc-400 mt-1" data-i18n="gemini_subtitle">Ders diyagramları, tez görselleri ve sinaps illüstrasyonları üretip doğrudan yerel .md notlarınıza ekleyin.</p>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
          <div class="lg:col-span-5 dr-surface rounded-xl p-5 space-y-4">
            <div>
              <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1.5">Görsel Açıklaması</label>
              <textarea id="geminiPrompt" rows="3" placeholder="Üretmek istediğiniz diyagramı veya kavram görselini tanımlayın…" class="w-full bg-[#0A0A0C] border border-white/[0.09] focus:border-white/25 rounded-lg p-3 text-[13px] text-white outline-none select-text"></textarea>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Stil</label>
                <select id="geminiStyle" class="w-full bg-[#0A0A0C] border border-white/[0.08] rounded-lg px-3 py-1.5 text-[12px] text-zinc-200 outline-none">
                  <option value="neural-diagram">Sinaps Diyagramı</option>
                  <option value="thesis-figure">Akademik Şekil</option>
                  <option value="english-flashcard">İngilizce Hafıza Kartı</option>
                  <option value="synapse-art">Konsept Görseli</option>
                </select>
              </div>
              <div>
                <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Alan</label>
                <select id="geminiDomain" class="w-full bg-[#0A0A0C] border border-white/[0.08] rounded-lg px-3 py-1.5 text-[12px] text-zinc-200 outline-none">
                  <option value="ders-calisma">Ders Çalışma</option>
                  <option value="makale-yazma">Makale Yazma</option>
                  <option value="tez-yazma">Tez Yazma</option>
                  <option value="ingilizce-calisma">İngilizce Çalışma</option>
                  <option value="kisiler-gunluk-hayat">Kişiler &amp; Günlük Hayat</option>
                </select>
              </div>
            </div>
            <div>
              <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Gemini API Anahtarı (İsteğe Bağlı)</label>
              <input id="geminiApiKey" type="password" placeholder="AIzaSy… (Boş bırakılırsa yerel SVG motoru)" class="w-full bg-[#0A0A0C] border border-white/[0.08] rounded-lg px-3 py-1.5 text-[12px] text-zinc-200 outline-none select-text" />
            </div>
            <button id="btnGeminiGen" onclick="DRApp.generateGeminiVisual()" class="btn-primary w-full py-2 rounded-lg text-[12.5px]" data-i18n="gemini_generate">Görsel Üret</button>
            <div id="geminiStatusMsg" class="text-[11.5px] text-zinc-500"></div>
          </div>

          <div class="lg:col-span-7 dr-surface rounded-xl p-5 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between">
              <span class="text-[12.5px] font-medium text-white">Önizleme &amp; Varlıklar</span>
              <button id="btnInsertGemini" onclick="DRApp.insertLastGeminiIntoNote()" class="hidden btn-secondary px-3 py-1 rounded-md text-[11.5px]" data-i18n="gemini_insert">Aktif Nota Ekle</button>
            </div>
            <div id="geminiPreviewBox" class="rounded-lg overflow-hidden border border-white/[0.075] bg-[#0A0A0C] min-h-[240px] flex items-center justify-center">
              <img src="assets/img/brain-neural.jpg" alt="DeepRecall Visual" class="w-full h-64 object-cover opacity-90" />
            </div>
            <div id="geminiGalleryGrid" class="grid grid-cols-3 sm:grid-cols-4 gap-2.5"></div>
          </div>
        </div>
      </section>

      <!-- VIEW: LOCAL-FIRST DATA SOVEREIGNTY CONTRACT -->
      <section id="view-contract" class="view-section hidden p-6 max-w-4xl mx-auto space-y-6">
        <div class="dr-surface rounded-xl p-6 space-y-5">
          <div class="flex items-start justify-between gap-4 border-b border-white/[0.07] pb-4">
            <div>
              <div class="text-[10.5px] font-mono uppercase tracking-wider text-emerald-400" data-i18n="contract_badge">SIFIR HARİCİ VERİ AKTARIMI GARANTİSİ</div>
              <h2 class="text-[19px] font-semibold text-white mt-1" data-i18n="contract_title">DeepRecall Kullanıcı Sözleşmesi &amp; Yerel Veri Egemenliği</h2>
            </div>
            <img src="assets/img/logo.jpg" alt="DR" class="w-10 h-10 rounded-lg ring-1 ring-white/15" />
          </div>
          <div id="contractClausesBox" class="space-y-3 text-[13px] text-zinc-300 leading-relaxed bg-[#0A0A0C] border border-white/[0.07] rounded-lg p-5"></div>
          <div id="contractStatusBanner" class="p-3.5 rounded-lg bg-[#0D0D10] border border-white/[0.07] text-[12.5px] text-zinc-300"></div>
          <div class="flex flex-wrap items-center gap-3 pt-1">
            <input id="contractSignerName" type="text" placeholder="Adınız Soyadınız (Yerel İmza)" class="flex-1 min-w-[200px] bg-[#0A0A0C] border border-white/[0.09] rounded-lg px-3.5 py-2 text-[13px] text-white outline-none focus:border-white/25 select-text" />
            <button onclick="DRApp.signContract()" class="btn-primary px-4 py-2 rounded-lg text-[12.5px]" data-i18n="contract_accept_btn">Yerel Olarak Onayla</button>
          </div>
        </div>
      </section>

      <!-- VIEW: ADMIN-ONLY CLI -->
      <section id="view-cli" class="view-section hidden p-6 max-w-5xl mx-auto space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-white/[0.075] pb-4">
          <div>
            <div class="text-[11px] font-mono uppercase tracking-wider text-zinc-500">SYSTEM ADMINISTRATION</div>
            <h2 class="text-[20px] font-semibold tracking-tight text-white mt-0.5" data-i18n="cli_title">Admin CLI Konsolu</h2>
            <p class="text-[13px] text-zinc-400 mt-1" data-i18n="cli_subtitle">SSH (php cli/deeprecall-admin.php) veya bu yetkili konsol üzerinden sistem denetimi yapın.</p>
          </div>
          <input id="adminCliKey" type="password" autocomplete="off" placeholder="Admin CLI Key (.env)" class="bg-[#151518] border border-white/[0.1] rounded-lg px-3 py-1.5 text-[12px] font-mono text-zinc-200 outline-none w-52 select-text" />
        </div>

        <div class="flex flex-wrap gap-1.5">
          <button onclick="DRApp.runCliCmd('help')" class="btn-secondary px-2.5 py-1 rounded-md text-[11px] font-mono">help</button>
          <button onclick="DRApp.runCliCmd('status')" class="btn-secondary px-2.5 py-1 rounded-md text-[11px] font-mono">status</button>
          <button onclick="DRApp.runCliCmd('stats')" class="btn-secondary px-2.5 py-1 rounded-md text-[11px] font-mono">stats</button>
          <button onclick="DRApp.runCliCmd('token-report')" class="btn-secondary px-2.5 py-1 rounded-md text-[11px] font-mono">token-report</button>
          <button onclick="DRApp.runCliCmd('verify-all')" class="btn-secondary px-2.5 py-1 rounded-md text-[11px] font-mono">verify-all</button>
          <button onclick="DRApp.runCliCmd('synapse-audit')" class="btn-secondary px-2.5 py-1 rounded-md text-[11px] font-mono">synapse-audit</button>
          <button onclick="DRApp.runCliCmd('mcp-ping')" class="btn-secondary px-2.5 py-1 rounded-md text-[11px] font-mono">mcp-ping</button>
          <button onclick="DRApp.runCliCmd('logs')" class="btn-secondary px-2.5 py-1 rounded-md text-[11px] font-mono">logs</button>
        </div>

        <div class="cli-screen rounded-xl border border-white/[0.08] overflow-hidden flex flex-col h-[420px]">
          <div class="px-4 py-2 bg-[#121215] border-b border-white/[0.07] flex items-center justify-between text-[11px] text-zinc-500 font-mono">
            <span>deeprecall-admin.php</span>
            <span>AUTH REQUIRED</span>
          </div>
          <div id="cliOutput" class="flex-1 p-4 overflow-y-auto text-[12px] text-zinc-300 select-text whitespace-pre-wrap">DeepRecall Admin CLI v<?= DEEPRECALL_VERSION ?> hazır. Komut listesi için 'help' yazın.</div>
          <form onsubmit="event.preventDefault(); DRApp.submitCliForm();" class="border-t border-white/[0.07] px-4 py-2 flex items-center gap-2 bg-[#0A0A0C]">
            <span class="text-zinc-500 font-mono text-[12px]">$</span>
            <input id="cliInput" type="text" autocomplete="off" placeholder="Komut girin…" class="flex-1 bg-transparent text-[12.5px] font-mono text-white outline-none select-text" />
            <button type="submit" class="btn-primary px-3 py-1 rounded-md text-[11.5px]">Çalıştır</button>
          </form>
        </div>
      </section>

    </main>
  </div>

  <!-- MODAL: CUMULATIVE DOCUMENT / NOTE INGESTION -->
  <div id="ingestModal" class="hidden fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="dr-modal rounded-xl max-w-lg w-full p-6 space-y-4">
      <div class="flex items-start justify-between gap-3">
        <div>
          <h3 class="text-[15px] font-semibold text-white" data-i18n="ingest_title">Kümülatif Dosya &amp; Bilgi Damıtma</h3>
          <p class="text-[12px] text-zinc-400 mt-1" data-i18n="ingest_desc">PDF, DOCX veya metin yükleyin. DeepSeek Ara AI ~1 KB .md formatına damıtıp eski notları silmeden üzerine ekler.</p>
        </div>
        <button onclick="DRApp.closeIngestModal()" class="text-zinc-500 hover:text-white text-sm">✕</button>
      </div>

      <form id="ingestForm" onsubmit="event.preventDefault(); DRApp.submitIngest();" class="space-y-3.5">
        <div>
          <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1" data-i18n="ingest_target">Hedef Not</label>
          <select id="ingestTargetNote" class="w-full bg-[#0A0A0C] border border-white/[0.09] rounded-lg px-3 py-2 text-[12.5px] text-zinc-100 outline-none"></select>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Hedef Alan</label>
            <select id="ingestDomain" class="w-full bg-[#0A0A0C] border border-white/[0.09] rounded-lg px-3 py-2 text-[12.5px] text-zinc-100 outline-none">
              <option value="ders-calisma">Ders Çalışma</option>
              <option value="makale-yazma">Makale Yazma</option>
              <option value="tez-yazma">Tez Yazma</option>
              <option value="ingilizce-calisma">İngilizce Çalışma</option>
              <option value="kisiler-gunluk-hayat">Kişiler &amp; Günlük Hayat</option>
              <option value="yazilim-projeleri">Yazılım Projeleri (Min. Token)</option>
            </select>
          </div>
          <div>
            <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Başlık</label>
            <input id="ingestTitle" type="text" placeholder="Örn: Örgütlerde Bireysel Farklılıklar" class="w-full bg-[#0A0A0C] border border-white/[0.09] rounded-lg px-3 py-2 text-[12.5px] text-white outline-none select-text" />
          </div>
        </div>

        <div>
          <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Dosya (PDF, DOCX, TXT, MD — %100 Eksiksiz Tam Metin + Özet)</label>
          <input id="ingestFile" type="file" onchange="DRApp.onIngestFileSelected(this)" class="w-full text-[12px] text-zinc-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-white/10 file:bg-[#1A1A1E] file:text-zinc-200 hover:file:bg-[#242429] bg-[#0A0A0C] border border-white/[0.08] rounded-lg p-1.5" />
        </div>

        <div>
          <label class="block text-[10.5px] uppercase tracking-wider text-zinc-500 mb-1">Ek Not / Ham Metin (İsteğe Bağlı)</label>
          <textarea id="ingestRawText" rows="3" placeholder="Dosya seçtiyseniz boş bırakabilirsiniz veya ek notlarınızı yazabilirsiniz…" class="w-full bg-[#0A0A0C] border border-white/[0.09] rounded-lg p-3 text-[12.5px] text-white outline-none select-text"></textarea>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2">
          <button type="button" onclick="DRApp.closeIngestModal()" class="btn-secondary px-3.5 py-1.5 rounded-lg text-[12px]">Vazgeç</button>
          <button type="submit" class="btn-primary px-4 py-1.5 rounded-lg text-[12px]" data-i18n="ingest_submit">Damıt &amp; Kaydet</button>
        </div>
      </form>
    </div>
  </div>

  <!-- PWA UPDATE BANNER -->
  <div id="pwaUpdateBanner" class="hidden fixed bottom-5 left-5 z-50 dr-modal px-3.5 py-2.5 rounded-xl flex items-center gap-3 text-[12px] text-zinc-200">
    <span class="w-2 h-2 rounded-full bg-[#7C5CFC]"></span>
    <span data-i18n="pwa_update_ready">Yeni sürüm hazır</span>
    <button type="button" onclick="DRApp.applyPwaUpdate()" class="btn-primary px-2.5 py-1 rounded-md text-[11px]" data-i18n="pwa_reload">Yenile</button>
  </div>

  <!-- MINIMALIST TOAST -->
  <div id="toast" class="hidden fixed bottom-5 right-5 z-50 dr-modal px-4 py-2.5 rounded-lg text-[12.5px] text-zinc-100"></div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
  <script src="assets/js/i18n.js"></script>
  <script src="assets/js/editor.js"></script>
  <script src="assets/js/brain-map.js"></script>
  <script src="assets/js/app.js"></script>
</body>
</html>
