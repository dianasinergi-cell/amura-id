/* Pengaturan Checkout - tampilan checkout gaya marketplace. Memakai REST /wp-json/checkout/v1. */
(function () {
  'use strict';

  var CFG = window.RGCS_CONFIG || {};
  var root = document.querySelector('[data-rgcs]');
  if (!root || !CFG.rest) return;

  var bar = root.querySelector('[data-rgcs-bar]');
  var sheets = Array.prototype.slice.call(root.querySelectorAll('[data-rgcs-sheet]'));
  // Pindahkan bar & sheet ke <body> agar posisi fixed tidak terganggu wadah tema/Elementor.
  document.body.appendChild(bar);
  sheets.forEach(function (s) { document.body.appendChild(s); });

  var $ = function (sel) { return root.querySelector(sel) || bar.querySelector(sel) || sheetQuery(sel); };
  function sheetQuery(sel) {
    for (var i = 0; i < sheets.length; i++) { var el = sheets[i].querySelector(sel); if (el) return el; }
    return null;
  }
  var field = function (name) { return $('[data-rgcs-field="' + name + '"]'); };

  var METHODS = CFG.payMethods || [];

  var state = {
    qty: {},
    rates: [],
    rateKey: '',
    shipping: 0,
    ratesReqId: 0,
    district: { code: '', label: '' },
    addrSaved: false,
    pay: METHODS.length ? METHODS[0].key : '',
    useProd: true,
    useShip: true,
    kode: null,
    pending: null,
    busy: false
  };

  function rupiah(n) {
    return 'Rp' + Math.round(n || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function api(path, opts) {
    opts = opts || {};
    var init = { method: opts.method || 'GET', headers: { 'Accept': 'application/json' }, credentials: 'same-origin' };
    if (opts.body) {
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(opts.body);
    }
    return fetch(CFG.rest + path, init).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (!res.ok || data.success === false) {
          var err = new Error((data && data.message) || 'Terjadi kesalahan. Coba lagi.');
          err.status = res.status;
          throw err;
        }
        return data;
      });
    });
  }

  function showMessage(text, type, sel) {
    var box = $(sel || '[data-rgcs-message]');
    if (!text) { box.hidden = true; box.textContent = ''; return; }
    box.className = 'rgcs-message rgcs-message--' + (type || 'error');
    box.textContent = text;
    box.hidden = false;
    if (!sel) box.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  // ------------------------------------------------------------------
  // Meta Pixel (per halaman) + TikTok
  // ------------------------------------------------------------------
  var PIXELS = (CFG.pixels || []).map(function (p) { return String(p.id); });
  (function setupPixel() {
    if (!PIXELS.length) return;
    /* eslint-disable */
    if (!window.fbq) {
      !function (f, b, e, v, n, t, s) { if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
        if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = []; t = b.createElement(e); t.async = !0;
        t.src = v; s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s); }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
    }
    /* eslint-enable */
    var already = [];
    try { already = (window.fbq.getState().pixels || []).map(function (x) { return String(x.id); }); } catch (e) {}
    PIXELS.forEach(function (id) {
      if (already.indexOf(id) !== -1) return; // sudah dipasang tema/plugin lain
      window.fbq('init', id);
      window.fbq('trackSingle', id, 'PageView');
    });
  })();

  function metaTrack(event, data, eventID) {
    try {
      if (!window.fbq) return;
      var opt = eventID ? { eventID: eventID } : undefined;
      if (PIXELS.length) PIXELS.forEach(function (id) { window.fbq('trackSingle', id, event, data, opt); });
      else window.fbq('track', event, data, opt);
    } catch (e) {}
  }
  function ttTrack(event, data) {
    try { if (window.ttq) window.ttq.track(event, data); } catch (e) {}
  }
  function cookie(name) {
    var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
  }
  function fbc() {
    var c = cookie('_fbc');
    if (c) return c;
    var id = new URLSearchParams(location.search).get('fbclid');
    return id ? 'fb.1.' + Date.now() + '.' + id : '';
  }
  function eventData(order) {
    return {
      value: order.total, currency: 'IDR', content_type: 'product',
      content_ids: cartItems().map(function (i) { return i.id; }),
      contents: cartItems().map(function (i) { return { id: i.id, quantity: i.qty }; }),
      num_items: itemCount()
    };
  }
  // Google Tag (GA4/Ads). transaction_id membuat purchase tidak terhitung dua kali.
  function gTrack(event, order, d) {
    try {
      if (!window.gtag) return;
      var p = { currency: 'IDR', value: d.value, items: d.contents.map(function (c) { return { item_id: String(c.id), quantity: c.quantity }; }) };
      if (event === 'purchase') p.transaction_id = order.order_code;
      window.gtag('event', event, p);
    } catch (e) {}
  }
  function trackOrderCreated(order) {
    var d = eventData(order);
    metaTrack('InitiateCheckout', d, 'IC-' + order.order_code);
    ttTrack('InitiateCheckout', { value: d.value, currency: 'IDR' });
    gTrack('begin_checkout', order, d);
  }
  function trackPurchase(order) {
    var d = eventData(order);
    metaTrack('Purchase', d, 'PUR-' + order.order_code);
    ttTrack('CompletePayment', { value: d.value, currency: 'IDR' });
    gTrack('purchase', order, d);
  }
  function initiate() {}

  // ------------------------------------------------------------------
  // Bottom sheet
  // ------------------------------------------------------------------
  var lastFocus = null;
  function openSheet(name) {
    initiate();
    lastFocus = document.activeElement;
    sheets.forEach(function (s) { s.hidden = s.getAttribute('data-rgcs-sheet') !== name; });
    document.body.classList.add('rgcs-lock');
    var sheet = sheets.filter(function (s) { return !s.hidden; })[0];
    var first = sheet && (sheet.querySelector('input:checked') || sheet.querySelector('input:not([type=hidden]), button'));
    if (first) setTimeout(function () { first.focus({ preventScroll: true }); }, 50);
  }
  function closeSheets() {
    sheets.forEach(function (s) { s.hidden = true; });
    document.body.classList.remove('rgcs-lock');
    if (lastFocus && lastFocus.focus) lastFocus.focus({ preventScroll: true });
  }
  sheets.forEach(function (s) {
    s.addEventListener('click', function (e) {
      if (e.target === s || e.target.closest('[data-rgcs-close]')) closeSheets();
    });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && sheets.some(function (s) { return !s.hidden; })) closeSheets();
  });
  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-rgcs-open]');
    if (!t) return;
    var name = t.getAttribute('data-rgcs-open');
    if (name === 'ship' && !state.rates.length) {
      if (!state.addrSaved) return openSheet('addr');
      if (!cartItems().length) return showMessage('Pilih minimal 1 produk.');
    }
    openSheet(name);
  });

  // ------------------------------------------------------------------
  // Produk
  // ------------------------------------------------------------------
  // Keranjang dari Amura Toko: ?rg_items=id:qty,id:qty
  var FROM_CART = (function () {
    var raw = '';
    try { raw = new URLSearchParams(window.location.search).get('rg_items') || ''; } catch (e) { return null; }
    if (!raw) return null;
    var out = {}, n = 0;
    raw.split(',').forEach(function (part) {
      var m = /^([a-z0-9_-]+):(\d{1,3})$/.exec(part.trim().toLowerCase());
      if (!m || !CFG.products.some(function (p) { return p.id === m[1]; })) return;
      out[m[1]] = Math.min(50, (out[m[1]] || 0) + parseInt(m[2], 10));
      n++;
    });
    return n ? out : null;
  })();
  // Produk yang tampil: isi keranjang Toko, atau produk biasa (bukan katalog Toko).
  var SHOWN = CFG.products.filter(function (p) {
    if (FROM_CART) return !!FROM_CART[p.id];
    return CFG.limited || !p.catalog;
  });

  function renderProducts() {
    var wrap = $('[data-rgcs-products]');
    wrap.innerHTML = SHOWN.map(function (p) {
      var thumb = p.image
        ? '<img class="rgcs-thumb" src="' + esc(p.image) + '" alt="' + esc(p.name) + '" loading="lazy" width="72" height="72">'
        : '<span class="rgcs-thumb" aria-hidden="true">' + esc(p.name.charAt(0)) + '</span>';
      var strike = p.compare > p.price ? '<s class="rgcs-strike">' + rupiah(p.compare) + '</s>' : '';
      return '<div class="rgcs-product is-off" data-id="' + esc(p.id) + '">' + thumb +
        '<div class="rgcs-pinfo"><span class="rgcs-pname">' + esc(p.variant ? p.name.slice(0, -(' - ' + p.variant).length) : p.name) + '</span>' +
        (p.variant ? '<span class="rgcs-pvar">' + esc(p.variant) + '</span>' : '') +
        '<div class="rgcs-pbottom"><span class="rgcs-prices"><span class="rgcs-price" data-harga>' + rupiah(p.price) + '</span>' + strike + '</span>' +
        '<div class="rgcs-qty">' +
          '<button type="button" data-step="-1" aria-label="Kurangi">&minus;</button>' +
          '<input type="number" min="0" max="50" value="0" inputmode="numeric" aria-label="Jumlah ' + esc(p.name) + '">' +
          '<button type="button" data-step="1" aria-label="Tambah">+</button>' +
        '</div></div></div></div>';
    }).join('');

    if (FROM_CART) {
      Object.keys(FROM_CART).forEach(function (id) { setQty(id, FROM_CART[id], true); });
    } else {
      (CFG.preselect || []).forEach(function (id) { setQty(id, 1, true); });
    }
    if (SHOWN.length === 1 && !cartItems().length) setQty(SHOWN[0].id, 1, true);

    wrap.addEventListener('click', function (e) {
      var btn = e.target.closest('button[data-step]');
      if (!btn) return;
      initiate();
      var id = btn.closest('.rgcs-product').getAttribute('data-id');
      setQty(id, (state.qty[id] || 0) + parseInt(btn.getAttribute('data-step'), 10));
    });
    wrap.addEventListener('change', function (e) {
      if (e.target.tagName !== 'INPUT') return;
      var id = e.target.closest('.rgcs-product').getAttribute('data-id');
      setQty(id, parseInt(e.target.value, 10) || 0);
    });
  }

  function setQty(id, qty, silent) {
    qty = Math.max(0, Math.min(50, qty));
    state.qty[id] = qty;
    var row = root.querySelector('.rgcs-product[data-id="' + id + '"]');
    if (row) {
      row.querySelector('input').value = qty;
      row.classList.toggle('is-off', qty === 0);
    }
    if (silent) return updateSummary();
    state.pending = null;
    updateSummary();
    clearTimeout(setQty.t);
    setQty.t = setTimeout(loadRates, 400);
  }

  function cartItems() {
    return Object.keys(state.qty).filter(function (id) { return state.qty[id] > 0; })
      .map(function (id) { return { id: id, qty: state.qty[id] }; });
  }
  function subtotal() {
    return CFG.products.reduce(function (sum, p) { return sum + p.price * (state.qty[p.id] || 0); }, 0);
  }
  function savings() {
    return CFG.products.reduce(function (sum, p) {
      return sum + (p.compare > p.price ? (p.compare - p.price) * (state.qty[p.id] || 0) : 0);
    }, 0);
  }
  function serviceFee(sub, ship) {
    var pct = parseFloat(CFG.feePercent) || 0;
    return pct > 0 ? Math.ceil((sub + ship) * pct / 100) : 0;
  }
  var V = CFG.vouchers || {};
  function isCod() { return state.pay === 'cod'; }
  function tierAmount(v, sub) {
    if (sub <= 0 || sub < v.min) return 0;
    var d = v.type === 'persen' ? sub * v.value / 100 : v.value;
    if (v.max > 0) d = Math.min(d, v.max);
    return Math.min(Math.round(d), sub);
  }
  function bestTier(sub) {
    var best = null, bestD = 0;
    (V.tiers || []).forEach(function (v) { var d = tierAmount(v, sub); if (d > bestD) { best = v; bestD = d; } });
    return best;
  }
  // Sama dengan RGC_Settings::pricing() di server.
  function pricing() {
    var sub = subtotal();
    var ship = state.rateKey ? state.shipping : 0;
    var best = bestTier(sub);
    var vProd = state.useProd && best ? tierAmount(best, sub) : 0;
    var vKode = state.kode ? tierAmount(state.kode, sub) : 0;
    if (vKode > 0 && !state.kode.gabung) { if (vProd > vKode) vKode = 0; else vProd = 0; }
    vKode = Math.min(vKode, sub - vProd);
    var shipMin = (isCod() ? V.shipCodMin : V.shipOnlineMin) || 0;
    var vShip = state.rateKey && state.useShip && sub >= shipMin ? Math.min(ship, (isCod() ? V.shipCod : V.shipOnline) || 0) : 0;
    var fee = state.rateKey && isCod() ? serviceFee(sub - vProd - vKode, ship - vShip) : 0;
    return { sub: sub, ship: ship, vProd: vProd, vKode: vKode, vShip: vShip, fee: fee, total: sub - vProd - vKode + ship - vShip + fee };
  }
  function itemCount() {
    return cartItems().reduce(function (n, i) { return n + i.qty; }, 0);
  }

  // ------------------------------------------------------------------
  // Alamat
  // ------------------------------------------------------------------
  function setupDistrict() {
    var input = field('district_search');
    var list = $('[data-rgcs-suggest]');
    var timer, reqId = 0;

    input.addEventListener('input', function () {
      state.district = { code: '', label: '' };
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 3) { list.hidden = true; return; }
      timer = setTimeout(function () {
        var my = ++reqId;
        list.innerHTML = '<li class="rgcs-muted">Mencari…</li>';
        list.hidden = false;
        api('/districts?q=' + encodeURIComponent(q)).then(function (res) {
          if (my !== reqId) return;
          if (!res.data.length) {
            list.innerHTML = '<li class="rgcs-muted">Lokasi tidak ditemukan. Coba kata lain.</li>';
            return;
          }
          list.innerHTML = res.data.slice(0, 15).map(function (d) {
            return '<li role="option" tabindex="0" data-code="' + esc(d.code) + '">' + esc(d.label) + '</li>';
          }).join('');
        }).catch(function (err) {
          if (my !== reqId) return;
          list.innerHTML = '<li class="rgcs-muted">' + esc(err.message) + '</li>';
        });
      }, 350);
    });

    function pick(li) {
      if (!li || !li.getAttribute('data-code')) return;
      state.district = { code: li.getAttribute('data-code'), label: li.textContent };
      input.value = li.textContent;
      list.hidden = true;
      rememberAddress(); jadwalFormulir();
    }
    list.addEventListener('mousedown', function (e) { e.preventDefault(); pick(e.target.closest('li')); });
    list.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); pick(e.target.closest('li')); } });
    input.addEventListener('blur', function () { setTimeout(function () { list.hidden = true; }, 150); });
  }

  function addressError() {
    var phone = field('phone').value.replace(/\D/g, '');
    if (field('name').value.trim().length < 2) return 'Nama wajib diisi.';
    if (!/^(08|628|8)\d{7,12}$/.test(phone)) return 'Nomor WhatsApp tidak valid.';
    if (!state.district.code) return 'Pilih wilayah dari daftar yang muncul.';
    if (field('address').value.trim().length < 10) return 'Alamat lengkap minimal 10 karakter.';
    return '';
  }

  // Alamat tersimpan di browser pembeli (localStorage), bukan di server, dan bisa dihapus.
  var ADDR_KEY = 'rgcs_addr';
  function rememberAddress() {
    var box = $('[data-rgcs-remember]');
    try {
      if (box && !box.checked) { localStorage.removeItem(ADDR_KEY); return; }
      localStorage.setItem(ADDR_KEY, JSON.stringify({
        v: 1, name: field('name').value.trim(), phone: field('phone').value.trim(), email: field('email').value.trim(),
        address: field('address').value.trim(), district: state.district, cari: field('district_search').value.trim()
      }));
    } catch (e) { /* mode privat */ }
  }

  // Isian formulir juga disimpan di toko setelah nomor WhatsApp lengkap, supaya pesanan yang belum selesai bisa dibantu admin.
  var FORM_KEY = 'rgcs_formulir', formT = 0, formKirim = false, formLagi = false, formLalu = '';
  function formToken(v) {
    try { if (v === undefined) return localStorage.getItem(FORM_KEY) || ''; if (v) localStorage.setItem(FORM_KEY, v); else localStorage.removeItem(FORM_KEY); } catch (e) { /* mode privat */ }
    if (v !== undefined) state.form = v; return state.form || '';
  }
  function jejakToken() { return window.AmrJejak ? AmrJejak.token() : ''; }
  function jejak(j, s) { if (window.AmrJejak) AmrJejak.catat(j, s); }
  function formPost(b) {
    return fetch(CFG.rest + '/formulir', { method: 'POST', keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.assign({ jejak: jejakToken() }, b)) }).then(function (r) { return r.ok ? r.json() : {}; });
  }
  function simpanFormulir() {
    clearTimeout(formT);
    if (state.selesai || !/^(08|628|8)\d{7,12}$/.test(field('phone').value.replace(/\D/g, ''))) return;
    var b = Object.assign({
      name: field('name').value.trim(), phone: field('phone').value.trim(), email: field('email').value.trim(), address: field('address').value.trim(),
      district_label: state.district.label || field('district_search').value.trim(), note: field('note').value.trim(), website: field('website').value, items: cartItems()
    }, utmParams()), s = JSON.stringify(b);
    if (s === formLalu) return;
    if (formKirim) { formLagi = true; return; }
    formKirim = true; formLalu = s; b.token = formToken();
    formPost(b).then(function (r) { if (r.token && !state.selesai) formToken(r.token); }).catch(function () { formLalu = ''; }).then(function () { formKirim = false; if (formLagi) { formLagi = false; simpanFormulir(); } });
  }
  function jadwalFormulir() { clearTimeout(formT); formT = setTimeout(simpanFormulir, 1200); }
  function restoreAddress() {
    var a;
    try { a = JSON.parse(localStorage.getItem(ADDR_KEY) || 'null'); } catch (e) { a = null; }
    if (!a || !a.district) return;
    field('name').value = a.name || '';
    field('phone').value = a.phone || '';
    field('email').value = a.email || '';
    field('address').value = a.address || '';
    field('district_search').value = a.district.label || a.cari || '';
    state.district = { code: a.district.code || '', label: a.district.label || '' };
    var f = $('[data-rgcs-forget]');
    if (f) f.hidden = false;
    if (addressError()) return;
    state.addrSaved = state.district.code;
    renderAddress();
    loadRates();
  }
  function forgetAddress() {
    try { localStorage.removeItem(ADDR_KEY); } catch (e) { /* abaikan */ }
    clearTimeout(formT); if (formToken()) formPost({ token: formToken(), hapus: 1 }).catch(function () {}); formToken(''); formLalu = ''; if (window.AmrJejak) AmrJejak.hapus();
    ['name', 'phone', 'email', 'address', 'district_search'].forEach(function (n) { field(n).value = ''; });
    state.district = { code: '', label: '' };
    state.addrSaved = '';
    state.pending = null;
    var box = $('[data-rgcs-addr]');
    if (box) box.innerHTML = '<span class="rgcs-addr-empty">+ Tambah alamat pengiriman</span>';
    $('[data-rgcs-forget]').hidden = true;
    resetRates('Isi alamat dulu untuk melihat ongkir.');
  }

  function saveAddress() {
    var err = addressError();
    if (err) return showMessage(err, 'error', '[data-rgcs-addr-msg]');
    showMessage('', null, '[data-rgcs-addr-msg]');
    var changedDistrict = state.addrSaved !== state.district.code;
    state.addrSaved = state.district.code;
    state.pending = null;
    rememberAddress(); simpanFormulir(); jejak('alamat');
    renderAddress();
    closeSheets();
    showMessage('');
    if (changedDistrict || !state.rates.length) loadRates();
  }

  function renderAddress() {
    var box = $('[data-rgcs-addr]');
    if (!state.addrSaved) return;
    var phone = field('phone').value.replace(/\D/g, '').replace(/^0/, '').replace(/^62/, '');
    box.innerHTML =
      '<span class="rgcs-addr-name">' + esc(field('name').value.trim()) + ' <small>(+62) ' + esc(phone) + '</small></span>' +
      '<span class="rgcs-addr-text">' + esc(field('address').value.trim()) + '</span>' +
      '<span class="rgcs-addr-text">' + esc(state.district.label.toUpperCase()) + ', ID</span>';
    $('[data-rgcs-minitext]').innerHTML = '<b>' + esc(field('name').value.trim()) + '</b> ' + esc(field('address').value.trim());
  }

  // ------------------------------------------------------------------
  // Ongkir
  // ------------------------------------------------------------------
  var BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  function addDays(n) { var d = new Date(); d.setDate(d.getDate() + n); return d; }
  function eta(r) {
    var m = String(r.etd || '').match(/(\d+)(?:\s*-\s*(\d+))?/);
    if (!m) return '';
    var a = Math.max(1, parseInt(m[1], 10)), b = Math.max(a, parseInt(m[2] || m[1], 10));
    var d1 = addDays(a), d2 = addDays(b);
    if (a === b) return d1.getDate() + ' ' + BULAN[d1.getMonth()];
    return d1.getMonth() === d2.getMonth()
      ? d1.getDate() + ' - ' + d2.getDate() + ' ' + BULAN[d2.getMonth()]
      : d1.getDate() + ' ' + BULAN[d1.getMonth()] + ' - ' + d2.getDate() + ' ' + BULAN[d2.getMonth()];
  }
  function rateName(r) { return (r.courier_name + ' ' + r.service_name).toUpperCase(); }
  function truck() {
    return '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M3 5h11v9H3zM14 8h4l3 3v3h-7zM6.5 18a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm11 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z"/></svg>';
  }
  function rateCard(r, selected) {
    var when = eta(r);
    return '<button type="button" class="rgcs-shipopt' + (selected ? ' is-sel' : '') + '" data-rate="' + esc(r.key) + '">' +
      '<span class="rgcs-shipopt-l">' +
        '<span class="rgcs-shipopt-eta">' + (selected ? '' : truck()) + esc(when ? when : 'Estimasi menyusul') + '</span>' +
        '<span class="rgcs-shipopt-name">' + esc(rateName(r)) + '</span></span>' +
      '<span class="rgcs-shipopt-cost">' + rupiah(r.cost) + '</span></button>';
  }

  function renderShipInline() {
    var wrap = $('[data-rgcs-shipopts]');
    if (!state.rates.length) return;
    var sel = state.rates.filter(function (r) { return r.key === state.rateKey; })[0];
    var list = state.rates.slice(0, 2);
    if (sel && list.indexOf(sel) === -1) list = [sel, state.rates[0]];
    wrap.innerHTML = list.map(function (r) { return rateCard(r, sel && r.key === sel.key); }).join('');
  }

  function resetRates(msg) {
    state.rates = []; state.rateKey = ''; state.shipping = 0;
    $('[data-rgcs-rates]').innerHTML = '<p class="rgcs-muted">' + esc(msg) + '</p>';
    $('[data-rgcs-shipopts]').innerHTML = '<p class="rgcs-muted rgcs-pad">' + esc(msg) + '</p>';
    updateSummary();
  }

  function loadRates() {
    var items = cartItems();
    if (!items.length) return resetRates('Pilih produk dulu.');
    if (!state.addrSaved) return resetRates('Isi alamat dulu untuk melihat ongkir.');

    var my = ++state.ratesReqId;
    var prevKey = state.rateKey;
    state.rateKey = ''; state.shipping = 0;
    $('[data-rgcs-shipopts]').innerHTML = '<p class="rgcs-muted rgcs-pad">Menghitung ongkir…</p>';
    updateSummary();

    api('/rates', { method: 'POST', body: { district_code: state.addrSaved, district_label: state.district.label, items: items } }).then(function (res) {
      if (my !== state.ratesReqId) return;
      if (!res.data || !res.data.length) return resetRates('Belum ada kurir untuk alamat ini.');
      state.rates = res.data;
      renderRates(prevKey);
    }).catch(function (err) {
      if (my !== state.ratesReqId) return;
      resetRates(err.message);
    });
  }

  function renderRates(prevKey) {
    var wrap = $('[data-rgcs-rates]');
    wrap.innerHTML = state.rates.map(function (r) { return rateCard(r, false); }).join('');
    var keep = state.rates.some(function (r) { return r.key === prevKey; }) ? prevKey : state.rates[0].key;
    selectRate(keep);
  }

  function selectRate(key) {
    var r = state.rates.filter(function (x) { return x.key === key; })[0];
    if (!r) return;
    if (state.rateKey !== key) state.pending = null;
    state.rateKey = key;
    state.shipping = r.cost;
    Array.prototype.forEach.call($('[data-rgcs-rates]').querySelectorAll('.rgcs-shipopt'), function (b) {
      b.classList.toggle('is-sel', b.getAttribute('data-rate') === key);
    });
    renderShipInline();
    updateSummary();
  }

  function onRateClick(e) {
    var b = e.target.closest('[data-rate]');
    if (!b) return;
    selectRate(b.getAttribute('data-rate'));
    if (b.closest('[data-rgcs-rates]')) setTimeout(closeSheets, 150);
  }

  // ------------------------------------------------------------------
  // Metode pembayaran (dipilih sebelum Buat Pesanan)
  // ------------------------------------------------------------------
  var VA_GROUP = 'Transfer Bank (Virtual Account)';
  function payIcon(m) {
    var c = { 'QRIS & E-Wallet': '#c2570c', 'Kartu': '#3b6fd6' }[m.group] || '#c2570c';
    if (m.group === 'Bayar di Tempat') {
      return '<span class="rgcs-payico" style="color:#1e8e3e"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M2 6h20v12H2zm2 2v8h16V8zm8 1.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM5 9h2v2H5zm12 4h2v2h-2z"/></svg></span>';
    }
    var path = m.group === VA_GROUP
      ? 'M12 3 3 8v2h18V8l-9-5zM5 12v6h2v-6H5zm4 0v6h2v-6H9zm4 0v6h2v-6h-2zm4 0v6h2v-6h-2zM3 20h18v2H3z'
      : m.group === 'Kartu'
        ? 'M3 6h18v12H3zM3 9h18v2H3z'
        : 'M4 4h6v6H4zm10 0h6v6h-6zM4 14h6v6H4zm12 2h2v2h-2zm-2-2h2v2h-2zm4 0h2v2h-2zm0 4h2v2h-2zm-4 0h2v2h-2z';
    return '<span class="rgcs-payico" style="color:' + c + '"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="' + path + '"/></svg></span>';
  }

  function renderPayMethods() {
    var wrap = $('[data-rgcs-paylist]');
    var html = '', group = null;
    METHODS.forEach(function (m) {
      if (m.group !== group) {
        group = m.group;
        html += '<div class="rgcs-paygroup">' + esc(group) + '</div>';
      }
      html += '<label class="rgcs-payopt"><input type="radio" name="rgcs_pay" value="' + esc(m.key) + '">' +
        payIcon(m) + '<span class="rgcs-payopt-info"><span>' + esc(m.label) + '</span>' +
        (m.desc ? '<small>' + esc(m.desc) + '</small>' : '') + '</span></label>';
    });
    wrap.innerHTML = html || '<p class="rgcs-muted">Metode pembayaran belum diatur.</p>';
    wrap.addEventListener('change', function (e) {
      if (e.target.name !== 'rgcs_pay') return;
      selectPay(e.target.value);
      setTimeout(closeSheets, 150);
    });
    $('[data-rgcs-payinline]').addEventListener('click', function (e) {
      var b = e.target.closest('[data-pay]');
      if (!b) return;
      if (b.getAttribute('data-pay') === '__va') return openSheet('pay');
      selectPay(b.getAttribute('data-pay'));
    });
    selectPay(state.pay);
  }

  function renderPayInline() {
    var cur = METHODS.filter(function (x) { return x.key === state.pay; })[0];
    var items = [], vaShown = false;
    METHODS.forEach(function (m) {
      if (m.group === VA_GROUP) {
        if (vaShown) return;
        vaShown = true;
        var bank = cur && cur.group === VA_GROUP ? cur : m;
        items.push({ key: cur && cur.group === VA_GROUP ? cur.key : '__va', title: 'Transfer Bank', sub: bank.label, m: bank, sel: !!(cur && cur.group === VA_GROUP) });
      } else {
        items.push({ key: m.key, title: m.label, sub: m.desc, m: m, sel: cur && cur.key === m.key });
      }
    });
    $('[data-rgcs-payinline]').innerHTML = items.slice(0, 5).map(function (it) {
      return '<button type="button" class="rgcs-payrow' + (it.sel ? ' is-sel' : '') + '" data-pay="' + esc(it.sel && it.m.group === VA_GROUP ? '__va' : it.key) + '">' +
        payIcon(it.m) + '<span class="rgcs-payrow-info"><span>' + esc(it.title) + '</span>' +
        (/qris/.test(it.m.key) ? '<small class="rgcs-qris"><b>DANA</b><b>GoPay</b><b>OVO</b><b>BCA</b>+ lainnya</small>' : it.sub ? '<small>' + esc(it.sub) + '</small>' : '') + '</span>' +
        '<span class="rgcs-check" aria-hidden="true"></span></button>';
    }).join('');
  }

  function selectPay(key) {
    var m = METHODS.filter(function (x) { return x.key === key; })[0];
    if (!m) return;
    if (state.pay !== key) state.pending = null;
    state.pay = key;
    var radio = $('[data-rgcs-paylist] input[value="' + key + '"]');
    if (radio) radio.checked = true;
    renderPayInline();
    var btn = $('[data-rgcs-submit]');
    if (btn) updateSummary();
  }

  // ------------------------------------------------------------------
  // Ringkasan
  // ------------------------------------------------------------------
  function rbShort(n) {
    if (n >= 1000000) return 'Rp' + (n / 1000000).toString().replace('.', ',') + 'JT';
    if (n >= 1000) return 'Rp' + (n / 1000).toString().replace('.', ',') + 'RB';
    return rupiah(n);
  }
  var ICON_SHIP = '<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true"><path fill="#fff" d="M2 6h12v10H2zM14 9h4.5l3.5 3.5V16h-8zM6 19.5a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm12 0a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>';
  var ICON_DISC = '<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true"><path fill="#fff" d="M21.4 11.6 12.4 2.6A2 2 0 0 0 11 2H4a2 2 0 0 0-2 2v7c0 .55.22 1.05.59 1.42l9 9a2 2 0 0 0 2.82 0l7-7a2 2 0 0 0 0-2.82zM6.5 8a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3z"/></svg>';

  // Daftar voucher: { id, sec, title, min, note, value, applicable, selected, reason }
  function voucherList(P) {
    var list = [];
    var cod = isCod();
    if (V.shipOnline > 0) list.push({
      id: 'ship_online', sec: 'ship', kind: 'Khusus Transfer', title: 'Diskon Ongkir s.d. ' + rbShort(V.shipOnline),
      min: 'Tanpa min. belanja', note: 'Bayar online: QRIS, e-wallet, transfer, kartu',
      applicable: !cod, reason: 'Hanya untuk pembayaran online/transfer'
    });
    if (V.shipCod > 0) list.push({
      id: 'ship_cod', sec: 'ship', kind: 'Khusus COD', title: 'Diskon Ongkir s.d. ' + rbShort(V.shipCod),
      min: 'Tanpa min. belanja', note: 'Bayar di tempat (COD)',
      applicable: cod, reason: 'Hanya untuk COD - Bayar di Tempat'
    });
    var sub = subtotal();
    var best = bestTier(sub);
    (V.tiers || []).forEach(function (t) {
      var title = t.type === 'persen' ? 'Diskon ' + t.value + '%' + (t.max ? ' s.d. ' + rbShort(t.max) : '') : 'Diskon ' + rbShort(t.value);
      list.push({
        id: 'product-' + t.code, sec: 'disc', kind: 'Semua Produk', title: title, tier: t,
        min: t.min ? 'Min. belanja ' + rbShort(t.min) : 'Tanpa min. belanja', note: 'Potongan harga produk',
        applicable: sub >= t.min, reason: 'Belanja ' + rbShort(Math.max(0, t.min - sub)) + ' lagi untuk memakai voucher ini'
      });
    });
    list.forEach(function (v) {
      if (v.sec === 'ship') {
        var m = (v.id === 'ship_cod' ? V.shipCodMin : V.shipOnlineMin) || 0;
        if (v.applicable && sub < m) { v.applicable = false; v.reason = 'Min. belanja ' + rbShort(m); }
        if (m) v.min = 'Min. belanja ' + rbShort(m);
      }
      // Satu voucher produk saja: yang potongannya terbesar.
      v.selected = v.applicable && (v.sec === 'ship' ? state.useShip : (P.vProd > 0 && v.tier === best));
      if (v.sec === 'disc' && v.applicable && P.vKode > 0 && !state.kode.gabung) { v.applicable = false; v.reason = 'Tidak bisa digabung dengan kode ' + state.kode.code; }
      if (v.sec === 'disc' && v.applicable && v.tier !== best) { v.applicable = false; v.reason = 'Sudah memakai voucher yang lebih besar'; }
    });
    return list;
  }

  function vCard(v) {
    return '<button type="button" class="rgcs-vcard' + (v.sec === 'ship' ? ' is-ship' : '') + (v.applicable ? '' : ' is-off') + '"' +
      (v.applicable ? ' data-vtoggle="' + v.sec + '"' : ' disabled') + '>' +
      '<span class="rgcs-vcard-l">' + (v.sec === 'ship' ? ICON_SHIP : ICON_DISC) + '<small>' + esc(v.kind) + '</small></span>' +
      '<span class="rgcs-vcard-r">' + (v.applicable ? '<i class="rgcs-vrec">Rekomendasi</i>' : '') +
        '<span class="rgcs-vcard-title">' + esc(v.title) + '</span>' +
        '<small>' + esc(v.min) + '</small>' +
        '<small class="rgcs-vnote">' + esc(v.applicable ? v.note : v.reason) + '</small></span>' +
      '<span class="rgcs-check' + (v.selected ? ' is-on' : '') + '" aria-hidden="true"></span></button>';
  }

  // Baris Voucher Toko: hanya untuk kode yang diketik pembeli. Voucher otomatis ada di baris Voucher.
  function renderKode(P) {
    var k = state.kode, on = $('[data-rgcs-kodeon]');
    $('[data-rgcs-vtoko]').innerHTML = P.vKode > 0 ? '<span class="rgcs-vchip">-' + rbShort(P.vKode) + '</span>' : '<span class="rgcs-muted">' + (k ? (P.sub >= k.min ? 'Tidak terpakai' : 'Belum memenuhi syarat') : 'Masukkan kode') + '</span>';
    on.hidden = !k;
    on.innerHTML = k ? '<div><b>' + esc(k.code) + '</b><small>' + esc(P.vKode > 0 ? k.label + ', hemat ' + rupiah(P.vKode) : P.sub >= k.min ? 'Voucher otomatis lebih besar, jadi itu yang dipakai' : 'Belanja minimal ' + rupiah(k.min) + ' untuk memakai kode ini') + '</small></div><button type="button" data-kodehapus>Lepas</button>' : '';
  }
  function pakaiKode(e) {
    e.preventDefault();
    var f = field('kode'), b = $('[data-rgcs-kodepakai]'), kode = f.value.trim();
    if (!kode) { showMessage('Ketik kode vouchernya dulu.', 'error', '[data-rgcs-kode-msg]'); return; }
    b.disabled = true; showMessage('', null, '[data-rgcs-kode-msg]');
    api('/voucher', { method: 'POST', body: { kode: kode, phone: field('phone').value.trim(), items: cartItems() } }).then(function (r) {
      state.kode = r.voucher; state.pending = null; f.value = ''; updateSummary(); closeSheets();
    }).catch(function (x) { showMessage(x.message, 'error', '[data-rgcs-kode-msg]'); }).then(function () { b.disabled = false; });
  }
  function lepasKode() { state.kode = null; state.pending = null; updateSummary(); }

  function renderVouchers(P) {
    var list = voucherList(P);
    var card = $('[data-rgcs-vouchercard]');
    card.hidden = !list.length;
    if (!list.length) return;

    // Baris Voucher di checkout: chip nominal yang terpakai.
    var chips = '';
    if (P.vProd > 0) chips += '<span class="rgcs-vchip">-' + rbShort(P.vProd) + '</span>';
    if (P.vShip > 0) chips += '<span class="rgcs-vchip is-ship">Diskon Ongkir</span>';
    else if (state.useShip && !state.rateKey && list.some(function (v) { return v.sec === 'ship' && v.applicable; })) chips += '<span class="rgcs-vchip is-ship">Diskon Ongkir</span>';
    $('[data-rgcs-vchips]').innerHTML = chips || '<span class="rgcs-muted">Pilih voucher</span>';

    // Halaman Pilih Voucher.
    var on = list.filter(function (v) { return v.applicable; });
    var off = list.filter(function (v) { return !v.applicable; });
    var sec = function (title, items) {
      return items.length ? '<div class="rgcs-vsec"><div class="rgcs-vsec-title">' + esc(title) + '</div>' + items.map(vCard).join('') + '</div>' : '';
    };
    $('[data-rgcs-vlist]').innerHTML =
      sec('Voucher Ongkir', on.filter(function (v) { return v.sec === 'ship'; })) +
      sec('Diskon/Cashback', on.filter(function (v) { return v.sec === 'disc'; })) +
      sec('Voucher Tidak Berlaku', off);

    var picked = list.filter(function (v) { return v.selected; });
    var parts = [];
    if (picked.some(function (v) { return v.sec === 'ship'; })) parts.push('Voucher Ongkir');
    var disc = (P.vProd || 0) + (P.vShip || 0);
    $('[data-rgcs-vsum]').innerHTML = picked.length
      ? picked.length + ' Voucher Dipilih.<br><span class="rgcs-vsum-hl">' + esc(parts.join(', ')) + (parts.length ? ', ' : '') + 'diskon -' + rbShort(disc) + '</span>'
      : 'Belum ada voucher dipilih.';
  }

  function onVoucherToggle(e) {
    var b = e.target.closest('[data-vtoggle]');
    if (!b) return;
    if (b.getAttribute('data-vtoggle') === 'ship') state.useShip = !state.useShip;
    else state.useProd = !state.useProd;
    state.pending = null;
    updateSummary();
  }

  // Ajakan menambah belanja: voucher berikutnya yang belum tercapai.
  function renderAjak(P) {
    var el = $('[data-rgcs-ajak]'), kini = bestTier(P.sub), dapat = kini ? tierAmount(kini, P.sub) : 0;
    var next = P.sub > 0 ? (V.tiers || []).filter(function (v) { return v.min > P.sub && tierAmount(v, v.min) > dapat; })
      .sort(function (a, b) { return a.min - b.min; })[0] : null;
    el.hidden = !(P.sub > 0);
    if (el.hidden) return;
    var semua = cartItems().map(function (i) { return i.id + ':' + i.qty; }).join(','), tambah = '<a href="' + esc((CFG.shopUrl || '/') + '?rg_tambah=' + encodeURIComponent(semua) + '#/produk') + '" data-tambah="' + esc(semua) + '">Tambah produk ›</a>';
    if (!next) {
      el.innerHTML = '<div class="rgcs-ajak-t"><span class="rgcs-ajak-i">' + ICON_DISC + '</span><p><b>' + (P.vProd > 0 ? 'Diskon ' + rbShort(P.vProd) + ' sudah terpakai' : 'Mau tambah produk lain?') + '</b>' +
        '<small>' + (P.vProd > 0 ? 'Ini voucher terbesar. Produk lain masih bisa ditambah ke pesanan ini.' : 'Produk baru masuk ke pesanan yang sama.') + '</small></p></div>' + tambah;
      return;
    }
    var kurang = next.min - P.sub, pot = rbShort(tierAmount(next, next.min));
    el.innerHTML = '<div class="rgcs-ajak-t"><span class="rgcs-ajak-i">' + ICON_DISC + '</span><p><b>Dapatkan diskon ' + pot + ' untuk pembelian min. ' + rupiah(next.min) + '</b>' +
      '<small>Tambah ' + rupiah(kurang) + ' lagi' + (dapat ? ', diskonmu naik dari ' + rbShort(dapat) : '') + '.</small></p></div>' +
      '<div class="rgcs-ajak-b"><i style="width:' + Math.max(6, Math.round(P.sub / next.min * 100)) + '%"></i></div>' +
      tambah;
  }
  // Satu produk, satu buah: harga di kartu sudah dikurangi voucher.
  function renderHarga(P) {
    var satu = itemCount() === 1 && P.vProd > 0;
    SHOWN.forEach(function (p) {
      var row = root.querySelector('.rgcs-product[data-id="' + p.id + '"] [data-harga]'); if (!row) return;
      var pakai = satu && state.qty[p.id] === 1;
      row.innerHTML = rupiah(p.price - (pakai ? P.vProd : 0)) + (pakai ? '<i class="rgcs-vico" role="img" aria-label="sudah termasuk voucher"></i>' : '');
    });
  }

  function updateSummary() {
    var P = pricing();
    renderAjak(P);
    renderHarga(P);
    var sub = P.sub, ship = P.ship, fee = P.fee;
    var save = savings();
    renderVouchers(P);
    renderKode(P);
    $('[data-rgcs-count]').textContent = 'Total ' + itemCount() + ' Produk';
    $('[data-rgcs-ordertotal]').textContent = rupiah(sub + ship);
    $('[data-rgcs-subtotal]').textContent = rupiah(sub + save);
    $('[data-rgcs-shipping]').textContent = state.rateKey ? rupiah(ship) : '-';
    // Semua baris selalu tampil; yang tidak terpakai bernilai Rp0.
    var potong = function (sel, n) { var el = $(sel); el.textContent = (n > 0 ? '-' : '') + rupiah(n); el.className = n > 0 ? 'rgcs-accent' : ''; };
    $('[data-rgcs-fee]').textContent = rupiah(fee);
    potong('[data-rgcs-vprod]', P.vProd);
    potong('[data-rgcs-vkode]', P.vKode);
    potong('[data-rgcs-vship]', P.vShip);
    $('[data-rgcs-grand]').textContent = rupiah(P.total);
    $('[data-rgcs-total]').textContent = rupiah(P.total);
    potong('[data-rgcs-save]', save);
    var hemat = save + P.vProd + P.vKode + P.vShip;
    $('[data-rgcs-barsave]').hidden = hemat <= 0;
    $('[data-rgcs-barsaveval]').textContent = rupiah(hemat);
    setBusy(state.busy);
  }

  // ------------------------------------------------------------------
  // Pembayaran
  // ------------------------------------------------------------------
  var snapLoading;
  function loadSnap() {
    if (window.snap) return Promise.resolve();
    if (snapLoading) return snapLoading;
    snapLoading = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = CFG.snapJs;
      s.setAttribute('data-client-key', CFG.clientKey);
      s.onload = resolve;
      s.onerror = function () { snapLoading = null; reject(new Error('Gagal memuat halaman pembayaran. Periksa koneksi.')); };
      document.head.appendChild(s);
    });
    return snapLoading;
  }

  function utmParams() {
    var out = { page: location.href.split('#')[0].slice(0, 300) };
    var q = new URLSearchParams(location.search);
    ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid', 'ttclid'].forEach(function (k) {
      if (q.get(k)) out[k] = q.get(k);
    });
    return out;
  }

  function setBusy(busy) {
    state.busy = busy;
    var btn = $('[data-rgcs-submit]');
    btn.disabled = busy;
    btn.classList.toggle('is-busy', busy);
  }

  function openSnap(order) {
    window.snap.pay(order.token, {
      onSuccess: function () {
        trackPurchase(order);
        finish(order, 'success');
      },
      onPending: function () { finish(order, 'pending'); },
      onError: function () {
        state.pending = null;
        setBusy(false);
        showMessage('Pembayaran gagal. Silakan coba lagi atau pilih metode lain.');
      },
      onClose: function () {
        setBusy(false);
        showMessage('Pembayaran belum selesai. Klik Buat Pesanan lagi untuk melanjutkan.', 'info');
      }
    });
  }

  // Hapus produk yang sudah dipesan dari keranjang Amura Toko.
  function clearStoreCart() {
    if (!FROM_CART || !CFG.cartKey) return;
    // "Beli Sekarang" dari Live tidak lewat keranjang: keranjang dibiarkan.
    try { if (new URLSearchParams(window.location.search).get('rg_keep') === '1') return; } catch (e) { return; }
    try {
      var c = JSON.parse(localStorage.getItem(CFG.cartKey) || '[]');
      localStorage.setItem(CFG.cartKey, JSON.stringify(c.filter(function (l) { return !l.on; })));
    } catch (e) { /* mode privat */ }
  }

  function finish(order, status) {
    clearStoreCart();
    state.selesai = true; clearTimeout(formT); formToken('');
    if (CFG.thankyouUrl) {
      var sep = CFG.thankyouUrl.indexOf('?') === -1 ? '?' : '&';
      window.location.href = CFG.thankyouUrl + sep + 'order=' + encodeURIComponent(order.order_code) + '&status=' + status;
      return;
    }
    var done = $('[data-rgcs-done]');
    var wa = CFG.adminWa
      ? '<a class="rgcs-wa" target="_blank" rel="noopener" href="https://wa.me/' + esc(CFG.adminWa) +
        '?text=' + encodeURIComponent('Halo admin, saya sudah order ' + order.order_code) + '">Konfirmasi ke WhatsApp Admin</a>'
      : '';
    done.innerHTML = status === 'cod'
      ? '<h3>Pesanan COD diterima</h3><p>Nomor order: <strong>' + esc(order.order_code) + '</strong></p><p>Siapkan uang tunai <strong>' + rupiah(order.total) + '</strong> saat paket tiba. Admin akan menghubungi via WhatsApp untuk konfirmasi.</p>' + wa
      : status === 'success'
      ? '<h3>Pembayaran berhasil</h3><p>Nomor order: <strong>' + esc(order.order_code) + '</strong></p><p>Pesanan segera kami proses dan nomor resi akan dikirim ke WhatsApp kamu.</p>' + wa
      : '<h3>Menunggu pembayaran</h3><p>Nomor order: <strong>' + esc(order.order_code) + '</strong></p><p>Selesaikan pembayaran sesuai instruksi sebelum batas waktu. Pesanan otomatis diproses setelah pembayaran masuk.</p>' + wa;
    $('[data-rgcs-main]').hidden = true;
    bar.hidden = true;
    done.hidden = false;
    root.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function submit() {
    if (state.busy) return;
    initiate();
    showMessage('');
    if (!cartItems().length) return showMessage('Pilih minimal 1 produk.');
    if (!state.addrSaved || addressError()) return openSheet('addr');
    if (!state.rateKey) {
      if (state.rates.length) return openSheet('ship');
      loadRates();
      return showMessage('Ongkir sedang dihitung. Tunggu sebentar lalu coba lagi.', 'info');
    }
    if (METHODS.length && !state.pay) return openSheet('pay');

    var drop = $('[data-rgcs-drop]').checked;
    if (drop && (field('drop_name').value.trim().length < 2 || !/^(08|628|8)\d{7,12}$/.test(field('drop_phone').value.replace(/\D/g, '')))) return showMessage('Isi nama dan nomor HP pengirim untuk dropshipper.');

    setBusy(true);

    // Popup ditutup sebelumnya dan data tidak berubah: pakai token yang sama.
    if (state.pending && !isCod()) {
      return loadSnap().then(function () { openSnap(state.pending); })
        .catch(function (e2) { setBusy(false); showMessage(e2.message); });
    }

    var body = Object.assign({
      name: field('name').value.trim(),
      phone: field('phone').value.trim(),
      email: field('email').value.trim(),
      address: field('address').value.trim(),
      district_code: state.addrSaved,
      district_label: state.district.label,
      note: field('note').value.trim(),
      drop_name: drop ? field('drop_name').value.trim() : '',
      drop_phone: drop ? field('drop_phone').value.trim() : '',
      website: field('website').value,
      items: cartItems(),
      rate_key: state.rateKey,
      use_voucher_product: state.useProd,
      use_voucher_shipping: state.useShip,
      voucher_kode: state.kode ? state.kode.code : '',
      pixels: (CFG.pixels || []).map(function (p) { return p.key; }),
      fbp: cookie('_fbp'),
      fbc: fbc(),
      payment_method: state.pay,
      formulir: formToken(), jejak: jejakToken()
    }, utmParams());

    if (isCod()) {
      return api('/order', { method: 'POST', body: body }).then(function (res) {
        trackOrderCreated(res);
        trackPurchase(res);
        finish(res, 'cod');
      }).catch(function (e2) {
        setBusy(false);
        if (e2.status === 410) lepasKode();
        if (e2.status === 409) loadRates();
        showMessage(e2.message);
      });
    }

    Promise.all([api('/order', { method: 'POST', body: body }), loadSnap()]).then(function (res) {
      trackOrderCreated(res[0]);
      state.pending = res[0];
      openSnap(res[0]);
    }).catch(function (e2) {
      setBusy(false);
      if (e2.status === 410) lepasKode();
      if (e2.status === 409) loadRates();
      showMessage(e2.message);
    });
  }

  // Data penerima/catatan berubah setelah order dibuat: buat order baru saat bayar lagi.
  ['name', 'phone', 'email', 'address', 'note', 'drop_name', 'drop_phone'].forEach(function (n) {
    field(n).addEventListener('input', function () { state.pending = null; if (n.indexOf('drop_') === 0) showMessage(''); });
  });

  // Simpan otomatis saat mengetik, saat memilih di checkout, dan saat halaman ditinggalkan.
  ['name', 'phone', 'email', 'address', 'district_search', 'note'].forEach(function (n) {
    field(n).addEventListener('input', function () { if (n !== 'note') rememberAddress(); jadwalFormulir(); });
  });
  root.addEventListener('click', function (e) { if (!e.target.closest('.rgcs-back,[data-rgcs-submit],[data-rgcs-forget]')) jadwalFormulir(); });
  document.addEventListener('visibilitychange', function () { if (document.hidden && formT) simpanFormulir(); });

  $('[data-rgcs-drop]').addEventListener('change', function () { $('[data-rgcs-dropisi]').hidden = !this.checked; state.pending = null; });

  // Alamat ringkas menempel di atas setelah kartu alamat tergulir lewat.
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (e) {
      $('[data-rgcs-mini]').hidden = !state.addrSaved || e[0].isIntersecting || e[0].boundingClientRect.top > 0;
    }, { rootMargin: '-52px 0px 0px 0px' }).observe(root.querySelector('.rgcs-addr'));
  }

  // Bar bawah tampil hanya saat checkout terlihat di layar.
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (entries) {
      bar.classList.toggle('is-visible', entries[0].isIntersecting);
    }, { threshold: 0 }).observe(root);
  } else {
    bar.classList.add('is-visible');
  }

  renderProducts();
  if (cartItems().length) jejak('checkout', cartItems().length);
  setupDistrict();
  renderPayMethods();
  updateSummary();
  $('[data-rgcs-save-addr]').addEventListener('click', saveAddress);
  $('[data-rgcs-forget]').addEventListener('click', forgetAddress);
  restoreAddress();
  $('[data-rgcs-shipopts]').addEventListener('click', onRateClick);
  $('[data-rgcs-rates]').addEventListener('click', onRateClick);
  $('[data-rgcs-vlist]').addEventListener('click', onVoucherToggle);
  $('[data-rgcs-kodeform]').addEventListener('submit', pakaiKode);
  $('[data-rgcs-kodeon]').addEventListener('click', function (e) { if (e.target.closest('[data-kodehapus]')) lepasKode(); });
  $('[data-rgcs-submit]').addEventListener('click', submit);
  $('[data-rgcs-tanya]').addEventListener('click', function () {
    var isi = $('[data-rgcs-tanya-isi]'), pct = parseFloat(CFG.feePercent) || 0;
    isi.textContent = pct > 0 ? 'Biaya ' + String(pct).replace('.', ',') + '% hanya untuk pesanan COD (bayar di tempat).' : 'Toko ini tidak mengenakan biaya layanan.';
    isi.hidden = !isi.hidden;
    this.setAttribute('aria-expanded', String(!isi.hidden));
  });
})();
