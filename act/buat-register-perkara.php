<?php
// TAHAP 2 - REGISTER PERKARA
// Membuat nomor register + mengisi tanggal_register (mulai hitungan 30 hari kerja pemeriksaan MPD).
// Status: Pending  ->  Proses Pemeriksaan MPD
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

$array_romawi = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
                 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];

try {
    $koneksi->beginTransaction();

    $query = $koneksi->prepare("SELECT * FROM perkara_mpw WHERE id_perkara = ? LIMIT 1");
    $query->execute([$id_perkara]);
    $perkara = $query->fetch(PDO::FETCH_ASSOC);

    if (!$perkara) {
        throw new Exception("Data perkara tidak ditemukan");
    }

    if (!empty($perkara['nomor_register'])) {
        $koneksi->rollBack();
        perkara_alert_redirect('Perkara ini sudah memiliki nomor register!', '../admin/perkara_index.php');
    }

    // Satu sumber waktu untuk tanggal_register, bulan & tahun di nomor register
    $sekarang       = perkara_now();
    $ts             = strtotime($sekarang);
    $tahunSekarang  = (int)date('Y', $ts);
    $bulanRomawi    = $array_romawi[(int)date('n', $ts)];

    $stmtKedudukan = $koneksi->prepare("SELECT nama_kedudukan FROM kedudukan WHERE id_kedudukan = ? LIMIT 1");
    $stmtKedudukan->execute([$perkara['id_kedudukan']]);
    $dataKedudukan = $stmtKedudukan->fetch(PDO::FETCH_ASSOC);
    if (!$dataKedudukan) {
        throw new Exception("Wilayah kedudukan perkara tidak ditemukan");
    }
    $identitasMpd = singkatKedudukan($dataKedudukan['nama_kedudukan']);

    // Nomor urut = nomor terbesar yang sudah dipakai di wilayah + tahun yang sama, ditambah 1.
    // Tahun dibandingkan dengan tanggal_register (bukan created_at).
    // Baris lama yang tanggal_register-nya masih NULL dikenali lewat tahun di ujung nomor register.
    $stmtUrut = $koneksi->prepare("
        SELECT MAX(CAST(SUBSTRING_INDEX(nomor_register, '/', 1) AS UNSIGNED)) AS maks
        FROM perkara_mpw
        WHERE id_kedudukan = ?
          AND nomor_register IS NOT NULL AND nomor_register <> ''
          AND (
                YEAR(tanggal_register) = ?
                OR (tanggal_register IS NULL AND nomor_register LIKE ?)
              )
    ");
    $stmtUrut->execute([$perkara['id_kedudukan'], $tahunSekarang, '%/' . $tahunSekarang]);
    $rowUrut = $stmtUrut->fetch(PDO::FETCH_ASSOC);

    $nomorUrutBaru = ((int)($rowUrut['maks'] ?? 0)) + 1;
    $nomorUrutFmt  = str_pad($nomorUrutBaru, 2, "0", STR_PAD_LEFT);

    $nomorRegister = $nomorUrutFmt . "/REG-PENG/" . $identitasMpd . "/" . $bulanRomawi . "/" . $tahunSekarang;

    $update = $koneksi->prepare("
        UPDATE perkara_mpw
        SET nomor_register   = ?,
            tanggal_register = ?,
            status           = ?
        WHERE id_perkara = ?
          AND (nomor_register IS NULL OR nomor_register = '')
    ");
    $update->execute([$nomorRegister, $sekarang, PERKARA_STATUS_PROSES, $id_perkara]);

    $koneksi->commit();

    perkara_alert_redirect(
        "Nomor Register Berhasil Dibuat!\n\nNomor Register: " . $nomorRegister .
        "\n\nSetelah mendapatkan nomor register perkara, perkara wajib diperiksa selama 30 hari kerja.",
        '../admin/perkara_index.php'
    );

} catch (Exception $e) {
    perkara_rollback($koneksi);
    perkara_alert_back('Gagal membuat nomor register: ' . $e->getMessage());
}
