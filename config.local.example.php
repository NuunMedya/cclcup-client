<?php
/**
 * Sunucuya özel ayarlar — bu dosyayı "config.local.php" adıyla kopyalayıp doldurun.
 * config.local.php depoya eklenmez ve tarayıcıdan açılamaz; şifreler burada durur.
 *
 * SMTP bilgilerini hosting panelinizdeki e-posta hesapları bölümünde
 * ("Mail Client Configuration", "E-posta istemcisi ayarları" vb.) bulabilirsiniz.
 */
return [
    'smtp' => [
        'host'   => 'mail.cclcup.com',   // giden posta (SMTP) sunucusu
        'port'   => 465,                 // 465 → 'ssl', 587 → 'tls'
        'secure' => 'ssl',
        'user'   => 'info@cclcup.com',   // e-posta hesabının tam adresi
        'pass'   => 'E-POSTA-HESABININ-ŞİFRESİ',
    ],
];
