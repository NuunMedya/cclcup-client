(function () {
  'use strict';

  // Mobil menü
  var toggle = document.querySelector('.nav-toggle');
  var nav = document.getElementById('site-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.setAttribute('aria-label', open ? 'Menüyü kapat' : 'Menüyü aç');
    });
  }

  // Seçim kutusu değişince filtre formunu gönder
  document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () {
      if (select.form) select.form.submit();
    });
  });

  // Yüklenemeyen logo/fotoğrafları baş harf rozetine çevir
  document.querySelectorAll('.badge img, .avatar img').forEach(function (img) {
    img.addEventListener('error', function () {
      var holder = img.parentNode;
      var name = (img.getAttribute('alt') || '').replace(/ logosu$/, '');
      var initials = name.trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0); }).join('').toLocaleUpperCase('tr-TR');
      holder.classList.add(holder.classList.contains('badge') ? 'badge-initials' : 'avatar-initials');
      holder.textContent = initials || '?';
    }, { once: true });
  });
  // ---- Manşet slider ----
  document.querySelectorAll('[data-slider]').forEach(function (slider) {
    var slides = slider.querySelectorAll('[data-slide]');
    var tabs = slider.querySelectorAll('[data-slide-to]');
    if (slides.length < 2) return;
    var current = 0;
    var delay = 7000;
    var timer = null;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    slider.style.setProperty('--slide-ms', delay + 'ms');

    function show(i) {
      current = (i + slides.length) % slides.length;
      slides.forEach(function (s, k) {
        var on = k === current;
        s.classList.toggle('active', on);
        s.setAttribute('aria-hidden', on ? 'false' : 'true');
        var link = s.querySelector('.slide-copy');
        if (link) link.setAttribute('tabindex', on ? '0' : '-1');
      });
      tabs.forEach(function (t, k) {
        var on = k === current;
        t.classList.remove('active');
        if (on) { void t.offsetWidth; t.classList.add('active'); }
        t.setAttribute('aria-selected', on ? 'true' : 'false');
      });
    }
    function start() {
      if (reduce) return;
      stop();
      timer = setInterval(function () { show(current + 1); }, delay);
    }
    function stop() { if (timer) clearInterval(timer); timer = null; }

    tabs.forEach(function (t) {
      t.addEventListener('click', function () { show(parseInt(t.getAttribute('data-slide-to'), 10)); start(); });
    });
    slider.addEventListener('mouseenter', function () { stop(); slider.classList.add('paused'); });
    slider.addEventListener('mouseleave', function () { slider.classList.remove('paused'); start(); });
    slider.addEventListener('focusin', function () { stop(); slider.classList.add('paused'); });

    // Kaydırma (mobil)
    var x0 = null;
    slider.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    slider.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 50) { show(current + (dx < 0 ? 1 : -1)); start(); }
      x0 = null;
    });
    start();
  });

  // ---- Geri sayım ----
  var countdowns = document.querySelectorAll('[data-countdown]');
  function tickCountdowns() {
    countdowns.forEach(function (el) {
      var target = Date.parse(el.getAttribute('data-countdown'));
      if (isNaN(target)) return;
      var diff = Math.floor((target - Date.now()) / 1000);
      if (diff <= 0) { el.innerHTML = ''; return; }
      var d = Math.floor(diff / 86400), h = Math.floor(diff % 86400 / 3600), m = Math.floor(diff % 3600 / 60), s = diff % 60;
      var parts = d > 0 ? [[d, 'g'], [h, 's'], [m, 'dk']] : [[h, 's'], [m, 'dk'], [s, 'sn']];
      el.innerHTML = parts.map(function (p) { return '<span>' + p[0] + '<small>' + p[1] + '</small></span>'; }).join('');
    });
  }
  if (countdowns.length) { tickCountdowns(); setInterval(tickCountdowns, 1000); }

  // ---- Maç akışı filtresi ----
  document.querySelectorAll('[data-feed]').forEach(function (feed) {
    feed.setAttribute('data-mode', 'key');
    var card = feed.closest('.card');
    if (!card) return;
    card.querySelectorAll('[data-feed-filter]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        feed.setAttribute('data-mode', btn.getAttribute('data-feed-filter'));
        card.querySelectorAll('[data-feed-filter]').forEach(function (b) { b.classList.toggle('active', b === btn); });
      });
    });
  });

  // ---- Devre sekmeleri (istatistikler) ----
  document.querySelectorAll('[data-half]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var card = btn.closest('.card');
      var half = btn.getAttribute('data-half');
      card.querySelectorAll('[data-half]').forEach(function (b) { b.classList.toggle('active', b === btn); });
      card.querySelectorAll('[data-half-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-half-panel') !== half; });
    });
  });

  // ---- Sekmeler (oyuncu performans tabloları) ----
  document.querySelectorAll('[data-tab-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var card = btn.closest('.card');
      card.querySelectorAll('[data-tab-target]').forEach(function (b) {
        var on = b === btn;
        b.classList.toggle('active', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
        var panel = document.getElementById(b.getAttribute('data-tab-target'));
        if (panel) panel.hidden = !on;
      });
    });
  });

  // ---- Bağlantı kopyala ----
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy');
      var done = function () { var old = btn.textContent; btn.textContent = 'Kopyalandı ✓'; setTimeout(function () { btn.textContent = old; }, 1800); };
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, function () {});
    });
  });

  // ---- Alt menüde aktif bölüm ----
  var subLinks = document.querySelectorAll('.subnav a[href^="#"]');
  if (subLinks.length && 'IntersectionObserver' in window) {
    var map = {};
    subLinks.forEach(function (a) { map[a.getAttribute('href').slice(1)] = a; });
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting && map[en.target.id]) {
          subLinks.forEach(function (a) { a.classList.remove('active'); });
          map[en.target.id].classList.add('active');
        }
      });
    }, { rootMargin: '-40% 0px -55% 0px' });
    Object.keys(map).forEach(function (id) { var el = document.getElementById(id); if (el) io.observe(el); });
  }
  // ---- Kurallarda arama ----
  var ruleSearch = document.querySelector('[data-rule-search]');
  if (ruleSearch) {
    var items = Array.prototype.slice.call(document.querySelectorAll('.rule-item'));
    items.forEach(function (it) { it.setAttribute('data-orig', it.innerHTML); });
    var norm = function (t) { return t.toLocaleLowerCase('tr-TR'); };
    var escapeRe = function (t) { return t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); };
    var timer;
    ruleSearch.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var q = norm(ruleSearch.value.trim());
        var any = false;
        document.querySelectorAll('[data-rule-section]').forEach(function (sec) {
          var secHit = false;
          sec.querySelectorAll('.rule-item').forEach(function (it) {
            it.innerHTML = it.getAttribute('data-orig');
            if (!q) { it.hidden = false; return; }
            var hit = norm(it.textContent).indexOf(q) !== -1 || norm(sec.querySelector('.rule-head').textContent).indexOf(q) !== -1;
            it.hidden = !hit;
            if (hit) {
              secHit = true;
              var re = new RegExp('(' + escapeRe(ruleSearch.value.trim()) + ')', 'gi');
              var walker = document.createTreeWalker(it, NodeFilter.SHOW_TEXT);
              var nodes = []; while (walker.nextNode()) nodes.push(walker.currentNode);
              nodes.forEach(function (n) {
                re.lastIndex = 0;
                if (!re.test(n.nodeValue)) return;
                re.lastIndex = 0;
                var span = document.createElement('span');
                span.innerHTML = n.nodeValue.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(re, '<mark class="rule-hit">$1</mark>');
                n.parentNode.replaceChild(span, n);
              });
              var det = it.querySelector('details'); if (det) det.open = true;
            }
          });
          sec.hidden = q ? !secHit : false;
          if (!q || secHit) any = true;
        });
        var empty = document.querySelector('[data-rule-empty]');
        if (empty) empty.hidden = any;
      }, 150);
    });
  }
  document.querySelectorAll('[data-print]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });

  // ---- Kurallar içindekiler: aktif bölüm ----
  var tocLinks = document.querySelectorAll('.rules-toc a[href^="#"]');
  if (tocLinks.length && 'IntersectionObserver' in window) {
    var tmap = {};
    tocLinks.forEach(function (a) { tmap[a.getAttribute('href').slice(1)] = a; });
    var tio = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting && tmap[en.target.id]) {
          tocLinks.forEach(function (a) { a.classList.remove('active'); });
          tmap[en.target.id].classList.add('active');
        }
      });
    }, { rootMargin: '-30% 0px -60% 0px' });
    Object.keys(tmap).forEach(function (id) { var el = document.getElementById(id); if (el) tio.observe(el); });
  }
  // ---- Video önizlemesi: tıklanınca oynatıcıyı yükle ----
  function playFacade(el) {
    var src = el.getAttribute('data-embed');
    if (!src) return;
    var iframe = document.createElement('iframe');
    iframe.src = src + (src.indexOf('?') > -1 ? '&' : '?') + 'autoplay=1';
    iframe.title = el.getAttribute('data-title') || 'Video';
    iframe.allow = 'autoplay; accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen';
    iframe.setAttribute('allowfullscreen', '');
    iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    el.innerHTML = '';
    el.appendChild(iframe);
    el.classList.remove('vfacade');
    el.removeAttribute('role');
    el.removeAttribute('tabindex');
    el.removeAttribute('data-embed');
  }
  document.querySelectorAll('.vfacade').forEach(function (el) {
    el.addEventListener('click', function () { playFacade(el); });
    el.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); playFacade(el); }
    });
  });

  // ---- Fotoğraf galerisi: tümünü göster + tam ekran görüntüleyici ----
  document.querySelectorAll('[data-pgal-more]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var section = btn.closest('section');
      section.querySelectorAll('.pgal-item[hidden]').forEach(function (a) { a.hidden = false; });
      btn.parentNode.remove();
    });
  });
  document.querySelectorAll('[data-lightbox]').forEach(function (gal) {
    var items = Array.prototype.slice.call(gal.querySelectorAll('[data-lb-item]'));
    if (!items.length) return;
    var box, img, counter, current = 0, x0 = null;
    function build() {
      box = document.createElement('div');
      box.className = 'lb';
      box.setAttribute('role', 'dialog');
      box.setAttribute('aria-modal', 'true');
      box.setAttribute('aria-label', 'Fotoğraf görüntüleyici');
      box.innerHTML = '<button type="button" class="lb-close" aria-label="Kapat">✕</button>'
        + '<button type="button" class="lb-nav lb-prev" aria-label="Önceki">‹</button>'
        + '<figure class="lb-fig"><img alt=""><figcaption class="lb-count"></figcaption></figure>'
        + '<button type="button" class="lb-nav lb-next" aria-label="Sonraki">›</button>';
      document.body.appendChild(box);
      img = box.querySelector('img');
      img.referrerPolicy = 'no-referrer';
      counter = box.querySelector('.lb-count');
      box.querySelector('.lb-close').addEventListener('click', close);
      box.querySelector('.lb-prev').addEventListener('click', function () { show(current - 1); });
      box.querySelector('.lb-next').addEventListener('click', function () { show(current + 1); });
      box.addEventListener('click', function (e) { if (e.target === box) close(); });
      box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
      box.addEventListener('touchend', function (e) {
        if (x0 === null) return;
        var dx = e.changedTouches[0].clientX - x0;
        if (Math.abs(dx) > 40) show(current + (dx < 0 ? 1 : -1));
        x0 = null;
      });
    }
    function onKey(e) {
      if (e.key === 'Escape') close();
      else if (e.key === 'ArrowRight') show(current + 1);
      else if (e.key === 'ArrowLeft') show(current - 1);
    }
    function show(i) {
      current = (i + items.length) % items.length;
      img.src = items[current].getAttribute('href');
      img.alt = items[current].querySelector('img').alt;
      counter.textContent = (current + 1) + ' / ' + items.length;
    }
    function open(i) {
      if (!box) build();
      box.classList.add('open');
      document.body.style.overflow = 'hidden';
      document.addEventListener('keydown', onKey);
      show(i);
      box.querySelector('.lb-close').focus();
    }
    function close() {
      box.classList.remove('open');
      document.body.style.overflow = '';
      document.removeEventListener('keydown', onKey);
      items[current].focus();
    }
    items.forEach(function (a, i) {
      a.addEventListener('click', function (e) { e.preventDefault(); open(i); });
    });
  });
  // Kayıt formu: adım adım ilerleme, canlı ücret hesabı, özet
  var regForm = document.querySelector('[data-reg-form]');
  if (regForm) {
    var regSteps = Array.prototype.slice.call(regForm.querySelectorAll('[data-step]'));
    var regNav = document.querySelector('[data-reg-nav]');
    var regNavBtns = regNav ? Array.prototype.slice.call(regNav.querySelectorAll('[data-goto]')) : [];
    var regCurrent = 1;
    var regMax = parseInt(regForm.getAttribute('data-start'), 10) || 1;

    var stepValid = function (n, report) {
      var fields = regSteps[n - 1].querySelectorAll('input, select, textarea');
      for (var i = 0; i < fields.length; i++) {
        var f = fields[i];
        if (f.name === 'website') continue;
        if (!f.checkValidity()) {
          if (report) {
            (f.closest('.reg-check') || f).classList.add('is-invalid');
            f.reportValidity();
            f.focus();
          }
          return false;
        }
      }
      return true;
    };
    var showStep = function (n) {
      regCurrent = n;
      if (n > regMax) regMax = n;
      regSteps.forEach(function (s, i) { s.hidden = i + 1 !== n; });
      regNavBtns.forEach(function (b, i) {
        var li = b.parentNode;
        li.classList.toggle('is-current', i + 1 === n);
        li.classList.toggle('is-done', i + 1 < n || (i + 1 <= regMax && i + 1 !== n && stepValid(i + 1, false)));
        b.disabled = i + 1 > regMax;
        if (i + 1 === n) b.setAttribute('aria-current', 'step'); else b.removeAttribute('aria-current');
      });
      if (n === regSteps.length) buildReview();
    };
    var go = function (n) {
      showStep(n);
      var top = (regNav || regForm).getBoundingClientRect().top + window.pageYOffset - 84;
      if (window.pageYOffset > top) window.scrollTo(0, top);
      var first = regSteps[n - 1].querySelector('input:not([type=hidden]), select, textarea');
      if (first && !('ontouchstart' in window)) first.focus({ preventScroll: true });
    };

    regForm.addEventListener('input', function (e) {
      var t = e.target;
      t.classList.remove('is-invalid');
      t.removeAttribute('aria-invalid');
      t.dataset.touched = '1';
      var c = t.closest('.reg-check');
      if (c) c.classList.remove('is-invalid', 'has-error');
      var errEl = document.getElementById('err-' + t.name);
      if (errEl) errEl.hidden = true;
    });
    regForm.querySelectorAll('[data-next]').forEach(function (b) {
      b.addEventListener('click', function () { if (stepValid(regCurrent, true)) go(regCurrent + 1); });
    });
    regForm.querySelectorAll('[data-prev]').forEach(function (b) {
      b.addEventListener('click', function () { go(regCurrent - 1); });
    });
    regNavBtns.forEach(function (b) {
      b.addEventListener('click', function () {
        var n = parseInt(b.getAttribute('data-goto'), 10);
        if (n > regCurrent) { for (var i = regCurrent; i < n; i++) if (!stepValid(i, true)) { go(i); return; } }
        go(n);
      });
    });
    regForm.addEventListener('submit', function (e) {
      for (var i = 1; i <= regSteps.length; i++) {
        if (!stepValid(i, false)) { e.preventDefault(); go(i); stepValid(i, true); return; }
      }
      var btn = regForm.querySelector('[type=submit]');
      if (btn) { btn.disabled = true; btn.textContent = 'Gönderiliyor…'; }
    });

    // Ücret
    var priceSingle = parseFloat(regForm.getAttribute('data-price')) || 0;
    var priceMulti = parseFloat(regForm.getAttribute('data-price-multi')) || priceSingle;
    var disc = parseFloat(regForm.getAttribute('data-discount')) || 0;
    var vatRate = parseFloat(regForm.getAttribute('data-vat')) || 0;
    var countWrap = regForm.querySelector('[data-team-count]');
    var countSel = regForm.querySelector('select[name=team_count]');
    var money = function (v) {
      v = Math.round(v * 100) / 100;
      return v.toLocaleString('tr-TR', { minimumFractionDigits: v % 1 ? 2 : 0, maximumFractionDigits: 2 }) + ' TL';
    };
    var teams = function () {
      var multi = regForm.querySelector('input[name=participation][value=multi]');
      return multi && multi.checked ? parseInt(countSel.value, 10) || 2 : 1;
    };
    var setText = function (sel, text) { var el = regForm.querySelector(sel); if (el) el.textContent = text; };
    var updatePrice = function () {
      var t = teams();
      if (countWrap) countWrap.hidden = t === 1 && !regForm.querySelector('input[name=participation][value=multi]').checked;
      var price = t > 1 ? priceMulti : priceSingle;
      var unitDisc = Math.round(price * disc) / 100;
      var sub = (price - unitDisc) * t;
      var vat = Math.round(sub * vatRate) / 100;
      setText('[data-sum-teams]', String(t));
      setText('[data-sum-unit]', money(price) + ' + KDV');
      setText('[data-sum-discount]', '−' + money(unitDisc * t));
      setText('[data-sum-subtotal]', money(sub));
      setText('[data-sum-vat]', money(vat));
      setText('[data-sum-total]', money(sub + vat));
    };
    regForm.addEventListener('change', function (e) {
      if (e.target.name === 'participation' || e.target.name === 'team_count') updatePrice();
    });

    // Son adımda girilen bilgilerin özeti
    var reviewBox = regForm.querySelector('[data-reg-review]');
    var buildReview = function () {
      if (!reviewBox) return;
      var rows = [
        ['Şirket', 'company'], ['Takım adı', 'team_name'], ['Yetkili', 'contact_name'], ['Telefon', 'contact_phone'],
        ['E-posta', 'contact_email'], ['Fatura unvanı', 'invoice_title'], ['Vergi dairesi / no', 'tax_office', 'tax_number'],
        ['Fatura adresi', 'invoice_address', 'invoice_city']
      ];
      var dl = document.createElement('dl');
      rows.forEach(function (r) {
        var parts = r.slice(1).map(function (n) { var f = regForm.elements[n]; return f ? f.value.trim() : ''; }).filter(Boolean);
        if (!parts.length) return;
        var dt = document.createElement('dt'); dt.textContent = r[0];
        var dd = document.createElement('dd'); dd.textContent = parts.join(' · ');
        dl.appendChild(dt); dl.appendChild(dd);
      });
      reviewBox.innerHTML = '<h4>Bilgilerinizi kontrol edin</h4>';
      reviewBox.appendChild(dl);
      reviewBox.hidden = false;
    };

    if (regNav) regNav.hidden = false;
    updatePrice();
    showStep(Math.min(regMax, regSteps.length));
  }

  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var text = b.getAttribute('data-copy');
      var done = function () { var t = b.textContent; b.textContent = 'Kopyalandı ✓'; setTimeout(function () { b.textContent = t; }, 1600); };
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(done);
    });
  });
  // İletişim formu: gönderirken eksik alanı göster
  var ctForm = document.querySelector('[data-ct-form]');
  if (ctForm) {
    ctForm.addEventListener('submit', function (e) {
      var fields = ctForm.querySelectorAll('input, select, textarea');
      for (var i = 0; i < fields.length; i++) {
        if (fields[i].name !== 'website' && !fields[i].checkValidity()) {
          e.preventDefault();
          (fields[i].closest('.reg-check') || fields[i]).classList.add('is-invalid');
          fields[i].reportValidity();
          fields[i].focus();
          return;
        }
      }
      var btn = ctForm.querySelector('[type=submit]');
      if (btn) { btn.disabled = true; btn.textContent = 'Gönderiliyor…'; }
    });
    ctForm.addEventListener('input', function (e) {
      e.target.classList.remove('is-invalid');
      e.target.removeAttribute('aria-invalid');
      var c = e.target.closest('.reg-check');
      if (c) c.classList.remove('is-invalid', 'has-error');
      var errEl = document.getElementById('err-' + e.target.name);
      if (errEl) errEl.hidden = true;
    });
  }
})();
