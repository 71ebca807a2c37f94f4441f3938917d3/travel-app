<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\jam;
use function app\view\rupiah;
use function app\view\status_label;
use function app\view\status_mark;
use function app\view\tanggal_id;

$row = is_array($data['row'] ?? null) ? $data['row'] : [];
$occupied = is_array($data['occupied'] ?? null) ? $data['occupied'] : [];
$csrfToken = is_string($data['csrf_token'] ?? null) ? $data['csrf_token'] : '';
$petugas = is_string($data['petugas'] ?? null) ? $data['petugas'] : '';

$status = (string) ($row['status_perjalanan'] ?? '');
$departureId = (int) ($row['keberangkatan_id'] ?? 0);
$kapasitas = (int) ($row['kapasitas'] ?? 0);
$terjual = (int) ($row['kursi_terjual'] ?? 0);
$tarif = is_numeric($row['tarif_default'] ?? null) ? (float) $row['tarif_default'] : 0.0;
$tarifValue = number_format($tarif, 2, '.', '');
$routeLabel = (string) ($row['kota_asal'] ?? '') . ' ke ' . (string) ($row['kota_tujuan'] ?? '');
$tanggalLabel = tanggal_id((string) ($row['tanggal_berangkat'] ?? ''));
$jamLabel = jam((string) ($row['jam_berangkat'] ?? ''));
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Terbitkan tiket</h1>
      <p class="context">Nama dan telepon penumpang hanya dipakai untuk konfirmasi di layar. Keduanya tidak dikirim ke server dan tidak disimpan di browser.</p>
    </div>
    <div class="page-actions">
      <a class="button button-secondary" href="/tiket">Kembali ke ringkasan</a>
    </div>
  </div>
</header>

