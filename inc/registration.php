<?php
/**
 * Kayıt formu (cclcup.com/kayit-formu): ücret hesabı, doğrulama, kaydetme ve e-posta.
 * Ayarlar config.php içindeki 'registration' bölümündedir.
 */

function reg_config(): array
{
    $cfg = ccl_config();
    return $cfg['registration'] ?? [];
}

/** 95000 → "95.000 TL", 91200.5 → "91.200,50 TL" */
function reg_money($amount): string
{
    $amount = round((float) $amount, 2);
    $decimals = abs($amount - floor($amount)) > 0.001 ? 2 : 0;
    return number_format($amount, $decimals, ',', '.') . ' TL';
}

/** Erken kayıt son anı (son günün 23:59:59'u, İstanbul saati). */
function reg_early_deadline_ts(): ?int
{
    $day = (string) (reg_config()['early_deadline'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        return null;
    }
    return strtotime($day . ' 23:59:59') ?: null;
}

function reg_early_deadline_label(): string
{
    $ts = reg_early_deadline_ts();
    return $ts ? (int) date('j', $ts) . ' ' . TR_MONTHS[(int) date('n', $ts)] . ' ' . date('Y', $ts) : '';
}

function reg_is_early(?int $now = null): bool
{
    $ts = reg_early_deadline_ts();
    $rc = reg_config();
    return $ts !== null && (int) ($rc['early_discount'] ?? 0) > 0 && ($now ?? time()) <= $ts;
}

/** Takım sayısına göre ücret dökümü. */
function reg_pricing(int $teams, ?int $now = null): array
{
    $rc = reg_config();
    $teams = max(1, $teams);
    $single = (float) ($rc['price'] ?? 0);
    $price = $teams > 1 ? (float) ($rc['multi_price'] ?? $single) : $single;
    $vatRate = (float) ($rc['vat_rate'] ?? 20);
    $early = reg_is_early($now);
    $discountRate = $early ? (float) ($rc['early_discount'] ?? 0) : 0.0;

    $unitDiscount = round($price * $discountRate / 100, 2);
    $unitNet = $price - $unitDiscount;
    $subtotal = $unitNet * $teams;
    $vat = round($subtotal * $vatRate / 100, 2);

    return [
        'teams' => $teams,
        'early' => $early,
        'single_price' => $single,
        'unit_price' => $price,
        'discount_rate' => $discountRate,
        'unit_discount' => $unitDiscount,
        'unit_net' => $unitNet,
        'list_total' => $price * $teams,
        'discount_total' => $unitDiscount * $teams,
        'subtotal' => $subtotal,
        'vat_rate' => $vatRate,
        'vat' => $vat,
        'total' => $subtotal + $vat,
    ];
}

/** Formdaki alanlar: ad => [etiket, zorunlu mu] */
function reg_fields(): array
{
    return [
        'company'         => ['Şirket adı', true],
        'team_name'       => ['Takım adı', false],
        'contact_name'    => ['Yetkili adı soyadı', true],
        'contact_title'   => ['Yetkilinin görevi', false],
        'contact_phone'   => ['Yetkili telefon', true],
        'contact_email'   => ['Yetkili e-posta', true],
        'invoice_title'   => ['Fatura unvanı', true],
        'tax_office'      => ['Vergi dairesi', true],
        'tax_number'      => ['Vergi / T.C. kimlik no', true],
        'invoice_address' => ['Fatura adresi', true],
        'invoice_city'    => ['İl / İlçe', true],
        'invoice_email'   => ['E-fatura e-postası', false],
        'note'            => ['Not', false],
    ];
}

/** Hangi alan hangi adımda (hata olduğunda doğru adımı açmak için). */
function reg_field_step(string $field): int
{
    if (in_array($field, ['accept_rules', 'accept_kvkk'], true)) return 2;
    if (in_array($field, ['invoice_title', 'tax_office', 'tax_number', 'invoice_address', 'invoice_city', 'invoice_email'], true)) return 3;
    if (in_array($field, ['participation', 'team_count', 'note'], true)) return 4;
    return 1;
}

function reg_clean(string $value, int $max = 300): string
{
    $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $value) ?? '');
    return mb_substr($value, 0, $max);
}

