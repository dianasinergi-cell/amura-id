/* Pengaturan Checkout - halaman terima kasih. */
(function () {
  'use strict';

  var CFG = window.RGCT_CONFIG || {};
  var root = document.querySelector('[data-rgct]');
  if (!root || !CFG.rest) return;
  var body = root.querySelector('[data-rgct-body]');

  var q = new URLSearchParams(location.search);
  var code = q.get('order') || '';
  var pollTimer = null, polls = 0, firedPurchase = false, order = null;

  function rupiah(n) {
    return 'Rp' + Math.round(n || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  var ICON = {
    ok: '<svg viewBox="0 0 24 24" width="34" height="34" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5"/></svg>',
    wait: '<svg viewBox="0 0 24 24" width="34" height="34" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M12 7v5l3 2"/></svg>',
    cod: '<svg viewBox="0 0 24 24" width="34" height="34" aria-hidden="true"><path fill="currentColor" d="M2 6h20v12H2zm2 2v8h16V8zm8 1.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5z"/></svg>',
    fail: '<svg viewBox="0 0 24 24" width="34" height="34" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" d="M7 7l10 10M17 7 7 17"/></svg>'
  };

  var STATUS = {
    paid:     { cls: 'is-ok',   icon: 'ok',   title: 'Pembayaran Berhasil', text: 'Terima kasih! Pesananmu sedang kami siapkan untuk dikirim.' },
    cod:      { cls: 'is-ok',   icon: 'cod',  title: 'Pesanan COD Berhasil Dibuat', text: 'Siapkan uang tunai saat paket tiba. Admin akan menghubungi via WhatsApp untuk konfirmasi.' },
    pending:  { cls: 'is-wait', icon: 'wait', title: 'Menunggu Pembayaran', text: 'Selesaikan pembayaran agar pesanan bisa diproses. Halaman ini akan ter-update otomatis.' },
    failed:   { cls: 'is-fail', icon: 'fail', title: 'Pembayaran Kedaluwarsa / Gagal', text: 'Pesanan dibatalkan karena pembayaran tidak selesai. Silakan buat pesanan baru.' },
    refunded: { cls: 'is-fail', icon: 'fail', title: 'Dana Dikembalikan', text: 'Pembayaran untuk pesanan ini sudah dikembalikan.' }
  };

  function api(path) {
    return fetch(CFG.rest + path, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
      .then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (d) {
          if (!res.ok || d.success === false) throw new Error(d.message || 'Gagal memuat pesanan.');
          return d;
        });
      });
  }

  function waLink() {
    if (!CFG.adminWa) return '';
    var text = (CFG.waText || '').replace('{kode}', code);
    return 'https://wa.me/' + CFG.adminWa + '?text=' + encodeURIComponent(text);
  }

  function potong(label, n) { return row(label, (n > 0 ? '-' : '') + rupiah(n), n > 0 ? 'rgct-minus' : ''); }
  function row(label, value, cls) {
    return '<div class="rgcs-row' + (cls ? ' ' + cls : '') + '"><span>' + esc(label) + '</span><span>' + value + '</span></div>';
  }

  function render(o) {
    order = o;
    var st = STATUS[o.payment_status] || STATUS.pending;
    var items = o.items.map(function (it) {
      var thumb = it.image
        ? '<img class="rgcs-thumb" src="' + esc(it.image) + '" alt="" width="64" height="64">'
        : '<span class="rgcs-thumb" aria-hidden="true">' + esc(it.name.charAt(0)) + '</span>';
      return '<div class="rgcs-product">' + thumb + '<div class="rgcs-pinfo"><span class="rgcs-pname">' + esc(it.name) + '</span>' +
        '<div class="rgcs-pbottom"><span class="rgcs-price">' + rupiah(it.price) + '</span><span class="rgct-qty">x' + it.qty + '</span></div></div></div>';
    }).join('');

    // Selisih harga normal dan harga promo.
    var hemat = o.items.reduce(function (n, i) { return n + Math.max(0, (i.asal || i.price) - i.price) * i.qty; }, 0);
    // Setelah berhasil dibayar (atau COD): tawarkan voucher untuk belanja berikutnya.
    var lagi = o.payment_status === 'paid' || o.payment_status === 'cod' ? (CFG.vouchers || []).slice().sort(function (a, b) { return a.min - b.min; })[0] : null;
    var ajak = lagi ? '<div class="rgcs-card rgcs-ajak"><div class="rgcs-ajak-t"><p><b>Dapatkan ' + esc(lagi.label) + ' untuk pembelian berikutnya</b><small>' +
      (lagi.min ? 'Min. belanja ' + rupiah(lagi.min) + '. ' : '') + 'Terpasang otomatis di checkout.</small></p></div><a href="' + esc(CFG.shopUrl || '/') + '">Belanja lagi ›</a></div>' : '';

    var actions = '';
    if (o.payment_status === 'pending' && o.snap_token && CFG.clientKey) {
      actions += '<button type="button" class="rgcs-submit rgcs-block" data-rgct-pay>Lanjutkan Pembayaran</button>';
    }
    if (waLink()) {
      actions += '<a class="rgct-btn rgct-wa" target="_blank" rel="noopener" href="' + esc(waLink()) + '">Konfirmasi via WhatsApp</a>';
    }
    actions += '<a class="rgct-btn" href="' + esc(CFG.shopUrl || '/') + '">Kembali Belanja</a>';

    body.innerHTML =
      '<div class="rgcs-card rgct-hero ' + st.cls + '">' +
        '<span class="rgct-badge">' + ICON[st.icon] + '</span>' +
        '<h2>' + esc(st.title) + '</h2>' +
        '<p>' + (o.first_name ? 'Hai ' + esc(o.first_name) + ', ' : '') + esc(st.text) + '</p>' +
        '<div class="rgct-amount"><small>' + (o.payment_status === 'cod' ? 'Bayar ke kurir' : 'Total Pembayaran') + '</small><strong>' + rupiah(o.total) + '</strong></div>' +
      '</div>' +

      '<div class="rgcs-card rgct-info">' +
        row('No. Pesanan', '<span class="rgct-code">' + esc(o.order_code) + '</span> <button type="button" class="rgct-copy" data-rgct-copy>Salin</button>') +
        row('Waktu Pemesanan', esc(o.created_at)) +
        row('Metode Pembayaran', esc(o.payment_label || '-')) +
        row('Pengiriman', esc(o.courier || '-')) +
        (o.resi ? row('No. Resi', '<strong>' + esc(o.resi) + '</strong>') : '') +
      '</div>' +

      '<div class="rgcs-card rgct-items"><div class="rgcs-detail-title">Rincian Pesanan</div>' + items + '</div>' +

      '<div class="rgcs-card rgcs-detail">' +
        '<div class="rgcs-detail-title">Rincian Pembayaran</div>' +
        row('Subtotal Pesanan', rupiah(o.subtotal + hemat)) +
        row('Subtotal Pengiriman', rupiah(o.shipping_cost)) +
        row('Biaya Layanan', rupiah(o.service_fee)) +
        potong('Diskon Produk', hemat) +
        potong('Total Diskon Pengiriman', o.voucher_shipping) +
        potong('Voucher Diskon', o.voucher_product) +
        (o.voucher_toko ? potong('Voucher Toko', o.voucher_toko) : '') +
        row('Total Pembayaran', rupiah(o.total), 'rgcs-row-total') +
      '</div>' +

      ajak + '<div class="rgct-actions">' + actions + '</div>' +
      '<div class="rgcs-message" data-rgct-msg role="alert" hidden></div>';

    firePurchase(o);
    schedulePoll(o);
  }

  function renderError(msg) {
    body.innerHTML = '<div class="rgcs-card rgct-hero is-fail"><span class="rgct-badge">' + ICON.fail + '</span>' +
      '<h2>Pesanan tidak ditemukan</h2><p>' + esc(msg) + '</p></div>' +
      '<div class="rgct-actions"><a class="rgct-btn" href="' + esc(CFG.shopUrl || '/') + '">Kembali Belanja</a></div>';
  }

  // Purchase dengan event_id sama seperti checkout & server -> Meta menghitung sekali.
  function firePurchase(o) {
    if (firedPurchase || (o.payment_status !== 'paid' && o.payment_status !== 'cod')) return;
    firedPurchase = true;
    var data = {
      value: o.total, currency: 'IDR', content_type: 'product',
      content_ids: o.items.map(function (i) { return i.id; }),
      contents: o.items.map(function (i) { return { id: i.id, quantity: i.qty }; }),
      num_items: o.items.reduce(function (n, i) { return n + i.qty; }, 0)
    };
    try {
      if (window.fbq) {
        if (o.pixels && o.pixels.length) {
          var have = [];
          try { have = (window.fbq.getState().pixels || []).map(function (x) { return String(x.id); }); } catch (e) {}
          o.pixels.forEach(function (id) {
            if (have.indexOf(String(id)) === -1) window.fbq('init', id);
            window.fbq('trackSingle', id, 'Purchase', data, { eventID: 'PUR-' + o.order_code });
          });
        } else {
          window.fbq('track', 'Purchase', data, { eventID: 'PUR-' + o.order_code });
        }
      }
    } catch (e) {}
    try { if (window.ttq) window.ttq.track('CompletePayment', { value: o.total, currency: 'IDR' }); } catch (e) {}
    try {
      if (window.gtag) {
        window.gtag('event', 'purchase', {
          transaction_id: o.order_code, value: o.total, currency: 'IDR',
          items: o.items.map(function (i) { return { item_id: String(i.id), quantity: i.qty }; })
        });
      }
    } catch (e) {}
  }

  function schedulePoll(o) {
    clearTimeout(pollTimer);
    if (o.payment_status !== 'pending' || polls > 120) return; // maks. ~10 menit
    pollTimer = setTimeout(function () { polls++; load(true); }, 5000);
  }

  function load(silent) {
    if (!code) return renderError('Kode pesanan tidak ada di alamat halaman.');
    api('/order-status?code=' + encodeURIComponent(code)).then(function (o) {
      if (silent && order && o.payment_status === order.payment_status) return schedulePoll(o);
      render(o);
    }).catch(function (e) {
      if (!silent) renderError(e.message);
    });
  }

  var snapLoading;
  function loadSnap() {
    if (window.snap) return Promise.resolve();
    if (snapLoading) return snapLoading;
    snapLoading = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = CFG.snapJs;
      s.setAttribute('data-client-key', CFG.clientKey);
      s.onload = resolve;
      s.onerror = function () { snapLoading = null; reject(new Error('Gagal memuat pembayaran.')); };
      document.head.appendChild(s);
    });
    return snapLoading;
  }

  function msg(text) {
    var box = body.querySelector('[data-rgct-msg]');
    if (!box) return;
    box.className = 'rgcs-message rgcs-message--info';
    box.textContent = text;
    box.hidden = !text;
  }

  body.addEventListener('click', function (e) {
    if (e.target.closest('[data-rgct-copy]')) {
      var btn = e.target.closest('[data-rgct-copy]');
      var done = function () { btn.textContent = 'Tersalin'; setTimeout(function () { btn.textContent = 'Salin'; }, 1500); };
      if (navigator.clipboard) navigator.clipboard.writeText(code).then(done, done); else done();
      return;
    }
    if (e.target.closest('[data-rgct-pay]') && order && order.snap_token) {
      loadSnap().then(function () {
        window.snap.pay(order.snap_token, {
          onSuccess: function () { load(); },
          onPending: function () { load(); },
          onError: function () { msg('Pembayaran gagal. Coba lagi atau pilih metode lain.'); },
          onClose: function () { msg('Pembayaran belum selesai.'); }
        });
      }).catch(function (err) { msg(err.message); });
    }
  });

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && order && order.payment_status === 'pending') load(true);
  });

  load(false);
})();
