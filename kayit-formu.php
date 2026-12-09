<?php
/*
 * CCL CUP kayıt formu — cclcup.com/kayit-formu
 * 1) Şirket ve yetkili  2) Kurallar onayı  3) Fatura bilgileri  4) Ödeme
 * Kayıtlar kayitlar/ klasörüne (JSON + kayitlar.csv) yazılır ve e-postayla bildirilir.
 */
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/registration.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(0, '/', '', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', true);
    session_start();
}
if (empty($_SESSION['reg_csrf'])) {
    $_SESSION['reg_csrf'] = bin2hex(random_bytes(16));
}

$rc = reg_config();
$maxTeams = max(2, (int) ($rc['max_teams'] ?? 10));
$data = ['participation' => 'single', 'team_count' => 2, 'accept_rules' => false, 'accept_kvkk' => false];
foreach (reg_fields() as $name => $_) $data[$name] = '';
$errors = [];
$formError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['reg_csrf'], $token)) {
        $formError = 'Oturum süreniz dolmuş. Lütfen bilgileri kontrol edip formu yeniden gönderin.';
    } elseif (!empty($_POST['website'])) {
        // Bot tuzağı: görünmeyen alan doldurulmuşsa sessizce başarılı say.
        header('Location: kayit-formu?tamam=1', true, 303);
        exit;
    } elseif (!empty($_SESSION['reg_last']) && time() - (int) $_SESSION['reg_last'] < 30) {
        $formError = 'Kaydınız az önce alındı. Yeni bir kayıt için lütfen birkaç saniye bekleyin.';
    }

    [$data, $errors] = reg_validate($_POST);

    if (!$formError && !$errors) {
        $pricing = reg_pricing((int) $data['team_count']);
        $record = [
            'reference' => reg_new_reference(),
            'created_at' => date('Y-m-d H:i:s'),
            'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250),
            'data' => $data,
            'pricing' => $pricing,
            'status' => 'bekliyor',
        ];
        $stored = reg_store($record);
        $notified = false;
        $record['mail'] = [];
        if (!empty($rc['notify_email'])) {
            $notified = reg_send_mail((string) $rc['notify_email'], 'Yeni CCL CUP kaydı: ' . $data['company'] . ' (' . $record['reference'] . ')',
                reg_mail_body($record, false), $data['contact_email']);
            $record['mail']['admin'] = ['ok' => $notified, 'to' => (string) $rc['notify_email'], 'error' => ccl_mail_error()];
        }
        if ($stored || $notified) {
            $applicantOk = reg_send_mail($data['contact_email'], 'CCL CUP kayıt başvurunuz alındı (' . $record['reference'] . ')',
                reg_mail_body($record, true), filter_var((string) ($rc['notify_email'] ?? ''), FILTER_VALIDATE_EMAIL) ? (string) $rc['notify_email'] : '');
            $record['mail']['applicant'] = ['ok' => $applicantOk, 'to' => $data['contact_email'], 'error' => ccl_mail_error()];
            if ($stored) {
                reg_save($record);
            }
            if (!$notified || !$applicantOk) {
                error_log('CCL CUP kayıt ' . $record['reference'] . ': e-posta gönderilemedi: ' . ccl_mail_error());
            }
            $_SESSION['reg_last'] = time();
            $_SESSION['reg_done'] = [
                'reference' => $record['reference'],
                'company' => $data['company'],
                'contact_name' => $data['contact_name'],
                'contact_email' => $data['contact_email'],
                'mail_ok' => $applicantOk,
                'pricing' => $pricing,
            ];
            $_SESSION['reg_csrf'] = bin2hex(random_bytes(16));
            header('Location: kayit-formu?tamam=1', true, 303);
            exit;
        }
        error_log('CCL CUP kayıt: kayıt yazılamadı ve e-posta gönderilemedi (' . $record['reference'] . ')');
        $formError = 'Kaydınız şu anda alınamadı. Lütfen biraz sonra tekrar deneyin ya da bizimle iletişime geçin.';
    }
}

$done = isset($_GET['tamam']) ? ($_SESSION['reg_done'] ?? null) : null;
$pricing = $done ? $done['pricing'] : reg_pricing($data['participation'] === 'multi' ? (int) $data['team_count'] : 1);
$single = reg_pricing(1);
$multi = reg_pricing(2);
$bank = reg_bank_lines();
$deadlineLabel = reg_early_deadline_label();
$isEarly = reg_is_early();

// Hata varsa ilk hatalı adımdan başla
$startStep = 1;
if ($errors) {
    $startStep = min(array_map('reg_field_step', array_keys($errors)));
}

