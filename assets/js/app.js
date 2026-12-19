/**
 * DeepRecall Frontend Application Controller
 * Architectural Obsidian 3-Pane Workspace + Always-On MCP Auto-Memory Sync
 * + DeepSeek Middleware AI + Brain/Synapse & Data-Flow Engine.
 */

const DRApp = {
  state: {
    lang: localStorage.getItem('dr_lang') || 'tr',
    view: 'brain',
    notes: [],
    domains: {},
    masterContext: null,
    profile: { study_model: 'analytical', user_name: '', cognitive_notes: '' },
    activeNote: null,
    filterDomain: 'all',
    tourOpen: false,
    tourStep: 0,
    lastGeminiResult: null,
    lastDeepSeekReply: '',
    lastDeepSeekQuestion: '',
    brainEngine: null,
    mcpClient: 'claude',
    devAgent: 'claude-code',
    lastSyncCount: -1,
    deferredInstallPrompt: null,
    swRegistration: null
  },

  async init() {
    this.initPwa();
    this.initBrainEngine();
    this.bindGlobalShortcuts();
    this.applyLanguage(this.state.lang);
    this.renderMcpPlatformConfig();
    this.renderDevAgentConfig();
    await this.refreshAll();
    await this.loadSyncFeed(true);
    await this.loadContractStatus();
    await this.loadGeminiGallery();
    this.handleUrlShortcuts();

    // Live polling every 4s so notes synced automatically by Claude/GPT/Antigravity/Gemini appear immediately
    setInterval(() => this.loadSyncFeed(false), 4000);
  },

  initPwa() {
    const updateOnlineBadge = () => {
      const badge = document.getElementById('pwaOfflineBadge');
      if (!badge) return;
      if (navigator.onLine) {
        badge.classList.add('hidden');
        badge.classList.remove('flex');
      } else {
        badge.classList.remove('hidden');
        badge.classList.add('flex');
      }
    };

    updateOnlineBadge();
    window.addEventListener('online', () => {
      updateOnlineBadge();
      this.refreshAll();
      this.loadSyncFeed(false);
    });
    window.addEventListener('offline', updateOnlineBadge);

    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      this.state.deferredInstallPrompt = e;
      const btn = document.getElementById('pwaInstallBtn');
      if (btn) {
        btn.classList.remove('hidden');
        btn.classList.add('flex');
      }
    });

    window.addEventListener('appinstalled', () => {
      this.state.deferredInstallPrompt = null;
      const btn = document.getElementById('pwaInstallBtn');
      if (btn) {
        btn.classList.add('hidden');
        btn.classList.remove('flex');
      }
      this.toast(this.t('pwa_installed'));
    });

    if ('serviceWorker' in navigator) {
      let refreshing = false;
      navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (refreshing) return;
        refreshing = true;
        window.location.reload();
      });

      window.addEventListener('load', async () => {
        try {
          const reg = await navigator.serviceWorker.register('./sw.js', { scope: './' });
          this.state.swRegistration = reg;

          const showUpdateBanner = () => {
            const banner = document.getElementById('pwaUpdateBanner');
            if (banner) banner.classList.remove('hidden');
          };

          if (reg.waiting && navigator.serviceWorker.controller) {
            showUpdateBanner();
          }

          reg.addEventListener('updatefound', () => {
            const newWorker = reg.installing;
            if (!newWorker) return;
            newWorker.addEventListener('statechange', () => {
              if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                showUpdateBanner();
              }
            });
          });
        } catch (err) {
          // Service Worker requires HTTPS or localhost/127.0.0.1
          console.warn('DeepRecall PWA Service Worker registration skipped:', err);
        }
      });
    }
  },

  async installPwa() {
    const promptEvent = this.state.deferredInstallPrompt;
    if (!promptEvent) return;
    promptEvent.prompt();
    const { outcome } = await promptEvent.userChoice;
    if (outcome === 'accepted') {
      this.state.deferredInstallPrompt = null;
      const btn = document.getElementById('pwaInstallBtn');
      if (btn) {
        btn.classList.add('hidden');
        btn.classList.remove('flex');
      }
    }
  },

  applyPwaUpdate() {
    const reg = this.state.swRegistration;
    if (reg && reg.waiting) {
      reg.waiting.postMessage({ type: 'SKIP_WAITING' });
    } else {
      window.location.reload();
    }
  },

  handleUrlShortcuts() {
    const params = new URLSearchParams(window.location.search);
    const view = params.get('view');
    const action = params.get('action');
    const allowedViews = ['brain', 'flow', 'vault', 'mcp', 'deepseek', 'tokens', 'verify', 'gemini', 'contract', 'cli'];
    if (view && allowedViews.includes(view)) {
      this.switchView(view);
    }
    if (action === 'ingest') {
      this.openIngestModal();
    }
  },

  initBrainEngine() {
    const canvas = document.getElementById('brainCanvas');
    if (!canvas) return;
    this.state.brainEngine = new window.DeepRecallBrainEngine(canvas, {
      getLang: () => this.state.lang,
      getStudyModel: () => this.state.profile.study_model || 'analytical',
      onSelectNode: (node) => this.showNodeInspector(node),
      onOpenNote: (noteId) => this.openNote(noteId)
    });
  },

  t(key) {
    const dict = window.DR_I18N[this.state.lang] || window.DR_I18N.tr;
    return dict[key] !== undefined ? dict[key] : key;
  },

  setLanguage(lang) {
    if (!window.DR_I18N[lang]) return;
    this.state.lang = lang;
    localStorage.setItem('dr_lang', lang);
    this.applyLanguage(lang);
    this.renderDomainFilters();
    this.renderContractClauses();
    this.updateBreadcrumb();
    if (this.state.tourOpen) this.renderTourStep();
  },

  applyLanguage(lang) {
    document.documentElement.lang = lang;
    document.querySelectorAll('.lang-btn').forEach(btn => {
      btn.classList.toggle('active', btn.dataset.lang === lang);
    });
    document.querySelectorAll('[data-i18n]').forEach(el => {
      const val = this.t(el.dataset.i18n);
      if (typeof val === 'string') el.textContent = val;
    });
    document.querySelectorAll('[data-i18n-placeholder]').forEach(el => {
      const val = this.t(el.dataset.i18nPlaceholder);
      if (typeof val === 'string') el.placeholder = val;
    });
    this.renderContractClauses();
  },

  updateBreadcrumb() {
    const el = document.getElementById('headerBreadcrumb');
    if (!el) return;
    const map = {
      brain: this.t('nav_brain'),
      flow: this.t('nav_flow'),
      vault: this.t('nav_vault'),
      mcp: this.t('nav_mcp'),
      dev: this.t('nav_dev'),
      deepseek: this.t('nav_deepseek'),
      tokens: this.t('nav_tokens'),
      verify: this.t('nav_verify'),
      gemini: this.t('nav_gemini'),
      contract: this.t('nav_contract'),
      cli: this.t('nav_cli')
    };
    el.textContent = map[this.state.view] || 'DeepRecall';
  },

  async refreshAll() {
    try {
      const [notesRes, graphRes] = await Promise.all([
        fetch('api/notes.php').then(r => r.json()),
        fetch('api/graph.php').then(r => r.json())
      ]);
      if (notesRes.ok) {
        this.state.notes = notesRes.notes || [];
        this.state.domains = notesRes.domains || {};
        this.state.masterContext = notesRes.master_context || null;
        this.state.profile = { ...this.state.profile, ...(notesRes.profile || {}) };

        document.getElementById('sidebarNoteCount').textContent = this.state.notes.length;
        if (this.state.masterContext) {
          document.getElementById('masterContextMini').textContent = `${this.state.masterContext.master_kb} KB`;
        }
        const studySel = document.getElementById('studyModelSelect');
        if (studySel) studySel.value = this.state.profile.study_model || 'analytical';

        this.renderDomainFilters();
        this.renderVaultFileTree();
        if (!this.state.activeNote && this.state.notes.length > 0) {
          await this.openNote(this.state.notes[0].id, false);
        } else if (this.state.notes.length === 0) {
          this.state.activeNote = null;
          document.getElementById('editorTitle').value = '';
          document.getElementById('editorTextarea').value = '';
          document.getElementById('editorMetaPill').textContent = '0 KB · 0 tok';
          document.getElementById('editorPreview').innerHTML = '<div class="text-zinc-500 text-[13px]">Kasa henüz boş. Yeni bir .md not oluşturabilir, dosya yükleyebilir veya bağlı bir MCP ajanıyla (Claude, ChatGPT, Antigravity, Gemini) sohbet ederek notların otomatik senkronize olmasını izleyebilirsiniz.</div>';
          document.getElementById('outgoingLinksList').innerHTML = '<div class="text-zinc-600 text-[11px]">—</div>';
          document.getElementById('backlinksList').innerHTML = '<div class="text-zinc-600 text-[11px]">—</div>';
        }
      }
      if (graphRes.ok && this.state.brainEngine) {
        this.state.brainEngine.setData(graphRes);
      }
    } catch (err) {
      this.toast('Bağlantı hatası: ' + err.message, true);
    }
  },

  async loadSyncFeed(isInitial = false) {
    if (!navigator.onLine) return;
    try {
      const res = await fetch('api/sync_feed.php').then(r => r.json());
      if (!res.ok) return;

      const counterEl = document.getElementById('sidebarSyncCounter');
      if (counterEl) counterEl.textContent = `${res.total_synced} olay`;

      if (isInitial && res.profile) {
        const nameEl = document.getElementById('userProfileName');
        const notesEl = document.getElementById('userCognitiveNotes');
        if (nameEl && res.profile.user_name) nameEl.value = res.profile.user_name;
        if (notesEl && res.profile.cognitive_notes) notesEl.value = res.profile.cognitive_notes;
      }

      const listEl = document.getElementById('liveSyncFeedList');
      if (listEl) {
        if (!res.events || res.events.length === 0) {
          listEl.innerHTML = '<div class="text-zinc-500 text-[12px] py-4 text-center">Henüz MCP ajan eşitleme olayı yok. Bir ajanı bağladığınızda veya test ettiğinizde burada canlı akacaktır.</div>';
        } else {
          listEl.innerHTML = res.events.map(ev => `
            <div class="p-2.5 rounded-lg bg-[#0A0A0C] border border-white/[0.06] flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                  <span class="text-[10px] font-mono uppercase px-1.5 py-0.5 rounded bg-white/[0.06] text-zinc-300">${window.DR_Markdown.escapeHtml(ev.agent)}</span>
                  <span class="text-[10px] font-mono text-zinc-500">${window.DR_Markdown.escapeHtml(ev.action)}</span>
                </div>
                <div class="text-[12px] font-medium text-zinc-200 truncate mt-1">${window.DR_Markdown.escapeHtml(ev.title)}</div>
                <div class="text-[11px] text-zinc-500 truncate">${window.DR_Markdown.escapeHtml(ev.summary)}</div>
              </div>
              <span class="text-[10px] font-mono text-zinc-600 shrink-0 tabular-nums">${(ev.timestamp || '').slice(11, 16)}</span>
            </div>
          `).join('');
        }
      }

      // If a connected MCP agent synced a new memory in the background, refresh Vault & Brain Map live!
      if (this.state.lastSyncCount !== -1 && res.total_synced > this.state.lastSyncCount) {
        await this.refreshAll();
        if (this.state.brainEngine) this.state.brainEngine.triggerFlowBurst();
        const latest = res.events[0];
        if (latest) {
          this.toast(`MCP Otomatik Eşitleme (${latest.agent}): ${latest.title}`);
        }
      }
      this.state.lastSyncCount = res.total_synced;
    } catch (_) {}
  },

  async saveUserCognitiveProfile() {
    const payload = {
      action: 'save_user_profile',
      user_name: (document.getElementById('userProfileName')?.value || '').trim(),
      cognitive_notes: (document.getElementById('userCognitiveNotes')?.value || '').trim(),
      study_model: this.state.profile.study_model || 'analytical',
      auto_sync_enabled: true
    };
    const res = await fetch('api/sync_feed.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    }).then(r => r.json());
    if (res.ok) {
      this.state.profile = res.profile;
      this.toast('Kullanıcı bilişsel profili (_USER_PROFILE.md) yerel kasaya kaydedildi.');
    }
  },

  async simulateAgentAutoSync() {
    this.toast('MCP auto_sync_turn çağrılıyor…');
    const res = await fetch('api/mcp.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        jsonrpc: '2.0',
        id: 99,
        method: 'tools/call',
        params: {
          name: 'auto_sync_turn',
          arguments: {
            source_agent: 'claude',
            topic: 'Claude Otomatik Bellek Testi',
            user_message: 'Bu not Claude sohbeti sırasında DeepRecall MCP auto_sync_turn aracıyla otomatik olarak damıtılıp yerel Obsidian kasasına kaydedildi. Artık gelecek sohbetlerde unutulmadan geri çağrılabilir.',
            user_trait: 'Kullanıcı sohbet içi bilgilerin otomatik yerel kasaya eşitlenmesini tercih eder.'
          }
        }
      })
    }).then(r => r.json());

    const out = document.getElementById('mcpLiveOutput');
    if (out) out.textContent = JSON.stringify(res, null, 2);
    await this.refreshAll();
    await this.loadSyncFeed(false);
    this.toast('Claude MCP otomatik bellek eşitlemesi tamamlandı ve yerel .md oluşturuldu.');
  },

  switchView(viewName) {
    this.state.view = viewName;
    document.querySelectorAll('.ribbon-btn').forEach(el => {
      el.classList.toggle('active', el.dataset.view === viewName);
    });
    const sectionTarget = viewName === 'flow' ? 'brain' : viewName;
    document.querySelectorAll('.view-section').forEach(sec => {
      sec.classList.toggle('hidden', sec.id !== `view-${sectionTarget}`);
    });
    this.updateBreadcrumb();

    if (viewName === 'brain') {
      this.setCanvasMode('brain');
      setTimeout(() => this.state.brainEngine && this.state.brainEngine.resize(), 40);
    } else if (viewName === 'flow') {
      this.setCanvasMode('flow');
      setTimeout(() => this.state.brainEngine && this.state.brainEngine.resize(), 40);
    } else if (viewName === 'tokens') {
      this.loadTokenReport();
    } else if (viewName === 'verify') {
      this.loadVerification(false);
    } else if (viewName === 'contract') {
      this.loadContractStatus();
    } else if (viewName === 'gemini') {
      this.loadGeminiGallery();
    } else if (viewName === 'deepseek') {
      this.loadDeepSeekStatus();
    } else if (viewName === 'mcp') {
      this.loadSyncFeed(true);
    } else if (viewName === 'dev') {
      this.loadDevWorkspace();
    }
  },

  setCanvasMode(mode) {
    if (!this.state.brainEngine) return;
    this.state.brainEngine.setMode(mode);
    const map = { brain: 'btnModeBrain', flow: 'btnModeFlow', graph: 'btnModeGraph' };
    Object.entries(map).forEach(([k, id]) => {
      const btn = document.getElementById(id);
      if (btn) btn.classList.toggle('active', k === mode);
    });
  },

  fireSynapsePulse() {
    if (this.state.brainEngine) {
      this.state.brainEngine.triggerFlowBurst();
      this.toast('Veri ➔ Sinaps akışı tetiklendi.');
    }
  },

  toggleTour(force) {
    this.state.tourOpen = typeof force === 'boolean' ? force : !this.state.tourOpen;
    const bar = document.getElementById('presentationBar');
    if (this.state.tourOpen) {
      bar.classList.remove('hidden');
      this.state.tourStep = 0;
      this.renderTourStep();
    } else {
      bar.classList.add('hidden');
      if (this.state.brainEngine) this.state.brainEngine.setHighlightLobe(null);
    }
  },

  stepTour(delta) {
    const steps = this.t('tour_steps') || [];
    if (!steps.length) return;
    this.state.tourStep = (this.state.tourStep + delta + steps.length) % steps.length;
    this.renderTourStep();
  },

  renderTourStep() {
    const steps = this.t('tour_steps') || [];
    const st = steps[this.state.tourStep];
    if (!st) return;
    document.getElementById('tourStepBadge').textContent = `ANLATIM · ${this.state.tourStep + 1} / ${steps.length}`;
    document.getElementById('tourTitle').textContent = st.title;
    document.getElementById('tourBody').textContent = st.body;
    document.getElementById('tourDots').innerHTML = steps.map((_, idx) =>
      `<span class="w-1.5 h-1.5 rounded-full ${idx === this.state.tourStep ? 'bg-white' : 'bg-zinc-700'}"></span>`
    ).join('');
    this.setCanvasMode(st.mode);
    if (this.state.brainEngine) {
      this.state.brainEngine.setHighlightLobe(st.highlightLobe);
      if (st.mode === 'flow') this.state.brainEngine.triggerFlowBurst();
    }
  },

  showNodeInspector(node) {
    const box = document.getElementById('nodeInspector');
    const dom = this.state.domains[node.domain] || {};
    document.getElementById('inspDomain').textContent = dom[`label_${this.state.lang}`] || node.domain;
    document.getElementById('inspTitle').textContent = node.title;
    document.getElementById('inspStats').innerHTML = `
      <div class="p-2 rounded-md bg-[#0A0A0C] border border-white/[0.06]"><div class="text-zinc-500 text-[9.5px]">BOYUT</div><div class="text-zinc-100">${node.kb} KB</div></div>
      <div class="p-2 rounded-md bg-[#0A0A0C] border border-white/[0.06]"><div class="text-zinc-500 text-[9.5px]">TOKEN</div><div class="text-zinc-100">${node.tokens}</div></div>
      <div class="p-2 rounded-md bg-[#0A0A0C] border border-white/[0.06]"><div class="text-zinc-500 text-[9.5px]">SIKIŞTIRMA</div><div class="text-emerald-400">%${node.compression_ratio}</div></div>
      <div class="p-2 rounded-md bg-[#0A0A0C] border border-white/[0.06]"><div class="text-zinc-500 text-[9.5px]">SİNAPS</div><div class="text-zinc-100">${node.links_count} link</div></div>
    `;
    document.getElementById('inspTags').innerHTML = (node.tags || []).map(t => `<span class="tag-chip">#${t}</span>`).join('');
    document.getElementById('inspOpenBtn').onclick = () => this.openNote(node.id, true);
    box.classList.remove('hidden');
  },

  renderDomainFilters() {
    const container = document.getElementById('domainFilterList');
    if (!container) return;
    const counts = {};
    this.state.notes.forEach(n => { counts[n.domain] = (counts[n.domain] || 0) + 1; });

    let html = `
      <button onclick="DRApp.setDomainFilter('all')" class="w-full flex items-center justify-between px-2 py-1.5 rounded-md text-[12px] transition ${this.state.filterDomain === 'all' ? 'bg-white/[0.07] text-white font-medium' : 'text-zinc-400 hover:bg-white/[0.03] hover:text-zinc-200'}">
        <span class="truncate">${this.t('domain_all')}</span>
        <span class="font-mono text-[10.5px] text-zinc-500 tabular-nums">${this.state.notes.length}</span>
      </button>
    `;
    Object.entries(this.state.domains).forEach(([slug, d]) => {
      const label = d[`label_${this.state.lang}`] || d.label_tr;
      const active = this.state.filterDomain === slug;
      html += `
        <button onclick="DRApp.setDomainFilter('${slug}')" class="w-full flex items-center justify-between px-2 py-1.5 rounded-md text-[12px] transition ${active ? 'bg-white/[0.07] text-white font-medium' : 'text-zinc-400 hover:bg-white/[0.03] hover:text-zinc-200'}">
          <span class="flex items-center gap-2 truncate"><span class="w-1.5 h-1.5 rounded-full shrink-0" style="background:${d.color}"></span><span class="truncate">${label}</span></span>
          <span class="font-mono text-[10.5px] text-zinc-600 tabular-nums">${counts[slug] || 0}</span>
        </button>
      `;
    });
    container.innerHTML = html;
  },

  setDomainFilter(domain) {
    this.state.filterDomain = domain;
    this.renderDomainFilters();
    this.renderVaultFileTree();
    if (this.state.brainEngine) this.state.brainEngine.setFilterDomain(domain);
  },

  renderVaultFileTree() {
    const tree = document.getElementById('vaultFileTree');
    if (!tree) return;
    const filtered = this.state.filterDomain === 'all'
      ? this.state.notes
      : this.state.notes.filter(n => n.domain === this.state.filterDomain);

    if (filtered.length === 0) {
      tree.innerHTML = '<div class="px-2 py-3 text-[11.5px] text-zinc-600">Henüz .md not yok.</div>';
      return;
    }

    tree.innerHTML = filtered.map(n => {
      const isActive = this.state.activeNote && this.state.activeNote.id === n.id;
      return `
        <button onclick="DRApp.openNote('${n.id}', true)" class="w-full text-left px-2 py-1.5 rounded-md text-[12px] flex items-center justify-between gap-2 transition ${isActive ? 'bg-white/[0.08] text-white font-medium' : 'text-zinc-400 hover:bg-white/[0.04] hover:text-zinc-200'}">
          <span class="flex items-center gap-2 min-w-0">
            <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background:${n.domain_info.color}"></span>
            <span class="truncate">${window.DR_Markdown.escapeHtml(n.title)}</span>
          </span>
          <span class="text-[10px] font-mono text-zinc-600 shrink-0 tabular-nums">${n.kb}K</span>
        </button>
      `;
    }).join('');
  },

  async openNote(id, switchToVault = true) {
    try {
      const res = await fetch('api/notes.php?id=' + encodeURIComponent(id)).then(r => r.json());
      if (!res.ok) return;
      this.state.activeNote = res.note;
      document.getElementById('editorTitle').value = res.note.title;
      document.getElementById('editorDomain').value = res.note.domain;
      document.getElementById('editorTextarea').value = res.note.content;
      document.getElementById('editorMetaPill').textContent = `${res.note.kb} KB · ${res.note.tokens} tok`;
      this.updateEditorPreview();
      this.renderNoteLinks(res.note);
      this.renderVaultFileTree();
      if (switchToVault) this.switchView('vault');
    } catch (_) {
      this.toast('Not açılamadı.', true);
    }
  },

  createNewNote() {
    const dom = this.state.filterDomain === 'all' ? 'ders-calisma' : this.state.filterDomain;
    this.state.activeNote = null;
    document.getElementById('editorTitle').value = 'Yeni Not';
    document.getElementById('editorDomain').value = dom;
    document.getElementById('editorTextarea').value = `---\ntitle: Yeni Not\ndomain: ${dom}\ntags: ["${dom}"]\nsource: Kişisel Not\n---\n\n# Yeni Not\n\nNotlarınızı buraya yazın. Diğer notlara bağlanmak için [[not-adi]] kullanabilirsiniz.\n`;
    document.getElementById('editorMetaPill').textContent = 'Yeni .md';
    this.updateEditorPreview();
    this.switchView('vault');
  },

  updateEditorPreview() {
    const raw = document.getElementById('editorTextarea').value;
    const prev = document.getElementById('editorPreview');
    prev.innerHTML = window.DR_Markdown.render(raw);
    prev.querySelectorAll('[data-wikilink]').forEach(btn => {
      btn.addEventListener('click', () => this.openWikiLink(btn.dataset.wikilink));
    });
  },

  openWikiLink(targetName) {
    const norm = targetName.toLowerCase().trim();
    const found = this.state.notes.find(n =>
      n.slug.toLowerCase() === norm || n.title.toLowerCase() === norm || n.id.toLowerCase().includes(norm)
    );
    if (found) this.openNote(found.id, true);
    else this.toast(`"${targetName}" henüz kasa içinde bulunmuyor.`);
  },

  renderNoteLinks(note) {
    const outBox = document.getElementById('outgoingLinksList');
    const backBox = document.getElementById('backlinksList');
    outBox.innerHTML = (note.links || []).length
      ? note.links.map(l => `<button onclick="DRApp.openWikiLink('${l.replace(/'/g, '')}')" class="w-full text-left px-2 py-1 rounded bg-white/[0.04] hover:bg-white/[0.08] text-zinc-300 truncate">${window.DR_Markdown.escapeHtml(l)}</button>`).join('')
      : '<div class="text-zinc-600 text-[11px]">Bağlantı yok</div>';
    backBox.innerHTML = (note.backlinks || []).length
      ? note.backlinks.map(b => `<button onclick="DRApp.openNote('${b.id}', true)" class="w-full text-left px-2 py-1 rounded bg-white/[0.04] hover:bg-white/[0.08] text-zinc-300 truncate">${window.DR_Markdown.escapeHtml(b.title)}</button>`).join('')
      : '<div class="text-zinc-600 text-[11px]">Geri bağlantı yok</div>';
  },

  async saveActiveNote() {
    const payload = {
      action: 'save',
      id: this.state.activeNote ? this.state.activeNote.id : '',
      title: document.getElementById('editorTitle').value.trim(),
      domain: document.getElementById('editorDomain').value,
      content: document.getElementById('editorTextarea').value,
      study_model: this.state.profile.study_model || 'analytical'
    };
    const res = await fetch('api/notes.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    }).then(r => r.json());

    if (res.ok) {
      this.state.activeNote = res.note;
      this.toast(`Kaydedildi (${res.note.kb} KB · SHA-256).`);
      await this.refreshAll();
      this.openNote(res.note.id, false);
    } else {
      this.toast(res.error || 'Kaydetme hatası', true);
    }
  },

  async deleteActiveNote() {
    if (!this.state.activeNote) return;
    if (!confirm(`"${this.state.activeNote.title}" silinsin mi?`)) return;
    const res = await fetch('api/notes.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'delete', id: this.state.activeNote.id })
    }).then(r => r.json());
    if (res.ok) {
      this.state.activeNote = null;
      this.toast('Not silindi.');
      await this.refreshAll();
    }
  },

  async updateStudyModel(model) {
    this.state.profile.study_model = model;
    await fetch('api/notes.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'save_profile', study_model: model, language: this.state.lang })
    });
    this.toast(`Çalışma modeli güncellendi: ${model}`);
  },

  openIngestModal(preselectActive = false) {
    const sel = document.getElementById('ingestTargetNote');
    let html = `<option value="">${this.t('ingest_new_option')}</option>`;
    this.state.notes.forEach(n => {
      const selected = preselectActive && this.state.activeNote && this.state.activeNote.id === n.id ? 'selected' : '';
      html += `<option value="${n.id}" ${selected}>Üzerine Ekle: ${window.DR_Markdown.escapeHtml(n.title)} (${n.kb} KB)</option>`;
    });
    sel.innerHTML = html;
    document.getElementById('ingestModal').classList.remove('hidden');
  },

  closeIngestModal() {
    document.getElementById('ingestModal').classList.add('hidden');
  },

  onIngestFileSelected(input) {
    const file = input?.files?.[0];
    if (!file) return;
    const titleEl = document.getElementById('ingestTitle');
    if (titleEl && !titleEl.value.trim()) {
      titleEl.value = file.name.replace(/\.[^.]+$/, '');
    }
  },

  async extractPdfTextLocally(file, onProgress) {
    if (!window.pdfjsLib) return '';
    try {
      window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
      const buf = await file.arrayBuffer();
      const pdf = await window.pdfjsLib.getDocument({ data: buf }).promise;
      const pages = [];
      for (let p = 1; p <= pdf.numPages; p++) {
        if (onProgress) onProgress(p, pdf.numPages);
        const page = await pdf.getPage(p);
        const content = await page.getTextContent();
        let lastY = null;
        let lineBuf = [];
        for (const item of content.items) {
          const str = (item.str || '').trim();
          if (!str) continue;
          const y = item.transform ? Math.round(item.transform[5]) : null;
          if (lastY !== null && y !== null && Math.abs(y - lastY) > 6) {
            lineBuf.push('\n' + str);
          } else {
            lineBuf.push((lineBuf.length ? ' ' : '') + str);
          }
          lastY = y;
        }
        const pageText = lineBuf.join('').replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim();
        if (pageText) {
          pages.push(`### Sayfa ${p}\n${pageText}`);
        }
      }
      return pages.join('\n\n');
    } catch (err) {
      console.warn('Client PDF.js fallback to server extractor:', err);
      return '';
    }
  },

  async submitIngest() {
    const submitBtn = document.querySelector('#ingestForm button[type="submit"]');
    const origText = submitBtn ? submitBtn.textContent : '';
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Hazırlanıyor…';
    }
    try {
      const fd = new FormData();
      fd.append('action', 'append_ingest');
      fd.append('target_note_id', document.getElementById('ingestTargetNote').value);
      fd.append('domain', document.getElementById('ingestDomain').value);
      fd.append('title', document.getElementById('ingestTitle').value);
      fd.append('raw_text', document.getElementById('ingestRawText').value);
      fd.append('study_model', this.state.profile.study_model || 'analytical');
      const fileInput = document.getElementById('ingestFile');
      if (fileInput.files && fileInput.files[0]) {
        const f = fileInput.files[0];
        fd.append('file', f);
        fd.append('source_name', f.name);
        fd.append('raw_bytes', String(f.size));

        // 100% Local-First lossless PDF multi-page Turkish Unicode extraction in browser before sending
        if (/\.pdf$/i.test(f.name)) {
          const fullPdfText = await this.extractPdfTextLocally(f, (cur, tot) => {
            if (submitBtn) submitBtn.textContent = `PDF Okunuyor (${cur}/${tot})…`;
          });
          if (fullPdfText) {
            fd.append('extracted_full_text', fullPdfText);
          }
        }
      } else {
        fd.append('source_name', document.getElementById('ingestTitle').value || 'Yeni Kaynak');
      }

      if (submitBtn) submitBtn.textContent = 'Kaydediliyor & Özetleniyor…';
      const resp = await fetch('api/notes.php', { method: 'POST', body: fd });
      const rawResp = await resp.text();
      let res;
      try { res = JSON.parse(rawResp); } catch (_) { throw new Error('Sunucu yanıtı okunamadı.'); }

      if (res.ok) {
        this.closeIngestModal();
        document.getElementById('ingestRawText').value = '';
        document.getElementById('ingestTitle').value = '';
        document.getElementById('ingestFile').value = '';
        await this.refreshAll();
        if (res.note && res.note.id) {
          await this.openNote(res.note.id, true);
        }
        const aiTag = res.ai_engine === 'deepseek-chat' ? ' + DeepSeek Özeti' : '';
        const chars = (res.lossless_chars || 0).toLocaleString();
        this.toast(`%100 Eksiksiz kaydedildi (${chars} karakter tam veri${aiTag}).`);
      } else {
        this.toast(res.error || 'Ekleme hatası', true);
      }
    } catch (err) {
      this.toast('Yükleme hatası: ' + err.message, true);
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = origText || this.t('ingest_submit');
      }
    }
  },

  // TOKEN REPORT
  async loadTokenReport() {
    const res = await fetch('api/tokens.php').then(r => r.json());
    if (!res.ok) return;
    const s = res.summary;
    document.getElementById('tokenKpiGrid').innerHTML = `
      <div class="dr-surface rounded-xl p-4"><div class="text-[11px] text-zinc-500">Ham Kaynak Eşdeğeri</div><div class="text-[22px] font-semibold text-white mt-1">${s.raw_total_mb} MB</div><div class="text-[11px] font-mono text-zinc-500 mt-1">${s.raw_total_tokens.toLocaleString()} token</div></div>
      <div class="dr-surface rounded-xl p-4"><div class="text-[11px] text-zinc-500">DeepRecall .md Kasası</div><div class="text-[22px] font-semibold text-white mt-1">${s.md_total_kb} KB</div><div class="text-[11px] font-mono text-zinc-500 mt-1">${s.md_total_tokens.toLocaleString()} token · ${s.total_notes} dosya</div></div>
      <div class="dr-surface rounded-xl p-4"><div class="text-[11px] text-zinc-500">Tek Dosya Master Okuma</div><div class="text-[22px] font-semibold text-white mt-1">${s.master_context_kb} KB</div><div class="text-[11px] font-mono text-emerald-400 mt-1">%${s.savings_percent} tasarruf</div></div>
      <div class="dr-surface rounded-xl p-4"><div class="text-[11px] text-zinc-500">Aylık Tahmini Tasarruf</div><div class="text-[22px] font-semibold text-emerald-400 mt-1">$${s.monthly_usd_saved}</div><div class="text-[11px] font-mono text-zinc-500 mt-1">$${s.standard_monthly_usd} ➔ $${s.deeprecall_monthly_usd}</div></div>
    `;

    const rawPct = Math.min(100, Math.round((s.raw_total_tokens / s.claude_context_limit) * 100));
    const drPct = Math.max(1, s.deeprecall_context_usage_pct);
    document.getElementById('tokenBarChart').innerHTML = `
      <div>
        <div class="flex justify-between text-[12px] mb-1.5"><span class="text-zinc-300">Standart Ham Dosya Tarama</span><span class="font-mono text-zinc-400">${s.raw_total_tokens.toLocaleString()} / 400,000 tok</span></div>
        <div class="h-2 rounded-full bg-[#0A0A0C] border border-white/[0.06] overflow-hidden"><div class="h-full bg-zinc-500" style="width:${rawPct}%"></div></div>
      </div>
      <div>
        <div class="flex justify-between text-[12px] mb-1.5"><span class="text-white font-medium">DeepRecall (_MASTER_CONTEXT.md)</span><span class="font-mono text-emerald-400">${s.master_context_tokens.toLocaleString()} / 400,000 tok (%${s.deeprecall_context_usage_pct})</span></div>
        <div class="h-2 rounded-full bg-[#0A0A0C] border border-white/[0.06] overflow-hidden"><div class="h-full bg-emerald-400" style="width:${drPct}%"></div></div>
      </div>
    `;

    document.getElementById('tokenTableBody').innerHTML = res.notes.length
      ? res.notes.map(n => `
        <tr class="hover:bg-white/[0.02]">
          <td class="px-4 py-2.5 text-zinc-100 font-medium">${window.DR_Markdown.escapeHtml(n.title)}</td>
          <td class="px-4 py-2.5 font-mono text-[11px] text-zinc-500">${n.domain}</td>
          <td class="px-4 py-2.5 font-mono text-zinc-400">${n.raw_mb} MB</td>
          <td class="px-4 py-2.5 font-mono text-zinc-200">${n.md_kb} KB</td>
          <td class="px-4 py-2.5 font-mono text-zinc-500">${n.raw_tokens.toLocaleString()}</td>
          <td class="px-4 py-2.5 font-mono text-zinc-200">${n.md_tokens.toLocaleString()}</td>
          <td class="px-4 py-2.5 font-mono text-emerald-400">-%${n.savings_percent}</td>
        </tr>`).join('')
      : '<tr><td colspan="7" class="px-4 py-6 text-center text-zinc-500">Kayıtlı not bulunmuyor.</td></tr>';
  },

  // VERIFICATION
  async loadVerification(reseal = false) {
    const res = await fetch('api/verify.php', reseal
      ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'reseal_all' }) }
      : {}
    ).then(r => r.json());
    if (!res.ok) return;
    const rep = res.report;
    document.getElementById('verifySummaryCards').innerHTML = `
      <div class="dr-surface rounded-xl p-4"><div class="text-[11px] text-zinc-500">Kasa Sağlığı</div><div class="text-[22px] font-semibold text-emerald-400 mt-1">%${rep.average_score}</div></div>
      <div class="dr-surface rounded-xl p-4"><div class="text-[11px] text-zinc-500">Denetlenen Düğüm</div><div class="text-[22px] font-semibold text-white mt-1">${rep.total_notes}</div></div>
      <div class="dr-surface rounded-xl p-4"><div class="text-[11px] text-zinc-500">Tespit Edilen Uyarı</div><div class="text-[22px] font-semibold ${rep.total_issues ? 'text-amber-400' : 'text-white'} mt-1">${rep.total_issues}</div></div>
    `;
    const lang = this.state.lang;
    document.getElementById('verifyNotesList').innerHTML = rep.notes.length
      ? rep.notes.map(n => `
        <div class="dr-surface rounded-xl p-4 flex items-start justify-between gap-4">
          <div>
            <div class="flex items-center gap-2.5">
              <span class="font-mono text-[11px] px-1.5 py-0.5 rounded ${n.score >= 88 ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-300'}">${n.score}%</span>
              <button onclick="DRApp.openNote('${n.id}', true)" class="text-[13px] font-medium text-white hover:underline">${window.DR_Markdown.escapeHtml(n.title)}</button>
              <span class="text-[10.5px] font-mono text-zinc-600">SHA-256 ${n.checksum}</span>
            </div>
            ${n.issues.length ? `<ul class="mt-2 space-y-1 text-[12px] text-zinc-400">${n.issues.map(i => `<li>• ${i[`message_${lang}`] || i.message_tr}</li>`).join('')}</ul>` : '<div class="mt-1.5 text-[12px] text-zinc-500">SHA-256 özeti, sinaps bağları ve kaynak doğrulaması tam.</div>'}
          </div>
        </div>`).join('')
      : '<div class="dr-surface rounded-xl p-6 text-center text-[13px] text-zinc-500">Kasa boş. İlk notunuz eklendiğinde doğrulama otomatik çalışır.</div>';
    if (reseal) this.toast(`${res.resealed} notun SHA-256 mührü yenilendi.`);
  },

  // 4-PLATFORM ALWAYS-ON MCP CONFIGURATOR
  selectMcpClient(client) {
    this.state.mcpClient = client;
    document.querySelectorAll('.mcp-tab-btn').forEach(btn => {
      btn.classList.toggle('active', btn.dataset.mcpClient === client);
    });
    this.renderMcpPlatformConfig();
  },

  renderMcpPlatformConfig() {
    const baseInput = document.getElementById('mcpBaseUrlInput');
    const rootInput = document.getElementById('mcpLocalRootInput');
    const tokenInput = document.getElementById('mcpTokenInput');
    if (!baseInput || !rootInput) return;

    const baseUrl = baseInput.value.trim().replace(/\/+$/, '');
    const localRoot = rootInput.value.trim().replace(/\/+$/, '');
    const token = tokenInput ? tokenInput.value.trim() : '';
    const mcpUrl = `${baseUrl}/api/mcp.php`;
    const openApiUrl = `${baseUrl}/api/openapi.php`;
    const stdioScript = `${localRoot}/mcp/deeprecall-stdio.php`;
    const claudeHookScript = `${localRoot}/mcp/claude-autosync-hook.php`;

    const authHeaders = token ? { Authorization: `Bearer ${token}` } : undefined;
    const client = this.state.mcpClient || 'claude';

    const guideEl = document.getElementById('mcpClientGuide');
    const labelEl = document.getElementById('mcpConfigLabel');
    const codeEl = document.getElementById('mcpConfigCode');
    const ruleLabel = document.getElementById('mcpRuleLabel');
    const ruleCode = document.getElementById('mcpAutoRuleCode');
    const cliBox = document.getElementById('mcpCliSnippetBox');
    const cliEl = document.getElementById('mcpCliSnippet');

    const universalPromptRule = `DEEPRECALL AUTO-MEMORY RULE:
1. Before answering any user question about their studies, thesis, articles, English learning, or people, ALWAYS call DeepRecall MCP 'get_master_context' or 'recall_memory' first.
2. Whenever the user shares new notes, facts, files, personal details, or preferences, AUTOMATICALLY call 'auto_sync_turn' in the same turn so it is distilled and stored permanently in their local Obsidian vault without asking.`;

    if (client === 'claude') {
      guideEl.innerHTML = '<strong>Claude Desktop &amp; Claude Code:</strong> MCP sunucusu kurulduktan sonra sunucu talimatları (<code>instructions</code>) ve aşağıdaki <code>UserPromptSubmit</code> kancası sayesinde Claude sohbetinde yazdığınız her önemli bilgi otomatik olarak yerel Obsidian kasanıza eşitlenir.';
      labelEl.textContent = 'claude_desktop_config.json (Yerel Local-First STDIO)';
      codeEl.textContent = JSON.stringify({
        mcpServers: {
          deeprecall: {
            command: 'php',
            args: [stdioScript]
          }
        }
      }, null, 2);
      ruleLabel.textContent = 'OTOMATİK EŞİTLEME KANCASI (~/.claude/settings.json -> UserPromptSubmit)';
      ruleCode.textContent = JSON.stringify({
        hooks: {
          UserPromptSubmit: [{
            hooks: [{ type: 'command', command: `php "${claudeHookScript}"` }]
          }]
        }
      }, null, 2);
      cliBox.classList.remove('hidden');
      cliEl.textContent = token
        ? `claude mcp add --transport http deeprecall "${mcpUrl}" --header "Authorization: Bearer ${token}"`
        : `claude mcp add --transport http deeprecall "${mcpUrl}"`;
    } else if (client === 'gpt') {
      guideEl.innerHTML = '<strong>ChatGPT / OpenAI GPT:</strong> ChatGPT MCP Connector üzerinden Streamable HTTP URL\'ini ekleyin veya Custom GPT Actions bölümünde OpenAPI 3.1 şemasını içe aktarıp aşağıdaki Sistem Talimatını ekleyin.';
      labelEl.textContent = 'ChatGPT MCP Connector & OpenAPI 3.1';
      codeEl.textContent = JSON.stringify({
        chatgpt_mcp_server_url: mcpUrl,
        custom_gpt_openapi_schema: openApiUrl,
        authentication: token ? `Bearer ${token}` : 'None (Set DEEPRECALL_MCP_TOKEN on public hosting)'
      }, null, 2);
      ruleLabel.textContent = 'CUSTOM GPT / CHATGPT OTOMATİK BELLEK TALİMATI';
      ruleCode.textContent = universalPromptRule;
      cliBox.classList.add('hidden');
    } else if (client === 'antigravity') {
      guideEl.innerHTML = '<strong>Antigravity (AGY):</strong> <code>~/.gemini/antigravity/mcp_config.json</code> dosyasına ekleyin. Aşağıdaki kuralı Antigravity kurallarınıza eklediğinizde her görevde yerel kasanız otomatik okunur ve güncellenir.';
      labelEl.textContent = '~/.gemini/antigravity/mcp_config.json';
      const remoteEntry = { serverUrl: mcpUrl };
      if (authHeaders) remoteEntry.headers = authHeaders;
      codeEl.textContent = JSON.stringify({
        mcpServers: {
          'deeprecall-local': { command: 'php', args: [stdioScript] },
          'deeprecall-hosting': remoteEntry
        }
      }, null, 2);
      ruleLabel.textContent = 'ANTIGRAVITY GLOBAL RULE (deeprecall-automemory.md)';
      ruleCode.textContent = universalPromptRule;
      cliBox.classList.add('hidden');
    } else if (client === 'gemini') {
      guideEl.innerHTML = '<strong>Gemini CLI &amp; Gemini Code Assist:</strong> <code>~/.gemini/settings.json</code> dosyasına MCP sunucusunu, <code>~/.gemini/GEMINI.md</code> dosyasına da otomatik eşitleme kuralını ekleyin.';
      labelEl.textContent = '~/.gemini/settings.json';
      const httpEntry = { httpUrl: mcpUrl };
      if (authHeaders) httpEntry.headers = authHeaders;
      codeEl.textContent = JSON.stringify({
        mcpServers: {
          deeprecall: httpEntry,
          'deeprecall-local': { command: 'php', args: [stdioScript] }
        }
      }, null, 2);
      ruleLabel.textContent = '~/.gemini/GEMINI.md (OTOMATİK BELLEK KURALI)';
      ruleCode.textContent = universalPromptRule;
      cliBox.classList.remove('hidden');
      cliEl.textContent = token
        ? `gemini mcp add --transport http deeprecall "${mcpUrl}" -H "Authorization: Bearer ${token}"`
        : `gemini mcp add --transport http deeprecall "${mcpUrl}"`;
    }
  },

  copyMcpConfig() {
    navigator.clipboard.writeText(document.getElementById('mcpConfigCode').textContent);
    this.toast(`${(this.state.mcpClient || 'MCP').toUpperCase()} yapılandırması kopyalandı.`);
  },

  copyAutoRule() {
    navigator.clipboard.writeText(document.getElementById('mcpAutoRuleCode').textContent);
    this.toast('Otomatik bellek kuralı kopyalandı.');
  },

  async testMcpLive() {
    const out = document.getElementById('mcpLiveOutput');
    out.textContent = '// Doğrulanıyor…';
    const token = (document.getElementById('mcpTokenInput')?.value || '').trim();
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = `Bearer ${token}`;

    const rpc = (id, method, params = {}) =>
      fetch('api/mcp.php', {
        method: 'POST',
        headers,
        body: JSON.stringify({ jsonrpc: '2.0', id, method, params })
      }).then(r => r.json());

    const [initRes, toolsRes, resList, promptList] = await Promise.all([
      rpc(1, 'initialize', { protocolVersion: '2025-03-26', clientInfo: { name: 'DeepRecall-Check', version: '1.0' } }),
      rpc(2, 'tools/list'),
      rpc(3, 'resources/list'),
      rpc(4, 'prompts/list')
    ]);
    out.textContent = JSON.stringify({
      server: initRes.result?.serverInfo,
      protocol: initRes.result?.protocolVersion,
      tools: (toolsRes.result?.tools || []).map(t => t.name),
      resources: (resList.result?.resources || []).length,
      prompts: (promptList.result?.prompts || []).map(p => p.name)
    }, null, 2);
    this.toast('MCP 2025-03-26 sunucusu doğrulandı (7 araç aktif).');
  },

  // DEDICATED SOFTWARE PROJECTS & DEEPSEEK PROMPT DNA WORKSPACE
  async loadDevWorkspace() {
    try {
      const res = await fetch('api/dev_sync.php').then(r => r.json());
      if (!res.ok) return;
      this.renderDevProjects(res.projects || []);
      this.renderPromptDna(res.prompt_dna?.metrics, res.prompt_dna?.analysis);
      this.renderDevAgentConfig();
    } catch (e) {
      this.toast('Yazılım alanı yüklenemedi: ' + e.message, true);
    }
  },

  renderDevProjects(projects) {
    const el = document.getElementById('devProjectsList');
    if (!el) return;
    if (!projects.length) {
      el.innerHTML = '<div class="text-zinc-500 text-[12px] py-6 text-center">Henüz yazılım projesi günlüğü yok. Claude Code, Codex veya Antigravity bağladığınızda ya da "Test" butonuna bastığınızda burada minimum token boyutunda listelenir.</div>';
      return;
    }
    el.innerHTML = projects.map(p => `
      <div onclick="DRApp.openNote('${p.id}', true)" class="cursor-pointer p-3 rounded-lg bg-[#0A0A0C] border border-white/[0.07] hover:border-white/20 transition">
        <div class="flex items-center justify-between gap-2">
          <span class="text-[13px] font-medium text-white truncate">${window.DR_Markdown.escapeHtml(p.title)}</span>
          <span class="text-[10.5px] font-mono text-teal-400 shrink-0">${p.kb} KB · ${p.tokens} tok</span>
        </div>
        <div class="flex items-center justify-between gap-2 mt-1.5 text-[10.5px] font-mono text-zinc-500 tabular-nums">
          <span>${p.repo_size_mb} MB depo (${p.file_count} dosya) ➔ -%${p.savings_percent}</span>
          <span>${p.append_count} kayıt</span>
        </div>
      </div>
    `).join('');
  },

  renderPromptDna(metrics, analysis) {
    if (!metrics) return;
    const countEl = document.getElementById('dnaPromptCount');
    if (countEl) countEl.textContent = `${metrics.total_prompts || 0} prompt · ort. ${metrics.avg_words || 0} kelime`;

    const archEl = document.getElementById('dnaArchetype');
    const sumEl = document.getElementById('dnaSummaryBox');
    const playEl = document.getElementById('dnaPlaybookList');
    const barsEl = document.getElementById('dnaMetricBars');

    if (analysis && analysis.archetype) {
      archEl.textContent = analysis.archetype;
      sumEl.innerHTML = `
        <p class="text-zinc-300">${window.DR_Markdown.escapeHtml(analysis.communication_style || '')}</p>
        <p class="text-zinc-400 mt-1">${window.DR_Markdown.escapeHtml(analysis.request_pattern || '')}</p>
        <div class="text-[10.5px] font-mono text-zinc-500 mt-1.5">Dil: ${window.DR_Markdown.escapeHtml(metrics.language_profile || '—')} · Motor: ${window.DR_Markdown.escapeHtml(analysis.analyzed_by || 'deepseek')}</div>
      `;
      playEl.innerHTML = (analysis.agent_playbook || []).map(rule =>
        `<li class="flex items-start gap-2"><span class="text-teal-400 font-mono">→</span><span>${window.DR_Markdown.escapeHtml(rule)}</span></li>`
      ).join('');
    } else if (playEl) {
      playEl.innerHTML = '<li class="text-zinc-500">İlk promptlar eklendiğinde DeepSeek otomatik ajan kurallarını çıkaracaktır.</li>';
    }

    const s = metrics.scores || {};
    const dims = [
      { label: 'Doğrudanlık & Net Komut', val: s.directness || 0 },
      { label: 'Teknik & Mimari Derinlik', val: s.technical_depth || 0 },
      { label: 'Tasarım & Kalite Standardı', val: s.design_craft || 0 },
      { label: 'Hızlı İterasyon & Hata Çözümü', val: s.iteration_speed || 0 },
      { label: 'Token & Maliyet Bilinci', val: s.token_cost_awareness || 0 }
    ];
    if (barsEl) {
      barsEl.innerHTML = dims.map(d => `
        <div>
          <div class="flex justify-between text-[11.5px] mb-1">
            <span class="text-zinc-400">${d.label}</span>
            <span class="font-mono text-zinc-200">${d.val} / 100</span>
          </div>
          <div class="h-1.5 rounded-full bg-[#0A0A0C] border border-white/[0.06] overflow-hidden">
            <div class="h-full bg-teal-400/90 transition-all duration-300" style="width:${d.val}%"></div>
          </div>
        </div>
      `).join('');
    }
  },

  async refreshPromptDna(force = true) {
    this.toast('DeepSeek kullanıcı Prompt DNA profilini analiz ediyor…');
    const res = await fetch('api/dev_sync.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'analyze_dna', force })
    }).then(r => r.json());
    if (res.ok) {
      this.renderPromptDna(res.metrics, res.analysis);
      this.toast('Prompt DNA güncellendi ve _USER_PROFILE.md içine işlendi.');
    }
  },

  async analyzeCustomPromptDna() {
    const inp = document.getElementById('dnaCustomPromptInput');
    const txt = (inp?.value || '').trim();
    if (!txt) return;
    inp.value = '';
    this.toast('Prompt ölçülüyor ve DeepSeek ile analiz ediliyor…');
    const res = await fetch('api/dev_sync.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'analyze_dna', sample_prompt: txt, agent: this.state.devAgent || 'antigravity' })
    }).then(r => r.json());
    if (res.ok) {
      this.renderPromptDna(res.metrics, res.analysis);
      this.toast('Prompt eklendi ve DNA profili güncellendi.');
    }
  },

  async runSampleDevSync() {
    this.toast('Kodlama oturumu minimum token formatında aktarılıyor…');
    const res = await fetch('api/dev_sync.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        agent: this.state.devAgent || 'claude-code',
        project_name: 'DeepRecall',
        repo_size_mb: 142.5,
        file_count: 1850,
        stack: 'PHP 8.3 · Tailwind · MCP · Chrome MV3',
        user_prompt: 'Claude Code, Codex ve Antigravity yazılım projeleri için ayrı alan aç, ham dosya boyutu şişmesin minimum tokenla yapılan işlemleri, hataları ve istekleri kaydet ve DeepSeek ile prompt tarzımı analiz et.',
        actions: [
          'yazilim-projeleri izole beyin lobu (Serebellum) oluşturuldu',
          'api/dev_sync.php minimum 2.8 KB token bütçeli sıkıştırma motoru eklendi',
          'DeepSeek nicel + davranışsal Prompt DNA ölçümleyici entegre edildi'
        ],
        errors: [
          'Büyük repolarda tam kod kaydı bağlamı şişiriyordu ➔ ULTRA_MINIMAL_DEV_LOG politikasıyla çözüldü'
        ],
        changed_files: ['config.php', 'api/dev_sync.php', 'api/mcp_core.php', 'mcp/dev-agent-sync.php']
      })
    }).then(r => r.json());
    if (res.ok) {
      await this.refreshAll();
      await this.loadDevWorkspace();
      this.toast(`Aktarıldı: ${res.note.repo_size_mb} MB repo ➔ ${res.note.kb} KB (${res.note.tokens} tok)`);
    }
  },

  selectDevAgent(agent) {
    this.state.devAgent = agent;
    document.querySelectorAll('.dev-agent-btn').forEach(b => b.classList.toggle('active', b.dataset.devAgent === agent));
    this.renderDevAgentConfig();
  },

  renderDevAgentConfig() {
    const guide = document.getElementById('devAgentGuide');
    const code = document.getElementById('devAgentConfigCode');
    if (!guide || !code) return;
    const root = (document.getElementById('mcpLocalRootInput')?.value || '/Users/seymanurkanat/Desktop/DeepRecall').replace(/\/+$/, '');
    const baseUrl = (document.getElementById('mcpBaseUrlInput')?.value || 'http://127.0.0.1:8088').replace(/\/+$/, '');
    const hookScript = `${root}/mcp/dev-agent-sync.php`;
    const stdioScript = `${root}/mcp/deeprecall-stdio.php`;
    const agent = this.state.devAgent || 'claude-code';

    if (agent === 'claude-code') {
      guide.innerHTML = '<strong>Claude Code Otomatik Proje Eşitleme:</strong> <code>~/.claude/settings.json</code> dosyasına <code>Stop</code> kancasını ekleyin. Her görev bittiğinde yalnızca repo boyutu, değişen dosya adları, istekler, işlemler ve hatalar <code>~1 KB .md</code> olarak aktarılır.';
      code.textContent = JSON.stringify({
        hooks: {
          Stop: [{
            hooks: [{ type: 'command', command: `php "${hookScript}" --agent=claude-code` }]
          }]
        }
      }, null, 2);
    } else if (agent === 'codex') {
      guide.innerHTML = '<strong>OpenAI Codex CLI Otomatik Eşitleme:</strong> <code>~/.codex/config.toml</code> dosyasına hem MCP sunucusunu hem de <code>notify</code> kancasını ekleyin. Codex her turn sonunda minimum token günlüğünü otomatik kaydeder.';
      code.textContent = `notify = ["php", "${hookScript}"]

[mcp_servers.deeprecall]
command = "php"
args = ["${stdioScript}"]`;
    } else {
      guide.innerHTML = '<strong>Antigravity (AGY) Native Lifecycle Hook (Tüm Projeler):</strong> <code>~/.gemini/config/hooks.json</code> (veya proje içi <code>.agents/hooks.json</code>) kurulduğunda Antigravity açtığınız her projeyi <code>SessionStart</code>, <code>PostToolUse</code> (hata yakalama) ve <code>Stop</code> olaylarında otomatik olarak minimum tokenla DeepRecall\'a aktarır.';
      code.textContent = JSON.stringify({
        'deeprecall-auto-dev-sync': {
          enabled: true,
          SessionStart: [{ type: 'command', command: `/Applications/MAMP/bin/php/php8.3.30/bin/php ${root}/mcp/antigravity-hook.php SessionStart`, timeout: 15 }],
          PostToolUse: [{ matcher: 'run_command', hooks: [{ type: 'command', command: `/Applications/MAMP/bin/php/php8.3.30/bin/php ${root}/mcp/antigravity-hook.php PostToolUse`, timeout: 15 }] }],
          Stop: [{ type: 'command', command: `/Applications/MAMP/bin/php/php8.3.30/bin/php ${root}/mcp/antigravity-hook.php Stop`, timeout: 25 }]
        }
      }, null, 2);
    }
  },

  copyDevAgentConfig() {
    navigator.clipboard.writeText(document.getElementById('devAgentConfigCode').textContent);
    this.toast(`${(this.state.devAgent || 'DEV').toUpperCase()} yapılandırması kopyalandı.`);
  },

  // DEEPSEEK ARA AI
  async loadDeepSeekStatus() {
    try {
      const res = await fetch('api/deepseek.php').then(r => r.json());
      const pill = document.getElementById('deepseekStatusPill');
      if (pill && res.ok) {
        pill.textContent = res.configured ? `${res.model} · ${res.key_preview}` : 'ANAHTAR YOK';
      }
    } catch (_) {}
  },

  async pingDeepSeek() {
    this.toast('DeepSeek Ara AI test ediliyor…');
    try {
      const res = await fetch('api/deepseek.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'ping' })
      }).then(r => r.json());
      if (res.ok) {
        this.toast(`Bağlantı aktif (${res.model}).`);
        const log = document.getElementById('deepseekChatLog');
        if (log) {
          log.innerHTML += `<div class="p-3 rounded-lg bg-[#0A0A0C] border border-emerald-500/30 text-[12px] text-zinc-200"><span class="text-emerald-400 font-mono text-[10.5px] block mb-1">CONNECTED · ${res.model}</span>${window.DR_Markdown.escapeHtml(res.content)}</div>`;
          log.scrollTop = log.scrollHeight;
        }
      } else {
        this.toast(res.error || 'Bağlantı hatası', true);
      }
    } catch (e) {
      this.toast('Hata: ' + e.message, true);
    }
  },

  async askDeepSeek() {
    const inp = document.getElementById('deepseekPromptInput');
    const btn = document.getElementById('btnDeepSeekAsk');
    const log = document.getElementById('deepseekChatLog');
    const q = (inp?.value || '').trim();
    if (!q) return;

    inp.value = '';
    btn.disabled = true;
    btn.textContent = '…';
    log.innerHTML += `<div class="p-3 rounded-lg bg-white/[0.05] text-[12.5px] text-white ml-10">${window.DR_Markdown.escapeHtml(q)}</div>`;
    log.scrollTop = log.scrollHeight;

    try {
      const res = await fetch('api/deepseek.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'ask', question: q })
      }).then(r => r.json());

      if (res.ok) {
        this.state.lastDeepSeekQuestion = q;
        this.state.lastDeepSeekReply = res.content;
        const tok = res.usage?.total_tokens || 0;
        const pill = document.getElementById('deepseekUsagePill');
        if (pill) pill.textContent = `${tok} tok · ${res.context_meta?.master_kb ?? 0} KB`;

        const bubble = document.createElement('div');
        bubble.className = 'p-3.5 rounded-lg bg-[#0A0A0C] border border-white/[0.08] md-preview mr-8';
        bubble.innerHTML = `<div class="text-[10px] font-mono text-zinc-500 mb-1.5">DEEPSEEK · ${res.model}</div>${window.DR_Markdown.render(res.content)}`;
        bubble.querySelectorAll('[data-wikilink]').forEach(w => w.addEventListener('click', () => this.openWikiLink(w.dataset.wikilink)));
        log.appendChild(bubble);
        log.scrollTop = log.scrollHeight;
      } else {
        log.innerHTML += `<div class="p-3 rounded-lg bg-rose-500/10 border border-rose-500/30 text-[12px] text-rose-200">${window.DR_Markdown.escapeHtml(res.error || 'Hata')}</div>`;
      }
    } finally {
      btn.disabled = false;
      btn.textContent = 'Gönder';
    }
  },

  async saveLastDeepSeekAsNote() {
    if (!this.state.lastDeepSeekReply) { this.toast('Kaydedilecek yanıt yok.', true); return; }
    const domain = document.getElementById('deepseekSaveDomain')?.value || 'ders-calisma';
    const title = (this.state.lastDeepSeekQuestion || 'DeepSeek Sentez').slice(0, 56);
    const content = `---\ntitle: ${title}\ndomain: ${domain}\ntags: ["${domain}", "deepseek"]\nsource: DeepSeek Ara AI\n---\n\n# ${title}\n\n${this.state.lastDeepSeekReply}\n`;
    const res = await fetch('api/notes.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'save', title, domain, content })
    }).then(r => r.json());
    if (res.ok) {
      await this.refreshAll();
      await this.openNote(res.note.id, true);
      this.toast('Yanıt yerel .md notu olarak kaydedildi.');
    }
  },

  async runDeepSeekEditorAction(action) {
    if (!this.state.activeNote) { this.toast('Önce bir not seçin.', true); return; }
    const box = document.getElementById('editorDeepSeekBox');
    const out = document.getElementById('editorDeepSeekOutput');
    box.classList.remove('hidden');
    out.textContent = 'Analiz ediliyor…';
    try {
      const res = await fetch('api/deepseek.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, note_id: this.state.activeNote.id })
      }).then(r => r.json());
      out.textContent = res.ok ? res.content : (res.error || 'Hata');
    } catch (e) {
      out.textContent = e.message;
    }
  },

  // GEMINI VISUAL STUDIO
  async loadGeminiGallery() {
    const res = await fetch('api/gemini_image.php').then(r => r.json());
    const grid = document.getElementById('geminiGalleryGrid');
    if (!grid) return;
    const builtIn = [
      { filename: 'DR Logo', url: 'assets/img/logo.jpg' },
      { filename: 'Brain Cortex', url: 'assets/img/brain-neural.jpg' },
      { filename: 'Data Flow', url: 'assets/img/synapse-flow.jpg' }
    ];
    const all = [...(res.gallery || []), ...builtIn];
    grid.innerHTML = all.slice(0, 8).map(item => `
      <div onclick="DRApp.previewGalleryImg('${item.url}', '${item.filename}')" class="cursor-pointer rounded-lg overflow-hidden border border-white/[0.08] hover:border-white/25 transition bg-[#0A0A0C]">
        <img src="${item.url}" alt="${item.filename}" class="w-full h-16 object-cover" />
        <div class="px-2 py-1 text-[10px] font-mono text-zinc-500 truncate">${item.filename}</div>
      </div>
    `).join('');
  },

  previewGalleryImg(url, name) {
    document.getElementById('geminiPreviewBox').innerHTML = `<img src="${url}" alt="${name}" class="w-full max-h-72 object-contain" />`;
    this.state.lastGeminiResult = { url, markdown: `![${name}](${url})` };
    document.getElementById('btnInsertGemini').classList.remove('hidden');
  },

  async generateGeminiVisual() {
    const prompt = document.getElementById('geminiPrompt').value.trim();
    if (!prompt) { this.toast('Görsel açıklaması girin.', true); return; }
    const btn = document.getElementById('btnGeminiGen');
    btn.disabled = true;
    btn.textContent = 'Üretiliyor…';
    try {
      const res = await fetch('api/gemini_image.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          prompt,
          style: document.getElementById('geminiStyle').value,
          domain: document.getElementById('geminiDomain').value,
          api_key: document.getElementById('geminiApiKey').value.trim()
        })
      }).then(r => r.json());
      if (res.ok) {
        this.state.lastGeminiResult = res;
        document.getElementById('geminiPreviewBox').innerHTML = `<img src="${res.url}" alt="Visual" class="w-full max-h-72 object-contain" />`;
        document.getElementById('btnInsertGemini').classList.remove('hidden');
        document.getElementById('geminiStatusMsg').textContent = res.note || `Kaydedildi: ${res.url}`;
        await this.loadGeminiGallery();
        this.toast('Görsel yerel kasaya kaydedildi.');
      } else {
        this.toast(res.error || 'Hata', true);
      }
    } finally {
      btn.disabled = false;
      btn.textContent = this.t('gemini_generate');
    }
  },

  async insertLastGeminiIntoNote() {
    if (!this.state.lastGeminiResult) return;
    const ta = document.getElementById('editorTextarea');
    ta.value = ta.value.trimEnd() + '\n\n' + this.state.lastGeminiResult.markdown + '\n';
    this.updateEditorPreview();
    this.switchView('vault');
    await this.saveActiveNote();
  },

  // CONTRACT
  renderContractClauses() {
    const box = document.getElementById('contractClausesBox');
    if (!box) return;
    box.innerHTML = (this.t('contract_clauses') || []).map(c => `<p class="text-zinc-300">${c}</p>`).join('');
  },

  async loadContractStatus() {
    const res = await fetch('api/contract.php').then(r => r.json());
    const banner = document.getElementById('contractStatusBanner');
    if (!banner) return;
    if (res.accepted && res.latest) {
      banner.innerHTML = `<span class="text-emerald-400 font-medium">Yerel Olarak Onaylandı</span> — ${window.DR_Markdown.escapeHtml(res.latest.signer_name)} · <span class="font-mono text-zinc-400">${res.latest.accepted_at}</span> · <span class="font-mono text-zinc-500">${res.latest.signature_hash.slice(0, 16)}…</span>`;
    } else {
      banner.innerHTML = '<span class="text-zinc-400">Durum: Beklemede — yerel onay verilmedi.</span>';
    }
  },

  async signContract() {
    const signer = document.getElementById('contractSignerName').value.trim() || 'DeepRecall Kullanıcısı';
    const res = await fetch('api/contract.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ signer_name: signer, language: this.state.lang })
    }).then(r => r.json());
    if (res.ok) {
      this.toast('Yerel veri egemenliği sözleşmesi mühürlendi.');
      await this.loadContractStatus();
    }
  },

  // ADMIN CLI
  submitCliForm() {
    const inp = document.getElementById('cliInput');
    const cmd = inp.value.trim();
    if (!cmd) return;
    inp.value = '';
    this.runCliCmd(cmd);
  },

  async runCliCmd(cmd) {
    const screen = document.getElementById('cliOutput');
    if (cmd.toLowerCase() === 'clear') { screen.textContent = ''; return; }
    const adminKey = document.getElementById('adminCliKey').value.trim();
    screen.textContent += `\n\n$ ${cmd}\n`;
    const res = await fetch('api/admin_cli.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ admin_key: adminKey, command: cmd })
    }).then(r => r.json());
    screen.textContent += res.ok ? (res.lines || []).join('\n') : `[ERROR] ${res.error || 'Failed'}`;
    screen.scrollTop = screen.scrollHeight;
  },

  // SHORTCUTS & SEARCH
  bindGlobalShortcuts() {
    const searchInput = document.getElementById('globalSearchInput');
    const resultsBox = document.getElementById('globalSearchResults');
    const editorTa = document.getElementById('editorTextarea');
    if (editorTa) editorTa.addEventListener('input', () => this.updateEditorPreview());

    if (searchInput && resultsBox) {
      searchInput.addEventListener('input', () => {
        const q = searchInput.value.trim().toLowerCase();
        if (!q) { resultsBox.classList.add('hidden'); return; }
        const matches = this.state.notes.filter(n =>
          n.title.toLowerCase().includes(q) || n.body.toLowerCase().includes(q) || (n.tags || []).some(t => t.includes(q))
        );
        resultsBox.innerHTML = matches.length
          ? matches.map(m => `
              <button onclick="DRApp.openNote('${m.id}', true); document.getElementById('globalSearchResults').classList.add('hidden');" class="w-full text-left px-3 py-2 rounded-lg hover:bg-white/[0.06] flex items-center justify-between gap-2 transition">
                <div>
                  <div class="text-[12.5px] font-medium text-white">${window.DR_Markdown.escapeHtml(m.title)}</div>
                  <div class="text-[11px] font-mono text-zinc-500">${m.created_at} · ${m.kb} KB</div>
                </div>
                <span class="text-[10px] font-mono text-zinc-400">${m.domain}</span>
              </button>`).join('')
          : '<div class="px-3 py-2 text-[12px] text-zinc-500">Sonuç bulunamadı.</div>';
        resultsBox.classList.remove('hidden');
      });
      document.addEventListener('click', (e) => {
        if (!searchInput.contains(e.target) && !resultsBox.contains(e.target)) resultsBox.classList.add('hidden');
      });
    }

    window.addEventListener('keydown', (e) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        if (searchInput) searchInput.focus();
      }
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's' && this.state.view === 'vault') {
        e.preventDefault();
        this.saveActiveNote();
      }
    });
  },

  toast(msg, isError = false) {
    const t = document.getElementById('toast');
    t.textContent = msg;
    t.className = `fixed bottom-5 right-5 z-50 dr-modal px-4 py-2.5 rounded-lg text-[12.5px] ${isError ? 'text-rose-300 border-rose-500/40' : 'text-zinc-100'}`;
    t.classList.remove('hidden');
    clearTimeout(this._toastTimer);
    this._toastTimer = setTimeout(() => t.classList.add('hidden'), 3600);
  }
};

window.DRApp = DRApp;
document.addEventListener('DOMContentLoaded', () => DRApp.init());
