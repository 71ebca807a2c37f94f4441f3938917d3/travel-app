<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\jam;
use function app\view\rupiah;
use function app\view\status_mark;
use function app\view\tanggal_id;

$summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$totalRute = (int) ($summary['total_rute'] ?? 0);
$totalJadwal = (int) ($summary['total_jadwal'] ?? 0);
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Ringkasan tiket</h1>
      <p class="context">Keberangkatan mendatang yang masih berstatus dijadwalkan dapat dijual. Kursi terisi dan status armada ditampilkan sebelum tiket diterbitkan.</p>
    </div>
  </div>

  <dl class="record-strip" aria-label="Ringkasan keberangkatan">
    <div>
      <dt>Rute pada jadwal mendatang</dt>
      <dd><?= e((string) $totalRute) ?></dd>
    </div>
    <div>
      <dt>Jadwal pada keberangkatan mendatang</dt>
      <dd><?= e((string) $totalJadwal) ?></dd>
    </div>
    <div>
      <dt>Keberangkatan mendatang</dt>
      <dd><?= e((string) count($rows)) ?></dd>
    </div>
  </dl>
</header>

<section class="section" id="keberangkatan-mendatang" aria-labelledby="departures-title">
  <div class="section-head">
    <h2 id="departures-title">Keberangkatan mendatang</h2>
    <span class="section-count">Urut tanggal dan jam</span>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h3>Belum ada keberangkatan mendatang</h3>
      <p>Admin operasional belum membuat keberangkatan, atau semua jadwal sudah lewat. Periksa kembali setelah penugasan baru dibuat.</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Keberangkatan mendatang yang dapat dijual</caption>
        <thead>
          <tr>
            <th scope="col">Tanggal</th>
            <th scope="col" class="num">Jam</th>
            <th scope="col">Rute</th>
            <th scope="col">Armada</th>
            <th scope="col" class="num">Kursi</th>
            <th scope="col" class="num">Tarif</th>
            <th scope="col">Status perjalanan</th>
            <th scope="col">Status armada</th>
            <th scope="col" class="align-right">Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <?php
              $status = (string) ($row['status_perjalanan'] ?? '');
              $departureId = (int) ($row['keberangkatan_id'] ?? 0);
              $terjual = (int) ($row['kursi_terjual'] ?? 0);
              $kapasitas = (int) ($row['kapasitas'] ?? 0);
            ?>
            <tr>
              <th scope="row" class="nowrap"><?= e(tanggal_id((string) ($row['tanggal_berangkat'] ?? ''))) ?></th>
              <td data-label="Jam" class="nowrap num"><?= e(jam((string) ($row['jam_berangkat'] ?? ''))) ?></td>
              <td data-label="Rute">
                <div class="cell-stack">
                  <span><?= e((string) ($row['kota_asal'] ?? '')) ?> ke <?= e((string) ($row['kota_tujuan'] ?? '')) ?></span>
                  <span class="cell-muted"><?= e((string) ($row['kode_rute'] ?? '')) ?></span>
                </div>
              </td>
              <td data-label="Armada">
                <div class="cell-stack">
                  <span><?= e((string) ($row['nomor_polisi'] ?? '')) ?></span>
                  <span class="cell-muted"><?= e((string) ($row['merek_model'] ?? '')) ?></span>
                </div>
              </td>
              <td data-label="Kursi" class="nowrap num"><?= e((string) $terjual) ?> / <?= e((string) $kapasitas) ?></td>
              <td data-label="Tarif" class="nowrap num"><?= e(rupiah($row['tarif_default'] ?? null)) ?></td>
              <td data-label="Status perjalanan"><?= status_mark($status) ?></td>
              <td data-label="Status armada"><?= status_mark((string) ($row['status_armada'] ?? '')) ?></td>
              <td data-label="Tindakan" class="align-right">
                <?php if ($status === 'DIJADWALKAN'): ?>
                  <a class="button button-quiet" href="/tiket/terbitkan?keberangkatan_id=<?= e((string) $departureId) ?>">Terbitkan tiket</a>
                <?php else: ?>
                  <span class="cell-muted">Tidak dapat dijual</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
