# SEM GRUP KVKK Uyumluluk Eklentisi

**Sürüm:** 1.0.2

## Kurulum

1. `kvkk-plugin` klasörünü zipleyin (içinde `kvkk-plugin.php` ve `assets` klasörü olsun).
2. WordPress: **Eklentiler → Yeni Ekle → Eklenti Yükle** ile zip dosyasını yükleyin ve etkinleştirin.

## Güncellemeler

### 1.0.2

- Her içerik için (KVKK Aydınlatma, Gizlilik, Çerez, İptal/İade, Sürdürülebilirlik, Genel Sözleşme) **düz metin alanına ek olarak sayfa seçme** desteği eklendi.
- Kısa kodlar, varsa seçili sayfanın içeriğini (`the_content` filtresiyle) gösterir; sayfa seçilmemişse eski metin alanını kullanmaya devam eder.
- Kodun başına, sınıfın ve sabitlerin ne işe yaradığını anlatan açıklama yorumları eklendi.

### 1.0.0 → 1.0.1

- Eski ayarlarınız **silinmez**; aynen korunur.
- İlk kayıtta mevcut tek-dil ayarlarınız otomatik olarak “Türkçe” diline taşınır. İkinci dili (ör. English) panelden seçip aynı alanları doldurmanız yeterlidir.

## Çok Dilli Kullanım (2 dil)

1. **Ayarlar → KVKK Ayarları** sayfasında üstte **“Düzenlenen dil”** açılır listesinden dili seçin (Türkçe / English).
2. Her dil için metinleri ayrı ayrı girin ve **Kaydet**’e basın.
3. Sitede ziyaretçinin dili (Polylang, WPML veya site diline göre) otomatik algılanır; o dilde kaydettiğiniz metinler gösterilir.

### Dil algılama sırası

- Polylang: `pll_current_language()`
- WPML: `ICL_LANGUAGE_CODE` / `wpml_current_language`
- Diğer: WordPress `get_locale()` (tr_TR → tr, en_US → en)

### Ek diller

Farklı dil kodları eklemek için tema veya bir eklentide:

```php
add_filter('kvkk_plugin_languages', function ($langs) {
    $langs['de'] = 'Deutsch';
    return $langs;
});
```

## Kısa kodlar

| Kısa kod | Açıklama |
|----------|----------|
| `[kvkk_aydinlatma]` | KVKK aydınlatma metni |
| `[kvkk_gizlilik]` | Gizlilik politikası |
| `[kvkk_iptal]` | İptal ve iade koşulları |
| `[kvkk_cerez_politikasi]` | Çerez politikası |
| `[kvkk_surdurulebilirlik]` | Sürdürülebilirlik metni |
| `[kvkk_genel_sozlesme]` | Genel satış ve hizmet sözleşmesi |
| `[kvkk_checkbox]` | Formlarda KVKK onay kutusu |

Çok dilli sitede her dilde aynı kısa kodu kullanın; içerik otomatik olarak o dilde gösterilir.
