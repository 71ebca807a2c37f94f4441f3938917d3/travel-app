<?php
declare(strict_types=1);

use function app\csrf\token;
use function app\security\e;
use function app\view\hari_operasi;
use function app\view\jam;
use function app\view\rupiah;
use function app\view\status_label;
use function app\view\status_mark;
use function app\view\tanggal_id;

$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$jadwalList = is_array($data['jadwal'] ?? null) ? $data['jadwal'] : [];
$armadaList = is_array($data['armada'] ?? null) ? $data['armada'] : [];
$sopirList = is_array($data['sopir'] ?? null) ? $data['sopir'] : [];
$isAdmin = ($data['is_admin'] ?? false) === true;

$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Penugasan</h1>
      <p class="context">Keberangkatan hanya dapat diubah atau dibatalkan selama berstatus dijadwalkan. Ketersediaan armada ditampilkan pada halaman ini.</p>
    </div>
  </div>
</header>

<div class="work-layout">
  <section class="section" aria-labelledby="assignment-list-title">
    <div class="section-head">
      <h2 id="assignment-list-title">Daftar keberangkatan</h2>
      <span class="section-count">Hari ini dan riwayat tujuh hari</span>
    </div>

    <?php if ($rows === []): ?>
      <div class="empty">
        <h3>Belum ada keberangkatan</h3>
        <p>Gunakan form di samping untuk membuat keberangkatan pertama dari jadwal yang aktif.</p>
      </div>
    <?php else: ?>
      <div class="table-scroll">
        <table>
          <caption class="visually-hidden">Daftar keberangkatan dan tindakan penugasan</caption>
          <thead>
            <tr>
              <th scope="col">Tanggal</th>
              <th scope="col" class="num">Jam</th>
              <th scope="col">Rute</th>
              <th scope="col">Armada</th>
              <th scope="col">Sopir</th>
              <th scope="col" class="num">Kursi</th>
              <th scope="col">Status</th>
              <th scope="col" class="align-right">Tindakan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php if (!is_array($row)) { continue; } ?>
              <?php
                $status = (string) ($row['status_perjalanan'] ?? '');
                $rowId = (int) ($row['keberangkatan_id'] ?? 0);
                $currentArmada = (int) ($row['armada_id'] ?? 0);
                $currentSopir = (int) ($row['sopir_akun_id'] ?? 0);
                $tripLabel = (string) ($row['kota_asal'] ?? '') . ' ke ' . (string) ($row['kota_tujuan'] ?? '')
                    . ', ' . tanggal_id((string) ($row['tanggal_berangkat'] ?? '')) . ' ' . jam((string) ($row['jam_berangkat'] ?? ''));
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
                    <?= status_mark((string) ($row['status_armada'] ?? '')) ?>
                  </div>
                </td>
                <td data-label="Sopir"><?= e((string) ($row['nama_sopir'] ?? '')) ?></td>
                <td data-label="Kursi" class="nowrap num"><?= e((string) (int) ($row['kursi_terjual'] ?? 0)) ?> / <?= e((string) (int) ($row['kapasitas'] ?? 0)) ?></td>
                <td data-label="Status"><?= status_mark($status) ?></td>
                <td data-label="Tindakan" class="align-right">
                  <?php if ($status === 'DIJADWALKAN'): ?>
                    <div class="row-actions">
                      <?php if ($isAdmin): ?>
                        <details class="row-detail">
                          <summary>Ubah</summary>
                          <form method="post" action="/operasional/penugasan/ubah" class="stack-form row-form">
                            <input type="hidden" name="_csrf" value="<?= e(token('operasional.ubah')) ?>">
                            <input type="hidden" name="keberangkatan_id" value="<?= e((string) $rowId) ?>">

                            <div class="field">
                              <label for="ubah-armada-<?= e((string) $rowId) ?>">Armada <span class="field-note">Wajib</span></label>
                              <select id="ubah-armada-<?= e((string) $rowId) ?>" name="armada_id" required>
                                <?php foreach ($armadaList as $armada): ?>
                                  <?php if (!is_array($armada)) { continue; } ?>
                                  <?php
                                    $armadaId = (int) ($armada['armada_id'] ?? 0);
                                    $armadaStatus = (string) ($armada['status_operasional'] ?? '');
                                    $isCurrent = $armadaId === $currentArmada;
                                  ?>
                                  <option value="<?= e((string) $armadaId) ?>"
                                    <?= $isCurrent ? ' selected' : '' ?>
                                    <?= ($armadaStatus === 'INACTIVE' && !$isCurrent) ? ' disabled' : '' ?>>
                                    <?= e((string) ($armada['nomor_polisi'] ?? '')) ?> / <?= e((string) ($armada['merek_model'] ?? '')) ?> / <?= e((string) ($armada['kapasitas'] ?? '')) ?> kursi / <?= e(status_label($armadaStatus)) ?>
                                  </option>
                                <?php endforeach; ?>
                              </select>
                            </div>

                            <div class="field">
                              <label for="ubah-sopir-<?= e((string) $rowId) ?>">Sopir <span class="field-note">Wajib</span></label>
                              <select id="ubah-sopir-<?= e((string) $rowId) ?>" name="sopir_akun_id" required>
                                <?php foreach ($sopirList as $sopir): ?>
                                  <?php if (!is_array($sopir)) { continue; } ?>
                                  <?php $sopirId = (int) ($sopir['akun_id'] ?? 0); ?>
                                  <option value="<?= e((string) $sopirId) ?>"<?= $sopirId === $currentSopir ? ' selected' : '' ?>>
                                    <?= e((string) ($sopir['nama_karyawan'] ?? '')) ?> (<?= e((string) ($sopir['nomor_induk'] ?? '')) ?>)
                                  </option>
                                <?php endforeach; ?>
                              </select>
                            </div>

                            <div class="form-actions">
                              <button type="submit" class="button button-secondary button-small" data-confirm="<?= e('Simpan perubahan armada dan sopir untuk ' . $tripLabel . '?') ?>">Simpan perubahan</button>
                            </div>
                          </form>
                        </details>
                      <?php endif; ?>

                      <form method="post" action="/operasional/penugasan/batal">
                        <input type="hidden" name="_csrf" value="<?= e(token('operasional.batal')) ?>">
                        <input type="hidden" name="keberangkatan_id" value="<?= e((string) $rowId) ?>">
                        <button type="submit" class="button button-danger button-small" data-confirm="<?= e('Batalkan keberangkatan ' . $tripLabel . '? Tindakan ini tidak bisa dibatalkan.') ?>">Batalkan</button>
                      </form>
                    </div>
                  <?php else: ?>
                    <span class="cell-muted">Tidak ada tindakan</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <aside aria-label="Form penugasan">
    <?php if ($isAdmin): ?>
      <section class="panel" aria-labelledby="create-title">
        <div class="panel-head">
          <h2 id="create-title">Buat keberangkatan</h2>
        </div>
        <div class="panel-body">
          <?php if ($jadwalList === [] || $armadaList === [] || $sopirList === []): ?>
            <div class="empty">
              <h3>Data pilihan belum lengkap</h3>
              <p>Pastikan ada jadwal aktif, armada terdaftar, dan sopir aktif sebelum membuat keberangkatan.</p>
            </div>
          <?php else: ?>
            <form method="post" action="/operasional/penugasan/buat" class="stack-form">
              <input type="hidden" name="_csrf" value="<?= e(token('operasional.buat')) ?>">

              <div class="field">
                <label for="jadwal_layanan_id">Jadwal <span class="field-note">Wajib</span></label>
                <select id="jadwal_layanan_id" name="jadwal_layanan_id" required>
                  <?php foreach ($jadwalList as $jadwal): ?>
                    <?php if (!is_array($jadwal)) { continue; } ?>
                    <option value="<?= e((string) ($jadwal['jadwal_layanan_id'] ?? '')) ?>">
                      <?= e((string) ($jadwal['kode_rute'] ?? '')) ?> / <?= e((string) ($jadwal['kota_asal'] ?? '')) ?> ke <?= e((string) ($jadwal['kota_tujuan'] ?? '')) ?> / <?= e(hari_operasi($jadwal['hari_operasi'] ?? 0)) ?> / <?= e(jam((string) ($jadwal['jam_berangkat'] ?? ''))) ?> / <?= e(rupiah($jadwal['tarif_default'] ?? null)) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <p class="field-help">Pilih jadwal dengan hari yang cocok dengan tanggal keberangkatan.</p>
              </div>

              <div class="field">
                <label for="tanggal_berangkat">Tanggal <span class="field-note">Wajib</span></label>
                <input id="tanggal_berangkat" name="tanggal_berangkat" type="date" min="<?= e($today) ?>" required>
              </div>

              <div class="field">
                <label for="armada_id">Armada <span class="field-note">Wajib</span></label>
                <select id="armada_id" name="armada_id" required>
                  <?php foreach ($armadaList as $armada): ?>
                    <?php if (!is_array($armada)) { continue; } ?>
                    <?php $armadaStatus = (string) ($armada['status_operasional'] ?? ''); ?>
                    <option value="<?= e((string) ($armada['armada_id'] ?? '')) ?>"<?= $armadaStatus === 'INACTIVE' ? ' disabled' : '' ?>>
                      <?= e((string) ($armada['nomor_polisi'] ?? '')) ?> / <?= e((string) ($armada['merek_model'] ?? '')) ?> / <?= e((string) ($armada['kapasitas'] ?? '')) ?> kursi / <?= e(status_label($armadaStatus)) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <p class="field-help">Armada tidak aktif tidak dapat dipilih. Periksa halaman maintenance jika armada perlu dinyatakan layak.</p>
              </div>

              <div class="field">
                <label for="sopir_akun_id">Sopir <span class="field-note">Wajib</span></label>
                <select id="sopir_akun_id" name="sopir_akun_id" required>
                  <?php foreach ($sopirList as $sopir): ?>
                    <?php if (!is_array($sopir)) { continue; } ?>
                    <option value="<?= e((string) ($sopir['akun_id'] ?? '')) ?>">
                      <?= e((string) ($sopir['nama_karyawan'] ?? '')) ?> (<?= e((string) ($sopir['nomor_induk'] ?? '')) ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="form-actions">
                <button type="submit" class="button button-primary" data-confirm="Buat keberangkatan dengan data ini?">Buat keberangkatan</button>
              </div>
            </form>
          <?php endif; ?>
        </div>
      </section>
    <?php else: ?>
      <section class="panel" aria-labelledby="read-only-title">
        <div class="panel-head">
          <h2 id="read-only-title">Mode baca superadmin</h2>
        </div>
        <div class="panel-body">
          <p class="form-note">Superadmin dapat melihat penugasan dan membatalkan keberangkatan yang masih dijadwalkan. Pembuatan dan perubahan armada atau sopir hanya dilakukan admin operasional.</p>
        </div>
      </section>
    <?php endif; ?>
  </aside>
</div>
