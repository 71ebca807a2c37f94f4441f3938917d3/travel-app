<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\hari_operasi;
use function app\view\jam;
use function app\view\rupiah;
use function app\view\status_mark;
use function app\view\tanggal_id;
use function app\view\tanggal_waktu_id;

$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$accounts = is_array($data['accounts'] ?? null) ? $data['accounts'] : [];
$jenisList = is_array($data['jenis_list'] ?? null) ? $data['jenis_list'] : [];
$filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
$page = (int) ($data['page'] ?? 1);
$perPage = (int) ($data['per_page'] ?? 25);
$total = (int) ($data['total'] ?? 0);
$totalPage = (int) ($data['total_page'] ?? 1);

$filterJenis = is_string($filters['jenis_aksi'] ?? null) ? $filters['jenis_aksi'] : '';
$filterAkun = is_int($filters['akun_id'] ?? null) ? $filters['akun_id'] : null;
$filterDari = is_string($filters['tanggal_dari'] ?? null) ? $filters['tanggal_dari'] : '';
$filterSampai = is_string($filters['tanggal_sampai'] ?? null) ? $filters['tanggal_sampai'] : '';

$paginationQuery = [
    'tanggal_dari' => $filterDari,
    'tanggal_sampai' => $filterSampai,
    'per_page' => $perPage,
];
if ($filterJenis !== '') {
    $paginationQuery['jenis_aksi'] = $filterJenis;
}
if ($filterAkun !== null) {
    $paginationQuery['akun_id'] = $filterAkun;
}

$pageUrl = static function (int $target) use ($paginationQuery): string {
    return '/audit?' . http_build_query(array_merge($paginationQuery, ['page' => $target]));
};

$fieldLabels = [
    'kode_rute'           => 'Kode rute',
    'nama_role'           => 'Role',
    'nomor_induk'         => 'Nomor induk',
    'status_karyawan'     => 'Status karyawan',
    'username'            => 'Username',
    'status_akun'         => 'Status akun',
    'role_id'             => 'ID role',
    'karyawan_id'         => 'ID karyawan',
    'nomor_polisi'        => 'Nomor polisi',
    'status_operasional'  => 'Status operasional',
    'status_rute'         => 'Status rute',
    'hari_operasi'        => 'Hari operasi',
    'jam_berangkat'       => 'Jam berangkat',
    'status_layanan'      => 'Status layanan',
    'rute_id'             => 'ID rute',
    'tanggal_berangkat'   => 'Tanggal berangkat',
    'status_perjalanan'   => 'Status perjalanan',
    'jadwal_layanan_id'   => 'ID jadwal',
    'armada_id'           => 'ID armada',
    'sopir_akun_id'       => 'ID sopir',
    'nomor_kursi'         => 'Nomor kursi',
    'tarif_dibayar'       => 'Tarif dibayar',
    'status_tiket'        => 'Status tiket',
    'keberangkatan_id'    => 'ID keberangkatan',
    'status_laporan'      => 'Status laporan',
    'status_kelayakan'    => 'Status kelayakan',
    'laporan_id'          => 'ID laporan',
    'role'                => 'Role',
    'alasan'              => 'Alasan',
    'route'               => 'Halaman',
    'method'              => 'Metode',
    'aksi'                => 'Aksi',
    'user_agent'          => 'User agent',
];

$fieldOrder = array_flip(array_keys($fieldLabels));

$primaryKeyByTable = [
    'role'                  => 'role_id',
    'karyawan'              => 'karyawan_id',
    'akun_pengguna'         => 'akun_id',
    'armada'                => 'armada_id',
    'rute'                  => 'rute_id',
    'jadwal_layanan'        => 'jadwal_layanan_id',
    'keberangkatan'         => 'keberangkatan_id',
    'tiket'                 => 'tiket_id',
    'laporan_maintenance'   => 'laporan_id',
];

$reasonLabels = [
    'input_tidak_valid'  => 'Input tidak valid',
    'tidak_ditemukan'    => 'Akun tidak ditemukan',
    'password_salah'     => 'Password salah',
    'akun_nonaktif'      => 'Akun nonaktif',
    'karyawan_nonaktif'  => 'Karyawan nonaktif',
    'rate_limit'         => 'Terlalu banyak percobaan',
];

$formatValue = static function (string $key, mixed $value) use ($reasonLabels): string {
    if ($value === null) {
        return 'Tidak ada';
    }
    if ($key === 'hari_operasi' && is_numeric($value)) {
        return hari_operasi((int) $value);
    }
    if ($key === 'jam_berangkat' && is_string($value)) {
        return jam($value);
    }
    if ($key === 'tanggal_berangkat' && is_string($value)) {
        return tanggal_id($value);
    }
    if ($key === 'tarif_dibayar') {
        return rupiah($value);
    }
    if ($key === 'alasan' && is_string($value)) {
        return $reasonLabels[$value] ?? ucfirst(str_replace('_', ' ', $value));
    }
    if (is_bool($value)) {
        return $value ? 'Ya' : 'Tidak';
    }
    if (is_scalar($value)) {
        $text = (string) $value;
        return $text === '' ? 'Kosong' : $text;
    }
    return 'Nilai tidak ditampilkan';
};

