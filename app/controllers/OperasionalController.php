<?php
declare(strict_types=1);

namespace app\controllers;

use app\auth;
use app\csrf;
use app\db;
use app\security;
use app\session;
use app\view;
use PDOException;

class OperasionalController
{
    public function index(): void
    {
        $pdo = db\connect($this->roleKey());

        $armada = (int) $pdo->query('SELECT count(*) FROM app.v_armada_admin')->fetchColumn();
        $rute = (int) $pdo->query(
            "SELECT count(*) FROM app.v_rute_admin WHERE status_rute = 'AKTIF'"
        )->fetchColumn();
        $jadwal = (int) $pdo->query(
            "SELECT count(*) FROM app.v_jadwal_admin WHERE status_layanan = 'AKTIF'"
        )->fetchColumn();

        $stmt = $pdo->query(
            'SELECT keberangkatan_id, tanggal_berangkat, jam_berangkat,
                    kota_asal, kota_tujuan, nomor_polisi, nama_sopir,
                    status_perjalanan, kursi_terjual, kapasitas
             FROM app.v_keberangkatan_admin
             WHERE tanggal_berangkat >= CURRENT_DATE
               AND tanggal_berangkat < CURRENT_DATE + 8
             ORDER BY tanggal_berangkat ASC, jam_berangkat ASC'
        );

        $user = auth\user();

        view\render('operasional-index', [
            'title'      => 'Ringkasan Operasional',
            'armada'     => $armada,
            'rute'       => $rute,
            'jadwal'     => $jadwal,
            'rows'       => $stmt->fetchAll(),
            'is_super'   => ($user['nama_role'] ?? '') === 'superadmin',
        ]);
    }

    public function penugasan(): void
    {
        $pdo = db\connect($this->roleKey());

        $rowsStmt = $pdo->query(
            'SELECT keberangkatan_id, tanggal_berangkat, jam_berangkat,
                    kode_rute, kota_asal, kota_tujuan, armada_id, nomor_polisi,
                    status_armada, kapasitas, sopir_akun_id, nama_sopir,
                    status_perjalanan, kursi_terjual
             FROM app.v_keberangkatan_admin
             WHERE tanggal_berangkat >= CURRENT_DATE - 7
             ORDER BY tanggal_berangkat ASC, jam_berangkat ASC'
        );

        $jadwalStmt = $pdo->query(
            "SELECT jadwal_layanan_id, kode_rute, kota_asal, kota_tujuan,
                    hari_operasi, jam_berangkat, tarif_default,
                    nomor_polisi_default
             FROM app.v_jadwal_admin
             WHERE status_layanan = 'AKTIF'
               AND tanggal_mulai <= CURRENT_DATE
               AND (tanggal_akhir IS NULL OR tanggal_akhir >= CURRENT_DATE)
             ORDER BY kode_rute ASC, hari_operasi ASC, jam_berangkat ASC"
        );

        $armadaStmt = $pdo->query(
            'SELECT armada_id, nomor_polisi, merek_model, kapasitas, status_operasional
             FROM app.v_armada_penugasan
             ORDER BY nomor_polisi ASC'
        );

        $sopirStmt = $pdo->query(
            'SELECT akun_id, nama_karyawan, nomor_induk
             FROM app.v_sopir_aktif
             ORDER BY nama_karyawan ASC'
        );

        $user = auth\user();
        $isAdmin = ($user['nama_role'] ?? '') === 'admin_operasional';

        view\render('operasional-penugasan', [
            'title'   => 'Penugasan Keberangkatan',
            'rows'    => $rowsStmt->fetchAll(),
            'jadwal'  => $jadwalStmt->fetchAll(),
            'armada'  => $armadaStmt->fetchAll(),
            'sopir'   => $sopirStmt->fetchAll(),
            'is_admin' => $isAdmin,
        ]);
    }

    public function buat(): void
    {
        csrf\verify('operasional.buat', security\post_scalar('_csrf'));
        session\touch();

        $jadwalId = security\positive_int(security\post_scalar('jadwal_layanan_id'));
        $tanggal = security\strict_date(security\post_scalar('tanggal_berangkat'));
        $armadaId = security\positive_int(security\post_scalar('armada_id'));
        $sopirId = security\positive_int(security\post_scalar('sopir_akun_id'));

        if ($jadwalId === null || $tanggal === null || $armadaId === null || $sopirId === null) {
            security\flash('error', 'Data keberangkatan tidak lengkap atau tidak valid.');
            security\redirect('/operasional/penugasan');
        }

        $pdo = db\connect('admin');

        try {
            db\transaction($pdo, static fn () => db\call(
                $pdo,
                'app.fn_admin_buat_keberangkatan',
                [$jadwalId, $tanggal, $armadaId, $sopirId]
            ));
        } catch (PDOException $e) {
            $this->handleActionError($e, 'Keberangkatan tidak dapat dibuat.');
        }

        security\flash('success', 'Keberangkatan dibuat dengan status DIJADWALKAN.');
        security\redirect('/operasional/penugasan');
    }

