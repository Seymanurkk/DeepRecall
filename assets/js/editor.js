/**
 * DeepRecall Obsidian-Compatible Markdown Renderer & [[WikiLink]] Parser
 * Renders headings, code blocks, images (including Gemini-generated vault/assets visuals),
 * callouts, lists, #tags, and interactive [[WikiLink]] synapse pills.
 */

window.DR_Markdown = {
  escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  },

  stripFrontmatter(md) {
    return String(md || '').replace(/^---\r?\n[\s\S]*?\r?\n---\r?\n?/, '');
  },

  render(rawMarkdown) {
    const body = this.stripFrontmatter(rawMarkdown);
    const lines = body.split(/\r?\n/);
    let html = [];
    let inCode = false;
    let codeBuf = [];
    let inUl = false;
    let inOl = false;

    const closeLists = () => {
      if (inUl) { html.push('</ul>'); inUl = false; }
      if (inOl) { html.push('</ol>'); inOl = false; }
    };

    const formatInline = (text) => {
      let s = this.escapeHtml(text);

      // Images ![alt](url)
      s = s.replace(/!\[([^\]]*)\]\(([^)]+)\)/g, (_, alt, url) => {
        const cleanUrl = url.replace(/[^a-zA-Z0-9_./:-]/g, '');
        return `<img src="${cleanUrl}" alt="${alt}" loading="lazy" />`;
      });

      // Standard links [label](url)
      s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^)]+)\)/g, '<a href="$2" target="_blank" rel="noopener" class="text-cyan-400 underline hover:text-cyan-300">$1</a>');

      // Obsidian [[WikiLink]] clickable synapse chip
      s = s.replace(/\[\[([^\]|]+)(?:\|([^\]]+))?\]\]/g, (_, target, alias) => {
        const label = alias || target;
        return `<button type="button" class="wikilink-chip" data-wikilink="${target.trim()}"><span>◈</span><span>${label.trim()}</span></button>`;
      });

      // Bold & Italic & inline code
      s = s.replace(/`([^`]+)`/g, '<code>$1</code>');
      s = s.replace(/\*\*([^*]+)\*\*/g, '<strong class="text-slate-100 font-semibold">$1</strong>');
      s = s.replace(/\*([^*]+)\*/g, '<em class="text-slate-300 italic">$1</em>');

      // #tags
      s = s.replace(/(^|\s)#([a-zA-Z0-9çğıöşüÇĞİÖŞÜäöüß_-]{2,40})/g, '$1<span class="tag-chip">#$2</span>');

      return s;
    };

    for (const rawLine of lines) {
      const line = rawLine;

      if (line.trim().startsWith('```')) {
        closeLists();
        if (!inCode) {
          inCode = true;
          codeBuf = [];
        } else {
          html.push(`<pre><code>${this.escapeHtml(codeBuf.join('\n'))}</code></pre>`);
          inCode = false;
        }
        continue;
      }

      if (inCode) {
        codeBuf.push(line);
        continue;
      }

      const trimmed = line.trim();
      if (trimmed === '') {
        closeLists();
        continue;
      }

      if (/^---+$/.test(trimmed)) {
        closeLists();
        html.push('<hr />');
        continue;
      }

      if (trimmed.startsWith('### ')) {
        closeLists();
        html.push(`<h3>${formatInline(trimmed.slice(4))}</h3>`);
        continue;
      }
      if (trimmed.startsWith('## ')) {
        closeLists();
        html.push(`<h2>${formatInline(trimmed.slice(3))}</h2>`);
        continue;
      }
      if (trimmed.startsWith('# ')) {
        closeLists();
        html.push(`<h1>${formatInline(trimmed.slice(2))}</h1>`);
        continue;
      }
      if (trimmed.startsWith('> ')) {
        closeLists();
        html.push(`<blockquote>${formatInline(trimmed.slice(2))}</blockquote>`);
        continue;
      }

      if (/^[-*]\s+/.test(trimmed)) {
        if (inOl) { html.push('</ol>'); inOl = false; }
        if (!inUl) { html.push('<ul>'); inUl = true; }
        html.push(`<li>${formatInline(trimmed.replace(/^[-*]\s+/, ''))}</li>`);
        continue;
      }

      if (/^\d+\.\s+/.test(trimmed)) {
        if (inUl) { html.push('</ul>'); inUl = false; }
        if (!inOl) { html.push('<ol>'); inOl = true; }
        html.push(`<li>${formatInline(trimmed.replace(/^\d+\.\s+/, ''))}</li>`);
        continue;
      }

      closeLists();
      html.push(`<p>${formatInline(trimmed)}</p>`);
    }

    closeLists();
    if (inCode) {
      html.push(`<pre><code>${this.escapeHtml(codeBuf.join('\n'))}</code></pre>`);
    }

    return html.join('\n');
  }
};
