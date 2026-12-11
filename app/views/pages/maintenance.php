<?php
declare(strict_types=1);

use function app\csrf\token;
use function app\security\e;
use function app\view\status_label;
use function app\view\status_mark;
use function app\view\tanggal_waktu_id;

$reports = is_array($data['reports'] ?? null) ? $data['reports'] : [];
$selected = is_array($data['selected'] ?? null) ? $data['selected'] : null;
$kategoriList = is_array($data['kategori'] ?? null) ? $data['kategori'] : [];
$errors = is_array($data['errors'] ?? null) ? $data['errors'] : [];
$old = is_array($data['old'] ?? null) ? $data['old'] : [];

$selectedId = $selected !== null ? (int) ($selected['laporan_id'] ?? 0) : 0;
$selectedStatus = $selected !== null ? (string) ($selected['status_laporan'] ?? '') : '';
$selectedLabel = $selected !== null
    ? trim((string) ($selected['nomor_polisi'] ?? '') . ', ' . tanggal_waktu_id((string) ($selected['waktu_laporan'] ?? '')))
    : '';

$value = static function (string $key, string $fallback = '') use ($old, $selected): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }
    if ($selected !== null && array_key_exists($key, $selected)) {
        return (string) $selected[$key];
    }
    return $fallback;
};

$showText = static function (mixed $text): string {
    $value = is_scalar($text) ? trim((string) $text) : '';
    return $value !== '' ? $value : 'Belum diisi';
};
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Ping maintenance</h1>
      <p class="context">Periksa laporan yang masuk sesuai urutan waktu. Laporan baru harus diproses terlebih dahulu sebelum dapat diselesaikan.</p>
    </div>
  </div>
</header>