/**
 * Gönderilen formu doğrular.
 * @return array [temizlenmiş veri, hatalar (alan => mesaj)]
 */
function reg_validate(array $post): array
{
    $rc = reg_config();
    $maxTeams = max(2, (int) ($rc['max_teams'] ?? 10));
    $data = [];
    $errors = [];

    foreach (reg_fields() as $name => [$label, $required]) {
        $max = in_array($name, ['invoice_address', 'note'], true) ? 1000 : 200;
        $data[$name] = reg_clean((string) ($post[$name] ?? ''), $max);
        if ($required && $data[$name] === '') {
            $errors[$name] = $label . ' gerekli.';
        }
    }

    foreach (['contact_email', 'invoice_email'] as $f) {
        if ($data[$f] !== '' && !filter_var($data[$f], FILTER_VALIDATE_EMAIL)) {
            $errors[$f] = 'Geçerli bir e-posta adresi yazın.';
        }
    }

    $digits = preg_replace('/\D+/', '', $data['contact_phone']);
    if ($data['contact_phone'] !== '' && (strlen($digits) < 10 || strlen($digits) > 13)) {
        $errors['contact_phone'] = 'Geçerli bir telefon numarası yazın (ör. 0532 123 45 67).';
    }

    $tax = preg_replace('/\D+/', '', $data['tax_number']);
    if ($data['tax_number'] !== '') {
        if (strlen($tax) !== 10 && strlen($tax) !== 11) {
            $errors['tax_number'] = 'Vergi numarası 10, T.C. kimlik numarası 11 haneli olmalı.';
        } else {
            $data['tax_number'] = $tax;
        }
    }

    $data['accept_rules'] = !empty($post['accept_rules']);
    $data['accept_kvkk'] = !empty($post['accept_kvkk']);
    if (!$data['accept_rules']) {
        $errors['accept_rules'] = 'Devam etmek için turnuva kurallarını ve katılım şartlarını onaylamanız gerekiyor.';
    }
    if (!$data['accept_kvkk']) {
        $errors['accept_kvkk'] = 'Kişisel verilerin işlenmesine onay vermeniz gerekiyor.';
    }

    $participation = (string) ($post['participation'] ?? 'single');
    $data['participation'] = $participation === 'multi' ? 'multi' : 'single';
    $count = (int) ($post['team_count'] ?? 2);
    if ($data['participation'] === 'multi') {
        if ($count < 2 || $count > $maxTeams) {
            $errors['team_count'] = 'Takım sayısı 2 ile ' . $maxTeams . ' arasında olmalı.';
            $count = max(2, min($maxTeams, $count));
        }
        $data['team_count'] = $count;
    } else {
        $data['team_count'] = 1;
    }

    return [$data, $errors];
}

function reg_new_reference(): string
{
    try {
        $rand = strtoupper(bin2hex(random_bytes(3)));
    } catch (Exception $e) {
        $rand = strtoupper(substr(md5(uniqid('', true)), 0, 6));
    }
    return 'CCL-' . date('ymd') . '-' . substr($rand, 0, 5);
}