$rules = require __DIR__ . '/inc/rules.php';
$contact = ccl_config()['contact'];

$page = [
    'title' => 'Kayıt Formu',
    'nav' => 'register',
    'description' => 'Natura Dünyası CCL CUP kayıt formu: şirket ve yetkili bilgileri, kural onayı, fatura bilgileri ve katılım ücreti.'
        . ($isEarly ? ' ' . $deadlineLabel . ' tarihine kadar %' . (int) $single['discount_rate'] . ' erken kayıt indirimi.' : ''),
];
require __DIR__ . '/inc/header.php';

$val = static function (string $name) use ($data): string {
    return e((string) ($data[$name] ?? ''));
};
$err = static function (string $name) use ($errors): string {
    return isset($errors[$name]) ? '<span class="reg-error" id="err-' . e($name) . '">' . e($errors[$name]) . '</span>' : '';
};
$aria = static function (string $name) use ($errors): string {
    return isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="err-' . e($name) . '"' : '';
};
$steps = [1 => 'Şirket & Yetkili', 2 => 'Kurallar', 3 => 'Fatura', 4 => 'Ödeme'];
?>
<section class="rules-hero reg-hero">
  <div class="container rules-hero-inner">
    <img class="rules-logo" src="assets/img/logo-white.png" alt="Natura Dünyası CCL CUP" width="360" height="75">
    <h1><?= $done ? 'Kaydınız Alındı' : 'Kayıt Formu' ?></h1>
    <?php if (!$done): ?>
      <p>Takımınızı CCL CUP'a dört adımda kaydedin: şirket ve yetkili bilgileri, kural onayı, fatura bilgileri ve ödeme.</p>
      <?php if ($isEarly): ?>
        <div class="reg-early">
          <span class="reg-early-tag">Erken kayıt</span>
          <span><b><?= e($deadlineLabel) ?></b> tarihine kadar <b>%<?= (int) $single['discount_rate'] ?> indirim</b>: takım başı
            <s><?= e(reg_money($single['unit_price'])) ?></s> <b><?= e(reg_money($single['unit_net'])) ?> + KDV</b>
            · birden fazla takımda <s><?= e(reg_money($multi['unit_price'])) ?></s> <b><?= e(reg_money($multi['unit_net'])) ?> + KDV</b></span>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php if ($done): ?>
<section class="container section reg-wrap">
  <div class="reg-card reg-done">
    <div class="reg-done-icon" aria-hidden="true">✓</div>
    <h2>Teşekkürler, <?= e($done['contact_name']) ?></h2>
    <p><b><?= e($done['company']) ?></b> adına kayıt başvurunuz bize ulaştı.
      <?php if (!empty($done['mail_ok'])): ?>Başvuru özeti <b><?= e($done['contact_email']) ?></b> adresine gönderildi.
      <?php else: ?>Lütfen kayıt numaranızı not alın; ödeme açıklamasına yazmanız gerekecek.<?php endif; ?></p>
    <div class="reg-ref"><span>Kayıt numaranız</span><b><?= e($done['reference']) ?></b></div>

    <div class="reg-pay-grid">
      <div class="reg-box">
        <h3>Ödenecek tutar</h3>
        <?php include __DIR__ . '/inc/registration-summary.php'; ?>
      </div>
      <div class="reg-box">
        <h3>Ödeme bilgileri</h3>
        <?php if ($bank): ?>
          <dl class="reg-bank">
            <?php foreach ($bank as $label => $value): ?>
              <div><dt><?= e($label) ?></dt><dd><?= e($value) ?><?php if ($label === 'IBAN'): ?> <button type="button" class="reg-copy" data-copy="<?= e(preg_replace('/\s+/', '', $value)) ?>">Kopyala</button><?php endif; ?></dd></div>
            <?php endforeach; ?>
            <div><dt>Açıklama</dt><dd><?= e($done['reference'] . ' ' . $done['company']) ?></dd></div>
          </dl>
        <?php else: ?>
          <p class="muted">Hesap bilgileri e-posta adresinize ayrıca iletilecektir.</p>
        <?php endif; ?>
      </div>
    </div>

    <div class="reg-next">
      <h3>Sırada ne var?</h3>
      <ul class="checklist">
        <?php foreach ($rules['participation']['checklist'] as $c): ?><li><?= e($c) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <div class="reg-actions">
      <a class="btn btn-ghost" href="kurallar">Turnuva kuralları</a>
      <a class="btn" href="index.php">Ana sayfaya dön</a>
    </div>
  </div>
