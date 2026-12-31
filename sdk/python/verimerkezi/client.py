"""
VeriMerkezi WhatsApp API — Python SDK (v2.38.2)

v2.38.2 — 2027-01-01 — Telefondan, kullanıcı adıyla yazan alıcıya gönderilen mesajlar artık mesaj geçmişinde (GET /messages) yer alır.
v2.38.1 — 2026-12-31 — RET yazan alıcıya tek çıkış onayı: platform onayından sonraki 2 dakikada gönderilen çıkış onayı metni Meta'ya iletilmez, 200 + duplicate_of_platform_confirmation: true döner, kredi düşmez
v2.38.0 — 2026-12-22 — Çok işletmeli hesapta şablon: copy_template toplu kopyalama (all_businesses / waba_ids → işletme başına sonuç), sync_templates waba_id alır; POST /messages yanlış işletmenin şablonunda 422 template_not_in_business döner
v2.37.0 — 2026-12-20 — Çok işletmeli hesaplar: abonelikten çıkış işletme bazında (contact.opt_out_changed → scope, waba_id; list_opted_out_contacts), privacy_erasure scope ('account' | 'number'), list_contacts ve list_conversions için numara süzgeci, create_webhook için numara süzgeci (phone_number_ids), number_settings → credit_limit_monthly, detach_number yanıtında meta. Yeni hatalar: recipient_opted_out (422), number_credit_limit_reached (402), number_not_allowed / phone_number_id_required / key_restricted (403, numaraya kısıtlı anahtar). Geriye dönük uyumlu.
v2.36.1 — 2026-12-20 — Çok numaralı kullanım: numbers() süzgeç alır (status, reference, waba_id) ve yanıtta connect_session_id + reference döner; list_templates'e phone_number_id / waba_id, list_media'ya phone_number_id süzgeci eklendi. quality.changed olayına phone_number_id ve waba_id eklendi.
v2.36.0 — 2026-12-20 — Bağlantı oturumları: kendi müşterilerinize yazılımınızın içinden WhatsApp numarası bağlatın; numara sizin hesabınıza eklenir. create_connect_session(), get_connect_session(), list_connect_sessions(), cancel_connect_session() eklendi. Yeni olay connect_session.completed ('*' kapsamaz); number.status_changed'de yeni event değeri CONNECTED_VIA_LINK. Özellik mesaj paketi satın almış hesaplarda açıktır (403 feature_not_enabled).
v2.35.0 — 2026-11-13 — CTWA Dönüşümleri (Conversions API for Business Messaging): send_conversion() ile
Click-to-WhatsApp satışları Meta'ya bildirilir (ctwa_clid ile; vermezseniz `to` için yakalanan kullanılır),
list_conversions() ve ctwa_click() eklendi. Yeni kapsamlar conversions:write / conversions:read. İletim için
numaranın Meta anahtarında whatsapp_business_manage_events izni gerekir.
v2.34.0 — 2026-11-08 — Webhook: message.content_available eklendi. Meta bir mesajı 131060 ("message currently
unavailable") / type:"unsupported" yer tutucusuyla verdiğinde (özellikle CTWA ilk mesajları), gerçek içerik 1-2 sn
sonra AYNI wamid ile bu olayda gelir; event["data"]["message"], message.received ile aynı şekildedir (CTWA referral
dahil). message.content_available / message.received / "*" olaylarına abone tüm webhook'lar alır; gövde olduğu gibi geçer.
v2.33.0 — 2026-10-31 — Webhook: message.received ve GET /messages yanıtına data.referral (Click-to-WhatsApp
reklam referralı: source_url/source_id/source_type/headline/body/media_type/image_url/video_url/thumbnail_url/
ctwa_clid/welcome_message). Webhook gövdesi olduğu gibi geçirildiğinden yeni metot gerekmez; alanı doğrudan
event["data"]["referral"] ile okuyun.

Kullanım:
    from verimerkezi import VeriMerkeziClient
    vm = VeriMerkeziClient('vmk_live_xxxxxxxxxxxxxxxx')
    vm.send_template('1234567890', '905551234567', 'hosgeldin_mesaji', 'tr', [
        {'type': 'body', 'parameters': [{'type': 'text', 'text': 'Ahmet'}]}
    ])

Bağımlılık: pip install requests
Belgeler: https://api.verimerkezi.app/referans/
"""

import os, re, time, uuid, hmac, hashlib
import requests
from urllib.parse import urlencode, quote

__version__ = '2.38.2'
VERSION = __version__


class VeriMerkeziException(Exception):
    def __init__(self, message: str, status_code: int = 0, error_code: str = None, error_data: dict = None):
        super().__init__(message)
        self.status_code = status_code
        self.error_code = error_code
        self.error_data = error_data or {}