/** Kaydı kayitlar/ klasörüne JSON + CSV olarak yazar. */
function reg_store(array $record): bool
{
    $dir = (string) (reg_config()['dir'] ?? '');
    if ($dir === '' || (!is_dir($dir) && !@mkdir($dir, 0775, true)) || !is_writable($dir)) {
        return false;
    }
    $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || @file_put_contents($dir . '/' . $record['reference'] . '.json', $json, LOCK_EX) === false) {
        return false;
    }

    // Excel'de doğrudan açılabilen özet liste (UTF-8 BOM, ; ayraçlı)
    $csv = $dir . '/kayitlar.csv';
    $isNew = !is_file($csv);
    $fh = @fopen($csv, 'ab');
    if ($fh) {
        flock($fh, LOCK_EX);
        $d = $record['data'];
        $p = $record['pricing'];
        if ($isNew) {
            fwrite($fh, "\xEF\xBB\xBF");
            fputcsv($fh, ['Kayıt No', 'Tarih', 'Şirket', 'Takım adı', 'Yetkili', 'Görevi', 'Telefon', 'E-posta',
                'Fatura unvanı', 'Vergi dairesi', 'Vergi/TC no', 'Fatura adresi', 'İl/İlçe', 'E-fatura e-postası',
                'Takım sayısı', 'Erken kayıt', 'KDV hariç', 'KDV', 'Toplam', 'Not'], ';');
        }
        fputcsv($fh, [$record['reference'], $record['created_at'], $d['company'], $d['team_name'], $d['contact_name'],
            $d['contact_title'], $d['contact_phone'], $d['contact_email'], $d['invoice_title'], $d['tax_office'],
            $d['tax_number'], $d['invoice_address'], $d['invoice_city'], $d['invoice_email'], $p['teams'],
            $p['early'] ? 'Evet' : 'Hayır', $p['subtotal'], $p['vat'], $p['total'], $d['note']], ';');
        flock($fh, LOCK_UN);
        fclose($fh);
    }
    return true;
}

function reg_mail_header(string $text): string
{
    return '=?UTF-8?B?' . base64_encode($text) . '?=';
}

function reg_send_mail(string $to, string $subject, string $body, string $replyTo = ''): bool
{
    if (!function_exists('mail') || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $from = (string) (reg_config()['from_email'] ?? '');
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    if (filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'From: ' . reg_mail_header('CCL CUP Kayıt') . ' <' . $from . '>';
    }
    if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: ' . $replyTo;
    }
    return @mail($to, reg_mail_header($subject), $body, implode("\r\n", $headers));
}

/** Ödeme hesabı satırları (boş olanlar atlanır). */
function reg_bank_lines(): array
{
    $bank = reg_config()['bank'] ?? [];
    $labels = ['holder' => 'Hesap sahibi', 'bank' => 'Banka', 'branch' => 'Şube', 'iban' => 'IBAN'];
    $out = [];
    foreach ($labels as $key => $label) {
        if (!empty($bank[$key])) {
            $out[$label] = (string) $bank[$key];
        }
    }
    return $out;
}

function reg_mail_body(array $record, bool $forApplicant): string
{
    $d = $record['data'];
    $p = $record['pricing'];
    $lines = [];
    if ($forApplicant) {
        $lines[] = 'Merhaba ' . $d['contact_name'] . ',';
        $lines[] = '';
        $lines[] = 'CCL CUP kayıt başvurunuz bize ulaştı. Kayıt numaranız: ' . $record['reference'];
        $lines[] = 'Ödemenizi yaparken açıklama kısmına kayıt numaranızı ve şirket adınızı yazmanızı rica ederiz.';
    } else {
        $lines[] = 'Yeni CCL CUP kayıt başvurusu: ' . $record['reference'];
    }
    $lines[] = '';
    $lines[] = '— Şirket ve yetkili —';
    foreach (['company', 'team_name', 'contact_name', 'contact_title', 'contact_phone', 'contact_email'] as $f) {
        if ($d[$f] !== '') $lines[] = reg_fields()[$f][0] . ': ' . $d[$f];
    }
    $lines[] = '';
    $lines[] = '— Fatura bilgileri —';
    foreach (['invoice_title', 'tax_office', 'tax_number', 'invoice_address', 'invoice_city', 'invoice_email'] as $f) {
        if ($d[$f] !== '') $lines[] = reg_fields()[$f][0] . ': ' . $d[$f];
    }
    $lines[] = '';
    $lines[] = '— Ödeme —';
    $lines[] = 'Katılım: ' . ($p['teams'] > 1 ? $p['teams'] . ' takım' : 'Tek takım');
    $lines[] = 'Takım başı ücret: ' . reg_money($p['unit_price']) . ' + KDV';
    if ($p['early']) {
        $lines[] = 'Erken kayıt indirimi (%' . (int) $p['discount_rate'] . '): -' . reg_money($p['discount_total']);
    }
    $lines[] = 'Ara toplam (KDV hariç): ' . reg_money($p['subtotal']);
    $lines[] = 'KDV (%' . (int) $p['vat_rate'] . '): ' . reg_money($p['vat']);
    $lines[] = 'Ödenecek toplam: ' . reg_money($p['total']);
    $bank = reg_bank_lines();
    if ($forApplicant && $bank) {
        $lines[] = '';
        $lines[] = '— Ödeme hesabı —';
        foreach ($bank as $label => $value) $lines[] = $label . ': ' . $value;
        $lines[] = 'Açıklama: ' . $record['reference'] . ' ' . $d['company'];
    }
    $lines[] = '';
    $lines[] = 'Kurallar ve katılım şartları onayı: Evet (' . $record['created_at'] . ')';
    if ($d['note'] !== '') {
        $lines[] = 'Not: ' . $d['note'];
    }
    if (!$forApplicant) {
        $lines[] = 'IP: ' . ($record['ip'] ?? '');
    }
    $lines[] = '';
    $lines[] = 'CCL CUP · ' . ccl_config()['site_url'];
    return implode("\n", $lines);
}

