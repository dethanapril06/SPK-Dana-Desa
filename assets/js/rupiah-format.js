/**
 * Helper format input Rupiah — dipakai bersama di semua halaman yang punya
 * field input uang (data_desa.php, penilaian.php, dst).
 *
 * Cara pakai:
 *   1. Muat file ini: <script src="<?= BASE_URL ?>assets/js/rupiah-format.js"></script>
 *   2. Beri class "input-rupiah" pada <input type="text"> yang berisi uang.
 *   3. Panggil attachRupiahFormatting('.input-rupiah') setelah DOM siap
 *      (atau setelah elemen baru ditambahkan secara dinamis, mis. baris tabel baru).
 *   4. Sebelum diproses sebagai angka (di JS), gunakan parseRupiahToNumber(nilai).
 *   5. Di sisi server (PHP), bersihkan titik dengan:
 *      (float) str_replace(['.', ','], ['', '.'], $_POST['field'] ?? 0)
 */

function formatRibuanRupiah(angka) {
  var digitOnly = String(angka == null ? '' : angka).replace(/\D/g, '');
  if (digitOnly === '') return '';
  return digitOnly.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

function parseRupiahToNumber(str) {
  if (str === null || str === undefined || str === '') return 0;
  var cleaned = String(str).replace(/\./g, '').replace(',', '.');
  var n = parseFloat(cleaned);
  return isNaN(n) ? 0 : n;
}

/**
 * Pasang listener format-otomatis pada semua elemen yang cocok dengan selector.
 * Aman dipanggil berkali-kali (mis. tiap kali baris baru ditambahkan) karena
 * memakai flag data-rupiah-bound supaya tidak dobel pasang listener.
 */
function attachRupiahFormatting(selector) {
  document.querySelectorAll(selector).forEach(function (el) {
    if (el.dataset.rupiahBound === '1') return;
    el.dataset.rupiahBound = '1';

    el.addEventListener('input', function () {
      var cursorFromEnd = this.value.length - (this.selectionStart || 0);
      this.value = formatRibuanRupiah(this.value);
      var pos = Math.max(0, this.value.length - cursorFromEnd);
      this.setSelectionRange(pos, pos);
      // Trigger event kustom supaya kode lain (mis. live preview hitung) bisa dengar
      this.dispatchEvent(new Event('rupiah:change', { bubbles: true }));
    });

    // Rapikan nilai awal (mis. dari value yang dikirim server)
    el.value = formatRibuanRupiah(el.value);
  });
}