<?php
/*
 * CCL CUP kayıt yönetimi — cclcup.com/kayitlar-yonetim
 * Kayıt formundan gelen başvuruları listeler; ödeme durumunu işaretleme,
 * yönetici notu ve Excel (CSV) indirme. Şifre: config.php → registration.admin_password_hash
 */
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/registration.php';
require_once __DIR__ . '/inc/contact.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(0, '/', '', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', true);
    session_start();
}
if (empty($_SESSION['adm_csrf'])) {
    $_SESSION['adm_csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['adm_csrf'];
$hash = (string) (reg_config()['admin_password_hash'] ?? '');
$self = 'kayitlar-yonetim';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$postOk = $method === 'POST' && hash_equals($csrf, (string) ($_POST['csrf'] ?? ''));

// Çıkış
if ($postOk && ($_POST['action'] ?? '') === 'logout') {
    unset($_SESSION['adm_ok']);
    session_regenerate_id(true);
    header('Location: ' . $self, true, 303);
    exit;
}

// Giriş
$loginError = '';
if (empty($_SESSION['adm_ok'])) {
    if ($method === 'POST' && ($_POST['action'] ?? '') === 'login') {
        $fails = (int) ($_SESSION['adm_fails'] ?? 0);
        $lockedUntil = (int) ($_SESSION['adm_locked'] ?? 0);
        if ($lockedUntil > time()) {
            $loginError = 'Çok fazla hatalı deneme. Lütfen birkaç dakika sonra tekrar deneyin.';
        } elseif (!$postOk) {
            $loginError = 'Oturum süresi doldu, tekrar deneyin.';
        } elseif ($hash !== '' && password_verify((string) ($_POST['password'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['adm_ok'] = true;
            $_SESSION['adm_fails'] = 0;
            header('Location: ' . $self, true, 303);
            exit;
        } else {
            sleep(1);
            $_SESSION['adm_fails'] = ++$fails;
            if ($fails >= 5) {
                $_SESSION['adm_locked'] = time() + 300;
                $_SESSION['adm_fails'] = 0;
            }
            $loginError = 'Şifre hatalı.';
        }
    }

    $page = ['title' => 'Kayıt Yönetimi', 'nav' => '', 'noindex' => true];
    require __DIR__ . '/inc/header.php';
    ?>
    <section class="container section adm-login-wrap">
      <form class="reg-card adm-login" method="post" action="<?= e($self) ?>">
        <h1>Kayıt Yönetimi</h1>
        <p class="muted">Kayıt formundan gelen başvuruları görmek için şifrenizi girin.</p>
        <?php if ($hash === ''): ?>
          <div class="reg-alert">Yönetim şifresi tanımlı değil. config.php → registration → admin_password_hash ayarını doldurun.</div>
        <?php endif; ?>
        <?php if ($loginError): ?><div class="reg-alert" role="alert"><?= e($loginError) ?></div><?php endif; ?>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="login">
        <label class="reg-field">
          <span>Şifre</span>
          <input type="password" name="password" required autofocus autocomplete="current-password">
        </label>
        <button type="submit" class="btn btn-lg">Giriş yap</button>
      </form>
    </section>
    <?php
    require __DIR__ . '/inc/footer.php';
    exit;
}

// İşlemler (durum / not)
$flash = $_SESSION['adm_flash'] ?? '';
unset($_SESSION['adm_flash']);
if ($postOk && in_array($_POST['action'] ?? '', ['status', 'note'], true)) {
    $ref = (string) ($_POST['ref'] ?? '');
    $rec = reg_load($ref);
    if ($rec) {
        if ($_POST['action'] === 'status' && isset(REG_STATUSES[$_POST['status'] ?? ''])) {
            $rec['status'] = $_POST['status'];
            $rec['paid_at'] = $rec['status'] === 'odendi' ? ($rec['paid_at'] ?? date('Y-m-d H:i:s')) : null;
            if ($rec['status'] !== 'odendi') unset($rec['paid_at']);
            $msg = $ref . ': ' . REG_STATUSES[$rec['status']];
        } else {
            $rec['admin_note'] = reg_clean((string) ($_POST['admin_note'] ?? ''), 2000);
            $msg = $ref . ': not kaydedildi';
        }
        $rec['updated_at'] = date('Y-m-d H:i:s');
        $_SESSION['adm_flash'] = reg_save($rec) ? $msg : 'Kayıt güncellenemedi (kayitlar/ klasörü yazılabilir mi?).';
    }
    $back = (string) ($_POST['back'] ?? '');
    header('Location: ' . $self . ($back !== '' && $back[0] === '?' ? $back : ''), true, 303);
    exit;
}

// Test e-postası
if ($postOk && ($_POST['action'] ?? '') === 'testmail') {
    $to = trim((string) ($_POST['to'] ?? ''));
    $ok = reg_send_mail($to, 'CCL CUP test e-postası', "Bu bir test e-postasıdır.\n\nKayıt formu e-postaları bu ayarlarla gönderilecek.\nGönderim yöntemi: "
        . (ccl_mail_method() === 'smtp' ? 'SMTP (' . ccl_smtp_config()['host'] . ')' : 'PHP mail()') . "\nTarih: " . date('Y-m-d H:i:s'));
    $_SESSION['adm_flash'] = $ok ? 'Test e-postası ' . $to . ' adresine gönderildi. Gelen kutusunu (ve spam klasörünü) kontrol edin.'
        : 'Test e-postası gönderilemedi: ' . ccl_mail_error();
    $_SESSION['adm_flash_err'] = !$ok;
    header('Location: ' . $self . '?eposta=1', true, 303);
    exit;
}
$flashErr = !empty($_SESSION['adm_flash_err']);
unset($_SESSION['adm_flash_err']);

$all = reg_all();
$messages = contact_all();
$section = qs('bolum') === 'mesajlar' ? 'messages' : 'registrations';

// Excel indir
if (isset($_GET['indir'])) {
    reg_export_csv($all);
    exit;
}

// Tek kayıt
$detail = isset($_GET['kayit']) ? reg_load((string) $_GET['kayit']) : null;

// Filtre ve arama
$filter = qs('durum');
$q = mb_strtolower(trim(qs('ara')), 'UTF-8');
$list = array_values(array_filter($all, static function ($r) use ($filter, $q) {
    if ($filter !== '' && $r['status'] !== $filter) return false;
    if ($q === '') return true;
    $hay = mb_strtolower(implode(' ', [$r['reference'], $r['data']['company'], $r['data']['team_name'], $r['data']['contact_name'],
        $r['data']['contact_email'], $r['data']['contact_phone'], $r['data']['invoice_title']]), 'UTF-8');
    return mb_strpos($hay, $q, 0, 'UTF-8') !== false;
}));

$stats = ['count' => 0, 'teams' => 0, 'total' => 0.0, 'paid' => 0.0, 'pending' => 0];
$counts = array_fill_keys(array_keys(REG_STATUSES), 0);
foreach ($all as $r) {
    $counts[$r['status']]++;
    if ($r['status'] === 'iptal') continue;
    $stats['count']++;
    $stats['teams'] += (int) $r['pricing']['teams'];
    $stats['total'] += (float) $r['pricing']['total'];
    if ($r['status'] === 'odendi') $stats['paid'] += (float) $r['pricing']['total'];
    else $stats['pending']++;
}

$backQs = $_SERVER['QUERY_STRING'] ?? '';
$backQs = $backQs !== '' ? '?' . $backQs : '';
$badge = static function (string $status): string {
    return '<span class="adm-status adm-' . e($status) . '">' . e(REG_STATUSES[$status]) . '</span>';
};
$statusForm = static function (array $r, string $back) use ($csrf, $self): string {
    $out = '<form method="post" action="' . e($self) . '" class="adm-status-form">'
        . '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="action" value="status">'
        . '<input type="hidden" name="ref" value="' . e($r['reference']) . '"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<select name="status" aria-label="Durum" data-autosubmit>';
    foreach (REG_STATUSES as $k => $label) {
        $out .= '<option value="' . e($k) . '"' . ($r['status'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $out . '</select><noscript><button class="btn btn-sm" type="submit">Kaydet</button></noscript></form>';
};

$page = ['title' => 'Kayıt Yönetimi', 'nav' => '', 'noindex' => true];
require __DIR__ . '/inc/header.php';
?>
<section class="adm-head">
  <div class="container adm-head-inner">
    <div>
      <span class="eyebrow">CCL CUP</span>
      <h1>Kayıt Yönetimi</h1>
    </div>
    <nav class="adm-tabs adm-sections" aria-label="Bölümler">
      <a href="<?= e($self) ?>"<?= $section === 'registrations' ? ' class="active"' : '' ?>>Kayıtlar <span><?= count($all) ?></span></a>
      <a href="<?= e($self) ?>?bolum=mesajlar"<?= $section === 'messages' ? ' class="active"' : '' ?>>Mesajlar <span><?= count($messages) ?></span></a>
    </nav>
    <div class="adm-head-actions">
      <a class="btn btn-ghost btn-sm" href="<?= e($self) ?>?indir=1">Excel olarak indir</a>
      <form method="post" action="<?= e($self) ?>"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="logout"><button class="btn btn-ghost btn-sm" type="submit">Çıkış</button></form>
    </div>
  </div>
</section>

<section class="container section">
  <?php if ($flash): ?><div class="adm-flash<?= $flashErr ? ' is-error' : '' ?>" role="status"><?= e($flash) ?></div><?php endif; ?>

  <details class="reg-card adm-mail"<?= isset($_GET['eposta']) ? ' open' : '' ?>>
    <summary><b>E-posta ayarları</b>
      <span class="muted">· <?= ccl_mail_method() === 'smtp' ? 'SMTP: ' . e(ccl_smtp_config()['host']) . ':' . (int) ccl_smtp_config()['port'] : 'PHP mail() (SMTP ayarı yok)' ?>
      · bildirimler: <?= e((string) (reg_config()['notify_email'] ?? '')) ?></span></summary>
    <?php if (ccl_mail_method() !== 'smtp'): ?>
      <p class="reg-hint">SMTP ayarı girilmemiş. Paylaşımlı hostinglerde PHP mail() ile gönderilen e-postalar çoğunlukla ulaşmaz.
        Sunucuda <code>config.local.example.php</code> dosyasını <code>config.local.php</code> adıyla kopyalayıp e-posta hesabınızın SMTP bilgilerini yazın.</p>
    <?php endif; ?>
    <form method="post" action="<?= e($self) ?>" class="adm-testmail">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="testmail">
      <input type="email" name="to" required placeholder="Test e-postasının gideceği adres" value="<?= e((string) (reg_config()['notify_email'] ?? '')) ?>" aria-label="Test e-postası adresi">
      <button class="btn btn-sm" type="submit">Test e-postası gönder</button>
    </form>
  </details>

  <?php if ($section === 'messages'): ?>
    <?php if (!$messages): ?>
      <div class="empty-state">Henüz mesaj yok. İletişim formundan gelen mesajlar burada listelenir.</div>
    <?php else: ?>
      <div class="adm-msgs">
        <?php foreach ($messages as $i => $m): $md = $m['data']; ?>
          <details class="reg-card adm-msg"<?= $i === 0 ? ' open' : '' ?>>
            <summary>
              <span class="adm-msg-topic"><?= e(CONTACT_TOPICS[$md['topic']] ?? $md['topic']) ?></span>
              <b><?= e($md['name']) ?></b><?php if ($md['company'] !== ''): ?> <span class="muted">· <?= e($md['company']) ?></span><?php endif; ?>
              <time class="muted"><?= e(substr($m['created_at'], 0, 16)) ?></time>
            </summary>
            <p class="adm-msg-body"><?= nl2br(e($md['message'])) ?></p>
            <p class="adm-msg-meta">
              <a class="btn btn-sm" href="mailto:<?= e($md['email']) ?>?subject=<?= rawurlencode('Re: CCL CUP — ' . (CONTACT_TOPICS[$md['topic']] ?? '')) ?>">Yanıtla: <?= e($md['email']) ?></a>
              <?php if ($md['phone'] !== ''): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $md['phone'])) ?>">Ara: <?= e($md['phone']) ?></a><?php endif; ?>
              <span class="reg-hint">E-posta bildirimi: <?= !empty($m['mail']['ok']) ? '<b class="adm-ok">gönderildi</b>' : '<b class="adm-fail">gönderilemedi</b>' . (!empty($m['mail']['error']) ? ' — ' . e($m['mail']['error']) : '') ?></span>
            </p>
          </details>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php elseif ($detail): $d = $detail['data']; $p = $detail['pricing']; ?>
    <a class="more" href="<?= e($self) ?>">← Tüm kayıtlar</a>
    <div class="reg-card adm-detail">
      <header class="adm-detail-head">
        <div>
          <span class="eyebrow"><?= e($detail['reference']) ?> · <?= e($detail['created_at']) ?></span>
          <h2><?= e($d['company']) ?></h2>
          <?php if ($d['team_name'] !== ''): ?><p class="muted">Takım adı: <?= e($d['team_name']) ?></p><?php endif; ?>
        </div>
        <div class="adm-detail-status">
          <?= $badge($detail['status']) ?>
          <?php if (!empty($detail['paid_at'])): ?><small class="muted">Ödeme işaretlendi: <?= e($detail['paid_at']) ?></small><?php endif; ?>
          <?= $statusForm($detail, '?kayit=' . $detail['reference']) ?>
        </div>
      </header>
      <div class="reg-pay-grid">
        <div class="reg-box">
          <h3>Yetkili</h3>
          <dl class="reg-bank">
            <div><dt>Ad soyad</dt><dd><?= e($d['contact_name']) ?></dd></div>
            <?php if ($d['contact_title'] !== ''): ?><div><dt>Görevi</dt><dd><?= e($d['contact_title']) ?></dd></div><?php endif; ?>
            <div><dt>Telefon</dt><dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $d['contact_phone'])) ?>"><?= e($d['contact_phone']) ?></a></dd></div>
            <div><dt>E-posta</dt><dd><a href="mailto:<?= e($d['contact_email']) ?>"><?= e($d['contact_email']) ?></a></dd></div>
          </dl>
        </div>
        <div class="reg-box">
          <h3>Fatura</h3>
          <dl class="reg-bank">
            <div><dt>Unvan</dt><dd><?= e($d['invoice_title']) ?></dd></div>
            <div><dt>Vergi dairesi</dt><dd><?= e($d['tax_office']) ?></dd></div>
            <div><dt>Vergi / TC no</dt><dd><?= e($d['tax_number']) ?></dd></div>
            <div><dt>Adres</dt><dd><?= e($d['invoice_address']) ?><br><?= e($d['invoice_city']) ?></dd></div>
            <?php if ($d['invoice_email'] !== ''): ?><div><dt>E-fatura</dt><dd><?= e($d['invoice_email']) ?></dd></div><?php endif; ?>
          </dl>
        </div>
        <div class="reg-box">
          <h3>Ücret</h3>
          <?php $pricing = $p; include __DIR__ . '/inc/registration-summary.php'; ?>
        </div>
        <div class="reg-box">
          <h3>Notlar</h3>
          <?php if ($d['note'] !== ''): ?><p><b>Başvurandan:</b> <?= nl2br(e($d['note'])) ?></p><?php endif; ?>
          <form method="post" action="<?= e($self) ?>" class="adm-note">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="note">
            <input type="hidden" name="ref" value="<?= e($detail['reference']) ?>"><input type="hidden" name="back" value="?kayit=<?= e($detail['reference']) ?>">
            <label class="reg-field"><span>Yönetici notu</span><textarea name="admin_note" rows="3" maxlength="2000"><?= e($detail['admin_note'] ?? '') ?></textarea></label>
            <button class="btn btn-sm" type="submit">Notu kaydet</button>
          </form>
          <?php foreach (['admin' => 'Bildirim e-postası', 'applicant' => 'Başvurana özet'] as $mk => $ml): $m = $detail['mail'][$mk] ?? null; if (!$m) continue; ?>
            <p class="reg-hint"><?= e($ml) ?> (<?= e($m['to']) ?>): <?= $m['ok'] ? '<b class="adm-ok">gönderildi</b>' : '<b class="adm-fail">gönderilemedi</b> — ' . e($m['error']) ?></p>
          <?php endforeach; ?>
          <p class="reg-hint">Kurallar onayı: <?= !empty($d['accept_rules']) ? 'Evet' : 'Hayır' ?> · KVKK onayı: <?= !empty($d['accept_kvkk']) ? 'Evet' : 'Hayır' ?> · IP: <?= e($detail['ip'] ?? '') ?></p>
        </div>
      </div>
    </div>
  <?php else: ?>
    <div class="tiles-4 adm-stats">
      <div class="tile"><b><?= $stats['count'] ?></b><span>Kayıt</span></div>
      <div class="tile"><b><?= $stats['teams'] ?></b><span>Takım</span></div>
      <div class="tile"><b><?= e(reg_money($stats['paid'])) ?></b><span>Tahsil edilen (KDV dahil)</span></div>
      <div class="tile"><b><?= e(reg_money($stats['total'] - $stats['paid'])) ?></b><span>Bekleyen · <?= $stats['pending'] ?> kayıt</span></div>
    </div>

    <form class="adm-filters" method="get" action="<?= e($self) ?>">
      <div class="adm-tabs">
        <a href="<?= e(url($self, ['ara' => qs('ara')])) ?>"<?= $filter === '' ? ' class="active"' : '' ?>>Tümü <span><?= count($all) ?></span></a>
        <?php foreach (REG_STATUSES as $k => $label): ?>
          <a href="<?= e(url($self, ['durum' => $k, 'ara' => qs('ara')])) ?>"<?= $filter === $k ? ' class="active"' : '' ?>><?= e($label) ?> <span><?= $counts[$k] ?></span></a>
        <?php endforeach; ?>
      </div>
      <?php if ($filter !== ''): ?><input type="hidden" name="durum" value="<?= e($filter) ?>"><?php endif; ?>
      <input class="adm-search" type="search" name="ara" value="<?= e(qs('ara')) ?>" placeholder="Şirket, yetkili, e-posta, kayıt no…" aria-label="Kayıtlarda ara">
    </form>

    <?php if (!$list): ?>
      <div class="empty-state"><?= $all ? 'Aramanızla eşleşen kayıt yok.' : 'Henüz kayıt yok. Kayıt formundan gelen başvurular burada listelenir.' ?></div>
    <?php else: ?>
      <div class="card adm-table">
        <div class="table-wrap">
          <table class="table">
            <thead><tr>
              <th class="left">Kayıt</th><th class="left">Şirket</th><th class="left">Yetkili</th><th>Takım</th><th>Tutar (KDV dahil)</th><th>Durum</th>
            </tr></thead>
            <tbody>
              <?php foreach ($list as $r): $d = $r['data']; ?>
                <tr class="<?= $r['status'] === 'iptal' ? 'adm-cancelled' : '' ?>">
                  <td class="left"><a class="adm-ref" href="<?= e($self) ?>?kayit=<?= e($r['reference']) ?>"><?= e($r['reference']) ?></a><small><?= e(substr($r['created_at'], 0, 16)) ?></small></td>
                  <td class="left"><a href="<?= e($self) ?>?kayit=<?= e($r['reference']) ?>"><b><?= e($d['company']) ?></b></a><?php if ($d['team_name'] !== ''): ?><small><?= e($d['team_name']) ?></small><?php endif; ?></td>
                  <td class="left"><?= e($d['contact_name']) ?><small><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $d['contact_phone'])) ?>"><?= e($d['contact_phone']) ?></a> · <a href="mailto:<?= e($d['contact_email']) ?>"><?= e($d['contact_email']) ?></a></small></td>
                  <td><?= (int) $r['pricing']['teams'] ?><?= $r['pricing']['early'] ? '<small>erken kayıt</small>' : '' ?></td>
                  <td><b><?= e(reg_money($r['pricing']['total'])) ?></b></td>
                  <td><?= $statusForm($r, $backQs) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/inc/footer.php';
