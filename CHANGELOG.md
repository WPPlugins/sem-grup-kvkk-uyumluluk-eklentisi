## Değişiklik Günlüğü

### 1.0.4
- **Paketleme hatası düzeltildi:** 1.0.0-1.0.3 sürümlerinde `assets` klasörü (kvkk-plugin.css + kvkk-plugin.js) pakete dahil edilmemişti. Sonuç: çerez bandı stilsiz görünüyordu ve "Kabul Ediyorum" butonu çerezi kaydetmediği için banner hiç kapanmıyordu. Dosyalar artık pakete dahil.

### 1.0.3
- WordPress.org geri bildirimi: `readme.txt` açıklama/kurulum/SSS İngilizce; tüm çeviri fonksiyonlarında text domain eklenti slug’ı ile eşlendi; ayarlar sayfası slug’ı güncellendi.
- Zip içinde `screenshot-*.jpg` dosyaları olmamalı (onay sonrası SVN üzerinden yüklenir).
- Küçük HTML düzeltmesi; script/style handle isimleri güncellendi.

### 1.0.2
- İçerikler için sayfa seçme (post/page) desteği eklendi; Gutenberg/Klasik editör ile hazırlanmış sayfalar kısa kodlar üzerinden gösterilebilir.
- Çok dilli yapıyla uyumlu olacak şekilde, sayfa seçimleri de dil bazlı saklanır.
- Ana sınıf ve bazı sabitler için ne yaptığını açıklayan kısa PHPDoc yorumları eklendi.

### 1.0.1
- Çok dilli (TR/EN) ayar yapısı eklendi; diller arası geçiş için admin dil seçici kullanılır.
- Eski tek-dil ayarları güncellemede otomatik korunur ve varsayılan dile taşınır.

### 1.0.0
- KVKK aydınlatma, gizlilik, çerez politikası, iptal-iade, sürdürülebilirlik ve Genel Satış Sözleşmesi kısa kodları ve ayar alanları.
- Çerez bilgilendirme bandı ve KVKK onay kutusu kısa kodu.

