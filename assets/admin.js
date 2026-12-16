(function () {
  'use strict';
  var $ = function (q, r) { return (r || document).querySelector(q); };
  var menu = $('#adm-menu'), nav = $('#adm-nav');
  menu.addEventListener('click', function () { menu.setAttribute('aria-expanded', nav.classList.toggle('buka')); });

  function kirim(file) {
    var fd = new FormData(); fd.append('nonce', AMR.nonce); fd.append('foto', file);
    return fetch(AMR.unggah, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { throw new Error('Foto terlalu besar untuk server.'); }); })
      .then(function (r) { if (!r.success) throw new Error(r.data); return r.data; });
  }
  // Jendela pilih foto. banyak = boleh memilih beberapa kali.
  function pilih(cb) {
    var d = document.createElement('dialog'); d.className = 'pilih';
    d.innerHTML = '<div class="atas"><h2 style="margin:0">Pilih foto</h2><span><label class="button">Unggah<input type="file" accept="image/jpeg,image/png,image/webp,image/gif" hidden></label> <button type="button" class="button" data-x>Tutup</button></span></div><p role="status"></p><div class="g"></div>';
    document.body.appendChild(d); d.showModal();
    var st = $('p', d), g = $('.g', d);
    function tombol(f) {
      var b = document.createElement('button'), i = document.createElement('img'); b.type = 'button'; i.src = f.url; i.alt = f.title; i.loading = 'lazy'; b.appendChild(i);
      b.addEventListener('click', function () { cb(f); d.close(); }); return b;
    }
    d.addEventListener('close', function () { d.remove(); });
    $('[data-x]', d).addEventListener('click', function () { d.close(); });
    $('input', d).addEventListener('change', function () {
      st.textContent = 'Mengunggah…'; kirim(this.files[0]).then(function (f) { st.textContent = ''; g.prepend(tombol(f)); }).catch(function (e) { st.textContent = e.message; });
    });
    fetch(AMR.foto, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) { r.data.forEach(function (f) { g.appendChild(tombol(f)); }); });
  }
  // Dipakai halaman pengaturan checkout (kolom Gambar).
  window.wp = { media: function () { var f, cb; return { on: function (e, fn) { cb = fn; }, open: function () { pilih(function (x) { f = x; cb(); }); },
    state: function () { return { get: function () { return { first: function () { return { toJSON: function () { return { url: f.url }; } }; } }; } }; } }; } };

  var u = $('[data-utama]');
  if (u) {
    $('[data-pilih]', u).addEventListener('click', function () { pilih(function (f) { var i = $('img', u); i.src = f.url; i.hidden = false; $('[name=thumb]', u).value = f.id; }); });
    $('[data-lepas]', u).addEventListener('click', function () { $('img', u).hidden = true; $('[name=thumb]', u).value = 0; });
  }
  // Tombol foto di samping kolom yang berisi link gambar.
  function tombolFoto(el, label, pakai) {
    if (!el) return;
    var b = document.createElement('button'); b.type = 'button'; b.className = 'button button-small'; b.textContent = label; b.style.marginTop = '6px';
    b.addEventListener('click', function () { pilih(function (f) { pakai(el, f.url); }); }); el.insertAdjacentElement('afterend', b);
  }
  var baris = function (el, url) { el.value = (el.value.trim() ? el.value.trim() + '\n' : '') + url; };
  var ganti = function (el, url) { el.value = url; };
  tombolFoto($('#rgt_gallery'), 'Tambah foto', baris);
  tombolFoto($('#rgt_r_photos'), 'Tambah foto', baris);
  tombolFoto($('#rgt_store_logo'), 'Pilih foto', ganti);
  tombolFoto($('#rgt_store_cover'), 'Pilih foto', ganti);
  tombolFoto($('#rgt_banners'), 'Tambah banner', baris);
  tombolFoto($('#rgt_home_blocks'), 'Tambah banner', function (el, url) { baris(el, 'banner|' + url + '|#/produk|'); });
  tombolFoto($('#rgt_variants'), 'Pasang foto ke baris kursor', function (el, url) {
    var n = el.value.slice(0, el.selectionStart).split('\n').length - 1, l = el.value.split('\n'), p = (l[n] || '').split('|');
    while (p.length < 4) p.push(''); p[3] = url; l[n] = p.join('|'); el.value = l.join('\n');
  });

  var up = $('#foto-unggah');
  if (up) up.addEventListener('change', function () {
    var st = $('#foto-status'), f = Array.prototype.slice.call(this.files), n = 0, gagal = [];
    (function lanjut() {
      if (n >= f.length) { if (gagal.length) { st.textContent = 'Sebagian gagal: ' + gagal.join(' '); } else location.reload(); return; }
      st.textContent = 'Mengunggah ' + (n + 1) + ' dari ' + f.length + '…';
      kirim(f[n]).catch(function (e) { gagal.push(f[n].name + ': ' + e.message); }).then(function () { n++; lanjut(); });
    })();
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-salin]'); if (!b) return;
    navigator.clipboard.writeText(b.getAttribute('data-salin')).then(function () { b.textContent = 'Tersalin'; });
  });
  document.addEventListener('submit', function (e) { var t = e.target.getAttribute('data-tanya'); if (t && !confirm(t)) e.preventDefault(); });
})();
