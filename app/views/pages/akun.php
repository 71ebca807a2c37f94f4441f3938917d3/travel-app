<?php
declare(strict_types=1);

use function app\security\e;
use function app\view\role_label;
use function app\view\status_mark;

$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$total = (int) ($data['total'] ?? 0);
$aktif = (int) ($data['aktif'] ?? 0);
$nonaktif = (int) ($data['nonaktif'] ?? 0);
?>
<header class="page-head">
  <div class="page-head-row">
    <div class="page-head-text">
      <h1>Akun pengguna</h1>
      <p class="context">Daftar akun yang terdaftar beserta role dan statusnya. Halaman ini hanya membaca data; tidak ada tambah, ubah, reset password, atau hapus akun.</p>
    </div>
  </div>

  <dl class="record-strip" aria-label="Ringkasan akun">
    <div>
      <dt>Total akun</dt>
      <dd><?= e((string) $total) ?></dd>
    </div>
    <div>
      <dt>Akun aktif</dt>
      <dd><?= e((string) $aktif) ?></dd>
    </div>
    <div>
      <dt>Akun tidak aktif</dt>
      <dd><?= e((string) $nonaktif) ?></dd>
    </div>
  </dl>
</header>

<section class="section" aria-labelledby="akun-list-title">
  <div class="section-head">
    <h2 id="akun-list-title">Daftar akun</h2>
    <span class="section-count"><?= e((string) $total) ?> akun</span>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h3>Belum ada akun</h3>
      <p>Akun dibuat lewat proses seed atau deployment. Versi ini tidak menyediakan formulir tambah akun di aplikasi.</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <caption class="visually-hidden">Daftar akun pengguna aplikasi beserta status akun dan status karyawan</caption>
        <thead>
          <tr>
            <th scope="col">Username</th>
            <th scope="col">Nama karyawan</th>
            <th scope="col">Role</th>
            <th scope="col">Status akun</th>
            <th scope="col">Status karyawan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php if (!is_array($row)) { continue; } ?>
            <tr>
              <th scope="row" class="mono"><?= e((string) ($row['username'] ?? '')) ?></th>
              <td data-label="Nama karyawan"><?= e((string) ($row['nama_karyawan'] ?? '')) ?></td>
              <td data-label="Role"><?= e(role_label((string) ($row['nama_role'] ?? ''))) ?></td>
              <td data-label="Status akun"><?= status_mark((string) ($row['status_akun'] ?? '')) ?></td>
              <td data-label="Status karyawan"><?= status_mark((string) ($row['status_karyawan'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
