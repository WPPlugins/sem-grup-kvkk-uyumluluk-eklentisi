<?php
/**
 * (2.0.0) Eski "KVKK Pro" (kvkk-uyumluluk-pro) ve ücretsiz 1.0.x'ten geçiş.
 *
 * 2.0.0, KVKK Pro 1.5.3'ün kodunu lisanssız olarak içerir ve aynı ayar,
 * tablo, çerez ve kısa kod adlarını kullanır; bu yüzden VERİ TAŞINMAZ.
 * Bu sınıf yalnız üç işi yapar:
 *
 * 1. Sürüm yükseltme (bir kez): eski lisans artıklarını siler, Pro'nun
 *    eski ayar yedeğini gerekirse geri yazar, nereden gelindiğine göre bir
 *    kerelik bilgi iletisi hazırlar. Tablolar ve zamanlanmış görevler
 *    KVKK_Plugin kurucusunda zaten kuruluyor (otomatik güncellemede
 *    etkinleştirme kancası çalışmadığı için orada).
 * 2. Pro silinirken veri koruması: Pro'nun uninstall.php'si
 *    `kvkk_plugin_settings`'i koşulsuz siler ve "verileri sil" seçeneği
 *    açıksa rıza tablosunu düşürür. Silmeden önce ayar yedeklenir, seçenek
 *    geçici olarak `no` yapılır; silmeden sonra ikisi geri yazılır.
 * 3. Bir kerelik bilgi iletisi.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class Semgrup_KVKK_Pro_Gecis {

    /** Eski Pro eklentisinin yolu (plugins klasörüne göre). */
    const PRO_DOSYA = 'kvkk-uyumluluk-pro/kvkk-uyumluluk-pro.php';

    /** Ortak ayar kaydı (Pro ve ücretsiz aynı). */
    const AYAR = 'kvkk_plugin_settings';

    /** Pro'nun "eklenti kaldırılınca rıza kayıtlarını sil" seçeneği. */
    const SILME_SECENEGI = 'kvkk_plugin_delete_data_on_uninstall';

    /** Bu sınıfın kendi kayıtları. */
    const SURUM = 'semgrup_kvkk_surum';
    const AYAR_YEDEK = 'semgrup_kvkk_pro_silme_ayar_yedegi';
    const SILME_YEDEK = 'semgrup_kvkk_pro_silme_secenek_yedegi';
    const BILDIRIM = 'semgrup_kvkk_gecis_bildirimi';

    /** Pro 1.5.x'in kendi kayıtları (2.0.0'da artık kullanılmıyor). */
    const PRO_LISANS = 'kvkk_pro_lisans';
    const PRO_GUNCELLEME_GECICI = 'kvkk_pro_guncelleme';
    const PRO_AYAR_YEDEK = 'kvkk_plugin_settings_yedek';
    const PRO_BILDIRIM = 'kvkk_pro_ucretsiz_kapatildi_bildirim_bekliyor';

    public static function init() {
        add_action('init', [__CLASS__, 'surum_yukselt'], 1);
        add_action('pre_uninstall_plugin', [__CLASS__, 'pro_silme_oncesi'], 10, 2);
        add_action('deleted_plugin', [__CLASS__, 'pro_silme_sonrasi'], 10, 2);
        add_action('admin_init', [__CLASS__, 'guvenlik_agi']);
        add_action('admin_notices', [__CLASS__, 'bildirim_goster']);
    }

    /* ------------------------------------------------------------------
     * 1. Sürüm yükseltme
     * ------------------------------------------------------------------ */

    /**
     * Kayıtlı sürüm bu sürümden küçükse (ya da yoksa) bir kez çalışır.
     * Ön yüz isteklerinde de çalışır; otomatik güncellemeden sonra kimse
     * yönetime girmese bile lisans artıkları temizlenir.
     */
    public static function surum_yukselt() {
        $onceki = (string) get_option(self::SURUM, '');
        if ('' !== $onceki && version_compare($onceki, SEMGRUP_KVKK_VERSION, '>=')) {
            return;
        }

        if ('' === $onceki) {
            $kaynak = self::nereden_gelindi();
            if ('' !== $kaynak) {
                update_option(self::BILDIRIM, $kaynak, false);
            }
        }

        // Pro'nun eski ayar yedeği: gerçek ayar yoksa geri yaz, sonra sil.
        $pro_yedek = get_option(self::PRO_AYAR_YEDEK, false);
        if (false !== $pro_yedek) {
            if (false === get_option(self::AYAR, false)) {
                update_option(self::AYAR, $pro_yedek);
            }
            delete_option(self::PRO_AYAR_YEDEK);
        }

        // Lisans artıkları (2.0.0'da lisans yok).
        delete_option(self::PRO_LISANS);
        delete_site_transient(self::PRO_GUNCELLEME_GECICI);
        delete_option(self::PRO_BILDIRIM);

        update_option(self::SURUM, SEMGRUP_KVKK_VERSION);
    }

    /**
     * İlk kez 2.0.0+ çalışırken nereden gelindiği.
     *
     * @return string pro|ucretsiz|'' (yeni kurulum)
     */
    private static function nereden_gelindi() {
        if (false !== get_option(self::PRO_LISANS, false) || self::pro_kurulu_mu()) {
            return 'pro';
        }
        if (false !== get_option(self::AYAR, false)) {
            return 'ucretsiz';
        }
        return '';
    }

    /** Pro'nun dosyası hâlâ plugins klasöründe mi (etkin olsun olmasın)? */
    private static function pro_kurulu_mu() {
        return file_exists(WP_PLUGIN_DIR . '/' . self::PRO_DOSYA);
    }

    /* ------------------------------------------------------------------
     * 2. Pro silinirken veri koruması
     * ------------------------------------------------------------------ */

    /**
     * `pre_uninstall_plugin`: Pro'nun uninstall.php'si henüz çalışmadı.
     *
     * @param string $plugin_file           Silinen eklentinin yolu.
     * @param array  $uninstallable_plugins Kaldırılabilir eklentiler.
     */
    public static function pro_silme_oncesi($plugin_file, $uninstallable_plugins = []) {
        if (self::PRO_DOSYA !== $plugin_file) {
            return;
        }

        $ayar = get_option(self::AYAR, false);
        if (false !== $ayar) {
            update_option(self::AYAR_YEDEK, $ayar, false);
        }

        $secenek = get_option(self::SILME_SECENEGI, null);
        update_option(
            self::SILME_YEDEK,
            [
                'vardi' => null !== $secenek,
                'deger' => null !== $secenek ? $secenek : '',
            ],
            false
        );
        // Pro'nun uninstall.php'si rıza tablosunu yalnız bu seçenek "yes" ise düşürür.
        update_option(self::SILME_SECENEGI, 'no');
    }

    /**
     * `deleted_plugin`: Pro'nun dosyaları silindi, uninstall.php çalıştı.
     *
     * @param string $plugin_file Silinen eklentinin yolu.
     * @param bool   $deleted     Silme başarılı mı.
     */
    public static function pro_silme_sonrasi($plugin_file, $deleted = true) {
        if (self::PRO_DOSYA !== $plugin_file) {
            return;
        }
        self::yedekten_geri_yaz();
    }

    /** Silme kancalarından biri bir nedenle çalışmadıysa bir sonraki yönetim isteğinde düzeltir. */
    public static function guvenlik_agi() {
        if (false === get_option(self::AYAR_YEDEK, false) && false === get_option(self::SILME_YEDEK, false)) {
            return;
        }
        // Pro hâlâ kuruluysa ve şu an silme isteği sürüyorsa (pre_uninstall ile
        // deleted_plugin aynı istekte) buraya gelinmez; burada yalnız artakalan
        // yedekler toplanır.
        self::yedekten_geri_yaz();
    }

    private static function yedekten_geri_yaz() {
        $ayar_yedek = get_option(self::AYAR_YEDEK, false);
        if (false !== $ayar_yedek) {
            if (false === get_option(self::AYAR, false)) {
                update_option(self::AYAR, $ayar_yedek);
            }
            delete_option(self::AYAR_YEDEK);
        }

        $silme_yedek = get_option(self::SILME_YEDEK, false);
        if (is_array($silme_yedek)) {
            if (!empty($silme_yedek['vardi'])) {
                update_option(self::SILME_SECENEGI, $silme_yedek['deger']);
            } else {
                delete_option(self::SILME_SECENEGI);
            }
        }
        if (false !== $silme_yedek) {
            delete_option(self::SILME_YEDEK);
        }
    }

    /* ------------------------------------------------------------------
     * 3. Bir kerelik bilgi iletisi
     * ------------------------------------------------------------------ */

    public static function bildirim_goster() {
        $kaynak = get_option(self::BILDIRIM, '');
        if ('' === $kaynak || !current_user_can('manage_options')) {
            return;
        }
        delete_option(self::BILDIRIM);

        $ayarlar = class_exists('KVKK_Admin_Menu') ? KVKK_Admin_Menu::tab_url('settings') : admin_url();

        if ('pro' === $kaynak) {
            $metin = __('KVKK Pro\'dan geçiş tamamlandı: ayarlarınız, rıza kayıtlarınız ve veri talepleriniz korundu. Bütün özellikler artık ücretsiz ve sol menüdeki "KVKK" altında.', 'sem-grup-kvkk-uyumluluk-eklentisi');
            if (self::pro_kurulu_mu()) {
                $metin .= ' ' . __('Eski KVKK Pro eklentisini Eklentiler ekranından silebilirsiniz; verileriniz silinmez.', 'sem-grup-kvkk-uyumluluk-eklentisi');
            }
        } else {
            $metin = __('SEM GRUP KVKK Uyumluluk Eklentisi 2.0.0: ayarlar artık sol menüdeki "KVKK" altında. Çerez kategorileri, rıza kaydı ve veri talebi formu eklendi; mevcut metinleriniz korundu.', 'sem-grup-kvkk-uyumluluk-eklentisi');
        }

        printf(
            '<div class="notice notice-success is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
            esc_html($metin),
            esc_url($ayarlar),
            esc_html__('KVKK ayarlarına git', 'sem-grup-kvkk-uyumluluk-eklentisi')
        );
    }
}
