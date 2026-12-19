/**
 * DeepRecall Architectural Brain, Synapse & Data-Flow Visualization Engine
 * Crafted with restraint: crisp dot-matrix obsidian canvas, hairline vectors,
 * understated anatomical cortex regions, and Stripe/Vercel-grade Data Flow schematics.
 */

class DeepRecallBrainEngine {
  constructor(canvas, options = {}) {
    this.canvas = canvas;
    this.ctx = canvas.getContext('2d');
    this.onSelectNode = options.onSelectNode || (() => {});
    this.onOpenNote = options.onOpenNote || (() => {});
    this.getLang = options.getLang || (() => 'tr');
    this.getStudyModel = options.getStudyModel || (() => 'analytical');

    this.mode = 'brain'; // 'brain' | 'flow' | 'graph'
    this.nodes = [];
    this.edges = [];
    this.domains = {};
    this.dataFlowStats = {};
    this.filterDomain = 'all';
    this.highlightLobe = null;
    this.hoveredNode = null;
    this.selectedNode = null;
    this.draggingNode = null;
    this.showBackdrop = true;

    this.pulses = [];
    this.flowPackets = [];
    this.burstMultiplier = 1;
    this.time = 0;

    this.brainImg = new Image();
    this.brainImgLoaded = false;
    this.brainImg.onload = () => { this.brainImgLoaded = true; };
    this.brainImg.src = 'assets/img/brain-neural.jpg';

    this.width = 900;
    this.height = 560;
    this.dpr = Math.min(window.devicePixelRatio || 1, 2);

    this._bindEvents();
    this.resize();
    this._loop = this._loop.bind(this);
    this.rafId = requestAnimationFrame(this._loop);
  }

  setData(graphData) {
    this.domains = graphData.domains || {};
    this.dataFlowStats = graphData.data_flow || {};
    const prevPositions = new Map(this.nodes.map(n => [n.id, { fx: n.fx, fy: n.fy }]));

    this.nodes = (graphData.nodes || []).map((n, idx) => {
      const old = prevPositions.get(n.id);
      const angle = (idx / Math.max(1, graphData.nodes.length)) * Math.PI * 2;
      return {
        ...n,
        x: this.width * (n.brain_x || 0.5),
        y: this.height * (n.brain_y || 0.5),
        fx: old ? old.fx : this.width * 0.5 + Math.cos(angle) * 155,
        fy: old ? old.fy : this.height * 0.5 + Math.sin(angle) * 125,
        vx: 0,
        vy: 0,
        radius: Math.min(14, 7 + (n.links_count || 0) * 1.4 + (n.append_count || 0) * 0.6)
      };
    });

    this.edges = graphData.edges || [];
    this._seedPulses();
    this._seedFlowPackets();
  }

  setMode(mode) {
    this.mode = mode;
    if (mode === 'flow') {
      this.triggerFlowBurst();
    }
  }

  setFilterDomain(domain) {
    this.filterDomain = domain || 'all';
  }

  setHighlightLobe(lobe) {
    this.highlightLobe = lobe;
  }

  triggerFlowBurst() {
    this.burstMultiplier = 2.1;
    const palette = ['#A1A1AA', '#7C5CFC', '#38BDF8', '#34D399'];
    for (let i = 0; i < 14; i++) {
      this.flowPackets.push({
        stage: 0,
        t: Math.random() * 0.15,
        speed: 0.008 + Math.random() * 0.005,
        lane: i % Math.max(1, Math.min(4, this.nodes.length || 3)),
        color: palette[i % palette.length],
        burst: true
      });
    }
    for (let i = 0; i < Math.min(12, this.edges.length * 2); i++) {
      const e = this.edges[i % this.edges.length];
      if (!e) continue;
      this.pulses.push({
        source: e.source,
        target: e.target,
        t: Math.random() * 0.2,
        speed: 0.01 + Math.random() * 0.006,
        color: '#E4E4E7',
        size: 2.8,
        once: true
      });
    }
    setTimeout(() => { this.burstMultiplier = 1; }, 2000);
  }

