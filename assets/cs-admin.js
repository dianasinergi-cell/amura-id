/* Halaman admin: Chat Pembeli. */
(function () {
  'use strict';
  var root = document.querySelector('[data-csa]'); if (!root) return;
  var C = JSON.parse(root.getAttribute('data-csa')), $ = function (s) { return root.querySelector(s); };
  var daftar = $('[data-daftar]'), ruang = $('[data-ruang]'), galat = $('[data-galat]'), bunyi = $('[data-bunyi]');
  var LIVE = -1, balas = null; // LIVE: baris Komentar Live; balas: komentar yang sedang dibalas
  var buka = 0, sidik = '', baruLalu = null, judul = document.title, urut = 0, audio = null;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  try { bunyi.checked = localStorage.getItem('cs_bunyi') === '1'; } catch (e) {}
  bunyi.addEventListener('change', function () { try { localStorage.setItem('cs_bunyi', bunyi.checked ? '1' : ''); } catch (e) {} if (bunyi.checked) nada(); });
  function nada() {
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)(); audio.resume();
      var o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime;
      o.frequency.setValueAtTime(740, t); o.frequency.setValueAtTime(990, t + .12); g.gain.setValueAtTime(.12, t); g.gain.exponentialRampToValueAtTime(.001, t + .35);
      o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + .36);
    } catch (e) {}
  }
  function panggil(op, x) {
    var fd = new FormData(), n = ++urut; fd.append('action', 'rgt_cs_admin'); fd.append('_ajax_nonce', C.nonce); fd.append('op', op); fd.append('id', buka === LIVE ? 0 : buka); if (buka === LIVE) fd.append('live', '1');
    Object.keys(x || {}).forEach(function (k) { fd.set(k, x[k]); });
    return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { return {}; }); }).then(function (r) {
      if (!r.success) throw new Error(typeof r.data === 'string' ? r.data : 'Sesi berakhir. Muat ulang halaman ini.');
      galat.hidden = true; if (n === urut) gambar(r.data); return r.data;
    }).catch(function (e) { galat.textContent = e.message === 'Failed to fetch' ? 'Koneksi terputus. Mencoba lagi…' : e.message; galat.hidden = false; throw e; });
  }
  function gambar(d) {
    var baru = d.daftar.reduce(function (a, c) { return a + (c.blokir ? 0 : c.baru); }, d.live ? d.live.baru : 0);
    var lencana = document.querySelector('.adm-baru'); if (lencana) { lencana.textContent = baru; lencana.hidden = !baru; }
    document.title = (baru ? '(' + baru + ') ' : '') + judul;
    if (baruLalu !== null && baru > baruLalu && bunyi.checked) nada();
    baruLalu = baru;
    daftar.innerHTML = (d.live ? '<li><button type="button" class="csa-live" data-id="' + LIVE + '"' + (buka === LIVE ? ' aria-current="true"' : '') + '><b>Komentar Live <small>' + d.live.penonton + ' penonton</small></b><time>' + esc(d.live.t) + '</time><span>' + esc(d.live.akhir) + '</span>' + (d.live.baru ? '<i>' + d.live.baru + '</i>' : '') + '</button></li>' : '') + d.daftar.map(function (c) {
      return '<li><button type="button" data-id="' + c.id + '"' + (c.id === buka ? ' aria-current="true"' : '') + '><b>' + esc(c.nama) + (c.blokir ? ' <small>(ditutup)</small>' : '') + '</b><time>' + esc(c.t) + '</time><span>' + (c.dari === 'admin' ? 'Anda: ' : '') + esc(c.akhir) + '</span>' + (c.baru ? '<i>' + c.baru + '</i>' : '') + '</button></li>';
    }).join('') || '<li class="csa-n">Belum ada chat. Chat dari pembeli akan muncul di sini.</li>';
    if (buka === LIVE && d.live) { if (d.live.pesan) gambarLive(d.live.pesan); return; }
    if (!d.isi) { if (buka) { buka = 0; sidik = ''; ruang.innerHTML = '<p class="csa-n">Pilih chat di daftar untuk membalas.</p>'; root.classList.remove('buka'); } return; }
    gambarJejak(d.isi.jejak || [], d.isi.id);
    var s = d.isi.id + '|' + d.isi.pesan.length + '|' + d.isi.dibaca + '|' + d.isi.blokir; if (s === sidik) return;
    var ganti = sidik.split('|')[0] !== String(d.isi.id) || sidik.split('|')[3] !== String(d.isi.blokir); sidik = s;
    if (ganti) {
      ruang.innerHTML = '<header><button type="button" class="csa-kem" data-kembali aria-label="Kembali ke daftar">‹</button><b>' + esc(d.isi.nama) + '</b><button type="button" class="button" data-op="blokir">' + (d.isi.blokir ? 'Buka lagi' : 'Tutup chat') + '</button><button type="button" class="button button-link-delete" data-op="hapus">Hapus</button></header>' +
        '<details class="csa-j" data-jejakd hidden><summary>Aktivitas di toko</summary><ul></ul></details><div class="csa-p" data-pesan></div>' + (d.isi.blokir ? '<p class="csa-n">Chat ini ditutup. Pembeli tidak bisa mengirim pesan lagi.</p>' : '<form data-form><label class="screen-reader-text" for="csa-t">Tulis balasan</label><textarea id="csa-t" rows="2" maxlength="1000" placeholder="Tulis balasan. Enter untuk kirim, Shift+Enter baris baru"></textarea><button class="button button-primary">Kirim</button></form>');
      if (!d.isi.blokir && matchMedia('(min-width:800px)').matches) ruang.querySelector('textarea').focus();
    }
    var k = ruang.querySelector('[data-pesan]');
    k.innerHTML = d.isi.pesan.map(function (m) {
      return '<div class="' + (m.d === 'admin' ? 'kita' : 'dia') + '">' + (m.p ? '<a href="' + esc(m.p.u) + '" target="_blank" rel="noopener">Produk: ' + esc(m.p.n) + '</a>' : '') + (m.x ? '<p>' + esc(m.x) + '</p>' : '') + '<small>' + esc(m.t) + (m.d === 'admin' ? (m.id <= d.isi.dibaca ? ', dibaca' : ', terkirim') : '') + '</small></div>';
    }).join('');
    k.scrollTop = k.scrollHeight; gambarJejak(d.isi.jejak || [], d.isi.id);
  }
  // Riwayat toko milik orang yang sedang chat.
  function gambarJejak(l, id) {
    var x = ruang.querySelector('[data-jejakd]'); if (!x || sidik.split('|')[0] !== String(id)) return;
    x.hidden = !l.length; x.querySelector('ul').innerHTML = l.map(function (a) { return '<li><time>' + esc(a[0]) + '</time> ' + esc(a[1]) + '</li>'; }).join('');
  }
  function gambarLive(l) {
    var s = 'live|' + l.map(function (m) { return m.id; }).join(','); if (s === sidik) return;
    if (sidik.indexOf('live|') !== 0) {
      balas = null;
      ruang.innerHTML = '<header><button type="button" class="csa-kem" data-kembali aria-label="Kembali ke daftar">‹</button><b>Komentar Live</b><button type="button" class="button" data-live="clear">Kosongkan</button></header><div class="csa-p" data-pesan></div>' +
        '<p class="csa-balas" data-balas hidden></p><form data-form><label class="screen-reader-text" for="csa-t">Tulis balasan</label><textarea id="csa-t" rows="2" maxlength="200" placeholder="Balas sebagai Host. Terlihat semua penonton"></textarea><button class="button button-primary">Kirim</button></form>';
      if (matchMedia('(min-width:800px)').matches) ruang.querySelector('textarea').focus();
    }
    sidik = s;
    var k = ruang.querySelector('[data-pesan]'), bawah = k.scrollHeight - k.scrollTop - k.clientHeight < 60 || !k.childElementCount;
    k.innerHTML = l.map(function (m) {
      return '<div class="' + (m.h ? 'kita' : 'dia') + '">' + (m.h ? '' : '<b>' + esc(m.n) + '</b>') + '<p>' + esc(m.x) + '</p><small>' + esc(m.t) + '</small><span class="csa-aksi">' +
        (m.h ? '' : '<button type="button" data-live="balas" data-kom="' + m.id + '" data-nama="' + esc(m.n) + '">Balas</button>') + '<button type="button" data-live="delete" data-kom="' + m.id + '">Hapus</button>' + (m.h ? '' : '<button type="button" data-live="block" data-kom="' + m.id + '">Blokir</button>') + '</span></div>';
    }).join('') || '<p class="csa-n">Belum ada komentar. Komentar penonton di layar live akan muncul di sini.</p>';
    if (bawah) k.scrollTop = k.scrollHeight;
  }
  function pilihBalas(x) {
    balas = x; var el = ruang.querySelector('[data-balas]'); if (!el) return;
    el.hidden = !x; el.innerHTML = x ? 'Membalas <b>' + esc(x.nama) + '</b> <button type="button" data-live="batal">Batal</button>' : '';
    ruang.querySelector('textarea').focus();
  }
  daftar.addEventListener('click', function (e) { var b = e.target.closest('[data-id]'); if (!b) return; buka = +b.getAttribute('data-id'); sidik = ''; root.classList.add('buka'); panggil('daftar').catch(function () {}); });
  ruang.addEventListener('click', function (e) {
    if (e.target.closest('[data-kembali]')) { root.classList.remove('buka'); buka = 0; sidik = ''; ruang.innerHTML = '<p class="csa-n">Pilih chat di daftar untuk membalas.</p>'; return; }
    var v = e.target.closest('[data-live]');
    if (v) {
      var apa = v.getAttribute('data-live'), kom = v.getAttribute('data-kom');
      if (apa === 'balas') { pilihBalas({ id: kom, nama: v.getAttribute('data-nama') }); return; }
      if (apa === 'batal') { pilihBalas(null); return; }
      if (apa === 'clear' && !confirm('Kosongkan semua komentar live? Tidak bisa dikembalikan.')) return;
      if (apa === 'block' && !confirm('Blokir orang ini? Semua komentarnya dihapus dan ia tidak bisa berkomentar lagi.')) return;
      panggil('live_' + apa, { kom: kom || 0 }).catch(function () {}); return;
    }
    var b = e.target.closest('[data-op]'); if (!b) return;
    if (b.getAttribute('data-op') === 'hapus' && !confirm('Hapus chat ini beserta semua pesannya? Tidak bisa dikembalikan.')) return;
    panggil(b.getAttribute('data-op')).catch(function () {});
  });
  function kirim() {
    var t = ruang.querySelector('textarea'), b = ruang.querySelector('form button'), x = t.value.trim(); if (!x || b.disabled) return;
    b.disabled = true; (buka === LIVE ? panggil('live_reply', { text: x, kom: balas ? balas.id : 0 }).then(function () { pilihBalas(null); }) : panggil('balas', { text: x })).then(function () { if (t.value.trim() === x) t.value = ''; }).catch(function () {}).then(function () { b.disabled = false; t.focus(); });
  }
  ruang.addEventListener('submit', function (e) { e.preventDefault(); kirim(); });
  ruang.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && e.target.tagName === 'TEXTAREA') { e.preventDefault(); kirim(); } });
  panggil('daftar').catch(function () {});
  setInterval(function () { panggil('daftar').catch(function () {}); }, 5000);
})();