<div class="form-layout">
  <div class="form-main">
    <section class="panel" aria-labelledby="ticket-form-title">
      <div class="panel-head">
        <h2 id="ticket-form-title">Data tiket</h2>
        <?= status_mark($status) ?>
      </div>
      <div class="panel-body">
        <?php if ($status !== 'DIJADWALKAN'): ?>
          <div class="empty">
            <h3>Keberangkatan tidak dapat dijual</h3>
            <p>Hanya keberangkatan berstatus dijadwalkan yang menerima tiket baru. Status saat ini adalah <?= e(status_label($status)) ?>.</p>
            <a class="button button-secondary" href="/tiket">Pilih keberangkatan lain</a>
          </div>
        <?php else: ?>
          <form id="ticket-form" method="post" action="/tiket/terbitkan"
                data-route="<?= e($routeLabel) ?>"
                data-date="<?= e($tanggalLabel) ?>"
                data-time="<?= e($jamLabel) ?>"
                data-issued-by="<?= e($petugas) ?>"
                class="stack-form">
            <input type="hidden" name="keberangkatan_id" value="<?= e((string) $departureId) ?>">

            <div class="field">
              <label for="nomor_kursi">Nomor kursi <span class="field-note">Wajib</span></label>
              <input id="nomor_kursi" name="nomor_kursi" type="number"
                     min="1" max="<?= e((string) $kapasitas) ?>" step="1" inputmode="numeric"
                     placeholder="Contoh: 4" required>
              <p class="field-help">Masukkan nomor kursi dari 1 sampai <?= e((string) $kapasitas) ?>.</p>
            </div>

            <div class="field">
              <label for="tarif_dibayar">Tarif dibayar</label>
              <input id="tarif_dibayar" name="tarif_dibayar" type="text"
                     value="<?= e($tarifValue) ?>" readonly>
              <p class="field-help">Tarif mengikuti jadwal. Perubahan harga belum tersedia pada versi ini.</p>
            </div>

            <div class="form-actions">
              <button type="submit" class="button button-primary">Terbitkan tiket</button>
            </div>
          </form>

          <noscript>
            <div class="alert alert-error" role="alert">
              <span class="alert-mark" aria-hidden="true"></span>
              <div class="alert-body">
                <p class="alert-title">JavaScript diperlukan</p>
                <p>Aktifkan JavaScript untuk menerbitkan tiket. Tanpa JavaScript, data penumpang tidak dapat diproses dengan aman.</p>
              </div>
            </div>
          </noscript>
        <?php endif; ?>
      </div>
    </section>

    <section class="panel passenger-panel" aria-labelledby="passenger-title">
      <div class="panel-head">
        <h2 id="passenger-title">Data penumpang</h2>
        <span class="panel-note">Hanya untuk konfirmasi</span>
      </div>
      <div class="panel-body">
        <p class="form-note">Bagian ini berada di luar form. Tidak ada data penumpang yang dikirim, disimpan, atau dimasukkan ke URL.</p>

        <div class="stack-form divider-top">
          <div class="field">
            <label for="pax-nama">Nama penumpang <span class="field-note">(opsional)</span></label>
            <input id="pax-nama" type="text" maxlength="100" autocomplete="off"
                   placeholder="Nama untuk konfirmasi" data-pax-nama>
          </div>

          <div class="field">
            <label for="pax-telepon">Telepon penumpang <span class="field-note">(opsional)</span></label>
            <input id="pax-telepon" type="text" maxlength="20" autocomplete="off"
                   placeholder="Nomor telepon untuk konfirmasi" data-pax-telepon>
          </div>
        </div>

        <p class="form-note divider-top">Setelah tiket terbit, konfirmasi akan muncul di bawah. Gunakan tombol Terbitkan tiket lain untuk membersihkan isian dari halaman.</p>
      </div>
    </section>
  </div>

  <aside class="context-rail" aria-label="Konteks keberangkatan">
    <section class="panel" aria-labelledby="ticket-departure-title">
      <div class="panel-head">
        <h2 id="ticket-departure-title">Keberangkatan</h2>
      </div>
      <div class="panel-body">
        <dl class="detail-meta ticket-summary">
          <div>
            <dt>Rute</dt>
            <dd><?= e($routeLabel) ?></dd>
          </div>
          <div>
            <dt>Tanggal</dt>
            <dd><?= e($tanggalLabel) ?></dd>
          </div>
          <div>
            <dt>Jam</dt>
            <dd><?= e($jamLabel) ?></dd>
          </div>
          <div>
            <dt>Armada</dt>
            <dd><?= e((string) ($row['nomor_polisi'] ?? '')) ?> / <?= e((string) ($row['merek_model'] ?? '')) ?></dd>
          </div>
          <div>
            <dt>Kapasitas</dt>
            <dd><?= e((string) $kapasitas) ?> kursi</dd>
          </div>
          <div>
            <dt>Kursi terjual</dt>
            <dd><?= e((string) $terjual) ?> dari <?= e((string) $kapasitas) ?></dd>
          </div>
          <div>
            <dt>Tarif default</dt>
            <dd><?= e(rupiah($tarif)) ?></dd>
          </div>
        </dl>

        <div class="divider-top">
          <p class="field-help">Kursi terisi saat ini: <strong data-occupied-count><?= e((string) count($occupied)) ?></strong></p>
          <?php if ($occupied === []): ?>
            <p class="form-note">Belum ada kursi terjual pada keberangkatan ini.</p>
          <?php endif; ?>
          <ul class="seat-list" data-occupied-list aria-label="Kursi yang sudah terisi">
            <?php foreach ($occupied as $seat): ?>
              <?php if (!is_int($seat)) { continue; } ?>
              <li class="seat" data-seat="<?= e((string) $seat) ?>"><?= e((string) $seat) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </section>
  </aside>
</div>

<div id="ticket-error" class="form-message" role="alert" aria-live="assertive"></div>
<div id="ticket-result" class="confirm-area" aria-live="polite" hidden></div>
