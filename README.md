<p align="center">
  <img src="assets/img/logo.jpg" alt="DeepRecall DR Logo" width="110" style="border-radius: 22px;" />
</p>

<h1 align="center">DeepRecall (DR)</h1>

<p align="center">
  <strong>Local-First Obsidian Second Brain · Brain &amp; Synapse Map · Universal MCP Memory Engine · Chrome Auto-Sync</strong>
</p>

<p align="center">
  <code>PHP 8+ (Shared Hosting Ready)</code> · <code>Tailwind CSS + SF Pro Text</code> · <code>MCP 2025-03-26</code> · <code>DeepSeek Middleware AI</code> · <code>Chrome Extension MV3</code> · <code>TR / EN / DE</code>
</p>

---

## Proje Hakkında / Overview

**DeepRecall**, yapay zeka modellerindeki **bağlam daralması (context decay)** ve **yüksek token maliyeti** problemini çözmek için tasarlanmış, **Obsidian benzeri yerel öncelikli (Local-First) İkinci Beyin ve Sinaps Haritası** platformudur.

Yapay zeka araçlarında bağlam penceresi daraldığında (örneğin 1M tokenden 400K tokene düşüş veya yalnızca son mesajlara odaklanma) aylar önce işlenen bilgiler unutulur; ham PDF/Word dosyalarını tekrar tekrar taratmak ise yüksek token maliyetine yol açar.

**DeepRecall bu sorunu iki katmanlı kayıpsız `.md` mimarisiyle çözer:**
1. **Üst Katman — Tek Dosya Hızlı İndeks (`_MASTER_CONTEXT.md` + DeepSeek Ara AI Özeti):** Tüm kasanızı kilobaytlar düzeyinde özetler ve `[[WikiLink]]` sinapslarıyla bağlar. Bağlı AI ajanları tüm hafızanızı ~1–4 KB okuyarak **%99'a varan token tasarrufuyla** tarar.
2. **Alt Katman — %100 Eksiksiz Kayıpsız Veri (`LOSSLESS_FULL_PLUS_SUMMARY`):** Yüklediğiniz PDF, DOCX, TXT dosyalarının ve Claude / ChatGPT / Gemini sohbetlerinin **tam metni** hiçbir kısaltma olmadan yerel `.md` dosyanızda kalır. Yeni bir dosya/bilgi eklendiğinde eski notlar silinmez, **kümülatif olarak üzerine eklenir**.

<p align="center">
  <img src="assets/img/brain-neural.jpg" alt="DeepRecall Brain & Synapse Visualization" width="48%" />
  <img src="assets/img/synapse-flow.jpg" alt="DeepRecall Data to Synapse Flow" width="48%" />
</p>

---

## Temel Özellikler

### 1. Detaylı Beyin & Sinaps Haritası + Veri ➔ Sinaps Veri Akışı
- **Beyin Anatomisi Haritası:** 5 hedef alanı anatomik beyin korteksi loblarına eşler ve `[[WikiLink]]` sinapslarını canlı veri impulslarıyla görselleştirir:
  - **Ders Çalışma** ➔ Parietal Lob
  - **Makale Yazma** ➔ Oksipital / Asosiyasyon Alanı
  - **Tez Yazma** ➔ Prefrontal Korteks
  - **İngilizce Çalışma** ➔ Broca & Wernicke Alanı
  - **Günlük Hayatta Bir Kişiyi Tanıma** ➔ Temporal Lob & Hipokampus
- **Veri ➔ Sinaps Akış Mimarisi:** Ham verinin (`PDF / DOCX / Ajan Sohbeti`) ➔ `.md` Sıkıştırma ➔ `SHA-256` Doğrulama ➔ `DeepSeek Ara AI` ➔ `Sinaps & MCP` çıkışına uzanan 5 aşamalı canlı veri akışı diyagramı.
- **Anlatım Modu (Guided Walkthrough):** Sistemi kullanıcılara ve paydaşlara adım adım sunabilmek için 6 adımlı etkileşimli rehber.

