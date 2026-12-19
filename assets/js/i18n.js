/**
 * DeepRecall 3-Language System (TR / EN / DE)
 * Instant live translation for all UI views, 5 Target Domains,
 * Brain Presentation Walkthrough, Legal Local-First Contract, MCP & Admin CLI.
 */

window.DR_I18N = {
  tr: {
    brand_sub: 'İkinci Beyin & Sinaps Mimarisi',
    local_shield: 'Yerel Öncelikli · Sunucuya Veri Gönderilmez',
    search_placeholder: 'Hafızada ara (2 ay önceki not bile 0 kayıpla)… ⌘K',
    nav_brain: 'Beyin & Sinaps Haritası',
    nav_vault: 'Obsidian Notlar (.md)',
    nav_flow: 'Veri ➔ Sinaps Akışı',
    nav_tokens: 'Token Maliyet Raporu',
    nav_verify: 'Veri Doğrulama',
    nav_mcp: 'MCP Bağlantısı',
    nav_dev: 'Yazılım Projeleri & Prompt DNA',
    nav_deepseek: 'DeepSeek Ara AI',
    nav_gemini: 'Gemini Görsel Stüdyo',
    nav_contract: 'Sözleşme & Gizlilik',
    nav_cli: 'Admin CLI',

    btn_new_note: 'Yeni .md Not',
    btn_ingest: 'Dosya Ekle / Damıt',
    btn_save: 'Kaydet (.md)',
    btn_delete: 'Sil',
    btn_verify_now: 'Doğruluğu Kontrol Et',
    btn_reseal: 'SHA-256 Mühürle',
    btn_export_csv: 'CSV Rapor İndir',
    btn_fire_pulse: 'Akışı Tetikle',
    btn_tour: 'Anlatım Modu',
    btn_install_pwa: 'Uygulamayı Kur',
    pwa_offline: 'Çevrimdışı',
    pwa_installed: 'DeepRecall uygulama olarak kuruldu.',
    pwa_update_ready: 'Yeni sürüm hazır',
    pwa_reload: 'Yenile',

    domains_title: '6 Hedef Alan (Beyin Lobları)',
    domain_all: 'Tüm Alanlar',
    'domain_ders-calisma': 'Ders Çalışma',
    'domain_makale-yazma': 'Makale Yazma',
    'domain_tez-yazma': 'Tez Yazma',
    'domain_ingilizce-calisma': 'İngilizce Çalışma',
    'domain_kisiler-gunluk-hayat': 'Kişiler & Günlük Hayat',
    'domain_yazilim-projeleri': 'Yazılım Projeleri',

    mode_brain_cortex: 'Beyin Haritası',
    mode_data_flow: 'Veri Akışı',
    mode_force_graph: 'Sinaps Grafı',

    study_model_title: '2. Beyin Çalışma Modelin',
    study_analytical: 'Akademik & Analitik',
    study_cornell: 'Cornell Özetleme',
    study_visual: 'Görsel & Sinaptik',
    study_socratic: 'Sokratik Sorgulama',
    study_bullet: 'Hızlı Madde İşaretli',

    ingest_title: 'Kümülatif Dosya & Bilgi Ekleme (Unutturmama Motoru)',
    ingest_desc: '3-4 MB PDF, Word veya ham metin yükleyin. DeepRecall bunu ~1 KB .md formatına damıtır ve eski notlarınızı silmeden üzerine ekler.',
    ingest_target: 'Hedef Not (Üzerine Ekle veya Yeni Düğüm Aç)',
    ingest_new_option: '+ Yeni Sinaps Düğümü Oluştur (.md)',
    ingest_submit: 'Damıt, Ekle & Sinapsı Ateşle',

    token_title: 'Token Maliyet & Sıkıştırma Tasarruf Raporu',
    token_subtitle: '3-4 MB ham kaynaklar yerine tek bir .md indeksinden okuma ile bağlam sınırına (400K) takılmadan maliyet düşüşü',
    token_raw_equiv: 'Ham Kaynak Eşdeğeri',
    token_md_vault: 'DeepRecall .md Kasası',
    token_master_read: 'Tek Dosya Master Okuma',
    token_monthly_save: 'Aylık Tahmini Tasarruf',

    verify_title: 'Veri Doğruluğu & Bütünlük Kontrol Merkezi',
    verify_subtitle: 'Her .md düğümü SHA-256 özeti, [[WikiLink]] tutarlılığı, kaynak referansı ve bağlam bütünlüğü açısından denetlenir.',

    mcp_title: 'MCP (Model Context Protocol) Bağlantı Merkezi',
    mcp_client_def: 'Client: Host içinde çalışan ve sunucularla iletişimi yöneten bileşen.',
    mcp_subtitle: 'Claude Desktop, Cursor veya herhangi bir MCP Host istemcisini kendi PHP hostinginizdeki DeepRecall kasasına bağlayın.',
    mcp_test_btn: 'Canlı MCP JSON-RPC Testi Çalıştır',

    gemini_title: 'Gemini Görsel Üretim Stüdyosu',
    gemini_subtitle: 'Ders diyagramları, tez görselleri, İngilizce hafıza kartları ve sinaps illüstrasyonları üretip doğrudan .md notlarınıza gömün.',
    gemini_generate: 'Gemini ile Görsel Üret',
    gemini_insert: 'Aktif Nota Ekle',

    contract_title: 'DeepRecall Kullanıcı Sözleşmesi & Yerel Veri Egemenliği',
    contract_badge: 'SIFIR HARİCİ VERİ AKTARIMI GARANTİSİ',
    contract_accept_btn: 'Sözleşmeyi Yerel Olarak Onayla & Mühürle',
    contract_clauses: [
      '1. Yerel Öncelikli Saklama (Local-First): Kullanıcı tarafından oluşturulan veya yüklenen tüm notlar, .md dosyaları ve sinaps bağlantıları yalnızca kullanıcının kendi cihazında veya kendi özel PHP hosting alanında saklanır.',
      '2. Geliştirici Sunucusuna Veri Gönderilmez: Kullanıcı hiçbir şekilde geliştiricinin merkezi sunucusuna veri göndermez. DeepRecall herhangi bir merkezi veritabanında kullanıcı verisi toplamaz.',
      '3. Veri İşleme ve Yapay Zeka Eğitimi Yoktur: Kullanıcı verilerinin merkezi sistemlerde işleneceği, analiz edileceği veya üçüncü taraf yapay zeka modellerinin eğitiminde kullanılacağı taahhüt edilmez ve bu işlem yapılmaz.',
      '4. Veri Doğruluğu ve Şeffaflık: Her Markdown notu SHA-256 bütünlük imzası ve kaynak etiketiyle doğrulanabilir; token maliyet raporu yerel olarak kullanıcı ve yetkili yönetici tarafından denetlenebilir.',
      '5. MCP ve Gemini Entegrasyon Kontrolü: MCP bağlantıları yalnızca kullanıcının yetkilendirdiği istemcilerle çalışır; Gemini görsel üretimi yalnızca kullanıcı kendi API anahtarını girdiğinde veya yerel SVG motorunda çalışır.'
    ],

    cli_title: 'Admin Özel CLI Terminali',
    cli_subtitle: 'Hosting SSH üzerinden (php cli/deeprecall-admin.php) veya bu güvenli web terminalinden yönetici komutları çalıştırın.',

    tour_steps: [
      {
        title: '1. Problem: Bağlam Daralması & Unutulan Bilgiler',
        body: 'Yapay zeka araçlarında bağlam penceresi daraldıkça (ör. 1M → 400K token) 2 ay önce işlediğiniz notlar unutulur veya yalnızca en son mesajlar öne çıkar. DeepRecall bu sınırı kalıcı .md sinaps ağıyla ortadan kaldırır.',
        mode: 'brain',
        highlightLobe: 'prefrontal'
      },
      {
        title: '2. Çözüm: 3-4 MB Dosya Yerine ~1 KB Markdown (.md)',
        body: 'PDF, Word ve görselleri ham haliyle tutmak yerine ultra hafif .md dosyalarına damıtırız. Sistem tüm dosyaları tek tek taramak yerine tek bir _MASTER_CONTEXT.md dosyasından okuyarak token maliyetini %99+ azaltır.',
        mode: 'flow',
        highlightLobe: null
      },
      {
        title: '3. Veri ➔ Sinaps Canlı Veri Akışı',
        body: 'Yeni bir dosya yüklediğinizde eski notlarınız silinmez; kişisel 2. beyin çalışma modelinize göre özetlenerek eski sinapsların üzerine eklenir. Böylece bilgi kümülatif olarak büyür ve asla unutulmaz.',
        mode: 'flow',
        highlightLobe: null
      },
      {
        title: '4. 5 Hedef Alan & Anatomik Beyin Lobları',
        body: 'Ders çalışma (Parietal), Makale yazma (Oksipital), Tez yazma (Prefrontal), İngilizce çalışma (Broca/Wernicke) ve Günlük hayatta bir kişiyi tanıma (Temporal/Hipokampus) beyin haritasında [[WikiLink]] sinapslarıyla bağlanır.',
        mode: 'brain',
        highlightLobe: 'temporal'
      },
      {
        title: '5. MCP İstemci Bağlantısı & Her Yerden Erişim',
        body: 'Client (Host içinde çalışan ve sunucularla iletişimi yöneten bileşen), PHP tabanlı MCP sunucusuna bağlanarak token harcamadan 2 ay önceki konuyu tam haliyle yapay zekaya aktarır.',
        mode: 'graph',
        highlightLobe: null
      },
      {
        title: '6. Yerel Veri Egemenliği & Doğruluk Kontrolü',
        body: 'Verileriniz hiçbir şekilde merkezi sunucuya gönderilmez; yerel kasada kalır. SHA-256 doğrulama motoru, Token Maliyet Raporu, 3 dil desteği ve Admin CLI ile tam kontrol sizdedir.',
        mode: 'brain',
        highlightLobe: 'parietal'
      }
    ]
  },

  en: {
    brand_sub: 'Second Brain & Synapse Architecture',
    local_shield: 'Local-First · Zero External Server Upload',
    search_placeholder: 'Recall any memory (even from 2 months ago)… ⌘K',
    nav_brain: 'Brain & Synapse Map',
    nav_vault: 'Obsidian Vault (.md)',
    nav_flow: 'Data ➔ Synapse Flow',
    nav_tokens: 'Token Cost Report',
    nav_verify: 'Data Verification',
    nav_mcp: 'MCP Connection',
    nav_dev: 'Software Projects & Prompt DNA',
    nav_deepseek: 'DeepSeek Middleware AI',
    nav_gemini: 'Gemini Visual Studio',
    nav_contract: 'Contract & Privacy',
    nav_cli: 'Admin CLI',

    btn_new_note: 'New .md Note',
    btn_ingest: 'Ingest & Append File',
    btn_save: 'Save (.md)',
    btn_delete: 'Delete',
    btn_verify_now: 'Verify Integrity',
    btn_reseal: 'Reseal SHA-256',
    btn_export_csv: 'Export CSV Report',
    btn_fire_pulse: 'Trigger Flow',
    btn_tour: 'Walkthrough',
    btn_install_pwa: 'Install App',
    pwa_offline: 'Offline',
    pwa_installed: 'DeepRecall installed as an app.',
    pwa_update_ready: 'Update available',
    pwa_reload: 'Reload',

    domains_title: '6 Target Domains (Brain Lobes)',
    domain_all: 'All Domains',
    'domain_ders-calisma': 'Studying',
    'domain_makale-yazma': 'Article Writing',
    'domain_tez-yazma': 'Thesis Writing',
    'domain_ingilizce-calisma': 'English Learning',
    'domain_kisiler-gunluk-hayat': 'People & Daily Life',
    'domain_yazilim-projeleri': 'Software Projects',

    mode_brain_cortex: 'Brain Map',
    mode_data_flow: 'Data Flow',
    mode_force_graph: 'Synapse Graph',

    study_model_title: '2nd Brain Study Model',
    study_analytical: 'Academic & Analytical',
    study_cornell: 'Cornell Notes',
    study_visual: 'Visual & Synaptic',
    study_socratic: 'Socratic Q&A',
    study_bullet: 'Rapid Bullet Digest',

    ingest_title: 'Cumulative File & Knowledge Ingestion (Never Forget Engine)',
    ingest_desc: 'Upload 3-4 MB PDF, Word, or raw notes. DeepRecall distills them into ~1 KB Markdown (.md) and appends onto existing notes without overwriting past memories.',
    ingest_target: 'Target Note (Append onto Existing or Create New Node)',
    ingest_new_option: '+ Create New Synapse Node (.md)',
    ingest_submit: 'Distill, Append & Fire Synapse',

    token_title: 'Token Cost & Compression Savings Report',
    token_subtitle: 'Reading a single lightweight .md index instead of raw 3-4 MB files eliminates 400K context limits and slashes token costs.',
    token_raw_equiv: 'Raw Source Equivalent',
    token_md_vault: 'DeepRecall .md Vault',
    token_master_read: 'Single-File Master Read',
    token_monthly_save: 'Estimated Monthly Savings',

    verify_title: 'Data Accuracy & Integrity Verification Center',
    verify_subtitle: 'Every .md node is audited for SHA-256 hash integrity, [[WikiLink]] resolution, source citations, and context completeness.',

    mcp_title: 'MCP (Model Context Protocol) Connection Hub',
    mcp_client_def: 'Client: The component running inside the Host that manages communication with servers.',
    mcp_subtitle: 'Connect Claude Desktop, Cursor, or any MCP Host client directly to your self-hosted PHP DeepRecall vault.',
    mcp_test_btn: 'Run Live MCP JSON-RPC Test',

    gemini_title: 'Gemini Visual Generation Studio',
    gemini_subtitle: 'Generate study diagrams, thesis illustrations, English visual flashcards, and neural artwork directly into your .md vault.',
    gemini_generate: 'Generate Visual with Gemini',
    gemini_insert: 'Insert into Active Note',

    contract_title: 'DeepRecall User Agreement & Local-First Data Sovereignty',
    contract_badge: 'ZERO EXTERNAL UPLOAD GUARANTEE',
    contract_accept_btn: 'Accept & Seal Agreement Locally',
    contract_clauses: [
      '1. Local-First Storage: All notes, .md files, and synaptic graphs created or uploaded by the user remain strictly on the user’s local device or private self-hosted PHP server.',
      '2. Zero Developer Server Transmission: User data is never transmitted to the developer’s central servers. DeepRecall operates with zero external telemetry or centralized storage.',
      '3. No External Data Processing or AI Training: Your private notes are never processed on third-party central pipelines or used to train external AI models.',
      '4. Verifiable Data Accuracy: Every Markdown file carries a SHA-256 integrity seal and citation check; token savings reports stay fully transparent and locally auditable.',
      '5. Controlled MCP & Gemini Bridges: MCP access only serves clients explicitly authorized by the user; Gemini image generation runs strictly via the user’s own key or local SVG studio.'
    ],

    cli_title: 'Admin-Only CLI Terminal',
    cli_subtitle: 'Run administrative commands over hosting SSH (php cli/deeprecall-admin.php) or directly inside this authenticated web console.',

    tour_steps: [
      {
        title: '1. The Problem: Context Window Decay',
        body: 'When AI context windows shrink (e.g. 1M → 400K tokens), memories from 2 months ago vanish behind recency bias. DeepRecall preserves full recall outside volatile chat buffers.',
        mode: 'brain',
        highlightLobe: 'prefrontal'
      },
      {
        title: '2. Solution: ~1 KB Markdown (.md) vs 4 MB Files',
        body: 'Instead of scanning heavy 3-4 MB PDFs repeatedly, DeepRecall distills knowledge into kilobyte .md files and compiles a single _MASTER_CONTEXT.md index — cutting token costs by 99%+.',
        mode: 'flow',
        highlightLobe: null
      },
      {
        title: '3. Live Data ➔ Synapse Pipeline',
        body: 'Uploading new files appends distilled summaries onto existing notes according to your personal 2nd Brain study model—strengthening synapses so nothing is forgotten.',
        mode: 'flow',
        highlightLobe: null
      },
      {
        title: '4. 5 Target Domains Mapped to Brain Lobes',
        body: 'Studying (Parietal), Article Writing (Occipital), Thesis (Prefrontal), English (Broca/Wernicke), and People in Daily Life (Temporal/Hippocampus) interconnect through [[WikiLink]] synapses.',
        mode: 'brain',
        highlightLobe: 'temporal'
      },
      {
        title: '5. MCP Client Access from Anywhere',
        body: 'The MCP Client (running inside the Host to manage server communication) queries your self-hosted PHP MCP endpoint to pull exact historical context with minimal tokens.',
        mode: 'graph',
        highlightLobe: null
      },
      {
        title: '6. Local-First Privacy & Integrity Control',
        body: 'Zero data is sent to central developer servers. SHA-256 accuracy checks, Token Cost Reports, 3 languages, and an Admin-only CLI keep you in full command.',
        mode: 'brain',
        highlightLobe: 'parietal'
      }
    ]
  },

  de: {
    brand_sub: 'Zweites Gehirn & Synapsen-Architektur',
    local_shield: 'Local-First · Keine Daten an externe Server',
    search_placeholder: 'Wissen abrufen (auch von vor 2 Monaten)… ⌘K',
    nav_brain: 'Gehirn- & Synapsenkarte',
    nav_vault: 'Obsidian-Notizen (.md)',
    nav_flow: 'Daten ➔ Synapsen-Fluss',
    nav_tokens: 'Token-Kostenbericht',
    nav_verify: 'Datenprüfung',
    nav_mcp: 'MCP-Verbindung',
    nav_dev: 'Softwareprojekte & Prompt-DNA',
    nav_deepseek: 'DeepSeek KI-Brücke',
    nav_gemini: 'Gemini Bildstudio',
    nav_contract: 'Vertrag & Datenschutz',
    nav_cli: 'Admin-CLI',

    btn_new_note: 'Neue .md Notiz',
    btn_ingest: 'Datei einfügen / komprimieren',
    btn_save: 'Speichern (.md)',
    btn_delete: 'Löschen',
    btn_verify_now: 'Genauigkeit prüfen',
    btn_reseal: 'SHA-256 versiegeln',
    btn_export_csv: 'CSV-Bericht exportieren',
    btn_fire_pulse: 'Impuls senden',
    btn_tour: 'Präsentation',
    btn_install_pwa: 'App installieren',
    pwa_offline: 'Offline',
    pwa_installed: 'DeepRecall wurde als App installiert.',
    pwa_update_ready: 'Update verfügbar',
    pwa_reload: 'Neu laden',

    domains_title: '6 Zielbereiche (Gehirnlappen)',
    domain_all: 'Alle Bereiche',
    'domain_ders-calisma': 'Studium & Lernen',
    'domain_makale-yazma': 'Artikelschreiben',
    'domain_tez-yazma': 'Masterarbeit / These',
    'domain_ingilizce-calisma': 'Englisch lernen',
    'domain_kisiler-gunluk-hayat': 'Personen & Alltag',
    'domain_yazilim-projeleri': 'Softwareprojekte',

    mode_brain_cortex: 'Gehirnkarte',
    mode_data_flow: 'Datenfluss',
    mode_force_graph: 'Synapsengraph',

    study_model_title: 'Dein 2.-Gehirn-Lernmodell',
    study_analytical: 'Akademisch & Analytisch',
    study_cornell: 'Cornell-Methode',
    study_visual: 'Visuell & Synaptisch',
    study_socratic: 'Sokratische Fragen',
    study_bullet: 'Kompakte Stichpunkte',

    ingest_title: 'Kumulative Dateiaufnahme (Nichts-Vergessen-Motor)',
    ingest_desc: 'Laden Sie 3–4 MB PDF, Word oder Notizen hoch. DeepRecall destilliert sie in ~1 KB Markdown (.md) und hängt sie an bestehende Notizen an.',
    ingest_target: 'Zielnotiz (An bestehende anhängen oder neu erstellen)',
    ingest_new_option: '+ Neuen Synapsenknoten erstellen (.md)',
    ingest_submit: 'Destillieren, anhängen & Impuls senden',

    token_title: 'Token-Kosten- & Komprimierungsbericht',
    token_subtitle: 'Einzeldatei-Zugriff über _MASTER_CONTEXT.md vermeidet das 400K-Kontextlimit und senkt Tokenkosten drastisch.',
    token_raw_equiv: 'Rohdatei-Äquivalent',
    token_md_vault: 'DeepRecall .md Tresor',
    token_master_read: 'Master-Einzeldatei-Lesung',
    token_monthly_save: 'Monatliche Ersparnis',

    verify_title: 'Datengenauigkeits- & Integritätszentrum',
    verify_subtitle: 'Jeder .md-Knoten wird auf SHA-256-Prüfsumme, [[WikiLink]]-Verbindungen und Quellenangaben überprüft.',

    mcp_title: 'MCP (Model Context Protocol) Verbindungszentrum',
    mcp_client_def: 'Client: Die Komponente im Host, die die Kommunikation mit Servern verwaltet.',
    mcp_subtitle: 'Verbinden Sie Claude Desktop, Cursor oder jeden MCP-Host direkt mit Ihrem eigenen PHP-DeepRecall-Server.',
    mcp_test_btn: 'Live MCP JSON-RPC Test starten',

    gemini_title: 'Gemini Visuelles Studio',
    gemini_subtitle: 'Erstellen Sie Lerndiagramme, Thesen-Grafiken und Synapsen-Illustrationen direkt für Ihre .md-Notizen.',
    gemini_generate: 'Mit Gemini visualisieren',
    gemini_insert: 'In aktive Notiz einfügen',

    contract_title: 'DeepRecall Nutzungsvereinbarung & Lokale Datensouveränität',
    contract_badge: 'GARANTIE: KEIN EXTERNER DATENVERSAND',
    contract_accept_btn: 'Vereinbarung lokal akzeptieren & versiegeln',
    contract_clauses: [
      '1. Local-First-Speicherung: Alle Notizen, .md-Dateien und Synapsen verbleiben ausschließlich lokal auf dem Gerät des Nutzers oder auf seinem privaten PHP-Hosting.',
      '2. Kein Versand an Entwickler-Server: Nutzerdaten werden niemals an zentrale Entwicklerserver übertragen.',
      '3. Keine externe Datenverarbeitung: Es findet keine zentrale Auswertung oder Nutzung der Daten zum Training externer KI-Modelle statt.',
      '4. Geprüfte Datengenauigkeit: Jede .md-Datei enthält eine SHA-256-Prüfsumme und transparente Token-Kostenberichte.',
      '5. Kontrollierte MCP- & Gemini-Schnittstellen: MCP bedient nur autorisierte Clients; Gemini-Bildgenerierung läuft nur mit dem eigenen API-Schlüssel oder lokal.'
    ],

    cli_title: 'Admin-CLI Konsole',
    cli_subtitle: 'Führen Sie Admin-Befehle über SSH (php cli/deeprecall-admin.php) oder direkt in dieser authentifizierten Konsole aus.',

    tour_steps: [
      {
        title: '1. Das Problem: Kontextverengung & Vergessen',
        body: 'Wenn KI-Kontextfenster schrumpfen (z. B. 1M → 400K Token), gehen Notizen von vor 2 Monaten verloren. DeepRecall bewahrt Wissen dauerhaft in vernetzten .md-Synapsen.',
        mode: 'brain',
        highlightLobe: 'prefrontal'
      },
      {
        title: '2. Lösung: ~1 KB Markdown statt 4 MB PDFs',
        body: 'Statt schwere Dateien immer wieder zu scannen, liest DeepRecall eine kompakte _MASTER_CONTEXT.md-Datei und spart über 99 % Tokenkosten.',
        mode: 'flow',
        highlightLobe: null
      },
      {
        title: '3. Live Daten ➔ Synapsen-Fluss',
        body: 'Neue Dateien werden nach Ihrem persönlichen Lernmodell zusammengefasst und an bestehende Notizen angehängt — kumulatives Gedächtnis ohne Verlust.',
        mode: 'flow',
        highlightLobe: null
      },
      {
        title: '4. 5 Zielbereiche auf Gehirnlappen abgebildet',
        body: 'Studium, Artikelschreiben, These, Englisch und Personen im Alltag sind anatomisch organisiert und über [[WikiLinks]] vernetzt.',
        mode: 'brain',
        highlightLobe: 'temporal'
      },
      {
        title: '5. MCP-Client-Zugriff von überall',
        body: 'Der MCP-Client im Host verbindet sich mit dem PHP-MCP-Endpunkt und ruft historischen Kontext präzise und kostensparend ab.',
        mode: 'graph',
        highlightLobe: null
      },
      {
        title: '6. Lokale Privatsphäre & Integritätsprüfung',
        body: 'Keine Daten verlassen Ihr lokales System. SHA-256-Prüfung, Tokenbericht, 3 Sprachen und Admin-CLI garantieren volle Kontrolle.',
        mode: 'brain',
        highlightLobe: 'parietal'
      }
    ]
  }
};
