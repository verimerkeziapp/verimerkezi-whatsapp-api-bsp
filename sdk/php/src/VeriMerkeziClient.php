<?php
/**
 * VeriMerkezi WhatsApp API — PHP SDK (single-file)
 *
 * Kullanım:
 * require 'VeriMerkeziClient.php';
 * $vm = new VeriMerkeziClient('vmk_live_xxxxxxxxxxxxxxxx');
 * $vm->sendTemplate('1234567890', '905551234567', 'hosgeldin_mesaji', 'tr', [
 * ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'Ahmet']]]
 * ]);
 *
 * v1.0 — 2026-05-27
 * v1.9.0 — 2026-09-23 — şablon yönetimi + webhook aboneliği + kredi olayları
 * v2.19.1 — 2026-10-08 — API 2.19.1 ile hizalandı: hesap ayarları, KVKK saklama/silme,
 *   sandbox gelen mesaj, webhook secret döndürme
 * v2.38.2 — 2027-01-01 — Telefondan, kullanıcı adıyla yazan alıcıya gönderilen mesajlar artık mesaj geçmişinde (GET /messages) yer alır.
 * v2.38.1 — 2026-12-31 — RET yazan alıcıya tek çıkış onayı: platform onayından sonraki 2 dakikada gönderilen çıkış onayı metni Meta'ya iletilmez, 200 + duplicate_of_platform_confirmation: true döner, kredi düşmez
 * v2.38.0 — 2026-12-22 — Çok işletmeli hesapta şablon: copyTemplate toplu kopyalama (all_businesses / waba_ids → işletme başına sonuç), syncTemplates waba_id alır; POST /messages yanlış işletmenin şablonunda 422 template_not_in_business döner
 * v2.37.0 — 2026-12-20 — Çok işletmeli hesaplar: abonelikten çıkış işletme bazında (contact.opt_out_changed → scope, waba_id; listOptedOutContacts), privacyErasure scope ('account' | 'number'), listContacts ve listConversions için numara süzgeci, createWebhook için numara süzgeci (phone_number_ids), numberSettings → credit_limit_monthly, detachNumber yanıtında meta. Yeni hatalar: recipient_opted_out (422), number_credit_limit_reached (402), number_not_allowed / phone_number_id_required / key_restricted (403, numaraya kısıtlı anahtar). Geriye dönük uyumlu.
 * v2.36.1 — 2026-12-20 — Çok numaralı kullanım: numbers() süzgeç alır (status, reference, waba_id) ve yanıtta connect_session_id + reference döner; listTemplates'e phone_number_id / waba_id, listMedia'ya phone_number_id süzgeci eklendi. quality.changed olayına phone_number_id ve waba_id eklendi.
 * v2.36.0 — 2026-12-20 — Bağlantı oturumları: kendi müşterilerinize yazılımınızın içinden WhatsApp numarası bağlatın; numara sizin hesabınıza eklenir. createConnectSession, getConnectSession, listConnectSessions, cancelConnectSession eklendi. Yeni olay connect_session.completed ('*' kapsamaz); number.status_changed'de yeni event değeri CONNECTED_VIA_LINK. Özellik mesaj paketi satın almış hesaplarda açıktır (403 feature_not_enabled).
 * v2.35.0 — 2026-11-13 — CTWA Dönüşümleri (Conversions API for Business Messaging): sendConversion() ile Click-to-WhatsApp satışları Meta'ya bildirilir (ctwa_clid ile; vermezseniz `to` için yakalanan kullanılır), listConversions() ve ctwaClick() eklendi. Yeni kapsamlar conversions:write / conversions:read. İletim için numaranın Meta anahtarında whatsapp_business_manage_events izni gerekir.
 * v2.34.0 — 2026-11-08 — Webhook: message.content_available eklendi. Meta bir mesajı 131060 ("message currently unavailable") / type:"unsupported" yer tutucusuyla verdiğinde (özellikle CTWA ilk mesajları), gerçek içerik 1-2 sn sonra AYNI wamid ile bu olayda gelir; $event['data']['message'], message.received ile aynı şekildedir (CTWA referral dahil). message.content_available / message.received / "*" olaylarına abone olan tüm webhook'lar alır. Webhook gövdesi olduğu gibi geçirilir; yeni metot gerekmez.
 * v2.33.0 — 2026-10-31 — Webhook: message.received ve GET /messages yanıtına data.referral (Click-to-WhatsApp reklam referralı: source_url/source_id/source_type/headline/body/media_type/image_url/video_url/thumbnail_url/ctwa_clid/welcome_message). Webhook gövdesi olduğu gibi geçirildiğinden yeni metot gerekmez; alanı doğrudan $event['data']['referral'] ile okuyun.
 * v2.32.1 — 2026-10-25 — sendText: isteğe bağlı bağlantı önizlemesi (text.preview_url); varsayılan kapalı, eski çağrılar değişmeden çalışır
 * v2.32.0 — 2026-10-22 — getErrorCodes() (GET /meta/error-codes, hata sözlüğü); hata yanıtlarında message_tr/action_tr; message.status.failed ve şablon olaylarında Türkçe alanlar; yeni olaylar: number.limit_changed, account.review_changed, message.status.deleted, 8 şablon durumu; GET /numbers: payment_method_status
 * v2.31.1 — 2026-10-22 — kopma nedeni sonradan gelirse güncellenir (number.status_changed tekrar, nedenli); SDK imzası değişmedi
 * v2.31.0 — 2026-10-20 — getDisconnectReasons() (GET /meta/disconnect-reasons); GET /numbers ve number.status_changed: disconnect_message_tr, disconnect_action_tr, reconnect_url
 * v2.30.0 — 2026-10-20 — GET /numbers: disconnect_reason, disconnect_initiated_by, reauth_required, reauth_required_at (SDK imzası değişmedi)
 * v2.29.0 — 2026-10-19 — privacyErasure: isteğe bağlı reference; SDK'nın otomatik Idempotency-Key'i artık KVKK silmede de yeniden denemeyi güvenli kılar (aynı erasure_id)
 * v2.28.0 — 2026-10-19 — eşzamanlı medya sınırı (429 scope=concurrency, Retry-After ile otomatik yeniden deneme); sunucu tarafı önbellek ve devre kesici
 * v2.27.0 — 2026-10-19 — 429 ve 503'te Retry-After ile otomatik yeniden deneme; hesap düzeyi hız sınırı başlıkları (X-RateLimit-Account-*, X-RateLimit-Scope)
 * v2.26.1 — 2026-10-15 — Belge düzeltmesi: opt_out_autoreply_enabled her zaman true (false yok sayılır); kod değişmedi
 * v2.26.0 — 2026-10-14 — listFlows: limit ≤ 200, yanıtta next_cursor + has_more (after parametresine next_cursor verin); form yazma yanıtlarında hint ve hint_message
 * v2.25.0 — 2026-10-14 — şablon yönetimi: uploadTemplateMedia, copyTemplate, deleteTemplatesByName; updateTemplate ek alanlar; deleteTemplate artık yalnız o dili siler
 * v2.24.0 — 2026-10-14 — message.received: data.unsupported (type, raw_type, error_code, error_title)
 * v2.23.0 — 2026-10-13 — WhatsApp Business uygulaması rehberi: listAppContacts, getAppContactsSyncStatus (+ contact.synced olayı)
 * Belgeler: https://api.verimerkezi.app/referans/
 */

