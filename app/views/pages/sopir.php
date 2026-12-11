<?php
declare(strict_types=1);

use function app\csrf\token;
use function app\security\e;
use function app\view\jam;
use function app\view\status_mark;
use function app\view\tanggal_id;

$upcoming = is_array($data['upcoming'] ?? null) ? $data['upcoming'] : [];
$history = is_array($data['history'] ?? null) ? $data['history'] : [];
$today = is_string($data['today'] ?? null) ? $data['today'] : '';

$pingAktif = static function (array $row): bool {
    $value = $row['ping_aktif'] ?? false;
    return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
};

$primaryUsed = false;

$renderTrip = static function (array $row) use ($today, $pingAktif, &$primaryUsed): void {
    $status = (string) ($row['status_perjalanan'] ?? '');
    $isToday = (string) ($row['tanggal_berangkat'] ?? '') === $today;
    $id = (string) ($row['keberangkatan_id'] ?? '');
    $ping = $pingAktif($row);
    $armadaLabel = (string) ($row['nomor_polisi'] ?? '');
    $tripLabel = (string) ($row['kota_asal'] ?? '') . ' ke ' . (string) ($row['kota_tujuan'] ?? '')
        . ', ' . tanggal_id((string) ($row['tanggal_berangkat'] ?? '')) . ' ' . jam((string) ($row['jam_berangkat'] ?? ''));
    ?>
    <article class="trip">
      <div class="trip-head">
        <div>
          <p class="trip-date"><?= e(tanggal_id((string) ($row['tanggal_berangkat'] ?? ''))) ?>, <?= e(jam((string) ($row['jam_berangkat'] ?? ''))) ?></p>
          <h3 class="trip-route"><?= e((string) ($row['kota_asal'] ?? '')) ?> ke <?= e((string) ($row['kota_tujuan'] ?? '')) ?></h3>
          <p class="trip-code">Rute <?= e((string) ($row['kode_rute'] ?? '')) ?></p>
        </div>
        <div><?= status_mark($status) ?></div>
      </div>

      <dl class="record-strip trip-meta">
        <div>
          <dt>Armada</dt>
          <dd><?= e((string) ($row['nomor_polisi'] ?? '')) ?></dd>
        </div>
        <div>
          <dt>Merek dan model</dt>
          <dd><?= e((string) ($row['merek_model'] ?? '')) ?></dd>
        </div>
        <div>
          <dt>Kapasitas</dt>
          <dd><?= e((string) ($row['kapasitas'] ?? '')) ?> kursi</dd>
        </div>
        <div>
          <dt>Ping maintenance</dt>
          <dd>
            <?php if ($ping): ?>
              <span class="status status-warning"><span class="status-mark" aria-hidden="true"></span>Ping aktif, menunggu maintenance</span>
            <?php else: ?>
              <span class="status status-neutral"><span class="status-mark" aria-hidden="true"></span>Tidak ada ping aktif</span>
            <?php endif; ?>
          </dd>
        </div>
      </dl>

      <div class="trip-actions">
        <?php if ($status === 'DIJADWALKAN' && $isToday): ?>
          <form method="post" action="/sopir/mulai">
            <input type="hidden" name="_csrf" value="<?= e(token('sopir.mulai')) ?>">
            <input type="hidden" name="keberangkatan_id" value="<?= e($id) ?>">
            <button type="submit" class="button <?= $primaryUsed ? 'button-secondary' : 'button-primary' ?>" data-confirm="<?= e('Mulai perjalanan ' . $tripLabel . '?') ?>">Mulai perjalanan</button>
          </form>
          <?php $primaryUsed = true; ?>
        <?php endif; ?>

        <?php if ($status === 'BERANGKAT'): ?>
          <form method="post" action="/sopir/selesai">
            <input type="hidden" name="_csrf" value="<?= e(token('sopir.selesai')) ?>">
            <input type="hidden" name="keberangkatan_id" value="<?= e($id) ?>">
            <button type="submit" class="button <?= $primaryUsed ? 'button-secondary' : 'button-primary' ?>" data-confirm="<?= e('Selesaikan perjalanan ' . $tripLabel . '?') ?>">Selesaikan perjalanan</button>
          </form>
          <?php $primaryUsed = true; ?>
        <?php endif; ?>

        <?php if ($status !== 'BATAL'): ?>
          <form method="post" action="/sopir/inactive">
            <input type="hidden" name="_csrf" value="<?= e(token('sopir.inactive')) ?>">
            <input type="hidden" name="keberangkatan_id" value="<?= e($id) ?>">
            <button type="submit" class="button button-danger" data-confirm="<?= e('Tandai armada ' . $armadaLabel . ' tidak aktif? Sopir tidak dapat mengaktifkannya kembali.') ?>">Tandai tidak aktif</button>
          </form>

          <?php if (!$ping): ?>
            <form method="post" action="/sopir/ping">
              <input type="hidden" name="_csrf" value="<?= e(token('sopir.ping')) ?>">
              <input type="hidden" name="keberangkatan_id" value="<?= e($id) ?>">
              <button type="submit" class="button button-secondary" data-confirm="<?= e('Catat ping maintenance untuk armada ' . $armadaLabel . '?') ?>">Ping maintenance</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </article>
    <?php
};
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Penugasan saya</h1>
      <p class="context">Mulai perjalanan hanya dapat dilakukan pada hari keberangkatan. Setelah perjalanan selesai, armada kembali siaga kecuali sedang ditandai tidak aktif.</p>
    </div>
  </div>