$buildDetail = static function (string $table, string $detail) use (
    $fieldLabels,
    $fieldOrder,
    $primaryKeyByTable,
    $formatValue
): array {
    if ($detail === '') {
        return ['items' => [], 'raw' => null];
    }

    $decoded = json_decode($detail, true);
    if (!is_array($decoded)) {
        return ['items' => [], 'raw' => $detail];
    }

    $items = [];
    $op = is_string($decoded['op'] ?? null) ? strtoupper($decoded['op']) : null;

    if ($op !== null) {
        $old = is_array($decoded['old'] ?? null) ? $decoded['old'] : [];
        $new = is_array($decoded['new'] ?? null) ? $decoded['new'] : [];
        $primaryKey = $primaryKeyByTable[$table] ?? null;

        $keys = [];
        foreach (array_merge(array_keys($old), array_keys($new)) as $key) {
            if (!is_string($key) || $key === $primaryKey || in_array($key, $keys, true)) {
                continue;
            }
            $keys[] = $key;
        }

        usort($keys, static function (string $a, string $b) use ($fieldOrder): int {
            $left = $fieldOrder[$a] ?? PHP_INT_MAX;
            $right = $fieldOrder[$b] ?? PHP_INT_MAX;
            return $left <=> $right ?: strcmp($a, $b);
        });

        foreach ($keys as $key) {
            $hasOld = array_key_exists($key, $old);
            $hasNew = array_key_exists($key, $new);
            $label = $fieldLabels[$key] ?? ucfirst(str_replace('_', ' ', $key));

            if ($op === 'UPDATE') {
                if ($hasOld && $hasNew && $old[$key] === $new[$key]) {
                    continue;
                }
                if ($hasOld && $hasNew) {
                    $items[] = [$label, $formatValue($key, $old[$key]) . ' → ' . $formatValue($key, $new[$key])];
                } elseif ($hasOld) {
                    $items[] = [$label, $formatValue($key, $old[$key]) . ' → tidak ada'];
                } else {
                    $items[] = [$label, 'tidak ada → ' . $formatValue($key, $new[$key])];
                }
                continue;
            }

            if ($op === 'DELETE') {
                if ($hasOld) {
                    $items[] = [$label, $formatValue($key, $old[$key])];
                }
                continue;
            }

            if ($hasNew) {
                $items[] = [$label, $formatValue($key, $new[$key])];
            }
        }

        if ($items === []) {
            $emptyText = match ($op) {
                'UPDATE' => 'Tidak ada field audit yang berubah',
                'INSERT', 'DELETE' => 'Tidak ada field yang tercatat',
                default => 'Tidak ada detail',
            };
            $items[] = ['Perubahan', $emptyText];
        }

        return ['items' => $items, 'raw' => null];
    }

    $authKeys = ['role', 'alasan', 'route', 'method', 'aksi', 'user_agent'];
    foreach ($authKeys as $key) {
        if (!array_key_exists($key, $decoded)) {
            continue;
        }
        $items[] = [
            $fieldLabels[$key] ?? ucfirst(str_replace('_', ' ', $key)),
            $formatValue($key, $decoded[$key]),
        ];
    }

    foreach ($decoded as $key => $value) {
        if (!is_string($key) || $key === 'username' || in_array($key, $authKeys, true)) {
            continue;
        }
        $items[] = [
            $fieldLabels[$key] ?? ucfirst(str_replace('_', ' ', $key)),
            $formatValue($key, $value),
        ];
    }

    return ['items' => $items, 'raw' => null];
};
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Log aktivitas</h1>
      <p class="context">Catatan tindakan penting, percobaan login, dan akses ditolak. Halaman ini hanya untuk membaca; log tidak dapat diubah atau dihapus dari aplikasi.</p>
    </div>
  </div>
</header>

