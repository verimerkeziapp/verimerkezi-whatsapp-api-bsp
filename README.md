# Veri Merkezi — WhatsApp Business API SDK & Dokümantasyon

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![API](https://img.shields.io/badge/API-v2.36.0-emerald.svg)](https://api.verimerkezi.app)
[![Status](https://img.shields.io/badge/Status-Production-success.svg)](https://verimerkezi.app)

> Türkiye'nin **Meta onaylı WhatsApp Business Tech Provider**'ı — Veri Merkezi BSP altyapısı için resmî SDK, OpenAPI şeması ve dokümantasyon deposu.

Bu repo, **kendi uygulamanızı / chatbot'unuzu / CRM entegrasyonunuzu** Veri Merkezi'nin WhatsApp altyapısı üzerine inşa etmeniz için ihtiyacınız olan her şeyi içerir.

---

## Hızlı Bakış

```bash
curl -X POST https://api.verimerkezi.app/wa/messages \
 -H "Authorization: Bearer vmk_live_..." \
 -H "Content-Type: application/json" \
 -H "Idempotency-Key: $(uuidgen)" \
 -d '{
 "to": "905551234567",
 "type": "template",
 "template": {
 "name": "siparis_onayi",
 "language": { "code": "tr" },
 "components": [{
 "type": "body",
 "parameters": [{ "type": "text", "text": "Ahmet" }]
 }]
 }
 }'
```

---

## İçindekiler

```
.
├── schemas/
│ └── openapi.yaml # OpenAPI 3.1 — tüm endpoint şeması
├── sdk/
│ ├── php/ # PHP SDK (PSR-4)
│ ├── nodejs/ # Node.js SDK (CommonJS + ESM)
│ └── python/ # Python SDK (sync + async destekli)
├── docs/
│ ├── 01-getting-started.md # Onboarding, API key alma
│ ├── 02-authentication.md # Bearer token + scope
│ ├── 03-messages.md # Mesaj gönderim (text / template / media)
│ ├── 04-templates.md # Şablon listeleme (oluşturma panelden)
│ ├── 05-contacts.md # Kişi rehberi (ekle / toplu / listele)
│ ├── 06-webhooks.md # Webhook alıcı + HMAC doğrulama
│ ├── 07-rate-limits.md # Rate limit + Idempotency-Key
│ ├── 08-pagination.md # Cursor pagination
│ ├── 09-errors.md # Hata kodları + Meta kod referansı
│ ├── 10-media.md # Gelen medyayı indirme (media_id → dosya)
│ ├── 11-gelismis.md # Yükleme, alıntılı cevap, uzlaştırma, geçmiş, ayarlar, sağlık
│ ├── 12-arama.md # Arama (Calling): ayarlar, gelen/giden arama, izin, geçmiş
│ ├── 13-formlar.md # Formlar (WhatsApp Flows)
│ ├── 14-uygulama-rehberi.md # WhatsApp Business uygulaması rehberi (coexistence)
│ ├── 15-ctwa-donusumleri.md # CTWA dönüşümleri (Conversions API)
│ └── 16-baglanti-oturumlari.md # Bağlantı oturumları (müşterilerinize numara bağlatın)
├── examples/
│ ├── php/ # Örnek kullanımlar
│ ├── nodejs/
│ └── python/
└── postman/
 └── VeriMerkezi.postman_collection.json
```

---

## Başlangıç (3 Adım)

### 1) Hesap + WhatsApp Bağlantısı
[verimerkezi.app](https://verimerkezi.app)'ten kayıt ol -> paketini seç -> **Embedded Signup** ile kendi WABA numaranı tek tıkla bağla.

### 2) API Anahtarı Al
Panel -> **API -> Anahtarlar** -> "Yeni Anahtar Oluştur" -> key'i kaydet (sadece bir kez gösterilir).

### 3) SDK ile Kod Yaz

**PHP:**
```php
require 'sdk/php/src/VeriMerkeziClient.php';
$vm = new VeriMerkeziClient('vmk_live_xxx');
$vm->sendText('1234567890', '905551234567', 'Merhaba!');
```

**Node.js:**
```js
const { VeriMerkeziClient } = require('./sdk/nodejs/lib/verimerkezi-client');
const vm = new VeriMerkeziClient('vmk_live_xxx');
await vm.sendText('1234567890', '905551234567', 'Merhaba!');
```

**Python:**
```python
from verimerkezi import VeriMerkeziClient
vm = VeriMerkeziClient('vmk_live_xxx')
vm.send_text('1234567890', '905551234567', 'Merhaba!')
```

---

## API Özellikleri

| Özellik | Durum |
|---|---|
| **Mesaj gönderimi** (text / image / document / video / audio / location / contact / sticker / reaction) | Evet — `POST /messages` |
| **Free-form medya** (image / video / audio / document — link veya Meta media id, 24h pencere içinde) | Evet — `POST /messages` |
| **Okundu + yazıyor göstergesi** (mavi tik + "yazıyor…", kredisiz) | Evet — `POST /messages/read` |
| **Gelen medyayı indirme** (webhook'taki `media_id` ile; `Range`, `ETag`, `HEAD`, üstveri, listeleme) | Evet — `GET /media/{media_id}`, `GET /media` |
| **Dosya yükleme** (panelden gelen dosya → Meta `media_id`, URL gerekmez) | Evet — `POST /media` |
| **Alıntılı cevap** (belirli mesaja yanıt) | Evet — `POST /messages` `context` |
| **Silme / düzenleme olayları** (SİLİNDİ etiketi, düzenlendi) | Evet — webhook `message.revoked` / `message.edited` |
| **Uzlaştırma** (kaçan olayları geri alma) | Evet — `GET /messages`, `POST /webhooks/redeliver` |
| **Coexistence geçmiş aktarımı** (180 güne kadar) | Evet — `GET`/`POST /numbers/{id}/history-import`, webhook `message.history` |
| **Numara ayarları** (otomasyon / opt-out yanıtı aç-kapa) | Evet — `PATCH /numbers/{id}/settings` |
| **Sağlık / izleme** (kuyruk, teslim gecikmesi p95) | Evet — `GET /health` |
| **Şablon yönetimi** (oluştur / doğrula / ayrıntı / düzenle / sil, süzgeç + sayfalama) | Evet — `POST` / `GET` / `PATCH` / `DELETE /templates`, `POST /templates/validate` |
| **Dinamik URL butonu** (şablon butonunda `{{1}}` → her alıcıya özel link) | Evet — `POST /messages` `button` bileşeni |
| **Kişi rehberi** (ekle / toplu ekle / listele / reddedenler) | Evet — `POST /contacts`, `/contacts/bulk`, `GET /contacts`, `GET /contacts/opted-out` |
| **Hesap & numaralar** (`GET /me`, `GET /numbers`) | Evet |
| **Raporlar** (`GET /reports/summary`) | Evet |
| **Kredi** (`GET /credit/balance\|packages\|usage\|transactions`) | Evet |
| **İşletme profili** (`GET` / `PATCH /profile/{id}`) | Evet |
| **Outgoing webhook** (HMAC-SHA256, exponential backoff retry) | Evet |
| **Webhook aboneliği yönetimi** (oluştur / listele / güncelle / sil / test — API + panel) | Evet — `POST` / `GET` / `PATCH` / `DELETE /webhooks`, `POST /webhooks/{id}/test` |
| **47 webhook event tipi** (klasik 12 + açıkça seçilen olaylar; `message.content_available`, `message.received` / `*` aboneleriyle birlikte gelir) — tam liste: [`schemas/openapi.yaml`](schemas/openapi.yaml) → `WebhookEvent`, açıklamalar: [docs/06-webhooks.md](docs/06-webhooks.md) | Evet |
| **Numara ayırma** (numarayı hesaptan ayır; isteğe bağlı, **geri alınamaz** kayıt silme) | Evet — `POST /numbers/{id}/detach` |
| **Şablon senkronu** (Meta'dan anlık senkron) | Evet — `POST /templates/sync`, `GET /templates?refresh=1` |
| **Etkileşimli mesajlar** (yanıt düğmeleri, liste, bağlantı düğmesi, konum isteği) | Evet — `POST /messages` `type: interactive` |
| **WhatsApp Business uygulaması rehberi** (coexistence rehber senkronu, `contact.synced`) | Evet — `GET /app-contacts`, `GET /numbers/{id}/app-contacts/sync` |
| **CTWA dönüşümleri** (reklamdan gelen satışı Meta'ya bildir, Conversions API for Business Messaging) | Evet — `POST` / `GET /conversions`, `GET /conversions/click` |
| **Bağlantı oturumları** (kendi müşterilerinize yazılımınızın içinden numara bağlatın; numara sizin hesabınıza eklenir) | Evet — `POST` / `GET /connect-sessions`, `GET` / `DELETE /connect-sessions/{id}` |
| **Arama (Calling)** (gelen aramayı kabul/ret, izinli müşteriyi arama, arama izni, ayarlar, geçmiş — WebRTC) | Evet — `/numbers/{id}/calling`, `/calls`, `/calls/{call_id}/*`, `/calls/permission*` |
| **Formlar (WhatsApp Flows)** (statik formlar: oluştur / yayınla / gönder, yanıt `flow.completed`) | Evet — `/flows`, `/flows/{flow_id}/*`, `POST /messages` `type: flow` |
| **Idempotency-Key** (24h TTL, replay safe) | Evet — `POST /messages`, `POST /calls` |
| **Rate limit** (fixed-window, `X-RateLimit-*` header'ları) | Evet — 120/dk (mesaj gönderimi ve `/messages/read` ayrı sayaçlarda 120/dk; medya indirme ayrı sayaç: 60/dk) |
| **Cursor pagination** (stateless) | Evet — `/contacts`, `/credit/transactions` (opak cursor), `/templates`, `/messages`, `/media` (tamsayı cursor) — yanıt zarfı uca göre değişir, bkz. [08](docs/08-pagination.md) |
| **Tier auto-sync** (TIER_50 -> 250 -> 1K -> 10K -> 100K -> UNLIMITED) | Evet |
| **Multi-tenant izolasyon** (her API key tek müşteri) | Evet |

---

## Güvenlik

- **HTTPS only** — `https://api.verimerkezi.app/wa` (HTTP otomatik reddedilir)
- **API key formatı:** `vmk_live_*` (production) / `vmk_test_*` (test — Meta'ya gönderim yapılmaz, sahte `test.<hex>` wamid döner)
- **Webhook imzası:** `X-VeriMerkezi-Signature-256: sha256=<hmac>` header'ı
- **Replay koruması:** `X-VeriMerkezi-Timestamp` (5 dakikadan eski payload reddedilmeli)
- **HMAC formülü:** `hash_hmac('sha256', timestamp + '.' + raw_body, webhook_secret)`
- **Medya erişimi:** gelen medya yalnızca API anahtarıyla ve yalnızca kendi hesabınızdan indirilir; depodaki dosya yollarına doğrudan erişim kapalıdır

Webhook doğrulama örneği için [docs/06-webhooks.md](docs/06-webhooks.md) bölümüne bakın.

---

## Detaylı Dokümantasyon

| Dosya | İçerik |
|---|---|
| [01-getting-started.md](docs/01-getting-started.md) | Hesap + WABA bağlantı + ilk API çağrısı |
| [02-authentication.md](docs/02-authentication.md) | Bearer token, scope, key rotation |
| [03-messages.md](docs/03-messages.md) | Tüm mesaj tipleri + örnekler |
| [04-templates.md](docs/04-templates.md) | Şablon listeleme (oluşturma panelden) + Meta onay süreci |
| [05-contacts.md](docs/05-contacts.md) | Kişi ekleme + toplu içe aktarma + listeleme |
| [06-webhooks.md](docs/06-webhooks.md) | Webhook alıcı (receiver) + HMAC doğrulama (abonelik panelden) |
| [07-rate-limits.md](docs/07-rate-limits.md) | Rate limit politikası + Idempotency-Key |
| [08-pagination.md](docs/08-pagination.md) | Cursor pagination kullanımı |
| [09-errors.md](docs/09-errors.md) | HTTP + Meta hata kodları |
| [10-media.md](docs/10-media.md) | Gelen medyayı indirme (webhook `media_id` → dosya) |
| [11-gelismis.md](docs/11-gelismis.md) | Dosya yükleme, alıntılı cevap, uzlaştırma, geçmiş aktarımı, numara ayarları, sağlık |
| [12-arama.md](docs/12-arama.md) | WhatsApp Arama (Calling): ayarlar, gelen/giden arama, arama izni, geçmiş, ücret, gizlilik |
| [13-formlar.md](docs/13-formlar.md) | Formlar (WhatsApp Flows): oluşturma, yayın, gönderim, `flow.completed`, hazır teklif formu örneği |
| [14-uygulama-rehberi.md](docs/14-uygulama-rehberi.md) | WhatsApp Business uygulaması rehberi: liste, senkron durumu, `contact.synced`, ilk aktarım kuralı |
| [15-ctwa-donusumleri.md](docs/15-ctwa-donusumleri.md) | CTWA dönüşümleri: satış bildirimi, iletilen dönüşümler, yakalanmış tıklama |
| [16-baglanti-oturumlari.md](docs/16-baglanti-oturumlari.md) | Bağlantı oturumları: kendi müşterilerinize yazılımınızın içinden numara bağlatma, `vm-connect.js`, `connect_session.completed` |

---

## Örnekler

Her dilde çalışan, kopyala-yapıştır örnekler:

- **PHP:** [examples/php/](examples/php/)
- **Node.js:** [examples/nodejs/](examples/nodejs/)
- **Python:** [examples/python/](examples/python/)
- **Postman:** [postman/VeriMerkezi.postman_collection.json](postman/VeriMerkezi.postman_collection.json) — import et, hemen test et

---

## Faydalı Bağlantılar

- **Web:** [verimerkezi.app](https://verimerkezi.app)
- **API Hub:** [api.verimerkezi.app](https://api.verimerkezi.app)
- **WhatsApp Dokümanı:** [api.verimerkezi.app/referans](https://api.verimerkezi.app/referans/)
- **OpenAPI:** [api.verimerkezi.app/sdk/openapi.yaml.txt](https://api.verimerkezi.app/sdk/openapi.yaml.txt)
- **Destek:** bilgi@verimerkezi.app · 0332 606 09 24

---

## Lisans

[MIT License](LICENSE) — Bu SDK + dokümantasyon depolarını ticari ürünlerinizde özgürce kullanabilirsiniz.

API servisinin kendisi **Veri Merkezi**'ne aittir; kullanım [hizmet şartlarına](https://verimerkezi.app/yasal/kullanim-sartlari) tabidir.

---

**Veri Merkezi** · Türkiye'nin Meta onaylı WhatsApp Business Tech Provider'ı
