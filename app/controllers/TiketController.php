<?php
declare(strict_types=1);

namespace app\controllers;

use app\auth;
use app\csrf;
use app\db;
use app\security;
use app\session;
use app\view;
use PDO;
use PDOException;

class TiketController
{
    public function index(): void
    {
        $pdo = db\connect('tiket');

        $summaryStmt = $pdo->query(
            "SELECT count(DISTINCT kode_rute) AS total_rute,
                    count(DISTINCT kode_rute || '|' || jam_berangkat) AS total_jadwal
             FROM app.v_keberangkatan_tiket
             WHERE tanggal_berangkat >= CURRENT_DATE"
        );
        $summary = $summaryStmt->fetch();

        $stmt = $pdo->query(
            'SELECT keberangkatan_id, tanggal_berangkat, jam_berangkat,
                    kode_rute, kota_asal, kota_tujuan, nomor_polisi, merek_model,
                    kapasitas, kursi_terjual, tarif_default,
                    status_perjalanan, status_armada
             FROM app.v_keberangkatan_tiket
             WHERE tanggal_berangkat >= CURRENT_DATE
             ORDER BY tanggal_berangkat ASC, jam_berangkat ASC'
        );

        view\render('tiket-index', [
            'title'    => 'Ringkasan Tiket',
            'summary'  => is_array($summary) ? $summary : ['total_rute' => 0, 'total_jadwal' => 0],
            'rows'     => $stmt->fetchAll(),
        ]);
    }

    public function form(): void
    {
        $hasId = array_key_exists('keberangkatan_id', $_GET);
        $id = $hasId ? security\positive_int(security\query_scalar('keberangkatan_id')) : null;
        if ($hasId && $id === null) {
            security\abort(400, 'Data keberangkatan tidak valid.');
        }

        $pdo = db\connect('tiket');

        if ($id === null) {
            $stmt = $pdo->query(
                "SELECT keberangkatan_id, tanggal_berangkat, jam_berangkat,
                        kode_rute, kota_asal, kota_tujuan, nomor_polisi, merek_model,
                        kapasitas, kursi_terjual, tarif_default
                 FROM app.v_keberangkatan_tiket
                 WHERE tanggal_berangkat >= CURRENT_DATE
                   AND status_perjalanan = 'DIJADWALKAN'
                 ORDER BY tanggal_berangkat ASC, jam_berangkat ASC"
            );

            view\render('tiket-pilih', [
                'title' => 'Terbitkan Tiket',
                'rows'  => $stmt->fetchAll(),
            ]);
        }

        $stmt = $pdo->prepare(
            'SELECT keberangkatan_id, tanggal_berangkat, jam_berangkat,
                    kode_rute, kota_asal, kota_tujuan, nomor_polisi, merek_model,
                    kapasitas, kursi_terjual, tarif_default,
                    status_perjalanan, status_armada
             FROM app.v_keberangkatan_tiket
             WHERE keberangkatan_id = CAST(:id AS int)'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        if (!is_array($row)) {
            security\abort(404, 'Data keberangkatan tidak ditemukan.');
        }

        $seatStmt = $pdo->prepare(
            'SELECT nomor_kursi
             FROM app.v_kursi_terisi
             WHERE keberangkatan_id = CAST(:id AS int)
             ORDER BY nomor_kursi ASC'
        );
        $seatStmt->bindValue(':id', $id, PDO::PARAM_INT);
        $seatStmt->execute();

        $occupied = array_map(
            static fn (array $seat): int => (int) $seat['nomor_kursi'],
            $seatStmt->fetchAll()
        );

        $petugas = auth\user();

        view\render('tiket-form', [
            'title'      => 'Terbitkan tiket',
            'row'        => $row,
            'occupied'   => $occupied,
            'petugas'    => is_array($petugas) ? (string) ($petugas['nama_karyawan'] ?? '') : '',
            'csrf_token' => csrf\token('tiket.terbitkan'),
        ]);
    }

    public function terbitkan(): void
    {
        $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($contentType !== 'application/json') {
            security\json_out(['ok' => false, 'error' => 'Permintaan harus berformat JSON.'], 400);
        }

        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) {
            security\json_out(['ok' => false, 'error' => 'Permintaan terlalu besar.'], 413);
        }

        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        csrf\verify('tiket.terbitkan', is_string($token) ? $token : null, true);
        session\touch();

        $body = file_get_contents('php://input');
        if (!is_string($body) || $body === '' || strlen($body) > 8192) {
            security\json_out(['ok' => false, 'error' => 'Body permintaan tidak valid.'], 400);
        }

        $input = json_decode($body, true, 4);
        if (!is_array($input)) {
            security\json_out(['ok' => false, 'error' => 'Body permintaan tidak valid.'], 400);
        }