### 2. Evrensel Otonom MCP Sistemi (Claude · ChatGPT · Antigravity · Gemini)
- **Streamable HTTP MCP Sunucusu (`/api/mcp.php`)** + **Yerel PHP STDIO Köprüsü (`mcp/deeprecall-stdio.php`)** + **OpenAPI 3.1 Şeması (`/api/openapi.php`)**.
- **7 Aktif MCP Aracı:**
  - `auto_sync_turn` — Bağlı ajanların sohbet sırasında paylaştığınız yeni bilgileri otomatik olarak yerel kasanıza damıtıp eklemesi için otonom araç
  - `recall_memory` — Bağlam kaybı olmadan tüm yerel `.md` kasanızdan eksiksiz tam geri çağırım
  - `get_master_context` — `_USER_PROFILE.md` + `_MASTER_CONTEXT.md` tek dosya hızlı okuma
  - `create_or_append_note`, `list_vault_notes`, `verify_vault_integrity`, `get_token_cost_report`
- **Kullanıcıya Özel Bilişsel Profil (`_USER_PROFILE.md`):** Her kullanıcı için çalışma modeli (*Akademik & Analitik, Cornell, Görsel & Sinaptik, Sokratik, Hızlı Madde İşaretli*) ve kişisel tercihleri saklar.
- **Claude Code Otomatik Kanca:** `mcp/claude-autosync-hook.php` ile `UserPromptSubmit` üzerinden tam otomatik eşitleme.

### 3. Chrome Eklentisi — Sıfır Tık Otomatik Senkronizasyon (`chrome-extension/`)
- **Manifest V3** eklentisi **Claude (`claude.ai`)**, **ChatGPT (`chatgpt.com`)** ve **Gemini (`gemini.google.com`)** sekmelerinde otomatik çalışır.
- Yüklediğiniz/sürüklediğiniz dosyaların (`.txt`, `.md`, `.csv`, `.json`, `.docx`, `.pdf`, kod dosyaları) içeriğini yerel tarayıcıda yakalar; yapay zeka yanıtı tamamlandığında hem kullanıcı sorularını, hem dosya içeriklerini hem de AI yanıtlarını **mükerrer kayıt olmadan** DeepRecall'a (`/api/extension_sync.php`) çeker.

### 4. DeepSeek Ara AI, Gemini Görsel Stüdyo, Token Raporu, Doğrulama & Admin CLI
- **DeepSeek Ara Yapay Zeka (`api/deepseek.php`):** Yüklenen belgeleri çalışma modelinize göre özetler, otomatik `[[WikiLink]]` sinapsları önerir, kasa üzerinden düşük tokenla soru-cevap yapar ve olgusal doğruluk denetimi sağlar.
- **Gemini Görsel Stüdyosu (`api/gemini_image.php`):** Gemini / Imagen 3 ile görseller (veya anahtar girilmediğinde yerel sinaptik SVG diyagramları) üretip doğrudan `.md` notlarınıza gömer.
- **Token Maliyet & Sıkıştırma Raporu (`api/tokens.php`):** Ham kaynaklar ile tek dosya `.md` okuma maliyeti kıyaslaması, Claude 400K bağlam limiti analizi ve CSV rapor çıktısı.
- **Veri Doğruluğu & Bütünlük (`api/verify.php`):** Her `.md` dosyası için `SHA-256` bütünlük imzası, kopuk `[[WikiLink]]` ve kaynak kontrolü.
- **3 Dilde Arayüz:** Anlık **Türkçe (TR)**, **English (EN)** ve **Deutsch (DE)** desteği.
- **Yerel Veri Egemenliği Sözleşmesi (`api/contract.php`):** Kullanıcı verilerinin geliştirici sunucularına gönderilmediğini ve harici eğitimde kullanılmadığını belgeleyen yerel onay mekanizması.
- **Admin CLI:** Hem SSH üzerinden (`php cli/deeprecall-admin.php help`) hem de arayüz içi anahtar korumalı web konsolundan (`api/admin_cli.php`) sistem yönetimi.

---

## Mimari Akış

```text
[Claude / ChatGPT / Gemini / PDF / DOCX]
        │
        ├──▶ Chrome Extension (MV3) ──▶ /api/extension_sync.php
        ├──▶ MCP Client (HTTP/STDIO) ──▶ /api/mcp.php  |  mcp/deeprecall-stdio.php
        └──▶ Web Arayüzü (PDF.js)   ──▶ /api/notes.php
                    │
                    ▼
        [DeepSeek Ara Yapay Zeka] ──▶ Çalışma Modeline Göre Özet + [[WikiLink]]
                    │
                    ▼
        [Local-First .md Vault]
          ├── _MASTER_CONTEXT.md  (Hızlı ~1-4 KB İndeks — %99+ Token Tasarrufu)
          ├── _USER_PROFILE.md    (Kullanıcıya Özel Bilişsel Profil)
          └── <alan>/<not>.md     (Üstte Özet + Altta %100 Eksiksiz Tam Veri + SHA-256)
```