namespace VeriMerkezi;

class VeriMerkeziClient
{
 public const VERSION = '2.38.2';

 private string $apiKey;
 private string $baseUrl;
 private int $timeout;
 private int $maxRetries;

 public function __construct(
 string $apiKey,
 string $baseUrl = 'https://api.verimerkezi.app/wa',
 int $timeout = 30,
 int $maxRetries = 3
 ) {
 if (!preg_match('/^vmk_(live|test)_/', $apiKey)) {
 throw new \InvalidArgumentException('API key formatı geçersiz (vmk_live_... veya vmk_test_... olmalı)');
 }
 $this->apiKey = $apiKey;
 $this->baseUrl = rtrim($baseUrl, '/');
 $this->timeout = $timeout;
 $this->maxRetries = $maxRetries;
 }

 public function me(): array { return $this->get('/me'); }
 // $filtre isteğe bağlı (v2.36.1): status ('all' ya da tek durum), reference (bağlantı oturumundaki müşteri kimliğiniz), waba_id.
 public function numbers(array $filtre = []): array
 {
  $q = [];
  foreach (['status', 'reference', 'waba_id'] as $k) {
   if (isset($filtre[$k]) && $filtre[$k] !== '') { $q[$k] = (string) $filtre[$k]; }
  }
  return $this->get('/numbers' . ($q ? '?' . http_build_query($q) : ''));
 }

 public function sendTemplate(string $phoneNumberId, string $to, string $templateName, string $language = 'tr', array $components = []): array
 {
 return $this->post('/messages', [
 'phone_number_id' => $phoneNumberId,
 'to' => $to,
 'template' => [
 'name' => $templateName,
 'language' => $language,
 'components' => $components,
 ],
 ]);
 }

 /** AUTHENTICATION (OTP) şablonuyla doğrulama kodu gönderir — gövde+buton otomatik kurulur. */
 public function sendOtp(string $phoneNumberId, string $to, string $templateName, string $code, string $language = 'tr'): array
 {
 return $this->post('/messages', [
 'phone_number_id' => $phoneNumberId,
 'to' => $to,
 'template' => ['name' => $templateName, 'language' => $language, 'otp' => $code],
 ]);
 }

 /** $previewUrl: true → metindeki bağlantının önizlemesi gösterilir (2.32.1) */
 public function sendText(string $phoneNumberId, string $to, string $text, bool $previewUrl = false): array
 {
 return $this->post('/messages', [
 'phone_number_id' => $phoneNumberId,
 'to' => $to,
 'text' => $previewUrl ? ['body' => $text, 'preview_url' => true] : $text,
 ]);
 }

 // ── Medya mesajları ────────────────────────────────────────────────────
 // Serbest-format medya yalnızca 24 saatlik müşteri hizmet penceresi içinde
 // çalışır (aksi halde Meta 131047 — bunun yerine şablon kullanın). Medya
 // herkese açık bir https link ile gönderilir. 1 kredi.
 // Limitler: resim ≤5MB jpeg/png, video ≤16MB mp4, ses ≤16MB, belge ≤100MB pdf/doc.

 public function sendImage(string $phoneNumberId, string $to, string $link, ?string $caption = null): array
 {
 return $this->post('/messages', [
 'phone_number_id' => $phoneNumberId,
 'to' => $to,
 'type' => 'image',
 'image' => $caption !== null ? ['link' => $link, 'caption' => $caption] : ['link' => $link],
 ]);
 }

 public function sendVideo(string $phoneNumberId, string $to, string $link, ?string $caption = null): array
 {
 return $this->post('/messages', [
 'phone_number_id' => $phoneNumberId,
 'to' => $to,
 'type' => 'video',
 'video' => $caption !== null ? ['link' => $link, 'caption' => $caption] : ['link' => $link],
 ]);
 }

 public function sendAudio(string $phoneNumberId, string $to, string $link): array
 {
 return $this->post('/messages', [
 'phone_number_id' => $phoneNumberId,
 'to' => $to,
 'type' => 'audio',
 'audio' => ['link' => $link],
 ]);
 }

 public function sendDocument(string $phoneNumberId, string $to, string $link, ?string $filename = null, ?string $caption = null): array
 {
 $document = ['link' => $link];
 if ($filename !== null) $document['filename'] = $filename;
 if ($caption !== null) $document['caption'] = $caption;
 return $this->post('/messages', [
 'phone_number_id' => $phoneNumberId,
 'to' => $to,
 'type' => 'document',
 'document' => $document,
 ]);
 }

 // ── Okundu bilgisi + yazıyor ───────────────────────────────────────────
 // Gelen bir mesajı okundu işaretler (mavi tik). typing:true ~25sn "yazıyor…"
 // göstergesi gösterir. Kredi harcamaz.

 public function markRead(string $phoneNumberId, string $messageId, bool $typing = false): array
 {
 return $this->post('/messages/read', [
 'phone_number_id' => $phoneNumberId,
 'message_id' => $messageId,
 'typing' => $typing,
 ]);
 }

 /** $phoneNumberId (v2.37.0): yalnız o numarayla konuşması olan kişiler (çok işletmeli hesapta bir işletmenin kişileri). */
 public function listContacts(?string $cursor = null, int $limit = 50, ?string $search = null, ?string $phoneNumberId = null): array
 {
 $query = ['limit' => $limit];
 if ($cursor) $query['cursor'] = $cursor;
 if ($search) $query['q'] = $search;
 if ($phoneNumberId) $query['phone_number_id'] = $phoneNumberId;
 return $this->get('/contacts?' . http_build_query($query));
 }

