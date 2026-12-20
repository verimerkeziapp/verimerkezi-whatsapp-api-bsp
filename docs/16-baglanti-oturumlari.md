# 16 · Bağlantı Oturumları (müşterilerinize numara bağlatın)

> API 2.36.1 · Güncel ve tam sürüm: <https://api.verimerkezi.app/baglanti-oturumlari.html> · Referans: <https://api.verimerkezi.app/referans/connect-sessions.html>

Yazılımınızı kullanan işletmelerin kendi WhatsApp numaralarını bağlaması gerekiyorsa, onları Veri Merkezi paneline göndermeniz gerekmez. Sunucunuz bir **bağlantı oturumu** açar, yazılımınız müşterinize Veri Merkezi bağlantı penceresini gösterir, müşteri adımları tamamlar ve numara **sizin hesabınıza** eklenir. Müşteriniz için ayrı üyelik açılmaz; numaranın mesajları sizin API anahtarınızla gönderilir ve sizin mesaj kredinizden düşer.

| Uç | Ne yapar |
|---|---|
| `POST /connect-sessions` | Bir müşteri için tek kullanımlık bağlantı adresi üretir. |
| `GET /connect-sessions/{id}` | Oturumun durumunu ve bağlanan numarayı verir. |
| `GET /connect-sessions` | Oturumları listeler. |
| `DELETE /connect-sessions/{id}` | Kullanılmamış adresi iptal eder. |
| `connect_session.completed` olayı | Numara bağlanınca sunucunuza haber verir. |

Kapsam: okuma `profile:read`, oluşturma ve iptal `profile:write`. Kredi düşmez.

> **Kimler kullanabilir:** Özellik, mesaj paketi satın almış hesaplarda kendiliğinden açıktır. Diğer hesaplarda uçlar `403 feature_not_enabled` döner; paket satın aldığınızda başka bir işlem gerekmeden açılır. Test anahtarıyla (`vmk_test_`) oturum açılamaz, çünkü gerçek numara bağlanır.

## Nasıl çalışır

1. Müşteriniz yazılımınızda "WhatsApp numaramı bağla" düğmesine basar.
2. Sunucunuz `POST /connect-sessions` çağırır ve yanıttaki `url` değerini tarayıcıya verir.
3. Tarayıcı bu adresi küçük bir pencerede açar. Pencere Veri Merkezi alan adındadır.
4. Müşteriniz işletme bilgilerini yazar, koşulları kabul eder ve Facebook penceresindeki adımları tamamlar. Numarasını WhatsApp Business uygulamasıyla birlikte kullanacaksa bu sırada telefonuyla bir karekod okutur.
5. Numara hesabınıza bağlanır. Pencere sonucu sayfanıza bildirir, sunucunuza `connect_session.completed` olayı gelir.
6. `numbers[].phone_number_id` değeriyle mesaj göndermeye başlarsınız.

Pencerenin Veri Merkezi alan adında açılması zorunludur: Meta, bağlantı adımlarını yalnız kayıtlı alan adlarında çalıştırır. Bu yüzden sayfa `iframe` içine gömülemez; açılır pencere olarak gösterilir.

## 1. Oturumu sunucunuzda açın

```bash
curl -X POST "https://api.verimerkezi.app/wa/connect-sessions" \
  -H "Authorization: Bearer $VM_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "reference": "musteri-4821",
    "origin": "https://yaziliminiz.com",
    "return_url": "https://yaziliminiz.com/whatsapp/tamam"
  }'
```

```json
{
  "ok": true,
  "connect_session": {
    "id": "cs_3f9a1c2e7b4d5a6f8e0c1b2d",
    "status": "open",
    "reference": "musteri-4821",
    "mode": "any",
    "url": "https://verimerkezi.app/wa-baglan/Qm3x…",
    "expires_at": "2026-12-20T15:00:00+03:00"
  }
}
```

| Alan | Ne işe yarar |
|---|---|
| `reference` | Kendi müşteri kimliğiniz. Sorguda, listede ve webhook'ta geri döner; oturumu müşterinizle eşlemenin en kolay yoludur. |
| `origin` | Pencereyi açan sayfanızın kökeni. Sonuç iletisi yalnız bu kökene gönderilir. Vermezseniz ileti gönderilmez. |
| `return_url` | Açılır pencere engellenirse sayfa aynı sekmede açılır; işlem bitince bu adrese dönülür. |
| `mode` | `any` (müşteri seçer), `coexistence` (WhatsApp Business uygulamasıyla birlikte, karekodla) ya da `cloud_api` (numara yalnız API ile kullanılır). |
| `locale` | Sayfa dili: `tr` ya da `en`. |
| `expires_in` | Adresin geçerlilik süresi, saniye. Varsayılan 3600, en fazla 86400. |

