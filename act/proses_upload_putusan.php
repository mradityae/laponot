<?php
// TAHAP 5 - PUTUSAN (superadmin)
// Menyimpan ringkasan putusan + dokumen putusan MPW/MPP, dan mengisi tanggal_putusan.
//  - tanggal_putusan terisi saat putusan (teks/dokumen) pertama kali tersimpan
//  - edit berikutnya tidak mengubah tanggal_putusan
//  - bila seluruh isi putusan dikosongkan, tanggal_putusan ikut dikosongkan
include_once __DIR__ . '/../config/perkara_helper.php';
perkara_session_start();

if (!isset($_SESSION['kode_user']) || !isset($_SESSION['email'])) {
    header("Location: ../login.php");
    exit();
}

if (!($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_putusan']))) {
    exit();
}

perkara_cek_post_terlalu_besar();

include __DIR__ . '/../config/koneksi.php';
perkara_db_siap($koneksi);

$id_perkara   = isset($_POST['id_perkara']) ? (int)$_POST['id_perkara'] : 0;
$putusan_text = isset($_POST['putusan']) ? trim($_POST['putusan']) : '';

if ($id_perkara <= 0) {
    perkara_alert_back('ID Perkara Tidak Valid.');
}

try {
    $koneksi->beginTransaction();

    $stmtCek = $koneksi->prepare("SELECT created_by, putusan_mpw, putusan_mpp, tanggal_putusan FROM perkara_mpw WHERE id_perkara = ? LIMIT 1");
    $stmtCek->execute([$id_perkara]);
    $cur = $stmtCek->fetch(PDO::FETCH_ASSOC);

    if (!$cur) {
        throw new Exception('Data perkara tidak ditemukan.');
    }

    $cb = (int)$cur['created_by'];
    $ekstensi = ['pdf', 'doc', 'docx'];
    $maks     = 20 * 1024 * 1024;

    $db_putusan_mpw = perkara_simpan_upload('putusan_mpw', $cb, $id_perkara, 'PUTUSAN_MPW', $ekstensi, $maks) ?: $cur['putusan_mpw'];
    $db_putusan_mpp = perkara_simpan_upload('putusan_mpp', $cb, $id_perkara, 'PUTUSAN_MPP', $ekstensi, $maks) ?: $cur['putusan_mpp'];

    $adaPutusan = ($putusan_text !== '' || !empty($db_putusan_mpw) || !empty($db_putusan_mpp));

    if ($adaPutusan) {
        $tanggalPutusan = perkara_tgl_kosong($cur['tanggal_putusan']) ? perkara_now() : $cur['tanggal_putusan'];
    } else {
        $tanggalPutusan = null;
    }

    $queryUpdatePutusan = $koneksi->prepare("
        UPDATE perkara_mpw SET
            putusan         = ?,
            putusan_mpw     = ?,
            putusan_mpp     = ?,
            tanggal_putusan = ?
        WHERE id_perkara = ?
    ");
    $queryUpdatePutusan->execute([
        $putusan_text,
        $db_putusan_mpw,
        $db_putusan_mpp,
        $tanggalPutusan,
        $id_perkara
    ]);

    $koneksi->commit();

    perkara_alert_redirect('Data & Dokumen Putusan Berhasil Diperbarui!', '../superadmin/perkara_index.php');

} catch (Exception $e) {
    perkara_rollback($koneksi);
    perkara_alert_back('Gagal Memperbarui Dokumen Putusan: ' . $e->getMessage());
}
