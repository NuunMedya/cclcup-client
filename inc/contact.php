<?php
/**
 * İletişim formu (cclcup.com/iletisim): doğrulama, kaydetme ve e-posta.
 * Mesajlar kayitlar/mesajlar/ klasörüne yazılır ve yönetim sayfasında listelenir.
 */
require_once __DIR__ . '/registration.php';

const CONTACT_TOPICS = [
    'kayit'     => 'Kayıt ve katılım',
    'odeme'     => 'Ödeme ve fatura',
    'turnuva'   => 'Turnuva, fikstür ve kurallar',
    'sponsor'   => 'Sponsorluk ve iş birliği',
    'basin'     => 'Basın ve medya',
    'diger'     => 'Diğer',
];

function contact_dir(): string
{
    return rtrim((string) (reg_config()['dir'] ?? ''), '/') . '/mesajlar';
}

/** @return array [veri, hatalar] */
function contact_validate(array $post): array
{
    $d = [
        'name'    => reg_clean((string) ($post['name'] ?? ''), 150),
        'company' => reg_clean((string) ($post['company'] ?? ''), 150),
        'email'   => reg_clean((string) ($post['email'] ?? ''), 150),
        'phone'   => reg_clean((string) ($post['phone'] ?? ''), 30),
        'topic'   => (string) ($post['topic'] ?? ''),
        'message' => reg_clean((string) ($post['message'] ?? ''), 5000),
        'kvkk'    => !empty($post['kvkk']),
    ];
    $e = [];
    if ($d['name'] === '') $e['name'] = 'Adınızı yazın.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $e['email'] = 'Geçerli bir e-posta adresi yazın.';
    $digits = preg_replace('/\D+/', '', $d['phone']);
    if ($d['phone'] !== '' && (strlen($digits) < 10 || strlen($digits) > 13)) $e['phone'] = 'Geçerli bir telefon numarası yazın.';
    if (!isset(CONTACT_TOPICS[$d['topic']])) $e['topic'] = 'Bir konu seçin.';
    if (mb_strlen_safe($d['message']) < 10) $e['message'] = 'Mesajınızı yazın (en az 10 karakter).';
    if (!$d['kvkk']) $e['kvkk'] = 'Size dönebilmemiz için onay vermeniz gerekiyor.';
    return [$d, $e];
}

function contact_store(array $msg): bool
{
    $dir = contact_dir();
    if ((!is_dir($dir) && !@mkdir($dir, 0775, true)) || !is_writable($dir)) {
        return false;
    }
    $json = json_encode($msg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json !== false && @file_put_contents($dir . '/' . $msg['id'] . '.json', $json, LOCK_EX) !== false;
}

function contact_valid_id(string $id): bool
{
    return (bool) preg_match('/^M-\d{8}-\d{6}-[0-9a-f]{6}$/', $id);
}

function contact_load(string $id): ?array
{
    if (!contact_valid_id($id)) return null;
    $file = contact_dir() . '/' . $id . '.json';
    $m = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return is_array($m) && !empty($m['data']) ? $m : null;
}

/** Tüm mesajlar, en yeni önce. */
function contact_all(): array
{
    $out = [];
    foreach (glob(contact_dir() . '/M-*.json') ?: [] as $file) {
        $m = contact_load(basename($file, '.json'));
        if ($m) $out[] = $m;
    }
    usort($out, static function ($a, $b) {
        return strcmp((string) $b['created_at'], (string) $a['created_at']);
    });
    return $out;
}

function contact_new_id(): string
{
    return 'M-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
}

function contact_mail_body(array $msg): string
{
    $d = $msg['data'];
    $lines = [
        'CCL CUP iletişim formundan yeni mesaj',
        '',
        'Konu: ' . CONTACT_TOPICS[$d['topic']],
        'Ad soyad: ' . $d['name'],
    ];
    if ($d['company'] !== '') $lines[] = 'Şirket: ' . $d['company'];
    $lines[] = 'E-posta: ' . $d['email'];
    if ($d['phone'] !== '') $lines[] = 'Telefon: ' . $d['phone'];
    $lines[] = '';
    $lines[] = $d['message'];
    $lines[] = '';
    $lines[] = '—';
    $lines[] = 'Bu e-postayı yanıtladığınızda yanıtınız doğrudan ' . $d['email'] . ' adresine gider.';
    $lines[] = 'Tarih: ' . $msg['created_at'] . ' · Mesaj no: ' . $msg['id'];
    return implode("\n", $lines);
}
