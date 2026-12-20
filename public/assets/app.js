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

  // Hilangkan notifikasi sukses otomatis
  setTimeout(function () {
    document.querySelectorAll('.alert-success').forEach(function (a) {
      a.style.transition = 'opacity .4s'; a.style.opacity = '0';
      setTimeout(function () { a.remove(); }, 400);
    });
  }, 5000);
})();