 /**
  * Abonelikten çıkanlar (v2.37.0). Süzgeçsiz: hesap genelindeki çıkışlar (scope 'account').
  * $filtre: phone_number_id ya da waba_id (yalnız o işletmeye yapılan çıkışlar, scope 'business'), since, cursor, limit.
  */
 public function listOptedOutContacts(array $filtre = []): array
 {
 $query = array_filter($filtre + ['limit' => 50], fn ($v) => $v !== null && $v !== '');
 return $this->get('/contacts/opted-out?' . http_build_query($query));
 }

 public function createContact(string $phone, string $name, array $extra = []): array
 {
 return $this->post('/contacts', array_merge(['phone' => $phone, 'name' => $name], $extra));
 }

 public function bulkContacts(array $contacts, bool $skipDuplicates = true): array
 {
 return $this->post('/contacts/bulk', ['contacts' => $contacts, 'skip_duplicates' => $skipDuplicates]);
 }

 // ── CTWA Dönüşümleri (Conversions API for Business Messaging) — v2.35.0 ──
 // Click-to-WhatsApp satışlarını Meta'ya bildirir. $opts: event_name, value, currency, to, ctwa_clid,
 // order_id, event_id, event_time, custom_data. ctwa_clid vermezseniz `to` için yakalanan son tıklama kullanılır.
 public function sendConversion(string $phoneNumberId, array $opts = []): array
 {
 $body = ['phone_number_id' => $phoneNumberId, 'event_name' => $opts['event_name'] ?? 'Purchase'];
 foreach (['value', 'currency', 'to', 'ctwa_clid', 'order_id', 'event_id', 'event_time', 'custom_data'] as $k) {
 if (array_key_exists($k, $opts)) $body[$k] = $opts[$k];
 }
 return $this->post('/conversions', $body);
 }

 public function listConversions(int $limit = 25, ?string $phoneNumberId = null): array
 {
 return $this->get('/conversions?' . http_build_query(array_filter(['limit' => $limit, 'phone_number_id' => $phoneNumberId], fn ($v) => $v !== null)));
 }

 public function ctwaClick(string $phoneNumberId, string $to): array
 {
 return $this->get('/conversions/click?' . http_build_query(['phone_number_id' => $phoneNumberId, 'to' => $to]));
 }

 // ── Bağlantı oturumları (v2.36.0) — profile:write (oluştur/iptal), profile:read (oku) ──
 // Kendi müşterinize numara bağlatın: sunucunuzda oturumu açın, dönen connect_session.url adresini tarayıcıda
 // Veri Merkezi penceresi olarak açın (https://verimerkezi.app/assets/connect/vm-connect.js → VMConnect.open({ url })).
 // Numara SİZİN hesabınıza bağlanır. url YALNIZ oluşturma yanıtında döner. Sonucu getConnectSession ya da
 // connect_session.completed olayı ile sunucunuzda doğrulayın. Test anahtarıyla çalışmaz.
 // $opts: reference, mode (any|coexistence|cloud_api), locale (tr|en), origin, return_url, expires_in (300-86400 sn)
 public function createConnectSession(array $opts = []): array
 {
  $body = [];
  foreach (['reference', 'mode', 'locale', 'origin', 'return_url', 'expires_in'] as $k) {
   if (isset($opts[$k])) $body[$k] = $k === 'expires_in' ? (int) $opts[$k] : (string) $opts[$k];
  }
  return $this->post('/connect-sessions', $body);
 }

 public function getConnectSession(string $id): array { return $this->get('/connect-sessions/' . rawurlencode($id)); }

 // $status: open | consented | connecting | completed | cancelled | expired
 public function listConnectSessions(?string $status = null, ?string $reference = null, int $limit = 50, ?string $cursor = null): array
 {
  $q = ['limit' => $limit];
  if ($status !== null) $q['status'] = $status;
  if ($reference !== null) $q['reference'] = $reference;
  if ($cursor !== null) $q['cursor'] = $cursor;
  return $this->get('/connect-sessions?' . http_build_query($q));
 }

 // Yalnız tamamlanmamış oturumu iptal eder; bağlı numarayı ayırmaz (bunun için detachNumber).
 public function cancelConnectSession(string $id): array { return $this->delete('/connect-sessions/' . rawurlencode($id)); }

 /**
 * Uygulama rehberi (v2.23.0, contacts:read) — coexistence numaralarında telefondaki WhatsApp Business uygulaması rehberi.
 * Panel kişi rehberinden (listContacts) ayrıdır. Değişiklikler contact.synced olayıyla gelir ('*' kapsamaz).
 * $opts: phoneNumberId, updatedSince (ISO 8601), includeRemoved (bool), limit (1-200), cursor.
 */
 public function listAppContacts(array $opts = []): array
 {
 $query = ['limit' => (int) ($opts['limit'] ?? 50)];
 if (!empty($opts['phoneNumberId'])) $query['phone_number_id'] = (string) $opts['phoneNumberId'];
 if (!empty($opts['updatedSince'])) $query['updated_since'] = $opts['updatedSince'] instanceof \DateTimeInterface ? $opts['updatedSince']->format(DATE_ATOM) : (string) $opts['updatedSince'];
 if (!empty($opts['includeRemoved'])) $query['include_removed'] = 'true';
 if (!empty($opts['cursor'])) $query['cursor'] = (string) $opts['cursor'];
 return $this->get('/app-contacts?' . http_build_query($query));
 }

 /** Senkron durumu: coexistence, sync_supported, reason, initial_sync { status, requested_at, completed_at }, sayılar. */
 public function getAppContactsSyncStatus(string $phoneNumberId): array { return $this->get('/numbers/' . rawurlencode($phoneNumberId) . '/app-contacts/sync'); }

 /** Şablonları listeler. Filtreler (hepsi opsiyonel): status, category, language, q, cursor, limit. */
 public function listTemplates(array $filters = []): array
 {
 $q = [];
 foreach (['status', 'category', 'language', 'q', 'cursor', 'phone_number_id', 'waba_id'] as $k) {
 if (!empty($filters[$k])) { $q[$k] = (string) $filters[$k]; }
 }
 if (isset($filters['limit'])) { $q['limit'] = (int) $filters['limit']; }
 return $q ? $this->get('/templates?' . http_build_query($q)) : $this->get('/templates');
 }
 public function getProfile(string $phoneNumberId): array { return $this->get('/profile/' . urlencode($phoneNumberId)); }
 public function updateProfile(string $phoneNumberId, array $fields): array { return $this->patch('/profile/' . urlencode($phoneNumberId), $fields); }
 public function reportsSummary(string $period = '30d'): array { return $this->get('/reports/summary?period=' . urlencode($period)); }