</header>

<section class="section" aria-labelledby="trip-upcoming-title">
  <div class="section-head">
    <h2 id="trip-upcoming-title">Hari ini dan mendatang</h2>
    <span class="section-count"><?= e((string) count($upcoming)) ?> penugasan</span>
  </div>

  <?php if ($upcoming === []): ?>
    <div class="empty">
      <h3>Belum ada penugasan mendatang</h3>
      <p>Hubungi admin operasional jika jadwal perjalanan Anda belum muncul di sini.</p>
    </div>
  <?php else: ?>
    <div class="trip-list">
      <?php foreach ($upcoming as $row): ?>
        <?php if (is_array($row)) { $renderTrip($row); } ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="section" aria-labelledby="trip-history-title">
  <div class="section-head">
    <h2 id="trip-history-title">Riwayat</h2>
    <span class="section-count"><?= e((string) count($history)) ?> penugasan</span>
  </div>

  <?php if ($history === []): ?>
    <div class="empty">
      <h3>Belum ada riwayat perjalanan</h3>
      <p>Penugasan yang sudah selesai atau dibatalkan akan tercatat di bagian ini.</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Riwayat penugasan sopir</caption>
        <thead>
          <tr>
            <th scope="col">Tanggal</th>
            <th scope="col">Rute</th>
            <th scope="col">Armada</th>
            <th scope="col">Status</th>
            <th scope="col" class="align-right">Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($history as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <?php
              $historyStatus = (string) ($row['status_perjalanan'] ?? '');
              $historyId = (string) ($row['keberangkatan_id'] ?? '');
              $historyArmada = (string) ($row['nomor_polisi'] ?? '');
            ?>
            <tr>
              <th scope="row" class="nowrap">
                <?= e(tanggal_id((string) ($row['tanggal_berangkat'] ?? ''))) ?>
                <span class="cell-muted"><?= e(jam((string) ($row['jam_berangkat'] ?? ''))) ?></span>
              </th>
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
              <td data-label="Status"><?= status_mark($historyStatus) ?></td>
              <td data-label="Tindakan" class="align-right">
                <?php if ($historyStatus !== 'BATAL'): ?>
                  <div class="row-actions">
                    <form method="post" action="/sopir/inactive">
                      <input type="hidden" name="_csrf" value="<?= e(token('sopir.inactive')) ?>">
                      <input type="hidden" name="keberangkatan_id" value="<?= e($historyId) ?>">
                      <button type="submit" class="button button-danger button-small" data-confirm="<?= e('Tandai armada ' . $historyArmada . ' tidak aktif?') ?>">Tidak aktif</button>
                    </form>
                    <?php if (!$pingAktif($row)): ?>
                      <form method="post" action="/sopir/ping">
                        <input type="hidden" name="_csrf" value="<?= e(token('sopir.ping')) ?>">
                        <input type="hidden" name="keberangkatan_id" value="<?= e($historyId) ?>">
                        <button type="submit" class="button button-secondary button-small" data-confirm="<?= e('Catat ping maintenance untuk armada ' . $historyArmada . '?') ?>">Ping</button>
                      </form>
                    <?php else: ?>
                      <span class="status status-warning"><span class="status-mark" aria-hidden="true"></span>Ping aktif</span>
                    <?php endif; ?>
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