        $allowed = ['keberangkatan_id', 'nomor_kursi', 'tarif_dibayar'];
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                security\json_out(['ok' => false, 'error' => 'Field permintaan tidak dikenal.'], 400);
            }
        }

        $keberangkatanId = $input['keberangkatan_id'] ?? null;
        $nomorKursi = $input['nomor_kursi'] ?? null;
        $tarif = $input['tarif_dibayar'] ?? null;

        if (!is_int($keberangkatanId) || $keberangkatanId < 1 || $keberangkatanId > 2147483647) {
            security\json_out(['ok' => false, 'error' => 'Keberangkatan tidak valid.'], 400);
        }

        if (!is_int($nomorKursi) || $nomorKursi < 1 || $nomorKursi > 32767) {
            security\json_out(['ok' => false, 'error' => 'Nomor kursi tidak valid.'], 400);
        }

        if (!is_string($tarif) || preg_match('/^\d{1,10}(\.\d{1,2})?$/', $tarif) !== 1 || (float) $tarif <= 0.0) {
            security\json_out(['ok' => false, 'error' => 'Tarif tidak valid.'], 400);
        }

        $pdo = db\connect('tiket');

        $check = $pdo->prepare(
            'SELECT status_perjalanan
             FROM app.v_keberangkatan_tiket
             WHERE keberangkatan_id = CAST(:id AS int)'
        );
        $check->bindValue(':id', $keberangkatanId, PDO::PARAM_INT);
        $check->execute();
        $departure = $check->fetch();

        if (!is_array($departure)) {
            security\json_out(['ok' => false, 'error' => 'Keberangkatan tidak ditemukan.'], 404);
        }

        if ((string) $departure['status_perjalanan'] !== 'DIJADWALKAN') {
            security\json_out(['ok' => false, 'error' => 'Keberangkatan tidak dapat dijual.'], 409);
        }

        try {
            $rows = db\transaction($pdo, static fn (): array => db\call(
                $pdo,
                'app.fn_terbitkan_tiket',
                [$keberangkatanId, $nomorKursi, $tarif]
            ));
        } catch (PDOException $e) {
            $this->jsonError($e);
        }

        $row = $rows[0] ?? null;
        if (!is_array($row) || !isset($row['kode_tiket'], $row['tiket_id'])) {
            security\log_internal('TIKET_RETURN_TIDAK_LENGKAP');
            security\json_out(['ok' => false, 'error' => 'Tiket tidak dapat diterbitkan.'], 500);
        }

        security\json_out([
            'ok'    => true,
            'tiket' => [
                'kode_tiket'       => (string) $row['kode_tiket'],
                'tiket_id'         => (int) $row['tiket_id'],
                'keberangkatan_id' => $keberangkatanId,
                'nomor_kursi'      => $nomorKursi,
                'tarif_dibayar'    => number_format((float) $tarif, 2, '.', ''),
            ],
        ], 201);
    }

    public function daftar(): void
    {
        $page = 1;
        $perPage = 25;

        $rawPage = security\query_scalar('page');
        if ($rawPage !== null) {
            $parsed = security\positive_int($rawPage);
            if ($parsed === null || $parsed > 10000) {
                security\abort(400, 'Nomor halaman tidak valid.');
            }
            $page = $parsed;
        }

        $rawPerPage = security\query_scalar('per_page');
        if ($rawPerPage !== null) {
            $parsed = security\positive_int($rawPerPage);
            if ($parsed === null || $parsed < 10 || $parsed > 100) {
                security\abort(400, 'Jumlah baris per halaman tidak valid.');
            }
            $perPage = $parsed;
        }

        $pdo = db\connect('tiket');

        $total = (int) $pdo->query('SELECT count(*) FROM app.v_tiket_staff')->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare(
            'SELECT tiket_id, kode_tiket, keberangkatan_id, tanggal_berangkat,
                    jam_berangkat, kota_asal, kota_tujuan, nomor_kursi,
                    tarif_dibayar, status_tiket, waktu_terbit
             FROM app.v_tiket_staff
             ORDER BY waktu_terbit DESC, tiket_id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        view\render('tiket-daftar', [
            'title'      => 'Tiket Saya',
            'rows'       => $stmt->fetchAll(),
            'page'       => $page,
            'per_page'   => $perPage,
            'total'      => $total,
            'total_page' => $totalPages,
        ]);
    }

    private function jsonError(PDOException $e): never
    {
        $token = db\error_token($e);

        if ($token === 'SESSION_TIDAK_VALID') {
            session\destroy();
            security\json_out(['ok' => false, 'error' => 'Sesi tidak valid. Silakan masuk lagi.'], 401);
        }

        if ($token === 'TIKET_SUDAH_ADA') {
            security\json_out(['ok' => false, 'error' => 'Kursi sudah terjual. Pilih kursi lain.'], 409);
        }

        if ($token === 'KURSI_TIDAK_VALID') {
            security\json_out(['ok' => false, 'error' => 'Nomor kursi di luar kapasitas armada.'], 400);
        }

        if ($token === 'TARIF_TIDAK_VALID') {
            security\json_out(['ok' => false, 'error' => 'Tarif tidak sesuai tarif default jadwal.'], 400);
        }

        if ($token === 'AKSI_TIDAK_VALID') {
            security\json_out(['ok' => false, 'error' => 'Keberangkatan tidak dapat dijual saat ini.'], 409);
        }

        security\log_internal('TIKET_GAGAL: ' . $e->getMessage());
        security\json_out(['ok' => false, 'error' => 'Tiket tidak dapat diterbitkan.'], 500);
    }
}
