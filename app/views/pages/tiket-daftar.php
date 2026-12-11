<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\jam;
use function app\view\rupiah;
use function app\view\status_mark;
use function app\view\tanggal_id;
use function app\view\tanggal_waktu_id;

$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$page = (int) ($data['page'] ?? 1);
$perPage = (int) ($data['per_page'] ?? 25);
$total = (int) ($data['total'] ?? 0);
$totalPage = (int) ($data['total_page'] ?? 1);

$pageUrl = static function (int $target) use ($perPage): string {
    return '/tiket/daftar?' . http_build_query([
        'page' => $target,
        'per_page' => $perPage,
    ]);
};
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Tiket saya</h1>
      <p class="context">Daftar tiket yang diterbitkan oleh akun Anda. Halaman ini tidak memuat data penumpang dan tidak menyediakan perubahan atau pembatalan tiket.</p>
    </div>
    <div class="page-actions">
      <a class="button button-secondary" href="/tiket">Ringkasan tiket</a>
    </div>
  </div>
</header>

<section class="section" aria-labelledby="ticket-list-title">
  <div class="section-head">
    <h2 id="ticket-list-title">Riwayat penerbitan</h2>
    <span class="section-count"><?= e((string) $total) ?> tiket</span>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h3>Belum ada tiket yang diterbitkan</h3>
      <p>Tiket yang Anda terbitkan dari halaman ringkasan akan muncul di sini, terbaru lebih dulu.</p>
      <a class="button button-secondary" href="/tiket">Buka ringkasan keberangkatan</a>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Daftar tiket yang diterbitkan akun ini</caption>
        <thead>
          <tr>
            <th scope="col">Kode tiket</th>
            <th scope="col">Rute</th>
            <th scope="col">Tanggal</th>
            <th scope="col" class="num">Jam</th>
            <th scope="col" class="num">Kursi</th>
            <th scope="col" class="num">Tarif</th>
            <th scope="col">Status</th>
            <th scope="col">Waktu terbit</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <tr>
              <th scope="row" class="nowrap"><span class="ticket-code-cell"><?= e((string) ($row['kode_tiket'] ?? '')) ?></span></th>
              <td data-label="Rute"><?= e((string) ($row['kota_asal'] ?? '')) ?> ke <?= e((string) ($row['kota_tujuan'] ?? '')) ?></td>
              <td data-label="Tanggal" class="nowrap"><?= e(tanggal_id((string) ($row['tanggal_berangkat'] ?? ''))) ?></td>
              <td data-label="Jam" class="nowrap num"><?= e(jam((string) ($row['jam_berangkat'] ?? ''))) ?></td>
              <td data-label="Kursi" class="nowrap num"><?= e((string) ($row['nomor_kursi'] ?? '')) ?></td>
              <td data-label="Tarif" class="nowrap num"><?= e(rupiah($row['tarif_dibayar'] ?? null)) ?></td>
              <td data-label="Status"><?= status_mark((string) ($row['status_tiket'] ?? '')) ?></td>
              <td data-label="Waktu terbit" class="nowrap"><?= e(tanggal_waktu_id((string) ($row['waktu_terbit'] ?? ''))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <nav class="pagination" aria-label="Navigasi halaman tiket">
      <span class="pagination-info">Halaman <?= e((string) $page) ?> dari <?= e((string) $totalPage) ?>. Total <?= e((string) $total) ?> tiket.</span>

      <?php if ($page > 1): ?>
        <a class="button button-secondary" href="<?= e($pageUrl($page - 1)) ?>" rel="prev">Sebelumnya</a>
      <?php else: ?>
        <span class="button button-secondary is-disabled" aria-disabled="true">Sebelumnya</span>
      <?php endif; ?>

      <?php if ($page < $totalPage): ?>
        <a class="button button-secondary" href="<?= e($pageUrl($page + 1)) ?>" rel="next">Berikutnya</a>
      <?php else: ?>
        <span class="button button-secondary is-disabled" aria-disabled="true">Berikutnya</span>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
