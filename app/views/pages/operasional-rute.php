<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\hari_operasi;
use function app\view\jam;
use function app\view\rupiah;
use function app\view\status_mark;
use function app\view\tanggal_id;

$rute = is_array($data['rute'] ?? null) ? $data['rute'] : [];
$jadwal = is_array($data['jadwal'] ?? null) ? $data['jadwal'] : [];

$durasi = static function (mixed $minutes): string {
    $total = is_numeric($minutes) ? (int) $minutes : 0;
    if ($total <= 0) {
        return 'Tidak dicatat';
    }
    $hours = intdiv($total, 60);
    $rest = $total % 60;
    if ($hours === 0) {
        return $rest . ' menit';
    }
    if ($rest === 0) {
        return $hours . ' jam';
    }
    return $hours . ' jam ' . $rest . ' menit';
};
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Rute dan jadwal</h1>
      <p class="context">Data master rute dan jadwal layanan bersifat baca saja pada versi ini. Perubahan master dilakukan langsung di database oleh pengelola sistem.</p>
    </div>
  </div>
</header>

<section class="section" aria-labelledby="route-list-title">
  <div class="section-head">
    <h2 id="route-list-title">Rute</h2>
    <span class="section-count"><?= e((string) count($rute)) ?> rute</span>
  </div>

  <?php if ($rute === []): ?>
    <div class="empty">
      <h3>Belum ada rute</h3>
      <p>Rute perlu dimuat melalui seed atau pengelolaan database sebelum jadwal dapat dibuat.</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Daftar rute</caption>
        <thead>
          <tr>
            <th scope="col">Kode</th>
            <th scope="col">Asal</th>
            <th scope="col">Tujuan</th>
            <th scope="col" class="num">Jarak</th>
            <th scope="col" class="num">Estimasi durasi</th>
            <th scope="col">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rute as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <tr>
              <th scope="row" class="nowrap"><?= e((string) ($row['kode_rute'] ?? '')) ?></th>
              <td data-label="Asal"><?= e((string) ($row['kota_asal'] ?? '')) ?></td>
              <td data-label="Tujuan"><?= e((string) ($row['kota_tujuan'] ?? '')) ?></td>
              <td data-label="Jarak" class="nowrap num"><?= e((string) ($row['jarak_km'] ?? '')) ?> km</td>
              <td data-label="Estimasi durasi" class="nowrap num"><?= e($durasi($row['estimasi_durasi_menit'] ?? null)) ?></td>
              <td data-label="Status"><?= status_mark((string) ($row['status_rute'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="section" aria-labelledby="schedule-list-title">
  <div class="section-head">
    <h2 id="schedule-list-title">Jadwal layanan</h2>
    <span class="section-count"><?= e((string) count($jadwal)) ?> jadwal</span>
  </div>

  <?php if ($jadwal === []): ?>
    <div class="empty">
      <h3>Belum ada jadwal layanan</h3>
      <p>Jadwal aktif dibutuhkan untuk membuat keberangkatan. Hubungi pengelola sistem jika daftar ini kosong.</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Daftar jadwal layanan</caption>
        <thead>
          <tr>
            <th scope="col">Rute</th>
            <th scope="col">Hari</th>
            <th scope="col" class="num">Jam</th>
            <th scope="col" class="num">Tarif default</th>
            <th scope="col">Armada default</th>
            <th scope="col">Berlaku</th>
            <th scope="col">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($jadwal as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <tr>
              <th scope="row">
                <div class="cell-stack">
                  <span><?= e((string) ($row['kota_asal'] ?? '')) ?> ke <?= e((string) ($row['kota_tujuan'] ?? '')) ?></span>
                  <span class="cell-muted"><?= e((string) ($row['kode_rute'] ?? '')) ?></span>
                </div>
              </th>
              <td data-label="Hari"><?= e(hari_operasi($row['hari_operasi'] ?? 0)) ?></td>
              <td data-label="Jam" class="nowrap num"><?= e(jam((string) ($row['jam_berangkat'] ?? ''))) ?></td>
              <td data-label="Tarif default" class="nowrap num"><?= e(rupiah($row['tarif_default'] ?? null)) ?></td>
              <td data-label="Armada default"><?= (string) ($row['nomor_polisi_default'] ?? '') !== '' ? e((string) $row['nomor_polisi_default']) : 'Tidak ada' ?></td>
              <td data-label="Berlaku" class="nowrap">
                <?= e(tanggal_id((string) ($row['tanggal_mulai'] ?? ''))) ?>
                <span class="cell-muted">sampai <?= ($row['tanggal_akhir'] ?? null) !== null ? e(tanggal_id((string) $row['tanggal_akhir'])) : 'tanpa batas' ?></span>
              </td>
              <td data-label="Status"><?= status_mark((string) ($row['status_layanan'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