    public function ubah(): void
    {
        csrf\verify('operasional.ubah', security\post_scalar('_csrf'));
        session\touch();

        $id = security\positive_int(security\post_scalar('keberangkatan_id'));
        $armadaId = security\positive_int(security\post_scalar('armada_id'));
        $sopirId = security\positive_int(security\post_scalar('sopir_akun_id'));

        if ($id === null || $armadaId === null || $sopirId === null) {
            security\flash('error', 'Data penugasan tidak lengkap atau tidak valid.');
            security\redirect('/operasional/penugasan');
        }

        $pdo = db\connect('admin');

        try {
            db\transaction($pdo, static fn () => db\call(
                $pdo,
                'app.fn_admin_ubah_keberangkatan',
                [$id, $armadaId, $sopirId]
            ));
        } catch (PDOException $e) {
            $this->handleActionError($e, 'Keberangkatan tidak dapat diubah.');
        }

        security\flash('success', 'Armada dan sopir diperbarui.');
        security\redirect('/operasional/penugasan');
    }

    public function batal(): void
    {
        csrf\verify('operasional.batal', security\post_scalar('_csrf'));
        session\touch();

        $id = security\positive_int(security\post_scalar('keberangkatan_id'));
        if ($id === null) {
            security\flash('error', 'Data keberangkatan tidak valid.');
            security\redirect('/operasional/penugasan');
        }

        $user = auth\user();
        $isSuper = ($user['nama_role'] ?? '') === 'superadmin';
        $pdo = db\connect($isSuper ? 'super' : 'admin');
        $function = $isSuper
            ? 'app.fn_superadmin_batalkan_keberangkatan'
            : 'app.fn_admin_batalkan_keberangkatan';

        try {
            db\transaction($pdo, static fn () => db\call($pdo, $function, [$id]));
        } catch (PDOException $e) {
            $this->handleActionError(
                $e,
                'Keberangkatan tidak dapat dibatalkan karena status atau tiket yang sudah terbit.'
            );
        }

        security\flash('success', $isSuper
            ? 'Keberangkatan dibatalkan. Tiket terkait ditandai BATAL.'
            : 'Keberangkatan dibatalkan.');
        security\redirect('/operasional/penugasan');
    }

    public function rute(): void
    {
        $pdo = db\connect($this->roleKey());

        $ruteStmt = $pdo->query(
            'SELECT rute_id, kode_rute, kota_asal, kota_tujuan, jarak_km,
                    estimasi_durasi_menit, status_rute
             FROM app.v_rute_admin
             ORDER BY kode_rute ASC'
        );

        $jadwalStmt = $pdo->query(
            'SELECT jadwal_layanan_id, kode_rute, kota_asal, kota_tujuan,
                    hari_operasi, jam_berangkat, tarif_default,
                    nomor_polisi_default, tanggal_mulai, tanggal_akhir, status_layanan
             FROM app.v_jadwal_admin
             ORDER BY kode_rute ASC, hari_operasi ASC, jam_berangkat ASC'
        );

        view\render('operasional-rute', [
            'title'  => 'Rute dan Jadwal',
            'rute'   => $ruteStmt->fetchAll(),
            'jadwal' => $jadwalStmt->fetchAll(),
        ]);
    }

    public function armada(): void
    {
        $pdo = db\connect($this->roleKey());
        $stmt = $pdo->query(
            'SELECT armada_id, nomor_polisi, merek_model, kapasitas
             FROM app.v_armada_admin
             ORDER BY nomor_polisi ASC'
        );

        view\render('operasional-armada', [
            'title'  => 'Data Armada',
            'rows'   => $stmt->fetchAll(),
        ]);
    }

    private function roleKey(): string
    {
        $user = auth\user();
        return ($user['nama_role'] ?? '') === 'superadmin' ? 'super' : 'admin';
    }

    private function handleActionError(PDOException $e, string $fallback): never
    {
        $token = db\error_token($e);

        if ($token === 'SESSION_TIDAK_VALID') {
            session\destroy();
            security\redirect('/login');
        }

        if ($token === 'AKSES_DITOLAK') {
            security\abort(403, 'Anda tidak memiliki akses untuk tindakan ini.');
        }

        $messages = [
            'TANGGAL_TIDAK_VALID'      => 'Tanggal tidak valid atau sudah lewat.',
            'JADWAL_TIDAK_VALID'       => 'Jadwal tidak aktif, hari tidak cocok, atau di luar rentang.',
            'ARMADA_TIDAK_TERSEDIA'    => 'Armada tidak tersedia.',
            'SOPIR_TIDAK_VALID'        => 'Sopir tidak valid atau tidak aktif.',
            'OVERLAP_JADWAL'           => 'Armada atau sopir sudah ditugaskan pada waktu tersebut.',
            'KAPASITAS_TIDAK_CUKUP'    => 'Kapasitas armada baru lebih kecil dari tiket terjual.',
            'AKSI_TIDAK_VALID'         => $fallback,
        ];

        if (isset($messages[$token])) {
            security\flash('error', $messages[$token]);
            security\redirect('/operasional/penugasan');
        }

        security\log_internal('OPERASIONAL_ACTION_GAGAL: ' . $e->getMessage());
        security\abort(500, 'Tindakan tidak dapat diproses.');
    }
}