</section>
<?php else: ?>
<section class="container section reg-wrap">
  <?php if ($formError || $errors): ?>
    <div class="reg-alert" role="alert">
      <?= e($formError ?: 'Lütfen işaretli alanları kontrol edin.') ?>
    </div>
  <?php endif; ?>

  <ol class="reg-steps" data-reg-nav hidden>
    <?php foreach ($steps as $n => $label): ?>
      <li><button type="button" data-goto="<?= $n ?>"><span><?= $n ?></span><em><?= e($label) ?></em></button></li>
    <?php endforeach; ?>
  </ol>

  <form class="reg-form" method="post" action="kayit-formu" novalidate data-reg-form data-start="<?= (int) $startStep ?>"
        data-price="<?= e((string) $single['unit_price']) ?>" data-price-multi="<?= e((string) $multi['unit_price']) ?>" data-discount="<?= e((string) $single['discount_rate']) ?>"
        data-vat="<?= e((string) $single['vat_rate']) ?>">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['reg_csrf']) ?>">
    <div class="reg-hp" aria-hidden="true"><label>Web sitesi <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

    <!-- 1. Şirket ve yetkili -->
    <fieldset class="reg-card reg-step" data-step="1">
      <legend class="reg-legend"><span>1</span>Şirket ve Yetkili Bilgileri</legend>
      <p class="reg-lead">Takımınızın katılacağı şirket ve kayıt işlemlerinden sorumlu yetkili kişi.</p>
      <div class="reg-grid">
        <label class="reg-field reg-span-2">
          <span>Şirket adı <i>*</i></span>
          <input type="text" name="company" value="<?= $val('company') ?>" required maxlength="200" autocomplete="organization"<?= $aria('company') ?>>
          <?= $err('company') ?>
        </label>
        <label class="reg-field reg-span-2">
          <span>Takım adı <small>(şirket adından farklıysa)</small></span>
          <input type="text" name="team_name" value="<?= $val('team_name') ?>" maxlength="200">
        </label>
        <label class="reg-field">
          <span>Yetkili adı soyadı <i>*</i></span>
          <input type="text" name="contact_name" value="<?= $val('contact_name') ?>" required maxlength="200" autocomplete="name"<?= $aria('contact_name') ?>>
          <?= $err('contact_name') ?>
        </label>
        <label class="reg-field">
          <span>Görevi / unvanı</span>
          <input type="text" name="contact_title" value="<?= $val('contact_title') ?>" maxlength="200" autocomplete="organization-title" placeholder="ör. İnsan Kaynakları Müdürü">
        </label>
        <label class="reg-field">
          <span>Telefon <i>*</i></span>
          <input type="tel" name="contact_phone" value="<?= $val('contact_phone') ?>" required maxlength="30" autocomplete="tel" inputmode="tel" placeholder="05xx xxx xx xx" pattern="[0-9 +\(\)\-]{10,20}"<?= $aria('contact_phone') ?>>
          <?= $err('contact_phone') ?>
        </label>
        <label class="reg-field">
          <span>E-posta <i>*</i></span>
          <input type="email" name="contact_email" value="<?= $val('contact_email') ?>" required maxlength="200" autocomplete="email"<?= $aria('contact_email') ?>>
          <?= $err('contact_email') ?>
        </label>
      </div>
      <div class="reg-nav"><span></span><button type="button" class="btn" data-next>Devam et →</button></div>
    </fieldset>

    <!-- 2. Kurallar -->
    <fieldset class="reg-card reg-step" data-step="2">
      <legend class="reg-legend"><span>2</span>Kurallar ve Katılım Şartları</legend>
      <p class="reg-lead">Kaydı tamamlamadan önce turnuva kurallarını ve katılım şartlarını okuyup onaylayın.
        Tam metin için <a href="kurallar" target="_blank" rel="noopener">Kurallar sayfası ↗</a>.</p>

      <div class="reg-rules" tabindex="0" aria-label="Kuralların özeti">
        <div class="reg-facts">
          <?php foreach ($rules['facts'] as [$icon, $value, $label]): ?>
            <div><span aria-hidden="true"><?= $icon ?></span><b><?= e($value) ?></b><small><?= e($label) ?></small></div>
          <?php endforeach; ?>
        </div>
        <?php foreach ($rules['sections'] as $i => $s): ?>
          <details class="reg-rule">
            <summary><span><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span><b><?= e($s['title']) ?></b><em><?= e($s['summary']) ?></em></summary>
            <ul>
              <?php foreach ($s['items'] as [$letter, $text]): if ($text[0] === '@') continue; ?>
                <li><?= $text ?></li>
              <?php endforeach; ?>
            </ul>
          </details>
        <?php endforeach; ?>
        <details class="reg-rule" open>
          <summary><span>★</span><b>Katılım Şartları</b><em><?= e($rules['participation']['intro']) ?></em></summary>
          <ul>
            <?php foreach ($rules['participation']['items'] as $text): ?><li><?= $text ?></li><?php endforeach; ?>
          </ul>
          <strong class="rule-sub"><?= e($rules['participation']['checklist_title']) ?></strong>
          <ul class="checklist">
            <?php foreach ($rules['participation']['checklist'] as $c): ?><li><?= e($c) ?></li><?php endforeach; ?>
          </ul>
        </details>
      </div>

      <label class="reg-check<?= isset($errors['accept_rules']) ? ' has-error' : '' ?>">
        <input type="checkbox" name="accept_rules" value="1" required<?= $data['accept_rules'] ? ' checked' : '' ?><?= $aria('accept_rules') ?>>
        <span><b>Okudum, onaylıyorum.</b> CCL CUP turnuva kurallarını ve katılım şartlarını okudum; şirketim adına kabul ediyorum.</span>
      </label>
      <?= $err('accept_rules') ?>
      <label class="reg-check<?= isset($errors['accept_kvkk']) ? ' has-error' : '' ?>">
        <input type="checkbox" name="accept_kvkk" value="1" required<?= $data['accept_kvkk'] ? ' checked' : '' ?><?= $aria('accept_kvkk') ?>>
        <span>Bu formda verdiğim kişisel verilerin kayıt, faturalandırma ve turnuva organizasyonu amacıyla işlenmesini ve bu amaçla benimle iletişime geçilmesini kabul ediyorum (6698 sayılı KVKK).</span>
      </label>
      <?= $err('accept_kvkk') ?>
      <div class="reg-nav"><button type="button" class="btn btn-ghost" data-prev>← Geri</button><button type="button" class="btn" data-next>Devam et →</button></div>
    </fieldset>

    <!-- 3. Fatura -->
    <fieldset class="reg-card reg-step" data-step="3">
      <legend class="reg-legend"><span>3</span>Fatura Bilgileri</legend>
      <p class="reg-lead">Katılım ücretinin faturası bu bilgilerle düzenlenir.</p>
      <div class="reg-grid">
        <label class="reg-field reg-span-2">
          <span>Fatura unvanı <i>*</i></span>
          <input type="text" name="invoice_title" value="<?= $val('invoice_title') ?>" required maxlength="200" placeholder="ör. Örnek Teknoloji A.Ş."<?= $aria('invoice_title') ?>>
          <?= $err('invoice_title') ?>
        </label>
        <label class="reg-field">
          <span>Vergi dairesi <i>*</i></span>
          <input type="text" name="tax_office" value="<?= $val('tax_office') ?>" required maxlength="200"<?= $aria('tax_office') ?>>
          <?= $err('tax_office') ?>
        </label>
        <label class="reg-field">
          <span>Vergi no / T.C. kimlik no <i>*</i></span>
          <input type="text" name="tax_number" value="<?= $val('tax_number') ?>" required maxlength="11" inputmode="numeric" pattern="[0-9]{10,11}" placeholder="10 veya 11 hane"<?= $aria('tax_number') ?>>
          <?= $err('tax_number') ?>
        </label>
        <label class="reg-field reg-span-2">
          <span>Fatura adresi <i>*</i></span>
          <textarea name="invoice_address" rows="3" required maxlength="1000" autocomplete="street-address"<?= $aria('invoice_address') ?>><?= $val('invoice_address') ?></textarea>
          <?= $err('invoice_address') ?>
        </label>
        <label class="reg-field">
          <span>İl / İlçe <i>*</i></span>
          <input type="text" name="invoice_city" value="<?= $val('invoice_city') ?>" required maxlength="200" placeholder="ör. Ankara / Çankaya"<?= $aria('invoice_city') ?>>
          <?= $err('invoice_city') ?>
        </label>
        <label class="reg-field">
          <span>E-fatura / e-arşiv e-postası</span>
          <input type="email" name="invoice_email" value="<?= $val('invoice_email') ?>" maxlength="200" placeholder="muhasebe@sirket.com"<?= $aria('invoice_email') ?>>
          <?= $err('invoice_email') ?>
        </label>
      </div>
      <div class="reg-nav"><button type="button" class="btn btn-ghost" data-prev>← Geri</button><button type="button" class="btn" data-next>Devam et →</button></div>
    </fieldset>

    <!-- 4. Ödeme -->
    <fieldset class="reg-card reg-step" data-step="4">
      <legend class="reg-legend"><span>4</span>Katılım ve Ödeme</legend>
      <p class="reg-lead">Katılım şeklinizi seçin; ödenecek tutar otomatik hesaplanır.</p>

      <div class="reg-options" role="radiogroup" aria-label="Katılım şekli">
        <label class="reg-option">
          <input type="radio" name="participation" value="single"<?= $data['participation'] !== 'multi' ? ' checked' : '' ?>>
          <span class="reg-option-body">
            <b>Tek takım katılıyoruz</b>
            <small>1 takım · <?php if ($single['early']): ?><s><?= e(reg_money($single['unit_price'])) ?></s> <?php endif; ?><?= e(reg_money($single['unit_net'])) ?> + KDV</small>
          </span>
        </label>
        <label class="reg-option">
          <input type="radio" name="participation" value="multi"<?= $data['participation'] === 'multi' ? ' checked' : '' ?>>
          <span class="reg-option-body">
            <b>Birden fazla takımla katılıyoruz</b>
            <small>Takım başı <?php if ($multi['early']): ?><s><?= e(reg_money($multi['unit_price'])) ?></s> <?php endif; ?><?= e(reg_money($multi['unit_net'])) ?> + KDV</small>
          </span>
        </label>
      </div>
      <label class="reg-field reg-count" data-team-count<?= $data['participation'] === 'multi' ? '' : ' hidden' ?>>
        <span>Takım sayısı</span>
        <select name="team_count"<?= $aria('team_count') ?>>
          <?php for ($i = 2; $i <= $maxTeams; $i++): ?>
            <option value="<?= $i ?>"<?= (int) $data['team_count'] === $i ? ' selected' : '' ?>><?= $i ?> takım</option>
          <?php endfor; ?>
        </select>
        <?= $err('team_count') ?>
      </label>

      <div class="reg-pay-grid">
        <div class="reg-box" aria-live="polite">
          <h3>Ödenecek tutar</h3>
          <?php include __DIR__ . '/inc/registration-summary.php'; ?>
          <?php if ($isEarly): ?>
            <p class="reg-hint">Erken kayıt indirimi <b><?= e($deadlineLabel) ?></b> sonuna kadar yapılan kayıtlarda geçerlidir. Sonrasında takım başı ücret tek takımda <?= e(reg_money($single['unit_price'])) ?>, birden fazla takımda <?= e(reg_money($multi['unit_price'])) ?> + KDV'dir.</p>
          <?php endif; ?>
        </div>
        <div class="reg-box">
          <h3>Ödeme bilgilerimiz</h3>
          <?php if ($bank): ?>
            <dl class="reg-bank">
              <?php foreach ($bank as $label => $value): ?>
                <div><dt><?= e($label) ?></dt><dd><?= e($value) ?><?php if ($label === 'IBAN'): ?> <button type="button" class="reg-copy" data-copy="<?= e(preg_replace('/\s+/', '', $value)) ?>">Kopyala</button><?php endif; ?></dd></div>
              <?php endforeach; ?>
              <div><dt>Açıklama</dt><dd>Kayıt numaranız + şirket adınız</dd></div>
            </dl>
          <?php else: ?>
            <p class="muted">Hesap bilgileri kayıt sonrasında e-posta adresinize iletilecektir.</p>
          <?php endif; ?>
          <p class="reg-hint">Ödeme havale/EFT ile yapılır. Kayıt numaranız formu gönderdiğinizde ekranda ve e-postada yer alır.</p>
        </div>
      </div>

      <label class="reg-field">
        <span>Eklemek istedikleriniz <small>(isteğe bağlı)</small></span>
        <textarea name="note" rows="2" maxlength="1000"><?= $val('note') ?></textarea>
      </label>

      <div class="reg-review" data-reg-review hidden></div>

      <div class="reg-nav"><button type="button" class="btn btn-ghost" data-prev>← Geri</button><button type="submit" class="btn btn-lg">Kaydı tamamla</button></div>
    </fieldset>
  </form>

  <?php if ($contact['phone'] || $contact['email']): ?>
    <p class="reg-help muted">Sorunuz mu var?
      <?php if ($contact['phone']): ?><a href="tel:<?= e(preg_replace('/\s+/', '', $contact['phone'])) ?>"><?= e($contact['phone']) ?></a><?php endif; ?>
      <?php if ($contact['email']): ?> · <a href="mailto:<?= e($contact['email']) ?>"><?= e($contact['email']) ?></a><?php endif; ?>
    </p>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