> **Not:** `url` yalnız bu yanıtta döner ve tek bir numara bağlantısı için geçerlidir. API anahtarınızı tarayıcıya koymayın; oturumu her zaman sunucunuzda açın. `id` değerini müşteri kaydınızla birlikte saklayın.

## 2. Pencereyi yazılımınızda açın

Hazır betiği sayfanıza ekleyin:

```html
<script src="https://verimerkezi.app/assets/connect/vm-connect.js"></script>

<button id="wa-bagla">WhatsApp numaramı bağla</button>

<script>
document.getElementById('wa-bagla').addEventListener('click', async function () {
  // Kendi sunucunuz POST /connect-sessions çağırır ve url değerini döner
  const { url } = await fetch('/api/whatsapp/baglanti-ac', { method: 'POST' }).then(r => r.json());

  VMConnect.open({
    url: url,
    onComplete: function (sonuc) {
      // sonuc.connect_session_id, sonuc.reference, sonuc.numbers[0].phone_number_id
      // Kesin sonucu sunucunuzda doğrulayın (3. adım)
    },
    onClose: function () {
      // Müşteri pencereyi tamamlamadan kapattı; aynı adres süresi dolana kadar yeniden açılabilir
    }
  });
});
</script>
```

Tarayıcılar açılır pencereye yalnız bir tıklamanın hemen ardından izin verir. Tıklama ile `VMConnect.open` arasında uzun süren bir istek varsa pencere engellenebilir. İki çözüm var: adresi sayfa yüklenirken önceden hazırlayın ya da `return_url` verin. Pencere engellenirse betik sayfayı aynı sekmede açar ve işlem bitince `return_url` adresine `connect_session` ile `status` sorgu parametreleriyle döner. Engellemeyi kendiniz ele almak isterseniz `onBlocked` işlevi verin.

Adres önceden hazırsa JavaScript yazmadan da kullanabilirsiniz:

```html
<button data-vm-connect-url="https://verimerkezi.app/wa-baglan/…">WhatsApp numaramı bağla</button>

<script>
document.addEventListener('vmconnect:complete', function (e) { console.log(e.detail); });
document.addEventListener('vmconnect:close', function () { /* tamamlanmadan kapandı */ });
</script>
```

Betiği kullanmak zorunda değilsiniz; `window.open(url)` ile de açabilirsiniz. O durumda sonuç iletisini kendiniz dinlersiniz: ileti `{ source: "verimerkezi-connect", status: "completed", connect_session_id, reference, result, numbers }` biçimindedir ve `https://verimerkezi.app` kökeninden gelir. İletinin kökenini mutlaka denetleyin.

## 3. Sonucu sunucunuzda doğrulayın

Tarayıcıdan gelen ileti bilgi amaçlıdır. Numarayı müşterinizle eşlemeden önce sunucunuzda doğrulayın: webhook'u dinleyin ya da oturumu sorgulayın.

```bash
curl "https://api.verimerkezi.app/wa/connect-sessions/cs_3f9a1c2e7b4d5a6f8e0c1b2d" \
  -H "Authorization: Bearer $VM_API_KEY"
```

```json
{
  "ok": true,
  "connect_session": {
    "id": "cs_3f9a1c2e7b4d5a6f8e0c1b2d",
    "status": "completed",
    "reference": "musteri-4821",
    "result": "active",
    "customer": { "company": "Örnek Kuaför Ltd.", "name": "Ayşe Yılmaz", "email": "ayse@ornek.com", "phone": "+905550000000" },
    "numbers": [
      { "phone_number_id": "1234567890", "waba_id": "1029384756", "display_phone_number": "+90 555 000 00 00",
        "verified_name": "Örnek Kuaför", "status": "active", "connection_type": "coexistence" }
    ]
  }
}
```

`result` değeri `pending` ise Meta numarayı etkinleştiriyordur; bu genellikle bir saat içinde biter. Numara hazır olduğunda `number.status_changed` olayı `event: "ACTIVATED"`, `status: "connected"` ile gelir; aynı bilgiyi `GET /numbers` ile de okuyabilirsiniz.

Webhook aboneliğinizde `connect_session.completed` olayını seçin. Bu olay `*` aboneliğine dahil değildir. Aynı bağlantıda `number.status_changed` olayı da `event: "CONNECTED_VIA_LINK"` değeriyle ve `connect_session_id`, `reference` alanlarıyla gelir.

## Oturum durumları

