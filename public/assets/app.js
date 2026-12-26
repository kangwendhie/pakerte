(function () {
  'use strict';

  // Sidebar di layar kecil
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-toggle-sidebar]')) {
      document.body.classList.toggle('sidebar-open');
    } else if (e.target.closest('[data-close-sidebar]')) {
      document.body.classList.remove('sidebar-open');
    }
  });

  // Konfirmasi sebelum submit form berbahaya (hapus, pulihkan, dll.)
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    var btn = e.submitter;
    if (btn && btn.hasAttribute('data-confirm-click')) msg = btn.getAttribute('data-confirm-click');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // Format input uang: 25000 -> 25.000
  function fmt(v) {
    var n = String(v).replace(/\D/g, '');
    return n ? Number(n).toLocaleString('id-ID') : '';
  }
  document.querySelectorAll('input[data-money]').forEach(function (el) {
    el.value = fmt(el.value);
    el.addEventListener('input', function () {
      var pos = el.value.length - el.selectionStart;
      el.value = fmt(el.value);
      var p = Math.max(0, el.value.length - pos);
      el.setSelectionRange(p, p);
    });
  });

  // Ganti daftar kategori kas sesuai jenis transaksi
  var dl = document.getElementById('kategori-list');
  document.querySelectorAll('[data-kategori-switch]').forEach(function (r) {
    r.addEventListener('change', function () {
      if (!dl) return;
      var list = JSON.parse(dl.getAttribute(r.value === 'Keluar' ? 'data-keluar' : 'data-masuk'));
      dl.innerHTML = '';
      list.forEach(function (c) { var o = document.createElement('option'); o.value = c; dl.appendChild(o); });
    });
  });

  // ---------- Pembayaran online ----------

  // Hitung total bulan iuran yang dicentang warga.
  document.querySelectorAll('[data-pay-form]').forEach(function (form) {
    var total = form.querySelector('[data-pay-total]');
    var count = form.querySelector('[data-pay-count]');
    var btn = form.querySelector('[data-pay-submit]');
    function update() {
      var sum = 0, n = 0;
      form.querySelectorAll('input[data-nominal]:checked').forEach(function (c) { sum += Number(c.getAttribute('data-nominal')); n++; });
      if (total) total.textContent = 'Rp ' + sum.toLocaleString('id-ID');
      if (count) count.textContent = n ? n + ' periode dipilih' : 'Centang bulan yang ingin dibayar';
      if (btn) btn.disabled = n === 0;
    }
    form.addEventListener('change', update);
    form.addEventListener('submit', function () { if (btn) { btn.disabled = true; btn.textContent = 'Memproses…'; } });
    update();
  });

  // Tampilkan kode QRIS sebagai gambar QR (pustaka qrcode-generator).
  function makeQr(text) {
    var qr = window.qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    return qr;
  }
  if (window.qrcode) {
    document.querySelectorAll('[data-qris]').forEach(function (el) {
      try {
        el.innerHTML = makeQr(el.getAttribute('data-qris')).createSvgTag({ cellSize: 6, margin: 4, scalable: true });
      } catch (err) {
        el.textContent = 'QR tidak dapat ditampilkan.';
      }
    });
    document.querySelectorAll('[data-qris-download]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var src = document.querySelector('[data-qris]');
        if (!src) return;
        var a = document.createElement('a');
        a.href = makeQr(src.getAttribute('data-qris')).createDataURL(10, 40);
        a.download = btn.getAttribute('data-qris-download') + '.gif';
        document.body.appendChild(a);
        a.click();
        a.remove();
      });
    });
  }

  // Baca kode QRIS dari gambar yang diunggah pengurus (pustaka jsQR).
  document.querySelectorAll('input[data-qris-decode]').forEach(function (input) {
    var target = document.querySelector(input.getAttribute('data-qris-decode'));
    var status = input.parentNode.querySelector('[data-qris-status]');
    function say(msg, ok) {
      if (!status) return;
      status.textContent = msg;
      status.className = ok ? 'pos' : 'neg';
    }
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file || !window.jsQR) return;
      var img = new Image();
      var url = URL.createObjectURL(file);
      img.onload = function () {
        var result = null;
        // Coba beberapa ukuran: foto besar diperkecil agar cepat dibaca.
        [1000, 1600, 600].some(function (max) {
          var scale = Math.min(1, max / Math.max(img.width, img.height));
          var c = document.createElement('canvas');
          c.width = Math.round(img.width * scale);
          c.height = Math.round(img.height * scale);
          var ctx = c.getContext('2d');
          ctx.fillStyle = '#fff';
          ctx.fillRect(0, 0, c.width, c.height);
          ctx.drawImage(img, 0, 0, c.width, c.height);
          var data = ctx.getImageData(0, 0, c.width, c.height);
          result = window.jsQR(data.data, c.width, c.height, { inversionAttempts: 'attemptBoth' });
          return result && result.data;
        });
        URL.revokeObjectURL(url);
        if (result && /^000201/.test(result.data)) {
          if (target) target.value = result.data;
          say('QRIS terbaca ✓ — klik Simpan untuk menyimpan.', true);
        } else if (result && result.data) {
          say('QR terbaca, tetapi bukan kode QRIS. Pastikan gambar adalah QRIS pembayaran.', false);
        } else {
          say('Kode QR tidak terbaca. Gambar tetap disimpan; gunakan foto yang lebih jelas agar nominal bisa terisi otomatis.', false);
        }
      };
      img.onerror = function () { say('File gambar tidak dapat dibaca.', false); };
      img.src = url;
    });
  });

  // Hilangkan notifikasi sukses otomatis
  setTimeout(function () {
    document.querySelectorAll('.alert-success').forEach(function (a) {
      a.style.transition = 'opacity .4s'; a.style.opacity = '0';
      setTimeout(function () { a.remove(); }, 400);
    });
  }, 5000);
})();