 // ── Medya ────────────────────────────────────────────────────────
 // Webhook'taki data.media.media_id degerini dogrudan kullanin.
 // Depodaki dosya yollarina dogrudan HTTP erisimi KAPALIDIR.

 /** Medya kayitlarini listeler (yeniden eskiye). */
 public function listMedia(array $filtre = []): array
 {
 $q = ['limit' => (int) ($filtre['limit'] ?? 50)];
 foreach (['source', 'kind', 'phone_number_id'] as $k) {
 if (!empty($filtre[$k])) { $q[$k] = (string) $filtre[$k]; }
 }
 if (!empty($filtre['cursor'])) { $q['cursor'] = (int) $filtre['cursor']; }

 return $this->get('/media?' . http_build_query($q));
 }

 /** Dosyayi indirmeden ustveri doner. */
 public function mediaInfo(int $mediaId): array { return $this->get('/media/' . $mediaId . '?meta=1'); }

 /**
  * Medya dosyasini indirir.
  * $hedefYol verilirse diske yazar ve yolu doner; verilmezse ikili icerik doner.
  */
 public function downloadMedia(int $mediaId, ?string $hedefYol = null)
 {
 $ch = curl_init($this->baseUrl . '/media/' . $mediaId);
 $fp = null;
 if ($hedefYol !== null) {
 $fp = fopen($hedefYol, 'wb');
 if ($fp === false) {
 throw new VeriMerkeziException('Hedef dosya acilamadi: ' . $hedefYol, 0);
 }
 curl_setopt($ch, CURLOPT_FILE, $fp);
 } else {
 curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
 }
 curl_setopt_array($ch, [
 CURLOPT_HTTPHEADER => [
 'Authorization: Bearer ' . $this->apiKey,
 'User-Agent: VeriMerkezi-PHP-SDK/' . self::VERSION,
 ],
 CURLOPT_TIMEOUT => 300,
 ]);
 $govde = curl_exec($ch);
 $kod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
 curl_close($ch);
 if ($fp !== null) { fclose($fp); }

 if ($kod !== 200) {
 if ($hedefYol !== null) { @unlink($hedefYol); }
 throw new VeriMerkeziException('Medya indirilemedi (HTTP ' . $kod . ')', $kod);
 }

 return $hedefYol ?? $govde;
 }

 // ── Alıntılı cevap + tepki (2026-09-22) ────────────────────────────────
 public function sendReply(string $phoneNumberId, string $to, string $text, string $replyToWamid): array
 {
 return $this->post('/messages', ['phone_number_id' => $phoneNumberId, 'to' => $to, 'text' => $text, 'context' => ['message_id' => $replyToWamid]]);
 }
 /** emoji '' → önceki tepkiyi kaldırır. */
 public function reactToMessage(string $phoneNumberId, string $to, string $messageId, string $emoji): array
 {
 return $this->post('/messages', ['phone_number_id' => $phoneNumberId, 'to' => $to, 'type' => 'reaction', 'reaction' => ['message_id' => $messageId, 'emoji' => $emoji]]);
 }