  resize() {
    if (!this.canvas || !this.canvas.parentElement) return;
    const rect = this.canvas.parentElement.getBoundingClientRect();
    this.width = Math.max(320, Math.floor(rect.width));
    this.height = Math.max(420, Math.floor(rect.height));
    this.canvas.width = Math.floor(this.width * this.dpr);
    this.canvas.height = Math.floor(this.height * this.dpr);
    this.canvas.style.width = `${this.width}px`;
    this.canvas.style.height = `${this.height}px`;
    this.ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);
  }

  _seedPulses() {
    this.pulses = [];
    this.edges.forEach((e, i) => {
      this.pulses.push({
        source: e.source,
        target: e.target,
        t: (i * 0.29) % 1,
        speed: 0.003 + (e.weight * 0.002),
        color: e.type === 'wikilink' ? '#C4B5FD' : '#71717A',
        size: e.type === 'wikilink' ? 2.4 : 1.7,
        once: false
      });
    });
  }

  _seedFlowPackets() {
    this.flowPackets = [];
    const colors = ['#A78BFA', '#38BDF8', '#34D399', '#E4E4E7'];
    for (let i = 0; i < 16; i++) {
      this.flowPackets.push({
        stage: i % 4,
        t: Math.random(),
        speed: 0.004 + Math.random() * 0.0025,
        lane: i % 4,
        color: colors[i % colors.length],
        burst: false
      });
    }
  }

  _bindEvents() {
    window.addEventListener('resize', () => this.resize());
    const getPos = (e) => {
      const rect = this.canvas.getBoundingClientRect();
      return { x: e.clientX - rect.left, y: e.clientY - rect.top };
    };
    this.canvas.addEventListener('mousemove', (e) => {
      const { x, y } = getPos(e);
      if (this.draggingNode && this.mode === 'graph') {
        this.draggingNode.fx = x;
        this.draggingNode.fy = y;
        return;
      }
      const hit = this._hitTestNode(x, y);
      this.hoveredNode = hit;
      this.canvas.style.cursor = hit ? 'pointer' : 'default';
    });
    this.canvas.addEventListener('mousedown', (e) => {
      const { x, y } = getPos(e);
      const hit = this._hitTestNode(x, y);
      if (hit) {
        this.selectedNode = hit;
        this.onSelectNode(hit);
        if (this.mode === 'graph') this.draggingNode = hit;
      }
    });
    this.canvas.addEventListener('dblclick', (e) => {
      const { x, y } = getPos(e);
      const hit = this._hitTestNode(x, y);
      if (hit) this.onOpenNote(hit.id);
    });
    window.addEventListener('mouseup', () => { this.draggingNode = null; });
  }

  _hitTestNode(mx, my) {
    if (this.mode === 'flow') {
      for (const n of this.nodes) {
        if (n._flowX !== undefined) {
          const dx = mx - n._flowX;
          const dy = my - n._flowY;
          if (dx * dx + dy * dy <= 20 * 20) return n;
        }
      }
      return null;
    }
    for (let i = this.nodes.length - 1; i >= 0; i--) {
      const n = this.nodes[i];
      const dx = mx - n.x;
      const dy = my - n.y;
      if (dx * dx + dy * dy <= (n.radius + 9) * (n.radius + 9)) return n;
    }
    return null;
  }

  _loop() {
    this.time += 0.016;
    try {
      this._render();
    } catch (err) {
      console.error('DeepRecall Canvas render error:', err);
    }
    this.rafId = requestAnimationFrame(this._loop);
  }

  _render() {
    const ctx = this.ctx;
    const w = this.width;
    const h = this.height;

    // Pure Carbon Obsidian Canvas (Obsidian / Linear / Figma Canvas aesthetic)
    ctx.fillStyle = '#0A0A0C';
    ctx.fillRect(0, 0, w, h);

    // Subtle precision dot-matrix grid
    ctx.fillStyle = 'rgba(255, 255, 255, 0.06)';
    const gap = 28;
    for (let x = gap / 2; x < w; x += gap) {
      for (let y = gap / 2; y < h; y += gap) {
        ctx.fillRect(x, y, 1, 1);
      }
    }

    if (this.mode === 'brain') {
      this._renderBrainCortexMode(ctx, w, h);
    } else if (this.mode === 'flow') {
      this._renderDataFlowMode(ctx, w, h);
    } else {
      this._renderForceGraphMode(ctx, w, h);
    }
  }

  _renderBrainCortexMode(ctx, w, h) {
    const brainW = Math.min(w * 0.78, h * 1.38);
    const brainH = brainW * 0.5625;
    const bx0 = (w - brainW) / 2;
    const by0 = (h - brainH) / 2 + 8;

    // Understated monochrome-tinted crystalline brain silhouette
    if (this.showBackdrop && this.brainImgLoaded) {
      ctx.save();
      ctx.globalAlpha = 0.28;
      ctx.globalCompositeOperation = 'screen';
      ctx.drawImage(this.brainImg, bx0, by0, brainW, brainH);
      ctx.restore();
    }

    const lang = this.getLang();
    const lobeMap = [
      { key: 'prefrontal', domain: 'tez-yazma', cx: 0.26, cy: 0.43, rx: 0.10, ry: 0.13, callX: 0.13, callY: 0.16 },
      { key: 'parietal', domain: 'ders-calisma', cx: 0.54, cy: 0.28, rx: 0.13, ry: 0.10, callX: 0.50, callY: 0.08 },
      { key: 'occipital', domain: 'makale-yazma', cx: 0.73, cy: 0.46, rx: 0.10, ry: 0.13, callX: 0.87, callY: 0.17 },
      { key: 'broca', domain: 'ingilizce-calisma', cx: 0.35, cy: 0.62, rx: 0.09, ry: 0.09, callX: 0.13, callY: 0.87 },
      { key: 'temporal', domain: 'kisiler-gunluk-hayat', cx: 0.50, cy: 0.61, rx: 0.12, ry: 0.09, callX: 0.50, callY: 0.90 },
      { key: 'cerebellum', domain: 'yazilim-projeleri', cx: 0.65, cy: 0.75, rx: 0.10, ry: 0.07, callX: 0.86, callY: 0.86 }
    ];

    lobeMap.forEach((lb) => {
      const dom = this.domains[lb.domain];
      if (!dom) return;
      const isHighlighted = this.highlightLobe === lb.key || this.filterDomain === lb.domain;
      const cx = bx0 + brainW * lb.cx;
      const cy = by0 + brainH * lb.cy;
      const rx = brainW * lb.rx;
      const ry = brainH * lb.ry;

      ctx.save();
      // Restrained hairline cortical boundary
      ctx.strokeStyle = isHighlighted ? dom.color : 'rgba(255, 255, 255, 0.11)';
      ctx.lineWidth = isHighlighted ? 1.4 : 0.9;
      ctx.setLineDash([3, 4]);
      ctx.beginPath();
      ctx.ellipse(cx, cy, rx * 0.85, ry * 0.85, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.setLineDash([]);

      if (isHighlighted) {
        const rg = ctx.createRadialGradient(cx, cy, 4, cx, cy, Math.max(rx, ry));
        rg.addColorStop(0, dom.color + '26');
        rg.addColorStop(1, 'rgba(0,0,0,0)');
        ctx.fillStyle = rg;
        ctx.beginPath();
        ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
        ctx.fill();
      }

      const labelTitle = dom[`label_${lang}`] || dom.label_tr;
      const lobeSub = (dom[`lobe_${lang}`] || dom.lobe_tr).split('(')[0].trim();
      const callX = w * lb.callX;
      const callY = h * lb.callY;

      // Architectural hairline leader
      ctx.strokeStyle = isHighlighted ? dom.color + '99' : 'rgba(255, 255, 255, 0.10)';
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.lineTo(callX, callY);
      ctx.stroke();

      // Anchor point on lobe
      ctx.fillStyle = isHighlighted ? dom.color : 'rgba(255,255,255,0.28)';
      ctx.beginPath();
      ctx.arc(cx, cy, 2.2, 0, Math.PI * 2);
      ctx.fill();

      // Minimal monochrome callout tag
      ctx.font = '500 11px "SF Pro Text", -apple-system, sans-serif';
      const titleW = ctx.measureText(labelTitle).width;
      ctx.font = '400 9.5px "SF Mono", monospace';
      const subW = ctx.measureText(lobeSub).width;
      const pillW = Math.max(titleW, subW) + 28;
      const pillH = 34;
      const px = Math.max(14, Math.min(w - pillW - 14, callX - pillW / 2));
      const py = Math.max(14, Math.min(h - pillH - 14, callY - pillH / 2));

      ctx.fillStyle = isHighlighted ? '#1A1A1F' : 'rgba(16, 16, 19, 0.90)';
      ctx.strokeStyle = isHighlighted ? dom.color : 'rgba(255, 255, 255, 0.09)';
      ctx.lineWidth = 1;
      this._roundRect(ctx, px, py, pillW, pillH, 7);
      ctx.fill();
      ctx.stroke();

      ctx.fillStyle = dom.color;
      ctx.beginPath();
      ctx.arc(px + 10, py + 12, 2.8, 0, Math.PI * 2);
      ctx.fill();

      ctx.fillStyle = '#F4F4F5';
      ctx.font = '500 11px "SF Pro Text", -apple-system, sans-serif';
      ctx.fillText(labelTitle, px + 18, py + 15);

      ctx.fillStyle = '#71717A';
      ctx.font = '400 9.5px "SF Mono", monospace';
      ctx.fillText(lobeSub, px + 18, py + 27);
      ctx.restore();
    });

    // Empty-vault calm watermark hint
    if (this.nodes.length === 0) {
      ctx.save();
      ctx.fillStyle = 'rgba(255, 255, 255, 0.48)';
      ctx.font = '500 12px "SF Pro Text", -apple-system, sans-serif';
      const emptyTxt = lang === 'en'
        ? 'Vault ready — add a note, upload a document, or chat in Claude/GPT/Antigravity/Gemini to populate synapses.'
        : (lang === 'de'
          ? 'Tresor bereit — Notiz hinzufügen oder per MCP-Agent synchronisieren.'
          : 'Kasa hazır — yeni not ekleyin, dosya yükleyin veya bağlı MCP ajanınızla (Claude/GPT/AGY/Gemini) sohbet edin.');
      const tw = ctx.measureText(emptyTxt).width;
      ctx.fillText(emptyTxt, Math.max(20, (w - Math.min(tw, w - 40)) / 2), h - 22, w - 40);
      ctx.restore();
    }

    this.nodes.forEach((n, idx) => {
      const targetX = bx0 + brainW * (n.brain_x || 0.5) + Math.sin(this.time * 0.7 + idx) * 1.8;
      const targetY = by0 + brainH * (n.brain_y || 0.5) + Math.cos(this.time * 0.6 + idx) * 1.8;
      n.x += (targetX - n.x) * 0.12;
      n.y += (targetY - n.y) * 0.12;
    });

    this._renderSynapsesAndNodes(ctx);
  }

  _renderForceGraphMode(ctx, w, h) {
    const kRepel = 5200;
    const kSpring = 0.008;
    const restLen = 148;
    const nodeById = new Map(this.nodes.map(n => [n.id, n]));

    for (let i = 0; i < this.nodes.length; i++) {
      const a = this.nodes[i];
      if (a === this.draggingNode) continue;
      a.vx += (w * 0.5 - a.fx) * 0.002;
      a.vy += (h * 0.5 - a.fy) * 0.002;
      for (let j = i + 1; j < this.nodes.length; j++) {
        const b = this.nodes[j];
        let dx = a.fx - b.fx;
        let dy = a.fy - b.fy;
        let dist2 = dx * dx + dy * dy + 1;
        let dist = Math.sqrt(dist2);
        let force = kRepel / dist2;
        let fx = (dx / dist) * force * 0.015;
        let fy = (dy / dist) * force * 0.015;
        a.vx += fx; a.vy += fy;
        if (b !== this.draggingNode) { b.vx -= fx; b.vy -= fy; }
      }
    }

    this.edges.forEach(e => {
      const a = nodeById.get(e.source);
      const b = nodeById.get(e.target);
      if (!a || !b) return;
      const dx = b.fx - a.fx;
      const dy = b.fy - a.fy;
      const dist = Math.sqrt(dx * dx + dy * dy) || 1;
      const diff = (dist - restLen) * kSpring * e.weight;
      const sx = (dx / dist) * diff;
      const sy = (dy / dist) * diff;
      if (a !== this.draggingNode) { a.vx += sx; a.vy += sy; }
      if (b !== this.draggingNode) { b.vx -= sx; b.vy -= sy; }
    });

    this.nodes.forEach(n => {
      if (n !== this.draggingNode) {
        n.vx *= 0.86; n.vy *= 0.86;
        n.fx = Math.max(60, Math.min(w - 60, n.fx + n.vx));
        n.fy = Math.max(60, Math.min(h - 60, n.fy + n.vy));
      }
      n.x = n.fx; n.y = n.fy;
    });

    this._renderSynapsesAndNodes(ctx);
  }

  _renderSynapsesAndNodes(ctx) {
    const nodeById = new Map(this.nodes.map(n => [n.id, n]));
    const activeNode = this.hoveredNode || this.selectedNode;
    const connectedIds = new Set();
    if (activeNode) {
      connectedIds.add(activeNode.id);
      this.edges.forEach(e => {
        if (e.source === activeNode.id) connectedIds.add(e.target);
        if (e.target === activeNode.id) connectedIds.add(e.source);
      });
    }

    // Crisp hairline synaptic edges
    this.edges.forEach((e, i) => {
      const a = nodeById.get(e.source);
      const b = nodeById.get(e.target);
      if (!a || !b) return;
      const isFocus = !activeNode || (e.source === activeNode.id || e.target === activeNode.id);
      const domainMatch = this.filterDomain === 'all' || a.domain === this.filterDomain || b.domain === this.filterDomain;
      const mx = (a.x + b.x) / 2 + ((i % 2 === 0 ? 1 : -1) * 16);
      const my = (a.y + b.y) / 2 - 12;
      e._mx = mx; e._my = my;

      ctx.save();
      ctx.strokeStyle = isFocus && activeNode ? '#C4B5FD' : 'rgba(255, 255, 255, 0.22)';
      ctx.globalAlpha = !domainMatch ? 0.06 : (isFocus ? (e.type === 'wikilink' ? 0.72 : 0.34) : 0.12);
      ctx.lineWidth = e.type === 'wikilink' ? (isFocus && activeNode ? 1.6 : 1.1) : 0.85;
      if (e.type === 'tag') ctx.setLineDash([3, 4]);
      ctx.beginPath();
      ctx.moveTo(a.x, a.y);
      ctx.quadraticCurveTo(mx, my, b.x, b.y);
      ctx.stroke();
      ctx.restore();
    });

    // Subtle precision light pulses
    for (let i = this.pulses.length - 1; i >= 0; i--) {
      const p = this.pulses[i];
      p.t += p.speed * this.burstMultiplier;
      if (p.t >= 1) {
        if (p.once) { this.pulses.splice(i, 1); continue; }
        p.t = 0;
      }
      const a = nodeById.get(p.source);
      const b = nodeById.get(p.target);
      const edge = this.edges.find(e => e.source === p.source && e.target === p.target);
      if (!a || !b || !edge) continue;
      const t = p.t;
      const omt = 1 - t;
      const px = omt * omt * a.x + 2 * omt * t * (edge._mx ?? (a.x + b.x) / 2) + t * t * b.x;
      const py = omt * omt * a.y + 2 * omt * t * (edge._my ?? (a.y + b.y) / 2) + t * t * b.y;

      ctx.save();
      ctx.fillStyle = '#FFFFFF';
      ctx.beginPath();
      ctx.arc(px, py, p.size * 0.75, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
    }

    // Precision Obsidian neuron nodes
    this.nodes.forEach((n) => {
      const isSelected = this.selectedNode && this.selectedNode.id === n.id;
      const isHovered = this.hoveredNode && this.hoveredNode.id === n.id;
      const isConnected = !activeNode || connectedIds.has(n.id);
      const domainMatch = this.filterDomain === 'all' || n.domain === this.filterDomain;
      const alpha = !domainMatch ? 0.16 : (isConnected ? 1 : 0.25);

      ctx.save();
      ctx.globalAlpha = alpha;

      ctx.fillStyle = '#141417';
      ctx.strokeStyle = isSelected || isHovered ? '#FFFFFF' : n.color;
      ctx.lineWidth = isSelected || isHovered ? 2 : 1.5;
      ctx.beginPath();
      ctx.arc(n.x, n.y, n.radius, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();

      ctx.fillStyle = n.color;
      ctx.beginPath();
      ctx.arc(n.x, n.y, n.radius * 0.42, 0, Math.PI * 2);
      ctx.fill();

      const shortTitle = n.title.length > 24 ? n.title.slice(0, 23) + '…' : n.title;
      ctx.font = (isHovered || isSelected ? '500' : '400') + ' 11px "SF Pro Text", -apple-system, sans-serif';
      const tw = ctx.measureText(shortTitle).width;
      const lx = n.x - tw / 2 - 7;
      const ly = n.y + n.radius + 7;

      ctx.fillStyle = isHovered || isSelected ? '#1C1C21' : 'rgba(16, 16, 19, 0.88)';
      ctx.strokeStyle = isHovered || isSelected ? 'rgba(255,255,255,0.28)' : 'rgba(255,255,255,0.08)';
      ctx.lineWidth = 1;
      this._roundRect(ctx, lx, ly, tw + 14, 20, 5);
      ctx.fill();
      ctx.stroke();

      ctx.fillStyle = '#F4F4F5';
      ctx.fillText(shortTitle, lx + 7, ly + 13.5);
      ctx.restore();
    });
  }

  /**
   * MODE 2: Clean Engineering Architecture Data-to-Synapse Pipeline
   * Responsive 5-stage horizontal schematic with zero clipping or text overlap.
   */
  _renderDataFlowMode(ctx, w, h) {
    const lang = this.getLang();
    const stats = this.dataFlowStats || {};
    const studyModel = this.getStudyModel();

    const marginX = Math.max(24, w * 0.04);
    const usableW = w - marginX * 2;
    const cardW = Math.min(148, Math.max(96, (usableW - 64) / 5));
    const gapX = (usableW - cardW * 5) / 4;

    const stages = [
      {
        step: '01',
        title: lang === 'en' ? 'Sources & Agents' : (lang === 'de' ? 'Quellen & Agenten' : 'Veri & Ajanlar'),
        metric: `${stats.raw_sources_mb ?? 0} MB`,
        sub: 'PDF · DOCX · Claude/GPT',
        color: '#E4E4E7'
      },
      {
        step: '02',
        title: lang === 'en' ? 'Markdown Core' : (lang === 'de' ? 'Markdown-Kern' : '.md Sıkıştırma'),
        metric: `${stats.md_vault_kb ?? 0} KB`,
        sub: `${stats.savings_percent ?? 0}% token reduction`,
        color: '#38BDF8'
      },
      {
        step: '03',
        title: lang === 'en' ? 'SHA-256 Verify' : (lang === 'de' ? 'SHA-256 Prüfung' : 'Doğruluk Kontrolü'),
        metric: 'SHA-256',
        sub: 'Integrity & Citations',
        color: '#34D399'
      },
      {
        step: '04',
        title: lang === 'en' ? 'DeepSeek AI' : (lang === 'de' ? 'DeepSeek KI' : 'DeepSeek Ara AI'),
        metric: studyModel,
        sub: 'Distill & [[WikiLink]]',
        color: '#7C5CFC'
      },
      {
        step: '05',
        title: lang === 'en' ? 'Synapse & MCP' : (lang === 'de' ? 'Synapse & MCP' : 'Sinaps & MCP'),
        metric: `${stats.node_count ?? 0} .md · ${stats.synapse_count ?? 0} link`,
        sub: 'Local-First Vault',
        color: '#FBBF24'
      }
    ].map((st, idx) => ({
      ...st,
      cardX: marginX + idx * (cardW + gapX),
      x: marginX + idx * (cardW + gapX) + cardW / 2
    }));

    const centerY = h * 0.46;
    const cardH = 112;

    // Clean editorial header
    ctx.save();
    ctx.fillStyle = '#F4F4F5';
    ctx.font = '600 14px "SF Pro Display", "SF Pro Text", -apple-system, sans-serif';
    const headerTxt = lang === 'en'
      ? 'Data ➔ Synapse Architecture Pipeline'
      : (lang === 'de' ? 'Daten ➔ Synapsen Architektur-Pipeline' : 'Veri ➔ Sinaps Veri Akışı Mimarisi');
    ctx.fillText(headerTxt, marginX, 34, usableW);

    ctx.fillStyle = '#71717A';
    ctx.font = '400 12px "SF Pro Text", -apple-system, sans-serif';
    const subHeader = lang === 'en'
      ? 'Every uploaded file or MCP agent message is distilled into ~1 KB Markdown, verified, linked via [[WikiLinks]], and stored locally.'
      : (lang === 'de'
        ? 'Jede Datei oder MCP-Nachricht wird in ~1 KB Markdown destilliert, geprüft und lokal gespeichert.'
        : 'Yüklenen her dosya veya bağlı ajandan (Claude/GPT/AGY/Gemini) gelen her bilgi ~1 KB .md düğümüne damıtılıp yerel kasaya bağlanır.');
    ctx.fillText(subHeader, marginX, 54, usableW);
    ctx.restore();

    // Draw crisp connector rails between stages
    for (let s = 0; s < stages.length - 1; s++) {
      const a = stages[s];
      const b = stages[s + 1];
      const x1 = a.cardX + cardW;
      const x2 = b.cardX;
      ctx.save();
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.14)';
      ctx.lineWidth = 1.25;
      ctx.beginPath();
      ctx.moveTo(x1, centerY);
      ctx.lineTo(x2, centerY);
      ctx.stroke();

      // Tiny directional chevron
      const mx = (x1 + x2) / 2;
      ctx.beginPath();
      ctx.moveTo(mx - 3, centerY - 3.5);
      ctx.lineTo(mx + 2, centerY);
      ctx.lineTo(mx - 3, centerY + 3.5);
      ctx.stroke();
      ctx.restore();
    }

    // Animate pinpoint telemetry pulses along connectors
    for (let i = this.flowPackets.length - 1; i >= 0; i--) {
      const pkt = this.flowPackets[i];
      pkt.t += pkt.speed * this.burstMultiplier;
      if (pkt.t >= 1) {
        pkt.t = 0;
        pkt.stage++;
        if (pkt.stage >= stages.length - 1) {
          if (pkt.burst) { this.flowPackets.splice(i, 1); continue; }
          pkt.stage = 0;
        }
      }
      const a = stages[pkt.stage];
      const b = stages[pkt.stage + 1];
      if (!a || !b) { pkt.stage = 0; continue; }
      const x1 = a.cardX + cardW;
      const x2 = b.cardX;
      const px = x1 + (x2 - x1) * pkt.t;

      ctx.save();
      ctx.fillStyle = pkt.color;
      ctx.beginPath();
      ctx.arc(px, centerY, pkt.burst ? 3 : 2.2, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
    }

    // Draw the 5 clean architectural stage cards
    stages.forEach((st) => {
      const cx = st.cardX;
      const cy = centerY - cardH / 2;
      ctx.save();
      ctx.fillStyle = '#141417';
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.09)';
      ctx.lineWidth = 1;
      this._roundRect(ctx, cx, cy, cardW, cardH, 10);
      ctx.fill();
      ctx.stroke();

      // Top hairline accent indicator
      ctx.fillStyle = st.color;
      ctx.fillRect(cx + 12, cy + 12, 18, 2);

      // Step number
      ctx.fillStyle = '#52525B';
      ctx.font = '500 10px "SF Mono", monospace';
      ctx.fillText(st.step, cx + cardW - 24, cy + 17);

      // Title
      ctx.fillStyle = '#F4F4F5';
      ctx.font = '600 11.5px "SF Pro Text", -apple-system, sans-serif';
      ctx.fillText(st.title, cx + 12, cy + 40, cardW - 24);

      // Metric
      ctx.fillStyle = st.color;
      ctx.font = '600 12px "SF Mono", monospace';
      ctx.fillText(st.metric, cx + 12, cy + 68, cardW - 24);

      // Subtitle
      ctx.fillStyle = '#71717A';
      ctx.font = '400 10px "SF Pro Text", -apple-system, sans-serif';
      ctx.fillText(st.sub, cx + 12, cy + 92, cardW - 24);
      ctx.restore();
    });

    // Lower live vault synapse strip showing actual active nodes connected to Stage 05
    const stripY = centerY + cardH / 2 + 34;
    const activeSample = this.nodes.slice(0, 5);
    if (activeSample.length > 0) {
      const pillGap = 10;
      const pillW = Math.min(180, (usableW - pillGap * (activeSample.length - 1)) / activeSample.length);
      activeSample.forEach((n, idx) => {
        const px = marginX + idx * (pillW + pillGap);
        n._flowX = px + pillW / 2;
        n._flowY = stripY + 22;

        // Subtle vertical branch from Stage 05
        ctx.save();
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.08)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(stages[4].x, centerY + cardH / 2);
        ctx.bezierCurveTo(stages[4].x, stripY - 12, px + pillW / 2, stripY - 12, px + pillW / 2, stripY);
        ctx.stroke();

        ctx.fillStyle = '#141417';
        ctx.strokeStyle = this.hoveredNode === n ? '#FFFFFF' : 'rgba(255, 255, 255, 0.09)';
        this._roundRect(ctx, px, stripY, pillW, 44, 8);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = n.color;
        ctx.beginPath();
        ctx.arc(px + 11, stripY + 16, 3, 0, Math.PI * 2);
        ctx.fill();

        ctx.fillStyle = '#F4F4F5';
        ctx.font = '500 11px "SF Pro Text", -apple-system, sans-serif';
        ctx.fillText(n.title, px + 20, stripY + 19, pillW - 28);

        ctx.fillStyle = '#71717A';
        ctx.font = '400 9.5px "SF Mono", monospace';
        ctx.fillText(`${n.kb} KB · ${n.tokens} tok`, px + 20, stripY + 34, pillW - 28);
        ctx.restore();
      });
    }

    // Minimalist Telemetry Status Bar
    const barY = h - 42;
    ctx.save();
    ctx.fillStyle = '#101012';
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.075)';
    this._roundRect(ctx, marginX, barY, usableW, 28, 7);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = '#A1A1AA';
    ctx.font = '400 10.5px "SF Mono", monospace';
    const footerTxt = `TELEMETRY  ·  RAW ${stats.raw_sources_mb ?? 0} MB (${(stats.raw_tokens ?? 0).toLocaleString()} tok)  ➔  VAULT ${stats.md_vault_kb ?? 0} KB (${(stats.md_tokens ?? 0).toLocaleString()} tok)  ·  SAVINGS ${stats.savings_percent ?? 0}%  ·  LOCAL-FIRST VAULT`;
    ctx.fillText(footerTxt, marginX + 12, barY + 17.5, usableW - 24);
    ctx.restore();
  }

  _roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h - r);
    ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    ctx.lineTo(x + r, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
  }
}

window.DeepRecallBrainEngine = DeepRecallBrainEngine;