| Durum | Anlamı |
|---|---|
| `open` | Adres üretildi, müşteri henüz bilgilerini yazmadı. |
| `consented` | Müşteri bilgilerini yazdı ve koşulları kabul etti; Facebook adımlarını tamamlaması bekleniyor. |
| `connecting` | Numara o anda bağlanıyor. |
| `completed` | Numara hesabınıza bağlandı. Oturum yeniden kullanılamaz. |
| `cancelled` | Oturumu iptal ettiniz. |
| `expired` | Süresi doldu. Yeni oturum açın. Bu durum saklanmaz; `expires_at` geçince hesaplanır. |

Bağlantı başarısız olursa oturum `consented` durumunda kalır, `last_error` alanı nedeni gösterir ve müşteri aynı pencerede yeniden deneyebilir. Bir oturumda en fazla 8 deneme yapılabilir.

## Müşteriniz neyi görür ve kabul eder

Bağlantı sayfası müşterinize şunları açıkça söyler ve onayını kaydeder:

- Numaranın sizin Veri Merkezi hesabınıza bağlanacağını ve bu numarayla mesaj gönderip alabileceğinizi.
- Mesajların sizin adınıza Veri Merkezi sistemlerinde işlendiğini.
- Meta'nın WhatsApp Business koşullarını Meta'nın kendi penceresinde kabul edeceğini.

Sayfada ve Meta'nın penceresinde hizmet sağlayıcı olarak Veri Merkezi görünür; bu değiştirilemez. Müşterinizin yazdığı işletme adı, yetkili adı, e-posta ve onay zamanı oturumun `customer` alanında size de sunulur.

Kendi müşterilerinizle aranızdaki sözleşmede WhatsApp kullanımına ilişkin koşulları belirtmek sizin sorumluluğunuzdadır. Meta'nın kuralları gereği WhatsApp Business Platform'un kendisini yeniden satamazsınız; kendi yazılımınızın ve hizmetinizin bedelini alabilirsiniz.

## Sık karşılaşılan durumlar

| Durum | Ne olur |
|---|---|
| Numara başka bir Veri Merkezi hesabında etkin | Bağlantı reddedilir (`last_error.code`: `number_owned_by_other_account`). Numara önce o hesaptan ayrılmalıdır. |
| Müşteri pencereyi yarıda kapattı | `onClose` çağrılır. Oturum açık kalır; aynı adres süresi dolana kadar yeniden açılabilir. |
| Müşteri aynı numarayı ikinci kez bağladı | Çift kayıt oluşmaz; mevcut numara yeniden yetkilendirilir. |
| Hesabınızda numara hakkı sınırı var | Sınır doluysa bağlantı reddedilir (`line_limit_reached`). Varsayılan olarak numara sınırı yoktur. |
| Numarayı sonradan ayırmak istiyorsunuz | `POST /numbers/{phone_number_id}/detach` kullanın. Oturumu iptal etmek bağlı numarayı ayırmaz. |

## Birden fazla işletmeyle çalışma

Hesabınıza 20 müşterinizin numarası bağlandıysa her biri ayrı bir numaradır ve her istekte hangisini kullanacağınızı siz seçersiniz. Numaraların mesajları, konuşmaları ve aramaları birbirinden ayrı tutulur; bazı kaynaklar ise hesabınızın tamamı için ortaktır. Tasarımınızı buna göre yapın.

### Numarayı seçme ve müşterinizle eşleme

- **Gönderim:** `POST /messages` isteğinde `phone_number_id` zorunludur. Mesaj o numaradan gider.
- **Eşleme:** Oturumu açarken verdiğiniz `reference`, `GET /numbers` yanıtında her numarayla birlikte döner. `GET /numbers?reference=musteri-4821` yalnız o müşterinizin numaralarını verir.
- **Geçmiş:** `GET /messages` her çağrıda tek numara ister (`phone_number_id` zorunlu). Bütün müşterileriniz için numara başına ayrı çağrı yapın.

```bash
curl "https://api.verimerkezi.app/wa/numbers?reference=musteri-4821" \
  -H "Authorization: Bearer $VM_API_KEY"
```

```json
{
  "ok": true,
  "numbers": [
    { "phone_number_id": "1234567890", "waba_id": "1029384756", "display_phone_number": "+90 555 000 00 00",
      "status": "active", "connect_session_id": "cs_3f9a1c2e7b4d5a6f8e0c1b2d", "reference": "musteri-4821" }
  ]
}
```

> **Not:** Eşlemeyi kendi veritabanınızda da saklayın (`phone_number_id` → müşteri kaydınız). Gelen her olayı bu tabloyla yönlendirirsiniz.

### Gelen olayları ayırma

Webhook aboneliği hesap düzeyindedir: bütün numaralarınızın olayları aynı adrese gelir. Hangi numaraya ait olduğunu olayın içindeki kimlikten anlarsınız.

