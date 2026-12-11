<?php
declare(strict_types=1);

namespace app\controllers;

use app\csrf;
use app\db;
use app\security;
use app\session;
use app\view;
use PDOException;

class SopirController
{
    public function index(): void
    {
        $pdo = db\connect('sopir');
        $stmt = $pdo->query(
            'SELECT keberangkatan_id, tanggal_berangkat, jam_berangkat,
                    kode_rute, kota_asal, kota_tujuan, nomor_polisi, merek_model,
                    kapasitas, status_perjalanan, ping_aktif
             FROM app.v_penugasan_sopir
             ORDER BY tanggal_berangkat ASC, jam_berangkat ASC'
        );

        $rows = $stmt->fetchAll();
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

        $upcoming = [];
        $history = [];

        foreach ($rows as $row) {
            $isUpcoming = in_array((string) $row['status_perjalanan'], ['DIJADWALKAN', 'BERANGKAT'], true)
                || (string) $row['tanggal_berangkat'] >= $today;

            if ($isUpcoming) {
                $upcoming[] = $row;
            } else {
                $history[] = $row;
            }
        }

        view\render('sopir', [
            'title'    => 'Penugasan Saya',
            'upcoming' => $upcoming,
            'history'  => $history,
            'today'    => $today,
        ]);
    }

    public function mulai(): void
    {
        $this->runAction(
            'sopir.mulai',
            'app.fn_sopir_mulai_perjalanan',
            'Perjalanan dimulai.',
            'Perjalanan tidak dapat dimulai pada status atau tanggal ini.'
        );
    }

    public function selesai(): void
    {
        $this->runAction(
            'sopir.selesai',
            'app.fn_sopir_selesai_perjalanan',
            'Perjalanan ditandai selesai.',
            'Perjalanan tidak dapat diselesaikan pada status ini.'
        );
    }

    public function inactive(): void
    {
        $this->runAction(
            'sopir.inactive',
            'app.fn_sopir_tandai_inactive',
            'Armada ditandai tidak aktif. Tekan Ping Maintenance untuk memanggil petugas.',
            'Armada tidak dapat ditandai tidak aktif untuk penugasan ini.'
        );
    }

    public function ping(): void
    {
        $this->runAction(
            'sopir.ping',
            'app.fn_sopir_ping_maintenance',
            'Ping maintenance tercatat.',
            'Ping maintenance tidak dapat dicatat untuk penugasan ini.'
        );
    }

    private function runAction(
        string $csrfAction,
        string $function,
        string $successMessage,
        string $invalidMessage
    ): void {
        csrf\verify($csrfAction, security\post_scalar('_csrf'));
        session\touch();

        $id = security\positive_int(security\post_scalar('keberangkatan_id'));
        if ($id === null) {
            security\abort(400, 'Data penugasan tidak valid.');
        }

        $pdo = db\connect('sopir');

        try {
            db\transaction($pdo, static fn () => db\call($pdo, $function, [$id]));
        } catch (PDOException $e) {
            $token = db\error_token($e);

            if ($token === 'SESSION_TIDAK_VALID') {
                session\destroy();
                security\redirect('/login');
            }

            if ($token === 'AKSES_DITOLAK' || $token === 'AUDIT_LOG_APPEND_ONLY') {
                security\abort(403, 'Anda tidak memiliki akses ke penugasan ini.');
            }

            if ($token === 'AKSI_TIDAK_VALID') {
                security\flash('error', $invalidMessage);
                security\redirect('/sopir');
            }

            if ($token === 'ARMADA_TIDAK_TERSEDIA') {
                security\flash('error', 'Armada sedang tidak tersedia untuk perjalanan ini.');
                security\redirect('/sopir');
            }

            security\log_internal('SOPIR_ACTION_GAGAL: ' . $e->getMessage());
            security\flash('error', 'Terjadi kesalahan. Coba lagi.');
            security\redirect('/sopir');
        }

        security\flash('success', $successMessage);
        security\redirect('/sopir');
    }
}
