<?php
declare(strict_types=1);

use function app\security\e;

$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Data armada</h1>
      <p class="context">Data master armada bersifat baca saja. Status operasional hanya ditampilkan di halaman penugasan karena status berubah mengikuti perjalanan dan pemeriksaan maintenance.</p>
    </div>
    <div class="page-actions">
      <a class="button button-secondary" href="/operasional/penugasan">Lihat ketersediaan</a>
    </div>
  </div>
</header>

<section class="section" aria-labelledby="fleet-list-title">
  <div class="section-head">
    <h2 id="fleet-list-title">Armada terdaftar</h2>
    <span class="section-count"><?= e((string) count($rows)) ?> armada</span>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h3>Belum ada armada</h3>
      <p>Data armada perlu dimuat melalui seed atau pengelolaan database sebelum penugasan dapat dibuat.</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Daftar armada terdaftar</caption>
        <thead>
          <tr>
            <th scope="col">Nomor polisi</th>
            <th scope="col">Merek dan model</th>
            <th scope="col" class="num">Kapasitas</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <tr>
              <th scope="row" class="nowrap"><?= e((string) ($row['nomor_polisi'] ?? '')) ?></th>
              <td data-label="Merek dan model"><?= e((string) ($row['merek_model'] ?? '')) ?></td>
              <td data-label="Kapasitas" class="nowrap num"><?= e((string) ($row['kapasitas'] ?? '')) ?> kursi</td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