 /** Dosyayı Meta'ya yükler → media_id (30 gün geçerli). */
 public function uploadMedia(string $phoneNumberId, string $filePath, ?string $mimeType = null): array
 {
 if (!is_file($filePath)) { throw new VeriMerkeziException('Dosya bulunamadı: ' . $filePath, 0); }
 $mime = $mimeType ?: ((new \finfo(FILEINFO_MIME_TYPE))->file($filePath) ?: 'application/octet-stream');
 $ch = curl_init($this->baseUrl . '/media');
 curl_setopt_array($ch, [
 CURLOPT_RETURNTRANSFER => true,
 CURLOPT_POST => true,
 CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'User-Agent: VeriMerkezi-PHP-SDK/' . self::VERSION],
 CURLOPT_POSTFIELDS => ['phone_number_id' => $phoneNumberId, 'file' => new \CURLFile($filePath, $mime, basename($filePath))],
 CURLOPT_TIMEOUT => 300,
 ]);
 $raw = curl_exec($ch); $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
 $j = json_decode((string) $raw, true) ?: [];
 if ($status < 200 || $status >= 300) { throw new VeriMerkeziException($j['error']['message'] ?? ('HTTP ' . $status), $status, $j['error']['code'] ?? null); }
 return $j;
 }

 /** Uzlaştırma: mesaj kayıtları (okuma — kredi düşmez). */
 public function listMessages(array $filtre): array
 {
 $q = ['phone_number_id' => (string) ($filtre['phone_number_id'] ?? ''), 'limit' => (int) ($filtre['limit'] ?? 50)];
 foreach (['since', 'cursor'] as $k) { if (!empty($filtre[$k])) { $q[$k] = (string) $filtre[$k]; } }
 return $this->get('/messages?' . http_build_query($q));
 }
 public function redeliverWebhooks(string $since): array { return $this->post('/webhooks/redeliver', ['since' => $since]); }
 public function historyImportStatus(string $phoneNumberId): array { return $this->get('/numbers/' . rawurlencode($phoneNumberId) . '/history-import'); }
 public function startHistoryImport(string $phoneNumberId): array { return $this->post('/numbers/' . rawurlencode($phoneNumberId) . '/history-import', []); }
 public function numberSettings(string $phoneNumberId, array $settings): array { return $this->patch('/numbers/' . rawurlencode($phoneNumberId) . '/settings', $settings); }
 // Numarayı hesaptan ayır (2026-10-08). $purgeMessages ZORUNLU: true = kayıtlar ≤24 saatte silinir (GERİ ALINAMAZ).
 // Olaylar: number.detached / number.purged ('*' kapsamaz). Numara Meta/WABA'da kayıtlı kalır.
 public function detachNumber(string $phoneNumberId, bool $purgeMessages, ?string $reason = null): array { $b = ['purge_messages' => $purgeMessages]; if ($reason !== null && $reason !== '') { $b['reason'] = $reason; } return $this->post('/numbers/' . rawurlencode($phoneNumberId) . '/detach', $b); }
 public function health(): array { return $this->get('/health'); }

 // ── Hesap ayarları + KVKK (2026-09-25) ───────────────────────────────
 /** $settings: revoke_edit_clean, automation_enabled, opt_out_autoreply_enabled (tüm numaralar), default_automation_enabled, default_opt_out_autoreply_enabled (yeni numaralar) — bool, en az bir alan. */
 public function accountSettings(array $settings): array { return $this->patch('/account/settings', $settings); }

 /** $retention: messages_days (1-3650), media_days (1-3650), webhook_deliveries_days (1-365) — en az bir alan. */
 public function updateRetention(array $retention): array { return $this->patch('/account/retention', $retention); }

 /** Numara kopma / kısıt / yeniden yetki nedenleri sözlüğü (2.31.0). */
 /** Hata kodları sözlüğü (2.32.0). $source: meta_message | meta_template | meta_account | meta_call | vm */
 public function getErrorCodes(?string $source = null): array
 {
 return $this->request('GET', '/meta/error-codes' . ($source ? '?source=' . rawurlencode($source) : ''));
 }

 public function getDisconnectReasons(): array
 {
 return $this->request('GET', '/meta/disconnect-reasons');
 }

 /** KVKK silme/unutulma — waId (telefon) veya userId (BSUID) zorunlu. 202 + privacy.erasure_completed olayı. */
 public function privacyErasure(?string $waId = null, ?string $userId = null, ?string $phoneNumberId = null, ?string $reference = null, ?string $scope = null): array
 {
 // $scope (v2.37.0): 'account' (varsayılan) ya da 'number' — 'number' yalnız $phoneNumberId ile verilen numaranın kayıtlarını siler.
 $body = array_filter(['wa_id' => $waId, 'user_id' => $userId, 'phone_number_id' => $phoneNumberId, 'reference' => $reference, 'scope' => $scope], fn ($v) => $v !== null);
 return $this->post('/privacy/erasure', $body);
 }

 // ── Sandbox (yalnız vmk_test_ anahtarı) ────────────────────────────────
 /** Sahte gelen mesaj enjekte eder (type: text|revoke|edit) → imzalı olaylar aboneliklere gider. $opts: from, text, original_message_id. */
 public function testInbound(string $phoneNumberId, string $type = 'text', array $opts = []): array
 {
 return $this->post('/test/inbound', ['phone_number_id' => $phoneNumberId, 'type' => $type] + $opts);
 }

 // ── Şablon yönetimi (2026-09-23) ───────────────────────────────────────
 // Şablonların oluşturulması, doğrulanması, güncellenmesi ve silinmesi.
 // $data gövdesi: waba_id VEYA phone_number_id + name + language + category
 // + components (sözleşme: docs/SDK-CONTRACT). Kategoriler: UTILITY | MARKETING
 // | AUTHENTICATION.

 /** Yeni şablon oluşturur (Meta'ya gönderilir; yanıtta status genelde PENDING). */
 public function createTemplate(array $data): array { return $this->post('/templates', $data); }

 /** Şablonu Meta'ya GÖNDERMEDEN doğrular (components + waba_id/phone_number_id zorunlu). */
 public function validateTemplate(array $data): array { return $this->post('/templates/validate', $data); }

 /** Şablonları Meta'dan ŞİMDİ senkronlar (WABA başına dakikada 1; sınırda 429 sync_rate_limited). phone_number_id opsiyonel. */
 public function syncTemplates(?string $phoneNumberId = null, ?string $wabaId = null): array
 {
  // $wabaId (v2.38.0): yalnız o işletme hesabı eşitlenir.
  $body = [];
  if ($phoneNumberId) { $body['phone_number_id'] = $phoneNumberId; }
  if ($wabaId) { $body['waba_id'] = $wabaId; }
  return $this->post('/templates/sync', $body);
 }

 /** Tek bir şablonu bileşenleriyle birlikte döner. */
 public function getTemplate(int $id): array { return $this->get('/templates/' . $id); }

 /**
 * Şablonu günceller (durum PENDING olur). $components TAM liste olmalı. $opts: category (yalnız reddedilen/duraklatılan),
 * message_send_ttl_seconds, header_media_ref, header_media_url, allow_category_change, cta_url_link_tracking_opted_out, optout_footer.
 * Onaylı şablon 24 saatte 1, 30 günde 10 düzenlenebilir (429 template_edit_limit: next_edit_at, retry_after). PATCH /templates/{id}.
 */
 public function updateTemplate(int $id, array $components, array $opts = []): array
 {
 $body = ['components' => $components];
 foreach ($opts as $k => $v) { if ($v !== null) { $body[$k] = $v; } }
 return $this->patch('/templates/' . $id, $body);
 }

 /** Şablonu siler — 2.25.0'dan beri YALNIZ bu dili (Meta: name + hsm_id). Adın tüm dilleri için deleteTemplatesByName(). */
 public function deleteTemplate(int $id): array { return $this->delete('/templates/' . $id); }

 /** Adın TÜM dillerini siler: DELETE /templates?name=… Yanıt: deleted, name, waba_id, ids, languages. Birden çok WABA'da $wabaId (ya da $phoneNumberId) verin. */
 public function deleteTemplatesByName(string $name, ?string $wabaId = null, ?string $phoneNumberId = null): array
 {
 $q = ['name' => $name];
 if ($wabaId !== null && $wabaId !== '') { $q['waba_id'] = $wabaId; }
 if ($phoneNumberId !== null && $phoneNumberId !== '') { $q['phone_number_id'] = $phoneNumberId; }
 return $this->delete('/templates?' . http_build_query($q));
 }

 /** Şablonu yeni ad/dil ile kopyalar (POST /templates/{id}/copy). $data: name (zorunlu), language, category, components, waba_id, header_media_ref … */
 public function copyTemplate(int $id, array $data): array { return $this->post('/templates/' . $id . '/copy', $data); }

 /**
  * Şablonu aynı ad ve içerikle birden çok işletme hesabına açar (v2.38.0). $wabaIds null ise hesabın diğer bütün işletmeleri.
  * Dönen: summary (created, exists, skipped, failed) + results (işletme başına waba_id, result, template_id, status, code, message).
  */
 public function copyTemplateToBusinesses(int $id, ?array $wabaIds = null): array
 {
  return $this->post('/templates/' . $id . '/copy', $wabaIds === null ? ['all_businesses' => true] : ['waba_ids' => array_values($wabaIds)]);
 }

 /**
  * Medya başlıklı şablon için örnek dosyayı yükler (POST /templates/media) → header_handle + header_media_ref.
  * $source: dosya yolu (multipart; JPEG/PNG ≤5 MB, MP4 ≤16 MB, PDF ≤100 MB) ya da ['url' => 'https://…'] / ['media_id' => '…', 'phone_number_id' => '…'].
  * $opts: format (IMAGE|VIDEO|DOCUMENT), waba_id, phone_number_id.
  * Dönen header_handle'ı HEADER example.header_handle[0]'a, header_media_ref'i createTemplate gövdesine koyun.
  */
 public function uploadTemplateMedia($source, array $opts = []): array
 {
 if (is_array($source)) { return $this->post('/templates/media', $source + $opts); }
 $filePath = (string) $source;
 if (!is_file($filePath)) { throw new VeriMerkeziException('Dosya bulunamadı: ' . $filePath, 0); }
 $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($filePath) ?: 'application/octet-stream';
 $fields = ['file' => new \CURLFile($filePath, $mime, basename($filePath))];
 foreach (['format', 'waba_id', 'phone_number_id'] as $k) { if (!empty($opts[$k])) { $fields[$k] = (string) $opts[$k]; } }
 $ch = curl_init($this->baseUrl . '/templates/media');
 curl_setopt_array($ch, [
 CURLOPT_RETURNTRANSFER => true,
 CURLOPT_POST => true,
 CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'User-Agent: VeriMerkezi-PHP-SDK/' . self::VERSION],
 CURLOPT_POSTFIELDS => $fields,
 CURLOPT_TIMEOUT => 300,
 ]);
 $raw = curl_exec($ch); $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
 $j = json_decode((string) $raw, true) ?: [];
 if ($status < 200 || $status >= 300) { throw new VeriMerkeziException($j['error']['message'] ?? ('HTTP ' . $status), $status, $j['error']['code'] ?? null, $j['error'] ?? []); }
 return $j;
 }

 // ── Webhooks ───────────────────────────────────────────────────────────
 // Webhook abonelikleri artık programatik olarak yönetilebilir:
 // createWebhook / listWebhooks / updateWebhook / deleteWebhook / testWebhook.
 // secret YALNIZCA createWebhook yanıtında bir kez döner — güvenli saklayın.
 // Gelen istekleri doğrulamak için SDK hâlâ verifyWebhookSignature() (aşağıda)
 // ve examples/php/webhook-receiver.php sağlar.
 // Not: '*' (joker), joker-dışı yeni olayları (credit.low/exhausted,
 // message.revoked/edited/history/sent, number.status_changed) KAPSAMAZ;
 // bunları almak için events listesine açıkça ekleyin.

 /** Webhook aboneliği oluşturur. events boşsa ['*'] gönderilir. secret yalnızca burada döner. */
 public function createWebhook(string $url, array $events = ['*'], ?string $description = null, ?array $phoneNumberIds = null): array
 {
 $body = ['url' => $url, 'events' => $events];
 if ($description !== null) { $body['description'] = $description; }
 if ($phoneNumberIds !== null) { $body['phone_number_ids'] = array_values($phoneNumberIds); } // v2.37.0: numara süzgeci
 return $this->post('/webhooks', $body);
 }

 /** Webhook aboneliklerini listeler (secret dönmez). */
 public function listWebhooks(): array { return $this->get('/webhooks'); }

 /** Webhook aboneliğini günceller. $fields: url?, events?, active?, description? (en az bir alan). */
 public function updateWebhook(int $id, array $fields): array { return $this->patch('/webhooks/' . $id, $fields); }

 /** Webhook aboneliğini siler. */
 public function deleteWebhook(int $id): array { return $this->delete('/webhooks/' . $id); }

 /** Aboneliğe anında bir test.ping teslimatı dener. */
 public function testWebhook(int $id): array { return $this->post('/webhooks/' . $id . '/test', []); }

 /** Secret'ı yerinde döndürür; yeni secret YALNIZCA bu yanıtta döner. $graceSeconds (0-604800, vars. 86400) boyunca eski secret ikinci imza olarak gönderilir. */
 public function rotateWebhookSecret(int $id, ?int $graceSeconds = null): array
 {
 return $this->post('/webhooks/' . $id . '/rotate-secret', $graceSeconds !== null ? ['grace_seconds' => $graceSeconds] : []);
 }

 // ── Arama (Calling) — 2026-10-08 ─────────────────────────────────────
 // Ses WebRTC ile Meta <-> sizin uç arasında akar; API yalnız SDP iletir. Kredi düşmez.
 // Olaylar: call.connect / call.status / call.terminate / call.permission_reply ('*' kapsamaz — açıkça ekleyin).
 // Yanıtta 'eligibility': eligible_inbound / eligible_outbound / checks[] (key, ok, title_tr, detail_tr, how_to_fix_tr).
 public function getCallingSettings(string $phoneNumberId, bool $raw = false): array
 {
 return $this->get('/numbers/' . rawurlencode($phoneNumberId) . '/calling' . ($raw ? '?raw=1' : ''));
 }

 /** $settings: enabled, callback_permission, call_icon_visibility, call_hours — yalnız verilenler değişir. */
 public function updateCallingSettings(string $phoneNumberId, array $settings): array
 {
 return $this->patch('/numbers/' . rawurlencode($phoneNumberId) . '/calling', $settings);
 }

 /** İşletme başlatmalı arama (kullanıcının arama izni gerekir). ['call_id' => ...] döner. */
 public function startCall(string $phoneNumberId, string $to, string $sdpOffer, ?string $bizOpaque = null): array
 {
 $body = ['phone_number_id' => $phoneNumberId, 'to' => $to, 'sdp_offer' => $sdpOffer];
 if ($bizOpaque !== null) $body['biz_opaque'] = $bizOpaque;
 return $this->post('/calls', $body);
 }

 public function preAcceptCall(string $callId, string $sdpAnswer): array { return $this->callAction($callId, 'pre_accept', ['sdp_answer' => $sdpAnswer]); }
 public function acceptCall(string $callId, string $sdpAnswer): array { return $this->callAction($callId, 'accept', ['sdp_answer' => $sdpAnswer]); }
 public function rejectCall(string $callId): array { return $this->callAction($callId, 'reject', []); }
 public function terminateCall(string $callId): array { return $this->callAction($callId, 'terminate', []); }

 public function requestCallPermission(string $phoneNumberId, string $to, ?string $body = null): array
 {
 $payload = ['phone_number_id' => $phoneNumberId, 'to' => $to];
 if ($body !== null) $payload['body'] = $body;
 return $this->post('/calls/permission-request', $payload);
 }

 public function getCallPermission(string $phoneNumberId, string $to): array
 {
 return $this->get('/calls/permission?' . http_build_query(['phone_number_id' => $phoneNumberId, 'to' => $to]));
 }

 /** $filtre: phone_number_id, from, to (ISO 8601), peer, cursor, limit */
 public function listCalls(array $filtre = []): array
 {
 $q = http_build_query(array_filter($filtre, fn ($v) => $v !== null && $v !== ''));
 return $this->get('/calls' . ($q !== '' ? '?' . $q : ''));
 }

 /** call_id '/' içerirse yol yerine '_' + gövdede call_id gönderilir. */
 private function callAction(string $callId, string $action, array $body): array
 {
 if (str_contains($callId, '/')) {
 return $this->post('/calls/_/' . $action, $body + ['call_id' => $callId]);
 }
 return $this->post('/calls/' . rawurlencode($callId) . '/' . $action, $body);
 }

 // ── Formlar (WhatsApp Flows) — 2026-10-08 ─────────────────────────────
 // Formlar WABA düzeyindedir. Yönetim kredisiz; form mesajı (sendFlow) normal mesaj gibi 1 kredi.
 // Olaylar: flow.completed / flow.status_changed ('*' kapsamaz — açıkça ekleyin).
 // $phoneNumberId (isteğe bağlı) Meta arayüzünde oluşturulmuş formu hesabınıza bağlamak içindir.
 // listFlows: $limit ≤ 200; sonraki sayfa için yanıttaki next_cursor değerini $after olarak verin (has_more: false → son sayfa).
 public function listFlows(string $phoneNumberId, ?int $limit = null, ?string $after = null): array
 {
 $q = ['phone_number_id' => $phoneNumberId];
 if ($limit !== null) $q['limit'] = $limit;
 if ($after !== null && $after !== '') $q['after'] = $after;
 return $this->get('/flows?' . http_build_query($q));
 }

 /** @param array|string $flowJson nesne (dizi) ya da JSON metni (≤ 10 MB) */
 public function createFlow(string $phoneNumberId, string $name, array $categories, $flowJson, ?string $endpointUri = null): array
 {
 $body = ['phone_number_id' => $phoneNumberId, 'name' => $name, 'categories' => array_values($categories), 'flow_json' => $flowJson];
 if ($endpointUri !== null && $endpointUri !== '') $body['endpoint_uri'] = $endpointUri;
 return $this->post('/flows', $body);
 }

 public function getFlow(string $flowId, ?string $phoneNumberId = null): array { return $this->get($this->flowPath($flowId, '', $phoneNumberId)); }
 /** Yalnız DRAFT form. */
 public function updateFlowJson(string $flowId, $flowJson, ?string $phoneNumberId = null): array { return $this->put($this->flowPath($flowId, '/json', $phoneNumberId), ['flow_json' => $flowJson]); }
 public function publishFlow(string $flowId, ?string $phoneNumberId = null): array { return $this->post($this->flowPath($flowId, '/publish', $phoneNumberId), []); }
 public function deprecateFlow(string $flowId, ?string $phoneNumberId = null): array { return $this->post($this->flowPath($flowId, '/deprecate', $phoneNumberId), []); }
 /** Yalnız DRAFT form. */
 public function deleteFlow(string $flowId, ?string $phoneNumberId = null): array { return $this->delete($this->flowPath($flowId, '', $phoneNumberId)); }

 public function getFlowPreview(string $flowId, bool $invalidate = false, ?string $phoneNumberId = null): array
 {
 $p = $this->flowPath($flowId, '/preview', $phoneNumberId);
 return $this->get($p . ($invalidate ? (str_contains($p, '?') ? '&' : '?') . 'invalidate=true' : ''));
 }

 /** $filtre: from, to (YYYY-MM-DD), metric (ENDPOINT_REQUEST_COUNT ...), granularity (DAY|HOUR|LIFETIME), phone_number_id */
 public function getFlowMetrics(string $flowId, array $filtre = []): array
 {
 $q = http_build_query(array_filter([
 'from' => $filtre['from'] ?? null, 'to' => $filtre['to'] ?? null, 'metric' => $filtre['metric'] ?? null,
 'granularity' => $filtre['granularity'] ?? null, 'phone_number_id' => $filtre['phone_number_id'] ?? null,
 ], fn ($v) => $v !== null && $v !== ''));
 return $this->get('/flows/' . rawurlencode($flowId) . '/metrics' . ($q !== '' ? '?' . $q : ''));
 }

 /**
 * Form mesajı. $flow: flow_id | flow_name, flow_token?, cta (≤20), body, header?, footer?, mode (published|draft), action?, screen, data?
 * Yanıttaki flow.flow_token, flow.completed olayında aynen döner.
 */
 public function sendFlow(string $phoneNumberId, string $to, array $flow): array
 {
 return $this->post('/messages', ['phone_number_id' => $phoneNumberId, 'to' => $to, 'type' => 'flow', 'flow' => $flow]);
 }

 /**
 * Konum mesajı (v2.21.0). latitude -90..90, longitude -180..180; name/address isteğe bağlı (≤1000). Serbest mesaj, 1 kredi.
 */
 public function sendLocation(string $phoneNumberId, string $to, float $latitude, float $longitude, ?string $name = null, ?string $address = null): array
 {
 $location = ['latitude' => $latitude, 'longitude' => $longitude];
 if ($name !== null && $name !== '') $location['name'] = $name;
 if ($address !== null && $address !== '') $location['address'] = $address;
 return $this->post('/messages', ['phone_number_id' => $phoneNumberId, 'to' => $to, 'type' => 'location', 'location' => $location]);
 }

 /**
 * Kişi kartı mesajı (v2.21.0). $contacts: [['name' => ['formatted_name' => '...'], 'phones' => [['phone' => '+905550000000', 'wa_id' => '905550000000']], ...]] — 1..20 kart.
 */
 public function sendContacts(string $phoneNumberId, string $to, array $contacts): array
 {
 return $this->post('/messages', ['phone_number_id' => $phoneNumberId, 'to' => $to, 'type' => 'contacts', 'contacts' => array_values($contacts)]);
 }

 /**
 * Etkileşimli mesaj (v2.22.0) — Meta biçiminde interactive: ['type' => 'button'|'list'|'cta_url'|'location_request_message', 'header'?, 'body', 'footer'?, 'action'].
 */
 public function sendInteractive(string $phoneNumberId, string $to, array $interactive): array
 {
 return $this->post('/messages', ['phone_number_id' => $phoneNumberId, 'to' => $to, 'type' => 'interactive', 'interactive' => $interactive]);
 }

 /**
 * Yanıt düğmeleri (v2.22.0). $buttons: [['id' => 'onay', 'title' => 'Onaylıyorum'], ...] — 1..3; title ≤20, id ≤256, body ≤1024.
 * $options: ['header' => 'metin' | ['type' => 'image', 'image' => ['link' => 'https://...']], 'footer' => 'metin' (≤60)].
 */
 public function sendButtons(string $phoneNumberId, string $to, string $bodyText, array $buttons, array $options = []): array
 {
 $i = $this->interactiveBase('button', $bodyText, $options);
 $i['action'] = ['buttons' => array_map(fn ($b) => isset($b['reply']) ? $b : ['type' => 'reply', 'reply' => ['id' => (string) $b['id'], 'title' => (string) $b['title']]], array_values($buttons))];
 return $this->sendInteractive($phoneNumberId, $to, $i);
 }

 /**
 * Liste (v2.22.0). $buttonText ≤20; $sections: [['title' => 'İstanbul', 'rows' => [['id' => 'ist-1', 'title' => 'Kadıköy', 'description' => '...']]]]
 * — 1..10 bölüm, toplam ≤10 satır; row title ≤24, description ≤72. $options: ['header' => 'metin' (≤60), 'footer' => 'metin']. body ≤4096.
 */
 public function sendList(string $phoneNumberId, string $to, string $bodyText, string $buttonText, array $sections, array $options = []): array
 {
 $i = $this->interactiveBase('list', $bodyText, $options);
 $i['action'] = ['button' => $buttonText, 'sections' => array_values($sections)];
 return $this->sendInteractive($phoneNumberId, $to, $i);
 }

 /**
 * Bağlantı düğmesi (v2.22.0). $displayText ≤20, $url http(s). Dokunma webhook olayı üretmez.
 */
 public function sendCtaUrl(string $phoneNumberId, string $to, string $bodyText, string $displayText, string $url, array $options = []): array
 {
 $i = $this->interactiveBase('cta_url', $bodyText, $options);
 $i['action'] = ['name' => 'cta_url', 'parameters' => ['display_text' => $displayText, 'url' => $url]];
 return $this->sendInteractive($phoneNumberId, $to, $i);
 }

 /**
 * Konum isteği (v2.22.0). Yalnız body (≤1024). Yanıt message.received type "location" (context.message_id = bu mesaj) olarak gelir.
 */
 public function requestLocation(string $phoneNumberId, string $to, string $bodyText): array
 {
 return $this->sendInteractive($phoneNumberId, $to, ['type' => 'location_request_message', 'body' => ['text' => $bodyText], 'action' => ['name' => 'send_location']]);
 }

 private function interactiveBase(string $type, string $bodyText, array $options): array
 {
 $i = ['type' => $type, 'body' => ['text' => $bodyText]];
 if (!empty($options['header'])) $i['header'] = is_string($options['header']) ? ['type' => 'text', 'text' => $options['header']] : $options['header'];
 if (!empty($options['footer'])) $i['footer'] = ['text' => (string) $options['footer']];
 return $i;
 }

 private function flowPath(string $flowId, string $suffix, ?string $phoneNumberId): string
 {
 return '/flows/' . rawurlencode($flowId) . $suffix . ($phoneNumberId ? '?phone_number_id=' . rawurlencode($phoneNumberId) : '');
 }

 private function get(string $path): array { return $this->request('GET', $path); }
 private function post(string $path, array $body): array { return $this->request('POST', $path, $body); }
 private function patch(string $path, array $body): array { return $this->request('PATCH', $path, $body); }
 private function put(string $path, array $body): array { return $this->request('PUT', $path, $body); }
 private function delete(string $path): array { return $this->request('DELETE', $path); }

 private function request(string $method, string $path, ?array $body = null): array
 {
 $url = $this->baseUrl . $path;
 $idempotencyKey = $this->generateUuid();
 $attempt = 0;

 while ($attempt < $this->maxRetries) {
 $attempt++;
 $ch = curl_init($url);
 $headers = [
 'Authorization: Bearer ' . $this->apiKey,
 'Content-Type: application/json',
 'Accept: application/json',
 'User-Agent: VeriMerkezi-PHP-SDK/' . self::VERSION,
 ];
 if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
 $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
 }
 curl_setopt_array($ch, [
 CURLOPT_RETURNTRANSFER => true,
 CURLOPT_CUSTOMREQUEST => $method,
 CURLOPT_HTTPHEADER => $headers,
 CURLOPT_TIMEOUT => $this->timeout,
 CURLOPT_CONNECTTIMEOUT => 10,
 ]);
 if ($body !== null) {
 curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
 }
 $raw = curl_exec($ch);
 $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
 $err = curl_error($ch);
 curl_close($ch);

 if ($err && $attempt < $this->maxRetries) { usleep($attempt * 500000); continue; }
 if ($err) throw new VeriMerkeziException('Bağlantı hatası: ' . $err, 0);

 $data = json_decode((string)$raw, true);
 if (!is_array($data)) throw new VeriMerkeziException('Geçersiz JSON yanıt', $status);

 if (($status === 429 || $status === 503) && $attempt < $this->maxRetries) {
 $retryAfter = (int) ($data['error']['retry_after'] ?? 5);
 sleep(min(30, $retryAfter));
 continue;
 }

 if ($status >= 500 && $attempt < $this->maxRetries) { usleep($attempt * 1000000); continue; }

 if ($status >= 400) {
 $errData = $data['error'] ?? [];
 throw new VeriMerkeziException(
 $errData['message'] ?? 'API hatası',
 $status,
 $errData['code'] ?? null,
 $errData
 );
 }
 return $data;
 }
 throw new VeriMerkeziException('Max retry aşıldı', 0);
 }

 private function generateUuid(): string
 {
 $data = random_bytes(16);
 $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
 $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
 return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
 }

 public static function verifyWebhookSignature(string $secret, string $body, string $signature, int $timestamp, int $toleranceSec = 300): bool
 {
 if (abs(time() - $timestamp) > $toleranceSec) return false;
 $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
 return hash_equals($expected, $signature);
 }
}

class VeriMerkeziException extends \RuntimeException
{
 public ?string $errorCode;
 public ?array $errorData;
 public function __construct(string $message, int $statusCode = 0, ?string $errorCode = null, ?array $errorData = null)
 {
 parent::__construct($message, $statusCode);
 $this->errorCode = $errorCode;
 $this->errorData = $errorData;
 }
}