<form method="get" action="/audit" class="filter-form">
  <div class="filter-grid">
    <div class="field">
      <label for="tanggal_dari">Dari tanggal <span class="field-note">Wajib</span></label>
      <input id="tanggal_dari" name="tanggal_dari" type="date" value="<?= e($filterDari) ?>" required>
    </div>

    <div class="field">
      <label for="tanggal_sampai">Sampai tanggal <span class="field-note">Wajib</span></label>
      <input id="tanggal_sampai" name="tanggal_sampai" type="date" value="<?= e($filterSampai) ?>" required>
    </div>

    <div class="field">
      <label for="jenis_aksi">Jenis aksi <span class="field-note">(opsional)</span></label>
      <select id="jenis_aksi" name="jenis_aksi">
        <option value="">Semua jenis</option>
        <?php foreach ($jenisList as $jenis): ?>
          <?php if (!is_string($jenis)) { continue; } ?>
          <option value="<?= e($jenis) ?>"<?= $filterJenis === $jenis ? ' selected' : '' ?>><?= e($jenis) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <details class="filter-more">
    <summary>Filter lain</summary>
    <div class="filter-grid">
      <div class="field">
        <label for="akun_id">Akun <span class="field-note">(opsional)</span></label>
        <select id="akun_id" name="akun_id">
          <option value="">Semua akun</option>
          <?php foreach ($accounts as $account): ?>
            <?php if (!is_array($account)) { continue; } ?>
            <?php $accountId = (int) ($account['akun_id'] ?? 0); ?>
            <option value="<?= e((string) $accountId) ?>"<?= $filterAkun === $accountId ? ' selected' : '' ?>>
              <?= e((string) ($account['username'] ?? '')) ?> / <?= e((string) ($account['nama_karyawan'] ?? '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="per_page">Baris per halaman</label>
        <select id="per_page" name="per_page">
          <?php foreach ([25, 50, 100] as $option): ?>
            <option value="<?= e((string) $option) ?>"<?= $perPage === $option ? ' selected' : '' ?>><?= e((string) $option) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </details>

  <div class="filter-actions">
    <button type="submit" class="button button-secondary">Terapkan filter</button>
    <a class="button button-quiet" href="/audit">Reset filter</a>
  </div>
</form>

<section class="section" aria-labelledby="audit-list-title">
  <div class="section-head">
    <h2 id="audit-list-title">Aktivitas</h2>
    <span class="section-count"><?= e((string) $total) ?> catatan pada rentang ini</span>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h3>Tidak ada catatan pada filter ini</h3>
      <p>Longgarkan rentang tanggal atau pilih jenis aksi dan akun yang lebih luas. Jika aplikasi baru dipasang, log akan terisi setelah ada aktivitas login.</p>
      <a class="button button-secondary" href="/audit">Reset filter</a>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Log aktivitas pada rentang tanggal terpilih</caption>
        <thead>
          <tr>
            <th scope="col">Waktu</th>
            <th scope="col">Akun</th>
            <th scope="col">Aksi</th>
            <th scope="col">Tabel</th>
            <th scope="col" class="num">ID record</th>
            <th scope="col">Hasil</th>
            <th scope="col">IP</th>
            <th scope="col">Detail</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <?php
              $username = is_string($row['username'] ?? null) ? $row['username'] : '';
              $akunId = $row['akun_id'] ?? null;
              $tabel = is_string($row['nama_tabel'] ?? null) && $row['nama_tabel'] !== ''
                ? $row['nama_tabel']
                : 'Auth';
              $detail = is_string($row['detail_aktivitas'] ?? null) ? $row['detail_aktivitas'] : '';
              $detailSummary = $buildDetail($tabel, $detail);
            ?>
            <tr>
              <th scope="row" class="nowrap"><?= e(tanggal_waktu_id((string) ($row['waktu_aktivitas'] ?? ''))) ?></th>
              <td data-label="Akun">
                <div class="cell-stack">
                  <span><?= $username !== '' ? e($username) : 'Anonim' ?></span>
                  <?php if ($akunId !== null): ?>
                    <span class="cell-muted">ID <?= e((string) $akunId) ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td data-label="Aksi" class="nowrap"><?= e((string) ($row['jenis_aksi'] ?? '')) ?></td>
              <td data-label="Tabel" class="nowrap"><?= e($tabel) ?></td>
              <td data-label="ID record" class="nowrap num"><?= $row['id_record'] !== null ? e((string) $row['id_record']) : 'Tidak ada' ?></td>
              <td data-label="Hasil"><?= status_mark((string) ($row['hasil_aksi'] ?? '')) ?></td>
              <td data-label="IP" class="nowrap mono"><?= is_string($row['alamat_ip'] ?? null) && $row['alamat_ip'] !== '' ? e($row['alamat_ip']) : 'Tidak dicatat' ?></td>
              <td data-label="Detail">
                <?php if ($detailSummary['raw'] !== null): ?>
                  <pre class="audit-detail"><?= e($detailSummary['raw']) ?></pre>
                <?php elseif ($detailSummary['items'] === []): ?>
                  <span class="cell-muted">Tidak ada detail</span>
                <?php else: ?>
                  <ul class="audit-summary">
                    <?php foreach ($detailSummary['items'] as $item): ?>
                      <li>
                        <span class="audit-summary-key"><?= e($item[0]) ?></span>
                        <span class="audit-summary-value"><?= e($item[1]) ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <nav class="pagination" aria-label="Navigasi halaman audit">
      <span class="pagination-info">Halaman <?= e((string) $page) ?> dari <?= e((string) $totalPage) ?>. Total <?= e((string) $total) ?> catatan.</span>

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
