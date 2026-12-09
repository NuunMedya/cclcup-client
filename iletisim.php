<?php
/*
 * CCL CUP iletişim — cclcup.com/iletisim
 * Telefon / e-posta bilgileri ve iletişim formu. Mesajlar info@cclcup.com adresine
 * e-postayla gider ve kayitlar/mesajlar/ klasörüne yazılır (yönetim sayfasında görünür).
 */
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/contact.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(0, '/', '', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', true);
    session_start();
}
if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(16));
}

$cfg = ccl_config();
$contact = $cfg['contact'];
$notify = (string) (reg_config()['notify_email'] ?? '');
$data = ['name' => '', 'company' => '', 'email' => '', 'phone' => '', 'topic' => qs('konu'), 'message' => '', 'kvkk' => false];
$errors = [];
$formError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    [$data, $errors] = contact_validate($_POST);
    if (!hash_equals($_SESSION['contact_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $formError = 'Oturum süreniz dolmuş. Lütfen formu yeniden gönderin.';
    } elseif (!empty($_POST['website'])) {
        header('Location: iletisim?gonderildi=1', true, 303);
        exit;
    } elseif (!empty($_SESSION['contact_last']) && time() - (int) $_SESSION['contact_last'] < 30) {
        $formError = 'Mesajınız az önce alındı. Yeni bir mesaj için lütfen biraz bekleyin.';
    }

    if (!$formError && !$errors) {
        $msg = [
            'id' => contact_new_id(),
            'created_at' => date('Y-m-d H:i:s'),
            'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            'data' => $data,
        ];
        $mailOk = $notify !== '' && ccl_send_mail($notify, 'CCL CUP iletişim: ' . CONTACT_TOPICS[$data['topic']] . ' — ' . $data['name'],
            contact_mail_body($msg), 'CCL CUP İletişim', (string) (reg_config()['from_email'] ?? ''), $data['email']);
        $msg['mail'] = ['ok' => $mailOk, 'to' => $notify, 'error' => $mailOk ? '' : ccl_mail_error()];
        $stored = contact_store($msg);
        if ($stored || $mailOk) {
            if (!$mailOk) error_log('CCL CUP iletişim ' . $msg['id'] . ': e-posta gönderilemedi: ' . ccl_mail_error());
            $_SESSION['contact_last'] = time();
            $_SESSION['contact_done'] = $data['name'];
            $_SESSION['contact_csrf'] = bin2hex(random_bytes(16));
            header('Location: iletisim?gonderildi=1', true, 303);
            exit;
        }
        $formError = 'Mesajınız şu anda gönderilemedi. Lütfen telefon ya da e-postayla bize ulaşın.';
    }
}

$done = isset($_GET['gonderildi']) ? ($_SESSION['contact_done'] ?? '') : null;
$phoneHref = preg_replace('/\D+/', '', $contact['phone']);
$waNumber = preg_replace('/\D+/', '', (string) $contact['whatsapp']);
if (strpos($waNumber, '0') === 0) $waNumber = '9' . $waNumber;

$err = static function (string $name) use ($errors): string {
    return isset($errors[$name]) ? '<span class="reg-error" id="err-' . e($name) . '">' . e($errors[$name]) . '</span>' : '';
};
$aria = static function (string $name) use ($errors): string {
    return isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="err-' . e($name) . '"' : '';
};

$page = [
    'title' => 'İletişim',
    'nav' => 'contact',
    'description' => 'CCL CUP iletişim: telefon ' . $contact['phone'] . ', e-posta ' . $contact['email'] . '. Kayıt, ödeme, turnuva ve sponsorluk soruları için bize yazın.',
];
require __DIR__ . '/inc/header.php';
?>
<section class="rules-hero reg-hero">
  <div class="container rules-hero-inner">
    <img class="rules-logo" src="assets/img/logo-white.png" alt="Natura Dünyası CCL CUP" width="360" height="75">
    <h1>İletişim</h1>
    <p>Kayıt, ödeme, turnuva ya da sponsorluk: sorularınız için bizi arayın, e-posta gönderin ya da formu doldurun.</p>
  </div>
</section>

<section class="container section reg-wrap ct-wrap">
  <div class="ct-cards">
    <?php if ($contact['phone']): ?>
      <a class="ct-card" href="tel:+9<?= e($phoneHref) ?>">
        <span class="ct-icon" aria-hidden="true">📞</span>
        <small>Telefon</small>
        <b><?= e($contact['phone']) ?></b>
        <em>Aramak için dokunun</em>
      </a>
    <?php endif; ?>
    <?php if ($contact['email']): ?>
      <a class="ct-card" href="mailto:<?= e($contact['email']) ?>">
        <span class="ct-icon" aria-hidden="true">✉️</span>
        <small>E-posta</small>
        <b><?= e($contact['email']) ?></b>
        <em>E-posta gönderin</em>
      </a>
    <?php endif; ?>
    <?php if ($waNumber): ?>
      <a class="ct-card" href="https://wa.me/<?= e($waNumber) ?>" target="_blank" rel="noopener">
        <span class="ct-icon" aria-hidden="true">💬</span>
        <small>WhatsApp</small>
        <b><?= e($contact['whatsapp']) ?></b>
        <em>Mesaj yazın</em>
      </a>
    <?php endif; ?>
  </div>

  <?php if ($done !== null): ?>
    <div class="reg-card reg-done">
      <div class="reg-done-icon" aria-hidden="true">✓</div>
      <h2>Mesajınız alındı<?= $done !== '' ? ', ' . e($done) : '' ?></h2>
      <p>En kısa sürede size dönüş yapacağız. Acil durumlar için <a href="tel:+9<?= e($phoneHref) ?>"><b><?= e($contact['phone']) ?></b></a> numarasından bize ulaşabilirsiniz.</p>
      <div class="reg-actions">
        <a class="btn btn-ghost" href="iletisim">Yeni mesaj</a>
        <a class="btn" href="index.php">Ana sayfaya dön</a>
      </div>
    </div>
  <?php else: ?>
    <?php if ($formError || $errors): ?>
      <div class="reg-alert" role="alert"><?= e($formError ?: 'Lütfen işaretli alanları kontrol edin.') ?></div>
    <?php endif; ?>
    <form class="reg-card ct-form" method="post" action="iletisim" novalidate data-ct-form>
      <h2 class="reg-legend"><span>✉</span>Bize Yazın</h2>
      <p class="reg-lead">Mesajınız doğrudan organizasyon ekibine iletilir; size e-posta ya da telefonla dönüş yaparız.</p>
      <input type="hidden" name="csrf" value="<?= e($_SESSION['contact_csrf']) ?>">
      <div class="reg-hp" aria-hidden="true"><label>Web sitesi <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="reg-grid">
        <label class="reg-field">
          <span>Ad soyad <i>*</i></span>
          <input type="text" name="name" value="<?= e($data['name']) ?>" required maxlength="150" autocomplete="name"<?= $aria('name') ?>>
          <?= $err('name') ?>
        </label>
        <label class="reg-field">
          <span>Şirket <small>(varsa)</small></span>
          <input type="text" name="company" value="<?= e($data['company']) ?>" maxlength="150" autocomplete="organization">
        </label>
        <label class="reg-field">
          <span>E-posta <i>*</i></span>
          <input type="email" name="email" value="<?= e($data['email']) ?>" required maxlength="150" autocomplete="email"<?= $aria('email') ?>>
          <?= $err('email') ?>
        </label>
        <label class="reg-field">
          <span>Telefon <small>(isteğe bağlı)</small></span>
          <input type="tel" name="phone" value="<?= e($data['phone']) ?>" maxlength="30" autocomplete="tel" inputmode="tel" placeholder="05xx xxx xx xx"<?= $aria('phone') ?>>
          <?= $err('phone') ?>
        </label>
        <label class="reg-field reg-span-2">
          <span>Konu <i>*</i></span>
          <select name="topic" required<?= $aria('topic') ?>>
            <option value="">Seçin…</option>
            <?php foreach (CONTACT_TOPICS as $k => $label): ?>
              <option value="<?= e($k) ?>"<?= $data['topic'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <?= $err('topic') ?>
        </label>
        <label class="reg-field reg-span-2">
          <span>Mesajınız <i>*</i></span>
          <textarea name="message" rows="6" required minlength="10" maxlength="5000"<?= $aria('message') ?>><?= e($data['message']) ?></textarea>
          <?= $err('message') ?>
        </label>
      </div>
      <label class="reg-check<?= isset($errors['kvkk']) ? ' has-error' : '' ?>">
        <input type="checkbox" name="kvkk" value="1" required<?= $data['kvkk'] ? ' checked' : '' ?><?= $aria('kvkk') ?>>
        <span>Bu formda verdiğim bilgilerin, mesajıma yanıt verilmesi amacıyla işlenmesini ve benimle iletişime geçilmesini kabul ediyorum (6698 sayılı KVKK).</span>
      </label>
      <?= $err('kvkk') ?>
      <div class="reg-nav"><span class="muted ct-note">Kayıt için: <a href="kayit-formu">Kayıt formu →</a></span><button type="submit" class="btn btn-lg">Mesajı gönder</button></div>
    </form>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/inc/footer.php';
