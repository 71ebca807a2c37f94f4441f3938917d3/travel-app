<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\jam;
use function app\view\rupiah;
use function app\view\tanggal_id;

$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Terbitkan tiket</h1>
      <p class="context">Pilih keberangkatan yang akan dijual. Hanya keberangkatan berstatus dijadwalkan yang dapat menerima tiket baru.</p>
    </div>
    <div class="page-actions">
      <a class="button button-secondary" href="/tiket">Kembali ke ringkasan</a>
    </div>
  </div>
</header>

<section class="section" aria-labelledby="pilih-keberangkatan-title">
  <div class="section-head">
    <h2 id="pilih-keberangkatan-title">Keberangkatan yang dapat dijual</h2>
    <span class="section-count">Urut tanggal dan jam</span>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h3>Belum ada keberangkatan yang dapat dijual</h3>
      <p>Admin operasional belum membuat keberangkatan, atau semua jadwal sudah lewat. Periksa kembali setelah penugasan baru dibuat.</p>
      <a class="button button-secondary" href="/tiket">Kembali ke ringkasan</a>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Keberangkatan yang dapat dijual</caption>
        <thead>
          <tr>
            <th scope="col">Tanggal</th>
            <th scope="col" class="num">Jam</th>
            <th scope="col">Rute</th>
            <th scope="col">Armada</th>
            <th scope="col" class="num">Kursi</th>
            <th scope="col" class="num">Tarif</th>
            <th scope="col" class="align-right">Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <?php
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
              <td data-label="Tindakan" class="align-right">
                <a class="button button-quiet" href="/tiket/terbitkan?keberangkatan_id=<?= e((string) $departureId) ?>">Terbitkan tiket</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
