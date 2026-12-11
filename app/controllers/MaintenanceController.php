<?php
declare(strict_types=1);

namespace app\controllers;

use app\csrf;
use app\db;
use app\security;
use app\session;
use app\view;
use PDOException;

class MaintenanceController
{
    private const KATEGORI = ['Mesin', 'Rem', 'Ban', 'Kelistrikan', 'Body', 'Lainnya'];

    public function index(): void
    {
        $selected = null;
        $errors = [];
        $old = [];
        $status = 200;

        $rawId = security\query_scalar('laporan_id');
        if ($rawId !== null) {
            $id = security\positive_int($rawId);
            if ($id === null) {
                security\abort(400, 'Data laporan tidak valid.');
            }

            $selected = $this->fetch($id);
            if ($selected === null) {
                security\abort(404, 'Data laporan tidak ditemukan.');
            }
        }

        view\render('maintenance', [
            'title'     => 'Ping Maintenance',
            'reports'   => $this->activeReports(),
            'selected'  => $selected,
            'kategori'  => self::KATEGORI,
            'errors'    => $errors,
            'old'       => $old,
        ], $status);
    }

    public function proses(): void
    {
        csrf\verify('maintenance.proses', security\post_scalar('_csrf'));
        session\touch();

        $id = security\positive_int(security\post_scalar('laporan_id'));
        if ($id === null) {
            security\abort(400, 'Data laporan tidak valid.');
        }

        $kategori = security\post_scalar('kategori_masalah');
        $deskripsi = security\post_scalar('deskripsi_masalah') ?? '';

        $errors = [];

        if ($kategori === null || !in_array($kategori, self::KATEGORI, true)) {
            $errors['kategori_masalah'] = 'Pilih kategori masalah yang tersedia.';
        }

        if (!security\text_valid($deskripsi, 2000, true)) {
            $errors['deskripsi_masalah'] = 'Deskripsi maksimal 2000 karakter dan tidak boleh memuat karakter kontrol.';
        }

        if ($errors !== []) {
            $selected = $this->fetch($id);
            if ($selected === null) {
                security\abort(404, 'Data laporan tidak ditemukan.');
            }

            view\render('maintenance', [
                'title'    => 'Ping Maintenance',
                'reports'  => $this->activeReports(),
                'selected' => $selected,
                'kategori' => self::KATEGORI,
                'errors'   => $errors,
                'old'      => [
                    'kategori_masalah'  => (string) $kategori,
                    'deskripsi_masalah' => $deskripsi,
                ],
            ], 400);
        }

        $pdo = db\connect('maint');

        try {
            db\transaction($pdo, static fn () => db\call(
                $pdo,
                'app.fn_maintenance_proses',
                [$id, (string) $kategori, $deskripsi]
            ));
        } catch (PDOException $e) {
            $this->handleActionError($e, 'Laporan sudah diproses atau tidak dapat diubah.');
        }

        security\flash('success', 'Laporan diproses. Lengkapi pemeriksaan setelah perbaikan.');
        security\redirect('/maintenance');
    }

    public function selesai(): void
    {
        csrf\verify('maintenance.selesai', security\post_scalar('_csrf'));
        session\touch();

        $id = security\positive_int(security\post_scalar('laporan_id'));
        if ($id === null) {
            security\abort(400, 'Data laporan tidak valid.');
        }

        $tindakan = security\post_scalar('tindakan_perbaikan') ?? '';
        $hasil = security\post_scalar('hasil_pemeriksaan') ?? '';
        $kelayakan = security\post_scalar('status_kelayakan');

        $errors = [];

        if (!security\text_valid($tindakan, 2000, true)) {
            $errors['tindakan_perbaikan'] = 'Tindakan maksimal 2000 karakter dan tidak boleh memuat karakter kontrol.';
        }

        if (!security\text_valid($hasil, 2000, true)) {
            $errors['hasil_pemeriksaan'] = 'Hasil pemeriksaan maksimal 2000 karakter dan tidak boleh memuat karakter kontrol.';
        }

        if ($kelayakan === null || !in_array($kelayakan, ['LAYAK', 'TIDAK_LAYAK'], true)) {
            $errors['status_kelayakan'] = 'Pilih status kelayakan.';
        }

        if ($errors !== []) {
            $selected = $this->fetch($id);
            if ($selected === null) {
                security\abort(404, 'Data laporan tidak ditemukan.');
            }

            view\render('maintenance', [
                'title'    => 'Ping Maintenance',
                'reports'  => $this->activeReports(),
                'selected' => $selected,
                'kategori' => self::KATEGORI,
                'errors'   => $errors,
                'old'      => [
                    'tindakan_perbaikan' => $tindakan,
                    'hasil_pemeriksaan'  => $hasil,
                    'status_kelayakan'   => (string) $kelayakan,
                ],
            ], 400);
        }

        $pdo = db\connect('maint');

        try {
            db\transaction($pdo, static fn () => db\call(
                $pdo,
                'app.fn_maintenance_selesai',
                [$id, $tindakan, $hasil, (string) $kelayakan]
            ));
        } catch (PDOException $e) {
            $this->handleActionError($e, 'Laporan tidak dapat diselesaikan pada status ini.');
        }

        security\flash('success', 'Laporan diselesaikan dan status armada diperbarui.');
        security\redirect('/maintenance');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activeReports(): array
    {
        $pdo = db\connect('maint');
        $stmt = $pdo->query(
            'SELECT laporan_id, armada_id, nomor_polisi, merek_model, nama_sopir,
                    waktu_laporan, kategori_masalah, deskripsi_masalah,
                    status_laporan, nama_pemeriksa, tindakan_perbaikan,
                    hasil_pemeriksaan, status_kelayakan, waktu_selesai,
                    keberangkatan_id
             FROM app.v_ping_maintenance
             ORDER BY waktu_laporan ASC'
        );
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetch(int $id): ?array
    {
        $pdo = db\connect('maint');
        $stmt = $pdo->prepare(
            'SELECT laporan_id, armada_id, nomor_polisi, merek_model, nama_sopir,
                    waktu_laporan, kategori_masalah, deskripsi_masalah,
                    status_laporan, nama_pemeriksa, tindakan_perbaikan,
                    hasil_pemeriksaan, status_kelayakan, waktu_selesai,
                    keberangkatan_id
             FROM app.v_ping_maintenance
             WHERE laporan_id = CAST(:id AS int)'
        );
        $stmt->bindValue(':id', $id, \PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    private function handleActionError(PDOException $e, string $invalidMessage): never
    {
        $token = db\error_token($e);

        if ($token === 'SESSION_TIDAK_VALID') {
            session\destroy();
            security\redirect('/login');
        }

        if ($token === 'AKSES_DITOLAK') {
            security\abort(403, 'Anda tidak memiliki akses ke laporan ini.');
        }

        if ($token === 'LAPORAN_TIDAK_VALID' || $token === 'KELAYAKAN_TIDAK_VALID') {
            security\flash('error', $invalidMessage);
            security\redirect('/maintenance');
        }

        security\log_internal('MAINTENANCE_ACTION_GAGAL: ' . $e->getMessage());
        security\abort(500, 'Laporan tidak dapat diproses.');
    }
}
