<?php
declare(strict_types=1);

namespace app\controllers;

use app\db;
use app\security;
use app\view;
use PDO;

class AuditController
{
    private const JENIS = [
        'INSERT', 'UPDATE', 'DELETE', 'LOGIN', 'LOGIN_GAGAL',
        'LOGIN_DIBLOKIR', 'LOGOUT', 'AKSES_DITOLAK', 'CSRF_GAGAL',
    ];

    public function index(): void
    {
        $tz = new \DateTimeZone('Asia/Jakarta');
        $today = new \DateTimeImmutable('now', $tz);

        $dari = security\query_scalar('tanggal_dari');
        $sampai = security\query_scalar('tanggal_sampai');

        if ($dari === null) {
            $dari = $today->modify('-7 days')->format('Y-m-d');
        } else {
            $dari = security\strict_date($dari);
            if ($dari === null) {
                security\abort(400, 'Tanggal awal tidak valid.');
            }
        }

        if ($sampai === null) {
            $sampai = $today->format('Y-m-d');
        } else {
            $sampai = security\strict_date($sampai);
            if ($sampai === null) {
                security\abort(400, 'Tanggal akhir tidak valid.');
            }
        }

        if ($dari > $sampai) {
            security\abort(400, 'Tanggal awal tidak boleh melewati tanggal akhir.');
        }

        $range = (new \DateTimeImmutable($dari, $tz))->diff(new \DateTimeImmutable($sampai, $tz))->days;
        if ($range === false || $range > 365) {
            security\abort(400, 'Rentang tanggal maksimal satu tahun.');
        }

        $jenis = security\query_scalar('jenis_aksi');
        if ($jenis === '') {
            $jenis = null;
        }
        if ($jenis !== null && !in_array($jenis, self::JENIS, true)) {
            security\abort(400, 'Jenis aksi tidak valid.');
        }

        $akunId = null;
        $rawAkun = security\query_scalar('akun_id');
        if ($rawAkun !== null && $rawAkun !== '') {
            $akunId = security\positive_int($rawAkun);
            if ($akunId === null) {
                security\abort(400, 'Akun tidak valid.');
            }
        }

        $page = 1;
        $rawPage = security\query_scalar('page');
        if ($rawPage !== null && $rawPage !== '') {
            $parsed = security\positive_int($rawPage);
            if ($parsed === null || $parsed > 10000) {
                security\abort(400, 'Nomor halaman tidak valid.');
            }
            $page = $parsed;
        }

        $perPage = 25;
        $rawPerPage = security\query_scalar('per_page');
        if ($rawPerPage !== null && $rawPerPage !== '') {
            $parsed = security\positive_int($rawPerPage);
            if ($parsed === null || $parsed < 10 || $parsed > 100) {
                security\abort(400, 'Jumlah baris per halaman tidak valid.');
            }
            $perPage = $parsed;
        }

        $pdo = db\connect('super');

        $akunStmt = $pdo->query(
            'SELECT akun_id, username, nama_karyawan
             FROM app.v_akun_audit
             ORDER BY username ASC'
        );
        $accounts = $akunStmt->fetchAll();

        if ($akunId !== null) {
            $exists = false;
            foreach ($accounts as $account) {
                if ((int) $account['akun_id'] === $akunId) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                security\abort(400, 'Akun tidak valid.');
            }
        }

        $where = 'WHERE waktu_aktivitas >= CAST(:dari AS timestamptz)
                    AND waktu_aktivitas < CAST(:sampai AS date) + 1
                    AND jenis_aksi = COALESCE(CAST(:jenis AS varchar), jenis_aksi)
                    AND akun_id IS NOT DISTINCT FROM COALESCE(CAST(:akun AS int), akun_id)';

        $countStmt = $pdo->prepare('SELECT count(*) FROM app.v_audit_log ' . $where);
        $this->bindFilters($countStmt, $dari, $sampai, $jenis, $akunId);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $dataStmt = $pdo->prepare(
            'SELECT log_id, akun_id, username, waktu_aktivitas, jenis_aksi,
                    nama_tabel, id_record, hasil_aksi, detail_aktivitas, alamat_ip
             FROM app.v_audit_log
             ' . $where . '
             ORDER BY waktu_aktivitas DESC, log_id DESC
             LIMIT :limit OFFSET :offset'
        );
        $this->bindFilters($dataStmt, $dari, $sampai, $jenis, $akunId);
        $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();

        view\render('audit', [
            'title'     => 'Log Aktivitas',
            'rows'      => $dataStmt->fetchAll(),
            'accounts'  => $accounts,
            'jenis_list' => self::JENIS,
            'filters'   => [
                'tanggal_dari'  => $dari,
                'tanggal_sampai' => $sampai,
                'jenis_aksi'    => $jenis,
                'akun_id'       => $akunId,
            ],
            'page'       => $page,
            'per_page'   => $perPage,
            'total'      => $total,
            'total_page' => $totalPages,
        ]);
    }

    private function bindFilters(
        \PDOStatement $stmt,
        string $dari,
        string $sampai,
        ?string $jenis,
        ?int $akunId
    ): void {
        $stmt->bindValue(':dari', $dari, PDO::PARAM_STR);
        $stmt->bindValue(':sampai', $sampai, PDO::PARAM_STR);
        $stmt->bindValue(':jenis', $jenis, $jenis === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':akun', $akunId, $akunId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    }
}
