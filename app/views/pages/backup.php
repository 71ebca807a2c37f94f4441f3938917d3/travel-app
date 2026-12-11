<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\status_mark;
use function app\view\tanggal_waktu_id;

$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$lastRun = is_array($data['last_run'] ?? null) ? $data['last_run'] : null;
$lastSuccess = is_array($data['last_success'] ?? null) ? $data['last_success'] : null;
$lastRestore = is_array($data['last_restore'] ?? null) ? $data['last_restore'] : null;
$ageHours = is_int($data['age_hours'] ?? null) ? $data['age_hours'] : null;
$stale = ($data['stale'] ?? false) === true;
$staleHours = (int) ($data['stale_hours'] ?? 26);

$text = static fn(array $row, string $key): string => is_string($row[$key] ?? null) ? (string) $row[$key] : '';
$eventTime = static function (array $row): string {
    $selesai = is_string($row['waktu_selesai'] ?? null) ? $row['waktu_selesai'] : '';
    return $selesai !== '' ? $selesai : (is_string($row['waktu_catat'] ?? null) ? $row['waktu_catat'] : '');
};
$formatBytes = static function (mixed $value): string {
    if ($value === null || $value === '' || !is_numeric($value)) {
        return '—';
    }
    $bytes = (float) $value;
    if ($bytes < 1024) {
        return number_format($bytes, 0, ',', '.') . ' B';
    }
    if ($bytes < 1048576) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    if ($bytes < 1073741824) {
        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
    return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
};
$formatAge = static function (?int $hours): string {
    if ($hours === null) {
        return 'Belum ada';
    }
    if ($hours < 1) {
        return 'Kurang dari 1 jam';
    }
    if ($hours < 48) {
        return $hours . ' jam';
    }
    return intdiv($hours, 24) . ' hari';
};
$jenisLabel = static fn(string $jenis): string => match ($jenis) {
    'BACKUP' => 'Backup',
    'RESTORE_TEST' => 'Uji restore',
    default => $jenis,
};

$lastRunFailed = $lastRun !== null && $text($lastRun, 'status') === 'GAGAL';
$lastRunMessage = $lastRun !== null ? $text($lastRun, 'pesan') : '';
$lastSuccessTime = $lastSuccess !== null ? tanggal_waktu_id($eventTime($lastSuccess)) : '';
$lastRestoreTime = $lastRestore !== null ? tanggal_waktu_id($eventTime($lastRestore)) : '';
$lastRestoreStatus = $lastRestore !== null ? $text($lastRestore, 'status') : '';
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Backup</h1>
      <p class="context">Status backup terakhir dan riwayat eksekusi dari server backup. Halaman ini hanya membaca catatan; backup dijalankan dari terminal, bukan dari aplikasi.</p>
    </div>
  </div>

  <dl class="record-strip" aria-label="Ringkasan backup">
    <div>
      <dt>Backup sukses terakhir</dt>
      <dd><?= e($lastSuccess !== null ? $lastSuccessTime : 'Belum ada') ?></dd>
    </div>
    <div>
      <dt>Umur backup</dt>
      <dd><?= e($formatAge($ageHours)) ?></dd>
    </div>
    <div>
      <dt>Ukuran file</dt>
      <dd><?= e($lastSuccess !== null ? $formatBytes($lastSuccess['ukuran_byte'] ?? null) : '—') ?></dd>
    </div>
    <div>
      <dt>Uji restore terakhir</dt>
      <dd>
        <?= e($lastRestore !== null ? $lastRestoreTime : 'Belum ada') ?>
        <?php if ($lastRestoreStatus !== ''): ?>
          <?= status_mark($lastRestoreStatus) ?>
        <?php endif; ?>
      </dd>
    </div>
  </dl>
</header>

<?php if ($lastRunFailed): ?>
  <div class="alert alert-error" role="alert">
    <span class="alert-mark" aria-hidden="true"></span>
    <div class="alert-body">
      <p class="alert-title">Backup terakhir gagal</p>
      <p>
        Eksekusi pada <?= e($lastRun !== null ? tanggal_waktu_id($eventTime($lastRun)) : '') ?> tidak selesai.
        <?= $lastRunMessage !== '' ? e($lastRunMessage) : 'Periksa log server backup.' ?>
      </p>
      <?php if ($stale): ?>
        <p>Backup sukses terakhir: <?= e($lastSuccess !== null ? $lastSuccessTime : 'belum pernah ada') ?>.</p>
      <?php endif; ?>
    </div>
  </div>
<?php elseif ($stale): ?>
  <div class="alert alert-error" role="alert">
    <span class="alert-mark" aria-hidden="true"></span>
    <div class="alert-body">
      <p class="alert-title">Backup perlu dijalankan</p>
      <p>
        <?php if ($lastSuccess === null): ?>
          Belum ada backup sukses yang tercatat.
        <?php else: ?>
          Backup sukses terakhir <?= e($lastSuccessTime) ?>, lebih dari <?= e((string) $staleHours) ?> jam lalu.
        <?php endif; ?>
        Jalankan skrip backup dari terminal server backup.
      </p>
    </div>
  </div>
<?php endif; ?>

<section class="section" aria-labelledby="backup-history-title">
  <div class="section-head">
    <h2 id="backup-history-title">Riwayat backup</h2>
    <span class="section-count"><?= e((string) count($rows)) ?> catatan terakhir</span>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h3>Belum ada catatan backup</h3>
      <p>Jalankan skrip backup dari terminal di server backup. Setelah selesai, skrip mencatat statusnya ke database dan halaman ini akan menampilkannya.</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Riwayat backup dan uji restore</caption>
        <thead>
          <tr>
            <th scope="col">Waktu</th>
            <th scope="col">Jenis</th>
            <th scope="col">Status</th>
            <th scope="col">File</th>
            <th scope="col" class="num">Ukuran</th>
            <th scope="col">Dicatat oleh</th>
            <th scope="col">Pesan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <?php
              $jenis = $text($row, 'jenis');
              $status = $text($row, 'status');
              $file = $text($row, 'nama_file');
              $checksum = $text($row, 'checksum_sha256');
              $pesan = $text($row, 'pesan');
              $dicatat = $text($row, 'dicatat_oleh');
            ?>
            <tr>
              <th scope="row" class="nowrap"><?= e(tanggal_waktu_id($eventTime($row))) ?></th>
              <td data-label="Jenis"><?= e($jenisLabel($jenis)) ?></td>
              <td data-label="Status"><?= $status !== '' ? status_mark($status) : '—' ?></td>
              <td data-label="File">
                <?php if ($file !== ''): ?>
                  <div class="cell-stack">
                    <span class="mono"><?= e($file) ?></span>
                    <?php if ($checksum !== ''): ?>
                      <span class="cell-muted mono"><?= e($checksum) ?></span>
                    <?php endif; ?>
                  </div>
                <?php else: ?>
                  —
                <?php endif; ?>
              </td>
              <td data-label="Ukuran" class="nowrap num"><?= e($formatBytes($row['ukuran_byte'] ?? null)) ?></td>
              <td data-label="Dicatat oleh"><?= e($dicatat) ?></td>
              <td data-label="Pesan"><?= $pesan !== '' ? e($pesan) : '—' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
