<?php

/**
 * Dipanggil dari sub_kriteria.php dengan $prefix = 'add' atau 'edit'
 * sudah di-set sebelum include, dan variabel $kriteria_list, $KONSTANTA_OPTIONS
 * sudah tersedia dari scope pemanggil.
 */
$isEdit = ($prefix === 'edit');
?>
<div class="row">
    <div class="col-md-12">
        <div class="form-group">
            <label>Kriteria Induk <span class="text-danger">*</span></label>
            <select class="form-select" name="kriteria_id" id="<?= $prefix ?>_kriteria_id" required>
                <option value="">-- Pilih Kriteria --</option>
                <?php foreach ($kriteria_list as $k): ?>
                    <option value="<?= $k['id'] ?>"><?= htmlspecialchars($k['kode'] . ' - ' . $k['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-group">
            <label>Kode <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="kode" id="<?= $prefix ?>_kode" placeholder="SC1" required>
        </div>
    </div>
    <div class="col-md-8">
        <div class="form-group">
            <label>Nama Sub Kriteria <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="nama" id="<?= $prefix ?>_nama" placeholder="Nama Sub Kriteria" required>
        </div>
    </div>

    <div class="col-md-12">
        <hr class="my-2">
    </div>

    <div class="col-md-6">
        <div class="form-group">
            <label>Tipe Input <span class="text-danger">*</span></label>
            <select class="form-select" name="tipe_input" id="<?= $prefix ?>_tipe_input" required>
                <option value="langsung">Nilai Langsung (mis. tahun, jumlah unit)</option>
                <option value="rasio_konstanta">Rasio thd Konstanta Desa</option>
                <option value="rasio_data">Rasio Dua Data Alternatif</option>
            </select>
            <small class="text-muted">Menentukan berapa field data mentah yang perlu diisi admin saat Penilaian Alternatif.</small>
        </div>
    </div>
    <div class="col-md-6">
        <div class="form-group">
            <label>Arah Penilaian <span class="text-danger">*</span></label>
            <select class="form-select" name="arah" id="<?= $prefix ?>_arah" required>
                <option value="normal">Normal (nilai besar = baik)</option>
                <option value="terbalik">Terbalik (nilai kecil = baik)</option>
            </select>
            <small class="text-muted">Contoh terbalik: Rasio Pemeliharaan, Kesesuaian Anggaran, Efisiensi Biaya.</small>
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-group">
            <label>Satuan Hasil <span class="text-danger">*</span></label>
            <select class="form-select" name="satuan" id="<?= $prefix ?>_satuan" required>
                <option value="%">Persen (%)</option>
                <option value="tahun">Tahun</option>
                <option value="unit">Unit / Jumlah</option>
                <option value="Rp">Rupiah (Rp)</option>
            </select>
        </div>
    </div>
    <div class="col-md-6">
        <div class="form-group">
            <label>Label Field Data Mentah 1 (Pembilang) <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="label_pembilang" id="<?= $prefix ?>_label_pembilang"
                placeholder="mis. Penduduk Terdampak" required>
        </div>
    </div>
    <div class="col-md-6">
        <div class="form-group">
            <label>Format Input Pembilang <span class="text-danger">*</span></label>
            <select class="form-select" name="format_pembilang" id="<?= $prefix ?>_format_pembilang" required>
                <option value="angka">Angka biasa</option>
                <option value="rupiah">Rupiah (Rp, titik ribuan otomatis)</option>
            </select>
            <small class="text-muted">Pilih "Rupiah" kalau field ini berisi nilai uang, mis. Nilai Investasi.</small>
        </div>
    </div>

    <div class="col-md-12" id="<?= $prefix ?>_wrap_konstanta" style="display:none;">
        <div class="form-group">
            <label>Konstanta Desa sebagai Penyebut</label>
            <select class="form-select" name="field_konstanta" id="<?= $prefix ?>_field_konstanta">
                <option value="">-- Pilih Konstanta --</option>
                <?php foreach ($KONSTANTA_OPTIONS as $val => $label): ?>
                    <option value="<?= $val ?>"><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
            <small class="text-muted">Diambil otomatis dari menu Data Desa, admin tidak perlu input ulang.</small>
        </div>
    </div>

    <div class="col-md-6" id="<?= $prefix ?>_wrap_penyebut" style="display:none;">
        <div class="form-group">
            <label>Label Field Data Mentah 2 (Penyebut)</label>
            <input type="text" class="form-control" name="label_penyebut" id="<?= $prefix ?>_label_penyebut"
                placeholder="mis. Total SDM">
        </div>
    </div>
    <div class="col-md-6" id="<?= $prefix ?>_wrap_format_penyebut" style="display:none;">
        <div class="form-group">
            <label>Format Input Penyebut</label>
            <select class="form-select" name="format_penyebut" id="<?= $prefix ?>_format_penyebut">
                <option value="angka">Angka biasa</option>
                <option value="rupiah">Rupiah (Rp, titik ribuan otomatis)</option>
            </select>
        </div>
    </div>
</div>