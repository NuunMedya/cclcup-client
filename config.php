<?php
/**
 * CCL CUP — site ayarları.
 *
 * Tüm veriler elitlig-server'dan (elitlig.com'un kullandığı API) sunucu
 * tarafında çekilir. Tarayıcı API'ye hiç gitmez; bu yüzden elitlig-server'da
 * CORS ayarı yapmaya gerek yoktur.
 *
 * Ortam değişkenleriyle (ör. Apache SetEnv / hosting paneli) her ayar
 * ezilebilir; tanımlı değilse aşağıdaki varsayılanlar kullanılır.
 */

$env = static function (string $key, $default) {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

$config = [
    // elitlig-server adresi (sonunda / olmadan)
    'api_base'   => rtrim($env('CCL_API_BASE', 'https://elitlig-api-88a866b7a4da.herokuapp.com'), '/'),

    // elitlig.com'daki CCL CUP kapsamı: Ankara / CCL CUP / CCL 2026 GÜZ SEZONU
    'city_id'    => (int) $env('CCL_CITY_ID', 1),
    'league_id'  => (int) $env('CCL_LEAGUE_ID', 100),
    // Yeni sezon açıldığında yalnızca bu değeri değiştirmek yeterli.
    // 0 verilirse ligin en güncel (arşivlenmemiş) sezonu otomatik seçilir.
    'season_id'  => (int) $env('CCL_SEASON_ID', 193),

    // Logo ve fotoğrafların bulunduğu medya sunucusu. Bu adresteki görseller
    // ziyaretçiye img.php üzerinden kendi alan adımızla sunulur.
    'media_base' => rtrim($env('CCL_MEDIA_BASE', 'https://elitlig-space.fra1.digitaloceanspaces.com'), '/'),

    // API yanıtlarının dosya önbelleğinde tutulma süresi (saniye)
    'cache_ttl'  => (int) $env('CCL_CACHE_TTL', 60),
    'cache_dir'  => __DIR__ . '/cache',
    'timeout'    => (int) $env('CCL_API_TIMEOUT', 15),

    // Geçmiş sezonların bulunduğu arşiv sitesi
    'archive_url' => $env('CCL_ARCHIVE_URL', 'https://arsiv.cclcup.com'),

    // Site bilgileri
    'site_name'  => 'CCL CUP',
    'site_title' => 'Natura Dünyası CCL CUP — Kurumlar Arası Futbol Turnuvası',
    'site_url'   => rtrim($env('CCL_SITE_URL', 'https://cclcup.com'), '/'),

    // İletişim / sosyal medya (boş bırakılanlar gösterilmez)
    'contact' => [
        'phone'     => $env('CCL_PHONE', '0535 935 25 50'),
        'email'     => $env('CCL_EMAIL', 'info@cclcup.com'),
        'instagram' => $env('CCL_INSTAGRAM', ''),
        'whatsapp'  => $env('CCL_WHATSAPP', ''),
        'address'   => $env('CCL_ADDRESS', 'Ankara'),
    ],

    // Kayıt formu (cclcup.com/kayit-formu)
    'registration' => [
        // Takım başına katılım ücreti (KDV hariç, TL) ve KDV oranı (%)
        'price'          => (int) $env('CCL_KAYIT_UCRET', 95000),
        // Birden fazla takımla katılımda takım başı ücret (KDV hariç, TL);
        // erken kayıt indirimi bunun üzerine ayrıca uygulanır
        'multi_price'    => (int) $env('CCL_KAYIT_COKLU_UCRET', 90000),
        'vat_rate'       => (int) $env('CCL_KAYIT_KDV', 20),
        // Erken kayıt indirimi (%) ve son günü (bu günün sonuna kadar geçerli)
        'early_discount' => (int) $env('CCL_KAYIT_ERKEN_INDIRIM', 20),
        'early_deadline' => $env('CCL_KAYIT_ERKEN_SON', '2027-01-20'),
        // Birden fazla takımla katılımda seçilebilecek en fazla takım sayısı
        'max_teams'      => (int) $env('CCL_KAYIT_MAKS_TAKIM', 10),
        // Yeni kayıtların e-postayla bildirileceği adres (boşsa e-posta gönderilmez,
        // kayıtlar yine de kayitlar/ klasörüne yazılır)
        'notify_email'   => $env('CCL_KAYIT_EPOSTA', 'info@cclcup.com'),
        // E-postaların gönderen adresi (SMTP kullanılıyorsa smtp.from / smtp.user geçerlidir)
        'from_email'     => $env('CCL_KAYIT_GONDEREN', 'info@cclcup.com'),
        'dir'            => __DIR__ . '/kayitlar',
        // Kayıt yönetim sayfası (cclcup.com/kayitlar-yonetim) şifresinin özeti.
        // Şifreyi değiştirmek için: php -r "echo password_hash('YENİ-ŞİFRE', PASSWORD_DEFAULT);"
        // çıktısını buraya ya da CCL_YONETIM_SIFRE_HASH ortam değişkenine yazın.
        'admin_password_hash' => $env('CCL_YONETIM_SIFRE_HASH', '$2y$10$Iq1ViBtqzvG6RXG64pwEtOBUNLQdkoH3l3NNefB8m6Q4Gqr2XPxHe'),
        // Ödemenin yapılacağı hesap (boş bırakılanlar gösterilmez)
        'bank' => [
            'holder' => $env('CCL_BANKA_HESAP_SAHIBI', 'Nuun Grup Medya Yazılım LTD ŞTİ'),
            'bank'   => $env('CCL_BANKA_ADI', 'Denizbank'),
            'branch' => $env('CCL_BANKA_SUBE', 'Ostim Şubesi'),
            'iban'   => $env('CCL_BANKA_IBAN', 'TR68 0013 4000 0209 0821 7000 01'),
        ],
    ],

    // E-posta gönderimi (SMTP). Sunucu (host) boşsa PHP mail() denenir; paylaşımlı
    // hostinglerde mail() ile giden e-postalar çoğunlukla ulaşmaz, SMTP önerilir.
    // Şifreyi bu dosyaya değil, sunucudaki config.local.php dosyasına yazın
    // (örnek: config.local.example.php).
    'smtp' => [
        'host'   => $env('CCL_SMTP_HOST', ''),          // ör. mail.cclcup.com
        'port'   => (int) $env('CCL_SMTP_PORT', 465),   // 465 (ssl) ya da 587 (tls)
        'secure' => $env('CCL_SMTP_SECURE', 'ssl'),     // ssl, tls ya da boş
        'user'   => $env('CCL_SMTP_USER', 'info@cclcup.com'),
        'pass'   => $env('CCL_SMTP_PASS', ''),
        'from'   => $env('CCL_SMTP_FROM', ''),          // boşsa kullanıcı adı kullanılır
        'verify' => $env('CCL_SMTP_VERIFY', '1'),       // sertifika hatasında '0'
    ],
];

// Sunucuya özel ayarlar (şifreler vb.) config.local.php içinde tutulur; bu dosya
// depoya eklenmez ve tarayıcıdan açılamaz. İçindeki değerler yukarıdakilerin üzerine yazılır.
if (is_file(__DIR__ . '/config.local.php')) {
    $local = require __DIR__ . '/config.local.php';
    if (is_array($local)) {
        $config = array_replace_recursive($config, $local);
    }
}

return $config;
