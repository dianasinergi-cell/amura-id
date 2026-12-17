/* Aktivitas Pengunjung: mencatat produk yang dibuka di toko ini. Pengunjung diberi tahu dan bisa menolak. */
(function () {
  'use strict';
  var el = document.querySelector('script[data-jejak]'); if (!el) return;
  var API = el.getAttribute('data-jejak'), KUNCI = 'amr_jejak', TAHU = 'amr_jejak_tahu', antre = [], jam = 0, produk = null;
  function ambil(k) { try { return localStorage.getItem(k) || ''; } catch (e) { return ''; } }
  function simpan(k, v) { try { if (v) localStorage.setItem(k, v); else localStorage.removeItem(k); return true; } catch (e) { return false; } }
  function tolak() { return ambil(TAHU) === 'tidak' || navigator.globalPrivacyControl === true; }
  function token(buat) {
    if (tolak()) return '';
    var t = ambil(KUNCI); if (/^[a-f0-9]{48}$/.test(t) || !buat) return t;
    var a = new Uint8Array(24); if (!window.crypto) return ''; crypto.getRandomValues(a);
    t = Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    return simpan(KUNCI, t) ? t : '';
  }
  var q = new URLSearchParams(location.search), dari = '';
  try { var u = new URL(document.referrer); if (u.host !== location.host) dari = u.hostname; } catch (e) { /* tanpa asal */ }
  var ASAL = { utm_source: q.get('utm_source') || '', utm_campaign: q.get('utm_campaign') || '', iklan: q.get('ttclid') ? 'tt' : q.get('fbclid') ? 'fb' : '', dari: dari };
  // Asal dari halaman pertama tetap dipakai selama kunjungan ini.
  try {
    if (ASAL.utm_source || ASAL.iklan || ASAL.dari) sessionStorage.setItem('amr_asal', JSON.stringify(ASAL));
    else ASAL = JSON.parse(sessionStorage.getItem('amr_asal')) || ASAL;
  } catch (e) { /* tanpa asal */ }
  function post(b, akhir) {
    var s = JSON.stringify(b);
    if (akhir && navigator.sendBeacon && navigator.sendBeacon(API, new Blob([s], { type: 'application/json' }))) return;
    fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: s, keepalive: true, credentials: 'same-origin' }).catch(function () { /* tidak mengganggu belanja */ });
  }
  function kirim(akhir) {
    clearTimeout(jam); jam = 0; if (!antre.length) return;
    var t = token(true), l = antre.splice(0, 40); if (!t) { antre = []; return; }
    post({ token: t, asal: ASAL, l: l.map(function (x) { return { j: x.j, s: x.s, d: x.d, u: Math.round((Date.now() - x.t) / 1000) }; }) }, akhir);
    if (antre.length) jam = setTimeout(kirim, 1000);
  }
  function catat(j, s, d) { if (tolak()) return; antre.push({ j: j, s: String(s == null ? '' : s), d: d || 0, t: Date.now() }); if (!jam) jam = setTimeout(kirim, 2500); }
  // Lama melihat produk hanya dihitung saat halamannya terlihat.
  function tutup() { if (!produk) return; var d = Math.round((produk.n + (produk.t ? Date.now() - produk.t : 0)) / 1000); if (d > 0) catat('lama', produk.s, Math.min(d, 3600)); produk.n = 0; produk.t = document.hidden ? 0 : Date.now(); }
  function lihat(s) { if (produk && produk.s === s) return; tutup(); produk = s ? { s: s, n: 0, t: document.hidden ? 0 : Date.now() } : null; if (s) catat('lihat', s); }
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { tutup(); if (produk) produk.t = 0; kirim(true); } else if (produk) produk.t = Date.now();
  });
  window.addEventListener('pagehide', function () { tutup(); kirim(true); });
  function hapus() { var t = ambil(KUNCI); antre = []; produk = null; if (t) post({ token: t, hapus: 1 }); simpan(KUNCI, ''); }
  catat('masuk', '');
  window.AmrJejak = { catat: catat, lihat: lihat, token: function () { kirim(); return token(false); }, hapus: hapus };

  if (ambil(TAHU) || navigator.globalPrivacyControl === true) return;
  var b = document.createElement('div'), p = el.getAttribute('data-privasi'); b.className = 'amr-tahu'; b.setAttribute('role', 'region'); b.setAttribute('aria-label', 'Pemberitahuan privasi');
  b.innerHTML = '<p>Amura mencatat produk yang kamu buka di toko ini supaya bisa membantumu. Kalau kamu mengisi nomor WhatsApp, catatannya tersambung ke nomormu. Disimpan 90 hari.' + (p ? ' <a></a>' : '') + '</p><div><button type="button" data-t="tidak">Jangan catat</button><button type="button" data-t="ya">Mengerti</button></div>';
  if (p) { var a = b.querySelector('a'); a.href = p; a.textContent = 'Kebijakan Privasi'; }
  b.addEventListener('click', function (e) { var t = e.target.closest('[data-t]'); if (!t) return; if (t.getAttribute('data-t') === 'tidak') hapus(); simpan(TAHU, t.getAttribute('data-t')); b.remove(); });
  document.body.appendChild(b);
})();
