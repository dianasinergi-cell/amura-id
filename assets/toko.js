/* Amura Toko: tampilan toko ala marketplace (tanpa library). */
(function () {
  'use strict';

  var app = document.getElementById('rgt-app');
  var dataEl = document.getElementById('rgt-data');
  if (!app || !dataEl) return;

  var D;
  try { D = JSON.parse(dataEl.textContent); } catch (e) { app.innerHTML = '<p>Data toko tidak bisa dibaca.</p>'; return; }

  D.store.followers = tanpaPasar(D.store.followers);
  (D.store.info || []).forEach(function (x) { x.value = String(x.value).replace(/shopee|tiktok(\s+shop)?/gi, 'marketplace'); });
  var products = (D.products || []).filter(function (p) { return p.stock !== 0; });
  // Jumlah per kategori dihitung dari produk yang tampil (produk habis tidak dihitung).
  (D.categories || []).forEach(function (c) {
    c.count = products.filter(function (p) { return p.categories.indexOf(c.slug) !== -1; }).length;
  });
  var bySlug = {};
  products.forEach(function (p) { bySlug[p.slug] = p; });
  var catBySlug = {};
  (D.categories || []).forEach(function (c) { catBySlug[c.slug] = c; });
  // Selisih jam server dan perangkat, supaya countdown flash sale tidak meleset.
  var clockSkew = D.now ? D.now - Date.now() : 0;
  function now() { return Date.now() + clockSkew; }

  /* ---------- penyimpanan ---------- */
  var store = {
    get: function (k, d) { try { var v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch (e) { return d; } },
    set: function (k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* mode privat */ } }
  };
  var cart = store.get('rgt_cart', []);
  var claimed = store.get('rgt_claimed', []);
  var followed = store.get('rgt_follow', false);
  var chosenVoucher = store.get('rgt_voucher', '');
  var sortState = { key: 'populer', dir: 'asc' };

  function saveCart() { store.set('rgt_cart', cart); updateCartBadge(); }

  /* ---------- util ---------- */
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function rp(n) { return 'Rp' + Math.round(n || 0).toLocaleString('id-ID'); }
  function rbShort(n) { n = Math.round(n || 0); return 'Rp' + (n >= 1000 ? String(+(n / 1000).toFixed(1)).replace('.', ',') + 'RB' : n); }
  function shortNum(n) {
    n = n || 0;
    if (n >= 1000000) return (Math.floor(n / 100000) / 10).toString().replace('.', ',') + 'JT+';
    if (n >= 1000) return Math.floor(n / 1000) + 'RB+';
    return String(n);
  }
  function hashCode(s) { var h = 0; for (var i = 0; i < s.length; i++) { h = (h * 31 + s.charCodeAt(i)) | 0; } return Math.abs(h); }

  var palettes = [['#fde2e4', '#c2570c'], ['#fff1cc', '#e0a100'], ['#e3f4ea', '#2f8f5b'], ['#e8ecff', '#4057c9'], ['#ffe7d6', '#e46a1c'], ['#f3e5ff', '#8a3fd1']];
  function placeholder(name) {
    var pal = palettes[hashCode(name) % palettes.length];
    var n = name.toLowerCase();
    // 0 botol, 1 tube, 2 jar, 3 pad/sheet
    var shape = /pad|sheet mask/.test(n) ? 3 : /cream|mask|moisturizer/.test(n) ? 2 : /wash|foam|cleanser|lotion|spot gel|peeling solution|physical|tone-up/.test(n) && !/triple/.test(n) ? 1 : 0;
    var c = pal[1], bg = pal[0], body;
    if (shape === 0) {
      body = '<rect x="122" y="52" width="56" height="34" rx="8" fill="#2b2b2b"/>' +
        '<rect x="104" y="82" width="92" height="150" rx="22" fill="' + c + '"/>' +
        '<rect x="104" y="82" width="30" height="150" rx="15" fill="#fff" opacity=".22"/>' +
        '<rect x="114" y="132" width="72" height="52" rx="6" fill="#fff" opacity=".92"/>';
    } else if (shape === 1) {
      body = '<path d="M112 60h76l-6 150h-64z" fill="' + c + '"/>' +
        '<rect x="122" y="206" width="56" height="30" rx="5" fill="#2b2b2b"/>' +
        '<path d="M112 60h22l-4 150h-12z" fill="#fff" opacity=".22"/>' +
        '<rect x="120" y="110" width="60" height="52" rx="6" fill="#fff" opacity=".92"/>';
    } else if (shape === 3) {
      body = '<rect x="78" y="70" width="144" height="160" rx="16" fill="' + c + '"/>' +
        '<rect x="78" y="70" width="144" height="34" rx="16" fill="#fff" opacity=".25"/>' +
        '<rect x="102" y="128" width="96" height="58" rx="6" fill="#fff" opacity=".92"/>';
    } else {
      body = '<rect x="88" y="96" width="124" height="34" rx="10" fill="#2b2b2b"/>' +
        '<rect x="92" y="126" width="116" height="100" rx="18" fill="' + c + '"/>' +
        '<rect x="92" y="126" width="34" height="100" rx="16" fill="#fff" opacity=".22"/>' +
        '<rect x="110" y="150" width="80" height="50" rx="6" fill="#fff" opacity=".92"/>';
    }
    var ly = shape === 0 ? 156 : shape === 1 ? 134 : shape === 3 ? 158 : 174;
    var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 300">' +
      '<defs><radialGradient id="g" cx=".5" cy=".42" r=".7"><stop offset="0" stop-color="#fff"/><stop offset="1" stop-color="#f1f1f1"/></radialGradient></defs>' +
      '<rect width="300" height="300" fill="url(#g)"/>' +
      '<ellipse cx="150" cy="242" rx="70" ry="9" fill="#000" opacity=".08"/>' + body +
      '<text x="150" y="' + ly + '" font-family="Georgia,serif" font-style="italic" font-size="17" fill="' + c + '" text-anchor="middle">Amura</text>' +
      '<text x="150" y="' + (ly + 16) + '" font-family="Roboto,Arial,sans-serif" font-size="8" letter-spacing="1" fill="#555" text-anchor="middle">SKINCARE</text>' +
      '</svg>';
    return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
  }
  function img(p, i) { return (p.images && p.images[i || 0]) || placeholder(p.name); }

  function flashActive(p) { return p.flash_price > 0 && p.flash_end && p.flash_end > now(); }
  // live = baris dari keranjang Live: memakai Harga Live selama siaran menyala.
  function unitPrice(p, variantIdx, live) {
    var hl = live ? hargaLive(p, variantIdx) : 0; if (hl) return hl;
    var v = p.variants && p.variants[variantIdx];
    if (flashActive(p)) { if (!v) return p.flash_price; if (v.flash_price) return v.flash_price; }
    if (v && v.price) return v.price;
    return p.price;
  }
  function siaranNyala() { var t = tandaNyala(); return !!(liveNow || (t && t.yt)); }
  function hargaLive(p, i) { var v = p.variants && p.variants[i], h = v ? v.live_price : p.live_price; return h > 0 && siaranNyala() && h < unitPrice(p, i) ? h : 0; }
  function hasPrice(p) { return unitPrice(p, 0) > 0; }
  function origOf(p, i) { var v = p.variants && p.variants[i]; return (v ? v.original : p.original) || 0; }
  function murah(p) { var b = 0; (p.variants || []).forEach(function (v, i) { if (unitPrice(p, i) > 0 && unitPrice(p, i) < unitPrice(p, b)) b = i; }); return b; }
  // Harga yang dipajang: sudah dikurangi voucher yang terpasang otomatis untuk satu barang, sama dengan hitungan checkout.
  function hargaJadi(h) { return h > 0 ? h - voucherDiscount(activeVoucher(h), h) : h; }
  function pctJadi(p, i) { return discountPct(p, hargaJadi(unitPrice(p, i)), i) || (unitPrice(p, i) > 0 ? Math.round((1 - hargaJadi(unitPrice(p, i)) / unitPrice(p, i)) * 100) : 0); }
  function tiketHarga(h) { return hargaJadi(h) < h ? '<i class="amr-tkt" role="img" aria-label="harga dengan voucher">' + I.ticket + '</i>' : ''; }
  // Urutan tab mengikuti app/urutan.json; produk yang tidak disebut menyusul di belakang.
  function posisi(kunci, p) { var n = ((D.urutan || {})[kunci] || []).indexOf(p.slug); return n < 0 ? 999 : n; }
  function urutTerlaris(a, b) { return posisi('terlaris', a) - posisi('terlaris', b) || b.sold - a.sold; }
  function discountPct(p, price, i) {
    var o = i == null ? p.original : origOf(p, i);
    if (!o || o <= price) return 0;
    return Math.round((o - price) / o * 100);
  }
  function countdownText(end) {
    var s = Math.max(0, Math.floor((end - now()) / 1000));
    var d = Math.floor(s / 86400); s -= d * 86400;
    var h = Math.floor(s / 3600); s -= h * 3600;
    var m = Math.floor(s / 60); s -= m * 60;
    function z(n) { return (n < 10 ? '0' : '') + n; }
    return (d ? d + ' hari ' : '') + z(h) + ':' + z(m) + ':' + z(s);
  }
  function timerHtml(end) {
    return '<span class="rgt-digits" data-end="' + end + '">' + digitsInner(end) + '</span>';
  }
  function digitsInner(end) {
    var parts = countdownText(end).split(' ');
    var hms = parts[parts.length - 1].split(':');
    var out = parts.length > 1 ? '<i class="rgt-day">' + parts[0] + ' hari</i>' : '';
    return out + hms.map(function (x) { return '<i>' + x + '</i>'; }).join('<b>:</b>');
  }
  function stars(r) { return r ? '<span class="rgt-star">★</span> ' + Number(r).toFixed(1) : ''; }

  var toastTimer;
  function toast(msg) {
    var t = document.getElementById('rgt-toast');
    if (!t) { t = document.createElement('div'); t.id = 'rgt-toast'; t.className = 'rgt-toast'; t.setAttribute('role', 'status'); t.setAttribute('aria-live', 'polite'); document.body.appendChild(t); }
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.classList.remove('show'); }, 2200);
  }

  function track(event, params) {
    try { if (window.fbq) window.fbq('track', event, params); } catch (e) { /* abaikan */ }
    try { if (window.ttq) window.ttq.track(event === 'AddToCart' ? 'AddToCart' : event, params); } catch (e) { /* abaikan */ }
    try {
      if (window.gtag && event === 'AddToCart') {
        window.gtag('event', 'add_to_cart', {
          currency: params.currency || 'IDR', value: params.value || 0,
          items: (params.content_ids || [params.content_name || '']).map(function (id) { return { item_id: String(id), item_name: params.content_name || '' }; })
        });
      }
    } catch (e) { /* abaikan */ }
  }

  // Aktivitas Pengunjung (assets/jejak.js); tidak ada bila pengunjung menolak.
  function jejak(j, s) { if (window.AmrJejak) window.AmrJejak.catat(j, s); }
  var jejakLalu = '';
  function jejakRute(r) {
    var p0 = r.parts[0] || '', k = r.parts.join('/'); if (!window.AmrJejak || k === jejakLalu) return; jejakLalu = k;
    window.AmrJejak.lihat((p0 === 'p' || p0 === 'ulasan') && bySlug[r.parts[1]] ? r.parts[1] : '');
    if (p0 === 'cari') jejak('cari', decodeURIComponent(r.parts.slice(1).join('/')).trim());
    if (p0 === 'kategori' && catBySlug[r.parts[1]]) jejak('kategori', catBySlug[r.parts[1]].name);
  }

  /* ---------- ikon ---------- */
  var I = {
    akun: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c1.2-3.8 4-5.7 7.5-5.7s6.3 1.9 7.5 5.7"/></svg>',
    dots: '<svg viewBox="0 0 24 24"><circle cx="5" cy="12" r="2.2" fill="currentColor"/><circle cx="12" cy="12" r="2.2" fill="currentColor"/><circle cx="19" cy="12" r="2.2" fill="currentColor"/></svg>',
    share: '<svg viewBox="0 0 24 24"><path d="M14 5V1l9 8-9 8v-4.1C8 12.6 4.3 14.6 1 20c1.2-6.2 4.7-12.2 13-15z" fill="currentColor"/></svg>',
    send: '<svg viewBox="0 0 24 24"><path d="M3 20.5 21 12 3 3.5l2.5 7.2L14 12l-8.5 1.3z" fill="currentColor"/></svg>',
    fire: '<svg viewBox="0 0 24 24"><path d="M12 2c1 3.5-1.5 5-1.5 7.5 0 1.4 1 2.5 2.3 2.5 1.6 0 2.4-1.4 2.2-3.2C17.6 10.6 19 13 19 15.5 19 19.6 15.9 22 12 22s-7-2.4-7-6.5C5 10 10.5 8 12 2z" fill="currentColor"/></svg>',
    down: '<svg viewBox="0 0 24 24"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    users: '<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5" fill="currentColor"/><path d="M2.5 19c.6-3.6 3.3-5.5 6.5-5.5s5.9 1.9 6.5 5.5z" fill="currentColor"/><circle cx="17" cy="9" r="2.6" fill="currentColor" opacity=".7"/><path d="M16.5 13.6c2.6.2 4.4 2 4.9 5.4h-4.2" fill="currentColor" opacity=".7"/></svg>',
    bag: '<svg viewBox="0 0 24 24"><path d="M5 8h14l-1 13H6z" fill="currentColor"/><path d="M9 8V6a3 3 0 0 1 6 0v2" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>',
    heart: '<svg viewBox="0 0 24 24"><path d="M12 20s-7.5-4.6-7.5-10A4.3 4.3 0 0 1 12 7.6 4.3 4.3 0 0 1 19.5 10c0 5.4-7.5 10-7.5 10z" fill="currentColor"/></svg>',
    back: '<svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    search: '<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 16l4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    cart: '<svg viewBox="0 0 24 24"><path d="M3 4h2.2l2.2 11h10.4l2-8H6.3" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" stroke-linecap="round"/><circle cx="9.5" cy="19" r="1.5" fill="currentColor"/><circle cx="16.5" cy="19" r="1.5" fill="currentColor"/></svg>',
    chat2: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9.6 3.8c4.3 0 7.6 2.8 7.6 6.3s-3.3 6.3-7.6 6.3c-.9 0-1.7-.1-2.5-.3L3.4 17.6l.8-3.3C2.800 13.200 2 11.700 2 10.100c0-3.500 3.300-6.300 7.600-6.300z"/><path d="M19.300 9.300c1.700 1.100 2.700 2.700 2.700 4.500 0 1.500-.7 2.800-1.800 3.800l.6 2.700-3.200-1.200c-.7.200-1.400.3-2.200.3-1.900 0-3.600-.6-4.800-1.600"/><g fill="currentColor" stroke="none"><circle cx="6.500" cy="10.100" r=".95"/><circle cx="9.600" cy="10.100" r=".95"/><circle cx="12.700" cy="10.100" r=".95"/></g></svg>',
    cartplus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2.500 4h2.700l2.700 12h10.600l2.600-9.200H5.900M13 9v4.600M10.700 11.300h4.600"/><g fill="currentColor" stroke="none"><circle cx="9.300" cy="19.500" r="1.500"/><circle cx="17" cy="19.500" r="1.500"/></g></svg>',
    chat: '<svg viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="9" cy="10.5" r="1" fill="currentColor"/><circle cx="12" cy="10.5" r="1" fill="currentColor"/><circle cx="15" cy="10.5" r="1" fill="currentColor"/></svg>',
    chev: '<svg viewBox="0 0 24 24"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    sort: '<svg viewBox="0 0 24 24"><path d="M8 4v16M8 4L4.5 7.5M8 4l3.5 3.5M16 20V4m0 16l-3.5-3.5M16 20l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    trash: '<svg viewBox="0 0 24 24"><path d="M5 7h14M10 7V5h4v2M7 7l1 12h8l1-12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>',
    ticket: '<svg viewBox="0 0 24 24"><path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M14 6v12" stroke="currentColor" stroke-width="1.5" stroke-dasharray="2 2"/></svg>',
    gift: '<svg viewBox="0 0 24 24"><path d="M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7c-1.5-3-5-3.5-5-1.5S10 7 12 7zm0 0c1.5-3 5-3.5 5-1.5S14 7 12 7z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>',
    truck: '<svg viewBox="0 0 24 24"><path d="M2 6h12v10H2zM14 9h4l4 4v3h-8z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="6" cy="17.5" r="1.8" fill="#fff" stroke="currentColor" stroke-width="1.5"/><circle cx="17" cy="17.5" r="1.8" fill="#fff" stroke="currentColor" stroke-width="1.5"/></svg>',
    check: '<svg viewBox="0 0 24 24"><path d="M12 2l2.4 1.8 3-.2.9 2.9 2.5 1.7-1 2.8 1 2.8-2.5 1.7-.9 2.9-3-.2L12 22l-2.4-1.8-3 .2-.9-2.9-2.5-1.7 1-2.8-1-2.8 2.5-1.7.9-2.9 3 .2z" fill="currentColor"/><path d="M8.5 12.2l2.3 2.3 4.7-4.9" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    shield: '<svg viewBox="0 0 24 24"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M8.5 12l2.4 2.4 4.6-4.8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    badge: '<svg viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M8 8h8M8 12h8M8 16h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
    leaf: '<svg viewBox="0 0 24 24"><path d="M5 19c0-8 5-13 14-14-1 9-6 14-14 14z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M5 19l7-7" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
    sun: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
    moon: '<svg viewBox="0 0 24 24"><path d="M20 14.5A8 8 0 019.5 4a8 8 0 1010.5 10.5z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>',
    spark: '<svg viewBox="0 0 24 24"><path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM18.5 15l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8z" fill="currentColor"/></svg>',
    tick: '<svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    horn: '<svg viewBox="0 0 24 24"><path d="M4 9v6h3l8 4V5L7 9z" fill="currentColor"/><path d="M18 8.5a5 5 0 010 7M20.5 6a8.5 8.5 0 010 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
    bolt: '<svg viewBox="0 0 24 24"><path d="M13 2L4 14h7l-1 8 9-12h-7z" fill="currentColor"/></svg>'
  };

  /* ---------- komponen ---------- */
  function badgeHtml(p) {
    var out = '';
    (p.badges || []).forEach(function (b) {
      var cls = /komisi/i.test(b) ? 'komisi' : /baru|new/i.test(b) ? 'new' : 'promo';
      out += '<span class="rgt-badge rgt-badge-' + cls + '">' + esc(b) + '</span>';
    });
    return out;
  }

  function card(p, opts) {
    opts = opts || {};
    var price = unitPrice(p, murah(p));
    var pct = pctJadi(p, murah(p));
    var promo = (p.badges || [])[0];
    var out = '<a class="rgt-card" href="#/p/' + encodeURIComponent(p.slug) + '">' +
      '<div class="rgt-card-img"><img loading="lazy" src="' + esc(img(p)) + '" alt="' + esc(p.name) + '">' +
      (opts.rank ? '<span class="rgt-rank">TOP ' + opts.rank + '</span>' : '') +
      (pct ? '<span class="amr-pita"><b>PROMO</b><i>HEMAT ' + pct + '%</i></span>' : '') +
      (p.stock === 0 ? '<span class="rgt-soldout">Habis</span>' : '') +
      '</div><div class="rgt-card-body">' +
      '<div class="rgt-card-name"><i class="amr-resmi">Official</i>' + esc(p.name) + '</div>' +
      (price > 0 ? '<div class="rgt-card-price"><span><small>Rp</small>' + Math.round(hargaJadi(price)).toLocaleString('id-ID') + '</span>' +
      (pct ? '<em>-' + pct + '%</em>' : '') + tiketHarga(price) + (origOf(p, murah(p)) > price ? '<s>' + rp(origOf(p, murah(p))) + '</s>' : hargaJadi(price) < price ? '<s>' + rp(price) + '</s>' : '') + '</div><div class="amr-lokal"><span>Produk Lokal</span></div>' : '<div class="rgt-card-price rgt-noprice">Harga segera tersedia</div>');
    if (opts.flash) {
      var w = Math.max(18, Math.min(96, Math.round(opts.flash * 100)));
      out += '<div class="rgt-soldbar"><i style="width:' + w + '%"></i><span>' + (p.flash_bar != null ? (p.flash_bar >= 0.8 ? 'Segera habis' : 'Terjual ' + Math.round(p.flash_bar * 100) + '%') : p.stock != null && p.stock <= 10 ? 'Sisa ' + p.stock : p.sold ? shortNum(p.sold) + ' terjual' : 'Promo berjalan') + '</span></div>';
    } else if (flashActive(p) && opts.flashLine) {
      out += '<div class="rgt-card-flash">' + I.bolt + 'Flash Sale <b data-end="' + p.flash_end + '">' + countdownText(p.flash_end) + '</b></div>';
    }
    out += '<div class="rgt-card-meta">' + (p.rating ? '<span class="amr-nilai">' + stars(p.rating) + '</span>' : '') + (p.sold ? '<span>' + shortNum(p.sold) + ' terjual</span>' : '') + '</div>' +
      '</div></a>';
    return out;
  }

  function grid(list) {
    if (!list.length) return '<div class="rgt-empty">Belum ada produk.</div>';
    return '<div class="rgt-grid">' + list.map(function (p) { return card(p); }).join('') + '</div>';
  }

  // Potongan voucher terbesar yang sedang berlaku, untuk tanda kecil di kartu produk.
  // Logo voucher: logo toko dengan tiket kecil.
  function logoVoucher() { return '<span class="amr-vlogo">' + (D.store.logo ? '<img src="' + esc(D.store.logo) + '" alt="">' : '') + '<i>' + I.ticket + '</i></span>'; }
  function isShip(v) { return v.type === 'ongkir_cod' || v.type === 'ongkir_tf'; }
  function shopVouchers() { return (D.vouchers || []).filter(function (v) { return !isShip(v); }); }
  function shipVouchers() { return (D.vouchers || []).filter(isShip); }
  function voucherCard(v, compact) {
    if (isShip(v)) return shipCard(v, compact);
    var isClaimed = claimed.indexOf(v.code) !== -1;
    var minTxt = v.min ? 'Min. belanja ' + rp(v.min) : 'Tanpa min. belanja';
    var until = v.until ? '<small>s.d. ' + v.until.split('-').reverse().join('.') + '</small>' : '';
    return '<div class="rgt-voucher' + (compact ? ' compact' : '') + '">' +
      '<div class="rgt-voucher-left">' + logoVoucher() + '</div>' +
      '<div class="rgt-voucher-mid"><b>' + esc(v.label) + '</b><span>' + esc(minTxt) + '</span><i>Voucher Ekstra</i>' + until + '<code>' + esc(v.code) + '</code></div>' +
      '<button type="button" class="rgt-btn-sm ' + (isClaimed ? 'ghost' : '') + '" data-claim="' + esc(v.code) + '">' + (isClaimed ? 'Pakai' : 'Klaim') + '</button>' +
      '</div>';
  }
  function shipCard(v, compact) {
    var isClaimed = claimed.indexOf(v.code) !== -1;
    var pay = v.type === 'ongkir_cod' ? 'Khusus bayar COD' : 'Khusus bayar transfer';
    var minTxt = v.min ? 'Min. belanja ' + rp(v.min) : 'Tanpa min. belanja';
    return '<div class="rgt-voucher rgt-voucher-ship' + (compact ? ' compact' : '') + '">' +
      '<div class="rgt-voucher-left">' + I.truck + '</div>' +
      '<div class="rgt-voucher-mid"><b>' + esc(v.label) + '</b><span>' + esc(minTxt) + '</span><i>' + pay + '</i><code>' + esc(v.code) + '</code></div>' +
      '<button type="button" class="rgt-btn-sm ' + (isClaimed ? 'ghost' : '') + '" data-claim="' + esc(v.code) + '"' + (isClaimed ? ' disabled' : '') + '>' + (isClaimed ? 'Diklaim' : 'Klaim') + '</button>' +
      '</div>';
  }

  /* ---------- kerangka toko ---------- */
  function header(opts) {
    opts = opts || {};
    return '<div class="rgt-top">' +
      (opts.back ? '<button type="button" class="rgt-icon-btn" data-back aria-label="Kembali">' + I.back + '</button>' : '') +
      (opts.title ? '<div class="rgt-top-title">' + esc(opts.title) + '</div>' :
        '<form class="rgt-search" data-search>' + I.search + '<input type="search" name="q" aria-label="Cari produk di toko" placeholder="Cari di Toko" value="' + esc(opts.q || '') + '"></form>') +
      '<a class="rgt-icon-btn rgt-cart-btn" href="#/keranjang" aria-label="Keranjang">' + I.cart + '<span class="rgt-cart-count"></span></a>' +
      ikonChat() + ikonAkun() + '</div>';
  }
  function ikonAkun() { return '<a class="rgt-icon-btn rgt-akun-btn" href="#/akun" aria-label="Akun Saya dan lacak pesanan">' + I.akun + '</a>'; }
  // Ikon chat di samping keranjang: membuka riwayat chat dengan admin; angka = balasan yang belum dibaca.
  function ikonChat() { return '<a class="rgt-icon-btn rgt-chat-btn" href="#/chat" data-chat="" aria-label="Chat penjual">' + I.chat2 + '<span class="rgt-chat-count"></span></a>'; }

  function hero() {
    var s = D.store;
    var logo = s.logo ? '<img src="' + esc(s.logo) + '" alt="">' : '<span>' + esc((s.name || 'R').charAt(0)) + '</span>';
    var meta = [];
    if (s.rating) meta.push(stars(s.rating));
    if (s.followers) meta.push(esc(/[a-z]{3}/.test(s.followers) ? s.followers : s.followers + ' Pengikut'));
    return '<div class="rgt-hero"' + (s.cover ? ' style="background-image:url(\'' + esc(s.cover) + '\')"' : '') + '>' +
      '<div class="rgt-hero-row">' +
      '<div class="rgt-logo">' + logo + '</div>' +
      '<div class="rgt-hero-info"><h1>' + esc(s.name) + ' <span class="rgt-verified" title="Toko resmi">' + I.check + '</span></h1>' +
      '<p>' + meta.join('<i class="rgt-dot"></i>') + '</p></div>' +
      '</div>' +
      (s.stats && s.stats.length ? '<div class="rgt-stats">' + s.stats.map(function (x) {
        var m = String(x).match(/^(\S+)\s+(.*)$/);
        return m ? '<span><b>' + esc(m[1]) + '</b>' + esc(m[2]) + '</span>' : '<span>' + esc(x) + '</span>';
      }).join('') + '</div>' : '') +
      '<div class="rgt-hero-actions">' +
      '<button type="button" class="rgt-follow' + (followed ? ' on' : '') + '" data-follow>' + (followed ? 'Mengikuti' : '+ Ikuti') + '</button>' +
      '<a class="rgt-chat" href="#/chat" data-chat>' + I.chat + 'Chat</a>' +
      '</div></div>';
  }

  // Header toko imersif: foto sampul gelap, teks putih, bisa ditarik ke bawah untuk membuka Live.
  function cover(q) {
    var s = D.store;
    var word = String(s.name || 'Amura').split(/\s+/)[0];
    var logo = s.logo ? '<img src="' + esc(s.logo) + '" alt="">' : '<span>' + esc(word.charAt(0)) + '</span>';
    var label = (D.badge_all || '').trim();
    var meta = [];
    if (!(s.info || []).length) meta.push(products.length + ' Produk');
    if (s.rating) meta.push('<span class="rgt-cover-rate"><b>★</b>' + esc(String(s.rating).replace(',', '.')) + '</span>');
    if (s.followers) meta.push(esc(/[a-z]{3}/.test(s.followers) ? tanpaPasar(s.followers) : s.followers + ' Pengikut'));
    if (s.videos) meta.push(esc(s.videos) + ' Video');
    var icons = [I.users, I.bag, I.cart, I.heart];
    return '<header class="rgt-cover" data-cover>' +
      '<div class="rgt-cover-bg"' + (s.cover ? ' style="background-image:url(\'' + esc(s.cover) + '\')"' : '') + '>' +
        (s.cover ? '' : '<span class="rgt-cover-word" aria-hidden="true">' + esc(word) + '</span>') + '</div>' +
      '<div class="rgt-cover-live" data-cover-live aria-hidden="true"></div>' +
      '<div class="rgt-cover-shade"></div>' +
      '<div class="rgt-cover-top">' + (/^#?\/?$/.test(location.hash) ? '' : '<button type="button" class="rgt-icon-btn" data-back aria-label="Kembali">' + I.back + '</button>') + '<form class="rgt-search rgt-search--glass" data-search>' + I.search +
        '<input type="search" name="q" aria-label="Cari produk di toko" placeholder="Cari di Toko" value="' + esc(q || '') + '"></form>' +
        '<a class="rgt-icon-btn rgt-cart-btn" href="#/keranjang" aria-label="Keranjang">' + I.cart + '<span class="rgt-cart-count"></span></a>' + ikonChat() + ikonAkun() + '</div>' +
      '<button type="button" class="rgt-pull" data-openlive hidden>' + '<span>' + I.down + I.down + '</span>Tarik ke bawah untuk membuka Live</button>' +
      '<div class="amr-kartu"><div class="rgt-cover-store">' +
        '<div class="rgt-cover-logo">' + logo + '<em>' + esc(label || 'Official') + '</em>' + '</div>' +
        '<div class="rgt-cover-info"><h1><button type="button" data-info aria-expanded="' + infoBuka + '">' + esc(s.name) + I.chev + '</button></h1>' +
        '<p>' + meta.join('<i></i>') + '</p><small>Toko resmi Amura</small></div>' +
        '<div class="amr-aksi"><button type="button" class="rgt-cover-follow' + (followed ? ' on' : '') + '" data-follow>' + (followed ? 'Mengikuti' : '+ Ikuti') + '</button>' +
        '<a class="rgt-cover-chat" href="#/chat" data-chat>' + I.chat + '<span>Chat</span></a>' + '</div>' +
      '</div>' +
      (s.stats && s.stats.length ? '<div class="rgt-cover-stats">' + s.stats.slice(0, 4).map(function (x, i) {
        return '<span>' + (icons[i] || '') + esc(x) + '</span>';
      }).join('') + '</div>' : '') +
      (s.video_url ? '<a class="amr-baris" href="' + esc(s.video_url) + '" target="_blank" rel="noopener">' + I.bolt + '<span>Video Produk</span><em>' + esc(s.video_text || '') + '</em>' + I.chev + '</a>' : '') +
      ((s.info || []).length && !s.video_url ? '<button type="button" class="amr-baris amr-buka-info" data-info aria-expanded="' + infoBuka + '">' + I.shield + '<span>Info toko</span><em>' + products.length + ' produk</em>' + I.down + '</button>' : '') +
      '</div></header>';
  }

  // Panel info toko (jumlah produk, pengikut, rating, NIB). Isinya dari Pengaturan Toko.
  var infoBuka = false;
  function infoToko(tab) {
    var l = D.store.info || [];
    if (!l.length) return '';
    var gr = function (d) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' + d + '</svg>'; };
    var ikon = [[/produk/i, gr('<path d="M4 9.5V20h16V9.5M3 5h18l.6 4.2a2.4 2.4 0 0 1-4.8.3 2.4 2.4 0 0 1-4.8 0 2.4 2.4 0 0 1-4.8 0 2.4 2.4 0 0 1-4.8-.3zM8 15.5h8"/>')], [/mengikuti/i, gr('<circle cx="11" cy="7.5" r="4"/><path d="M4 20.5c0-4.4 3-7 7-7 1.300 0 2.500.3 3.500.8M15.500 19.500l1.800 1.800 3.700-4"/>')], [/pengikut/i, gr('<circle cx="9" cy="8" r="3.700"/><path d="M2.500 20c0-4 2.800-6.300 6.500-6.300s6.500 2.300 6.500 6.300zM15.500 4.600a3.700 3.700 0 0 1 0 6.800M18 14.300c2.200.9 3.500 2.900 3.500 5.700H19"/>')], [/rating/i, '<svg viewBox="0 0 24 24"><path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.9-5.2-2.8-5.2 2.8 1-5.9-4.3-4.1 5.9-.8z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>'], [/chat/i, I.chat], [/nib|izin/i, I.badge], [/bergabung|sejak/i, '<svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="15" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M4 10h16M8.5 3v4M15.5 3v4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>']];
    return '<dl class="amr-info-toko' + (infoBuka ? '' : ' sempit') + '">' + l.map(function (x) {
      if (x.label === '*') return '<div class="ket"><dt>' + esc(x.value) + '</dt><dd></dd></div>';
      var ic = ikon.filter(function (k) { return k[0].test(x.label); })[0];
      return '<div>' + (ic ? ic[1] : I.shield) + '<dt>' + esc(x.label) + '</dt><dd>' + esc(x.value.replace('{produk}', products.length)) + '</dd></div>';
    }).join('') + '</dl>';
  }

  function tabList() {
    var t = [['toko', 'Toko', '#/'], ['produk', 'Produk', '#/produk'], ['kategori', 'Kategori', '#/kategori']];
    if (routines.length) t.splice(2, 0, ['rutinitas', 'Rutinitas', '#/rutinitas']);
    if (D.membership && D.membership.enabled) t.push(['membership', 'Membership', '#/membership']);
    return t;
  }

  var activeCat = '';
  function tabs(active) {
    var t = tabList();
    var menuCats = (D.categories || []).filter(function (c) { return c.count > 0; }).slice(0, 4);
    return '<nav class="rgt-tabs" aria-label="Menu toko" data-tab="' + active + '">' + t.map(function (x) {
      var extra = x[0] === 'produk' ? menuCats.map(function (c) { return '<a class="amr-dk' + (activeCat === c.slug ? ' pilih' : '') + '" href="#/kategori/' + encodeURIComponent(c.slug) + '">' + esc(c.name) + '</a>'; }).join('') : '';
      var nama = x[0] === 'produk' ? '<span class="amr-hp">Produk</span><span class="amr-dk">Semua Produk</span>' : x[0] === 'kategori' ? '<span class="amr-hp">Kategori</span><span class="amr-dk">Lainnya ▾</span>' : x[1];
      var a = '<a href="' + x[2] + '" class="' + (active === x[0] && !(x[0] === 'kategori' && activeCat) ? 'on' : active === x[0] ? 'on amr-induk' : '') + (x[0] === 'membership' ? ' amr-hp' : '') + '"' + (active === x[0] ? ' aria-current="page"' : '') + '>' + nama + '</a>';
      if (x[0] === 'kategori') a = '<span class="amr-lain">' + a + '<span class="amr-menu">' + (D.categories || []).filter(function (c) { return c.count > 0; }).slice(4).map(function (c) { return '<a href="#/kategori/' + encodeURIComponent(c.slug) + '">' + esc(c.name) + '</a>'; }).join('') + (D.membership && D.membership.enabled ? '<a href="#/membership">Membership</a>' : '') + '</span></span>';
      return a + extra;
    }).join('') + '<i class="rgt-tab-ink" aria-hidden="true"></i></nav>';
  }

  function section(title, link, body, extraCls) {
    return '<section class="rgt-sec ' + (extraCls || '') + '"><div class="rgt-sec-head"><h2>' + title + '</h2>' +
      (link ? '<a href="' + link + '">Lihat Semua ' + I.chev + '</a>' : '') + '</div>' + body + '</section>';
  }

  function hscroll(list, ranked, flash) {
    var maxSold = Math.max.apply(null, list.map(function (p) { return p.sold || 0; }).concat([1]));
    return '<div class="rgt-hscroll">' + list.map(function (p, i) {
      var f = 0;
      if (flash) f = p.flash_bar != null ? Math.max(0.01, p.flash_bar) : p.stock != null ? p.sold / Math.max(1, p.sold + p.stock) : 0.5;
      return card(p, { rank: ranked ? i + 1 : 0, flash: f });
    }).join('') + '</div>';
  }

  function bannerHtml() {
    var b = D.banners || [];
    if (!b.length) {
      var maxPct = products.reduce(function (m, p) { return Math.max(m, discountPct(p, unitPrice(p, 0))); }, 0);
      var showcase = products.slice().sort(urutTerlaris).slice(0, 3);
      return '<div class="rgt-banners"><a class="rgt-banner rgt-banner-default" href="#/produk">' +
        '<div class="rgt-banner-copy">' + (maxPct ? '<span class="rgt-pill">Promo</span><small>Diskon hingga</small><strong>' + maxPct + '<sup>%</sup></strong>' :
          '<span class="rgt-pill">Official Store</span><small>Skincare resmi</small><strong class="rgt-banner-word">Amura</strong>') +
        '<span class="rgt-banner-cta">Belanja sekarang ' + I.chev + '</span></div>' +
        '<div class="rgt-banner-art">' + showcase.map(function (p) { return '<img src="' + esc(img(p)) + '" alt="">'; }).join('') + '</div></a></div>';
    }
    return '<div class="rgt-banners' + (b.length > 1 ? ' is-multi' : '') + '">' + b.map(function (x) {
      var inner = '<img src="' + esc(x.image) + '" alt="' + esc(x.title) + '" loading="lazy">';
      return x.link ? '<a class="rgt-banner" href="' + esc(x.link) + '">' + inner + '</a>' : '<div class="rgt-banner">' + inner + '</div>';
    }).join('') + '</div>';
  }

  function catTiles() {
    var cats = (D.categories || []).filter(function (c) { return c.count > 0; });
    if (!cats.length) return '';
    return '<div class="rgt-hscroll rgt-cat-tiles">' + cats.map(function (c) {
      var first = products.filter(function (p) { return p.categories.indexOf(c.slug) !== -1; })[0];
      var pic = c.image || (first ? img(first) : placeholder(c.name));
      return '<a class="rgt-cat-tile" href="#/kategori/' + encodeURIComponent(c.slug) + '"><img src="' + esc(pic) + '" alt="" loading="lazy"><span>' + esc(c.name) + '</span></a>';
    }).join('') + '</div>';
  }

  // Susunan beranda dari Pengaturan Toko: banner dan baris produk berselang-seling.
  function homeBlocks() {
    return (D.home || []).map(function (b) {
      if (b.type === 'banner') {
        var im = '<img src="' + esc(b.image) + '" alt="' + esc(b.title) + '" loading="lazy">';
        return '<div class="amr-ban">' + (b.link ? '<a href="' + esc(b.link) + '">' + im + '</a>' : im) + '</div>';
      }
      if (b.type === 'kategori') return (D.categories || []).length ? section(esc(b.title), '#/kategori', catTiles()) : '';
      var l = products.filter(function (p) { return b.cat === 'favorit' ? p.favorite : b.cat === 'semua' || p.categories.indexOf(b.cat) !== -1; }).slice(0, 12);
      return l.length ? section(esc(b.title), catBySlug[b.cat] ? '#/kategori/' + encodeURIComponent(b.cat) : '#/produk', hscroll(l), b.cat === 'favorit' ? 'amr-fav' : '') : '';
    }).join('');
  }

  function viewToko() {
    var out = '';
    if ((D.vouchers || []).length) {
      out += '<div class="amr-tiket"><div class="amr-vjudul">' + I.ticket + '<h2>Voucher Ekstra</h2><span>Potongan tambahan di luar harga promo</span></div><div class="rgt-hscroll rgt-vouchers">' + D.vouchers.map(function (v) { return voucherCard(v, true); }).join('') + '</div>' + (D.vouchers.length > 4 ? '<button type="button" data-geser aria-label="Voucher berikutnya">' + I.chev + '</button>' : '') + '</div>';
    }
    var rek = products.filter(function (p) { return p.favorite; }).slice(0, 12);
    if (rek.length) out += section('Rekomendasi untukmu', '#/produk', hscroll(rek), 'amr-rek');
    // Produk yang sedang promo, yang paling laris di depan.
    var hemat = function (p) { return pctJadi(p, murah(p)); };
    var promo = products.filter(function (p) { return p.stock !== 0 && hemat(p) > 0; }).sort(urutTerlaris).slice(0, 12);
    if (promo.length) out += section('<span class="amr-pjudul">Lagi Promo<em>Hemat s.d. ' + Math.max.apply(null, promo.map(hemat)) + '%</em></span>', '#/produk', hscroll(promo), 'amr-promo');
    if (!(D.home || []).length || (D.banners || []).length) out += bannerHtml();
    var top = products.filter(function (p) { return p.sold > 0; }).sort(urutTerlaris).slice(0, 8);
    var hasTop = top.length && top[0].sold > 0;
    if (routines.length) out += '<div class="rgt-pad rgt-quiz-wrap">' + quizCta() + '</div>';
    var flash = products.filter(flashActive).sort(function (a, b) { return a.flash_end - b.flash_end; });
    if (flash.length) {
      out += section('<span class="rgt-flash-title">' + I.bolt + 'FLASH SALE</span>' + timerHtml(flash[0].flash_end), '', hscroll(flash, false, true), 'rgt-flash');
    }
    if (routines.length) out += section('Rutinitas Amura', '#/rutinitas', '<div class="rgt-hscroll rgt-routine-row">' + routines.map(routineCard).join('') + '</div>');
    out += homeBlocks();
    if (hasTop) out += section('<span class="rgt-hot-title">' + I.fire + 'Terlaris</span>', '#/produk?sort=terlaris', hscroll(top, true), 'rgt-hot');
    out += reviewStrip();
    out += section('Semua Produk', '#/produk', grid(products.slice(0, 20)));
    return out;
  }

  function sortList(list) {
    var l = list.slice();
    if (sortState.key === 'terbaru') l.sort(function (a, b) { return posisi('terbaru', a) - posisi('terbaru', b) || b.date - a.date; });
    else if (sortState.key === 'terlaris') l.sort(urutTerlaris);
    else if (sortState.key === 'harga') l.sort(function (a, b) {
      var pa = hargaJadi(unitPrice(a, murah(a))), pb = hargaJadi(unitPrice(b, murah(b)));
      if (!pa || !pb) return (pb > 0) - (pa > 0);
      return sortState.dir === 'asc' ? pa - pb : pb - pa;
    });
    else l.sort(function (a, b) { return posisi('populer', a) - posisi('populer', b) || (a.order - b.order) || (b.sold - a.sold); });
    return l;
  }

  function sortBar() {
    var k = sortState.key;
    return '<div class="rgt-sortbar">' +
      [['populer', 'Populer'], ['terbaru', 'Terbaru'], ['terlaris', 'Terlaris']].map(function (x) {
        return '<button type="button" data-sort="' + x[0] + '" aria-pressed="' + (k === x[0]) + '" class="' + (k === x[0] ? 'on' : '') + '">' + x[1] + '</button>';
      }).join('') +
      '<button type="button" data-sort="harga" aria-pressed="' + (k === 'harga') + '" aria-label="Urutkan harga ' + (k === 'harga' && sortState.dir === 'desc' ? 'termahal dulu' : 'termurah dulu') + '" class="' + (k === 'harga' ? 'on' : '') + '">Harga ' +
      (k === 'harga' ? (sortState.dir === 'asc' ? '↑' : '↓') : I.sort) + '</button></div>';
  }

  var PER = 30, halaman = 1;
  function viewProduk(list, cat) {
    var l = sortList(list || products), n = Math.max(1, Math.ceil(l.length / PER));
    halaman = Math.min(halaman, n);
    var side = '<aside class="amr-sisi"><h2>Kategori</h2><a href="#/produk"' + (!cat ? ' aria-current="true"' : '') + '>Semua produk</a>' + (D.categories || []).filter(function (c) { return c.count > 0; }).map(function (c) {
      return '<a href="#/kategori/' + encodeURIComponent(c.slug) + '"' + (cat === c.slug ? ' aria-current="true"' : '') + '>' + esc(c.name) + '</a>'; }).join('') + '</aside>';
    var pg = n > 1 ? '<nav class="amr-hal" aria-label="Halaman">' + Array.apply(null, { length: n }).map(function (_, i) { return '<button type="button" data-hal="' + (i + 1) + '"' + (i + 1 === halaman ? ' aria-current="page"' : '') + '>' + (i + 1) + '</button>'; }).join('') + '</nav>' : '';
    return '<div class="amr-dua">' + side + '<div>' + sortBar() + '<div class="rgt-pad">' + grid(l.slice((halaman - 1) * PER, halaman * PER)) + '</div>' + pg + '</div></div>';
  }

  function viewKategori() {
    var rows = (D.categories || []).filter(function (c) { return c.count > 0; }).map(function (c) {
      var first = products.filter(function (p) { return p.categories.indexOf(c.slug) !== -1; })[0];
      var pic = c.image || (first ? img(first) : placeholder(c.name));
      return '<a class="rgt-cat-row" href="#/kategori/' + encodeURIComponent(c.slug) + '"><img src="' + esc(pic) + '" alt=""><span>' + esc(c.name) + ' <em>(' + c.count + ')</em></span>' + I.chev + '</a>';
    }).join('');
    rows += '<a class="rgt-cat-row" href="#/produk"><span class="rgt-cat-all">' + I.cart + '</span><span>Produk <em>(' + products.length + ')</em></span>' + I.chev + '</a>';
    return '<div class="rgt-cat-list">' + rows + '</div>';
  }

  function viewMembership() {
    var m = D.membership || {};
    var out = '<div class="rgt-member-card"><h2>' + esc(m.title) + '</h2><p>' + esc(m.text) + '</p>' +
      (m.url ? '<a class="rgt-btn-white" href="' + esc(m.url) + '" target="_blank" rel="noopener">Gabung Sekarang</a>' :
        '<button type="button" class="rgt-btn-white" disabled>Segera hadir</button>') + '</div>';
    if ((D.vouchers || []).length) {
      out += section('Voucher Ekstra', '', '<div class="rgt-voucher-list">' + D.vouchers.map(function (v) { return voucherCard(v); }).join('') + '</div>');
    }
    if (m.url) out += section('Keuntungan Member', '', '<ul class="rgt-benefits"><li>' + I.ticket + '<span><b>Voucher member</b>Potongan khusus setiap bulan</span></li><li>' + I.bolt + '<span><b>Info promo lebih dulu</b>Kabar flash sale &amp; produk baru</span></li><li>' + I.gift + '<span><b>Hadiah ulang tahun</b>Kejutan di bulan spesialmu</span></li></ul>');
    return out;
  }

  // Bar atas untuk layar lebar, di semua halaman toko.
  function barAtas(q) {
    var s = D.store;
    return '<div class="amr-bar"><div class="amr-bar1"><a href="#/">Beranda</a><a href="#/produk">Semua Produk</a><a href="#/kategori">Kategori</a><i></i>' + '<a href="#/chat" data-chat>Chat Penjual</a>' + '<a href="#/keranjang">Keranjang Saya</a></div>' +
      '<div class="amr-bar2"><a class="amr-merek" href="#/"><b>amura</b><span>Official Store</span></a><form data-search><input type="search" name="q" aria-label="Cari di toko ini" placeholder="Cari di toko ini" value="' + esc(q || '') + '"><button type="submit" aria-label="Cari">' + I.search + '</button></form>' +
      '<a class="rgt-cart-btn" href="#/keranjang" aria-label="Keranjang">' + I.cart + '<span class="rgt-cart-count"></span></a></div></div>';
  }

  function storeView(tab, body, q) {
    return '<div class="rgt-store rgt-store--cover">' + '<div class="rgt-fixedbar" aria-hidden="true">' + header({ q: q }) + '</div>' +
      '<div class="amr-kepala">' + cover(q) + infoToko(tab) + '</div>' + tabs(tab) + '<div class="rgt-body">' + (tab === 'toko' ? trustStrip() : '') + body + '</div></div>';
  }

  /* Pop-up video LIVE: melayang, bisa digeser, klik membuka link LIVE. */
  var livePop = null, liveKind = '', liveShown = true;
  function closedKey() { try { return sessionStorage.getItem('rgt_live_closed') || ''; } catch (e) { return ''; } }
  function removeLive() { if (livePop) livePop.remove(); livePop = null; liveKind = ''; clearInterval(thumbTimer); }

  // Geser pop-up. handle = elemen yang boleh ditarik; iframe dimatikan sementara agar tidak "menelan" gerakan.
  function makeDraggable(pop, handleSel, skipSel) {
    var sx, sy, ox, oy, dragging = false, moved = false;
    var frame = function () { return pop.querySelector('iframe'); };
    pop.addEventListener('dragstart', function (e) { e.preventDefault(); });
    pop.addEventListener('pointerdown', function (e) {
      if (skipSel && e.target.closest(skipSel)) return;
      if (handleSel && !e.target.closest(handleSel)) return;
      e.preventDefault();
      dragging = true; moved = false; sx = e.clientX; sy = e.clientY;
      var r = pop.getBoundingClientRect(); ox = r.left; oy = r.top;
      if (frame()) frame().style.pointerEvents = 'none';
    });
    window.addEventListener('pointermove', function (e) {
      if (!dragging) return;
      var dx = e.clientX - sx, dy = e.clientY - sy;
      if (Math.abs(dx) + Math.abs(dy) > 5) moved = true;
      if (!moved) return;
      var x = Math.min(Math.max(0, ox + dx), innerWidth - pop.offsetWidth);
      var y = Math.min(Math.max(0, oy + dy), innerHeight - pop.offsetHeight);
      pop.style.left = x + 'px'; pop.style.top = y + 'px'; pop.style.right = 'auto'; pop.style.bottom = 'auto'; pop.style.transform = 'none';
    });
    window.addEventListener('pointerup', function () {
      if (!dragging) return;
      dragging = false;
      if (frame()) frame().style.pointerEvents = '';
      setTimeout(function () { moved = false; }, 50);
    });
    return function () { return moved; };
  }

  function basePop(kind, closeId) {
    var pop = document.createElement('div');
    pop.className = 'rgt-livepop' + (kind === 'yt' ? ' rgt-livepop--yt' : '');
    pop.style.setProperty('--rgt-accent', getComputedStyle(app).getPropertyValue('--rgt-accent') || '#c2570c');
    pop.style.display = liveShown ? '' : 'none';
    pop.addEventListener('click', function (e) {
      if (!e.target.closest('.rgt-livepop-close')) return;
      e.stopPropagation();
      removeLive();
      try { sessionStorage.setItem('rgt_live_closed', closeId); } catch (err) { /* abaikan */ }
    });
    return pop;
  }

  // Ketuk pop-up = buka live layar penuh ("shop" = langsung buka keranjang Live). Selesai menggeser tidak dihitung ketukan.
  function bindPopOpen(pop, wasMoved) {
    pop.addEventListener('click', function (e) {
      var t = e.target.closest('[data-liveopen]');
      if (!t || wasMoved()) return;
      e.preventDefault();
      openLiveFull({ sheet: t.getAttribute('data-liveopen') === 'shop' });
    });
  }

  // Pop-up YouTube Live real-time. Pemutar minimal 200x200 px sesuai ketentuan YouTube.
  // Pop-up kecil seukuran Shopee saat YouTube Live. Pemutar YouTube wajib minimal 200x200 px,
  // jadi pop-up kecil menampilkan cuplikan gambar live (diperbarui tiap menit);
  // video real-time bersuara diputar di layar penuh setelah pop-up diketuk.
  var thumbTimer = null;
  function liveThumb(id) {
    return 'https://i.ytimg.com/vi/' + encodeURIComponent(id) + '/hqdefault_live.jpg?t=' + Math.floor(Date.now() / 60000);
  }
  function mountYouTube(st) {
    var key = 'yt:' + (st.video_id || st.ch), klip = D.store.live_klip || D.store.live_video;
    if (closedKey() === key || liveKind === key) return;
    removeLive();
    var pop = basePop('mp4', key);
    pop.classList.add('rgt-livepop--thumb');
    pop.innerHTML = '<span class="rgt-livepop-badge">LIVE</span>' +
      '<button type="button" class="rgt-livepop-close" aria-label="Tutup pop-up live">&times;</button>' +
      '<button type="button" class="rgt-livepop-media" data-liveopen aria-label="Tonton live: ' + esc(st.title || 'Live Amura') + '">' +
      (st.video_id ? '<img src="' + liveThumb(st.video_id) + '" alt="" draggable="false">' : klip ? '<video src="' + esc(klip) + '" autoplay muted loop playsinline></video>' : '<img src="' + esc(D.store.logo || '') + '" alt="" draggable="false">') + '<span class="rgt-livepop-play" aria-hidden="true"></span></button>' +
      '<button type="button" class="rgt-livepop-cta" data-liveopen="shop"><span class="rgt-bars"><i></i><i></i><i></i></span>Live &rsaquo;</button>';
    document.body.appendChild(pop);
    livePop = pop; liveKind = key; aturPop();
    bindPopOpen(pop, makeDraggable(pop, null, '.rgt-livepop-close, .rgt-livepop-cta'));
    clearInterval(thumbTimer);
    if (st.video_id) thumbTimer = setInterval(function () {
      var im = livePop && liveKind === key && livePop.querySelector('.rgt-livepop-media img');
      if (im && !document.hidden) im.src = liveThumb(st.video_id);
    }, 60000);
  }

  /* ---------- Live layar penuh (tarik header ke bawah) ---------- */
  var liveNow = null;
  function siaran() { return !!liveNow && liveNow.kind === 'yt'; }
  // Di luar jam siaran: jendela yang sama memutar video promo. Tulisan LIVE hanya muncul saat benar-benar siaran.
  var BATANG = '<span class="rgt-bars"><i></i><i></i><i></i></span>';
  // Admin menyalakan tanda LIVE di Sesi Live: jendela bertuliskan LIVE dan membuka link siaran. Mati sendiri saat waktunya habis.
  // Siaran YouTube (t.yt = nomor video atau channel) diputar di dalam website, jadi tidak termasuk tanda yang membuka link luar.
  function tandaNyala() { var t = D.live && D.live.tanda; return t && t.until > now() ? t : null; }
  function tandaLive() { var t = tandaNyala(); return t && !t.yt ? t : null; }
  var tandaJam = 0;
  function tandaYt() {
    var t = tandaNyala(); if (!t || !t.yt) return false;
    var judul = 'Live ' + (D.store.name || 'Amura'), st = /^UC.{22}$/.test(t.yt) ? { ch: t.yt, title: judul } : { video_id: t.yt, title: judul };
    mountYouTube(st); setLiveNow({ kind: 'yt', id: st.video_id || '', ch: st.ch || '', title: judul });
    clearTimeout(tandaJam); tandaJam = setTimeout(mountPromo, Math.min(t.until - now() + 500, 2147483000));
    return true;
  }
  function mountTanda(t) {
    if (liveKind === 'tanda') return;
    removeLive();
    if (closedKey() === 'tanda' + t.until) return;
    var pop = basePop('mp4', 'tanda' + t.until), ke = ' href="' + esc(t.url) + '" target="_blank" rel="noopener"', v = D.store.live_klip || D.store.live_video;
    pop.innerHTML = '<span class="rgt-livepop-badge">LIVE</span><button type="button" class="rgt-livepop-close" aria-label="Tutup pop-up live">&times;</button>' +
      '<a class="rgt-livepop-media"' + ke + ' aria-label="Tonton live ' + esc(D.store.name || '') + '">' + (v ? '<video src="' + esc(v) + '" autoplay muted loop playsinline></video>' : '<img src="' + esc(D.store.logo || '') + '" alt="">') + '</a>' +
      '<a class="rgt-livepop-cta"' + ke + '>' + BATANG + 'Live &rsaquo;</a>';
    document.body.appendChild(pop); livePop = pop; liveKind = 'tanda'; aturPop();
    var geser = makeDraggable(pop, null, '.rgt-livepop-close, .rgt-livepop-cta');
    pop.addEventListener('click', function (e) { if (geser() && e.target.closest('a')) e.preventDefault(); });
    setTimeout(function () { if (liveKind === 'tanda') { removeLive(); mountPromo(); } }, Math.min(t.until - now() + 500, 2147483000));
  }
  function mountPromo() {
    if (tandaYt()) return;
    var tanda = tandaLive(); if (tanda) { setLiveNow(null); mountTanda(tanda); return; }
    if (!D.store.live_video) { removeLive(); setLiveNow(null); return; }
    setLiveNow({ kind: 'mp4', title: D.store.live_judul || D.store.name || 'Amura' });
    if (liveKind === 'promo') return;
    removeLive();
    if (closedKey() === 'promo') return;
    var pop = basePop('mp4', 'promo');
    pop.innerHTML = (siaran() ? '<span class="rgt-livepop-badge">LIVE</span>' : '') + '<button type="button" class="rgt-livepop-close" aria-label="Tutup video">&times;</button>' +
      '<button type="button" class="rgt-livepop-media" data-liveopen aria-label="Tonton video"><video src="' + esc(D.store.live_klip || D.store.live_video) + '" autoplay muted loop playsinline></video></button>' +
      '<button type="button" class="rgt-livepop-cta" data-liveopen>' + BATANG + (siaran() ? 'Live' : 'Tonton') + ' &rsaquo;</button>';
    document.body.appendChild(pop); livePop = pop; liveKind = 'promo'; aturPop();
    bindPopOpen(pop, makeDraggable(pop, null, '.rgt-livepop-close, .rgt-livepop-cta'));
  }
  // { kind: 'yt', id, title } | { kind: 'mp4' } | null
  function setLiveNow(v) {
    var same = JSON.stringify(v) === JSON.stringify(liveNow);
    liveNow = v;
    if (!same) applyPullHint();
    cobaLive(true);
  }
  function applyPullHint() {
    var hint = app.querySelector('.rgt-pull[data-openlive]');
    var layer = app.querySelector('[data-cover-live]');
    if (hint) {
      hint.hidden = !liveNow && !tandaLive();
      hint.lastChild.textContent = siaran() || tandaLive() ? 'Tarik ke bawah untuk membuka Live' : 'Tarik ke bawah untuk menonton';
    }
    if (!layer) return;
    layer.innerHTML = liveNow && liveNow.kind === 'yt' && liveNow.id
      ? '<img src="https://i.ytimg.com/vi/' + encodeURIComponent(liveNow.id) + '/hqdefault_live.jpg" alt="">'
      : (D.store.live_video ? '<video src="' + esc(D.store.live_klip || D.store.live_video) + '" preload="none" muted loop playsinline></video>' : '');
  }

  /* ---------- Sesi Live: layar penuh + keranjang Live ---------- */
  var liveFull = null, liveFullReturn = null, livePinned = (D.live && D.live.pinned) || '';
  var liveCat = 'semua', liveQuery = '';

  function liveProducts() {
    var l = products.filter(function (p) { return p.live && hasPrice(p); });
    if (!l.length) l = products.filter(function (p) { return p.favorite && hasPrice(p); });
    return l.sort(function (a, b) {
      return (a.live_order || 9999) - (b.live_order || 9999) || a.order - b.order;
    });
  }
  function liveFiltered() {
    var q = liveQuery.trim().toLowerCase();
    return liveProducts().filter(function (p) {
      return (liveCat === 'semua' || p.categories.indexOf(liveCat) !== -1) && (!q || p.name.toLowerCase().indexOf(q) !== -1);
    });
  }
  function cartCount() { return cartLines().reduce(function (n, c) { return n + c.qty; }, 0); }

  function pinnedCard() {
    var p = livePinned && bySlug[livePinned];
    if (p && !p.live) p = null;
    // Tayangan bawaan memperagakan Spotless; kalau tidak ada, pakai produk pertama di keranjang tayangan.
    if (!p && !siaran()) p = liveProducts().filter(function (x) { return /spotless radiance/i.test(x.name); })[0] || liveProducts()[0];
    if (!p) return '';
    var price = unitPrice(p, murah(p)), pct = pctJadi(p, murah(p));
    var no = liveProducts().map(function (x) { return x.slug; }).indexOf(p.slug) + 1;
    return '<div class="rgt-lpin" data-lprod="' + esc(p.slug) + '" role="button" tabindex="0" aria-label="Produk yang sedang ditampilkan: ' + esc(p.name) + '">' +
      '<span class="rgt-lpin-img"><img src="' + esc(img(p)) + '" alt="">' + (no ? '<i>' + no + '</i>' : '') + (pct ? '<em>-' + pct + '%</em>' : '') +
      '<span class="rgt-lpin-tag">' + (pct ? 'HEMAT ' + pct + '%' : 'Sedang ditampilkan') + '</span></span><b>' + esc(p.name) + '</b>' +
      '<span class="rgt-lpin-price">' + rp(hargaJadi(price)) + (hargaJadi(price) < price ? I.ticket : '') + '</span>' +
      '<button type="button" class="rgt-lpin-buy" data-lquick="' + esc(p.slug) + '" data-mode="buy">Beli</button></div>';
  }

  function liveRow(p, i) {
    var price = unitPrice(p, murah(p), true), pct = pctJadi(p, murah(p)), hl = hargaLive(p, murah(p));
    if (hl) pct = Math.max(pct, Math.round((1 - hargaJadi(hl) / (origOf(p, murah(p)) || unitPrice(p, murah(p)))) * 100));
    var orig = origOf(p, quick.variant) > price ? origOf(p, quick.variant) : 0;
    var meta = [];
    if (p.rating) meta.push('<span class="rgt-star">★</span>' + Number(p.rating).toFixed(1).replace('.', ','));
    if (p.sold) meta.push(shortNum(p.sold) + ' Terjual');
    return '<li class="rgt-lrow' + (p.slug === livePinned ? ' is-pinned' : '') + '">' +
      '<a class="rgt-lrow-img" href="#/p/' + encodeURIComponent(p.slug) + '" data-lprod="' + esc(p.slug) + '" tabindex="-1" aria-hidden="true"><img src="' + esc(img(p)) + '" alt="" loading="lazy"><i>' + (i + 1) + '</i>' +
      (pct ? '<em>-' + pct + '%</em>' : '') + (p.slug === livePinned ? '<span class="rgt-lrow-on"><span class="rgt-bars"><i></i><i></i><i></i></span>Tampil</span>' : '') + '</a>' +
      '<div class="rgt-lrow-info"><a href="#/p/' + encodeURIComponent(p.slug) + '" data-lprod="' + esc(p.slug) + '" class="rgt-lrow-name">' + esc(p.name) + '</a>' +
      (badgeHtml(p) ? '<div class="rgt-lrow-badges">' + badgeHtml(p) + '</div>' : '') +
      (meta.length ? '<div class="rgt-lrow-meta">' + meta.join(' | ') + '</div>' : '') +
      '<div class="rgt-lrow-foot"><div class="rgt-lrow-price">' + (hl ? '<i class="amr-tlive">Harga Live</i>' : '') + (orig ? '<s>' + rp(orig) + '</s>' : '') + '<b>' + rp(hargaJadi(price)) + tiketHarga(price) + '</b></div>' +
      '<button type="button" class="rgt-lrow-cart" data-lquick="' + esc(p.slug) + '" data-mode="cart" aria-label="Masukkan keranjang: ' + esc(p.name) + '">' + I.cart + '</button>' +
      '<button type="button" class="rgt-lrow-buy" data-lquick="' + esc(p.slug) + '" data-mode="buy">Beli Sekarang</button></div></div></li>';
  }

  function liveSheetHtml() {
    var s = D.store, label = (D.badge_all || '').trim();
    var list = liveProducts();
    var cats = [['semua', 'Semua']];
    (D.categories || []).forEach(function (c) {
      if (list.some(function (p) { return p.categories.indexOf(c.slug) !== -1; })) cats.push([c.slug, c.name]);
    });
    var meta = [];
    if (s.rating) meta.push('<span class="rgt-star">★</span>' + esc(s.rating));
    if (s.followers) meta.push(esc(/[a-z]{3}/.test(s.followers) ? s.followers : s.followers + ' Pengikut'));
    var vouchers = shipVouchers().concat(shopVouchers()).map(function (v) {
      var on = claimed.indexOf(v.code) !== -1;
      return '<div class="rgt-lvch' + (isShip(v) ? ' is-ship' : '') + '"><span class="rgt-lvch-ic">' + (isShip(v) ? I.truck : I.ticket) + '</span>' +
        '<span class="rgt-lvch-txt"><b>' + esc(v.label) + '</b><small>' + (v.min ? 'Min. ' + rp(v.min) : (v.type === 'ongkir_cod' ? 'Bayar COD' : v.type === 'ongkir_tf' ? 'Bayar transfer' : 'Tanpa min.')) + '</small></span>' +
        '<button type="button" data-lclaim="' + esc(v.code) + '"' + (on ? ' disabled' : '') + '>' + (on ? 'Diklaim' : 'Klaim') + '</button></div>';
    }).join('');
    return '<div class="rgt-lsheet-head">' +
      '<div class="rgt-lsheet-store"><b>' + esc(s.name) + '</b>' + (label ? '<em>' + esc(label) + '</em>' : '') + '<small>' + meta.join(' | ') + '</small></div>' +
      '<button type="button" class="rgt-lsheet-ic" data-lsearch aria-label="Cari produk Live">' + I.search + '</button>' +
      '<a class="rgt-lsheet-ic rgt-lsheet-cart" href="#/keranjang" data-lgo aria-label="Keranjang">' + I.cart + '<span data-lcartcount>' + (cartCount() || '') + '</span></a>' +
      '<button type="button" class="rgt-lsheet-ic" data-lsheetclose aria-label="Tutup keranjang Live">&times;</button></div>' +
      '<div class="rgt-lsheet-search" hidden><input type="search" placeholder="Cari produk" aria-label="Cari produk" value="' + esc(liveQuery) + '"></div>' +
      (vouchers ? '<div class="rgt-lvchs">' + vouchers + '</div>' : '') +
      '<div class="rgt-lcats" role="tablist">' + cats.map(function (c) {
        return '<button type="button" role="tab" aria-selected="' + (liveCat === c[0]) + '" data-lcat="' + esc(c[0]) + '">' + esc(c[1]) + '</button>';
      }).join('') + '</div>' +
      '<ul class="rgt-llist" data-llist>' + liveListInner() + '</ul>';
  }
  function liveListInner() {
    var list = liveFiltered();
    return list.length ? list.map(liveRow).join('') : '<li class="rgt-lempty">' + (liveProducts().length ? 'Produk tidak ditemukan.' : 'Belum ada produk yang diatur untuk sesi Live.') + '</li>';
  }

  // Layar live punya alamat sendiri (#/live) dengan halaman toko di belakangnya: tombol Kembali selalu menuju halaman toko.
  var mintaLive = false;
  function diLive() { return parseRoute().parts[0] === 'live'; }
  function cobaLive(pasti) { // pasti: status siaran sudah diketahui
    if (!mintaLive || !liveNow && !pasti) return;
    mintaLive = false;
    if (liveNow) openLiveFull(); else if (diLive()) history.replaceState(null, '', '#/');
  }
  function tutupLive() {
    closeLiveFull();
    if (!diLive()) return;
    if (history.state && history.state.amr === 'live') history.back();
    else location.replace('#/');
  }
  function bukaLive() {
    var t = tandaLive();
    if (t) location.href = t.url; else openLiveFull();
  }
  function openLiveFull(opts) {
    if (!liveNow) return;
    if (liveFull) { if (opts && opts.sheet) openLiveSheet(); return; }
    if (!diLive()) {
      if (parseRoute().parts.length) history.replaceState(history.state, '', '#/');
      history.pushState({ amr: 'live' }, '', '#/live');
    }
    var media = liveNow.kind === 'yt'
      ? '<iframe src="' + (liveNow.id ? 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(liveNow.id) + '?' : 'https://www.youtube.com/embed/live_stream?channel=' + encodeURIComponent(liveNow.ch) + '&') + 'autoplay=1&mute=1&playsinline=1&rel=0&enablejsapi=1&origin=' + encodeURIComponent(location.origin) + '" title="' + esc(liveNow.title || 'Live') +
        '" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>'
      : '<video src="' + esc(D.store.live_video) + '" autoplay loop playsinline></video>';
    liveFullReturn = document.activeElement;
    // Chat YouTube Live (embed resmi; embed_domain harus sama dengan domain situs).
    var chat = liveNow.kind === 'yt' && liveNow.id && D.live && D.live.chat;
    var chatHtml = chat ? '<div class="rgt-liveful-chat" id="rgt-livechat"><iframe src="https://www.youtube.com/live_chat?v=' + encodeURIComponent(liveNow.id) +
      '&embed_domain=' + encodeURIComponent(location.hostname) + '&dark_theme=1" title="Chat live YouTube" loading="lazy"></iframe></div>' : '';
    var n = liveProducts().length;
    var el = document.createElement('div');
    // Chat disembunyikan dulu agar video lega; buka lewat tombol Chat.
    el.className = 'rgt-liveful' + (chat ? ' has-chat chat-off' : '');
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-label', (siaran() ? 'Live ' : 'Video ') + (D.store.name || ''));
    el.style.setProperty('--rgt-accent', getComputedStyle(app).getPropertyValue('--rgt-accent') || '#c2570c');
    var logo = D.store.logo ? '<img src="' + esc(D.store.logo) + '" alt="">' : '<span>' + esc((D.store.name || 'R').charAt(0)) + '</span>';
    var web = !!(D.live && D.live.web);
    if (web) el.classList.add('has-web');
    // Tata letak mengikuti Shopee Live: judul + toko di atas, produk tampil kiri atas, voucher kanan atas,
    // komentar kiri bawah, chip pintasan, lalu bar bawah (tas, komentar, lainnya, bagikan, suka).
    var title = liveNow.title ? liveNow.title : (D.store.name || 'Live');
    var maxV = shopVouchers().reduce(function (m, v) { return Math.max(m, v.type === 'persen' ? (v.max || 0) : v.value); }, 0);
    var ship = shipVouchers().length;
    el.innerHTML = '<div class="rgt-liveful-media">' + media + '</div>' + chatHtml +
      '<div class="rgt-ls-top">' +
        '<div class="rgt-ls-title"><b>' + esc(title) + '</b><button type="button" class="rgt-liveful-x" aria-label="Tutup live">&times;</button></div>' +
        '<div class="rgt-ls-store"><span class="rgt-liveful-logo">' + logo + '</span><span class="rgt-ls-name">' + esc(D.store.name || '') + (web ? '<small class="rgt-lviewers" hidden><b>0</b> Penonton</small>' : '') + '</span>' +
          '<button type="button" class="rgt-ls-follow' + (followed ? ' on' : '') + '" data-lfollow aria-pressed="' + followed + '">' + (followed ? '<span class="rgt-bars"><i></i><i></i><i></i></span>Mengikuti' : '+ Ikuti') + '</button></div>' +
      '</div>' +
      (maxV ? '<button type="button" class="rgt-ls-vbadge" data-lsheetopen aria-label="Lihat voucher"><span>' + (siaran() ? 'LIVE' : 'EKSTRA') + '</span><b>Diskon s.d.<br><strong>' + esc(rbShort(maxV)) + '</strong></b></button>' : '') +
      '<div class="rgt-liveful-pin" data-lpinwrap>' + pinnedCard() + '</div>' +
      (web ? '<ul class="rgt-lcom" aria-live="polite" aria-label="Komentar live"><li class="is-sys"><i>' + I.horn + '</i>Selamat datang di ' + esc(D.store.name || 'Amura') + '!</li>' + (maxV ? '<li class="is-sys is-pin"><i>' + I.ticket + '</i><span><em>Host</em><b>' + esc(D.store.name || 'Amura') + ':</b> Ada Voucher Ekstra s.d. ' + esc(rbShort(maxV)) + ', checkout sekarang!</span></li>' : '') + '</ul>' : '') +
      '<div class="rgt-ls-chips"' + (chat ? '' : ' hidden') + '>' +
        '<button type="button" data-lsheetopen>' + I.ticket + (siaran() ? 'Live Voucher' : 'Voucher Ekstra') + '</button>' +
        '<a href="#/" data-lgo>' + esc((D.store.name || 'Amura').split(' ')[0]) + ' Official</a>' +
        (ship ? '<button type="button" data-lsheetopen>' + I.truck + 'Gratis Ongkir</button>' : '') +
        (chat ? '<button type="button" class="rgt-liveful-chatbtn" aria-controls="rgt-livechat" aria-pressed="false">' + I.chat + 'Chat YouTube</button>' : '') +
      '</div>' +
      '<div class="rgt-liveful-foot">' +
      '<button type="button" class="rgt-lbag" data-lsheetopen aria-label="Daftar produk, ' + n + ' produk">' + I.bag + '<span>' + n + '</span></button>' +
      (web ? '<form class="rgt-lcom-form" novalidate><label class="rgt-sr" for="rgt-lcom-in">Tulis komentar</label>' +
        '<input id="rgt-lcom-in" type="text" maxlength="150" autocomplete="off" enterkeyhint="send" placeholder="Beri Komentar…">' +
        '<input type="text" name="website" tabindex="-1" autocomplete="off" class="rgt-hp" aria-hidden="true">' +
        '<button type="submit" aria-label="Kirim komentar">' + I.send + '</button></form>'
        : '<button type="button" class="rgt-liveful-prod" data-lsheetopen>' + (siaran() ? 'Belanja di Live' : 'Belanja Sekarang') + '</button>') +
      '<button type="button" class="rgt-ls-ic" data-lmore aria-label="Lainnya" aria-expanded="false">' + I.dots + '</button>' +
      '<button type="button" class="rgt-ls-ic" data-lshare aria-label="Bagikan live">' + I.share + '</button>' +
      '<button type="button" class="rgt-ls-ic rgt-ls-like" data-llike aria-label="Suka">' + I.heart + '</button></div>' +
      '<div class="rgt-ls-menu" hidden>' +
        '<a href="#/keranjang" data-lgo>' + I.cart + 'Keranjang belanja <span data-lcartcount>' + (cartCount() || '') + '</span></a>' +
        (D.store.live_url ? '<a href="' + esc(D.store.live_url) + '" target="_blank" rel="noopener">' + I.bolt + 'Tonton di tempat lain</a>' : '') +
        '<a href="#/chat" data-chat>' + I.chat + 'Chat penjual</a>' +
      '</div>' +
      '<div class="rgt-lsheet" role="dialog" aria-label="Keranjang Live" aria-hidden="true"></div>' +
      '<div class="rgt-qsheet" role="dialog" aria-label="Pilih varian dan jumlah" aria-hidden="true"></div>' +
      (web ? '<div class="rgt-qsheet rgt-lname" role="dialog" aria-label="Nama untuk komentar" aria-hidden="true"><button type="button" class="rgt-q-x" data-lnameclose aria-label="Tutup">&times;</button>' +
        '<form class="rgt-lname-form"><label for="rgt-lname-in"><b>Nama kamu di komentar</b><small>Tampil di samping komentarmu. Jangan pakai nama lengkap atau nomor HP.</small></label>' +
        '<input id="rgt-lname-in" type="text" maxlength="24" autocomplete="nickname" placeholder="mis. Dina" required><button type="submit" class="rgt-q-buy">Lanjut kirim</button></form></div>' : '');
    document.body.appendChild(el); jejak('live');
    document.documentElement.classList.add('rgt-noscroll');
    liveFull = el;
    if (livePop) livePop.style.visibility = 'hidden';
    bindLiveFull(el); mulaiHias(el);
    liveSound(el);
    el.querySelector('.rgt-liveful-x').focus();
    requestAnimationFrame(function () { el.classList.add('is-in'); });
    if (opts && opts.sheet) openLiveSheet();
    if (web) startComments(el); else if (siaran()) pollPin();
  }

  /* ---------- Komentar website (seperti Shopee Live) ---------- */
  var comTimer = null, beatTimer = null, comLast = 0, comBusy = false, comPending = '';
  function viewerId() {
    var id = store.get('rgt_vid');
    if (!id) { id = (Date.now().toString(36) + Math.random().toString(36).slice(2, 10)); store.set('rgt_vid', id); }
    return id;
  }
  function renderComments(list) {
    var ul = liveFull && liveFull.querySelector('.rgt-lcom');
    if (!ul) return;
    var fresh = list.filter(function (m) { return m.id > comLast; });
    var wipe = function () { Array.prototype.slice.call(ul.querySelectorAll('li:not(.is-sys)')).forEach(function (x) { x.remove(); }); comLast = 0; };
    if (!fresh.length && list.length && comLast && list[list.length - 1].id < comLast) { wipe(); fresh = list; } // chat dikosongkan host
    if (!list.length && comLast) { wipe(); return; }
    if (!fresh.length) return;
    var atBottom = ul.scrollHeight - ul.scrollTop - ul.clientHeight < 40;
    fresh.forEach(function (m) {
      var li = document.createElement('li');
      li.className = m.h ? 'is-host' : '';
      li.innerHTML = '<b>' + esc(m.n) + (m.h ? ' <i>Host</i>' : '') + '</b> ' + esc(m.x);
      ul.appendChild(li);
      comLast = Math.max(comLast, m.id);
    });
    while (ul.children.length > 40) ul.removeChild(ul.firstChild);
    if (atBottom) ul.scrollTop = ul.scrollHeight;
  }
  function pullComments() {
    if (!liveFull) return;
    var src = D.live.feed ? D.live.feed + '?t=' + Date.now() : '';
    var get = function (u) { return fetch(u, { credentials: 'omit', cache: 'no-store' }).then(function (r) { if (!r.ok) throw r; return r.json(); }); };
    (src ? get(src).catch(function () { return get(D.live.chat_api); }) : get(D.live.chat_api)).then(function (d) {
      if (!d) return;
      renderComments(d.m || []);
      if (typeof d.pinned === 'string') setPinned(d.pinned);
      var vw = liveFull && liveFull.querySelector('.rgt-lviewers');
      if (vw && d.v > 0) { vw.hidden = false; vw.querySelector('b').textContent = shortNum(d.v); }
    }).catch(function () { /* coba lagi */ }).then(function () {
      clearTimeout(comTimer);
      if (liveFull) comTimer = setTimeout(pullComments, document.hidden ? 10000 : 3000);
    });
  }
  function beat() {
    if (!liveFull) return;
    var fd = new FormData(); fd.append('id', viewerId());
    fetch(D.live.viewer, { method: 'POST', body: fd, credentials: 'omit' }).catch(function () { /* abaikan */ });
    beatTimer = setTimeout(beat, 45000);
  }
  function sendComment(text) {
    var name = store.get('rgt_chat_name');
    if (!name) { comPending = text; openNameSheet(); return; }
    if (comBusy) return;
    comBusy = true;
    var form = liveFull.querySelector('.rgt-lcom-form');
    fetch(D.live.chat_api, {
      method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name: name, text: text, website: form.querySelector('.rgt-hp').value })
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); }).then(function (res) {
      if (!res.ok) { toast((res.j && res.j.message) || 'Komentar gagal dikirim.'); return; }
      form.querySelector('#rgt-lcom-in').value = '';
      pullComments();
    }).catch(function () { toast('Komentar gagal dikirim. Cek koneksi.'); }).then(function () { comBusy = false; });
  }
  function openNameSheet() {
    liveFull.classList.add('name-on');
    liveFull.querySelector('.rgt-lname').setAttribute('aria-hidden', 'false');
    liveFull.querySelector('#rgt-lname-in').focus();
  }
  function closeNameSheet() {
    if (!liveFull) return;
    liveFull.classList.remove('name-on');
    liveFull.querySelector('.rgt-lname').setAttribute('aria-hidden', 'true');
  }
  function startComments(el) {
    comLast = 0;
    el.querySelector('.rgt-lcom-form').addEventListener('submit', function (e) {
      e.preventDefault();
      var t = this.querySelector('#rgt-lcom-in').value.trim();
      if (t) sendComment(t);
    });
    el.querySelector('.rgt-lname-form').addEventListener('submit', function (e) {
      e.preventDefault();
      var n = this.querySelector('input').value.trim();
      if (n.length < 2) { toast('Nama minimal 2 huruf.'); return; }
      store.set('rgt_chat_name', n.slice(0, 24));
      closeNameSheet();
      if (comPending) { var t = comPending; comPending = ''; sendComment(t); }
    });
    el.querySelector('[data-lnameclose]').addEventListener('click', closeNameSheet);
    pullComments();
    beat();
  }

  // Video biasa: layar penuh dibuka dari ketukan, jadi suara boleh dinyalakan.
  // YouTube: mulai tanpa suara, karena hanya itu yang boleh jalan otomatis di iPhone. Suaranya dinyalakan otomatis
  // kalau browser mengizinkan; kalau tidak, lewat satu ketukan di tombol suara.
  function liveSound(el) {
    var v = el.querySelector('.rgt-liveful-media video');
    if (v) {
      v.muted = false;
      var pr = v.play();
      if (pr && pr.catch) pr.catch(function () { v.muted = true; v.play(); });
      return;
    }
    var f = el.querySelector('.rgt-liveful-media iframe');
    if (!f) return;
    var apple = /iPhone|iPad|iPod/.test(navigator.userAgent) || navigator.maxTouchPoints > 1 && /Mac/.test(navigator.platform) || /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
    var b = document.createElement('button'), st = null, diam = true, minta = false, coba = false, cek = 0;
    b.type = 'button'; b.className = 'rgt-ls-suara'; b.hidden = true;
    b.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M4 9v6h4l5 4V5L8 9zm12.2.4-1.4 1.4 1.2 1.2-1.2 1.2 1.4 1.4 1.2-1.2 1.2 1.2 1.4-1.4-1.2-1.2 1.2-1.2-1.4-1.4-1.2 1.2z"/></svg>Ketuk untuk suara';
    el.appendChild(b);
    function kirim(o) { try { f.contentWindow.postMessage(JSON.stringify(o), '*'); } catch (e) { /* abaikan */ } }
    function cmd(func, args) { kirim({ event: 'command', func: func, args: args || [] }); }
    function nyalakan() { cmd('unMute'); cmd('setVolume', [100]); cmd('playVideo'); }
    function dengar(e) {
      if (!f.isConnected) { window.removeEventListener('message', dengar); return; }
      if (e.source !== f.contentWindow || !/^https:\/\/www\.youtube(-nocookie)?\.com$/.test(e.origin)) return;
      var d; try { d = JSON.parse(e.data); } catch (x) { return; }
      if (!d) return;
      var n = d.event === 'onStateChange' ? { playerState: d.info } : d.info || {};
      if (typeof n.playerState === 'number') st = n.playerState;
      if (typeof n.muted === 'boolean') diam = n.muted;
      if (st === 1 && diam && !coba && !apple) { coba = true; nyalakan(); periksa(false); }
      if (st === 1) b.hidden = !diam || minta || coba && cek !== 0;
    }
    // Sesudah suara diminta: kalau browser malah menghentikan videonya, jalankan lagi tanpa suara.
    function periksa(ketuk) {
      clearTimeout(cek);
      cek = setTimeout(function () {
        cek = 0; minta = false;
        if (!f.isConnected) return;
        if (st === 2 && ketuk) { b.hidden = true; toast('Ketuk tombol putar di video untuk menyalakan suara'); return; }
        if (st === 2) { cmd('mute'); cmd('playVideo'); }
        b.hidden = !(diam || st === 2);
      }, 1500);
    }
    b.addEventListener('click', function () { minta = true; b.hidden = true; nyalakan(); periksa(true); });
    window.addEventListener('message', dengar);
    f.addEventListener('load', function () {
      [0, 500, 1500, 3000].forEach(function (t) { setTimeout(function () { if (!f.isConnected) return; kirim({ event: 'listening', id: 1 }); if (st !== 1 && st !== 2) { cmd('mute'); cmd('playVideo'); } }, t); });
      setTimeout(function () { if (f.isConnected && st === null) b.hidden = false; }, 3500); // status tidak terbaca: tombolnya tetap disediakan
    });
  }

  function openLiveSheet() {
    if (!liveFull) return;
    var sh = liveFull.querySelector('.rgt-lsheet');
    sh.innerHTML = liveSheetHtml();
    sh.setAttribute('aria-hidden', 'false');
    liveFull.classList.add('sheet-on');
    var c = sh.querySelector('[data-lsheetclose]');
    if (c) c.focus();
  }
  function closeLiveSheet() {
    if (!liveFull) return;
    liveFull.classList.remove('sheet-on');
    liveFull.querySelector('.rgt-lsheet').setAttribute('aria-hidden', 'true');
  }

  var quick = { slug: '', variant: 0, qty: 1, mode: 'cart' };
  function openQuick(slug, mode) {
    var p = bySlug[slug];
    if (!p || !liveFull) return;
    quick = { slug: slug, variant: 0, qty: 1, mode: mode };
    renderQuick();
    liveFull.classList.add('quick-on');
    liveFull.querySelector('.rgt-qsheet').setAttribute('aria-hidden', 'false');
  }
  function renderQuick() {
    var p = bySlug[quick.slug];
    var price = unitPrice(p, quick.variant, true), orig = p.original > price ? p.original : unitPrice(p, quick.variant) > price ? unitPrice(p, quick.variant) : 0;
    var vs = p.variants && p.variants.length ? '<div class="rgt-q-label">Varian</div><div class="rgt-q-vars">' + p.variants.map(function (v, i) {
      return '<button type="button" data-qvar="' + i + '" aria-pressed="' + (i === quick.variant) + '">' + esc(v.name) + '</button>';
    }).join('') + '</div>' : '';
    var max = p.stock == null ? 99 : p.stock;
    liveFull.querySelector('.rgt-qsheet').innerHTML =
      '<button type="button" class="rgt-q-x" data-qclose aria-label="Tutup">&times;</button>' +
      '<div class="rgt-q-top"><img src="' + esc(img(p)) + '" alt=""><div>' + (hargaLive(p, quick.variant) ? '<i class="amr-tlive">Harga Live</i>' : '') + '<b class="rgt-q-price">' + rp(hargaJadi(price)) + tiketHarga(price) + '</b>' + (orig ? ' <s>' + rp(orig) + '</s>' : '') +
      (p.stock != null ? '<small>Stok: ' + p.stock + '</small>' : '') + '<p>' + esc(p.name) + '</p></div></div>' + vs +
      '<div class="rgt-q-row"><span class="rgt-q-label">Jumlah</span><div class="rgt-qty"><button type="button" data-qq="-1" aria-label="Kurangi"' + (quick.qty <= 1 ? ' disabled' : '') + '>−</button><span>' + quick.qty +
      '</span><button type="button" data-qq="1" aria-label="Tambah"' + (quick.qty >= max ? ' disabled' : '') + '>+</button></div></div>' +
      '<div class="rgt-q-actions"><button type="button" class="rgt-q-cart" data-qgo="cart">' + I.cart + 'Masukkan Keranjang</button>' +
      '<button type="button" class="rgt-q-buy" data-qgo="buy">Beli Sekarang</button></div>';
    var go = liveFull.querySelector('[data-qgo="' + quick.mode + '"]');
    if (go) go.focus();
  }
  function closeQuick() {
    if (!liveFull) return;
    liveFull.classList.remove('quick-on');
    liveFull.querySelector('.rgt-qsheet').setAttribute('aria-hidden', 'true');
  }
  function refreshLiveCounts() {
    if (!liveFull) return;
    var n = cartCount();
    Array.prototype.forEach.call(liveFull.querySelectorAll('[data-lcartcount]'), function (x) { x.textContent = n || ''; });
  }

  // Tutup layar penuh tapi biarkan pop-up kecil tetap jalan (mis. saat membuka produk/keranjang).
  // Dari layar live ke halaman lain: halaman itu menggantikan live, jadi Kembali menuju toko.
  function pindahDariLive(ke) { closeLiveFull(); if (ke === '#/') tutupLive(); else location.replace(ke); }

  // Hiasan melayang di kanan bawah. Murni hiasan, tidak mewakili jumlah suka.
  var hiasTimer = null;
  function mulaiHias(el) {
    clearInterval(hiasTimer);
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var ikon = [[I.heart, '#ff4d6d'], [I.ticket, '#c2570c'], [I.heart, '#ffb703'], [I.bag, '#6a8439'], [I.heart, '#ff8fab'], [I.bolt, '#ffd54a']], n = 0;
    hiasTimer = setInterval(function () {
      if (!liveFull || liveFull !== el) { clearInterval(hiasTimer); return; }
      if (document.hidden || el.querySelector('.rgt-lsheet[aria-hidden="false"], .rgt-qsheet[aria-hidden="false"]')) return;
      var x = ikon[n++ % ikon.length], h = document.createElement('span');
      h.className = 'amr-hias'; h.setAttribute('aria-hidden', 'true'); h.innerHTML = x[0]; h.style.background = x[1];
      h.style.setProperty('--dx', (Math.random() * 44 - 30).toFixed(0) + 'px');
      el.appendChild(h); setTimeout(function () { h.remove(); }, 3600);
    }, 750);
  }
  function bindLiveFull(el) {
    el.addEventListener('click', function (e) {
      var t = e.target;
      if (t.closest('.rgt-liveful-x')) { tutupLive(); return; }
      var menu = el.querySelector('.rgt-ls-menu'), mb = el.querySelector('[data-lmore]');
      if (t.closest('[data-lmore]')) { menu.hidden = !menu.hidden; mb.setAttribute('aria-expanded', String(!menu.hidden)); return; }
      if (!menu.hidden && !t.closest('.rgt-ls-menu')) { menu.hidden = true; mb.setAttribute('aria-expanded', 'false'); }
      var fb = t.closest('[data-lfollow]');
      if (fb) {
        followed = !followed; store.set('rgt_follow', followed);
        fb.classList.toggle('on', followed); fb.setAttribute('aria-pressed', String(followed));
        fb.innerHTML = followed ? '<span class="rgt-bars"><i></i><i></i><i></i></span>Mengikuti' : '+ Ikuti';
        toast(followed ? 'Kamu mengikuti toko ini' : 'Berhenti mengikuti');
        return;
      }
      if (t.closest('[data-lshare]')) {
        var url = location.href.split('#')[0] + '#/live';
        var title = (D.store.name || 'Amura') + (siaran() ? ' sedang LIVE' : ': ' + (D.store.live_judul || 'Promo'));
        if (navigator.share) { navigator.share({ title: title, url: url }).catch(function () { /* dibatalkan */ }); }
        else if (navigator.clipboard) { navigator.clipboard.writeText(url).then(function () { toast('Link live disalin'); }); }
        return;
      }
      var lk = t.closest('[data-llike]');
      if (lk) { floatHeart(el, lk); return; }
      var cb = t.closest('.rgt-liveful-chatbtn');
      if (cb) { var off = el.classList.toggle('chat-off'); cb.setAttribute('aria-pressed', String(!off)); return; }
      if (t.closest('[data-lsheetopen]')) { openLiveSheet(); return; }
      if (t.closest('[data-lsheetclose]')) { closeLiveSheet(); return; }
      if (t.closest('[data-qclose]')) { closeQuick(); return; }
      var lq = t.closest('[data-lquick]');
      if (lq) { e.preventDefault(); e.stopPropagation(); openQuick(lq.getAttribute('data-lquick'), lq.getAttribute('data-mode')); return; }
      var lp = t.closest('[data-lprod]');
      if (lp) { e.preventDefault(); var slug = lp.getAttribute('data-lprod'); pindahDariLive('#/p/' + encodeURIComponent(slug)); return; }
      var pergi = t.closest('[data-lgo]');
      if (pergi) { e.preventDefault(); pindahDariLive(pergi.getAttribute('href')); return; }
      if (t.closest('[data-lsearch]')) {
        var box = el.querySelector('.rgt-lsheet-search');
        box.hidden = !box.hidden;
        if (!box.hidden) box.querySelector('input').focus();
        return;
      }
      var cat = t.closest('[data-lcat]');
      if (cat) {
        liveCat = cat.getAttribute('data-lcat');
        Array.prototype.forEach.call(el.querySelectorAll('[data-lcat]'), function (b) { b.setAttribute('aria-selected', String(b === cat)); });
        el.querySelector('[data-llist]').innerHTML = liveListInner();
        return;
      }
      var cl = t.closest('[data-lclaim]');
      if (cl) {
        var code = cl.getAttribute('data-lclaim');
        if (claimed.indexOf(code) === -1) { claimed.push(code); store.set('rgt_claimed', claimed); }
        cl.disabled = true; cl.textContent = 'Diklaim';
        toast('Voucher diklaim. Otomatis dipakai saat checkout.');
        return;
      }
      var qv = t.closest('[data-qvar]');
      if (qv) { quick.variant = +qv.getAttribute('data-qvar'); renderQuick(); return; }
      var qq = t.closest('[data-qq]');
      if (qq) { quick.qty = Math.max(1, quick.qty + (+qq.getAttribute('data-qq'))); renderQuick(); return; }
      var go = t.closest('[data-qgo]');
      if (go) {
        var p = bySlug[quick.slug];
        if (go.getAttribute('data-qgo') === 'buy') {
          var vv = p.variants && p.variants[quick.variant]; jejak('beli', p.slug);
          checkout([{ slug: p.slug, variant: quick.variant, vname: vv ? vv.name : '', qty: quick.qty, on: true, live: true }], true);
          return;
        }
        if (addToCart(p, quick.variant, quick.qty, true) !== false) {
          closeQuick(); refreshLiveCounts(); toast('Ditambahkan ke keranjang');
        }
      }
    });
    el.addEventListener('keydown', function (e) {
      if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.rgt-lpin')) { e.preventDefault(); e.target.click(); }
    });
    var input = el.querySelector('.rgt-lsheet');
    input.addEventListener('input', function (e) {
      if (!e.target.matches('.rgt-lsheet-search input')) return;
      liveQuery = e.target.value;
      el.querySelector('[data-llist]').innerHTML = liveListInner();
    });
  }

  // Hati melayang saat menekan Suka (hanya efek di layar, tidak dihitung).
  function floatHeart(el, btn) {
    var r = btn.getBoundingClientRect(), box = el.getBoundingClientRect();
    var h = document.createElement('span');
    h.className = 'rgt-heart';
    h.innerHTML = I.heart;
    h.style.left = (r.left - box.left + r.width / 2 - 12) + 'px';
    h.style.top = (r.top - box.top - 10) + 'px';
    h.style.setProperty('--dx', (Math.random() * 40 - 20).toFixed(0) + 'px');
    h.style.color = ['#ff4d6d', '#ff8fab', '#ffb703', '#c2570c'][Math.floor(Math.random() * 4)];
    el.appendChild(h);
    setTimeout(function () { h.remove(); }, 1400);
  }

  function setPinned(slug) {
    if (slug === livePinned) return;
    livePinned = slug || '';
    if (!liveFull) return;
    var w = liveFull.querySelector('[data-lpinwrap]');
    if (w) w.innerHTML = pinnedCard();
    var l = liveFull.querySelector('[data-llist]');
    if (l) l.innerHTML = liveListInner();
  }
  // Selama layar live terbuka: cek produk yang di-pin host tiap 20 detik.
  var pinTimer = null;
  function pollPin() {
    clearTimeout(pinTimer);
    if (!liveFull || !D.live || !D.live.endpoint) return;
    pinTimer = setTimeout(function () {
      fetch(D.live.endpoint, { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (st) {
        if (st && typeof st.pinned === 'string') setPinned(st.pinned);
      }).catch(function () { /* coba lagi */ }).then(pollPin);
    }, 20000);
  }

  function closeLiveFull() {
    if (!liveFull) return;
    clearTimeout(pinTimer); clearTimeout(comTimer); clearTimeout(beatTimer);
    liveFull.remove(); liveFull = null;
    document.documentElement.classList.remove('rgt-noscroll');
    if (livePop) livePop.style.visibility = '';
    if (liveFullReturn && liveFullReturn.focus && document.body.contains(liveFullReturn)) liveFullReturn.focus();
  }
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape' || !liveFull) return;
    if (liveFull.classList.contains('name-on')) closeNameSheet();
    else if (liveFull.classList.contains('quick-on')) closeQuick();
    else if (liveFull.classList.contains('sheet-on')) closeLiveSheet();
    else tutupLive();
  });

  // Tarik header ke bawah (saat halaman di paling atas) untuk membuka Live.
  (function pullToLive() {
    var y0 = null, pull = 0, cov = null;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    app.addEventListener('touchstart', function (e) {
      cov = e.target.closest('[data-cover]');
      if (!cov || !liveNow && !tandaLive() || window.pageYOffset > 0 || e.touches.length > 1) { cov = null; return; }
      y0 = e.touches[0].clientY; pull = 0;
      var v = cov.querySelector('[data-cover-live] video');
      if (v) { try { v.play(); } catch (err) { /* abaikan */ } }
    }, { passive: true });
    app.addEventListener('touchmove', function (e) {
      if (!cov || y0 === null) return;
      var dy = e.touches[0].clientY - y0;
      if (dy <= 0) { pull = 0; cov.style.removeProperty('--pull'); return; }
      e.preventDefault();
      pull = Math.min(dy * 0.55, 240);
      cov.classList.add('is-pulling');
      cov.style.setProperty('--pull', pull + 'px');
      cov.style.setProperty('--pull-p', Math.min(1, pull / 140).toFixed(2));
    }, { passive: false });
    function end() {
      if (!cov) return;
      var c = cov, open = pull > 110;
      cov = null; y0 = null; pull = 0;
      c.classList.remove('is-pulling');
      c.style.removeProperty('--pull'); c.style.removeProperty('--pull-p');
      if (open) reduce ? bukaLive() : setTimeout(bukaLive, 120);
    }
    app.addEventListener('touchend', end);
    app.addEventListener('touchcancel', end);
  })();

  // Cek status YouTube Live tiap 60 detik (hanya saat tab terlihat).
  function pollLive() {
    if (document.hidden) { setTimeout(pollLive, 60000); return; }
    fetch(D.live.endpoint, { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (st) {
      if (st && typeof st.pinned === 'string') setPinned(st.pinned);
      if (st && st.live && st.video_id) { mountYouTube(st); setLiveNow({ kind: 'yt', id: st.video_id, title: st.title || '' }); }
      else mountPromo();
    }).catch(function () { /* coba lagi nanti */ }).then(function () { setTimeout(pollLive, 60000); });
  }
  function startLive() {
    if (D.live && D.live.source === 'youtube' && D.live.endpoint) pollLive();
    else mountPromo();
  }
  function setLiveShown(on) { liveShown = on; if (livePop) livePop.style.display = on ? '' : 'none'; }


  /* ---------- detail produk ---------- */
  var detailState = { variant: 0, qty: 1 };

  function barisInfo(icon, isi) { return '<div class="amr-binfo">' + icon + '<span>' + isi + '</span></div>'; }
  function viewDetail(p) {
    var vi = detailState.variant, vs = p.variants || [];
    var price = unitPrice(p, vi), orig = origOf(p, vi), pct = discountPct(p, price, vi);
    var imgs = p.images && p.images.length ? p.images : [placeholder(p.name)];
    var vimg = detailState.pilih && vs[vi] && vs[vi].image;
    if (vimg) imgs = [vimg].concat(imgs.filter(function (u) { return u !== vimg; }));
    var soldOut = p.stock === 0 || !(price > 0), s = D.store;
    var out = '<div class="rgt-detail amr-detail"><nav class="amr-remah" aria-label="Posisi halaman"><a href="#/">Amura</a>' + (catBySlug[p.categories[0]] ? ' › <a href="#/kategori/' + encodeURIComponent(p.categories[0]) + '">' + esc(catBySlug[p.categories[0]].name) + '</a>' : '') + ' › <span>' + esc(p.name) + '</span></nav><div class="amr-atas">' +
      '<button type="button" data-back aria-label="Kembali">' + I.back + '</button><i></i>' +
      '<button type="button" data-bagi aria-label="Bagikan produk">' + I.share + '</button>' +
      '<a class="rgt-cart-btn" href="#/keranjang" aria-label="Keranjang">' + I.cart + '<span class="rgt-cart-count"></span></a></div>' +
      '<div class="rgt-gallery">' + imgs.map(function (src) { return '<img src="' + esc(src) + '" alt="' + esc(p.name) + '">'; }).join('') + '</div>' +
      (imgs.length > 1 ? '<div class="rgt-gallery-count">1/' + imgs.length + '</div>' : '') + '<div class="amr-kanan">';
    if (vs.length) {
      out += '<div class="amr-var"><small>' + vs.length + ' variasi tersedia</small><div>' + vs.map(function (v, i) {
        return '<button type="button" data-variant="' + i + '" aria-pressed="' + (i === vi) + '" aria-label="' + esc(v.name) + '"><img src="' + esc(vimgOf(p, i)) + '" alt=""><span>' + esc(v.name) + '</span></button>';
      }).join('') + '</div></div>';
    }
    if (flashActive(p)) out += '<div class="rgt-flashbar"><span>' + I.bolt + 'FLASH SALE</span><span>Berakhir dalam ' + timerHtml(p.flash_end) + '</span></div>';
    var hlv = hargaLive(p, vi);
    if (hlv) out += '<button type="button" class="amr-hlive" data-openlive><span class="rgt-bars"><i></i><i></i><i></i></span><span>Harga Live <b>' + rp(hargaJadi(hlv)) + '</b></span><span class="amr-hlive-go">Beli dari Live</span></button>';
    // Harga setelah voucher untuk satu barang; hitungannya sama dengan yang dipakai saat checkout.
    var vc = price > 0 ? activeVoucher(price) : null, pot = voucherDiscount(vc, price), nv = price > 0 && !pot && !sudahGabung() ? nextVoucher(price, null) : null;
    var vEnd = vc && vc.until ? Date.parse(vc.until + 'T23:59:59+07:00') : 0;
    out += '<div class="amr-utama">' + (pot ? '<div class="amr-vpita"><span>' + I.ticket + 'Diskon ' + Math.max(1, Math.round(pot / price * 100)) + '%, Hemat ' + esc(rbShort(pot)) + '</span>' + (vEnd ? timerHtml(vEnd) : '') + '</div>' : '') +
      '<div class="amr-harga"><strong>' + (price > 0 ? '<small>Rp</small>' + Math.round(price - pot).toLocaleString('id-ID') : 'Harga segera tersedia') + '</strong>' +
      (pot ? '<i class="amr-dgn">' + I.ticket + 'Dengan Voucher</i>' : '') +
      (pot && p.sold ? '<span>' + shortNum(p.sold) + ' terjual</span>' : '') + (pot ? '<u></u>' : '') + (orig > price ? '<s>' + rp(orig) + '</s>' : '') + (pctJadi(p, vi) ? '<em>-' + pctJadi(p, vi) + '%</em>' : '') +
      (pot ? '<small class="amr-sblm">Sebelum voucher ' + rp(price) + '</small>' : '') + (!pot && p.sold ? '<span>' + shortNum(p.sold) + ' terjual</span>' : '') + '</div>' +
      (pot ? '<p class="amr-vket"><b>Hemat ' + rp(pot) + '</b>Min. belanja ' + rp(vc.min) + (vc.until ? ', s.d. ' + vc.until.split('-').reverse().join('.') : '') + '</p>' : nv ? '<p class="amr-vket ajak">' + I.ticket + 'Tambah belanja ' + rp(nv.min - price) + ' lagi untuk dapat ' + esc(nv.label) + '</p>' : '') +
      '<h1 class="rgt-dname"><i class="amr-resmi">Official</i>' + esc(p.name) + '</h1>' +
      (vs[vi] ? '<p class="amr-pilihan">Variasi: <b>' + esc(vs[vi].name) + '</b></p>' : '') + '</div>';
    var ong = shipVouchers()[0], tr = (D.trust || []).map(function (x) { return esc(x.title); });
    out += '<div class="amr-grup">' + barisInfo(I.truck, 'Ongkir dihitung dari alamatmu saat checkout' + (ong ? '<small>' + esc(ong.label) + (ong.min ? ' min. belanja ' + rp(ong.min) : '') + '</small>' : '')) +
      barisInfo(I.shield, tr.concat(['Pembayaran lewat Midtrans']).join(' • ')) + '</div>';
    if ((D.vouchers || []).length) {
      out += '<div class="amr-grup amr-tiket"><h2>Voucher Ekstra</h2><div class="rgt-hscroll rgt-vouchers">' + D.vouchers.map(function (v) { return voucherCard(v, true); }).join('') + '</div></div>';
    }
    out += '<div class="amr-grup rgt-qty-row amr-dk"><h2>Jumlah</h2>' + qtyControl(detailState.qty, 'd') + (p.stock != null ? '<small>Stok ' + p.stock + '</small>' : '') + '</div>';
    out += '</div>' + productReviews(p);
    out += '<div class="amr-grup amr-toko"><img src="' + esc(s.logo || '') + '" alt=""><div><b>' + esc(s.name) + '</b><small>' + (s.rating ? '<span class="rgt-star">★</span> ' + esc(String(s.rating).replace(',', '.')) + ' | ' : '') + esc(s.followers || '') + '</small></div><a href="#/">Kunjungi Toko</a></div>';
    var rinci = [['Kategori', p.categories.map(function (c) { return catBySlug[c] ? '<a href="#/kategori/' + encodeURIComponent(c) + '">' + esc(catBySlug[c].name) + '</a>' : ''; }).filter(Boolean).join(', ')], ['Stok', p.stock != null ? p.stock.toLocaleString('id-ID') : ''], ['No. BPOM', p.bpom ? esc(p.bpom) : ''], ['Merek', 'Amura']];
    out += '<div class="amr-grup"><h2>Rincian Produk</h2><dl class="amr-rinci">' + rinci.map(function (x) { return x[1] ? '<div><dt>' + x[0] + '</dt><dd>' + x[1] + '</dd></div>' : ''; }).join('') + '</dl></div>';
    out += '<div class="amr-grup amr-desk' + (detailState.buka ? ' buka' : '') + '"><h2>Deskripsi Produk</h2><div class="rgt-desc">' + (p.description || esc(p.excerpt)) + '</div><button type="button" data-desk aria-expanded="' + !!detailState.buka + '">' + (detailState.buka ? 'Tampilkan lebih sedikit' : 'Lihat selengkapnya') + I.down + '</button></div>';
    var inRoutines = routines.filter(function (r) { return r.steps.some(function (st) { return st.product === p.slug; }); });
    if (inRoutines.length) out += '<div class="amr-grup"><h2>Bagian dari Rutinitas</h2>' + inRoutines.map(routineCard).join('') + '</div>';
    var related = products.filter(function (x) { return x.slug !== p.slug && x.categories.some(function (c) { return p.categories.indexOf(c) !== -1; }); }).slice(0, 10);
    if (related.length) out += '<div class="amr-grup amr-serupa"><h2>Kamu Mungkin Juga Suka</h2>' + grid(related) + '</div>';
    out += '<div class="rgt-spacer"></div>' + buyBar(p, price, soldOut) + '</div>';
    return out;
  }

  // Bar bawah halaman produk dan halaman ulasan: chat, keranjang, beli.
  function buyBar(p, price, soldOut) {
    var pot = price > 0 ? voucherDiscount(activeVoucher(price), price) : 0;
    return '<div class="rgt-buybar">' +
      '<a class="rgt-buy-chat" href="#/chat" data-chat="' + esc(p.slug) + '" role="button" aria-label="Chat penjual">' + I.chat2 + '<span>Chat</span></a>' +
      '<button type="button" class="rgt-buy-cart" aria-label="Masukkan keranjang" data-add="' + esc(p.slug) + '"' + (soldOut ? ' disabled' : '') + '>' + I.cartplus + '<span>Keranjang</span></button>' +
      '<button type="button" class="rgt-buy-now" data-buynow="' + esc(p.slug) + '"' + (soldOut ? ' disabled' : '') + '>' + (p.stock === 0 ? 'Stok Habis' : !(price > 0) ? 'Belum Tersedia' : (sudahGabung() ? 'Gabung & Checkout<b>+' + rp(price) + '</b>' : (pot ? 'Beli Dengan Voucher' : 'Beli Sekarang') + '<b>' + rp(price - pot) + '</b>')) + '</button></div>';
  }

  /* ---------- chat pembeli dengan admin ---------- */
  var cs = { d: null, m: [], akhir: 0, t: 0, produk: '', baca: 0, galat: '' };
  function csData() { var x = store.get('amura_chat', null); return x && x.k ? x : null; }
  function csApi(path, b) {
    if (path === '' && window.AmrJejak) b.jejak = window.AmrJejak.token();
    return fetch(D.cs + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b), credentials: 'omit' }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) { var e = new Error(j.message || 'Pesan gagal dikirim. Coba lagi.'); e.kode = r.status; throw e; } return j; });
    });
  }
  function csTerima(m) { (m || []).forEach(function (x) { if (x.id > cs.akhir) { cs.m.push(x); cs.akhir = x.id; } }); }
  var csBaru = 0;
  function csTanda(n) { csBaru = n || 0; document.documentElement.classList.toggle('cs-baru', n > 0); angkaChat(); }
  function angkaChat() { Array.prototype.forEach.call(document.querySelectorAll('.rgt-chat-count'), function (x) { x.textContent = csBaru > 99 ? '99+' : csBaru || ''; x.style.display = csBaru ? '' : 'none'; x.parentNode.setAttribute('aria-label', csBaru ? 'Chat penjual, ' + csBaru + ' pesan baru' : 'Chat penjual'); }); }
  function csProduk(slug, tombol) {
    var p = bySlug[slug]; if (!p) return '';
    var v = murah(p);
    return '<div class="cs-prod"><img src="' + esc(vimgOf(p, v)) + '" alt=""><div><span>' + esc(p.name) + '</span><b>' + rp(hargaJadi(unitPrice(p, v))) + '</b></div>' + (tombol ? '<button type="button" data-cs="lepas" aria-label="Jangan sertakan produk ini">&times;</button>' : '') + '</div>';
  }
  function csJam(t) { var d = new Date(t * 1000), h = new Date(); return (d.toDateString() === h.toDateString() ? '' : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }) + ' ') + ('0' + d.getHours()).slice(-2) + '.' + ('0' + d.getMinutes()).slice(-2); }
  function csIsi() {
    if (!cs.d) return;
    var l = cs.d.querySelector('[data-csl]');
    l.innerHTML = '<p class="cs-ket">' + (akun.data && akun.data.masuk ? 'Tulis pertanyaan Anda di sini. Chat ini tersambung ke akun Anda, jadi bisa dibuka lagi dari perangkat lain setelah masuk.' : 'Tulis pertanyaan Anda di sini. Admin akan membalas di chat ini, jadi buka lagi halaman ini dari perangkat yang sama.') + '</p>' + cs.m.map(function (x) {
      return '<div class="' + (x.d === 'admin' ? 'dia' : 'kita') + '">' + (x.p ? csProduk(x.p) : '') + (x.x ? '<p>' + esc(x.x) + '</p>' : '') + '<small>' + csJam(x.t) + (x.d !== 'admin' && x.id <= cs.baca ? ' · Dibaca' : '') + '</small></div>';
    }).join('');
    l.scrollTop = l.scrollHeight;
    cs.d.querySelector('[data-csp]').innerHTML = cs.produk ? '<small>Ikut terkirim bersama pesan Anda</small>' + csProduk(cs.produk, true) : '';
    cs.d.querySelector('[data-csn]').hidden = !!csData();
  }
  function csGalat(t) { if (!cs.d) return; var e = cs.d.querySelector('[data-cse]'); e.textContent = t || ''; e.hidden = !t; }
  function csBaca() {
    var x = csData(); if (!x || !cs.d || document.hidden) return;
    csApi('/baca', { token: x.k, after: cs.akhir }).then(function (r) {
      var n = cs.m.length, b = cs.baca; csTerima(r.m); cs.baca = r.dibaca || 0; csTanda(0);
      if (cs.m.length !== n || cs.baca !== b) csIsi();
    }).catch(function (e) { if (e.kode === 404) { store.set('amura_chat', null); cs.m = []; cs.akhir = 0; csIsi(); } });
  }
  function csIntip() {
    var x = csData(); if (!x || cs.d || document.hidden) return;
    csApi('/baca', { token: x.k, intip: 1 }).then(function (r) { csTanda(r.baru || 0); }).catch(function () {});
  }
  function csKirim(teks, produk) {
    var x = csData(), d = cs.d, nama = d.querySelector('#cs-nama'), b = d.querySelector('.cs-kirim');
    if (b.disabled) return;
    if (!x && nama.value.trim().length < 2) { csGalat('Isi nama dulu.'); nama.focus(); return; }
    if (!teks && !produk) return;
    b.disabled = true; csGalat('');
    csApi('', { token: x ? x.k : '', name: x ? '' : nama.value.trim(), text: teks, produk: produk || '', after: cs.akhir, website: d.querySelector('[name=website]').value }).then(function (r) {
      if (r.token) { store.set('amura_chat', { k: r.token }); if (akun.data && akun.data.masuk) akunApi('/chat', { k: r.token }).catch(function () {}); }
      csTerima(r.m); var t = d.querySelector('#cs-teks'); if (teks && t.value.trim() === teks) t.value = '';
      if (produk) cs.produk = '';
      csIsi(); if (teks) t.focus();
    }).catch(function (e) {
      if (e.kode === 400 && x && /nama/i.test(e.message)) { store.set('amura_chat', null); csIsi(); csGalat('Chat lama sudah dihapus. Isi nama untuk memulai lagi.'); return; }
      csGalat(e.kode ? e.message : 'Koneksi terputus. Pesan belum terkirim.');
    }).then(function () { b.disabled = false; });
  }
  function bukaChat(slug) {
    if (cs.d) return;
    jejak('chat');
    var rt = parseRoute().parts; if (!slug && rt[0] === 'p') slug = rt[1];
    var d = document.createElement('dialog'), s = D.store; cs.d = d; cs.produk = bySlug[slug] ? slug : '';
    d.className = 'cs-chat'; d.setAttribute('aria-label', 'Chat penjual');
    setTimeout(function () { var nm = d.querySelector('#cs-nama'); if (nm && !nm.value && akun.data && akun.data.nama) nm.value = akun.data.nama; }, 0);
    d.innerHTML = '<header><button type="button" data-cs="tutup" aria-label="Tutup chat">' + I.back + '</button>' + (s.logo ? '<img src="' + esc(s.logo) + '" alt="">' : '') + '<div><b>' + esc(s.name) + '</b><small>Chat dengan admin</small></div></header>' +
      '<div class="cs-l" data-csl role="log" aria-live="polite"></div><div data-csp></div><p class="cs-e" data-cse role="alert" hidden></p>' +
      '<form><div data-csn><label for="cs-nama">Nama Anda</label><input id="cs-nama" maxlength="40" autocomplete="name"></div><input name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="cs-hp">' +
      '<div class="cs-b"><label class="cs-hp" for="cs-teks">Tulis pesan</label><textarea id="cs-teks" rows="1" maxlength="1000" placeholder="Tulis pesan"></textarea><button class="cs-kirim">Kirim</button></div></form>';
    d.addEventListener('click', function (e) {
      if (e.target === d) { d.close(); return; }
      var t = e.target.closest('[data-cs]'); if (!t) return;
      if (t.getAttribute('data-cs') === 'tutup') d.close(); else { cs.produk = ''; csIsi(); d.querySelector('#cs-teks').focus(); }
    });
    var f = d.querySelector('form'), t = d.querySelector('#cs-teks');
    f.addEventListener('submit', function (e) { e.preventDefault(); var x = t.value.trim(); if (x) csKirim(x, cs.produk); });
    t.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(hover:hover)').matches) { e.preventDefault(); f.requestSubmit(); } });
    d.addEventListener('close', function () { clearInterval(cs.t); cs.d = null; d.remove(); });
    document.body.appendChild(d); d.showModal(); csIsi(); csBaca(); cs.t = setInterval(csBaca, 4000);
  }
  document.addEventListener('click', function (e) { var t = e.target.closest('[data-chat]'); if (t) { e.preventDefault(); e.stopPropagation(); bukaChat(t.getAttribute('data-chat')); } }, true);
  setInterval(csIntip, 30000); setTimeout(csIntip, 2500);

  function qtyControl(q, key) {
    return '<div class="rgt-qty" data-qtykey="' + key + '"><button type="button" data-qty="-1" aria-label="Kurangi">−</button><span>' + q + '</span><button type="button" data-qty="1" aria-label="Tambah">+</button></div>';
  }

  function addToCart(p, variant, qty, live) {
    if (!(unitPrice(p, variant) > 0)) { toast('Produk ini belum bisa dibeli'); return false; }
    var vname = p.variants && p.variants[variant] ? p.variants[variant].name : '';
    var line = cart.filter(function (c) { return c.slug === p.slug && c.variant === variant; })[0];
    var max = p.stock == null ? 99 : p.stock;
    if (line) { line.qty = Math.min(max, line.qty + qty); if (live) line.live = true; }
    else cart.push({ slug: p.slug, variant: variant, vname: vname, qty: Math.min(max, qty), on: true, live: !!live });
    saveCart();
    jejak('keranjang', p.slug);
    track('AddToCart', { content_name: p.name, content_ids: [String(p.id)], content_type: 'product', value: unitPrice(p, variant) * qty, currency: 'IDR' });
  }

  /* ---------- panel pilih isi pesanan: Beli langsung ke checkout, Keranjang hanya menambah ---------- */
  function vimgOf(p, i) { var v = p.variants && p.variants[i]; return (v && v.image) || img(p); }
  function buySheet(p, buy) {
    var d = document.createElement('dialog'), st = { v: detailState.variant, q: detailState.qty };
    d.className = 'amr-beli'; d.setAttribute('aria-label', 'Pilih isi pesanan');
    function draw() {
      var price = unitPrice(p, st.v), vs = p.variants || [];
      d.innerHTML = '<header><img src="' + esc(vimgOf(p, st.v)) + '" alt=""><div><b>' + rp(hargaJadi(price)) + tiketHarga(price) + (origOf(p, st.v) > price ? '<s>' + rp(origOf(p, st.v)) + '</s>' : '') + '</b>' + (p.stock != null ? '<small>Stok ' + p.stock + '</small>' : '') + '<small>' + esc(p.name) + '</small></div><button type="button" class="tutup" aria-label="Tutup">&times;</button></header>' +
        (vs.length ? '<ul>' + vs.map(function (v, i) { return '<li><button type="button" data-v="' + i + '" aria-pressed="' + (i === st.v) + '"><img src="' + esc(vimgOf(p, i)) + '" alt=""><span>' + esc(v.name) + '</span><b>' + rp(hargaJadi(unitPrice(p, i))) + '</b></button></li>'; }).join('') + '</ul>' : '') +
        '<div class="jml"><span>Jumlah</span><div><button type="button" data-q="-1" aria-label="Kurangi">−</button><output>' + st.q + '</output><button type="button" data-q="1" aria-label="Tambah">+</button></div></div>' +
        (function (n) { var g = buy && sudahGabung(); if (g) n += jumlahPilih(); var h = buy ? voucherDiscount(activeVoucher(n), n) : 0; return (g ? '<p class="amr-vsheet gab">' + I.cart + '<span>Digabung dengan ' + barisPilih().reduce(function (s, c) { return s + c.qty; }, 0) + ' produk sebelumnya</span><b>' + rp(jumlahPilih()) + '</b></p>' : '') + (h ? '<p class="amr-vsheet asal"><span>Harga sebelum voucher</span><b>' + rp(n) + '</b></p><p class="amr-vsheet">' + I.ticket + '<span>Voucher Ekstra terpasang</span><b>-' + rp(h) + '</b></p>' : '') + '<button type="button" class="ok">' + (buy ? (g ? 'Checkout semua, ' : h ? 'Beli Dengan Voucher, ' : 'Beli, ') : 'Masukkan keranjang, ') + rp(n - h) + '</button>'; })(price * st.q);
    }
    d.addEventListener('click', function (e) {
      if (e.target === d || e.target.closest('.tutup')) { d.close(); return; }
      var v = e.target.closest('[data-v]'), q = e.target.closest('[data-q]'), sel = '';
      if (v) { st.v = +v.getAttribute('data-v'); sel = '[data-v="' + st.v + '"]'; }
      if (q) { st.q = Math.max(1, Math.min(p.stock == null ? 50 : p.stock, st.q + +q.getAttribute('data-q'))); sel = '[data-q="' + q.getAttribute('data-q') + '"]'; }
      if (sel) { draw(); d.querySelector(sel).focus(); return; }
      if (!e.target.closest('.ok')) return;
      if (buy && sudahGabung()) {
        if (addToCart(p, st.v, st.q) !== false) { d.close(); checkout(); }
      } else if (buy) {
        jejak('beli', p.slug);
        track('AddToCart', { content_name: p.name, content_ids: [String(p.id)], content_type: 'product', value: unitPrice(p, st.v) * st.q, currency: 'IDR' });
        checkout([{ slug: p.slug, variant: st.v, qty: st.q, on: true }], true);
      } else if (addToCart(p, st.v, st.q) !== false) { d.close(); toast('Masuk keranjang'); }
    });
    d.addEventListener('close', function () { detailState.variant = st.v; detailState.qty = st.q; d.remove(); render(); });
    draw(); document.body.appendChild(d); d.showModal();
  }

  /* ---------- akun pembeli: link undangan dari CS, sandi, Pesanan Saya ---------- */
  var akun = { tab: 'pesanan', lacak: {} };
  function akunApi(path, b) {
    return fetch(D.akun + path, { method: b ? 'POST' : 'GET', headers: b ? { 'Content-Type': 'application/json', 'X-Amura': '1' } : {}, body: b ? JSON.stringify(b) : undefined, credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) { var e = new Error(j.message || 'Gagal. Coba lagi.'); e.kode = r.status; throw e; } return j; }); });
  }
  function akunMuat() {
    if (akun.muat) return; akun.muat = true;
    akunApi('', null).then(function (d) {
      akun.data = d; akun.muat = false; store.set('amr_akun', d.masuk ? 1 : null);
      if (d.masuk) {
        var x = csData();
        if (x && x.k !== d.cs) akunApi('/chat', { k: x.k }).catch(function () {});
        else if (!x && d.cs) store.set('amura_chat', { k: d.cs });
        try { if (d.alamat && d.alamat.district && d.alamat.district.code && !localStorage.getItem('rgcs_addr')) localStorage.setItem('rgcs_addr', JSON.stringify({ v: 1, name: d.alamat.name, phone: d.alamat.phone, email: d.alamat.email || '', address: d.alamat.address, district: d.alamat.district, cari: d.alamat.district.label })); } catch (e) { /* mode privat */ }
      }
      if (parseRoute().parts[0] === 'akun') render();
    }).catch(function () { akun.muat = false; akun.data = { gagal: true }; if (parseRoute().parts[0] === 'akun') render(); });
  }
  function akunKirim(f) {
    var b = f.querySelector('button[type=submit]'), err = f.querySelector('[data-akunerr]');
    function salah(m) { err.textContent = m; err.hidden = false; }
    err.hidden = true;
    if (f.hasAttribute('data-akunsandi')) {
      var s1 = f.sandi.value, s2 = f.ulang.value;
      if (s1.length < 8) { salah('Sandi minimal 8 huruf atau angka.'); f.sandi.focus(); return; }
      if (s1 !== s2) { salah('Kedua sandi belum sama.'); f.ulang.focus(); return; }
      b.disabled = true;
      akunApi('/sandi', { token: f.getAttribute('data-akunsandi'), sandi: s1 }).then(function () { akun = { tab: 'pesanan', lacak: {} }; store.set('amr_akun', 1); location.replace('#/akun'); toast('Akun siap. Selamat datang!'); })
        .catch(function (e) { b.disabled = false; salah(e.message); });
    } else {
      if (f.phone.value.replace(/\D/g, '').length < 9) { salah('Isi nomor WhatsApp yang dipakai saat belanja.'); f.phone.focus(); return; }
      if (!f.sandi.value) { salah('Isi sandinya.'); f.sandi.focus(); return; }
      b.disabled = true;
      akunApi('/masuk', { phone: f.phone.value, sandi: f.sandi.value }).then(function () { akun = { tab: 'pesanan', lacak: {} }; store.set('amr_akun', 1); render(); })
        .catch(function (e) { b.disabled = false; salah(e.message); });
    }
  }
  function akunLacak(kode) {
    akun.lacak[kode] = { muat: true }; render();
    akunApi('/lacak', { kode: kode }).then(function (d) { akun.lacak[kode] = { r: d.riwayat || [] }; render(); })
      .catch(function (e) { akun.lacak[kode] = { galat: e.message }; render(); });
  }
  function beliLagi(kode) {
    var o = ((akun.data && akun.data.pesanan) || []).filter(function (x) { return x.kode === kode; })[0]; if (!o) return;
    var n = 0, hilang = 0;
    cart.forEach(function (c) { c.on = false; });
    o.items.forEach(function (it) {
      var ok = products.some(function (p) {
        var v = -1;
        (p.variants || []).some(function (y, i) { if (y.rgc_id === it.id) { v = i; return true; } return false; });
        if (v < 0 && p.rgc_id === it.id) v = 0;
        if (v < 0 || p.stock === 0 || !(unitPrice(p, v) > 0)) return false;
        var q = Math.min(it.qty, p.stock == null ? 50 : p.stock);
        var line = cart.filter(function (c) { return c.slug === p.slug && c.variant === v; })[0];
        if (line) { line.qty = Math.max(line.qty, q); line.on = true; }
        else cart.push({ slug: p.slug, variant: v, vname: p.variants && p.variants[v] ? p.variants[v].name : '', qty: q, on: true });
        return true;
      });
      if (ok) n++; else hilang++;
    });
    saveCart();
    if (!n) { toast('Produk di pesanan ini sedang tidak tersedia.'); return; }
    location.hash = '#/keranjang';
    toast(hilang ? n + ' produk masuk keranjang. ' + hilang + ' produk lain sedang tidak tersedia.' : 'Produk masuk keranjang. Silakan checkout.');
  }
  function akunPesanan(o) {
    var lc = akun.lacak[o.kode];
    return '<li class="amr-pesan"><header><div><b>' + esc(o.kode) + '</b><small>' + esc(o.tgl) + '</small></div><span class="amr-st amr-st-' + esc(o.jenis) + '">' + esc(o.status) + '</span></header>' +
      '<ul class="amr-pesan-isi">' + o.items.map(function (it) {
        return '<li>' + (it.foto ? '<img src="' + esc(it.foto) + '" alt="" loading="lazy">' : '<span class="amr-tanpafoto"></span>') + '<span>' + esc(it.nama) + '<small>x' + it.qty + '</small></span><b>' + rp(it.harga * it.qty) + '</b></li>';
      }).join('') + '</ul>' +
      '<p class="amr-pesan-total">Total pesanan' + (o.cod ? ' (bayar di tempat)' : '') + ' <b>' + rp(o.total) + '</b></p>' +
      (o.kurir || o.resi ? '<p class="amr-pesan-kirim">' + I.truck + '<span>' + esc(o.kurir || 'Kurir') + (o.resi ? '<br>Resi <b>' + esc(o.resi) + '</b>' : '<br>Nomor resi muncul setelah paket diserahkan ke kurir.') + '</span>' + (o.resi ? '<button type="button" class="rgt-btn-sm ghost" data-salin="' + esc(o.resi) + '">Salin resi</button>' : '') + '</p>' : '') +
      (lc ? '<div class="amr-lacak" role="status">' + (lc.muat ? 'Mengambil perjalanan paket…' : lc.galat ? esc(lc.galat) : lc.r.length ? '<ol>' + lc.r.map(function (x) { return '<li><small>' + esc(x[0]) + '</small>' + esc(x[1]) + '</li>'; }).join('') + '</ol>' : 'Belum ada perjalanan paket dari kurir. Coba lagi nanti.') + '</div>' : '') +
      '<div class="amr-pesan-aksi">' + (o.lacak && !lc ? '<button type="button" class="rgt-btn-sm ghost" data-lacak="' + esc(o.kode) + '">Lacak paket</button>' : '') +
      '<a class="rgt-btn-sm ghost" href="#/chat" data-chat="">Tanya CS</a><button type="button" class="rgt-btn-sm" data-belilagi="' + esc(o.kode) + '">Beli lagi</button></div></li>';
  }
  function viewAkun(parts) {
    var out = '<div class="amr-akun">';
    if (parts[1] === 'undangan') {
      var tk = parts[2] || '';
      out += header({ title: 'Buat Akun', back: true });
      if (!akun.und || akun.und.tk !== tk) {
        akun.und = { tk: tk }; akunApi('/undangan', { token: tk }).then(function (d) { akun.und = { tk: tk, d: d }; render(); }).catch(function (e) { akun.und = { tk: tk, galat: e.message }; render(); });
      }
      if (!akun.und.d && !akun.und.galat) return out + '<p class="amr-akun-muat" role="status">Memeriksa link…</p></div>';
      if (akun.und.galat) return out + '<div class="amr-akun-kotak"><p>' + esc(akun.und.galat) + '</p><a class="rgt-btn" href="#/chat" data-chat="">Chat CS Amura</a><p><a href="#/akun">Sudah punya akun? Masuk</a></p></div></div>';
      var d = akun.und.d;
      return out + '<form class="amr-akun-kotak" data-akunsandi="' + esc(tk) + '" novalidate><h2>Halo' + (d.nama ? ' Kak ' + esc(d.nama.split(' ')[0]) : '') + '!</h2>' +
        '<p>' + (d.ada ? 'Buat sandi baru' : 'Buat sandi') + ' untuk akun nomor <b>' + esc(d.phone) + '</b>. Setelah itu kamu bisa melacak pesanan dan melihat semua belanjaanmu di Amura.</p>' +
        '<label>Sandi<input type="password" name="sandi" autocomplete="new-password" minlength="8" required></label><label>Ulangi sandi<input type="password" name="ulang" autocomplete="new-password" minlength="8" required></label>' +
        '<button type="button" class="amr-lihat" data-lihatsandi aria-pressed="false">Lihat sandi</button><p class="amr-akun-err" data-akunerr role="alert" hidden></p>' +
        '<button type="submit" class="rgt-btn">Simpan sandi dan masuk</button><small>Minimal 8 huruf atau angka. Masuk berikutnya cukup dengan nomor WhatsApp dan sandi ini.</small></form></div>';
    }
    out += header({ title: 'Akun Saya', back: true });
    if (!akun.data) { akunMuat(); return out + '<p class="amr-akun-muat" role="status">Memuat akun…</p></div>'; }
    var d2 = akun.data;
    if (d2.gagal) { akun.data = null; return out + '<div class="amr-akun-kotak"><p>Akun belum bisa dimuat. Periksa koneksi lalu coba lagi.</p><a class="rgt-btn" href="#/akun">Coba lagi</a></div></div>'; }
    if (!d2.masuk) {
      return out + '<form class="amr-akun-kotak" data-akunmasuk novalidate><h2>Masuk ke Akun Amura</h2><p>Lacak pesanan, lihat alamat, voucher, dan chat dengan admin.</p>' +
        '<label>Nomor WhatsApp<input type="tel" name="phone" inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx" required></label><label>Sandi<input type="password" name="sandi" autocomplete="current-password" required></label>' +
        '<button type="button" class="amr-lihat" data-lihatsandi aria-pressed="false">Lihat sandi</button><p class="amr-akun-err" data-akunerr role="alert" hidden></p><button type="submit" class="rgt-btn">Masuk</button>' +
        '<div class="amr-akun-catat"><b>Belum punya akun atau lupa sandi?</b><p>Akun dibuat lewat link dari CS Amura yang dikirim ke WhatsApp setelah kamu belanja. Minta linknya lewat chat.</p><a class="rgt-btn-sm ghost" href="#/chat" data-chat="">Chat CS Amura</a></div></form></div>';
    }
    var tabs = [['pesanan', 'Pesanan Saya'], ['voucher', 'Voucher'], ['alamat', 'Alamat'], ['chat', 'Chat']];
    out += '<div class="amr-akun-profil"><span class="amr-akun-ava" aria-hidden="true">' + esc((d2.nama || 'A').charAt(0).toUpperCase()) + '</span><div><b>' + esc(d2.nama || 'Pembeli Amura') + '</b><small>' + esc(d2.phone) + '</small></div><button type="button" class="rgt-btn-sm ghost" data-akunkeluar>Keluar</button></div>' +
      '<div class="amr-akun-tab" role="tablist">' + tabs.map(function (x) { return '<button type="button" role="tab" data-akuntab="' + x[0] + '" aria-selected="' + (akun.tab === x[0]) + '">' + x[1] + (x[0] === 'pesanan' && d2.pesanan.length ? ' <i>' + d2.pesanan.length + '</i>' : '') + '</button>'; }).join('') + '</div><div class="amr-akun-isi" role="tabpanel">';
    if (akun.tab === 'voucher') {
      var vs = (D.vouchers || []);
      out += vs.length ? '<p class="amr-akun-ket">Voucher ini terpasang otomatis di keranjang dan checkout kalau syaratnya terpenuhi.</p><div class="rgt-voucher-list">' + vs.map(function (v) { return isShip(v) ? shipCard(v) : voucherCard(v); }).join('') + '</div>' : '<p class="amr-akun-kosong">Belum ada voucher yang berlaku saat ini.</p>';
    } else if (akun.tab === 'alamat') {
      var a = d2.alamat;
      out += a ? '<div class="amr-akun-alamat"><b>' + esc(a.name) + '</b> <span>' + esc(a.phone) + '</span><p>' + esc(a.address) + '<br>' + esc(a.district.label) + '</p><small>Alamat dari pesanan terakhirmu. Terisi otomatis saat checkout di perangkat ini, dan bisa diubah di halaman checkout.</small></div>' : '<p class="amr-akun-kosong">Alamat muncul setelah kamu belanja.</p>';
    } else if (akun.tab === 'chat') {
      out += '<div class="amr-akun-alamat"><p>Riwayat chat dengan admin Amura tersambung ke akunmu, jadi bisa dibuka lagi dari perangkat lain setelah masuk.</p><a class="rgt-btn" href="#/chat" data-chat="">Buka chat</a></div>';
    } else {
      out += d2.pesanan.length ? '<ul class="amr-pesan-list">' + d2.pesanan.map(akunPesanan).join('') + '</ul>' : '<p class="amr-akun-kosong">Belum ada pesanan dengan nomor ini.<br><a class="rgt-btn" href="#/produk">Belanja sekarang</a></p>';
    }
    return out + '</div></div>';
  }

  /* ---------- keranjang ---------- */
  function cartLines() {
    return cart.filter(function (c) { return bySlug[c.slug]; });
  }
  function voucherDiscount(v, subtotal) {
    if (!v || subtotal < v.min) return 0;
    var d = v.type === 'persen' ? subtotal * v.value / 100 : v.value;
    if (v.max) d = Math.min(d, v.max);
    return Math.min(Math.round(d), subtotal);
  }
  function findVoucher(code) { return shopVouchers().filter(function (v) { return v.code === code; })[0]; }
  // Pakai voucher pilihan pembeli kalau memenuhi syarat; kalau tidak, pilih potongan terbesar yang memenuhi.
  function activeVoucher(subtotal) {
    var chosen = findVoucher(chosenVoucher);
    if (chosen && voucherDiscount(chosen, subtotal)) return chosen;
    var best = null, bestD = 0;
    shopVouchers().forEach(function (v) { var d = voucherDiscount(v, subtotal); if (d > bestD) { best = v; bestD = d; } });
    return best;
  }
  function nextVoucher(subtotal, current) {
    var cur = voucherDiscount(current, subtotal);
    return shopVouchers().filter(function (v) { return subtotal < v.min && (v.type === 'persen' ? v.max || v.value : v.value) > cur; })
      .sort(function (a, b) { return a.min - b.min; })[0];
  }

  function viewCart() {
    var lines = cartLines();
    var out = '<div class="rgt-cartpage">' + header({ title: 'Keranjang Saya (' + lines.length + ')', back: true });
    if (!lines.length) {
      return out + '<div class="rgt-empty big">Keranjang masih kosong.<a class="rgt-btn" href="#/produk">Belanja Sekarang</a></div></div>';
    }
    var subtotal = 0, count = 0;
    out += '<div class="rgt-cart-shop"><b>' + esc(D.store.name) + '</b></div>';
    lines.forEach(function (c, i) {
      var p = bySlug[c.slug];
      var price = unitPrice(p, c.variant, c.live);
      if (c.on) { subtotal += price * c.qty; count += c.qty; }
      out += '<div class="rgt-cart-item">' +
        '<label class="rgt-check"><input type="checkbox" aria-label="Pilih ' + esc(p.name) + '" data-toggle="' + i + '"' + (c.on ? ' checked' : '') + '><span></span></label>' +
        '<a href="#/p/' + encodeURIComponent(p.slug) + '" tabindex="-1" aria-hidden="true"><img src="' + esc(vimgOf(p, c.variant)) + '" alt=""></a>' +
        '<div class="rgt-cart-info"><a href="#/p/' + encodeURIComponent(p.slug) + '" class="rgt-cart-name">' + esc(p.name) + '</a>' +
        (c.vname ? '<span class="rgt-cart-var">Varian: ' + esc(c.vname) + '</span>' : '') +
        '<div class="rgt-cart-price">' + (c.live && hargaLive(p, c.variant) ? '<i class="amr-tlive">Harga Live</i>' : '') + '<b>' + rp(price) + '</b>' + (origOf(p, c.variant) > price ? '<s>' + rp(origOf(p, c.variant)) + '</s>' : '') + '</div>' +
        '<div class="rgt-cart-actions">' + qtyControl(c.qty, 'c' + i) + '<button type="button" class="rgt-icon-btn" data-remove="' + i + '" aria-label="Hapus">' + I.trash + '</button></div>' +
        '</div></div>';
    });

    var v = activeVoucher(subtotal);
    var disc = voucherDiscount(v, subtotal);
    var nxt = count ? nextVoucher(subtotal, v) : null;
    if (nxt) out += '<p class="rgt-nudge">' + I.ticket + '<span>Belanja <b>' + rp(nxt.min - subtotal) + '</b> lagi untuk dapat <b>' + esc(nxt.label) + '</b></span></p>';
    if (shopVouchers().length) {
      out += '<div class="rgt-cart-voucher"><div class="rgt-dlabel">' + I.ticket + ' Voucher Ekstra</div><div class="rgt-voucher-pick">' +
        shopVouchers().map(function (x) {
          var ok = subtotal >= x.min;
          return '<button type="button" data-pick="' + esc(x.code) + '" aria-pressed="' + !!(v && x.code === v.code) + '" class="' + (v && x.code === v.code ? 'on ' : '') + (ok ? '' : 'off') + '"' + (ok ? '' : ' disabled') + '>' +
            '<b>' + esc(x.label) + '</b><span>' + (ok ? 'Min. belanja ' + rp(x.min) : 'Kurang ' + rp(x.min - subtotal) + ' lagi') + '</span></button>';
        }).join('') + '</div></div>';
    }
    if (shipVouchers().length) {
      out += '<div class="rgt-cart-voucher"><div class="rgt-dlabel rgt-ship-label">' + I.truck + ' Voucher Gratis Ongkir</div>' +
        '<div class="rgt-ship-list">' + shipVouchers().map(function (x) {
          return '<div><b>' + esc(x.label) + '</b><span>' + (x.type === 'ongkir_cod' ? 'Bayar di tempat (COD)' : 'Bayar transfer / e-wallet') + (x.min ? ' · min. ' + rp(x.min) : '') + '</span></div>';
        }).join('') + '</div><p class="rgt-ship-note">Dipakai otomatis di halaman checkout sesuai metode bayar yang kamu pilih.</p></div>';
    }

    var semua = lines.every(function (c) { return c.on; });
    out += '<div class="rgt-spacer"></div><div class="rgt-checkout-bar">' +
      '<label class="rgt-check rgt-check-all"><input type="checkbox" data-allcart' + (semua ? ' checked' : '') + '><span></span>Semua</label>' +
      '<div class="rgt-total"><span>Total <b>' + rp(subtotal - disc) + '</b></span>' + (disc ? '<small>Hemat ' + rp(disc) + '</small>' : '') + '</div>' +
      '<button type="button" class="rgt-btn" data-checkout' + (count ? '' : ' disabled') + '>Checkout (' + count + ')</button></div></div>';
    return out;
  }

  // only = daftar baris khusus (Beli Sekarang dari Live); keep = jangan kosongkan keranjang setelah pesanan.
  function checkout(only, keep) {
    var lines = only || cartLines().filter(function (c) { return c.on; });
    if (!lines.length) { toast('Pilih produk dulu.'); return; }
    if (!D.checkout_url) { toast('Halaman checkout belum diatur. Hubungi admin.'); return; }
    var map = {}, order = [], missing = [];
    lines.forEach(function (c) {
      var p = bySlug[c.slug];
      var v = p.variants && p.variants[c.variant];
      var id = (v && v.rgc_id) || p.rgc_id;
      if (!id) { missing.push(p.name); return; }
      if (c.live && hargaLive(p, c.variant)) id += '--live';
      if (!map[id]) { map[id] = 0; order.push(id); }
      map[id] += c.qty;
    });
    if (missing.length) { toast('Belum bisa checkout: "' + missing[0].slice(0, 40) + '" belum terhubung ke checkout.'); return; }
    var items = order.map(function (id) { return id + ':' + map[id]; }).join(',');
    var subtotal = lines.reduce(function (s, c) { return s + unitPrice(bySlug[c.slug], c.variant, c.live) * c.qty; }, 0);
    var v = activeVoucher(subtotal);
    var code = v && voucherDiscount(v, subtotal) ? v.code : '';
    var ship = shipVouchers().filter(function (x) { return subtotal >= x.min; }).map(function (x) { return x.code; }).join(',');
    store.set('rgt_checkout', { items: map, voucher: code, ongkir: ship, at: Date.now() });
    var url = D.checkout_url + (D.checkout_url.indexOf('?') === -1 ? '?' : '&') + 'rg_items=' + encodeURIComponent(items) +
      (code ? '&rg_voucher=' + encodeURIComponent(code) : '') +
      (ship ? '&rg_ongkir=' + encodeURIComponent(ship) : '') + (keep ? '&rg_keep=1' : '');
    window.location.href = url;
  }

  /* ---------- jaminan (Original / BPOM / Halal) ---------- */
  function trustStrip(extraCls) {
    var t = D.trust || [];
    if (!t.length) return '';
    var icons = [I.shield, I.badge, I.leaf];
    return '<ul class="rgt-trust ' + (extraCls || '') + '">' + t.map(function (x, i) {
      return '<li>' + icons[i % icons.length] + '<span><b>' + esc(x.title) + '</b>' + (x.text ? '<small>' + esc(x.text) + '</small>' : '') + '</span></li>';
    }).join('') + '</ul>';
  }

  /* ---------- rutinitas ---------- */
  var routines = (D.routines || []).filter(function (r) { return r.steps.some(function (s) { return bySlug[s.product]; }); });
  var routineBySlug = {};
  routines.forEach(function (r) { routineBySlug[r.slug] = r; });
  var concernNames = D.concerns || {};
  var typeNames = D.skin_types || {};

  function routineProducts(r, coreOnly) {
    var seen = {}, list = [];
    r.steps.forEach(function (s) {
      if (coreOnly && !s.core) return;
      var p = bySlug[s.product];
      if (p && !seen[p.slug]) { seen[p.slug] = 1; list.push(p); }
    });
    return list;
  }
  function setTotal(list) { return list.reduce(function (sum, p) { return sum + (hasPrice(p) ? unitPrice(p, 0) : 0); }, 0); }

  function routineCard(r) {
    var list = routineProducts(r);
    var pics = list.slice(0, 4).map(function (p) { return '<img src="' + esc(img(p)) + '" alt="" loading="lazy">'; }).join('');
    return '<a class="rgt-routine-card" href="#/rutinitas/' + encodeURIComponent(r.slug) + '">' +
      '<div class="rgt-routine-pics">' + (r.image ? '<img src="' + esc(r.image) + '" alt="" loading="lazy">' : pics) + '</div>' +
      '<div class="rgt-routine-body"><b>' + esc(r.name) + '</b>' + (r.desc ? '<p>' + esc(r.desc) + '</p>' : '') +
      '<span class="rgt-routine-meta">' + list.length + ' produk' + (setTotal(list) ? ' · ' + rp(setTotal(list)) + (list.some(function (x) { return !hasPrice(x); }) ? '+' : '') : '') + '</span></div></a>';
  }

  function routineSteps(r, coreOnly) {
    var groups = [['pagi', 'Pagi', I.sun], ['malam', 'Malam', I.moon]];
    return groups.map(function (g) {
      var steps = r.steps.filter(function (s) { return (s.time === g[0] || s.time === 'pagi-malam') && (!coreOnly || s.core) && bySlug[s.product]; });
      if (!steps.length) return '';
      return '<div class="rgt-steps"><h3>' + g[2] + g[1] + '</h3><ol>' + steps.map(function (s) {
        var p = bySlug[s.product];
        return '<li><span class="rgt-step-name">' + esc(s.step || 'Langkah') + '</span>' +
          '<a class="rgt-step-prod" href="#/p/' + encodeURIComponent(p.slug) + '"><img src="' + esc(img(p)) + '" alt="" loading="lazy">' +
          '<span><em>' + esc(p.name) + '</em><b>' + (hasPrice(p) ? rp(unitPrice(p, 0)) : 'Harga segera tersedia') + '</b></span></a></li>';
      }).join('') + '</ol></div>';
    }).join('');
  }

  function buySetBar(r, coreOnly) {
    var list = routineProducts(r, coreOnly);
    var buyable = list.filter(hasPrice);
    var note = buyable.length < list.length ? '<small>' + (list.length - buyable.length) + ' produk belum tersedia</small>' : '';
    return '<div class="rgt-spacer"></div><div class="rgt-checkout-bar rgt-setbar">' +
      '<div class="rgt-total">' + (buyable.length ? '<span>' + buyable.length + ' produk <b>' + rp(setTotal(buyable)) + '</b></span>' + note : '<span>Harga segera tersedia</span>') + '</div>' +
      '<button type="button" class="rgt-btn" data-buyset="' + esc(r.slug) + '"' + (coreOnly ? ' data-core="1"' : '') + (buyable.length ? '' : ' disabled') + '>Beli 1 Set</button></div>';
  }

  function viewRoutine(r) {
    var chips = (r.concerns || []).map(function (c) { return concernNames[c] ? '<span>' + esc(concernNames[c]) + '</span>' : ''; }).join('');
    return '<div class="rgt-detail rgt-routine-page">' + header({ title: 'Rutinitas', back: true }) +
      '<div class="rgt-dblock rgt-routine-hero"><h1>' + esc(r.name) + '</h1>' + (r.desc ? '<p>' + esc(r.desc) + '</p>' : '') +
      (chips ? '<div class="rgt-tags">' + chips + '</div>' : '') + '</div>' +
      '<div class="rgt-dblock">' + routineSteps(r) + '<p class="rgt-fine">Gunakan sunscreen setiap pagi. Untuk produk eksfoliasi atau peeling, mulai 2–3x seminggu.</p></div>' +
      buySetBar(r) + '</div>';
  }

  function quizCta() {
    var last = store.get('rgt_quiz', null);
    var lastR = last && routineBySlug[last.routine];
    return '<a class="rgt-quiz-cta" href="' + (lastR ? '#/kuis/hasil' : '#/kuis') + '">' +
      '<span class="rgt-quiz-ico">' + I.spark + '</span>' +
      '<span class="rgt-quiz-text"><b>' + (lastR ? 'Rekomendasi untukmu: ' + esc(lastR.name) : 'Cek kulitmu dalam 1 menit') + '</b>' +
      '<small>' + (lastR ? 'Ulangi kuis kulit kapan saja' : '5 pertanyaan singkat, dapat rekomendasi rutinitas yang cocok') + '</small></span>' +
      '<span class="rgt-quiz-go">' + (lastR ? 'Lihat' : 'Mulai') + I.chev + '</span></a>';
  }

  function viewRutinitas() {
    var out = '<div class="rgt-pad rgt-routine-list">' + quizCta();
    out += routines.length ? routines.map(routineCard).join('') : '<div class="rgt-empty">Belum ada rutinitas.</div>';
    return out + '</div>';
  }

  /* ---------- kuis kulit ---------- */
  var QUIZ = [
    { key: 'type', q: 'Apa jenis kulitmu?', hint: 'Perhatikan kulit 1–2 jam setelah cuci muka.', opts: [
      ['berminyak', 'Berminyak', 'Mengilap di seluruh wajah'], ['kering', 'Kering', 'Terasa ketarik, kadang mengelupas'],
      ['kombinasi', 'Kombinasi', 'Berminyak di dahi, hidung, dagu'], ['normal', 'Normal', 'Seimbang, jarang bermasalah'],
      ['sensitif', 'Sensitif', 'Mudah merah atau perih']] },
    { key: 'concerns', q: 'Apa masalah kulit utamamu?', hint: 'Pilih maksimal 2.', multi: 2, opts: Object.keys(concernNames).map(function (k) { return [k, concernNames[k], '']; }) },
    { key: 'sun', q: 'Seberapa sering kamu beraktivitas di luar ruangan?', opts: [
      ['jarang', 'Jarang', 'Lebih banyak di dalam ruangan'], ['kadang', 'Kadang-kadang', 'Beberapa kali seminggu'], ['sering', 'Sering', 'Hampir setiap hari kena matahari']] },
    { key: 'irritate', q: 'Apakah kulitmu mudah iritasi dengan produk baru?', opts: [
      ['ya', 'Ya, cukup sering', 'Muncul merah, gatal atau beruntusan'], ['tidak', 'Jarang / tidak', 'Kulit cepat menyesuaikan']] },
    { key: 'routine', q: 'Rutinitas seperti apa yang kamu mau?', opts: [
      ['simpel', 'Simpel', '2–3 langkah inti saja'], ['lengkap', 'Lengkap', 'Pagi & malam, hasil lebih maksimal']] }
  ];
  var quiz = { i: 0, a: {} };

  function viewQuiz() {
    var q = QUIZ[quiz.i];
    var sel = quiz.a[q.key] || (q.multi ? [] : '');
    var out = '<div class="rgt-detail rgt-quiz">' + header({ title: 'Kuis Kulit', back: true }) +
      '<div class="rgt-quiz-progress" role="progressbar" aria-label="Progres kuis" aria-valuemin="1" aria-valuemax="' + QUIZ.length + '" aria-valuenow="' + (quiz.i + 1) + '"><i style="width:' + ((quiz.i + 1) / QUIZ.length * 100) + '%"></i></div>' +
      '<div class="rgt-quiz-body"><span class="rgt-quiz-step">Pertanyaan ' + (quiz.i + 1) + ' dari ' + QUIZ.length + '</span>' +
      '<h2 id="rgt-quiz-q">' + esc(q.q) + '</h2>' + (q.hint ? '<p>' + esc(q.hint) + '</p>' : '') +
      '<div class="rgt-quiz-opts" role="group" aria-labelledby="rgt-quiz-q">' + q.opts.map(function (o) {
        var on = q.multi ? sel.indexOf(o[0]) !== -1 : sel === o[0];
        return '<button type="button" data-quiz-opt="' + esc(o[0]) + '" aria-pressed="' + on + '" class="' + (on ? 'on' : '') + '"><b>' + esc(o[1]) + '</b>' + (o[2] ? '<small>' + esc(o[2]) + '</small>' : '') + '<i class="rgt-quiz-check">' + I.tick + '</i></button>';
      }).join('') + '</div></div>' +
      '<div class="rgt-spacer"></div><div class="rgt-checkout-bar rgt-quiz-nav">' +
      (quiz.i > 0 ? '<button type="button" class="rgt-btn-ghost" data-quiz-prev>Kembali</button>' : '<span></span>') +
      (q.multi ? '<button type="button" class="rgt-btn" data-quiz-next' + (sel.length ? '' : ' disabled') + '>' + (quiz.i === QUIZ.length - 1 ? 'Lihat Hasil' : 'Lanjut') + '</button>' : '') +
      '</div></div>';
    return out;
  }

  // Skor sesuai panduan FAQ product knowledge: masalah utama paling menentukan,
  // jenis kulit dan kulit mudah iritasi menjadi penguat.
  function scoreRoutine(r, a) {
    var s = 0;
    (a.concerns || []).forEach(function (c, i) {
      var at = r.concerns.indexOf(c);
      if (at !== -1) s += (at === 0 ? 4 : 3) - i * 0.5;
    });
    if (r.types.indexOf(a.type) !== -1) s += 2;
    else if (!r.types.length) s += 1;
    if ((a.irritate === 'ya' || a.type === 'sensitif') && r.concerns.indexOf('barrier') !== -1) s += 3;
    return s;
  }

  // Sunscreen yang cocok menurut jenis kulit (product knowledge).
  function findProduct(part) {
    part = part.toLowerCase();
    return products.filter(function (p) { return p.name.toLowerCase().indexOf(part) !== -1; })[0];
  }
  function sunscreenFor(a) {
    if (a.type === 'berminyak') return { p: findProduct('Instant Tone-Up'), why: 'semi-matte dan membantu menyerap minyak berlebih' };
    if (a.type === 'kering' || a.type === 'sensitif' || (a.concerns || []).indexOf('jerawat') !== -1) return { p: findProduct('Physical Sunscreen'), why: 'physical sunscreen yang melembapkan dan menenangkan' };
    return { p: findProduct('Luxury Glow Up'), why: 'ringan untuk semua jenis kulit dengan finish healthy glow' };
  }

  function finishQuiz() {
    var ranked = routines.map(function (r) { return { r: r, s: scoreRoutine(r, quiz.a) }; })
      .sort(function (x, y) { return y.s - x.s; });
    var res = { answers: quiz.a, routine: ranked[0] ? ranked[0].r.slug : '', alt: ranked[1] ? ranked[1].r.slug : '', at: Date.now() };
    store.set('rgt_quiz', res);
    location.hash = '#/kuis/hasil';
  }

  function viewQuizResult() {
    var res = store.get('rgt_quiz', null);
    if (!res) { quiz = { i: 0, a: {} }; return viewQuiz(); }
    var a = res.answers || {};
    var r = routineBySlug[res.routine];
    var simple = a.routine === 'simpel';
    var chips = [typeNames[a.type] ? 'Kulit ' + typeNames[a.type].toLowerCase() : ''].concat((a.concerns || []).map(function (c) { return concernNames[c]; })).filter(Boolean);
    var out = '<div class="rgt-detail rgt-quiz-result">' + header({ title: 'Hasil Kuis Kulit', back: true }) +
      '<div class="rgt-dblock rgt-result-hero"><span class="rgt-quiz-ico">' + I.spark + '</span><small>Profil kulitmu</small>' +
      '<div class="rgt-tags">' + chips.map(function (c) { return '<span>' + esc(c) + '</span>'; }).join('') + '</div></div>';
    if (!r) {
      out += '<div class="rgt-dblock"><p>Rutinitas belum tersedia. Lihat produk terlaris kami dulu ya.</p></div>' + section('Produk Terlaris', '#/produk?sort=terlaris', hscroll(products.slice().sort(urutTerlaris).slice(0, 6), true)) + '</div>';
      return out;
    }
    out += '<div class="rgt-dblock"><small class="rgt-eyebrow">Rekomendasi untukmu</small><h2 class="rgt-result-title">' + esc(r.name) + '</h2>' +
      (r.desc ? '<p class="rgt-result-desc">' + esc(r.desc) + '</p>' : '') +
      (simple ? '<p class="rgt-fine">Versi simpel: hanya langkah inti.</p>' : '') + routineSteps(r, simple) + '</div>';
    var tips = [];
    if (a.sun === 'sering') tips.push('Kamu sering di luar ruangan: pakai sunscreen tiap pagi dan ulangi setiap 2–3 jam.');
    if (a.irritate === 'ya' || a.type === 'sensitif') tips.push('Kulitmu mudah iritasi: coba produk baru satu per satu, oleskan dulu di belakang telinga sebelum ke wajah, dan jangan pakai peeling di malam yang sama dengan serum aktif.');
    tips.push('Hasil kuis ini rekomendasi umum, bukan diagnosis. Bila ada iritasi berat atau jerawat meradang, konsultasikan ke dokter kulit.');
    out += '<div class="rgt-dblock"><div class="rgt-dlabel">Tips untukmu</div><ul class="rgt-tips">' + tips.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul></div>';
    var sun = sunscreenFor(a);
    if (sun.p && r.steps.every(function (st) { return st.product !== sun.p.slug; })) {
      out += '<div class="rgt-dblock"><div class="rgt-dlabel">' + I.sun + ' Sunscreen yang cocok</div><p class="rgt-fine rgt-sun-why">Untuk kulitmu: ' + esc(sun.why) + '.</p>' +
        '<a class="rgt-step-prod" href="#/p/' + encodeURIComponent(sun.p.slug) + '"><img src="' + esc(img(sun.p)) + '" alt="" loading="lazy"><span><em>' + esc(sun.p.name) + '</em><b>' + (hasPrice(sun.p) ? rp(unitPrice(sun.p, 0)) : 'Harga segera tersedia') + '</b></span></a></div>';
    }
    var alt = routineBySlug[res.alt];
    if (alt) out += '<div class="rgt-dblock"><div class="rgt-dlabel">Alternatif</div>' + routineCard(alt) + '</div>';
    out += '<div class="rgt-dblock rgt-center"><button type="button" class="rgt-btn-ghost" data-quiz-restart>Ulangi Kuis</button></div>';
    return out + buySetBar(r, simple) + '</div>';
  }

  /* ---------- ulasan ---------- */
  // Nama marketplace tidak ditampilkan di label toko. Tulisan pembeli sendiri tidak diubah.
  function tanpaPasar(t) { return String(t || '').replace(/\s*(di\s+)?(shopee|tiktok(\s+shop)?)/gi, '').trim(); }
  function rapikanUlasan(l) {
    return (l || []).filter(function (x) { return bySlug[x.product]; }).map(function (x) { x.text = x.text || ''; x.photos = x.photos || []; x.rinci = x.rinci || []; x.variant = x.variant || ''; return x; });
  }
  var reviews = rapikanUlasan(D.reviews);
  // Halaman membawa ulasan terbaik tiap produk dan jumlahnya. Sisanya dimuat saat halaman ulasan dibuka ('' = seluruh toko).
  var ulN = D.ulasan_n || {}, ulMuat = {};
  function ulJumlah(k) { return Object.keys(ulN).filter(function (s) { return bySlug[s] && (!k || s === k); }).reduce(function (a, s) { a.n += ulN[s].n; a.f += ulN[s].f; a.b += ulN[s].b; return a; }, { n: 0, f: 0, b: 0 }); }
  var ulTahan = false; // yang gagal dicoba lagi saat halamannya dibuka atau disaring, bukan oleh muat ulang tampilannya sendiri
  function ulAmbil(k) {
    if (ulTahan) return;
    if (ulMuat[''] === 'ok' || ulMuat[k] === 'ok' || ulMuat[k] === 'muat' || !D.ulasan_api) return;
    var ada = reviews.filter(function (rv) { return !k || rv.product === k; }).length;
    if (ulJumlah(k).n <= ada) { ulMuat[k] = 'ok'; return; }
    ulMuat[k] = 'muat';
    fetch(D.ulasan_api + (k ? (D.ulasan_api.indexOf('?') === -1 ? '?' : '&') + 'produk=' + encodeURIComponent(k) : '')).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (l) {
      var punya = {}; reviews.forEach(function (rv) { punya[rv.id] = 1; });
      rapikanUlasan(l).forEach(function (rv) { if (!punya[rv.id]) reviews.push(rv); });
      ulMuat[k] = 'ok';
    }).catch(function () { ulMuat[k] = 'gagal'; }).then(function () { if (parseRoute().parts[0] !== 'ulasan') return; ulTahan = true; rerenderKeep(); ulTahan = false; });
  }
  var reviewState = {}, ruteUlasan = '';

  var BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
  function tglUlasan(t) { var a = String(t || '').split('-'); return a.length === 3 ? a[2] + ' ' + BLN[a[1] - 1] + ' ' + a[0] : ''; }
  // asing = ulasan milik produk lain: nama produknya selalu ditulis.
  function reviewItem(rv, asing) {
    var idx = reviews.indexOf(rv), p = bySlug[rv.product], n = rv.photos.length;
    return '<li class="rgt-review amr-ul">' +
      (asing === true && p ? '<a class="amr-ul-p" href="#/ulasan/' + encodeURIComponent(p.slug) + '"><img src="' + esc(img(p)) + '" alt=""><span>Ulasan untuk <b>' + esc(p.name) + '</b></span></a>' : '') +
      '<div class="rgt-review-head"><span class="rgt-avatar" aria-hidden="true">' + esc((rv.name || '?').charAt(0).toUpperCase()) + '</span><b>' + esc(tanpaPasar(rv.name)) + '</b>' +
      '</div>' +
      '<span class="rgt-stars" role="img" aria-label="Rating ' + rv.rating + ' dari 5">' + starRow(rv.rating) + '</span>' +
      (rv.variant ? '<small class="amr-ul-v">Variasi: ' + esc(rv.variant) + '</small>' : '') + (rv.skin ? '<small class="amr-ul-v">' + esc(rv.skin) + '</small>' : '') +
      (rv.text ? '<p>' + esc(rv.text).replace(/\n/g, '<br>') + '</p>' : '') +
      ((rv.rinci || []).length ? '<dl>' + rv.rinci.map(function (x) { return '<div><dt>' + esc(x[0]) + ':</dt> <dd>' + esc(x[1]) + '</dd></div>'; }).join('') + '</dl>' : '') +
      (n ? '<div class="amr-ul-f n' + Math.min(n, 4) + '">' + rv.photos.slice(0, 4).map(function (ph, j) {
        return '<button type="button" data-lightbox="' + idx + ':' + j + '" aria-label="Lihat foto ulasan ' + (j + 1) + '"><img src="' + esc(ph) + '" alt="" loading="lazy">' + (j === 3 && n > 4 ? '<i>+' + (n - 4) + '</i>' : '') + '</button>';
      }).join('') + '</div>' : '') +
      (rv.tgl || rv.bantu ? '<div class="amr-ul-b"><span>' + tglUlasan(rv.tgl) + '</span>' + (rv.bantu ? '<span>Membantu (' + rv.bantu + ')</span>' : '') + '</div>' : '') +
      (rv.balas ? '<div class="amr-ul-r"><b>Respon Penjual:</b> ' + esc(rv.balas) + '</div>' : '') + '</li>';
  }
  function starRow(n) {
    var s = '';
    for (var i = 1; i <= 5; i++) s += '<i class="' + (i <= n ? 'on' : '') + '">★</i>';
    return s;
  }

  // Terbaik di atas: bintang tertinggi, lalu yang paling membantu, ada fotonya, tulisannya lengkap, dan terbaru.
  function urutUlasan(l) {
    var isi = function (rv) { return Math.floor(Math.min((rv.text || '').length + (rv.rinci || []).join('').length, 200) / 40); };
    return l.slice().sort(function (a, b) { return b.rating - a.rating || (b.bantu || 0) - (a.bantu || 0) || (b.photos.length ? 1 : 0) - (a.photos.length ? 1 : 0) || isi(b) - isi(a) || (b.tgl || '').localeCompare(a.tgl || ''); });
  }
  function ulasanProduk(p) { return urutUlasan(reviews.filter(function (rv) { return rv.product === p.slug; })); }
  // Ulasan produk lain di toko, yang sekategori didahulukan.
  function ulasanLain(p) {
    var sama = function (rv) { var q = bySlug[rv.product]; return q && q.categories.some(function (c) { return p.categories.indexOf(c) !== -1; }) ? 1 : 0; };
    return urutUlasan(reviews.filter(function (rv) { return rv.product !== p.slug && bySlug[rv.product]; })).sort(function (a, b) { return sama(b) - sama(a); });
  }
  /* Penilaian dari TikTok Shop: ringkasan dan 3 contoh ikut di halaman, sisanya dimuat saat halaman ulasan dibuka. */
  var TT = D.ulasan_tt || {}, ttIsi = {}, TT_PER = 20;
  function ttBaris(slug, l) { return l.map(function (x) { return { name: 'Pembeli', rating: x[0], tgl: x[1], text: x[2], photos: [], rinci: [], product: slug, variant: '', source: 'TikTok Shop' }; }); }
  function ttJumlah(t) { return t.b.reduce(function (a, n) { return a + n; }, 0); }
  function ttRata(t) { return t.b.reduce(function (a, n, i) { return a + n * (i + 1); }, 0) / ttJumlah(t); }
  function koma(n) { return n.toFixed(1).replace('.', ','); }
  function ttMuat(p) {
    var t = TT[p.slug];
    if (!t || !t.f || ttIsi[p.slug]) return;
    ttIsi[p.slug] = { muat: true, l: ttBaris(p.slug, t.c) };
    fetch(t.f).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (l) { ttIsi[p.slug] = { l: ttBaris(p.slug, l) }; }).catch(function () { ttIsi[p.slug] = { gagal: true, l: ttBaris(p.slug, t.c) }; })
      .then(function () { if (ruteUlasan === 'ulasan/' + p.slug && lastRoute.indexOf('ulasan/' + p.slug) !== -1) rerenderKeep(); });
  }
  // Cuplikan tiap produk untuk tab Penilaian Toko. Produk kembar yang memakai file sama hanya sekali.
  function ttToko() {
    var ada = {}, out = [];
    for (var k = 0; k < 3; k++) Object.keys(TT).forEach(function (s) { var t = TT[s], x = t.c[k]; if (x && bySlug[s] && !ada[t.f + k]) { ada[t.f + k] = 1; out.push(ttBaris(s, [x])[0]); } });
    return out;
  }
  function ttRingkas(p) {
    var t = TT[p.slug]; if (!t) return '';
    var n = ttJumlah(t);
    return '<div class="amr-tt"><div><strong>' + n.toLocaleString('id-ID') + '</strong><small>penilaian<br>pembeli</small></div><ul>' + [5, 4, 3, 2, 1].map(function (b) {
      var j = t.b[b - 1]; return '<li><span>' + b + ' ★</span><i><b style="width:' + (j / n * 100).toFixed(1) + '%"></b></i><span>' + j.toLocaleString('id-ID') + '</span></li>';
    }).join('') + '</ul></div>';
  }
  function productReviews(p) {
    var tt = TT[p.slug], asli = ulasanProduk(p), lain = ulasanLain(p), info = (D.ulasan_info || {})[p.slug] || {};
    var list = asli.slice(0, 2).concat(tt ? ttBaris(p.slug, tt.c).slice(0, asli.length ? 1 : 2) : []), total = Math.max(asli.length, ulJumlah(p.slug).n) + (tt ? tt.n : 0);
    if (!list.length && !p.rating && !tt && !lain.length) return '';
    var avg = p.rating || (tt ? ttRata(tt) : ulN[p.slug] ? ulN[p.slug].r : 0);
    var url = '#/ulasan/' + encodeURIComponent(p.slug);
    var foto = [], jml = ulJumlah(p.slug); asli.forEach(function (rv) { rv.photos.forEach(function (ph, j) { foto.push([reviews.indexOf(rv) + ':' + j, ph]); }); });
    var out = '<div class="amr-grup" id="rgt-reviews">' +
      (avg ? '<a class="amr-nilai-kepala" href="' + url + '"><strong>' + avg.toFixed(1) + '</strong><span class="rgt-star">★</span><h2>Penilaian Produk' + (info.jumlah ? ' <small>(' + esc(info.jumlah) + ')</small>' : '') + '</h2>' + I.chev + '</a>' : '') +
      '';
    if ((info.rangkum || []).length || foto.length) {
      out += '<div class="amr-rangkum"><b>' + ((info.rangkum || []).length ? 'Rangkuman Penilaian' : 'Foto Pembeli') + '</b>' +
        ((info.rangkum || []).length ? '<ul>' + info.rangkum.map(function (x) { return '<li><b>' + esc(x[0]) + ':</b> ' + esc(x[1]) + '</li>'; }).join('') + '</ul>' : '') +
        (foto.length ? '<div>' + foto.slice(0, 3).map(function (f, k) { return k === 2 && jml.f > 3 ? '<a href="' + url + '" aria-label="Lihat semua foto ulasan"><img src="' + esc(f[1]) + '" alt="" loading="lazy"><i>+' + (jml.f - 3) + '</i></a>' : '<button type="button" data-lightbox="' + f[0] + '" aria-label="Lihat foto ulasan"><img src="' + esc(f[1]) + '" alt="" loading="lazy"></button>'; }).join('') + '</div>' : '') + '</div>';
    }
    if (list.length) {
      out += '<ul class="rgt-review-list">' + list.map(function (rv) { return reviewItem(rv); }).join('') + '</ul><a class="amr-semua" href="' + url + '">Lihat semua ulasan (' + total.toLocaleString('id-ID') + ') ' + I.chev + '</a>';
    } else {
      out += '<p class="amr-asal">Belum ada ulasan tertulis untuk produk ini.</p>';
      if (lain.length) out += '<h3 class="amr-ul-j">Penilaian produk lain di toko ini</h3><ul class="rgt-review-list">' + lain.slice(0, 3).map(function (rv) { return reviewItem(rv, true); }).join('') + '</ul><a class="amr-semua" href="' + url + '/toko">Lihat semua ulasan toko (' + ulJumlah('').n.toLocaleString('id-ID') + ') ' + I.chev + '</a>';
    }
    // Paket yang berisi produk lain: ulasan produk itu ditampilkan dengan labelnya sendiri.
    var isiPaket = (info.paket || []).map(function (k) { return bySlug[k]; }).filter(function (q) { return q && ulasanProduk(q).length; });
    if (isiPaket.length) out += '<h3 class="amr-ul-j">Ulasan produk yang ada di pilihan paket ini</h3>' + isiPaket.map(function (q) {
      var lq = ulasanProduk(q);
      return '<ul class="rgt-review-list">' + lq.slice(0, isiPaket.length > 1 ? 1 : 2).map(function (rv) { return reviewItem(rv, true); }).join('') + '</ul><a class="amr-semua" href="#/ulasan/' + encodeURIComponent(q.slug) + '">Lihat semua ulasannya (' + (ulJumlah(q.slug).n + (TT[q.slug] ? TT[q.slug].n : 0)).toLocaleString('id-ID') + ') ' + I.chev + '</a>';
    }).join('');
    return out + '</div>';
  }

  /* ---------- halaman Penilaian & Ulasan ---------- */
  function viewUlasan(p, toko) {
    var st = reviewState, isi = ttIsi[p.slug], tt = !toko && TT[p.slug], semua = urutUlasan(toko ? reviews.concat(ttToko()) : ulasanProduk(p).concat(isi ? isi.l : tt ? ttBaris(p.slug, tt.c) : [])), url = '#/ulasan/' + encodeURIComponent(p.slug);
    var berfoto = semua.filter(function (rv) { return rv.photos.length; });
    var vs = semua.map(function (rv) { return rv.variant; }).filter(function (v, i, a) { return v && a.indexOf(v) === i; });
    var l = semua.filter(function (rv) { return (!st.foto || rv.photos.length) && (!st.bintang || rv.rating === +st.bintang) && (!st.variasi || rv.variant === st.variasi); });
    var ttm = tt && isi && isi.muat, ulm = ulMuat[toko ? '' : p.slug], uj = ulJumlah(toko ? '' : p.slug), muat = ttm || ulm === 'muat';
    var jumlah = semua.length + (ttm ? tt.n - isi.l.length : 0) + (ulm === 'muat' ? uj.n - (toko ? reviews : ulasanProduk(p)).length : 0), hitung = function (n) { return muat ? '…' : n.toLocaleString('id-ID'); }, sisa = l.length - (st.n || TT_PER);
    var price = unitPrice(p, murah(p)), soldOut = p.stock === 0 || !(price > 0);
    return '<div class="amr-ulasan"><div class="rgt-page-head"><button type="button" class="rgt-icon-btn" data-back aria-label="Kembali">' + I.back + '</button><b>Penilaian &amp; Ulasan</b>' +
      '<a class="rgt-cart-btn" href="#/keranjang" aria-label="Keranjang">' + I.cart + '<span class="rgt-cart-count"></span></a></div>' +
      '<nav class="amr-ul-tab"><a href="' + url + '"' + (toko ? '' : ' class="on" aria-current="page"') + '>Penilaian Produk</a><a href="' + url + '/toko"' + (toko ? ' class="on" aria-current="page"' : '') + '>Penilaian Toko</a></nav>' + (toko ? '' : ttRingkas(p)) +
      '<div class="amr-ul-s"><button type="button" data-ulfoto="" aria-pressed="' + !st.foto + '">Semua<small>(' + jumlah.toLocaleString('id-ID') + ')</small></button><button type="button" data-ulfoto="1" aria-pressed="' + !!st.foto + '">Dgn Foto<small>(' + (ulm === 'muat' ? uj.b : berfoto.length).toLocaleString('id-ID') + ')</small></button>' +
      '<label>Bintang ★<select data-ulpilih="bintang"><option value="">Semua</option>' + [5, 4, 3, 2, 1].map(function (n) { return '<option value="' + n + '"' + (String(st.bintang) === String(n) ? ' selected' : '') + '>' + n + ' (' + hitung(semua.filter(function (rv) { return rv.rating === n; }).length) + ')</option>'; }).join('') + '</select></label>' +
      (vs.length ? '<label>Variasi<select data-ulpilih="variasi"><option value="">Semua</option>' + vs.map(function (v) { return '<option' + (st.variasi === v ? ' selected' : '') + ' value="' + esc(v) + '">' + esc(v) + '</option>'; }).join('') + '</select></label>' : '') + '</div>' +
      (l.length ? '<ul class="rgt-review-list">' + l.slice(0, st.n || TT_PER).map(function (rv) { return reviewItem(rv, toko); }).join('') + '</ul>' + (muat ? '<p class="amr-ul-ket">Memuat ulasan lainnya…</p>' : sisa > 0 ? '<button type="button" class="amr-ul-lagi" data-ullagi>Tampilkan ulasan lainnya (' + sisa.toLocaleString('id-ID') + ')</button>' : '') + (isi && isi.gagal && !toko || ulm === 'gagal' ? '<p class="amr-ul-ket">Sebagian ulasan gagal dimuat. Muat ulang halaman untuk mencoba lagi.</p>' : '') : '<div class="amr-ul-k"><p>' + (semua.length ? 'Tidak ada ulasan dengan saringan ini.' : 'Belum ada ulasan tertulis untuk produk ini.') + '</p>' + (semua.length || toko ? '' : '<a class="rgt-btn" href="' + url + '/toko">Lihat ulasan toko</a>') + '</div>') +
      (semua.length ? '<p class="amr-ul-ket">Diurutkan dari bintang tertinggi. Ulasan pembeli dari toko resmi Amura di marketplace. Nama pembeli disamarkan.</p>' : '') +
      '<div class="rgt-spacer"></div>' + buyBar(p, price, soldOut) + '</div>';
  }

  function reviewStrip() {
    var list = reviews.filter(function (rv) { return rv.photos.length && rv.rating >= 4; }).slice(0, 10);
    if (!list.length) return '';
    return section('Ulasan Pembeli', '', '<div class="rgt-hscroll">' + list.map(function (rv) {
      var p = bySlug[rv.product], idx = reviews.indexOf(rv);
      return '<div class="rgt-review-card"><button type="button" class="rgt-review-card-img" data-lightbox="' + idx + ':0" aria-label="Lihat foto ulasan ' + esc(rv.name) + '"><img src="' + esc(rv.photos[0]) + '" alt="" loading="lazy">' +
        (rv.photos.length > 1 ? '<span>+' + (rv.photos.length - 1) + '</span>' : '') + '</button>' +
        '<div class="rgt-review-card-body"><span class="rgt-stars" aria-label="Rating ' + rv.rating + ' dari 5">' + starRow(rv.rating) + '</span>' +
        '<p>' + esc(rv.text) + '</p><small>' + esc(rv.name) + '</small>' +
        '<a href="#/p/' + encodeURIComponent(p.slug) + '/ulasan">' + esc(p.name) + '</a></div></div>';
    }).join('') + '</div>');
  }

  /* lightbox foto ulasan */
  var lb = null;
  function openLightbox(ri, pi) {
    var rv = reviews[ri];
    if (!rv) return;
    closeLightbox();
    lb = { photos: rv.photos, i: pi, back: document.activeElement };
    var el = document.createElement('div');
    el.className = 'rgt-lightbox';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-label', 'Foto ulasan ' + rv.name);
    el.innerHTML = '<button type="button" class="rgt-lb-close" aria-label="Tutup">&times;</button>' +
      '<button type="button" class="rgt-lb-nav prev" aria-label="Foto sebelumnya">' + I.back + '</button>' +
      '<figure><img alt=""><figcaption></figcaption></figure>' +
      '<button type="button" class="rgt-lb-nav next" aria-label="Foto berikutnya">' + I.chev + '</button>';
    document.body.appendChild(el);
    lb.el = el;
    el.addEventListener('click', function (e) {
      if (e.target === el || e.target.closest('.rgt-lb-close')) closeLightbox();
      else if (e.target.closest('.prev')) stepLightbox(-1);
      else if (e.target.closest('.next')) stepLightbox(1);
    });
    showLightbox();
    el.querySelector('.rgt-lb-close').focus();
  }
  function showLightbox() {
    var img2 = lb.el.querySelector('img');
    img2.src = lb.photos[lb.i];
    lb.el.querySelector('figcaption').textContent = (lb.i + 1) + ' / ' + lb.photos.length;
    var multi = lb.photos.length > 1;
    lb.el.querySelector('.prev').hidden = !multi;
    lb.el.querySelector('.next').hidden = !multi;
  }
  function stepLightbox(d) { lb.i = (lb.i + d + lb.photos.length) % lb.photos.length; showLightbox(); }
  function closeLightbox() {
    if (!lb) return;
    lb.el.remove();
    if (lb.back && lb.back.focus) lb.back.focus();
    lb = null;
  }
  document.addEventListener('keydown', function (e) {
    if (!lb) return;
    if (e.key === 'Escape') closeLightbox();
    else if (e.key === 'ArrowLeft') stepLightbox(-1);
    else if (e.key === 'ArrowRight') stepLightbox(1);
  });

  function buySet(slug, coreOnly) {
    var r = routineBySlug[slug];
    if (!r) return;
    var list = routineProducts(r, coreOnly).filter(function (p) { return p.stock !== 0 && hasPrice(p); });
    if (!list.length) { toast('Produk rutinitas belum tersedia'); return; }
    list.forEach(function (p) {
      var line = cart.filter(function (c) { return c.slug === p.slug && c.variant === 0; })[0];
      if (!line) cart.push({ slug: p.slug, variant: 0, vname: p.variants && p.variants[0] ? p.variants[0].name : '', qty: 1, on: true });
    });
    var keep = {};
    list.forEach(function (p) { keep[p.slug] = 1; });
    cart.forEach(function (c) { c.on = !!keep[c.slug]; });
    saveCart();
    track('AddToCart', { content_name: r.name, content_type: 'product_group', value: setTotal(list), currency: 'IDR' });
    location.hash = '#/keranjang';
  }

  /* ---------- router ---------- */
  var lastStoreScroll = 0;
  var lastRoute = '';
  function parseRoute() {
    var h = decodeURIComponent((location.hash || '#/').slice(1));
    var qs = '';
    var qi = h.indexOf('?');
    if (qi !== -1) { qs = h.slice(qi + 1); h = h.slice(0, qi); }
    var parts = h.split('/').filter(Boolean);
    return { parts: parts, qs: qs };
  }

  var ruteLalu = '';
  function render() {
    var r = parseRoute();
    var p0 = r.parts[0] || '';
    var html, isStore = true;
    if (p0 === 'chat') { history.replaceState(history.state, '', '#/'); setTimeout(bukaChat, 0); r = parseRoute(); p0 = ''; }
    if (p0 === 'live') { r = { parts: [], qs: '' }; p0 = ''; if (!liveFull) mintaLive = true; } else { mintaLive = false; if (liveFull) closeLiveFull(); }
    var rute = r.parts.join('/');
    if (rute !== ruteLalu) { halaman = 1; ruteLalu = rute; }
    activeCat = p0 === 'kategori' ? r.parts[1] || '' : '';

    if (p0 === 'p' && bySlug[r.parts[1]]) {
      if (!detailState.slug || detailState.slug !== r.parts[1]) { detailState = { slug: r.parts[1], variant: bySlug[r.parts[1]] ? murah(bySlug[r.parts[1]]) : 0, qty: 1 };  }
      html = viewDetail(bySlug[r.parts[1]]);
      isStore = false;
    } else if (p0 === 'ulasan' && bySlug[r.parts[1]]) {
      if (detailState.slug !== r.parts[1]) detailState = { slug: r.parts[1], variant: murah(bySlug[r.parts[1]]), qty: 1 };
      if (ruteUlasan !== rute) { ruteUlasan = rute; reviewState = {}; }
      if (r.parts[2] !== 'toko') ttMuat(bySlug[r.parts[1]]);
      ulAmbil(r.parts[2] === 'toko' ? '' : bySlug[r.parts[1]].slug);
      html = viewUlasan(bySlug[r.parts[1]], r.parts[2] === 'toko');
      isStore = false;
    } else if (p0 === 'rutinitas' && routineBySlug[r.parts[1]]) {
      html = viewRoutine(routineBySlug[r.parts[1]]);
      isStore = false;
    } else if (p0 === 'rutinitas' && routines.length) {
      html = storeView('rutinitas', viewRutinitas());
    } else if (p0 === 'kuis' && routines.length) {
      // Masuk kuis dari halaman lain: mulai dari pertanyaan pertama.
      if (!r.parts[1] && lastRoute !== 'kuis') quiz = { i: 0, a: {} };
      html = r.parts[1] === 'hasil' ? viewQuizResult() : viewQuiz();
      isStore = false;
    } else if (p0 === 'akun') {
      if (lastRoute.indexOf('akun') !== 0) { akun.data = null; akun.lacak = {}; } // data segar setiap kali halaman akun dibuka
      html = viewAkun(r.parts);
      isStore = false;
    } else if (p0 === 'keranjang') {
      html = viewCart();
      isStore = false;
    } else if (p0 === 'produk') {
      if (/sort=terlaris/.test(r.qs)) sortState = { key: 'terlaris', dir: 'asc' };
      html = storeView('produk', viewProduk());
    } else if (p0 === 'kategori' && r.parts[1]) {
      var c = catBySlug[r.parts[1]];
      var list = products.filter(function (p) { return p.categories.indexOf(r.parts[1]) !== -1; });
      html = storeView('kategori', '<div class="rgt-crumb"><a href="#/kategori">' + I.back + '</a><b>' + esc(c ? c.name : 'Kategori') + '</b><span>' + list.length + ' produk</span></div>' + viewProduk(list, r.parts[1]));
    } else if (p0 === 'kategori') {
      html = storeView('kategori', viewKategori());
    } else if (p0 === 'membership' && D.membership && D.membership.enabled) {
      html = storeView('membership', viewMembership());
    } else if (p0 === 'cari') {
      var q = (r.parts.slice(1).join('/') || '').toLowerCase();
      var found = products.filter(function (p) { return p.name.toLowerCase().indexOf(q) !== -1; });
      html = storeView('produk', '<div class="rgt-crumb"><b>Hasil "' + esc(q) + '"</b><span>' + found.length + ' produk</span></div>' + viewProduk(found), q);
    } else {
      html = storeView('toko', viewToko());
    }

    lastRoute = p0 + (r.parts[1] ? '/' + r.parts[1] : '');
    document.documentElement.classList.toggle('di-akun', p0 === 'akun'); // jendela live kecil tidak menutupi tombol pesanan
    jejakRute(r);
    var wasStore = !!app.querySelector('.rgt-store');
    var prevTabs = app.querySelector('.rgt-tabs');
    var prevTab = prevTabs ? prevTabs.getAttribute('data-tab') : '';
    var prevInk = prevTabs ? prevTabs.querySelector('.rgt-tab-ink') : null;
    var prevInkBox = prevInk ? { l: prevInk.offsetLeft, w: prevInk.offsetWidth } : null;
    app.innerHTML = barAtas(p0 === 'cari' ? decodeURIComponent(r.parts.slice(1).join('/')) : '') + html;
    applyPullHint();
    placeInk(prevInkBox);
    var newTabs = app.querySelector('.rgt-tabs');
    var newTab = newTabs ? newTabs.getAttribute('data-tab') : '';
    if (prevTab && newTab && prevTab !== newTab) {
      var order = tabList().map(function (x) { return x[0]; });
      var body = app.querySelector('.rgt-body');
      if (body) body.classList.add(order.indexOf(newTab) > order.indexOf(prevTab) ? 'rgt-in-right' : 'rgt-in-left');
    }
    onScrollBar();
    app.className = 'rgt-app' + (isStore ? '' : ' rgt-full');
    // Pop-up LIVE hanya di halaman toko, supaya tidak menutupi tombol di detail, kuis & keranjang.
    setLiveShown(true);
    updateCartBadge();
    cobaLive(false);

    if (!isStore) {
      var anchor = r.parts[2] === 'ulasan' ? document.getElementById('rgt-reviews') : null;
      window.scrollTo(0, Math.max(0, (anchor || app).getBoundingClientRect().top + window.pageYOffset - (anchor ? 60 : 0)));
    } else if (wasStore) {
      // Pindah tab: posisikan tab di atas layar, jangan lompat ke paling atas.
      var tabsEl = app.querySelector('.rgt-tabs');
      if (tabsEl && window.pageYOffset > tabsEl.offsetTop) window.scrollTo(0, tabsEl.getBoundingClientRect().top + window.pageYOffset - 56);
    } else if (lastStoreScroll) {
      window.scrollTo(0, lastStoreScroll);
    }
  }

  // Garis bawah tab bergeser dari tab lama ke tab baru.
  function placeInk(from) {
    var nav = app.querySelector('.rgt-tabs');
    var ink = nav && nav.querySelector('.rgt-tab-ink');
    var on = nav && nav.querySelector('a.on');
    if (!ink || !on) return;
    var to = { l: on.offsetLeft + on.offsetWidth * 0.2, w: on.offsetWidth * 0.6 };
    if (from && from.w) {
      ink.style.transition = 'none';
      ink.style.transform = 'translateX(' + from.l + 'px)'; ink.style.width = from.w + 'px';
      void ink.offsetWidth;
      ink.style.transition = '';
    }
    ink.style.transform = 'translateX(' + to.l + 'px)'; ink.style.width = to.w + 'px';
  }
  window.addEventListener('resize', function () { placeInk(null); });

  // Geser kiri/kanan di isi tab untuk pindah tab.
  (function swipeTabs() {
    var x0 = null, y0 = 0, t0 = 0;
    app.addEventListener('touchstart', function (e) {
      if (!e.target.closest('.rgt-store .rgt-body') || e.target.closest('.rgt-hscroll, .rgt-banners, .rgt-sortbar, input, textarea')) { x0 = null; return; }
      x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; t0 = Date.now();
    }, { passive: true });
    app.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0;
      x0 = null;
      if (Math.abs(dx) < 70 || Math.abs(dx) < Math.abs(dy) * 1.8 || Date.now() - t0 > 600) return;
      var nav = app.querySelector('.rgt-tabs');
      if (!nav) return;
      var list = tabList(), cur = nav.getAttribute('data-tab');
      var i = list.map(function (x) { return x[0]; }).indexOf(cur);
      var next = list[i + (dx < 0 ? 1 : -1)];
      if (i !== -1 && next) location.hash = next[2];
    }, { passive: true });
  })();

  // Bar cari putih muncul setelah header sampul lewat.
  // Di HP, pop-up live baru muncul setelah siaran di kepala toko tergulir lewat, supaya tidak menutupi tombol.
  function aturPop() {
    if (livePop) livePop.classList.toggle('amr-sembunyi', innerWidth < 900 && window.pageYOffset < 260 && !!app.querySelector('.sedang-live'));
  }
  window.addEventListener('scroll', aturPop, { passive: true });
  function onScrollBar() {
    aturPop();
    var bar = app.querySelector('.rgt-fixedbar');
    var cov = app.querySelector('[data-cover]');
    if (!bar || !cov) return;
    var r = app.getBoundingClientRect();
    bar.style.left = r.left + 'px'; bar.style.width = r.width + 'px';
    var show = cov.getBoundingClientRect().bottom < 60;
    if (show !== bar.classList.contains('is-on') || !bar.getAttribute('data-init')) {
      bar.setAttribute('data-init', '1');
      bar.classList.toggle('is-on', show);
      bar.setAttribute('aria-hidden', String(!show));
      Array.prototype.forEach.call(bar.querySelectorAll('a, input, button'), function (x) { x.tabIndex = show ? 0 : -1; });
    }
  }
  window.addEventListener('scroll', onScrollBar, { passive: true });
  window.addEventListener('resize', onScrollBar);

  // Render ulang tanpa menggeser posisi layar (untuk filter ulasan & pilihan kuis).
  function rerenderKeep() {
    var y = window.pageYOffset;
    render();
    window.scrollTo(0, y);
  }

  // Mode gabung: pembeli datang dari checkout untuk menambah produk. Produk berikutnya dibayar sekaligus dengan yang tadi.
  var gabung = false;
  try { gabung = sessionStorage.getItem('rgt_gabung') === '1'; } catch (e) { /* mode privat */ }
  function setGabung(on) {
    gabung = on;
    try { if (on) sessionStorage.setItem('rgt_gabung', '1'); else sessionStorage.removeItem('rgt_gabung'); } catch (e) { /* mode privat */ }
    barGabung();
  }
  function barisPilih() { return cartLines().filter(function (c) { return c.on; }); }
  function sudahGabung() { return gabung && barisPilih().length > 0; }
  function jumlahPilih() { return barisPilih().reduce(function (s, c) { return s + unitPrice(bySlug[c.slug], c.variant, c.live) * c.qty; }, 0); }
  function barGabung() {
    var el = document.querySelector('.amr-gbar'), l = barisPilih();
    var on = gabung && l.length > 0 && !/^#\/keranjang/.test(location.hash);
    document.body.classList.toggle('amr-gabung', on);
    if (!on) { if (el) el.remove(); return; }
    if (!el) {
      el = document.createElement('div'); el.className = 'amr-gbar'; el.setAttribute('role', 'region'); el.setAttribute('aria-label', 'Pesanan yang sedang digabung');
      el.addEventListener('click', function (e) {
        if (e.target.closest('[data-gtutup]')) { setGabung(false); render(); return; }
        if (e.target.closest('[data-gbayar]')) checkout();
      });
      document.body.appendChild(el);
    }
    var sub = jumlahPilih(), v = activeVoucher(sub), pot = voucherDiscount(v, sub), nx = nextVoucher(sub, v);
    var n = l.reduce(function (s, c) { return s + c.qty; }, 0);
    el.innerHTML = '<div class="amr-gbar-f">' + l.slice(-2).map(function (c) { return '<img src="' + esc(vimgOf(bySlug[c.slug], c.variant)) + '" alt="">'; }).join('') + '</div>' +
      '<p><b>' + n + ' produk, ' + rp(sub - pot) + '</b><span>' + (nx ? 'Tambah ' + rp(nx.min - sub) + ' lagi, ' + esc(nx.label) : pot ? 'Sudah hemat ' + rp(pot) + ' dengan voucher' : 'Siap dibayar sekaligus') + '</span></p>' +
      '<button type="button" class="amr-gbar-b" data-gbayar>Checkout</button><button type="button" class="amr-gbar-x" data-gtutup aria-label="Tutup, jangan digabung">&times;</button>';
  }

  // Setelah ganti tab urutan, halaman naik ke produk paling atas, seperti di Shopee.
  function keAtasDaftar() {
    var sb = app.querySelector('.rgt-sortbar'); if (!sb) return;
    var cs = getComputedStyle(sb), el = sb, atas = 0;
    if (cs.position === 'sticky') { el = sb.nextElementSibling || sb; atas = (parseFloat(cs.top) || 0) + sb.offsetHeight; }
    else {
      var bar = app.querySelector('.rgt-fixedbar');
      Array.prototype.forEach.call(app.querySelectorAll('.rgt-top'), function (x) { var c = getComputedStyle(x); if ((c.position === 'sticky' || c.position === 'fixed') && x.offsetParent) atas = Math.max(atas, x.offsetHeight); });
      if (bar && bar.offsetHeight) atas = Math.max(atas, bar.offsetHeight);
    }
    var y = el.getBoundingClientRect().top + window.pageYOffset - atas;
    if (window.pageYOffset > y + 2) window.scrollTo(0, Math.max(0, y));
  }

  function updateCartBadge() {
    refreshLiveCounts(); barGabung();
    var n = cart.reduce(function (s, c) { return s + (bySlug[c.slug] ? c.qty : 0); }, 0);
    angkaChat();
    var els = app.querySelectorAll('.rgt-cart-count');
    for (var i = 0; i < els.length; i++) { els[i].textContent = n > 99 ? '99+' : n; els[i].style.display = n ? '' : 'none'; }
  }

  /* ---------- event ---------- */
  app.addEventListener('click', function (e) {
    var t = e.target.closest('button, a');
    if (!t || !app.contains(t)) return;

    if (t.hasAttribute('data-openlive')) { e.preventDefault(); bukaLive(); return; }
    if (t.hasAttribute('data-akuntab')) { akun.tab = t.getAttribute('data-akuntab'); render(); return; }
    if (t.hasAttribute('data-akunkeluar')) { akunApi('/keluar', {}).then(function () { akun = { tab: 'pesanan', lacak: {} }; store.set('amr_akun', null); render(); toast('Kamu sudah keluar'); }).catch(function () { toast('Gagal keluar. Coba lagi.'); }); return; }
    if (t.hasAttribute('data-salin')) { var sv = t.getAttribute('data-salin'); if (navigator.clipboard) navigator.clipboard.writeText(sv).then(function () { toast('Nomor resi disalin'); }); return; }
    if (t.hasAttribute('data-lacak')) { akunLacak(t.getAttribute('data-lacak')); return; }
    if (t.hasAttribute('data-belilagi')) { beliLagi(t.getAttribute('data-belilagi')); return; }
    if (t.hasAttribute('data-lihatsandi')) { var ps = app.querySelectorAll('[data-akunsandi] input[type=password], [data-akunsandi] input[data-sandi], [data-akunmasuk] input[name=sandi]'); var lihat = t.getAttribute('aria-pressed') !== 'true'; Array.prototype.forEach.call(ps, function (x) { x.type = lihat ? 'text' : 'password'; x.setAttribute('data-sandi', ''); }); t.setAttribute('aria-pressed', String(lihat)); t.textContent = lihat ? 'Sembunyikan sandi' : 'Lihat sandi'; return; }
    if (t.hasAttribute('data-back')) {
      e.preventDefault();
      var atRoot = (location.hash || '#/').replace(/^#\/?/, '') === '';
      if (atRoot) window.location.href = D.beranda || '/';
      else if (navCount > 0 || (history.state && history.state.amr === 'produk')) history.back();
      else location.hash = '#/';
      return;
    }
    if (t.hasAttribute('data-follow')) {
      followed = !followed; store.set('rgt_follow', followed);
      t.classList.toggle('on', followed); t.textContent = followed ? 'Mengikuti' : '+ Ikuti';
      toast(followed ? 'Kamu mengikuti toko ini' : 'Berhenti mengikuti');
      return;
    }
    if (t.hasAttribute('data-claim')) {
      var code = t.getAttribute('data-claim');
      var cv = (D.vouchers || []).filter(function (x) { return x.code === code; })[0];
      if (claimed.indexOf(code) === -1) {
        claimed.push(code); store.set('rgt_claimed', claimed);
        if (cv && !isShip(cv)) { chosenVoucher = code; store.set('rgt_voucher', code); }
        toast('Voucher ' + code + ' berhasil diklaim');
        var all = app.querySelectorAll('[data-claim="' + code + '"]');
        for (var k = 0; k < all.length; k++) {
          all[k].classList.add('ghost');
          if (cv && isShip(cv)) { all[k].textContent = 'Diklaim'; all[k].disabled = true; } else { all[k].textContent = 'Pakai'; }
        }
      } else {
        chosenVoucher = code; store.set('rgt_voucher', code);
        location.hash = '#/keranjang';
      }
      return;
    }
    if (t.hasAttribute('data-info')) {
      infoBuka = !infoBuka; t.setAttribute('aria-expanded', infoBuka);
      var dl = app.querySelector('.amr-info-toko'); if (dl) dl.classList.toggle('sempit', !infoBuka);
      return;
    }
    if (t.hasAttribute('data-hal')) {
      halaman = +t.getAttribute('data-hal'); render();
      var body = app.querySelector('.rgt-body'); if (body) window.scrollTo(0, body.getBoundingClientRect().top + window.pageYOffset - 60);
      return;
    }
    if (t.hasAttribute('data-sort')) {
      var key = t.getAttribute('data-sort');
      if (key === 'harga' && sortState.key === 'harga') sortState.dir = sortState.dir === 'asc' ? 'desc' : 'asc';
      else sortState = { key: key, dir: 'asc' };
      render(); keAtasDaftar();
      return;
    }
    if (t.hasAttribute('data-variant')) {
      detailState.variant = +t.getAttribute('data-variant'); detailState.pilih = true;
      render();
      return;
    }
    if (t.hasAttribute('data-qty')) {
      var box = t.closest('[data-qtykey]');
      var qk = box.getAttribute('data-qtykey');
      var delta = +t.getAttribute('data-qty');
      if (qk === 'd') {
        var dp = bySlug[detailState.slug];
        var dmax = dp && dp.stock != null ? dp.stock : 99;
        detailState.qty = Math.max(1, Math.min(dmax, detailState.qty + delta));
        box.querySelector('span').textContent = detailState.qty;
      } else {
        var line = cartLines()[+qk.slice(1)];
        if (line) {
          var lp = bySlug[line.slug];
          var lmax = lp.stock != null ? lp.stock : 99;
          line.qty = Math.max(1, Math.min(lmax, line.qty + delta));
          saveCart(); render();
        }
      }
      return;
    }
    if (t.hasAttribute('data-add') || t.hasAttribute('data-buynow')) {
      var sp = bySlug[t.getAttribute('data-add') || t.getAttribute('data-buynow')];
      if (!sp) return;
      buySheet(sp, t.hasAttribute('data-buynow'));
      return;
    }
    if (t.hasAttribute('data-remove')) {
      var rl = cartLines()[+t.getAttribute('data-remove')];
      cart = cart.filter(function (c) { return c !== rl; });
      saveCart(); render();
      return;
    }
    if (t.hasAttribute('data-pick')) {
      var pc = t.getAttribute('data-pick');
      chosenVoucher = chosenVoucher === pc ? '' : pc;
      if (chosenVoucher && claimed.indexOf(pc) === -1) { claimed.push(pc); store.set('rgt_claimed', claimed); }
      store.set('rgt_voucher', chosenVoucher);
      render();
      return;
    }
    if (t.hasAttribute('data-buyset')) { buySet(t.getAttribute('data-buyset'), t.hasAttribute('data-core')); return; }
    if (t.hasAttribute('data-lightbox')) {
      var lbp = t.getAttribute('data-lightbox').split(':');
      openLightbox(+lbp[0], +lbp[1]);
      return;
    }
    if (t.hasAttribute('data-geser')) { var gs = t.parentNode.querySelector('.rgt-hscroll'); gs.scrollBy({ left: gs.scrollLeft + gs.clientWidth >= gs.scrollWidth - 4 ? -gs.scrollWidth : gs.clientWidth * .8, behavior: 'smooth' }); return; }
    if (t.hasAttribute('data-desk')) { detailState.buka = !detailState.buka; rerenderKeep(); return; }
    if (t.hasAttribute('data-bagi')) { var lk = location.href; if (navigator.share) navigator.share({ url: lk }).catch(function () {}); else if (navigator.clipboard) navigator.clipboard.writeText(lk).then(function () { toast('Link produk disalin'); }, function () { toast('Link belum bisa disalin'); }); return; }
    if (t.hasAttribute('data-ullagi')) { reviewState.n = (reviewState.n || TT_PER) + TT_PER; rerenderKeep(); return; }
    if (t.hasAttribute('data-ulfoto')) { reviewState.n = 0; reviewState.foto = t.getAttribute('data-ulfoto'); rerenderKeep(); return; }
    if (t.hasAttribute('data-quiz-opt')) {
      var qq = QUIZ[quiz.i], val = t.getAttribute('data-quiz-opt');
      if (qq.multi) {
        var cur = (quiz.a[qq.key] || []).slice();
        var at = cur.indexOf(val);
        if (at !== -1) cur.splice(at, 1);
        else if (cur.length < qq.multi) cur.push(val);
        else { toast('Pilih maksimal ' + qq.multi); return; }
        quiz.a[qq.key] = cur;
        rerenderKeep();
      } else {
        quiz.a[qq.key] = val;
        if (quiz.i < QUIZ.length - 1) { quiz.i++; render(); } else finishQuiz();
      }
      return;
    }
    if (t.hasAttribute('data-quiz-next')) { if (quiz.i < QUIZ.length - 1) { quiz.i++; render(); } else finishQuiz(); return; }
    if (t.hasAttribute('data-quiz-prev')) { if (quiz.i > 0) { quiz.i--; render(); } return; }
    if (t.hasAttribute('data-quiz-restart')) { quiz = { i: 0, a: {} }; location.hash = '#/kuis'; return; }
    if (t.tagName === 'A' && t.getAttribute('href') === '#/kuis') { quiz = { i: 0, a: {} }; }
    if (t.hasAttribute('data-checkout')) {
      checkout();
      return;
    }
    if (t.tagName === 'A' && t.getAttribute('href') && t.getAttribute('href').charAt(0) === '#' && app.querySelector('.rgt-store')) {
      lastStoreScroll = window.pageYOffset;
    }
  });

  app.addEventListener('change', function (e) {
    var up = e.target.closest('[data-ulpilih]');
    if (up) { reviewState.n = 0; reviewState[up.getAttribute('data-ulpilih')] = up.value; rerenderKeep(); return; }
    var t = e.target;
    if (t.hasAttribute('data-allcart')) { cartLines().forEach(function (c) { c.on = t.checked; }); saveCart(); render(); return; }
    if (t.hasAttribute('data-toggle')) {
      var l = cartLines()[+t.getAttribute('data-toggle')];
      if (l) { l.on = t.checked; saveCart(); render(); }
    }
  });

  app.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.hasAttribute('data-akunmasuk') || f.hasAttribute('data-akunsandi')) { e.preventDefault(); akunKirim(f); return; }
    if (!f.hasAttribute('data-search')) return;
    e.preventDefault();
    var q = f.q.value.trim();
    location.hash = q ? '#/cari/' + encodeURIComponent(q) : '#/produk';
  });

  app.addEventListener('scroll', function (e) {
    var g = e.target;
    if (!g.classList || !g.classList.contains('rgt-gallery')) return;
    var c = app.querySelector('.rgt-gallery-count');
    if (c) c.textContent = (Math.round(g.scrollLeft / g.clientWidth) + 1) + '/' + g.children.length;
  }, true);

  var navCount = 0;
  window.addEventListener('hashchange', function () { navCount++; render(); });

  setInterval(function () {
    var els = app.querySelectorAll('[data-end]');
    var expired = false;
    for (var i = 0; i < els.length; i++) {
      var end = +els[i].getAttribute('data-end');
      if (end <= now()) expired = true;
      if (els[i].classList.contains('rgt-digits')) els[i].innerHTML = digitsInner(end);
      else els[i].textContent = countdownText(end);
    }
    if (expired) render();
  }, 1000);

  // Kembali dari checkout untuk menambah produk: barang yang tadi dibeli dimasukkan ke keranjang dulu.
  function tambahDariCheckout(isi) {
    var n = 0;
    cart.forEach(function (c) { c.on = false; }); // barang lain di keranjang tetap ada, tapi tidak ikut dibayar
    String(isi || '').split(',').slice(0, 50).forEach(function (x) {
      var a = x.split(':'), id = a[0], q = Math.min(50, Math.max(1, parseInt(a[1], 10) || 1));
      if (!id) return;
      products.some(function (p) {
        var v = -1;
        (p.variants || []).some(function (y, i) { if (y.rgc_id === id) { v = i; return true; } return false; });
        if (v < 0 && p.rgc_id === id) v = 0;
        if (v < 0) return false;
        if (p.stock != null) q = Math.min(q, p.stock);
        if (q < 1) return true;
        var line = cart.filter(function (c) { return c.slug === p.slug && c.variant === v; })[0];
        if (line) { line.qty = Math.max(line.qty, q); line.on = true; }
        else cart.push({ slug: p.slug, variant: v, vname: p.variants && p.variants[v] ? p.variants[v].name : '', qty: q, on: true });
        n++;
        return true;
      });
    });
    if (n) { saveCart(); setGabung(true); toast('Pilih produk tambahan. Nanti dibayar sekaligus dengan barang yang tadi.'); }
  }
  if (gabung && !barisPilih().length) setGabung(false);
  // Sudah masuk akun di perangkat ini: sambungkan chat dan alamat tanpa menunggu halaman akun dibuka.
  if (store.get('amr_akun', null) && D.akun) akunMuat();
  (function () {
    var isi = new URLSearchParams(location.search).get('rg_tambah');
    if (!isi) return;
    history.replaceState(null, '', location.pathname + (location.hash || '#/produk'));
    tambahDariCheckout(isi);
  })();

  // Pengunjung yang masuk langsung dari link produk: halaman toko ditaruh sekali di belakangnya,
  // jadi Kembali pertama ke toko dan Kembali kedua keluar. Bisa dimatikan di Pengaturan toko.
  // Berlaku untuk semua asal pengunjung atas permintaan pemilik. Catatan: Google punya aturan soal ini (back button hijacking).
  (function () {
    var r = parseRoute(), dari = '';
    try { dari = document.referrer ? new URL(document.referrer).host : ''; } catch (e) {}
    var live = r.parts[0] === 'live';
    if (!live && (!D.kembali_toko || r.parts[0] !== 'p' || !bySlug[r.parts[1]])) return;
    if (history.state && history.state.amr) return; // muat ulang, atau kembali dari checkout
    if (dari === location.host) return;
    var alamat = location.pathname + location.search, produk = location.hash;
    history.replaceState({ amr: 'toko' }, '', alamat + '#/');
    history.pushState({ amr: live ? 'live' : 'produk' }, '', alamat + produk);
  })();

  render();
  liveShown = true;
  startLive();
})();
