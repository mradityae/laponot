<?php
include_once __DIR__ . '/../config/perkara_helper.php';
perkara_session_start();

if (!isset($_SESSION['kode_user'])) {
    header("Location: ../login.php");
    exit();
}

include __DIR__ . '/../config/koneksi.php';
perkara_db_siap($koneksi);

$id_perkara = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id_perkara <= 0) {
    die("ID perkara tidak valid");
}

try {
    $query = $koneksi->prepare("SELECT * FROM perkara_mpw WHERE id_perkara = ? LIMIT 1");
    $query->execute([$id_perkara]);
    $data = $query->fetch(PDO::FETCH_ASSOC);

    if (!$data) {
        die("Data perkara tidak ditemukan");
    }

    // Hapus data di database dulu; file fisik dihapus hanya jika DB berhasil
    $hapus = $koneksi->prepare("DELETE FROM perkara_mpw WHERE id_perkara = ?");
    $hapus->execute([$id_perkara]);

    // Semua berkas perkara (termasuk dokumen putusan MPW/MPP)
    $daftar_file = [
        'surat_pengaduan',
        'sk_majelis_pemeriksa',
        'surat_pemanggilan',
        'ba_pemeriksaan',
        'laporan_hasil_pemeriksaan',
        'rekomendasi',
        'putusan_mpw',
        'putusan_mpp'
    ];

    foreach ($daftar_file as $kolom) {
        // data_dukung_tambahan berisi link Google Drive, bukan file, jadi tidak ikut dihapus
        perkara_hapus_file($data[$kolom] ?? '');
    }

    // Rapikan folder upload perkara bila sudah kosong
    list($dirFisik) = perkara_upload_dir($data['created_by'], $id_perkara);
    if (is_dir($dirFisik)) {
        @rmdir($dirFisik);
    }

    perkara_alert_redirect('Data perkara berhasil dihapus!', '../superadmin/perkara_index.php');

} catch (Exception $e) {
    perkara_alert_back('Gagal menghapus perkara: ' . $e->getMessage());
}