| Olay grubu | Taşıdığı kimlik |
|---|---|
| Mesaj, arama, uygulama rehberi, numara ve kalite olayları | `phone_number_id` |
| Şablon olayları, `account.alert`, `account.review_changed`, `flow.status_changed` | `waba_id` |
| `credit.low`, `credit.exhausted` | Yok; hesabın tamamı içindir |

`waba_id` taşıyan olayları `GET /numbers?waba_id=…` ile numaraya ve müşterinize bağlayabilirsiniz. Her olayın tam yükü [webhook olayları referansında](https://api.verimerkezi.app/referans/webhook-olaylari.html) yazar.

### Şablonlar her işletmenin kendi hesabındadır

Şablon numaraya değil, numaranın bağlı olduğu WhatsApp işletme hesabına (WABA) aittir. Müşterileriniz ayrı işletmeler olduğu için her birinin şablonları ayrıdır ve Meta her birini ayrı onaylar.

- Bir numaranın kullanabileceği şablonlar: `GET /templates?phone_number_id=…`
- Şablon oluştururken `phone_number_id` ya da `waba_id` verin.
- Aynı şablonu başka bir müşterinizde kullanmak için `POST /templates/{id}/copy` ile o işletme hesabına kopyalayın; kopya Meta onayına yeniden girer.
- Şablon, gönderen numaranın işletme hesabında yoksa gönderim `template_not_in_waba` hatası verir.

### Hesabın tamamı için ortak olanlar

| Kaynak | Davranış | Ne yapmalısınız |
|---|---|---|
| Mesaj kredisi | Tek havuz. Bütün numaraların gönderimi aynı bakiyeden düşer; bakiye biterse hepsi `insufficient_credits` alır. | `credit.low` olayını izleyin. Müşteri başına tüketimi kendi sayacınızla ya da `GET /reports/summary` içindeki numara kırılımıyla izleyin. |
| Hız sınırı | Anahtar ve hesap başınadır, numara başına değil. Bütün numaralar aynı dakikalık bütçeyi paylaşır. | Toplu gönderimleri kuyruğa alın; `429` yanıtında `Retry-After` süresince bekleyin. Daha yüksek sınır için bize yazın. |
| Kişi rehberi | `GET /contacts` hesap genelidir; aynı telefon tek kayıttır. Müşterilerinizin kişileri bu listede ayrılmaz. | Müşteri başına kişi listesini kendi tarafınızda tutun. |
| Abonelikten çıkanlar | Bir kişi numaralarınızdan birine RET yazdığında kayıt hesap genelinde tutulur. `contact.opt_out_changed` olayındaki `phone_number_id`, kişinin hangi numaraya yazdığını gösterir. | Olayı dinleyin ve pazarlama gönderiminden önce kendi listenizi denetleyin. |
| API anahtarı | Hesaptaki bütün numaralara erişir. | Anahtarı yalnız kendi sunucunuzda tutun; müşterilerinize vermeyin. |
| Hesap ayarları | `PATCH /account/settings` bütün numaralara uygulanır. | Tek numara için `PATCH /numbers/{phone_number_id}/settings` kullanın. |
| Bildirimler | Şablon onayı, numara durumu ve kalite bildirimleri hesap sahibine, yani size gelir. | Müşterinize iletmeniz gerekenleri webhook olaylarından üretin. |

Medya yüklerken (`POST /media`) dosyayı gönderimi yapacak numarayla yükleyin; `GET /media?phone_number_id=…` bir numaranın medyasını listeler.

### Müşteriniz ayrılırsa

`POST /numbers/{phone_number_id}/detach` numarayı hesabınızdan ayırır. Müşteriniz numarasını başka bir yerde kullanacaksa `purge_messages: true` ile ayırın; kayıtlar en geç 24 saatte silinir ve geri alınamaz. Kayıtları silinmemiş bir numara başka bir Veri Merkezi hesabına bağlanamaz.

## Sınırlar

- Aynı anda en fazla 500 açık oturum (`429 too_many_open_sessions`).
- Adres en fazla 24 saat geçerlidir; tek numara bağlantısında tükenir.
- Meta, bir sağlayıcı üzerinden haftalık bağlanabilecek yeni WhatsApp hesabı sayısını sınırlar. Kısa sürede çok sayıda müşteri bağlamayı planlıyorsanız önceden bize yazın.

## SDK ile

```javascript
const { VeriMerkeziClient } = require('./sdk/nodejs/lib/verimerkezi-client');
const vm = new VeriMerkeziClient(process.env.VM_API_KEY);

const { connect_session } = await vm.createConnectSession({
  reference: 'musteri-4821',
  origin: 'https://yaziliminiz.com',
});
// connect_session.url değerini tarayıcıya verin

const durum = await vm.getConnectSession(connect_session.id);
if (durum.connect_session.status === 'completed') {
  const numara = durum.connect_session.numbers[0].phone_number_id;
}
```
