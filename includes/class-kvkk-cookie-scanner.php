<?php
/**
 * Otomatik çerez taraması: sitenin kendi sayfalarını ziyaret edip hem
 * sunucu taraflı (Set-Cookie başlığı) hem bilinen üçüncü taraf script
 * alan adlarını (Google Analytics, Meta Pixel vb. — bunlar çerezi
 * JavaScript ile koyar, Set-Cookie başlığında görünmez) tespit eder ve
 * kategori önerir. En iyi çaba (best-effort) bir yardımcıdır; admin
 * bulguları gözden geçirip aydınlatma/çerez politikası metnine yansıtmalı
 * — otomatik olarak "doğru" kabul edilmemelidir.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Cookie_Scanner {
    const OPTION_KEY = 'kvkk_plugin_detected_cookies';
    const CRON_HOOK = 'kvkk_plugin_cookie_scan';

    /**
     * Bilinen üçüncü taraf alan adı => [kategori, sağlayıcı adı]. Site
     * kaynağında bu alan adlarından biri geçiyorsa (script src, iframe vb.)
     * "muhtemelen bu servis kullanılıyor" olarak işaretlenir. Genişletilebilir.
     */
    public static function get_known_third_parties() {
        return apply_filters('kvkk_plugin_known_third_parties', [
            'googletagmanager.com' => ['analytics', 'Google Tag Manager / Analytics'],
            'google-analytics.com' => ['analytics', 'Google Analytics'],
            'analytics.google.com' => ['analytics', 'Google Analytics'],
            'doubleclick.net' => ['marketing', 'Google Ads / DoubleClick'],
            'googlesyndication.com' => ['marketing', 'Google Ads'],
            'connect.facebook.net' => ['marketing', 'Meta (Facebook) Pixel'],
            'facebook.net' => ['marketing', 'Meta (Facebook)'],
            'hotjar.com' => ['analytics', 'Hotjar'],
            'clarity.ms' => ['analytics', 'Microsoft Clarity'],
            'ads-twitter.com' => ['marketing', 'X (Twitter) Ads'],
            'analytics.tiktok.com' => ['marketing', 'TikTok Ads'],
            'linkedin.com/px' => ['marketing', 'LinkedIn Insight Tag'],
            'snap.licdn.com' => ['marketing', 'LinkedIn Insight Tag'],
            'criteo.com' => ['marketing', 'Criteo'],
            'hs-scripts.com' => ['marketing', 'HubSpot'],
            'google.com/maps' => ['external', 'Google Maps'],
            'maps.google.' => ['external', 'Google Maps'],
            'maps.googleapis.com' => ['external', 'Google Maps'],
            'youtube.com/embed' => ['external', 'YouTube'],
            'youtube-nocookie.com/embed' => ['external', 'YouTube'],
            'player.vimeo.com' => ['external', 'Vimeo'],
        ]);
    }

    private static function guess_category_from_cookie_name($name) {
        $n = strtolower((string) $name);

        if (0 === strpos($n, 'wp-') || 0 === strpos($n, 'wordpress') || in_array($n, ['kvkk_cookie_consent', 'phpsessid'], true)) {
            return 'necessary';
        }
        if (false !== strpos($n, '_ga') || false !== strpos($n, '_gid') || false !== strpos($n, '_gat') || false !== strpos($n, 'analytics')) {
            return 'analytics';
        }
        if (false !== strpos($n, '_fbp') || false !== strpos($n, '_fbc') || false !== strpos($n, 'ads') || false !== strpos($n, 'doubleclick')) {
            return 'marketing';
        }

        return 'unknown';
    }

    private static function describe_expiry($attributes) {
        if (isset($attributes['max-age']) && is_numeric($attributes['max-age'])) {
            $seconds = (int) $attributes['max-age'];
            if ($seconds <= 0) {
                return __('Session', 'sem-grup-kvkk-uyumluluk-eklentisi');
            }
            $days = (int) floor($seconds / DAY_IN_SECONDS);
            if ($days >= 1) {
                /* translators: %d: number of days */
                return sprintf(_n('%d day', '%d days', $days, 'sem-grup-kvkk-uyumluluk-eklentisi'), $days);
            }
            return __('A few hours', 'sem-grup-kvkk-uyumluluk-eklentisi');
        }
        if (isset($attributes['expires'])) {
            $ts = strtotime((string) $attributes['expires']);
            if ($ts) {
                return gmdate('Y-m-d', $ts);
            }
        }
        return __('Session', 'sem-grup-kvkk-uyumluluk-eklentisi');
    }

    private static function parse_set_cookie_header($header_value) {
        $parts = array_map('trim', explode(';', (string) $header_value));
        if (empty($parts[0]) || false === strpos($parts[0], '=')) {
            return null;
        }
        list($name, ) = array_map('trim', explode('=', $parts[0], 2));
        if ('' === $name) {
            return null;
        }

        $attributes = [];
        for ($i = 1; $i < count($parts); $i++) {
            if ('' === $parts[$i]) {
                continue;
            }
            if (false !== strpos($parts[$i], '=')) {
                list($k, $v) = array_map('trim', explode('=', $parts[$i], 2));
                $attributes[strtolower($k)] = $v;
            } else {
                $attributes[strtolower($parts[$i])] = true;
            }
        }

        return ['name' => $name, 'attributes' => $attributes];
    }

    /**
     * Taranacak URL listesi: anasayfa + en fazla 9 yayımlanmış sayfa.
     * Tüm siteyi taramak (performans/zaman nedeniyle) kapsam dışıdır —
     * amaç, sitede kullanılan servislerin temsili bir örneklemini yakalamak.
     */
    private static function urls_to_scan() {
        $urls = [home_url('/')];
        $pages = get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 9, 'fields' => 'ids']);
        foreach ($pages as $page_id) {
            $urls[] = get_permalink($page_id);
        }
        return array_unique(array_filter($urls));
    }

    public static function scan() {
        $detected = get_option(self::OPTION_KEY, []);
        if (!is_array($detected)) {
            $detected = [];
        }
        // 1.2.0 servisleri alan adıyla saklıyordu (aynı sağlayıcı birden çok
        // satır); artık sağlayıcı adıyla. Eski anahtarları at.
        foreach (self::get_known_third_parties() as $domain => $info) {
            unset($detected['service:' . $domain]);
        }
        $now = time();
        $known_third_parties = self::get_known_third_parties();

        foreach (self::urls_to_scan() as $url) {
            $response = wp_remote_get($url, [
                'timeout' => 12,
                'redirection' => 3,
                'headers' => ['User-Agent' => 'KVKK-Cookie-Scanner/1.0'],
            ]);
            if (is_wp_error($response)) {
                continue;
            }

            // --- 1) Set-Cookie başlıkları (sunucu taraflı çerezler) ---
            $headers = wp_remote_retrieve_headers($response);
            $set_cookie = is_object($headers) || is_array($headers) ? ($headers['set-cookie'] ?? null) : null;
            $set_cookie_values = is_array($set_cookie) ? $set_cookie : (empty($set_cookie) ? [] : [$set_cookie]);

            foreach ($set_cookie_values as $header_value) {
                $parsed = self::parse_set_cookie_header($header_value);
                if (!$parsed) {
                    continue;
                }
                $name = $parsed['name'];
                $key = 'cookie:' . $name;
                $detected[$key] = [
                    'type' => 'cookie',
                    'name' => $name,
                    'category' => self::guess_category_from_cookie_name($name),
                    'duration' => self::describe_expiry($parsed['attributes']),
                    'last_seen' => $now,
                ];
            }

            // --- 2) Bilinen üçüncü taraf script/iframe alan adları ---
            $body = wp_remote_retrieve_body($response);
            foreach ($known_third_parties as $domain => $info) {
                if (false !== strpos($body, $domain)) {
                    $key = 'service:' . $info[1]; // aynı sağlayıcının birden çok alan adı tek satır
                    $detected[$key] = [
                        'type' => 'service',
                        'name' => $info[1],
                        'category' => $info[0],
                        'duration' => '',
                        'last_seen' => $now,
                    ];
                }
            }
        }

        update_option(self::OPTION_KEY, $detected, false);
        update_option(self::OPTION_KEY . '_last_scan', $now, false);

        return $detected;
    }

    public static function get_detected() {
        $detected = get_option(self::OPTION_KEY, []);
        return is_array($detected) ? $detected : [];
    }

    public static function get_last_scan_time() {
        return (int) get_option(self::OPTION_KEY . '_last_scan', 0);
    }
}