---

## Kurulum & Çalıştırma

### 1. Gizli Anahtar Yapılandırması (API Key Güvenliği)
API anahtarları güvenlik gereği Git deposunda yer almaz. Şablon dosyayı kopyalayıp kendi anahtarlarınızı girin:

```bash
cp config.local.example.php config.local.php
```

`config.local.php` içine kendi anahtarlarınızı yazın (bu dosya `.gitignore` ve `.htaccess` ile korunur):
```php
<?php
define('DEEPRECALL_DEEPSEEK_API_KEY', 'YOUR_DEEPSEEK_API_KEY');
define('DEEPRECALL_GEMINI_API_KEY', '');      // İsteğe bağlı: Gemini / Imagen 3
define('DEEPRECALL_ADMIN_KEY', 'strong-key'); // Admin CLI anahtarı
define('DEEPRECALL_MCP_TOKEN', '');           // Canlı hostingde önerilir
```

### 2. Yerelde Çalıştırma (PHP 7.4+ / 8.x)
Ek veritabanı veya Node.js build adımı gerektirmez:
```bash
php -d display_errors=0 -d upload_max_filesize=32M -d post_max_size=36M -S 127.0.0.1:8088
```
Tarayıcıda `http://127.0.0.1:8088` adresini açın.

### 3. Paylaşımlı PHP Hosting Kurulumu (cPanel / Plesk)
1. Proje dosyalarını `public_html/` (veya alt alan adı dizinine) yükleyin.
2. `config.local.php` dosyanızı sunucuda oluşturup güçlü bir `DEEPRECALL_ADMIN_KEY` ve `DEEPRECALL_MCP_TOKEN` tanımlayın.
3. `vault/` ve `storage/` klasörlerinin yazılabilir (`755`) olduğundan emin olun.

### 4. Chrome Eklentisi Kurulumu
1. Chrome'da `chrome://extensions` sayfasını açın.
2. Sağ üstten **Geliştirici Modu (Developer Mode)** seçeneğini aktif edin.
3. **Paketlenmemiş Öğe Yükle (Load Unpacked)** diyerek `chrome-extension/` klasörünü seçin.
4. Eklenti popup'ından sunucu adresinizi (`http://127.0.0.1:8088` veya `https://alanadiniz.com`) kontrol edin; Claude, ChatGPT ve Gemini sekmelerinde otomatik senkronizasyon başlar.

### 5. MCP İstemci Kurulumu (Claude · ChatGPT · Antigravity · Gemini)
Uygulama içindeki **MCP** sekmesinden kendi alan adınıza göre anlık üretilen JSON yapılandırmalarını kopyalayabilirsiniz:
- **Claude Code:** `claude mcp add --transport http deeprecall "https://YOUR_DOMAIN/api/mcp.php"`
- **Claude Desktop (`claude_desktop_config.json`):** `php /PATH/TO/DeepRecall/mcp/deeprecall-stdio.php`
- **ChatGPT / GPT:** MCP Connector URL `https://YOUR_DOMAIN/api/mcp.php` veya Custom GPT OpenAPI `https://YOUR_DOMAIN/api/openapi.php`
- **Antigravity (`~/.gemini/antigravity/mcp_config.json`):** `serverUrl` veya yerel PHP `stdio`
- **Gemini CLI:** `gemini mcp add --transport http deeprecall "https://YOUR_DOMAIN/api/mcp.php"`

### 6. Admin CLI Komutları (SSH / Terminal)
```bash
php cli/deeprecall-admin.php help
php cli/deeprecall-admin.php stats
php cli/deeprecall-admin.php token-report
php cli/deeprecall-admin.php verify
php cli/deeprecall-admin.php rebuild-master
php cli/deeprecall-admin.php backup
```

---

## Gizlilik & Yerel Veri Egemenliği (Local-First)
DeepRecall kullanıcı verilerini merkezi bir geliştirici sunucusuna göndermez. Tüm `.md` notları, sinapslar ve sohbet kayıtları yalnızca kullanıcının kendi bilgisayarında veya kendi özel PHP hosting alanında saklanır.
