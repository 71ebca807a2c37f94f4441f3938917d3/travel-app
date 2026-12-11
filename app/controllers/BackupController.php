<?php
declare(strict_types=1);

namespace app\controllers;

use app\db;
use app\view;
use PDO;

class BackupController
{
    private const RIWAYAT_LIMIT = 20;
    private const STALE_HOURS = 26;
    private const KOLOM = 'backup_id, waktu_mulai, waktu_selesai, jenis, status, nama_file,
        ukuran_byte, checksum_sha256, pesan, dicatat_oleh, waktu_catat';

    public function index(): void
    {
        $pdo = db\connect('super');

        $stmt = $pdo->prepare(
            'SELECT ' . self::KOLOM . ' FROM app.v_backup_log
             ORDER BY COALESCE(waktu_selesai, waktu_catat) DESC, backup_id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':limit', self::RIWAYAT_LIMIT, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $lastRun = $this->latest($pdo, 'BACKUP', null);
        $lastSuccess = $this->latest($pdo, 'BACKUP', 'SUKSES');
        $lastRestore = $this->latest($pdo, 'RESTORE_TEST', null);

        $ageHours = null;
        $ageSeconds = null;
        $lastSuccessTime = $lastSuccess !== null ? $this->eventTime($lastSuccess) : null;
        if ($lastSuccessTime !== null) {
            try {
                $time = new \DateTimeImmutable($lastSuccessTime);
                $ageSeconds = max(0, time() - $time->getTimestamp());
                $ageHours = intdiv($ageSeconds, 3600);
            } catch (\Exception) {
                $ageHours = null;
                $ageSeconds = null;
            }
        }

        $stale = $lastSuccess === null || $ageSeconds === null
            || $ageSeconds > self::STALE_HOURS * 3600;

        view\render('backup', [
            'title' => 'Backup',
            'rows' => $rows,
            'last_run' => $lastRun,
            'last_success' => $lastSuccess,
            'last_restore' => $lastRestore,
            'age_hours' => $ageHours,
            'stale' => $stale,
            'stale_hours' => self::STALE_HOURS,
        ]);
    }

    private function latest(PDO $pdo, string $jenis, ?string $status): ?array
    {
        $sql = 'SELECT ' . self::KOLOM . ' FROM app.v_backup_log WHERE jenis = :jenis';
        if ($status !== null) {
            $sql .= ' AND status = :status';
        }
        $sql .= ' ORDER BY COALESCE(waktu_selesai, waktu_catat) DESC, backup_id DESC LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':jenis', $jenis, PDO::PARAM_STR);
        if ($status !== null) {
            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        }
        $stmt->execute();
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    private function eventTime(array $row): ?string
    {
        foreach (['waktu_selesai', 'waktu_catat'] as $key) {
            if (is_string($row[$key] ?? null) && $row[$key] !== '') {
                return $row[$key];
            }
        }

        return null;
    }
}
