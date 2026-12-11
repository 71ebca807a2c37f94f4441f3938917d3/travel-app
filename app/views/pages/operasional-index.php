<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\jam;
use function app\view\status_mark;
use function app\view\tanggal_id;

$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$armada = (int) ($data['armada'] ?? 0);
$rute = (int) ($data['rute'] ?? 0);
$jadwal = (int) ($data['jadwal'] ?? 0);
$isSuper = ($data['is_super'] ?? false) === true;
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Ringkasan operasional</h1>
      <p class="context">Tujuh hari ke depan, diurutkan menurut waktu keberangkatan. Buka halaman penugasan untuk melihat ketersediaan armada dan mengubah penugasan yang masih dijadwalkan.</p>
    </div>
    <?php if (!$isSuper): ?>
      <div class="page-actions">
        <a class="button button-primary" href="/operasional/penugasan">Buat penugasan</a>
      </div>
    <?php endif; ?>
  </div>

  <dl class="record-strip" aria-label="Ringkasan data operasional">
    <div>
      <dt>Armada terdaftar</dt>
      <dd><?= e((string) $armada) ?></dd>
    </div>
    <div>
      <dt>Rute aktif</dt>
      <dd><?= e((string) $rute) ?></dd>
    </div>
    <div>
      <dt>Jadwal aktif</dt>
      <dd><?= e((string) $jadwal) ?></dd>
    </div>
    <div>
      <dt>Keberangkatan tujuh hari</dt>
      <dd><?= e((string) count($rows)) ?></dd>
    </div>
  </dl>
</header>

<section class="section" aria-labelledby="upcoming-title">
  <div class="section-head">
    <h2 id="upcoming-title">Keberangkatan tujuh hari ke depan</h2>
    <span class="section-count"><?= e((string) count($rows)) ?> keberangkatan</span>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h3>Belum ada keberangkatan dalam tujuh hari ke depan</h3>
      <p>Buat penugasan pada halaman penugasan. Pastikan hari pada jadwal cocok dengan tanggal yang dipilih.</p>
      <a class="button button-secondary" href="/operasional/penugasan">Buka penugasan</a>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Keberangkatan tujuh hari ke depan</caption>
        <thead>
          <tr>
            <th scope="col">Tanggal</th>
            <th scope="col" class="num">Jam</th>
            <th scope="col">Rute</th>
            <th scope="col">Armada</th>
            <th scope="col">Sopir</th>
            <th scope="col" class="num">Kursi</th>
            <th scope="col">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <tr>
              <th scope="row" class="nowrap"><?= e(tanggal_id((string) ($row['tanggal_berangkat'] ?? ''))) ?></th>
              <td data-label="Jam" class="nowrap num"><?= e(jam((string) ($row['jam_berangkat'] ?? ''))) ?></td>
              <td data-label="Rute">
                <div class="cell-stack">
                  <span><?= e((string) ($row['kota_asal'] ?? '')) ?> ke <?= e((string) ($row['kota_tujuan'] ?? '')) ?></span>
                  <span class="cell-muted"><?= e((string) ($row['kode_rute'] ?? '')) ?></span>
                </div>
              </td>
              <td data-label="Armada"><?= e((string) ($row['nomor_polisi'] ?? '')) ?></td>
              <td data-label="Sopir"><?= e((string) ($row['nama_sopir'] ?? '')) ?></td>
              <td data-label="Kursi" class="nowrap num"><?= e((string) (int) ($row['kursi_terjual'] ?? 0)) ?> / <?= e((string) (int) ($row['kapasitas'] ?? 0)) ?></td>
              <td data-label="Status"><?= status_mark((string) ($row['status_perjalanan'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