class VeriMerkeziClient:
    def __init__(self, api_key: str, base_url: str = 'https://api.verimerkezi.app/wa', timeout: int = 30, max_retries: int = 3):
        if not re.match(r'^vmk_(live|test)_', api_key):
            raise ValueError('API key formatı geçersiz (vmk_live_... veya vmk_test_... olmalı)')
        self.api_key = api_key
        self.base_url = base_url.rstrip('/')
        self.timeout = timeout
        self.max_retries = max_retries

    def me(self) -> dict: return self._get('/me')
    # Süzgeçler isteğe bağlı (v2.36.1): status ('all' ya da tek durum), reference (bağlantı oturumundaki müşteri kimliğiniz), waba_id.
    def numbers(self, status=None, reference=None, waba_id=None) -> dict:
        params = {}
        if status:
            params['status'] = status
        if reference is not None and reference != '':
            params['reference'] = reference
        if waba_id:
            params['waba_id'] = waba_id
        return self._get('/numbers' + ('?' + urlencode(params) if params else ''))

    def send_template(self, phone_number_id, to, template_name, language='tr', components=None) -> dict:
        return self._post('/messages', {
            'phone_number_id': phone_number_id, 'to': to,
            'template': {'name': template_name, 'language': language, 'components': components or []},
        })

    def send_otp(self, phone_number_id, to, template_name, code, language='tr') -> dict:
        """AUTHENTICATION (OTP) şablonuyla doğrulama kodu gönderir — gövde+buton otomatik kurulur."""
        return self._post('/messages', {
            'phone_number_id': phone_number_id, 'to': to,
            'template': {'name': template_name, 'language': language, 'otp': code},
        })

    def send_text(self, phone_number_id, to, text, preview_url=False) -> dict:
        """preview_url=True → metindeki bağlantının önizlemesi gösterilir (2.32.1)."""
        body = {'body': text, 'preview_url': True} if preview_url else text
        return self._post('/messages', {'phone_number_id': phone_number_id, 'to': to, 'text': body})

    def send_image(self, phone_number_id, to, link, caption=None) -> dict:
        image = {'link': link}
        if caption is not None: image['caption'] = caption
        return self._post('/messages', {
            'phone_number_id': phone_number_id, 'to': to, 'type': 'image', 'image': image,
        })

    def send_video(self, phone_number_id, to, link, caption=None) -> dict:
        video = {'link': link}
        if caption is not None: video['caption'] = caption
        return self._post('/messages', {
            'phone_number_id': phone_number_id, 'to': to, 'type': 'video', 'video': video,
        })

    def send_audio(self, phone_number_id, to, link) -> dict:
        return self._post('/messages', {
            'phone_number_id': phone_number_id, 'to': to, 'type': 'audio', 'audio': {'link': link},
        })

    def send_document(self, phone_number_id, to, link, filename=None, caption=None) -> dict:
        document = {'link': link}
        if filename is not None: document['filename'] = filename
        if caption is not None: document['caption'] = caption
        return self._post('/messages', {
            'phone_number_id': phone_number_id, 'to': to, 'type': 'document', 'document': document,
        })

    def mark_read(self, phone_number_id, message_id, typing=False) -> dict:
        return self._post('/messages/read', {
            'phone_number_id': phone_number_id, 'message_id': message_id, 'typing': typing,
        })

    def list_contacts(self, cursor=None, limit=50, search=None, phone_number_id=None) -> dict:
        """phone_number_id (v2.37.0): yalnız o numarayla konuşması olan kişiler."""
        params = {'limit': limit}
        if cursor: params['cursor'] = cursor
        if search: params['q'] = search
        if phone_number_id: params['phone_number_id'] = phone_number_id
        return self._get('/contacts?' + urlencode(params))

    def list_opted_out_contacts(self, phone_number_id=None, waba_id=None, since=None, cursor=None, limit=50) -> dict:
        """Abonelikten çıkanlar (v2.37.0). Süzgeçsiz: hesap geneli (scope 'account');
        phone_number_id ya da waba_id ile: yalnız o işletmeye yapılan çıkışlar (scope 'business')."""
        params = {'limit': limit}
        if cursor: params['cursor'] = cursor
        if since: params['since'] = since
        if phone_number_id: params['phone_number_id'] = phone_number_id
        if waba_id: params['waba_id'] = waba_id
        return self._get('/contacts/opted-out?' + urlencode(params))

    def create_contact(self, phone, name, **extra) -> dict:
        return self._post('/contacts', {'phone': phone, 'name': name, **extra})

    def bulk_contacts(self, contacts, skip_duplicates=True) -> dict:
        return self._post('/contacts/bulk', {'contacts': contacts, 'skip_duplicates': skip_duplicates})

    # ── CTWA Dönüşümleri (Conversions API for Business Messaging) — v2.35.0 ──
    # Click-to-WhatsApp satışlarını Meta'ya bildirir. ctwa_clid vermezseniz `to` için yakalanan son tıklama kullanılır.
    def send_conversion(self, phone_number_id, event_name='Purchase', value=None, currency=None,
                        to=None, ctwa_clid=None, order_id=None, event_id=None, event_time=None, custom_data=None) -> dict:
        body = {'phone_number_id': phone_number_id, 'event_name': event_name}
        for k, v in (('value', value), ('currency', currency), ('to', to), ('ctwa_clid', ctwa_clid),
                     ('order_id', order_id), ('event_id', event_id), ('event_time', event_time), ('custom_data', custom_data)):
            if v is not None:
                body[k] = v
        return self._post('/conversions', body)

    def list_conversions(self, limit=25, phone_number_id=None) -> dict:
        params = {'limit': limit}
        if phone_number_id: params['phone_number_id'] = phone_number_id  # v2.37.0
        return self._get('/conversions?' + urlencode(params))

    def ctwa_click(self, phone_number_id, to) -> dict:
        return self._get('/conversions/click?' + urlencode({'phone_number_id': phone_number_id, 'to': to}))

    # ── Bağlantı oturumları (v2.36.0) — profile:write (oluştur/iptal), profile:read (oku) ──
    # Kendi müşterinize numara bağlatın: sunucunuzda oturumu açın, dönen connect_session['url'] adresini tarayıcıda
    # Veri Merkezi penceresi olarak açın (https://verimerkezi.app/assets/connect/vm-connect.js → VMConnect.open({ url })).
    # Numara SİZİN hesabınıza bağlanır. url YALNIZ oluşturma yanıtında döner. Sonucu get_connect_session ya da
    # connect_session.completed olayı ile sunucunuzda doğrulayın. Test anahtarıyla çalışmaz.
    # mode: any | coexistence | cloud_api — locale: tr | en — expires_in: 300-86400 sn
    def create_connect_session(self, reference=None, mode=None, locale=None, origin=None, return_url=None, expires_in=None) -> dict:
        body = {}
        if reference is not None:
            body['reference'] = str(reference)
        if mode:
            body['mode'] = mode
        if locale:
            body['locale'] = locale
        if origin:
            body['origin'] = origin
        if return_url:
            body['return_url'] = return_url
        if expires_in is not None:
            body['expires_in'] = int(expires_in)
        return self._post('/connect-sessions', body)

    def get_connect_session(self, session_id) -> dict:
        return self._get('/connect-sessions/' + quote(str(session_id), safe=''))

    # status: open | consented | connecting | completed | cancelled | expired
    def list_connect_sessions(self, status=None, reference=None, limit=50, cursor=None) -> dict:
        params = {'limit': limit}
        if status:
            params['status'] = status
        if reference is not None:
            params['reference'] = reference
        if cursor:
            params['cursor'] = cursor
        return self._get('/connect-sessions?' + urlencode(params))

    # Yalnız tamamlanmamış oturumu iptal eder; bağlı numarayı ayırmaz (bunun için detach_number).
    def cancel_connect_session(self, session_id) -> dict:
        return self._delete('/connect-sessions/' + quote(str(session_id), safe=''))

    # ── Uygulama rehberi (v2.23.0, contacts:read) ─────────────────────
    # Coexistence numaralarında telefondaki WhatsApp Business uygulaması rehberi; panel kişi rehberinden ayrıdır.
    # Değişiklikler contact.synced olayıyla gelir ('*' kapsamaz).
    def list_app_contacts(self, phone_number_id=None, updated_since=None, include_removed=False, limit=50, cursor=None) -> dict:
        params = {'limit': limit}
        if phone_number_id: params['phone_number_id'] = str(phone_number_id)
        if updated_since: params['updated_since'] = updated_since.isoformat() if hasattr(updated_since, 'isoformat') else str(updated_since)
        if include_removed: params['include_removed'] = 'true'
        if cursor: params['cursor'] = cursor
        return self._get('/app-contacts?' + urlencode(params))

    def get_app_contacts_sync_status(self, phone_number_id) -> dict:
        """Senkron durumu: coexistence, sync_supported, reason, initial_sync {status, requested_at, completed_at}, sayılar."""
        return self._get('/numbers/' + quote(str(phone_number_id)) + '/app-contacts/sync')

    # ── Şablon yönetimi (2026-09-23) ─────────────────────────────────
    def list_templates(self, status=None, category=None, language=None, q=None, cursor=None, limit=None, phone_number_id=None, waba_id=None) -> dict:
        """Şablonları listeler; tüm filtreler opsiyonel (status/category/language/q/cursor/limit).

        Argümansız çağrılabilir. Yanıt: {'templates': [...], 'has_more': ..., 'next_cursor': ...}.
        """
        params = {}
        if phone_number_id: params['phone_number_id'] = phone_number_id
        if waba_id: params['waba_id'] = waba_id
        if status:   params['status'] = status
        if category: params['category'] = category
        if language: params['language'] = language
        if q:        params['q'] = q
        if cursor:   params['cursor'] = cursor
        if limit:    params['limit'] = limit
        path = '/templates'
        if params:
            path += '?' + urlencode(params)
        return self._get(path)

    def create_template(self, data) -> dict:
        """Yeni şablon oluşturur (Meta'ya gönderilir; durum PENDING döner).

        data: waba_id VEYA phone_number_id (biri zorunlu), name, language, category,
        components (zorunlu); allow_category_change / header_media_url opsiyonel.
        """
        return self._post('/templates', data)

    def validate_template(self, data) -> dict:
        """Şablonu Meta'ya GÖNDERMEDEN doğrular. {'ok': True, 'valid': True, ...} döner."""
        return self._post('/templates/validate', data)

    def sync_templates(self, phone_number_id=None, waba_id=None) -> dict:
        """Şablonları Meta'dan ŞİMDİ senkronlar (WABA başına dakikada 1; sınırda 429 sync_rate_limited).
        waba_id (v2.38.0): yalnız o işletme hesabı eşitlenir."""
        body = {}
        if phone_number_id: body['phone_number_id'] = phone_number_id
        if waba_id: body['waba_id'] = waba_id
        return self._post('/templates/sync', body)

    def get_template(self, template_id) -> dict:
        """Tek şablonun tüm ayrıntısını (components dahil) döner. Yoksa template_not_found."""
        return self._get('/templates/' + str(int(template_id)))

    def update_template(self, template_id, components, category=None, **extra) -> dict:
        """Onaylı/reddedilmiş/duraklatılmış şablonu düzenler; durum yeniden PENDING olur (components TAM liste).

        category yalnız reddedilen/duraklatılan şablonda; extra: message_send_ttl_seconds, header_media_ref,
        header_media_url, allow_category_change, cta_url_link_tracking_opted_out, optout_footer.
        Onaylı şablon 24 saatte 1, 30 günde 10 düzenlenebilir (429 template_edit_limit: next_edit_at, retry_after).
        """
        body = {'components': components}
        if category is not None:
            body['category'] = category
        body.update({k: v for k, v in extra.items() if v is not None})
        return self._patch('/templates/' + str(int(template_id)), body)

    def delete_template(self, template_id) -> dict:
        """Şablonu siler — 2.25.0'dan beri YALNIZ bu dili (Meta: name + hsm_id).
        {'ok': True, 'deleted': True, 'id': ..., 'name': ..., 'language': ...} döner. Tüm diller için delete_templates_by_name()."""
        return self._delete('/templates/' + str(int(template_id)))

    def delete_templates_by_name(self, name, waba_id=None, phone_number_id=None) -> dict:
        """Adın TÜM dillerini siler: DELETE /templates?name=… Yanıt: deleted, name, waba_id, ids, languages.
        Birden çok WABA'da waba_id (ya da phone_number_id) verin."""
        q = {'name': name}
        if waba_id:
            q['waba_id'] = waba_id
        if phone_number_id:
            q['phone_number_id'] = phone_number_id
        return self._delete('/templates?' + urlencode(q))

    def copy_template(self, template_id, data) -> dict:
        """Şablonu yeni ad/dil ile kopyalar (POST /templates/{id}/copy). data: name (zorunlu), language, category,
        components, waba_id, header_media_ref …"""
        return self._post('/templates/' + str(int(template_id)) + '/copy', data)

    def copy_template_to_businesses(self, template_id, waba_ids=None) -> dict:
        """Şablonu aynı ad ve içerikle birden çok işletme hesabına açar (v2.38.0). waba_ids None ise hesabın
        diğer bütün işletmeleri. Dönen: summary (created, exists, skipped, failed) + results (işletme başına sonuç)."""
        body = {'all_businesses': True} if waba_ids is None else {'waba_ids': list(waba_ids)}
        return self._post('/templates/' + str(int(template_id)) + '/copy', body)

    def upload_template_media(self, source, format=None, waba_id=None, phone_number_id=None, mime_type=None) -> dict:
        """Medya başlıklı şablon için örnek dosyayı yükler (POST /templates/media).

        source: dosya yolu (multipart; JPEG/PNG ≤5 MB, MP4 ≤16 MB, PDF ≤100 MB) ya da {'url': 'https://…'} /
        {'media_id': '…', 'phone_number_id': '…'} (JSON). Dönen header_handle'ı HEADER example.header_handle[0]'a,
        header_media_ref'i create_template gövdesine koyun.
        """
        extra = {k: v for k, v in (('format', format), ('waba_id', waba_id), ('phone_number_id', phone_number_id)) if v}
        if isinstance(source, dict):
            return self._post('/templates/media', dict(source, **extra))
        with open(source, 'rb') as f:
            name = os.path.basename(source)
            files = {'file': (name, f, mime_type) if mime_type else (name, f)}
            resp = requests.post(self.base_url + '/templates/media', headers={'Authorization': f'Bearer {self.api_key}',
                                 'User-Agent': 'VeriMerkezi-Python-SDK/' + __version__},
                                 data={k: str(v) for k, v in extra.items()}, files=files, timeout=self.timeout)
        j = resp.json() if resp.content else {}
        if resp.status_code // 100 != 2:
            err = j.get('error', {}) if isinstance(j, dict) else {}
            raise VeriMerkeziException(err.get('message', f'HTTP {resp.status_code}'), resp.status_code, err.get('code'), err)
        return j

    def get_profile(self, phone_number_id) -> dict: return self._get('/profile/' + quote(phone_number_id))
    def update_profile(self, phone_number_id, fields) -> dict: return self._patch('/profile/' + quote(phone_number_id), fields)
    def reports_summary(self, period='30d') -> dict: return self._get('/reports/summary?period=' + quote(period))

    # ── Medya ─────────────────────────────────────────────────────────
    # Webhook'taki data.media.media_id degerini dogrudan kullanin.
    # Depodaki dosya yollarina dogrudan HTTP erisimi KAPALIDIR.

    def list_media(self, source=None, kind=None, cursor=None, limit=50, phone_number_id=None) -> dict:
        """Medya kayitlarini listeler (yeniden eskiye)."""
        q = ['limit=' + str(int(limit))]
        if source: q.append('source=' + quote(str(source)))
        if kind:   q.append('kind=' + quote(str(kind)))
        if cursor: q.append('cursor=' + str(int(cursor)))
        if phone_number_id: q.append('phone_number_id=' + quote(str(phone_number_id)))
        return self._get('/media?' + '&'.join(q))

    def media_info(self, media_id) -> dict:
        """Dosyayi indirmeden ustveri (boyut, tur, sha256) doner."""
        return self._get('/media/' + str(int(media_id)) + '?meta=1')

    def download_media(self, media_id, dest_path=None, chunk_size=262144):
        """
        Medya dosyasini indirir.
        dest_path verilirse diske yazar ve yolu doner; verilmezse bytes doner.
        Buyuk dosyalar parca parca akitilir — bellege tamami yuklenmez.
        """
        url = self.base_url + '/media/' + str(int(media_id))
        headers = {
            'Authorization': f'Bearer {self.api_key}',
            'User-Agent': 'VeriMerkezi-Python-SDK/' + __version__,
        }
        resp = requests.get(url, headers=headers, timeout=self.timeout, stream=True)
        if resp.status_code != 200:
            kod, mesaj = 'http_error', f'HTTP {resp.status_code}'
            try:
                hata = resp.json().get('error', {})
                kod, mesaj = hata.get('code', kod), hata.get('message', mesaj)
            except Exception:
                pass
            raise VeriMerkeziException(mesaj, resp.status_code, kod)

        if dest_path is None:
            return resp.content

        with open(dest_path, 'wb') as f:
            for parca in resp.iter_content(chunk_size=chunk_size):
                if parca:
                    f.write(parca)
        return dest_path

    # ── Alıntılı cevap + tepki (2026-09-22) ──────────────────────────
    def send_reply(self, phone_id, to, text, reply_to_wamid) -> dict:
        return self._post('/messages', {'phone_number_id': phone_id, 'to': to, 'text': text, 'context': {'message_id': reply_to_wamid}})

    def react_to_message(self, phone_id, to, message_id, emoji) -> dict:
        """emoji '' -> önceki tepkiyi kaldırır."""
        return self._post('/messages', {'phone_number_id': phone_id, 'to': to, 'type': 'reaction', 'reaction': {'message_id': message_id, 'emoji': emoji}})

    # ── Dosya yükleme -> Meta media_id ───────────────────────────────
    def upload_media(self, phone_id, file_path, mime_type=None) -> dict:
        """Dosyayı Meta'ya yükler; {'media_id': ...} döner (30 gün geçerli)."""
        with open(file_path, 'rb') as f:
            files = {'file': (os.path.basename(file_path), f, mime_type) if mime_type else (os.path.basename(file_path), f)}
            resp = requests.post(self.base_url + '/media', headers={'Authorization': f'Bearer {self.api_key}',
                                 'User-Agent': 'VeriMerkezi-Python-SDK/' + __version__},
                                 data={'phone_number_id': str(phone_id)}, files=files, timeout=self.timeout)
        j = resp.json() if resp.content else {}
        if resp.status_code // 100 != 2:
            err = j.get('error', {}) if isinstance(j, dict) else {}
            raise VeriMerkeziException(err.get('message', f'HTTP {resp.status_code}'), resp.status_code, err.get('code'))
        return j

    # ── Uzlaştırma, geçmiş, ayarlar, sağlık ──────────────────────────
    def list_messages(self, phone_id, since=None, cursor=None, limit=50) -> dict:
        q = ['phone_number_id=' + quote(str(phone_id)), 'limit=' + str(int(limit))]
        if since:  q.append('since=' + quote(str(since)))
        if cursor: q.append('cursor=' + str(int(cursor)))
        return self._get('/messages?' + '&'.join(q))

    def redeliver_webhooks(self, since) -> dict: return self._post('/webhooks/redeliver', {'since': since})
    def history_import_status(self, phone_id) -> dict: return self._get('/numbers/' + quote(str(phone_id)) + '/history-import')
    def start_history_import(self, phone_id) -> dict: return self._post('/numbers/' + quote(str(phone_id)) + '/history-import', {})
    def number_settings(self, phone_id, settings) -> dict: return self._patch('/numbers/' + quote(str(phone_id)) + '/settings', settings)
    # Numarayı hesaptan ayır (2026-10-08). purge_messages ZORUNLU: True = kayıtlar ≤24 saatte silinir (GERİ ALINAMAZ).
    # Olaylar: number.detached / number.purged ('*' kapsamaz). Numara Meta/WABA'da kayıtlı kalır.
    def detach_number(self, phone_id, purge_messages: bool, reason=None) -> dict:
        body = {'purge_messages': bool(purge_messages)}
        if reason:
            body['reason'] = reason
        return self._post('/numbers/' + quote(str(phone_id)) + '/detach', body)
    def health(self) -> dict: return self._get('/health')

    # ── Hesap ayarları + KVKK (2026-09-25) ───────────────────────────
    def account_settings(self, settings) -> dict:
        """settings: revoke_edit_clean, automation_enabled, opt_out_autoreply_enabled (tüm numaralar),
        default_automation_enabled, default_opt_out_autoreply_enabled (yeni numaralar) — bool, en az bir alan."""
        return self._patch('/account/settings', settings)

    def update_retention(self, messages_days=None, media_days=None, webhook_deliveries_days=None) -> dict:
        """KVKK saklama süreleri (gün): messages/media 1-3650, webhook_deliveries 1-365. En az bir alan."""
        body = {k: v for k, v in {'messages_days': messages_days, 'media_days': media_days,
                                  'webhook_deliveries_days': webhook_deliveries_days}.items() if v is not None}
        return self._patch('/account/retention', body)

    def get_error_codes(self, source=None) -> dict:
        """Hata kodları sözlüğü (2.32.0). source: meta_message | meta_template | meta_account | meta_call | vm."""
        return self._request('GET', '/meta/error-codes' + (('?' + urlencode({'source': source})) if source else ''))

    def get_disconnect_reasons(self) -> dict:
        """Numara kopma / kısıt / yeniden yetki nedenleri sözlüğü (2.31.0)."""
        return self._request('GET', '/meta/disconnect-reasons')

    def privacy_erasure(self, wa_id=None, user_id=None, phone_id=None, reference=None, scope=None) -> dict:
        """KVKK silme/unutulma — wa_id (telefon) veya user_id (BSUID) zorunlu. 202 + privacy.erasure_completed.
        scope (v2.37.0): 'account' (varsayılan) ya da 'number' — 'number' yalnız phone_id ile verilen numaranın kayıtlarını siler."""
        body = {}
        if scope is not None: body['scope'] = str(scope)
        if wa_id is not None: body['wa_id'] = str(wa_id)
        if user_id is not None: body['user_id'] = str(user_id)
        if phone_id is not None: body['phone_number_id'] = str(phone_id)
        if reference is not None: body['reference'] = str(reference)  # 2.29.0
        return self._post('/privacy/erasure', body)

    # ── Sandbox (yalnız vmk_test_ anahtarı) ──────────────────────────
    def test_inbound(self, phone_id, type='text', from_=None, text=None, original_message_id=None) -> dict:
        """Sahte gelen mesaj enjekte eder (type: text|revoke|edit); imzalı olaylar aboneliklere gider."""
        body = {'phone_number_id': str(phone_id), 'type': type}
        if from_ is not None: body['from'] = str(from_)
        if text is not None: body['text'] = text
        if original_message_id is not None: body['original_message_id'] = original_message_id
        return self._post('/test/inbound', body)

    # ── Webhook aboneliği yönetimi (2026-09-23) ──────────────────────
    # Webhook'lar artık API üzerinden yönetilebilir (panelden de yapılabilir).
    # Gelen olayları doğrulamak için statik verify_webhook_signature yardımcısını kullanın.
    def create_webhook(self, url, events=None, description=None, phone_number_ids=None) -> dict:
        """Webhook aboneliği oluşturur (events boşsa ['*']).

        secret YALNIZCA burada bir kez döner — saklayın. events joker ['*'] joker-DIŞI yeni
        olayları (message.revoked, credit.low, ...) kapsamaz; onları listeye açıkça ekleyin.
        """
        body = {'url': url, 'events': events or ['*']}
        if description is not None:
            body['description'] = description
        if phone_number_ids is not None:
            body['phone_number_ids'] = list(phone_number_ids)  # v2.37.0: numara süzgeci
        return self._post('/webhooks', body)

    def list_webhooks(self) -> dict:
        """Webhook aboneliklerini listeler (secret DÖNMEZ)."""
        return self._get('/webhooks')

    def update_webhook(self, webhook_id, fields) -> dict:
        """Webhook aboneliğini günceller (url/events/active/description — en az bir alan)."""
        return self._patch('/webhooks/' + str(int(webhook_id)), fields)

    def delete_webhook(self, webhook_id) -> dict:
        """Webhook aboneliğini siler. {'ok': True, 'deleted': True, 'id': ...} döner."""
        return self._delete('/webhooks/' + str(int(webhook_id)))

    def test_webhook(self, webhook_id) -> dict:
        """Aboneliğe anında test.ping teslimatı dener. {'ok': True, 'result': 'delivered'} döner."""
        return self._post('/webhooks/' + str(int(webhook_id)) + '/test', {})

    def rotate_webhook_secret(self, webhook_id, grace_seconds=None) -> dict:
        """Secret'ı yerinde döndürür; yeni secret YALNIZCA bu yanıtta döner. grace_seconds (0-604800,
        vars. 86400) boyunca eski secret X-VeriMerkezi-Signature-256-Previous ile ikinci imza olarak gönderilir."""
        body = {} if grace_seconds is None else {'grace_seconds': int(grace_seconds)}
        return self._post('/webhooks/' + str(int(webhook_id)) + '/rotate-secret', body)

    # ── Arama (Calling) — 2026-10-08 ─────────────────────────────────
    # Ses WebRTC ile Meta <-> sizin uç arasında akar; API yalnız SDP iletir. Kredi düşmez.
    # Olaylar: call.connect / call.status / call.terminate / call.permission_reply ('*' kapsamaz).
    # Yanıtta 'eligibility': eligible_inbound / eligible_outbound / checks[] (key, ok, title_tr, detail_tr, how_to_fix_tr).
    def get_calling_settings(self, phone_id, raw=False) -> dict:
        return self._get('/numbers/' + quote(str(phone_id)) + '/calling' + ('?raw=1' if raw else ''))

    def update_calling_settings(self, phone_id, settings) -> dict:
        """settings: enabled, callback_permission, call_icon_visibility, call_hours — yalnız verilenler değişir."""
        return self._patch('/numbers/' + quote(str(phone_id)) + '/calling', settings)

    def start_call(self, phone_id, to, sdp_offer, biz_opaque=None) -> dict:
        """İşletme başlatmalı arama (kullanıcının arama izni gerekir). {'call_id': ...} döner."""
        body = {'phone_number_id': str(phone_id), 'to': to, 'sdp_offer': sdp_offer}
        if biz_opaque is not None:
            body['biz_opaque'] = biz_opaque
        return self._post('/calls', body)

    def pre_accept_call(self, call_id, sdp_answer) -> dict: return self._call_action(call_id, 'pre_accept', {'sdp_answer': sdp_answer})
    def accept_call(self, call_id, sdp_answer) -> dict: return self._call_action(call_id, 'accept', {'sdp_answer': sdp_answer})
    def reject_call(self, call_id) -> dict: return self._call_action(call_id, 'reject', {})
    def terminate_call(self, call_id) -> dict: return self._call_action(call_id, 'terminate', {})

    def request_call_permission(self, phone_id, to, body=None) -> dict:
        payload = {'phone_number_id': str(phone_id), 'to': to}
        if body is not None:
            payload['body'] = body
        return self._post('/calls/permission-request', payload)

    def get_call_permission(self, phone_id, to) -> dict:
        return self._get('/calls/permission?phone_number_id=' + quote(str(phone_id)) + '&to=' + quote(str(to)))

    def list_calls(self, phone_id=None, date_from=None, date_to=None, peer=None, cursor=None, limit=50) -> dict:
        """date_from/date_to: ISO 8601; peer: karşı taraf numarası."""
        q = ['limit=' + str(int(limit))]
        if phone_id: q.append('phone_number_id=' + quote(str(phone_id)))
        if date_from: q.append('from=' + quote(date_from))
        if date_to: q.append('to=' + quote(date_to))
        if peer: q.append('peer=' + quote(str(peer)))
        if cursor: q.append('cursor=' + quote(str(cursor)))
        return self._get('/calls?' + '&'.join(q))

    def _call_action(self, call_id, action, body):
        cid = str(call_id)
        if '/' in cid:  # '/' içeren kimlik: yol yerine '_' + gövdede call_id
            return self._post('/calls/_/' + action, dict(body, call_id=cid))
        return self._post('/calls/' + quote(cid, safe='') + '/' + action, body)

    # ── Formlar (WhatsApp Flows) — 2026-10-08 ─────────────────────────
    # Formlar WABA düzeyindedir. Yönetim kredisiz; form mesajı (send_flow) normal mesaj gibi 1 kredi.
    # Olaylar: flow.completed / flow.status_changed ('*' kapsamaz — açıkça ekleyin).
    # phone_id (isteğe bağlı) Meta arayüzünde oluşturulmuş formu hesabınıza bağlamak içindir.
    # list_flows: limit ≤ 200; sonraki sayfa için yanıttaki next_cursor değerini after olarak verin (has_more: False → son sayfa).
    def list_flows(self, phone_id, limit=None, after=None) -> dict:
        q = ['phone_number_id=' + quote(str(phone_id))]
        if limit is not None: q.append('limit=' + str(int(limit)))
        if after: q.append('after=' + quote(str(after)))
        return self._get('/flows?' + '&'.join(q))

    def create_flow(self, phone_id, name, categories, flow_json, endpoint_uri=None) -> dict:
        """flow_json: dict ya da JSON metni (≤ 10 MB); categories: ['LEAD_GENERATION', ...]"""
        body = {'phone_number_id': str(phone_id), 'name': name, 'categories': list(categories), 'flow_json': flow_json}
        if endpoint_uri: body['endpoint_uri'] = endpoint_uri
        return self._post('/flows', body)

    def get_flow(self, flow_id, phone_id=None) -> dict:
        return self._get(self._flow_path(flow_id, '', phone_id))

    def update_flow_json(self, flow_id, flow_json, phone_id=None) -> dict:
        """Yalnız DRAFT form."""
        return self._put(self._flow_path(flow_id, '/json', phone_id), {'flow_json': flow_json})

    def publish_flow(self, flow_id, phone_id=None) -> dict:
        return self._post(self._flow_path(flow_id, '/publish', phone_id), {})

    def deprecate_flow(self, flow_id, phone_id=None) -> dict:
        return self._post(self._flow_path(flow_id, '/deprecate', phone_id), {})

    def delete_flow(self, flow_id, phone_id=None) -> dict:
        """Yalnız DRAFT form."""
        return self._delete(self._flow_path(flow_id, '', phone_id))

    def get_flow_preview(self, flow_id, invalidate=False, phone_id=None) -> dict:
        p = self._flow_path(flow_id, '/preview', phone_id)
        return self._get(p + (('&' if '?' in p else '?') + 'invalidate=true' if invalidate else ''))

    def get_flow_metrics(self, flow_id, date_from=None, date_to=None, metric=None, granularity=None, phone_id=None) -> dict:
        """date_from/date_to: YYYY-MM-DD; granularity: DAY | HOUR | LIFETIME"""
        q = []
        if date_from: q.append('from=' + quote(str(date_from)))
        if date_to: q.append('to=' + quote(str(date_to)))
        if metric: q.append('metric=' + quote(str(metric)))
        if granularity: q.append('granularity=' + quote(str(granularity)))
        if phone_id: q.append('phone_number_id=' + quote(str(phone_id)))
        return self._get('/flows/' + quote(str(flow_id), safe='') + '/metrics' + ('?' + '&'.join(q) if q else ''))

    def send_flow(self, phone_id, to, flow) -> dict:
        """flow: flow_id | flow_name, flow_token?, cta (≤20), body, header?, footer?, mode (published|draft), action?, screen, data?
        Yanıttaki flow.flow_token, flow.completed olayında aynen döner."""
        return self._post('/messages', {'phone_number_id': str(phone_id), 'to': str(to), 'type': 'flow', 'flow': flow})

    def send_location(self, phone_id, to, latitude, longitude, name=None, address=None) -> dict:
        """Konum (v2.21.0). latitude -90..90, longitude -180..180; name/address isteğe bağlı (≤1000). Serbest mesaj, 1 kredi."""
        location = {'latitude': float(latitude), 'longitude': float(longitude)}
        if name: location['name'] = name
        if address: location['address'] = address
        return self._post('/messages', {'phone_number_id': str(phone_id), 'to': str(to), 'type': 'location', 'location': location})

    def send_contacts(self, phone_id, to, contacts) -> dict:
        """Kişi kartı (v2.21.0). contacts: [{'name': {'formatted_name': '...'}, 'phones': [{'phone': '+905550000000', 'wa_id': '905550000000'}], ...}] — 1..20 kart."""
        return self._post('/messages', {'phone_number_id': str(phone_id), 'to': str(to), 'type': 'contacts', 'contacts': list(contacts)})

    def send_interactive(self, phone_id, to, interactive) -> dict:
        """Etkileşimli mesaj (v2.22.0) — Meta biçiminde interactive: {'type': 'button'|'list'|'cta_url'|'location_request_message', 'header'?, 'body', 'footer'?, 'action'}."""
        return self._post('/messages', {'phone_number_id': str(phone_id), 'to': str(to), 'type': 'interactive', 'interactive': interactive})

    def send_buttons(self, phone_id, to, body_text, buttons, header=None, footer=None) -> dict:
        """Yanıt düğmeleri (v2.22.0). buttons: [{'id': 'onay', 'title': 'Onaylıyorum'}] — 1..3; title ≤20, id ≤256, body ≤1024.
        header: 'metin' ya da {'type': 'image', 'image': {'link': 'https://...'}}; footer ≤60."""
        i = self._interactive_base('button', body_text, header, footer)
        i['action'] = {'buttons': [b if 'reply' in b else {'type': 'reply', 'reply': {'id': str(b['id']), 'title': str(b['title'])}} for b in buttons]}
        return self.send_interactive(phone_id, to, i)

    def send_list(self, phone_id, to, body_text, button_text, sections, header=None, footer=None) -> dict:
        """Liste (v2.22.0). button_text ≤20; sections: [{'title': 'İstanbul', 'rows': [{'id': 'ist-1', 'title': 'Kadıköy', 'description': '...'}]}]
        — 1..10 bölüm, toplam ≤10 satır; row title ≤24, description ≤72; header yalnız metin (≤60); body ≤4096."""
        i = self._interactive_base('list', body_text, header, footer)
        i['action'] = {'button': button_text, 'sections': list(sections)}
        return self.send_interactive(phone_id, to, i)

    def send_cta_url(self, phone_id, to, body_text, display_text, url, header=None, footer=None) -> dict:
        """Bağlantı düğmesi (v2.22.0). display_text ≤20, url http(s). Dokunma webhook olayı üretmez."""
        i = self._interactive_base('cta_url', body_text, header, footer)
        i['action'] = {'name': 'cta_url', 'parameters': {'display_text': display_text, 'url': url}}
        return self.send_interactive(phone_id, to, i)

    def request_location(self, phone_id, to, body_text) -> dict:
        """Konum isteği (v2.22.0). Yalnız body (≤1024). Yanıt message.received type 'location' (context.message_id = bu mesaj) olarak gelir."""
        return self.send_interactive(phone_id, to, {'type': 'location_request_message', 'body': {'text': body_text}, 'action': {'name': 'send_location'}})

    @staticmethod
    def _interactive_base(kind, body_text, header, footer):
        i = {'type': kind, 'body': {'text': body_text}}
        if header:
            i['header'] = {'type': 'text', 'text': header} if isinstance(header, str) else header
        if footer:
            i['footer'] = {'text': footer}
        return i

    def _flow_path(self, flow_id, suffix, phone_id):
        return '/flows/' + quote(str(flow_id), safe='') + suffix + ('?phone_number_id=' + quote(str(phone_id)) if phone_id else '')

    def _get(self, path): return self._request('GET', path)
    def _post(self, path, body): return self._request('POST', path, body)
    def _patch(self, path, body): return self._request('PATCH', path, body)
    def _put(self, path, body): return self._request('PUT', path, body)
    def _delete(self, path): return self._request('DELETE', path)

    def _request(self, method, path, body=None):
        url = self.base_url + path
        idempotency_key = str(uuid.uuid4())

        for attempt in range(1, self.max_retries + 1):
            headers = {
                'Authorization': f'Bearer {self.api_key}',
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'User-Agent': 'VeriMerkezi-Python-SDK/' + __version__,
            }
            if method in ('POST', 'PUT', 'PATCH', 'DELETE'):
                headers['Idempotency-Key'] = idempotency_key

            try:
                resp = requests.request(method, url, headers=headers, json=body, timeout=self.timeout)
            except requests.RequestException as e:
                if attempt < self.max_retries:
                    time.sleep(attempt * 0.5); continue
                raise VeriMerkeziException(f'Bağlantı hatası: {e}', 0)

            # 5xx ve 429 yeniden denemeleri JSON parse'tan ÖNCE — gövde JSON olmayabilir
            if resp.status_code >= 500 and resp.status_code != 503 and attempt < self.max_retries:
                time.sleep(attempt * 1.0); continue
            if resp.status_code in (429, 503) and attempt < self.max_retries:  # 2.27.0: 503 de Retry-After ile
                retry_after = 5
                try:
                    body_json = resp.json()
                    retry_after = int(body_json.get('error', {}).get('retry_after')
                                      or resp.headers.get('Retry-After', 5))
                except (ValueError, TypeError):
                    retry_after = int(resp.headers.get('Retry-After', '5'))
                time.sleep(min(30, retry_after)); continue

            try:
                data = resp.json()
            except ValueError:
                raise VeriMerkeziException('Geçersiz JSON yanıt', resp.status_code)

            if resp.status_code >= 400:
                err = data.get('error', {})
                raise VeriMerkeziException(
                    err.get('message', 'API hatası'),
                    resp.status_code, err.get('code'), err
                )
            return data

        raise VeriMerkeziException('Max retry aşıldı', 0)

    @staticmethod
    def verify_webhook_signature(secret, body, signature, timestamp, tolerance_sec=300):
        try:
            ts = int(timestamp)
        except (ValueError, TypeError):
            return False
        if abs(time.time() - ts) > tolerance_sec: return False
        expected = 'sha256=' + hmac.new(
            secret.encode('utf-8'),
            f'{timestamp}.{body}'.encode('utf-8'),
            hashlib.sha256
        ).hexdigest()
        return hmac.compare_digest(expected, signature)
