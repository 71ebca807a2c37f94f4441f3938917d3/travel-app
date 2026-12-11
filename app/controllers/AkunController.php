<?php
declare(strict_types=1);

namespace app\controllers;

use app\db;
use app\view;

class AkunController
{
    public function index(): void
    {
        $pdo = db\connect('super');

        $stmt = $pdo->query(
            'SELECT akun_id, username, nama_karyawan, nama_role, status_akun, status_karyawan
             FROM app.v_akun_audit
             ORDER BY nama_role, username'
        );
        $rows = $stmt->fetchAll();

        $aktif = 0;
        $nonaktif = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = (string) ($row['status_akun'] ?? '');
            if ($status === 'AKTIF') {
                $aktif++;
            } elseif ($status === 'NONAKTIF') {
                $nonaktif++;
            }
        }

        view\render('akun', [
            'title' => 'Akun',
            'rows' => $rows,
            'total' => count($rows),
            'aktif' => $aktif,
            'nonaktif' => $nonaktif,
        ]);
    }
}
