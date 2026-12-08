        <footer class="footer">
          <div class="container-fluid d-flex justify-content-between">
            <nav class="pull-left">
              <ul class="nav">
                                <li class="nav-item">
                                    <a class="nav-link" href="<?= BASE_URL ?>kepala-desa/dashboard.php">
                                        SPK Dana Desa
                                    </a>
                                </li>
              </ul>
            </nav>
            <div class="copyright">
              &copy; <?= date('Y') ?> SPK Dana Desa - Metode AHP
            </div>
          </div>
        </footer>
      </div>
    </div>

    <!--   Core JS Files   -->
    <script src="<?= BASE_URL ?>assets/js/core/jquery-3.7.1.min.js"></script>
    <script src="<?= BASE_URL ?>assets/js/core/popper.min.js"></script>
    <script src="<?= BASE_URL ?>assets/js/core/bootstrap.min.js"></script>

    <!-- jQuery Scrollbar -->
    <script src="<?= BASE_URL ?>assets/js/plugin/jquery-scrollbar/jquery.scrollbar.min.js"></script>

    <!-- Datatables -->
    <script src="<?= BASE_URL ?>assets/js/plugin/datatables/datatables.min.js"></script>

    <!-- Sweet Alert -->
    <script src="<?= BASE_URL ?>assets/js/plugin/sweetalert/sweetalert.min.js"></script>

    <!-- Kaiadmin JS -->
    <script src="<?= BASE_URL ?>assets/js/kaiadmin.min.js"></script>

    <!-- Search Menu -->
    <script>
    $(document).ready(function () {
        // Daftar menu yang bisa dicari
        var menuItems = [
            { name: 'Dashboard', icon: 'fas fa-home', url: '<?= BASE_URL ?>kepala-desa/dashboard.php', section: 'Menu' },
            { name: 'Kriteria', icon: 'fas fa-list', url: '<?= BASE_URL ?>kepala-desa/kriteria.php', section: 'Master Data' },
            { name: 'Sub Kriteria', icon: 'fas fa-th-list', url: '<?= BASE_URL ?>kepala-desa/sub_kriteria.php', section: 'Master Data' },
            { name: 'Alternatif (Program)', icon: 'fas fa-project-diagram', url: '<?= BASE_URL ?>kepala-desa/alternatif.php', section: 'Master Data' },
            { name: 'Data Desa', icon: 'fas fa-chart-pie', url: '<?= BASE_URL ?>kepala-desa/data_desa.php', section: 'Master Data' },
            { name: 'Data Penduduk', icon: 'fas fa-users', url: '<?= BASE_URL ?>kepala-desa/penduduk.php', section: 'Master Data' },
            { name: 'Periode Tampilan', icon: 'fas fa-calendar-alt', url: '<?= BASE_URL ?>kepala-desa/periode.php', section: 'Master Data' },
            { name: 'Perbandingan Kriteria', icon: 'fas fa-balance-scale', url: '<?= BASE_URL ?>kepala-desa/perbandingan_kriteria.php', section: 'Perhitungan AHP' },
            { name: 'Perbandingan Sub Kriteria', icon: 'fas fa-exchange-alt', url: '<?= BASE_URL ?>kepala-desa/perbandingan_sub_kriteria.php', section: 'Perhitungan AHP' },
            { name: 'Penilaian Alternatif', icon: 'fas fa-clipboard-check', url: '<?= BASE_URL ?>kepala-desa/penilaian.php', section: 'Perhitungan AHP' },
            { name: 'Hasil & Ranking', icon: 'fas fa-trophy', url: '<?= BASE_URL ?>kepala-desa/hasil.php', section: 'Perhitungan AHP' },
            { name: 'Pesan & Pengaduan', icon: 'fas fa-envelope', url: '<?= BASE_URL ?>kepala-desa/pesan.php', section: 'Lainnya' },
            { name: 'Profil Saya', icon: 'fas fa-user-circle', url: '<?= BASE_URL ?>kepala-desa/profil.php', section: 'Akun' },
            { name: 'Logout', icon: 'fas fa-sign-out-alt', url: '<?= BASE_URL ?>logout.php', section: 'Akun' },
        ];

        function searchMenu(query, resultsContainer) {
            resultsContainer.empty();
            if (!query || query.length < 1) {
                resultsContainer.removeClass('show');
                return;
            }

            var q = query.toLowerCase();
            var results = menuItems.filter(function (item) {
                return item.name.toLowerCase().indexOf(q) !== -1 ||
                       item.section.toLowerCase().indexOf(q) !== -1;
            });

            if (results.length === 0) {
                resultsContainer.html('<div class="search-no-result"><i class="fa fa-search me-1"></i> Tidak ditemukan</div>');
            } else {
                results.forEach(function (item, idx) {
                    resultsContainer.append(
                        '<a href="' + item.url + '" class="search-result-item" data-index="' + idx + '">' +
                        '<i class="' + item.icon + '"></i>' +
                        '<span>' + item.name + '</span>' +
                        '<span class="sr-section">' + item.section + '</span>' +
                        '</a>'
                    );
                });
            }
            resultsContainer.addClass('show');
        }

        // Desktop search
        $('#searchMenuDesktop').on('input', function () {
            searchMenu($(this).val(), $('#searchResultsDesktop'));
        });

        // Mobile search
        $('#searchMenuMobile').on('input', function () {
            searchMenu($(this).val(), $('#searchResultsMobile'));
        });

        // Keyboard navigation
        $(document).on('keydown', '#searchMenuDesktop, #searchMenuMobile', function (e) {
            var container = $(this).siblings('.search-results-dropdown');
            var items = container.find('.search-result-item');
            var active = container.find('.search-result-item.active');
            var idx = items.index(active);

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!items.length) return;
                idx = (idx + 1) % items.length;
                items.removeClass('active').eq(idx).addClass('active');
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (!items.length) return;
                idx = idx <= 0 ? items.length - 1 : idx - 1;
                items.removeClass('active').eq(idx).addClass('active');
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (active.length) {
                    window.location.href = active.attr('href');
                }
            } else if (e.key === 'Escape') {
                container.removeClass('show');
                $(this).blur();
            }
        });

        // Tutup dropdown jika klik di luar
        $(document).on('click', function (e) {
            if (!$(e.target).closest('.input-group').length) {
                $('.search-results-dropdown').removeClass('show');
            }
        });

        // Fokus kembali tampilkan hasil
        $(document).on('focus', '#searchMenuDesktop', function () {
            if ($(this).val().length > 0) {
                searchMenu($(this).val(), $('#searchResultsDesktop'));
            }
        });
        $(document).on('focus', '#searchMenuMobile', function () {
            if ($(this).val().length > 0) {
                searchMenu($(this).val(), $('#searchResultsMobile'));
            }
        });
    });
    </script>
  </body>
</html>
