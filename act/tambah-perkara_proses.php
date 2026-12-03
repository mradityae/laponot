<?php
// TAHAP 1 - INPUT PERKARA (status: Pending)
// Tanggal yang terisi di tahap ini: created_at (tanggal input). tanggal_register BELUM terisi,
// baru terisi saat nomor register dibuat (act/buat-register-perkara.php).
include_once __DIR__ . '/../config/perkara_helper.php';
perkara_session_start();

// Pastikan user sudah login
if (!isset($_SESSION['kode_user']) || !isset($_SESSION['email'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    echo "WRONG ACCESS";
    exit();
}

perkara_cek_post_terlalu_besar();

include __DIR__ . '/../config/koneksi.php';
perkara_db_siap($koneksi);

if (file_exists(__DIR__ . '/../models/models.php')) {
    include_once __DIR__ . '/../models/models.php';
}

if (!function_exists('RemoveSpecialChar')) {
    function RemoveSpecialChar($data) {
        return htmlspecialchars(strip_tags(trim($data)));
    }
}

$id_user_login = (int)$_SESSION['kode_user'];

// Sanitasi input
$judulPerkara     = RemoveSpecialChar($_POST['judul'] ?? '');
$uraian_pengaduan = RemoveSpecialChar($_POST['uraian_pengaduan'] ?? '');
$jenisTerlapor    = RemoveSpecialChar($_POST['jenis_terlapor'] ?? '');
$namaPelapor      = RemoveSpecialChar($_POST['nama_pelapor'] ?? '');
$noHpPelapor      = RemoveSpecialChar($_POST['no_hp_pelapor'] ?? '');
$noHpTerlapor     = RemoveSpecialChar($_POST['no_hp_terlapor'] ?? '');
$alamatPelapor    = RemoveSpecialChar($_POST['alamat_pelapor'] ?? '');
$alamatTerlapor   = RemoveSpecialChar($_POST['alamat_terlapor'] ?? '');
$dataDukungLink   = RemoveSpecialChar($_POST['data_dukung_link'] ?? '');

if (!in_array($jenisTerlapor, ['database', 'manual'], true)) {
    perkara_alert_back('Jenis terlapor tidak valid.');
}

$idNotaris          = null;
$namaTerlaporManual = null;
$idKedudukan        = 0;

try {
    if ($jenisTerlapor == 'database') {
        // kolom int: kirim int/NULL, bukan string kosong (error di MySQL strict mode)
        $idNotaris = (int)($_POST['id_notaris'] ?? 0);
        if ($idNotaris <= 0) {
            throw new Exception('Nama terlapor (notaris) belum dipilih.');
        }
        $q = $koneksi->prepare("SELECT id_kedudukan FROM notaris WHERE id_notaris = ? LIMIT 1");
        $q->execute([$idNotaris]);
        $resNotaris  = $q->fetch(PDO::FETCH_ASSOC);
        $idKedudukan = $resNotaris ? (int)$resNotaris['id_kedudukan'] : 0;
    } else {
        $namaTerlaporManual = RemoveSpecialChar($_POST['nama_terlapor_manual'] ?? '');
        if ($namaTerlaporManual === '') {
            throw new Exception('Nama terlapor belum diisi.');
        }
        $idKedudukan = (int)($_POST['id_kedudukan'] ?? 0);
    }

    if ($judulPerkara === '' || $namaPelapor === '') {
        throw new Exception('Judul perkara dan nama pelapor wajib diisi.');
    }

    // Surat pengaduan wajib ada (kolom NOT NULL)
    if (!isset($_FILES['surat_pengaduan']) || $_FILES['surat_pengaduan']['error'] === UPLOAD_ERR_NO_FILE) {
        throw new Exception('Surat pengaduan (PDF) wajib diunggah.');
    }

    $koneksi->beginTransaction();

    $queryInsert = $koneksi->prepare("
        INSERT INTO perkara_mpw (
            nomor_register, judul, uraian_pengaduan, jenis_terlapor, id_notaris,
            nama_terlapor_manual, id_kedudukan, nama_pelapor, no_hp_pelapor, no_hp_terlapor,
            alamat_pelapor, alamat_terlapor, data_dukung_link,
            surat_pengaduan, created_by, created_at, status
        ) VALUES (
            NULL, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?,
            '', ?, ?, ?
        )
    ");

    $queryInsert->execute([
        $judulPerkara,
        $uraian_pengaduan,
        $jenisTerlapor,
        $idNotaris,
        $namaTerlaporManual,
        $idKedudukan,
        $namaPelapor,
        $noHpPelapor,
        $noHpTerlapor,
        $alamatPelapor,
        $alamatTerlapor,
        $dataDukungLink,
        $id_user_login,
        perkara_now(),
        PERKARA_STATUS_PENDING
    ]);

    $id_perkara = (int)$koneksi->lastInsertId();

    // Upload berkas tahap registrasi: upload/{id_user}/{id_perkara}/
    $db_surat_pengaduan = perkara_simpan_upload('surat_pengaduan', $id_user_login, $id_perkara, 'SURAT_PENGADUAN');
    $db_sk_majelis      = perkara_simpan_upload('sk_majelis_pemeriksa', $id_user_login, $id_perkara, 'SK_MAJELIS');

    $queryUpdateFile = $koneksi->prepare("
        UPDATE perkara_mpw SET
            surat_pengaduan = ?,
            sk_majelis_pemeriksa = ?
        WHERE id_perkara = ?
    ");
    $queryUpdateFile->execute([
        $db_surat_pengaduan ?: '',
        $db_sk_majelis,
        $id_perkara
    ]);

    $koneksi->commit();

    perkara_alert_redirect('Data Perkara Berhasil Disimpan Dengan Status Pending!', '../admin/perkara_index.php');

} catch (Exception $e) {
    perkara_rollback($koneksi);
    perkara_alert_back('Gagal Menyimpan Data Registrasi: ' . $e->getMessage());
}
