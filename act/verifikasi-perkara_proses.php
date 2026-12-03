<?php
// TAHAP 4 - VERIFIKASI MPW (superadmin)
// Mengisi verifikasi, catatan_verifikasi dan tanggal_verifikasi.
include_once __DIR__ . '/../config/perkara_helper.php';
perkara_session_start();

if (!isset($_SESSION['kode_user'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    echo "Invalid Request";
    exit();
}

include __DIR__ . '/../config/koneksi.php';
perkara_db_siap($koneksi);

$id_perkara = (int)($_POST['id_perkara'] ?? 0);
$verifikasi = trim($_POST['verifikasi'] ?? '');
$catatan    = trim($_POST['catatan_verifikasi'] ?? '');

if ($id_perkara <= 0) {
    perkara_alert_back('ID perkara tidak valid');
}

if ($verifikasi != 'Terverifikasi' && $verifikasi != 'Tidak Terverifikasi') {
    perkara_alert_back('Status verifikasi tidak valid');
}

try {
    $koneksi->beginTransaction();

    $cek = $koneksi->prepare("SELECT status FROM perkara_mpw WHERE id_perkara = ? LIMIT 1");
    $cek->execute([$id_perkara]);
    $row = $cek->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new Exception('Data perkara tidak ditemukan.');
    }
    if (trim($row['status']) !== PERKARA_STATUS_MPW) {
        throw new Exception('Perkara belum diteruskan ke MPW, belum bisa diverifikasi.');
    }

    $query = $koneksi->prepare("
        UPDATE perkara_mpw
        SET verifikasi         = ?,
            catatan_verifikasi = ?,
            tanggal_verifikasi = ?
        WHERE id_perkara = ?
    ");
    $query->execute([$verifikasi, $catatan, perkara_now(), $id_perkara]);

    $koneksi->commit();

    perkara_alert_redirect('Verifikasi perkara berhasil disimpan', '../superadmin/perkara_index.php');

} catch (Exception $e) {
    perkara_rollback($koneksi);
    perkara_alert_back('Gagal menyimpan verifikasi: ' . $e->getMessage());
}