/* ---------- Yönetim sayfası (kayitlar-yonetim) ---------- */

const REG_STATUSES = ['bekliyor' => 'Ödeme bekleniyor', 'odendi' => 'Ödendi', 'iptal' => 'İptal'];

function reg_valid_ref(string $ref): bool
{
    return (bool) preg_match('/^CCL-\d{6}-[0-9A-F]{5}$/', $ref);
}

function reg_load(string $ref): ?array
{
    if (!reg_valid_ref($ref)) {
        return null;
    }
    $file = reg_config()['dir'] . '/' . $ref . '.json';
    $json = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($json) || empty($json['data'])) {
        return null;
    }
    $json['status'] = isset(REG_STATUSES[$json['status'] ?? '']) ? $json['status'] : 'bekliyor';
    return $json;
}

function reg_save(array $record): bool
{
    if (!reg_valid_ref((string) ($record['reference'] ?? ''))) {
        return false;
    }
    $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json !== false && @file_put_contents(reg_config()['dir'] . '/' . $record['reference'] . '.json', $json, LOCK_EX) !== false;
}

/** Tüm kayıtlar, en yeni önce. */
function reg_all(): array
{
    $out = [];
    foreach (glob(reg_config()['dir'] . '/CCL-*.json') ?: [] as $file) {
        $r = reg_load(basename($file, '.json'));
        if ($r) $out[] = $r;
    }
    usort($out, static function ($a, $b) {
        return strcmp((string) $b['created_at'], (string) $a['created_at']);
    });
    return $out;
}

/** Kayıtları Excel'de açılan CSV olarak indirir. */
function reg_export_csv(array $records): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cclcup-kayitlar-' . date('Y-m-d') . '.csv"');
    $fh = fopen('php://output', 'wb');
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, ['Kayıt No', 'Tarih', 'Durum', 'Ödeme tarihi', 'Şirket', 'Takım adı', 'Yetkili', 'Görevi', 'Telefon', 'E-posta',
        'Fatura unvanı', 'Vergi dairesi', 'Vergi/TC no', 'Fatura adresi', 'İl/İlçe', 'E-fatura e-postası',
        'Takım sayısı', 'Erken kayıt', 'Takım başı (KDV hariç)', 'KDV hariç', 'KDV', 'Toplam', 'Not', 'Yönetici notu'], ';');
    foreach ($records as $r) {
        $d = $r['data'];
        $p = $r['pricing'];
        fputcsv($fh, [$r['reference'], $r['created_at'], REG_STATUSES[$r['status']], $r['paid_at'] ?? '', $d['company'], $d['team_name'],
            $d['contact_name'], $d['contact_title'], $d['contact_phone'], $d['contact_email'], $d['invoice_title'], $d['tax_office'],
            $d['tax_number'], $d['invoice_address'], $d['invoice_city'], $d['invoice_email'], $p['teams'], $p['early'] ? 'Evet' : 'Hayır',
            $p['unit_net'], $p['subtotal'], $p['vat'], $p['total'], $d['note'], $r['admin_note'] ?? ''], ';');
    }
    fclose($fh);
}
