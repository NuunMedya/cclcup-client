<?php
/** Ücret dökümü. Beklenen: $pricing (reg_pricing çıktısı). JS [data-sum-*] alanlarını canlı günceller. */
?>
<dl class="reg-sum">
  <div><dt>Takım sayısı</dt><dd data-sum-teams><?= (int) $pricing['teams'] ?></dd></div>
  <div><dt>Takım başı ücret</dt><dd data-sum-unit><?= e(reg_money($pricing['unit_price'])) ?> + KDV</dd></div>
  <?php if ($pricing['early']): ?>
    <div class="reg-sum-disc"><dt>Erken kayıt indirimi (%<?= (int) $pricing['discount_rate'] ?>)</dt><dd data-sum-discount>−<?= e(reg_money($pricing['discount_total'])) ?></dd></div>
  <?php endif; ?>
  <div><dt>Ara toplam (KDV hariç)</dt><dd data-sum-subtotal><?= e(reg_money($pricing['subtotal'])) ?></dd></div>
  <div><dt>KDV (%<?= (int) $pricing['vat_rate'] ?>)</dt><dd data-sum-vat><?= e(reg_money($pricing['vat'])) ?></dd></div>
  <div class="reg-sum-total"><dt>Ödenecek toplam</dt><dd data-sum-total><?= e(reg_money($pricing['total'])) ?></dd></div>
</dl>