<div class="work-layout">
  <section class="panel" aria-labelledby="ping-list-title">
    <div class="panel-head">
      <h2 id="ping-list-title">Ping aktif</h2>
      <span class="panel-note"><?= e((string) count($reports)) ?> laporan</span>
    </div>

    <?php if ($reports === []): ?>
      <div class="panel-body">
        <div class="empty">
          <h3>Tidak ada ping aktif</h3>
          <p>Semua laporan sudah selesai. Ping baru akan muncul di sini setelah sopir melaporkan masalah armada.</p>
        </div>
      </div>
    <?php else: ?>
      <ul class="record-list">
        <?php foreach ($reports as $report): ?>
          <?php if (!is_array($report)) { continue; } ?>
          <?php $reportId = (int) ($report['laporan_id'] ?? 0); ?>
          <li>
            <a class="record" href="/maintenance?laporan_id=<?= e((string) $reportId) ?>"<?= $reportId === $selectedId ? ' aria-current="page"' : '' ?>>
              <span class="record-main">
                <strong><?= e((string) ($report['nomor_polisi'] ?? '')) ?></strong>
                <span><?= e((string) ($report['nama_sopir'] ?? '')) ?></span>
              </span>
              <span class="record-side">
                <span class="record-time"><?= e(tanggal_waktu_id((string) ($report['waktu_laporan'] ?? ''))) ?></span>
                <?= status_mark((string) ($report['status_laporan'] ?? '')) ?>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="panel" aria-labelledby="ping-detail-title">
    <div class="panel-head">
      <h2 id="ping-detail-title">Pemeriksaan</h2>
      <?php if ($selected !== null): ?>
        <span class="panel-note">Laporan #<?= e((string) $selectedId) ?></span>
      <?php endif; ?>
    </div>

    <div class="panel-body">
      <?php if ($selected === null): ?>
        <div class="empty">
          <h3>Belum ada laporan yang dipilih</h3>
          <p>Pilih salah satu ping aktif di daftar untuk melihat detail dan mengisi hasil pemeriksaan.</p>
        </div>
      <?php else: ?>
        <div class="detail-block">
          <h3><?= e((string) ($selected['nomor_polisi'] ?? '')) ?></h3>
          <p class="panel-note"><?= e((string) ($selected['merek_model'] ?? '')) ?></p>
        </div>

        <dl class="detail-meta">
          <div>
            <dt>Pelapor</dt>
            <dd><?= e((string) ($selected['nama_sopir'] ?? '')) ?></dd>
          </div>
          <div>
            <dt>Waktu ping</dt>
            <dd><?= e(tanggal_waktu_id((string) ($selected['waktu_laporan'] ?? ''))) ?></dd>
          </div>
          <div>
            <dt>Status</dt>
            <dd><?= status_mark($selectedStatus) ?></dd>
          </div>
          <div>
            <dt>Keberangkatan terkait</dt>
            <?php $keberangkatanTerkait = $selected['keberangkatan_id'] ?? null; ?>
            <dd><?= $keberangkatanTerkait !== null ? '#' . e((string) $keberangkatanTerkait) : 'Tidak ada' ?></dd>
          </div>
          <?php if ($selectedStatus === 'DIPROSES' && ($selected['nama_pemeriksa'] ?? null) !== null): ?>
            <div>
              <dt>Ditangani oleh</dt>
              <dd><?= e((string) $selected['nama_pemeriksa']) ?></dd>
            </div>
          <?php endif; ?>
        </dl>

        <?php if ($selectedStatus === 'BARU'): ?>
          <form method="post" action="/maintenance/proses" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e(token('maintenance.proses')) ?>">
            <input type="hidden" name="laporan_id" value="<?= e((string) $selectedId) ?>">

            <div class="field">
              <label for="kategori_masalah">Kategori masalah <span class="field-note">Wajib</span></label>
              <select id="kategori_masalah" name="kategori_masalah" required
                      <?= isset($errors['kategori_masalah']) ? 'aria-invalid="true" aria-describedby="kategori_masalah_error"' : '' ?>>
                <option value="" disabled<?= $value('kategori_masalah') === '' ? ' selected' : '' ?>>Pilih kategori</option>
                <?php foreach ($kategoriList as $kategori): ?>
                  <?php if (!is_string($kategori)) { continue; } ?>
                  <option value="<?= e($kategori) ?>"<?= $value('kategori_masalah') === $kategori ? ' selected' : '' ?>><?= e($kategori) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($errors['kategori_masalah'])): ?>
                <p class="field-error" id="kategori_masalah_error"><?= e((string) $errors['kategori_masalah']) ?></p>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="deskripsi_masalah">Deskripsi masalah <span class="field-note">(opsional)</span></label>
              <textarea id="deskripsi_masalah" name="deskripsi_masalah" maxlength="2000" rows="4" placeholder="Tuliskan gejala atau temuan awal."
                        <?= isset($errors['deskripsi_masalah']) ? 'aria-invalid="true" aria-describedby="deskripsi_masalah_error"' : '' ?>><?= e($value('deskripsi_masalah')) ?></textarea>
              <p class="field-help">Maksimal 2000 karakter. Boleh dikosongkan jika belum ada catatan.</p>
              <?php if (isset($errors['deskripsi_masalah'])): ?>
                <p class="field-error" id="deskripsi_masalah_error"><?= e((string) $errors['deskripsi_masalah']) ?></p>
              <?php endif; ?>
            </div>

            <div class="form-actions">
              <button type="submit" class="button button-primary" data-confirm="<?= e('Proses laporan ' . $selectedLabel . '?') ?>">Proses laporan</button>
            </div>
          </form>
        <?php elseif ($selectedStatus === 'DIPROSES'): ?>
          <div class="detail-block divider-top">
            <h4>Kategori masalah</h4>
            <p class="detail-text"><?= e($showText($selected['kategori_masalah'] ?? null)) ?></p>
          </div>
          <div class="detail-block">
            <h4>Deskripsi masalah</h4>
            <p class="detail-text"><?= e($showText($selected['deskripsi_masalah'] ?? null)) ?></p>
          </div>

          <form method="post" action="/maintenance/selesai" class="stack-form divider-top">
            <input type="hidden" name="_csrf" value="<?= e(token('maintenance.selesai')) ?>">
            <input type="hidden" name="laporan_id" value="<?= e((string) $selectedId) ?>">

            <div class="field">
              <label for="tindakan_perbaikan">Tindakan perbaikan <span class="field-note">(opsional)</span></label>
              <textarea id="tindakan_perbaikan" name="tindakan_perbaikan" maxlength="2000" rows="3" placeholder="Tuliskan tindakan yang dilakukan."
                        <?= isset($errors['tindakan_perbaikan']) ? 'aria-invalid="true" aria-describedby="tindakan_perbaikan_error"' : '' ?>><?= e($value('tindakan_perbaikan')) ?></textarea>
              <?php if (isset($errors['tindakan_perbaikan'])): ?>
                <p class="field-error" id="tindakan_perbaikan_error"><?= e((string) $errors['tindakan_perbaikan']) ?></p>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="hasil_pemeriksaan">Hasil pemeriksaan <span class="field-note">(opsional)</span></label>
              <textarea id="hasil_pemeriksaan" name="hasil_pemeriksaan" maxlength="2000" rows="3" placeholder="Tuliskan kondisi akhir armada."
                        <?= isset($errors['hasil_pemeriksaan']) ? 'aria-invalid="true" aria-describedby="hasil_pemeriksaan_error"' : '' ?>><?= e($value('hasil_pemeriksaan')) ?></textarea>
              <?php if (isset($errors['hasil_pemeriksaan'])): ?>
                <p class="field-error" id="hasil_pemeriksaan_error"><?= e((string) $errors['hasil_pemeriksaan']) ?></p>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="status_kelayakan">Status kelayakan <span class="field-note">Wajib</span></label>
              <select id="status_kelayakan" name="status_kelayakan" required
                      <?= isset($errors['status_kelayakan']) ? 'aria-invalid="true" aria-describedby="status_kelayakan_error"' : '' ?>>
                <option value="" disabled<?= $value('status_kelayakan') === '' ? ' selected' : '' ?>>Pilih status</option>
                <option value="LAYAK"<?= $value('status_kelayakan') === 'LAYAK' ? ' selected' : '' ?>><?= e(status_label('LAYAK')) ?></option>
                <option value="TIDAK_LAYAK"<?= $value('status_kelayakan') === 'TIDAK_LAYAK' ? ' selected' : '' ?>><?= e(status_label('TIDAK_LAYAK')) ?></option>
              </select>
              <p class="field-help">Layak mengembalikan armada tidak aktif ke siaga. Tidak layak menandai armada tidak aktif.</p>
              <?php if (isset($errors['status_kelayakan'])): ?>
                <p class="field-error" id="status_kelayakan_error"><?= e((string) $errors['status_kelayakan']) ?></p>
              <?php endif; ?>
            </div>

            <div class="form-actions">
              <button type="submit" class="button button-primary" data-confirm="<?= e('Selesaikan laporan ' . $selectedLabel . '? Hasil pemeriksaan tidak dapat diubah lagi.') ?>">Selesaikan laporan</button>
            </div>
          </form>
        <?php else: ?>
          <div class="empty">
            <h3>Laporan tidak dapat ditampilkan</h3>
            <p>Laporan ini sudah tidak berada pada status yang dapat diperiksa.</p>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
</div>
