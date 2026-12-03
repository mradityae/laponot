<?php
// act/pemeriksaan-protokol_proses.php
session_save_path('../login/session');
session_start();
include __DIR__ . '/../config/koneksi.php';
include __DIR__ . '/../models/protokol_bobot_helper.php';
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['email'])) {
    header('Location: ../login/index.php');
    exit;
}

$role     = (int)($_SESSION['user_role'] ?? -1);
$kodeUser = (int)($_SESSION['kode_user'] ?? 0);
$aksi     = $_REQUEST['aksi'] ?? '';

function setProsesFlash(string $type, string $msg): void
{
    $_SESSION['protokol_flash'] = ['type' => $type, 'msg' => $msg];
}

function eDoc($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function uploadTtdTim(int $idKedudukan, ?string $oldPath = null, ?string &$errMsg = null): ?string
{
    if (empty($_FILES['ttd_pemeriksa']['name']) || $_FILES['ttd_pemeriksa']['error'] === UPLOAD_ERR_NO_FILE) {
        return $oldPath;
    }
    if ($_FILES['ttd_pemeriksa']['error'] !== UPLOAD_ERR_OK) {
        $errMsg = 'Gagal mengunggah file tanda tangan (kode error ' . (int)$_FILES['ttd_pemeriksa']['error'] . ').';
        return $oldPath;
    }
    if ((int)$_FILES['ttd_pemeriksa']['size'] > 512000) {
        $errMsg = 'Ukuran file tanda tangan maksimal 500 KB.';
        return $oldPath;
    }
    $ext  = strtolower(pathinfo((string)$_FILES['ttd_pemeriksa']['name'], PATHINFO_EXTENSION));
    $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['ttd_pemeriksa']['tmp_name']) : 'image/png';
    if ($ext !== 'png' || $mime !== 'image/png') {
        $errMsg = 'File tanda tangan wajib berformat PNG (.png).';
        return $oldPath;
    }

    $dir = __DIR__ . '/../uploads/ttd_tim/';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        $errMsg = 'Folder upload tanda tangan tidak dapat dibuat.';
        return $oldPath;
    }
    $fname = 'ttd_tim_' . $idKedudukan . '_' . time() . '_' . random_int(100, 999) . '.png';
    if (move_uploaded_file($_FILES['ttd_pemeriksa']['tmp_name'], $dir . $fname)) {
        if ($oldPath && is_file(__DIR__ . '/../' . $oldPath)) {
            @unlink(__DIR__ . '/../' . $oldPath);
        }
        return 'uploads/ttd_tim/' . $fname;
    }
    $errMsg = 'Gagal memindahkan file tanda tangan ke folder tujuan.';
    return $oldPath;
}

function formatTanggalIndo(?string $dateStr): string
{
    if (!$dateStr) return '-';
    $bulanIndo = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('d', $ts) . ' ' . ($bulanIndo[(int)date('n', $ts)] ?? '') . ' ' . date('Y', $ts);
}

function renderTtdSlot(?string $relPath, string $altName, string $classSpace = 'ttd-space'): string
{
    $rel = trim((string)$relPath);
    if ($rel !== '' && is_file(__DIR__ . '/../' . $rel)) {
        return '<img src="../' . eDoc($rel) . '" alt="TTD ' . eDoc($altName) . '">';
    }
    return '<div class="' . eDoc($classSpace) . '"></div>';
}

function bapOpt(string $optMark, ?string $actual, string $candidate): string
{
    return $optMark($actual, $candidate);
}

// -------------------------------------------------------------------------
// AKSI NOTARIS (user_role == 2)
// -------------------------------------------------------------------------
if ($aksi === 'simpan_notaris') {
    if ($role !== 2 || $kodeUser <= 0) die('Akses ditolak.');

    $idNotaris     = $kodeUser;
    $tahun         = (int)($_POST['tahun'] ?? date('Y'));
    $idPeriksaPost = (int)($_POST['id_pemeriksaan'] ?? 0);

    $stNot = $koneksi->prepare("SELECT id_notaris, id_kedudukan, sk, no_ba_pelantikan FROM notaris WHERE id_notaris = :id LIMIT 1");
    $stNot->execute([':id' => $idNotaris]);
    $notRow = $stNot->fetch(PDO::FETCH_ASSOC);
    if (!$notRow) die('Data notaris tidak ditemukan.');

    $idKedudukan = (int)$notRow['id_kedudukan'];
    $noSk        = trim((string)($_POST['no_tgl_sk_pengangkatan'] ?? ($notRow['sk'] ?? '')));
    $noBa        = trim((string)($_POST['no_tgl_ba_sumpah'] ?? ($notRow['no_ba_pelantikan'] ?? '')));
    $noSertCuti  = trim((string)($_POST['no_tgl_sertifikat_cuti'] ?? '0'));
    $noSkCuti    = trim((string)($_POST['no_tgl_sk_cuti'] ?? '0'));

    $statusRep   = in_array($_POST['status_repertorium'] ?? 'Ada', ['Ada', 'Tidak Ada'], true) ? $_POST['status_repertorium'] : 'Ada';
    $statusArsip = in_array($_POST['status_keadaan_arsip'] ?? 'Ada', ['Ada', 'Tidak Ada'], true) ? $_POST['status_keadaan_arsip'] : 'Ada';
    $kondisiJilid = in_array($_POST['kondisi_penjilidan'] ?? 'Baik', ['Baik', 'Cukup', 'Kurang'], true) ? $_POST['kondisi_penjilidan'] : 'Baik';
    $ujiPasal38  = in_array($_POST['uji_petik_pasal_38'] ?? 'Sesuai', ['Sesuai', 'Tidak Sesuai'], true) ? $_POST['uji_petik_pasal_38'] : 'Sesuai';

    $jmlKomputer = max(0, (int)($_POST['jml_komputer'] ?? 0));
    $jmlLaptop   = max(0, (int)($_POST['jml_laptop'] ?? 0));
    $jmlKetik    = max(0, (int)($_POST['jml_mesin_ketik'] ?? 0));
    $jmlMeja     = max(0, (int)($_POST['jml_meja'] ?? 0));
    $jmlLemari   = max(0, (int)($_POST['jml_lemari'] ?? 0));
    $jmlKursi    = max(0, (int)($_POST['jml_kursi_tamu'] ?? 0));
    $jmlFilling  = max(0, (int)($_POST['jml_filling_kabinet'] ?? 0));
    $jmlTelpFax  = max(0, (int)($_POST['jml_telp_fax'] ?? 0));

    $statusLapBul  = in_array($_POST['status_laporan_bulanan'] ?? 'Ada', ['Ada', 'Tidak Ada'], true) ? $_POST['status_laporan_bulanan'] : 'Ada';
    $memegangProt  = ($_POST['memegang_protokol_lain'] ?? 'Tidak') === 'Ya' ? 'Ya' : 'Tidak';
    $pekerjaanLain = ($_POST['pekerjaan_lain'] ?? 'Tidak') === 'Ada' ? 'Ada' : 'Tidak';

    $jmlSarjana = max(0, (int)($_POST['jml_pegawai_sarjana'] ?? 0));
    $jmlDiploma = max(0, (int)($_POST['jml_pegawai_diploma'] ?? 0));
    $jmlSlta    = max(0, (int)($_POST['jml_pegawai_slta'] ?? 0));
    $hariJam    = trim((string)($_POST['hari_jam_operasional'] ?? 'Senin-Jumat 08:00-17:00'));
    $sanksi     = trim((string)($_POST['sanksi_pernah_dijatuhkan'] ?? ''));

    $v1 = trim((string)($_POST['link_video_1'] ?? ''));
    $v2 = trim((string)($_POST['link_video_2'] ?? ''));
    $v3 = trim((string)($_POST['link_video_3'] ?? ''));
    $catatanGabung = 'Pekerjaan lain di luar jabatan notaris: ' . $pekerjaanLain . '; Karyawan Diploma: ' . $jmlDiploma;

    $paramsCommon = [
        ':ked' => $idKedudukan, ':th' => $tahun,
        ':st_sk' => $noSk !== '' ? 'Ada' : 'Tidak Ada', ':no_sk' => $noSk ?: null,
        ':st_ba' => $noBa !== '' ? 'Ada' : 'Tidak Ada', ':no_ba' => $noBa ?: null,
        ':st_scuti' => ($noSertCuti !== '' && $noSertCuti !== '0') ? 'Ada' : 'Tidak Ada', ':no_scuti' => $noSertCuti,
        ':st_kcuti' => ($noSkCuti !== '' && $noSkCuti !== '0') ? 'Ada' : 'Tidak Ada', ':no_kcuti' => $noSkCuti,
        ':st_rep' => $statusRep, ':st_arsip' => $statusArsip, ':kond_jilid' => $kondisiJilid, ':uji_38' => $ujiPasal38,
        ':komp' => $jmlKomputer, ':lap' => $jmlLaptop, ':ketik' => $jmlKetik, ':meja' => $jmlMeja,
        ':lemari' => $jmlLemari, ':kursi' => $jmlKursi, ':fill' => $jmlFilling, ':fax' => $jmlTelpFax,
        ':st_lap' => $statusLapBul, ':prot_lain' => $memegangProt, ':sarjana' => $jmlSarjana, ':slta' => $jmlSlta,
        ':jam_ops' => $hariJam, ':sanksi' => $sanksi ?: null, ':cat_kantor' => $catatanGabung,
        ':v1' => $v1, ':v2' => $v2, ':v3' => $v3,
    ];

    $cek = $koneksi->prepare("SELECT id_pemeriksaan FROM protokol_pemeriksaan WHERE id_notaris = :nid AND tahun = :th LIMIT 1");
    $cek->execute([':nid' => $idNotaris, ':th' => $tahun]);
    $ex = $cek->fetch(PDO::FETCH_ASSOC);
    $targetId = $ex ? (int)$ex['id_pemeriksaan'] : $idPeriksaPost;

    if ($targetId > 0) {
        $koneksi->prepare("
            UPDATE protokol_pemeriksaan SET
                id_kedudukan = :ked, tahun = :th, tanggal_kirim = NOW(),
                status_sk_pengangkatan = :st_sk, no_tgl_sk_pengangkatan = :no_sk,
                status_ba_sumpah = :st_ba, no_tgl_ba_sumpah = :no_ba,
                status_sertifikat_cuti = :st_scuti, no_tgl_sertifikat_cuti = :no_scuti,
                status_sk_cuti = :st_kcuti, no_tgl_sk_cuti = :no_kcuti,
                status_repertorium = :st_rep, status_keadaan_arsip = :st_arsip,
                kondisi_penjilidan = :kond_jilid, uji_petik_pasal_38 = :uji_38,
                jml_komputer = :komp, jml_laptop = :lap, jml_mesin_ketik = :ketik,
                jml_meja = :meja, jml_lemari = :lemari, jml_kursi_tamu = :kursi,
                jml_filling_kabinet = :fill, jml_telp_fax = :fax,
                status_laporan_bulanan = :st_lap, memegang_protokol_lain = :prot_lain,
                jml_pegawai_sarjana = :sarjana, jml_pegawai_slta = :slta,
                hari_jam_operasional = :jam_ops, sanksi_pernah_dijatuhkan = :sanksi,
                catatan_kantor = :cat_kantor, link_video_1 = :v1, link_video_2 = :v2, link_video_3 = :v3,
                status_pemeriksaan = 'Terkirim'
            WHERE id_pemeriksaan = :id AND id_notaris = :nid
        ")->execute($paramsCommon + [':id' => $targetId, ':nid' => $idNotaris]);
    } else {
        $koneksi->prepare("
            INSERT INTO protokol_pemeriksaan (
                id_notaris, id_kedudukan, tahun, tanggal_kirim,
                status_sk_pengangkatan, no_tgl_sk_pengangkatan, status_ba_sumpah, no_tgl_ba_sumpah,
                status_sertifikat_cuti, no_tgl_sertifikat_cuti, status_sk_cuti, no_tgl_sk_cuti,
                status_repertorium, status_keadaan_arsip, kondisi_penjilidan, uji_petik_pasal_38,
                jml_komputer, jml_laptop, jml_mesin_ketik, jml_meja, jml_lemari,
                jml_kursi_tamu, jml_filling_kabinet, jml_telp_fax,
                status_laporan_bulanan, memegang_protokol_lain,
                jml_pegawai_sarjana, jml_pegawai_slta, hari_jam_operasional,
                sanksi_pernah_dijatuhkan, catatan_kantor,
                link_video_1, link_video_2, link_video_3, status_pemeriksaan
            ) VALUES (
                :nid, :ked, :th, NOW(),
                :st_sk, :no_sk, :st_ba, :no_ba, :st_scuti, :no_scuti, :st_kcuti, :no_kcuti,
                :st_rep, :st_arsip, :kond_jilid, :uji_38,
                :komp, :lap, :ketik, :meja, :lemari, :kursi, :fill, :fax,
                :st_lap, :prot_lain, :sarjana, :slta, :jam_ops,
                :sanksi, :cat_kantor, :v1, :v2, :v3, 'Terkirim'
            )
        ")->execute($paramsCommon + [':nid' => $idNotaris]);
        $targetId = (int)$koneksi->lastInsertId();
    }

    echo "<script>alert('Pemeriksaan protokol berhasil dikirim ke MPD.'); window.location='../pengguna/pemeriksaan_protokol.php?id_pemeriksaan=" . $targetId . "&tab=detail';</script>";
    exit;
}

if ($aksi === 'upload_ttd_notaris') {
    if ($role !== 2 || $kodeUser <= 0) die('Akses ditolak.');
    $idNotaris = $kodeUser;
    $tahun     = (int)($_POST['tahun'] ?? date('Y'));

    if (empty($_FILES['ttd_notaris']['name']) || $_FILES['ttd_notaris']['error'] !== UPLOAD_ERR_OK) {
        echo "<script>alert('Pilih file tanda tangan PNG terlebih dahulu.'); history.back();</script>";
        exit;
    }
    $ext  = strtolower(pathinfo((string)$_FILES['ttd_notaris']['name'], PATHINFO_EXTENSION));
    $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['ttd_notaris']['tmp_name']) : 'image/png';
    if ($ext !== 'png' || $mime !== 'image/png' || (int)$_FILES['ttd_notaris']['size'] > 512000) {
        echo "<script>alert('File harus PNG dan maksimal 500 KB.'); history.back();</script>";
        exit;
    }

    $dir = __DIR__ . '/../uploads/ttd_notaris/';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        echo "<script>alert('Folder tanda tangan tidak dapat dibuat.'); history.back();</script>";
        exit;
    }
    $fname = 'ttd_notaris_' . $idNotaris . '_' . $tahun . '_' . time() . '.png';
    if (move_uploaded_file($_FILES['ttd_notaris']['tmp_name'], $dir . $fname)) {
        $relPath = 'uploads/ttd_notaris/' . $fname;
        $koneksi->prepare("UPDATE protokol_pemeriksaan SET ttd_notaris_file = :ttd WHERE id_notaris = :nid AND tahun = :th")
            ->execute([':ttd' => $relPath, ':nid' => $idNotaris, ':th' => $tahun]);
    }

    $stId = $koneksi->prepare("SELECT id_pemeriksaan FROM protokol_pemeriksaan WHERE id_notaris = :nid AND tahun = :th LIMIT 1");
    $stId->execute([':nid' => $idNotaris, ':th' => $tahun]);
    $pid = (int)($stId->fetchColumn() ?: 0);
    $redir = '../pengguna/pemeriksaan_protokol.php' . ($pid > 0 ? '?id_pemeriksaan=' . $pid . '&tab=detail' : '');
    echo "<script>alert('Tanda tangan digital berhasil disimpan.'); window.location=" . json_encode($redir) . ";</script>";
    exit;
}

// -------------------------------------------------------------------------
// AKSI MPD / ADMIN (user_role == 1)
// -------------------------------------------------------------------------
if ($aksi === 'tambah_tim' || $aksi === 'simpan_tim') {
    if ($role !== 1) die('Akses ditolak.');
    $idKedudukan   = (int)($_SESSION['kedudukan'] ?? 0);
    $idTim         = (int)($_POST['id_tim'] ?? 0);
    $namaTim       = trim((string)($_POST['nama_tim'] ?? 'Tim 1')) ?: 'Tim 1';
    $namaPemeriksa = trim((string)($_POST['nama_pemeriksa'] ?? ''));
    $unsur         = trim((string)($_POST['unsur'] ?? ''));
    $jabatan       = trim((string)($_POST['jabatan'] ?? 'Anggota')) ?: 'Anggota';

    if ($idKedudukan <= 0) {
        setProsesFlash('danger', 'Session kedudukan MPD tidak valid.');
    } elseif ($namaPemeriksa === '') {
        setProsesFlash('warning', 'Nama pemeriksa wajib diisi.');
    } else {
        if (strcasecmp($jabatan, 'Ketua') === 0) {
            $stKetua = $koneksi->prepare("SELECT COUNT(*) FROM protokol_tim_pemeriksa WHERE id_kedudukan = :ked AND aktif = 1 AND nama_tim = :tim AND jabatan = 'Ketua' AND id_tim <> :id");
            $stKetua->execute([':ked' => $idKedudukan, ':tim' => $namaTim, ':id' => $idTim]);
            if ((int)$stKetua->fetchColumn() > 0) {
                setProsesFlash('danger', "Jabatan Ketua pada {$namaTim} sudah terisi (maksimal 1 Ketua per tim).");
                header('Location: ../admin/pemeriksaan_protokol.php?tab=sub_tim');
                exit;
            }
        }
        try {
            $errUpload = null;
            if ($idTim > 0) {
                $stOld = $koneksi->prepare("SELECT ttd_file FROM protokol_tim_pemeriksa WHERE id_tim = :id AND id_kedudukan = :ked LIMIT 1");
                $stOld->execute([':id' => $idTim, ':ked' => $idKedudukan]);
                $oldRow = $stOld->fetch(PDO::FETCH_ASSOC);
                if (!$oldRow) {
                    setProsesFlash('danger', 'Data anggota tim tidak ditemukan.');
                } else {
                    $ttdPath = uploadTtdTim($idKedudukan, $oldRow['ttd_file'] ?: null, $errUpload);
                    $koneksi->prepare("
                        UPDATE protokol_tim_pemeriksa
                        SET nama_tim = :nama_tim, nama_pemeriksa = :nama_pemeriksa, unsur = :unsur, jabatan = :jabatan, ttd_file = :ttd_file
                        WHERE id_tim = :id AND id_kedudukan = :ked
                    ")->execute([
                        ':nama_tim' => $namaTim, ':nama_pemeriksa' => $namaPemeriksa,
                        ':unsur' => $unsur ?: null, ':jabatan' => $jabatan, ':ttd_file' => $ttdPath,
                        ':id' => $idTim, ':ked' => $idKedudukan,
                    ]);
                    setProsesFlash($errUpload ? 'warning' : 'success', $errUpload ? ('Data tim diperbarui, tetapi TTD belum diganti: ' . $errUpload) : 'Data anggota tim pemeriksa berhasil diperbarui.');
                }
            } else {
                $ttdPath = uploadTtdTim($idKedudukan, null, $errUpload);
                $koneksi->prepare("
                    INSERT INTO protokol_tim_pemeriksa (id_kedudukan, nama_tim, nama_pemeriksa, unsur, jabatan, ttd_file, aktif)
                    VALUES (:id_kedudukan, :nama_tim, :nama_pemeriksa, :unsur, :jabatan, :ttd_file, 1)
                ")->execute([
                    ':id_kedudukan' => $idKedudukan, ':nama_tim' => $namaTim,
                    ':nama_pemeriksa' => $namaPemeriksa, ':unsur' => $unsur ?: null,
                    ':jabatan' => $jabatan, ':ttd_file' => $ttdPath,
                ]);
                setProsesFlash($errUpload ? 'warning' : 'success', $errUpload ? ('Anggota tim ditambahkan, tetapi TTD tidak tersimpan: ' . $errUpload) : 'Anggota tim pemeriksa berhasil ditambahkan.');
            }
        } catch (Throwable $ex) {
            setProsesFlash('danger', 'Gagal menyimpan data tim pemeriksa: ' . $ex->getMessage());
        }
    }
    header('Location: ../admin/pemeriksaan_protokol.php?tab=sub_tim');
    exit;
}

if ($aksi === 'hapus_tim') {
    if ($role !== 1) die('Akses ditolak.');
    $idKedudukan = (int)($_SESSION['kedudukan'] ?? 0);
    $idTim       = (int)($_REQUEST['id_tim'] ?? 0);

    if ($idKedudukan > 0 && $idTim > 0) {
        try {
            $st = $koneksi->prepare("SELECT ttd_file FROM protokol_tim_pemeriksa WHERE id_tim = :id AND id_kedudukan = :ked LIMIT 1");
            $st->execute([':id' => $idTim, ':ked' => $idKedudukan]);
            $rowTim = $st->fetch(PDO::FETCH_ASSOC);

            if ($rowTim) {
                $ttd = $rowTim['ttd_file'] ?? null;
                $del = $koneksi->prepare("DELETE FROM protokol_tim_pemeriksa WHERE id_tim = :id AND id_kedudukan = :ked");
                $del->execute([':id' => $idTim, ':ked' => $idKedudukan]);
                if ($del->rowCount() > 0) {
                    if ($ttd && is_file(__DIR__ . '/../' . $ttd)) @unlink(__DIR__ . '/../' . $ttd);
                    setProsesFlash('success', 'Anggota tim pemeriksa berhasil dihapus.');
                } else {
                    setProsesFlash('warning', 'Tidak ada data anggota tim yang terhapus.');
                }
            } else {
                setProsesFlash('warning', 'Data anggota tim tidak ditemukan.');
            }
        } catch (Throwable $ex) {
            setProsesFlash('danger', 'Gagal menghapus anggota tim pemeriksa: ' . $ex->getMessage());
        }
    } else {
        setProsesFlash('warning', 'Parameter penghapusan anggota tim tidak valid.');
    }
    header('Location: ../admin/pemeriksaan_protokol.php?tab=sub_tim');
    exit;
}

if ($aksi === 'simpan_sk_tim') {
    if ($role !== 1) die('Akses ditolak.');
    $idKedudukan = (int)($_SESSION['kedudukan'] ?? 0);
    $idSk        = (int)($_POST['id_sk'] ?? 0);
    $tahunSk     = (int)($_POST['tahun'] ?? date('Y'));
    $nomorSk     = trim((string)($_POST['nomor_sk'] ?? ''));
    $ketuaMpd    = trim((string)($_POST['nama_ketua_mpd'] ?? ''));
    $tglRapat    = ($_POST['tanggal_rapat_persiapan'] ?? '') !== '' ? $_POST['tanggal_rapat_persiapan'] : null;
    $tglTetap    = $_POST['tanggal_ditetapkan'] ?? date('Y-m-d');
    $tglSurat    = ($_POST['tanggal_surat_pemberitahuan'] ?? '') !== '' ? $_POST['tanggal_surat_pemberitahuan'] : null;
    $tglMulai    = $_POST['tanggal_mulai'] ?? date('Y-m-d');
    $tglAkhir    = $_POST['tanggal_berakhir'] ?? date('Y-m-d');

    $stKetua = $koneksi->prepare("SELECT ttd_file FROM protokol_tim_pemeriksa WHERE id_kedudukan = :ked AND aktif = 1 AND jabatan = 'Ketua' AND nama_pemeriksa = :nama LIMIT 1");
    $stKetua->execute([':ked' => $idKedudukan, ':nama' => $ketuaMpd]);
    $dataKetua = $stKetua->fetch(PDO::FETCH_ASSOC);

    if ($idKedudukan <= 0 || $ketuaMpd === '' || !$dataKetua) {
        setProsesFlash('danger', 'Ketua MPD wajib dipilih dari daftar Ketua Tim Pemeriksa aktif.');
    } elseif (empty($dataKetua['ttd_file'])) {
        setProsesFlash('danger', "SK tidak dapat disimpan karena Ketua ({$ketuaMpd}) belum memiliki scan TTD (.PNG).");
    } else {
        if ($idSk > 0) {
            $koneksi->prepare("
                UPDATE protokol_sk_tim
                SET tahun = :tahun, nomor_sk = :nomor_sk, nama_ketua_mpd = :ketua,
                    tanggal_rapat_persiapan = :tgl_rapat, tanggal_ditetapkan = :tgl_tetap,
                    tanggal_surat_pemberitahuan = :tgl_surat, tanggal_mulai = :tgl_mulai, tanggal_berakhir = :tgl_akhir
                WHERE id_sk = :id_sk AND id_kedudukan = :id_kedudukan
            ")->execute([
                ':tahun' => $tahunSk, ':nomor_sk' => $nomorSk ?: null, ':ketua' => $ketuaMpd,
                ':tgl_rapat' => $tglRapat, ':tgl_tetap' => $tglTetap, ':tgl_surat' => $tglSurat,
                ':tgl_mulai' => $tglMulai, ':tgl_akhir' => $tglAkhir,
                ':id_sk' => $idSk, ':id_kedudukan' => $idKedudukan,
            ]);
            setProsesFlash('success', 'SK penetapan tim berhasil diperbarui.');
        } else {
            $koneksi->prepare("
                INSERT INTO protokol_sk_tim
                (id_kedudukan, tahun, nomor_sk, nama_ketua_mpd, tanggal_rapat_persiapan, tanggal_ditetapkan, tanggal_surat_pemberitahuan, tanggal_mulai, tanggal_berakhir, created_by)
                VALUES (:id_kedudukan, :tahun, :nomor_sk, :ketua, :tgl_rapat, :tgl_tetap, :tgl_surat, :tgl_mulai, :tgl_akhir, :created_by)
            ")->execute([
                ':id_kedudukan' => $idKedudukan, ':tahun' => $tahunSk, ':nomor_sk' => $nomorSk ?: null,
                ':ketua' => $ketuaMpd, ':tgl_rapat' => $tglRapat, ':tgl_tetap' => $tglTetap,
                ':tgl_surat' => $tglSurat, ':tgl_mulai' => $tglMulai, ':tgl_akhir' => $tglAkhir,
                ':created_by' => $kodeUser,
            ]);
            setProsesFlash('success', 'SK penetapan tim berhasil dibuat.');
        }
    }
    header('Location: ../admin/pemeriksaan_protokol.php?tab=sub_sk&tahun=' . $tahunSk);
    exit;
}

if ($aksi === 'hapus_sk_tim') {
    if ($role !== 1) die('Akses ditolak.');
    $idKedudukan = (int)($_SESSION['kedudukan'] ?? 0);
    $idSk        = (int)($_REQUEST['id_sk'] ?? 0);

    if ($idKedudukan > 0 && $idSk > 0) {
        $koneksi->prepare("DELETE FROM protokol_sk_tim WHERE id_sk = :id_sk AND id_kedudukan = :id_kedudukan")
            ->execute([':id_sk' => $idSk, ':id_kedudukan' => $idKedudukan]);
        setProsesFlash('success', 'SK penetapan tim berhasil dihapus.');
    }
    header('Location: ../admin/pemeriksaan_protokol.php?tab=sub_sk');
    exit;
}

if ($aksi === 'jadwalkan_pemeriksaan') {
    if ($role !== 1) die('Akses ditolak.');
    $idKedudukan = (int)($_SESSION['kedudukan'] ?? 0);
    $idNotaris   = (int)($_POST['id_notaris'] ?? 0);
    $tahunJ      = (int)($_POST['tahun'] ?? date('Y'));
    $nomorBap    = trim((string)($_POST['nomor_bap'] ?? ''));
    $namaTim     = trim((string)($_POST['nama_tim'] ?? 'Tim 1'));
    $jadwalStr   = trim((string)($_POST['jadwal_pemeriksaan'] ?? ''));
    $jadwalDb    = null;
    if ($jadwalStr !== '') {
        $jadwalDb = str_replace('T', ' ', $jadwalStr);
        if (strlen($jadwalDb) === 16) $jadwalDb .= ':00';
    }

    $targetIdPeriksa = 0;
    if ($idKedudukan > 0 && $idNotaris > 0) {
        $cek = $koneksi->prepare("SELECT id_pemeriksaan, status_pemeriksaan FROM protokol_pemeriksaan WHERE id_notaris = :nid AND tahun = :th LIMIT 1");
        $cek->execute([':nid' => $idNotaris, ':th' => $tahunJ]);
        $ex = $cek->fetch(PDO::FETCH_ASSOC);

        if ($ex) {
            $targetIdPeriksa = (int)$ex['id_pemeriksaan'];
            $statusBaru = in_array($ex['status_pemeriksaan'] ?? '', ['Belum Mengirim', '', 'Perlu Koreksi'], true)
                ? 'Dijadwalkan' : $ex['status_pemeriksaan'];
            $koneksi->prepare("
                UPDATE protokol_pemeriksaan
                SET id_kedudukan = :ked, nomor_bap = :bap, nama_tim = :tim, jadwal_pemeriksaan = :jdw, status_pemeriksaan = :st
                WHERE id_pemeriksaan = :id
            ")->execute([':ked' => $idKedudukan, ':bap' => $nomorBap ?: null, ':tim' => $namaTim, ':jdw' => $jadwalDb, ':st' => $statusBaru, ':id' => $targetIdPeriksa]);
        } else {
            $koneksi->prepare("
                INSERT INTO protokol_pemeriksaan
                (id_notaris, id_kedudukan, tahun, nomor_bap, nama_tim, jadwal_pemeriksaan, status_pemeriksaan)
                VALUES (:nid, :ked, :th, :bap, :tim, :jdw, 'Dijadwalkan')
            ")->execute([':nid' => $idNotaris, ':ked' => $idKedudukan, ':th' => $tahunJ, ':bap' => $nomorBap ?: null, ':tim' => $namaTim, ':jdw' => $jadwalDb]);
            $targetIdPeriksa = (int)$koneksi->lastInsertId();
        }
        setProsesFlash('success', 'Jadwal pemeriksaan berhasil disimpan.');
    }

    $dest = (!empty($_POST['langsung_nilai']) && $targetIdPeriksa > 0)
        ? '../admin/pemeriksaan_protokol.php?tab=sub_pemeriksaan&tahun=' . $tahunJ . '&periksa_id=' . $targetIdPeriksa
        : '../admin/pemeriksaan_protokol.php?tab=sub_pemeriksaan&tahun=' . $tahunJ;
    header('Location: ' . $dest);
    exit;
}

if ($aksi === 'simpan_penilaian_mpd') {
    if ($role !== 1) die('Akses ditolak.');
    $idKedudukan = (int)($_SESSION['kedudukan'] ?? 0);
    $idPeriksa   = (int)($_POST['id_pemeriksaan'] ?? 0);
    $tahunP      = (int)($_POST['tahun'] ?? date('Y'));
    $bobotItems  = getBobotDinamis($koneksi);

    $stP = $koneksi->prepare("SELECT * FROM protokol_pemeriksaan WHERE id_pemeriksaan = :id AND id_kedudukan = :ked LIMIT 1");
    $stP->execute([':id' => $idPeriksa, ':ked' => $idKedudukan]);
    $rowP = $stP->fetch(PDO::FETCH_ASSOC);

    if ($rowP) {
        $pilihanInput = $_POST['pilihan_item'] ?? [];
        $catatanInput = $_POST['catatan_item'] ?? [];
        $totalSkor = 0.0;
        $catatanGabungan = [];

        foreach ($bobotItems as $it) {
            $kode = $it['kode_item'];
            $maxB = (float)$it['max_bobot'];
            $auto = hitungBobotOtomatisItem($it, $rowP);
            $statusPilih = (isset($pilihanInput[$kode]) && in_array($pilihanInput[$kode], ['Ya', 'Tidak'], true))
                ? $pilihanInput[$kode]
                : (((float)$auto['skor_otomatis'] > 0) ? 'Ya' : 'Tidak');
            $val = ($statusPilih === 'Ya') ? $maxB : 0.0;
            $totalSkor += $val;
            $cat = trim((string)($catatanInput[$kode] ?? ''));
            $catatanGabungan[] = '[' . $it['nama_kegiatan'] . ' | Status: ' . $statusPilih . ' | Nilai: ' . $val . ']: ' . $cat;
        }

        $totalBulat = round($totalSkor, 2);
        $predikat   = predikatSiemon($totalBulat);
        $batasRaw   = $_POST['batas_hari_perbaikan'] ?? '';
        $batasHari  = ($batasRaw !== '') ? min(15, max(1, (int)$batasRaw)) : null;

        $koneksi->prepare("
            UPDATE protokol_pemeriksaan
            SET nomor_bap = :bap, total_nilai = :total_nilai, predikat_nilai = :predikat_nilai,
                jumlah_temuan = :jml_temuan, batas_hari_perbaikan = :batas_hari,
                sanksi_pernah_dijatuhkan = :sanksi, hasil_pemeriksaan_umum = :hasil_umum,
                hal_perlu_perbaikan = :hal_perbaikan, saran_pemeriksa = :saran,
                catatan_uji_petik = :catatan_uji_petik, status_pemeriksaan = 'Sudah Diperiksa',
                diperiksa_oleh = :diperiksa_oleh, tanggal_diperiksa = NOW()
            WHERE id_pemeriksaan = :id AND id_kedudukan = :ked
        ")->execute([
            ':bap'               => trim((string)($_POST['nomor_bap'] ?? ($rowP['nomor_bap'] ?? ''))) ?: null,
            ':total_nilai'       => $totalBulat,
            ':predikat_nilai'    => $predikat,
            ':jml_temuan'        => max(0, (int)($_POST['jumlah_temuan'] ?? 0)),
            ':batas_hari'        => $batasHari,
            ':sanksi'            => trim((string)($_POST['sanksi_pernah_dijatuhkan'] ?? '')) ?: null,
            ':hasil_umum'        => trim((string)($_POST['hasil_pemeriksaan_umum'] ?? '')),
            ':hal_perbaikan'     => trim((string)($_POST['hal_perlu_perbaikan'] ?? '')) ?: null,
            ':saran'             => trim((string)($_POST['saran_pemeriksa'] ?? '')) ?: null,
            ':catatan_uji_petik' => implode("\n", $catatanGabungan),
            ':diperiksa_oleh'    => $kodeUser ?: null,
            ':id'                => $idPeriksa,
            ':ked'               => $idKedudukan,
        ]);
        setProsesFlash('success', 'Hasil penilaian protokol berhasil disimpan.');
    }
    header('Location: ../admin/pemeriksaan_protokol.php?tab=sub_pemeriksaan&tahun=' . $tahunP);
    exit;
}

if ($aksi === 'koreksi_mpd') {
    if ($role !== 1) die('Akses ditolak.');
    $idKedudukan = (int)($_SESSION['kedudukan'] ?? 0);
    $idPeriksa   = (int)($_POST['id_pemeriksaan'] ?? 0);
    $catatanKor  = trim((string)($_POST['catatan_koreksi'] ?? ''));

    if ($idPeriksa > 0 && $catatanKor !== '') {
        $koneksi->prepare("
            UPDATE protokol_pemeriksaan
            SET catatan_koreksi = :cat, status_pemeriksaan = 'Perlu Koreksi'
            WHERE id_pemeriksaan = :id AND id_kedudukan = :ked
        ")->execute([':cat' => $catatanKor, ':id' => $idPeriksa, ':ked' => $idKedudukan]);
        setProsesFlash('success', 'Catatan koreksi berhasil dikirim.');
    }
    header('Location: ../admin/pemeriksaan_protokol.php?tab=sub_pemeriksaan');
    exit;
}

// -------------------------------------------------------------------------
// CETAK DOKUMEN (SK, JADWAL, BAP LAMPIRAN II - WILAYAH SULAWESI SELATAN)
// -------------------------------------------------------------------------
if ($aksi === 'cetak_sk') {
    $idSk = (int)($_GET['id_sk'] ?? 0);
    $st = $koneksi->prepare("
        SELECT s.*, k.nama_kedudukan
        FROM protokol_sk_tim s
        INNER JOIN kedudukan k ON k.id_kedudukan = s.id_kedudukan
        WHERE s.id_sk = :id
        LIMIT 1
    ");
    $st->execute([':id' => $idSk]);
    $sk = $st->fetch(PDO::FETCH_ASSOC);
    if (!$sk) die('SK tidak ditemukan.');

    $idKedSk    = (int)$sk['id_kedudukan'];
    $namaWilRaw = trim((string)$sk['nama_kedudukan']);
    $wilUpper   = strtoupper($namaWilRaw);
    $wilTitle   = ucwords(strtolower($namaWilRaw));
    $wilSingkat = preg_replace('/^(Kabupaten|Kota)\s+/i', '', $wilTitle) ?: $wilTitle;

    $tglTetapStr = formatTanggalIndo($sk['tanggal_ditetapkan'] ?? null);

    $stAng = $koneksi->prepare("SELECT * FROM protokol_tim_pemeriksa WHERE id_kedudukan = :ked AND aktif = 1 ORDER BY nama_tim ASC, nama_pemeriksa ASC");
    $stAng->execute([':ked' => $idKedSk]);
    $angList = $stAng->fetchAll(PDO::FETCH_ASSOC);

    $timGroups    = [];
    $ttdKetuaFile = '';
    $ketuaTarget  = trim((string)$sk['nama_ketua_mpd']);

    foreach ($angList as $a) {
        $timGroups[trim((string)($a['nama_tim'] ?: 'Tim 1'))][] = $a;
        if ($ttdKetuaFile === '' && !empty($a['ttd_file']) && strcasecmp(trim((string)$a['nama_pemeriksa']), $ketuaTarget) === 0) {
            $ttdKetuaFile = (string)$a['ttd_file'];
        }
    }
    if ($ttdKetuaFile === '') {
        foreach ($angList as $a) {
            if (!empty($a['ttd_file']) && stripos((string)$a['nama_pemeriksa'], $ketuaTarget) !== false) {
                $ttdKetuaFile = (string)$a['ttd_file'];
                break;
            }
        }
    }

    $jabPriority = ['Ketua' => 1, 'Anggota' => 2, 'Sekretaris' => 3];
    foreach ($timGroups as &$members) {
        usort($members, static fn($x, $y) => (($jabPriority[$x['jabatan']] ?? 9) <=> ($jabPriority[$y['jabatan']] ?? 9)) ?: strcasecmp((string)$x['nama_pemeriksa'], (string)$y['nama_pemeriksa']));
    }
    unset($members);
    uksort($timGroups, static function ($a, $b) {
        $na = (int)preg_replace('/\D+/', '', $a);
        $nb = (int)preg_replace('/\D+/', '', $b);
        return ($na && $nb) ? ($na <=> $nb) : strcasecmp($a, $b);
    });

    $diktumKata   = ['Kedua', 'Ketiga', 'Keempat', 'Kelima', 'Keenam', 'Ketujuh'];
    $hurufMajelis = ['A', 'B', 'C', 'D', 'E', 'F'];
    $logoSrc = '';
    foreach (['../assets/img/logo_pengayoman.png', '../assets/img/logo-Kemenkumham.png', '../assets/img/logo.png', '../img/logo.png'] as $candLogo) {
        if (is_file(__DIR__ . '/' . $candLogo)) { $logoSrc = $candLogo; break; }
    }
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <title>Penetapan Majelis Pemeriksa - <?=eDoc($sk['nomor_sk'] ?? '')?></title>
        <style>
            @page { size: A4 portrait; margin: 18mm 20mm; }
            * { box-sizing: border-box; }
            body { font-family: "Times New Roman", Times, Georgia, serif; font-size: 11.5pt; line-height: 1.38; color: #000; background: #e9ecef; margin: 0; padding: 20px 0; }
            .noprint { max-width: 210mm; margin: 0 auto 12px; text-align: right; }
            .btn-print { background: #0B2447; color: #fff; border: none; padding: 8px 16px; font-family: Arial, sans-serif; font-size: 13px; font-weight: bold; border-radius: 4px; cursor: pointer; }
            .sheet { width: 210mm; min-height: 297mm; margin: 0 auto; background: #fff; padding: 16mm 18mm; box-shadow: 0 2px 10px rgba(0,0,0,.12); }
            .kop-table { width: 100%; border-collapse: collapse; border-bottom: 3px double #000; margin-bottom: 14px; }
            .kop-logo { width: 74px; text-align: center; vertical-align: middle; padding-bottom: 6px; }
            .kop-logo img { width: 64px; height: auto; }
            .kop-text { text-align: center; vertical-align: middle; padding-bottom: 6px; }
            .kop-l1, .kop-l2, .kop-l3 { font-size: 13pt; font-weight: bold; }
            .kop-addr { font-size: 10pt; margin-top: 2px; }
            .judul-sk { text-align: center; font-weight: bold; font-size: 11.5pt; line-height: 1.35; margin-bottom: 14px; }
            .tbl-konsideran, .tbl-diktum { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
            .tbl-konsideran td, .tbl-diktum td { vertical-align: top; padding: 2px 0; text-align: justify; }
            .col-label { width: 125px; } .col-sep { width: 16px; text-align: center; } .col-huruf { width: 22px; }
            .menetapkan-hdr { text-align: center; font-weight: bold; letter-spacing: 3px; margin: 10px 0; }
            .list-susunan { margin: 2px 0 4px; padding-left: 20px; }
            .ttd-wrap { width: 100%; margin-top: 18px; display: flex; justify-content: flex-end; page-break-inside: avoid; }
            .ttd-box { width: 310px; }
            .ttd-meta { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
            .ttd-jabatan, .ttd-nama { text-align: center; font-weight: bold; }
            .ttd-nama { text-decoration: underline; }
            .ttd-img-area { height: 76px; display: flex; align-items: center; justify-content: center; margin: 4px 0; }
            .ttd-img-area img { max-height: 72px; max-width: 220px; object-fit: contain; }
            .tembusan-wrap { margin-top: 16px; font-size: 11pt; page-break-inside: avoid; }
            .tembusan-wrap ol { margin: 3px 0 0; padding-left: 20px; }
            @media print { body { background: #fff; padding: 0; } .noprint { display: none !important; } .sheet { width: 100%; min-height: auto; margin: 0; padding: 0; box-shadow: none; } }
        </style>
    </head>
    <body>
    <div class="noprint"><button type="button" class="btn-print" onclick="window.print()">Cetak / Simpan PDF</button></div>
    <div class="sheet">
        <table class="kop-table"><tr>
            <?php if ($logoSrc !== ''): ?><td class="kop-logo"><img src="<?=eDoc($logoSrc)?>" alt="Logo"></td><?php endif; ?>
            <td class="kop-text">
                <div class="kop-l1">MAJELIS PENGAWAS NOTARIS REPUBLIK INDONESIA</div>
                <div class="kop-l2">MAJELIS PENGAWAS DAERAH NOTARIS <?=eDoc($wilUpper)?></div>
                <div class="kop-addr">Kantor Wilayah Kementerian Hukum Sulawesi Selatan</div>
            </td>
        </tr></table>
        <div class="judul-sk">
            PENETAPAN KETUA MAJELIS PENGAWAS DAERAH NOTARIS <?=eDoc($wilUpper)?><br>
            NOMOR : <?=eDoc($sk['nomor_sk'] ?? '-')?><br>
            TENTANG PEMBENTUKAN MAJELIS PEMERIKSA PROTOKOL NOTARIS <?=eDoc($wilUpper)?>
        </div>
        <table class="tbl-konsideran">
            <tr><td class="col-label">Menimbang</td><td class="col-sep">:</td><td class="col-huruf">a.</td><td>bahwa dalam rangka pembinaan dan pengawasan pelaksanaan jabatan Notaris serta pemeriksaan berkala Protokol Notaris di <?=eDoc($wilTitle)?> perlu dibentuk Majelis Pemeriksa Protokol Notaris;</td></tr>
            <tr><td></td><td></td><td class="col-huruf">b.</td><td>bahwa berdasarkan Pasal 70 huruf b Undang-Undang Nomor 30 Tahun 2004 tentang Jabatan Notaris sebagaimana telah diubah dengan Undang-Undang Nomor 2 Tahun 2014, MPD berwenang melakukan pemeriksaan Protokol Notaris secara berkala 1 (satu) kali dalam 1 (satu) tahun;</td></tr>
            <tr><td></td><td></td><td class="col-huruf">c.</td><td>bahwa berdasarkan Permenkumham Nomor 15 Tahun 2020 dan Permenkumham Nomor 16 Tahun 2021 serta Panduan Pengawasan Notaris Wilayah Sulawesi Selatan, Ketua MPD menunjuk Majelis Pemeriksa Protokol Notaris.</td></tr>
        </table>
        <div class="menetapkan-hdr">M E N E T A P K A N</div>
        <table class="tbl-diktum">
            <tr><td class="col-label">Kesatu</td><td class="col-sep">:</td><td>Membentuk Majelis Pemeriksa Protokol Notaris yang terdiri dari 3 (tiga) orang (1 Ketua, 2 Anggota) dibantu Sekretaris di <?=eDoc($wilTitle)?>;</td></tr>
            <?php $idxTim = 0; foreach ($timGroups as $namaTim => $anggotaTim):
                $labelDiktum = $diktumKata[$idxTim] ?? ('Ke-' . ($idxTim + 2));
                $kodeMajelis = $hurufMajelis[$idxTim] ?? (string)($idxTim + 1);
                $totalAnggota = count($anggotaTim);
            ?>
                <tr>
                    <td class="col-label"><?=eDoc($labelDiktum)?></td>
                    <td class="col-sep">:</td>
                    <td>
                        Menetapkan Majelis Pemeriksa <?=eDoc($kodeMajelis)?> (<?=eDoc($namaTim)?>) dengan susunan sebagai berikut :
                        <ol class="list-susunan">
                            <?php foreach ($anggotaTim as $iAng => $ang):
                                $peranText = match (strtolower(trim((string)$ang['jabatan']))) {
                                    'ketua' => 'sebagai Ketua Majelis Pemeriksa',
                                    'sekretaris' => 'sebagai Sekretaris',
                                    default => 'sebagai Anggota',
                                };
                            ?>
                                <li><?=eDoc($ang['nama_pemeriksa'])?> <?=$peranText?><?=($iAng === $totalAnggota - 1) ? '.' : ';'?></li>
                            <?php endforeach; ?>
                        </ol>
                    </td>
                </tr>
            <?php $idxTim++; endforeach; ?>
        </table>
        <div class="ttd-wrap"><div class="ttd-box">
            <table class="ttd-meta">
                <tr><td style="width:110px;">Ditetapkan di</td><td style="width:12px;">:</td><td><?=eDoc($wilSingkat)?></td></tr>
                <tr><td>Pada Tanggal</td><td>:</td><td><?=eDoc($tglTetapStr)?></td></tr>
            </table>
            <div class="ttd-jabatan">MAJELIS PENGAWAS DAERAH NOTARIS<br><?=eDoc($wilUpper)?><br>KETUA</div>
            <div class="ttd-img-area"><?php if ($ttdKetuaFile !== ''): ?><img src="../<?=eDoc($ttdKetuaFile)?>" alt="TTD <?=eDoc($ketuaTarget)?>"><?php endif; ?></div>
            <div class="ttd-nama"><?=eDoc($ketuaTarget)?></div>
        </div></div>
        <div class="tembusan-wrap">
            <div>Tembusan :</div>
            <ol>
                <li>Ketua Majelis Pengawas Pusat Notaris;</li>
                <li>Ketua Majelis Pengawas Wilayah Notaris Provinsi Sulawesi Selatan (sebagai laporan);</li>
                <li>Ketua, Anggota dan Sekretaris Majelis Pemeriksa yang bersangkutan.</li>
            </ol>
        </div>
    </div>
    </body></html>
    <?php
    exit;
}

if ($aksi === 'cetak_jadwal') {
    $idKed = (int)($_GET['id_kedudukan'] ?? ($_SESSION['kedudukan'] ?? 0));
    $th    = (int)($_GET['tahun'] ?? date('Y'));
    $stWil = $koneksi->prepare("SELECT nama_kedudukan FROM kedudukan WHERE id_kedudukan = :id LIMIT 1");
    $stWil->execute([':id' => $idKed]);
    $wilName = $stWil->fetchColumn() ?: ('Kedudukan #' . $idKed);

    $stJ = $koneksi->prepare("
        SELECT p.nama_tim, p.jadwal_pemeriksaan, p.nomor_bap, p.status_pemeriksaan, n.nama AS nama_notaris
        FROM protokol_pemeriksaan p INNER JOIN notaris n ON n.id_notaris = p.id_notaris
        WHERE p.id_kedudukan = :ked AND p.tahun = :th AND p.jadwal_pemeriksaan IS NOT NULL
        ORDER BY p.jadwal_pemeriksaan ASC
    ");
    $stJ->execute([':ked' => $idKed, ':th' => $th]);
    $rowsJ = $stJ->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <!doctype html><html lang="id"><head><meta charset="utf-8"><title>Jadwal Pemeriksaan Berkala</title>
    <style>body{font-family:Georgia,serif;max-width:820px;margin:24px auto;}table{width:100%;border-collapse:collapse;}th,td{border:1px solid #666;padding:6px 8px;text-align:left;}h2{text-align:center;}@media print{.noprint{display:none;}}</style></head><body>
    <div class="noprint" style="text-align:right;margin-bottom:12px;"><button onclick="window.print()">Cetak / Simpan PDF</button></div>
    <h2>JADWAL PEMERIKSAAN BERKALA PROTOKOL NOTARIS</h2>
    <p style="text-align:center;"><?=eDoc($wilName)?> · Wilayah Sulawesi Selatan · Tahun <?=$th?></p>
    <table><thead><tr><th>No</th><th>Tim</th><th>Jadwal</th><th>Notaris</th><th>No. BAP</th></tr></thead><tbody>
    <?php if (empty($rowsJ)): ?><tr><td colspan="5">Belum ada jadwal pemeriksaan.</td></tr>
    <?php else: foreach ($rowsJ as $i => $rj): ?>
        <tr><td><?=$i+1?></td><td><?=eDoc($rj['nama_tim'] ?? '-')?></td><td><?=eDoc($rj['jadwal_pemeriksaan'])?></td><td><?=eDoc($rj['nama_notaris'])?></td><td><?=eDoc($rj['nomor_bap'] ?? '-')?></td></tr>
    <?php endforeach; endif; ?>
    </tbody></table></body></html>
    <?php
    exit;
}

if ($aksi === 'cetak_bap') {
    $idPeriksa = (int)($_GET['id_pemeriksaan'] ?? 0);
    $st = $koneksi->prepare("
        SELECT p.*, n.nama AS nama_notaris, n.alamat AS alamat_notaris, n.sk AS sk_notaris, k.nama_kedudukan
        FROM protokol_pemeriksaan p
        INNER JOIN notaris n ON n.id_notaris = p.id_notaris
        INNER JOIN kedudukan k ON k.id_kedudukan = p.id_kedudukan
        WHERE p.id_pemeriksaan = :id
        LIMIT 1
    ");
    $st->execute([':id' => $idPeriksa]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) die('Data pemeriksaan tidak ditemukan.');

    $idKed      = (int)$p['id_kedudukan'];
    $tahunBap   = (int)($p['tahun'] ?? date('Y'));
    $wilUpper   = strtoupper(trim((string)$p['nama_kedudukan']));
    $wilTitle   = ucwords(strtolower(trim((string)$p['nama_kedudukan'])));
    $wilSingkat = preg_replace('/^(Kabupaten|Kota)\s+/i', '', $wilTitle) ?: $wilTitle;

    $stSk = $koneksi->prepare("SELECT * FROM protokol_sk_tim WHERE id_kedudukan = :ked AND tahun = :th ORDER BY id_sk DESC LIMIT 1");
    $stSk->execute([':ked' => $idKed, ':th' => $tahunBap]);
    $skRow = $stSk->fetch(PDO::FETCH_ASSOC);
    $noSkRef = (string)($skRow['nomor_sk'] ?? '-');

    $hariIndo = ['Sunday'=>'Minggu','Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu'];
    $bulanIndo = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
    $tsBap = strtotime((string)($p['jadwal_pemeriksaan'] ?: ($p['tanggal_diperiksa'] ?: date('Y-m-d H:i:s')))) ?: time();
    $hariBap = $hariIndo[date('l', $tsBap)] ?? date('l', $tsBap);
    $tglAngkaBap = date('d', $tsBap);
    $bulanNamaBap = $bulanIndo[(int)date('n', $tsBap)] ?? '';
    $tahunAngkaBap = date('Y', $tsBap);
    $tglSkRef = formatTanggalIndo($skRow['tanggal_ditetapkan'] ?? null);

    $catPerItem = [];
    if (!empty($p['catatan_uji_petik'])) {
        foreach (preg_split('/\r\n|\r|\n/', (string)$p['catatan_uji_petik']) as $line) {
            if (preg_match('/^\[(.+?)\s*\|[^\]]+\]:\s*(.*)$/i', trim($line), $mCat)) {
                $catPerItem[mb_strtolower(trim($mCat[1]), 'UTF-8')] = trim($mCat[2]);
            }
        }
    }
    $findCat = static function (array $keywords, string $fallback = '') use ($catPerItem): string {
        foreach ($keywords as $kw) {
            $kwLow = mb_strtolower($kw, 'UTF-8');
            foreach ($catPerItem as $judul => $isi) {
                if ($isi !== '' && mb_strpos($judul, $kwLow, 0, 'UTF-8') !== false) return $isi;
            }
        }
        return $fallback;
    };

    $stTim = $koneksi->prepare("SELECT * FROM protokol_tim_pemeriksa WHERE id_kedudukan = :ked AND aktif = 1 AND nama_tim = :tim ORDER BY nama_pemeriksa ASC");
    $stTim->execute([':ked' => $idKed, ':tim' => trim((string)($p['nama_tim'] ?: 'Tim 1'))]);
    $ketuaTim = $sekretarisTim = null;
    $anggotaList = [];
    foreach ($stTim->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $jl = strtolower(trim((string)$m['jabatan']));
        if ($jl === 'ketua' && $ketuaTim === null) $ketuaTim = $m;
        elseif ($jl === 'sekretaris' && $sekretarisTim === null) $sekretarisTim = $m;
        else $anggotaList[] = $m;
    }

    $optMark = static fn(?string $actual, string $candidate): string =>
        ($actual !== null && trim((string)$actual) !== '' && strcasecmp(trim((string)$actual), $candidate) === 0)
            ? '<strong class="opt-sel">' . eDoc($candidate) . '</strong>'
            : eDoc($candidate);

    $valOrDots = static fn($v, string $dots = '............................................'): string =>
        trim((string)$v) !== '' ? '<span class="val-fill">' . eDoc(trim((string)$v)) . '</span>' : $dots;

    $noBapDisplay = trim((string)($p['nomor_bap'] ?? ''));
    $noBapHeader  = $noBapDisplay !== '' ? $noBapDisplay : '......./BAP-PN/MPDN ' . $wilUpper . '/' . strtoupper(substr($bulanNamaBap, 0, 3)) . '/' . $tahunAngkaBap;
    $skNotarisVal = trim((string)($p['no_tgl_sk_pengangkatan'] ?: ($p['sk_notaris'] ?? '')));
    $kondisiMapped = match (strtolower(trim((string)($p['kondisi_penjilidan'] ?? '')))) {
        'baik' => 'Baik', 'cukup' => 'Cukup', 'kurang' => 'Kurang', default => (string)($p['kondisi_penjilidan'] ?? '')
    };

    $bapItems = [
        ['1. Kantor Notaris (Alamat dan Kondisi Fisik Kantor)', [
            ['a.', 'Alamat (jelas/tidak jelas) : ' . $valOrDots($p['alamat_notaris'] ?? '', '......................................................')],
            ['b.', 'Kondisi Fisik (permanen/semi permanen) : ' . $valOrDots($p['ruang_kerja_notaris'] ?? '', '......................................')],
        ], $optMark($kondisiMapped, 'Baik') . ' <span class="opt-gap">' . $optMark($kondisiMapped, 'Cukup') . '</span> <span class="opt-gap">' . $optMark($kondisiMapped, 'Kurang') . '</span>', $findCat(['kantor', 'alamat', 'fisik'], (string)($p['catatan_kantor'] ?? ''))],
        ['2. Surat Pengangkatan Sebagai Notaris :', [], $optMark($p['status_sk_pengangkatan'] ?? '', 'Ada') . ' <span class="opt-gap">' . $optMark($p['status_sk_pengangkatan'] ?? '', 'Tidak Ada') . '</span>', $findCat(['pengangkatan', 'sk'], (string)($p['no_tgl_sk_pengangkatan'] ?? ''))],
        ['3. Berita Acara Sumpah Jabatan Notaris', [], $optMark($p['status_ba_sumpah'] ?? '', 'Ada') . ' <span class="opt-gap">' . $optMark($p['status_ba_sumpah'] ?? '', 'Tidak Ada') . '</span>', $findCat(['sumpah', 'ba'], (string)($p['no_tgl_ba_sumpah'] ?? ''))],
        ['4. Surat Keterangan Cuti Notaris :', [], $optMark($p['status_sk_cuti'] ?? '', 'Ada') . ' <span class="opt-gap">' . $optMark($p['status_sk_cuti'] ?? '', 'Tidak Ada') . '</span>', $findCat(['keterangan cuti', 'sk cuti'], (string)($p['no_tgl_sk_cuti'] ?? ''))],
        ['5. Sertifikat Cuti Notaris :', [], $optMark($p['status_sertifikat_cuti'] ?? '', 'Ada') . ' <span class="opt-gap">' . $optMark($p['status_sertifikat_cuti'] ?? '', 'Tidak Ada') . '</span>', $findCat(['sertifikat cuti'], (string)($p['no_tgl_sertifikat_cuti'] ?? ''))],
    ];
    $bapProtSub = [
        ['a.', 'Minuta Akta : ' . $optMark($p['status_keadaan_arsip'] ?? '', 'Ada') . '    ' . $optMark($p['status_keadaan_arsip'] ?? '', 'Tidak Ada'), ['minuta', 'akta']],
        ['b.', 'Buku Daftar Akta atau Repertorium : ' . $optMark($p['status_repertorium'] ?? '', 'Ada') . '    ' . $optMark($p['status_repertorium'] ?? '', 'Tidak Ada'), ['repertorium', 'daftar akta']],
        ['c.', 'Buku Daftar Surat Di Bawah Tangan yang Disahkan (Legalisasi) : ' . $optMark($p['status_surat_bawah_tangan_sah'] ?? '', 'Ada') . '    ' . $optMark($p['status_surat_bawah_tangan_sah'] ?? '', 'Tidak Ada'), ['disahkan']],
        ['d.', 'Buku Daftar Surat Di Bawah Tangan yang Dibukukan (Waarmerking) : ' . $optMark($p['status_surat_bawah_tangan_buku'] ?? '', 'Ada') . '    ' . $optMark($p['status_surat_bawah_tangan_buku'] ?? '', 'Tidak Ada'), ['dibukukan']],
        ['e.', 'Buku Nama Penghadap atau Klapper : ' . $optMark($p['status_buku_klapper'] ?? '', 'Ada') . '    ' . $optMark($p['status_buku_klapper'] ?? '', 'Tidak Ada'), ['klapper', 'penghadap']],
        ['f.', 'Buku Daftar Protes : ' . $optMark($p['status_buku_protes'] ?? '', 'Ada') . '    ' . $optMark($p['status_buku_protes'] ?? '', 'Tidak Ada'), ['protes']],
        ['g.', 'Buku Daftar Wasiat dan Bukti Pengirimannya : ' . $optMark($p['status_buku_wasiat'] ?? '', 'Ada') . '    ' . $optMark($p['status_buku_wasiat'] ?? '', 'Tidak Ada'), ['wasiat']],
    ];
    $bapBukuLain = [
        ['h.1.', 'Buku Copy Collatione', $p['buku_daftar_copy_colationee'] ?? '', ['collatione']],
        ['h.2.', 'Buku Daftar PT', $p['buku_daftar_pt'] ?? '', ['pt']],
        ['h.3.', 'Buku Daftar Yayasan', $p['buku_daftar_yayasan'] ?? '', ['yayasan']],
        ['h.4.', 'Buku Daftar CV', $p['buku_daftar_cv'] ?? '', ['cv']],
    ];
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <title>Lampiran II - Berita Acara Pemeriksaan Protokol Notaris</title>
        <style>
            @page { size: A4 portrait; margin: 16mm 18mm; }
            * { box-sizing: border-box; }
            body { font-family: "Times New Roman", Times, Georgia, serif; font-size: 11pt; line-height: 1.4; color: #000; background: #e9ecef; margin: 0; padding: 20px 0; }
            .noprint { max-width: 210mm; margin: 0 auto 12px; text-align: right; }
            .btn-print { background: #0B2447; color: #fff; border: none; padding: 8px 16px; font-family: Arial, sans-serif; font-size: 13px; font-weight: bold; border-radius: 4px; cursor: pointer; }
            .sheet { width: 210mm; min-height: 297mm; margin: 0 auto; background: #fff; padding: 14mm 17mm; box-shadow: 0 2px 10px rgba(0,0,0,.12); }
            .lampiran-hdr { font-weight: bold; font-size: 10.5pt; margin-bottom: 6px; }
            .kop-box { text-align: center; border-bottom: 2.5px solid #000; padding-bottom: 8px; margin-bottom: 12px; line-height: 1.3; }
            .kop-instansi { font-weight: bold; font-size: 12pt; } .kop-sub { font-weight: bold; font-size: 11.5pt; } .kop-detail { font-size: 10pt; margin-top: 2px; }
            .bap-title { text-align: center; font-weight: bold; font-size: 11.5pt; line-height: 1.35; margin-bottom: 12px; }
            .identitas-tbl, .sub-tbl { width: 100%; border-collapse: collapse; margin: 4px 0; }
            .identitas-tbl td, .sub-tbl td { vertical-align: top; padding: 1.5px 0; text-align: justify; }
            .identitas-lbl { width: 175px; } .identitas-sep { width: 14px; text-align: center; } .sub-key { width: 24px; } .dash-key { width: 34px; }
            .item-block { margin-bottom: 8px; page-break-inside: avoid; }
            .item-main { font-weight: bold; text-align: justify; }
            .opt-row { margin: 3px 0 3px 24px; } .opt-gap { margin-left: 22px; }
            .opt-sel { text-decoration: underline; background: #eef4ff; padding: 0 3px; }
            .ket-line { margin-top: 2px; text-align: justify; }
            .val-fill { font-weight: bold; border-bottom: 1px dotted #444; padding: 0 3px; }
            .ttd-wrap { margin-top: 18px; page-break-inside: avoid; }
            .ttd-kop { text-align: center; font-weight: bold; line-height: 1.35; margin-bottom: 14px; }
            .ttd-grid-2 { display: flex; justify-content: space-between; gap: 24px; margin-bottom: 14px; }
            .ttd-col { flex: 1; text-align: center; } .ttd-jab { font-weight: bold; margin-bottom: 4px; } .ttd-space { height: 58px; }
            .ttd-col img { max-height: 56px; max-width: 180px; object-fit: contain; display: block; margin: 2px auto; }
            .ttd-nama { font-weight: bold; text-decoration: underline; }
            .ttd-notaris-wrap { width: 50%; margin: 10px auto 0; text-align: center; }
            @media print { body { background: #fff; padding: 0; } .noprint { display: none !important; } .sheet { width: 100%; min-height: auto; margin: 0; padding: 0; box-shadow: none; } }
        </style>
    </head>
    <body>
    <div class="noprint"><button type="button" class="btn-print" onclick="window.print()">Cetak / Simpan PDF</button></div>
    <div class="sheet">
        <div class="lampiran-hdr">LAMPIRAN II</div>
        <div class="kop-box">
            <div class="kop-instansi">MAJELIS PENGAWAS DAERAH NOTARIS <?=eDoc($wilUpper)?></div>
            <div class="kop-sub">KEMENTERIAN HUKUM REPUBLIK INDONESIA</div>
            <div class="kop-sub">KANTOR WILAYAH SULAWESI SELATAN</div>
            <div class="kop-detail">Wilayah Kerja Majelis Pengawas Daerah Notaris <?=eDoc($wilTitle)?></div>
        </div>
        <div class="bap-title">BERITA ACARA PEMERIKSAAN PROTOKOL NOTARIS<br>Nomor: <?=eDoc($noBapHeader)?></div>
        <p style="text-align:justify;">
            Pada hari ini <span class="val-fill"><?=eDoc($hariBap)?></span> tanggal <span class="val-fill"><?=eDoc($tglAngkaBap)?></span>
            bulan <span class="val-fill"><?=eDoc($bulanNamaBap)?></span> tahun <span class="val-fill"><?=eDoc($tahunAngkaBap)?></span>, kami Tim Pemeriksa
            Majelis Pengawas Daerah Notaris <?=eDoc($wilTitle)?> (Wilayah Sulawesi Selatan), berdasarkan Penetapan
            Ketua Majelis Pengawas Daerah Notaris <?=eDoc($wilTitle)?> Nomor : <span class="val-fill"><?=eDoc($noSkRef)?></span>
            tanggal <span class="val-fill"><?=eDoc($tglSkRef)?></span> telah melakukan pemeriksaan terhadap :
        </p>
        <table class="identitas-tbl">
            <tr><td class="identitas-lbl">Notaris</td><td class="identitas-sep">:</td><td><span class="val-fill"><?=eDoc($p['nama_notaris'])?></span></td></tr>
            <tr><td class="identitas-lbl">Alamat Kantor</td><td class="identitas-sep">:</td><td><?=$valOrDots($p['alamat_notaris'] ?? '')?></td></tr>
            <tr><td class="identitas-lbl">SK. Pengangkatan Notaris</td><td class="identitas-sep">:</td><td><?=$valOrDots($skNotarisVal)?></td></tr>
        </table>
        <p style="text-align:justify;">Dari hasil pemeriksaan Notaris yang bersangkutan, diperoleh uraian pemeriksaan sebagai berikut :</p>

        <?php foreach ($bapItems as [$title, $subs, $optsHtml, $ketVal]): ?>
            <div class="item-block">
                <div class="item-main"><?=eDoc($title)?></div>
                <?php if ($subs): ?><table class="sub-tbl"><?php foreach ($subs as [$k, $txt]): ?><tr><td class="sub-key"><?=eDoc($k)?></td><td><?=$txt?></td></tr><?php endforeach; ?></table><?php endif; ?>
                <?php if ($optsHtml !== ''): ?><div class="opt-row"><?=$optsHtml?></div><?php endif; ?>
                <div class="ket-line">Keterangan/Catatan : <?=$valOrDots($ketVal, '...................................................................')?></div>
            </div>
        <?php endforeach; ?>

        <div class="item-block">
            <div class="item-main">6. Protokol Notaris yang terdiri dari :</div>
            <table class="sub-tbl">
                <?php foreach ($bapProtSub as [$k, $labelHtml, $kw]): ?>
                    <tr><td class="sub-key"><?=eDoc($k)?></td><td><?=$labelHtml?><br>Keterangan/Catatan : <?=$valOrDots($findCat($kw), '...................................................................')?></td></tr>
                <?php endforeach; ?>
                <tr><td class="sub-key">h.</td><td>Buku Daftar lain yang harus disimpan berdasarkan peraturan perundang-undangan, antara lain :
                    <table class="sub-tbl">
                        <?php foreach ($bapBukuLain as [$kd, $nm, $valB, $kwB]): ?>
                            <tr><td class="dash-key"><?=eDoc($kd)?></td><td><?=eDoc($nm)?> : <?=$optMark($valB, 'Ada')?>    <?=$optMark($valB, 'Tidak Ada')?><br>Keterangan/Catatan : <?=$valOrDots($findCat($kwB), '...................................................................')?></td></tr>
                        <?php endforeach; ?>
                    </table>
                </td></tr>
            </table>
        </div>

        <div class="item-block"><div class="item-main">7. Keadaan Arsip :</div><div class="opt-row"><?=$optMark($p['status_keadaan_arsip'] ?? '', 'Ada')?> <span class="opt-gap"><?=$optMark($p['status_keadaan_arsip'] ?? '', 'Tidak Ada')?></span></div><div class="ket-line">Keterangan/Catatan : <?=$valOrDots($findCat(['arsip']), '...................................................................')?></div></div>
        <div class="item-block"><div class="item-main">8. Keadaan Penyimpanan Akta (Penjilidan maks. 50 Akta/Buku & Keamanannya) :</div><div class="opt-row"><?=$optMark($kondisiMapped, 'Baik')?> <span class="opt-gap"><?=$optMark($kondisiMapped, 'Cukup')?></span> <span class="opt-gap"><?=$optMark($kondisiMapped, 'Kurang')?></span></div><div class="ket-line">Keterangan/Catatan : <?=$valOrDots($findCat(['penjilidan', 'penyimpanan', 'keamanan']), '...................................................................')?></div></div>
        <div class="item-block"><div class="item-main">9. Laporan Bulanan (Akta, Wasiat, Fidusia, Legalisasi & Waarmerking) :</div><div class="opt-row"><?=$optMark($p['status_laporan_bulanan'] ?? '', 'Ada')?> <span class="opt-gap"><?=$optMark($p['status_laporan_bulanan'] ?? '', 'Tidak Ada')?></span></div><div class="ket-line">Keterangan/Catatan : <?=$valOrDots($findCat(['laporan bulanan'], (string)($p['keterangan_laporan_bulanan'] ?? '')), '...................................................................')?></div></div>
        <div class="item-block"><div class="item-main">10. Uji Petik Terhadap Akta (Pasal 38, 42, 44, 48 & Warkah)</div><div class="ket-line">Keterangan/Catatan : <?=$valOrDots($findCat(['uji petik'], (string)($p['uji_sifat_akta'] ?? '')), '...................................................................')?></div></div>
        <div class="item-block"><div class="item-main">11. Penyerahan Protokol :</div><div class="opt-row"><?=$optMark($p['memegang_protokol_lain'] ?? '', 'Ada')?> <span class="opt-gap"><?=$optMark($p['memegang_protokol_lain'] ?? '', 'Tidak Ada')?></span></div><div class="ket-line">Keterangan/Catatan : <?=$valOrDots($findCat(['protokol'], (string)($p['keterangan_protokol_25'] ?? '')), '...................................................................')?></div></div>

        <div class="item-block"><div class="item-main">12. Jumlah Pegawai terdiri atas</div><table class="sub-tbl">
            <tr><td class="dash-key">-</td><td>Sarjana : <span class="val-fill"><?=(int)($p['jml_pegawai_sarjana'] ?? 0)?></span> orang</td></tr>
            <tr><td class="dash-key">-</td><td>SLTA : <span class="val-fill"><?=(int)($p['jml_pegawai_slta'] ?? 0)?></span> orang</td></tr>
        </table></div>

        <div class="item-block"><div class="item-main">13. Keadaan dan sarana kantor, antara lain:</div><table class="sub-tbl">
            <tr><td class="sub-key">a.</td><td>Ruang kantor terdiri dari :
                <table class="sub-tbl">
                    <tr><td class="dash-key">-</td><td>Ruang Kerja Notaris : <?=$valOrDots($p['ruang_kerja_notaris'] ?? '', '......................')?></td></tr>
                    <tr><td class="dash-key">-</td><td>Ruang Karyawan Notaris : <?=$valOrDots($p['ruang_karyawan_notaris'] ?? '', '......................')?></td></tr>
                    <tr><td class="dash-key">-</td><td>Ruang Arsip : <?=$valOrDots($p['ruang_tamu_notaris'] ?? '', '......................')?></td></tr>
                </table>
            </td></tr>
            <tr><td class="sub-key">b.</td><td>Papan Nama Notaris : <?=$valOrDots($p['papan_nama_notaris'] ?? '', '..........................................')?></td></tr>
            <?php foreach ([['c.', 'Komputer', 'jml_komputer'], ['d.', 'Laptop', 'jml_laptop'], ['e.', 'Mesin Ketik', 'jml_mesin_ketik'], ['f.', 'Meja', 'jml_meja'], ['g.', 'Lemari', 'jml_lemari'], ['h.', 'Kursi Tamu', 'jml_kursi_tamu'], ['i.', 'Filling Cabinet', 'jml_filling_kabinet'], ['j.', 'Pesawat Telepon/ Faksimile', 'jml_telp_fax']] as [$kSar, $lblSar, $colSar]): ?>
                <tr><td class="sub-key"><?=eDoc($kSar)?></td><td><?=eDoc($lblSar)?> : <span class="val-fill"><?=(int)($p[$colSar] ?? 0)?></span> Unit</td></tr>
            <?php endforeach; ?>
        </table></div>

        <div class="item-block"><div class="item-main">14. Jam Kerja Kantor : <?=$valOrDots($p['hari_jam_operasional'] ?? '', '...................................................................')?></div></div>
        <div class="item-block"><div class="item-main">15. Lain-lain :</div><div class="ket-line">Sanksi-sanksi yang pernah dijatuhkan : <?=$valOrDots($p['sanksi_pernah_dijatuhkan'] ?? '', '...................................................................')?></div></div>
        <div class="item-block"><div class="item-main">16. Penilaian Pemeriksaan :</div><table class="sub-tbl">
            <tr><td class="dash-key">-</td><td>Hasil pemeriksaan pada umumnya : <?=$valOrDots($p['hasil_pemeriksaan_umum'] ?? '', '......................................................')?></td></tr>
            <tr><td class="dash-key">-</td><td>Hal-hal yang perlu dilakukan perbaikan : <?=$valOrDots($p['hal_perlu_perbaikan'] ?? '', '......................................................')?></td></tr>
        </table></div>
        <div class="item-block"><div class="item-main">17. Saran dan Rekomendasi Hasil Pemeriksaan :</div><table class="sub-tbl">
            <tr><td class="dash-key">-</td><td>Saran : <?=$valOrDots($p['saran_pemeriksa'] ?? '', '....................................................................................')?></td></tr>
            <tr><td class="dash-key">-</td><td>Rekomendasi jangka waktu perbaikan atas temuan Majelis Pemeriksa (1-15 hari kerja sejak berakhirnya tanggal pemeriksaan) : <?=$valOrDots(!empty($p['batas_hari_perbaikan']) ? ($p['batas_hari_perbaikan'] . ' hari kerja') : '', '.......... hari kerja')?></td></tr>
        </table></div>

        <p style="text-align:justify;margin-top:10px;">Demikian dibuat Berita Acara Pemeriksaan ini yang ditandatangani oleh kami Tim Pemeriksa Majelis Pengawas Daerah <?=eDoc($wilTitle)?> serta ditandatangani pula oleh Notaris tersebut.</p>

        <div class="ttd-wrap">
            <div class="ttd-kop">TIM PEMERIKSA<br>MAJELIS PENGAWAS DAERAH NOTARIS<br><?=eDoc($wilUpper)?></div>
            <div class="ttd-grid-2">
                <div class="ttd-col"><div class="ttd-jab">KETUA</div><?=renderTtdSlot($ketuaTim['ttd_file'] ?? '', (string)($ketuaTim['nama_pemeriksa'] ?? 'Ketua'))?><div class="ttd-nama"><?=eDoc($ketuaTim['nama_pemeriksa'] ?? '............................................')?></div></div>
                <div class="ttd-col"><div class="ttd-jab">ANGGOTA</div><?=renderTtdSlot($anggotaList[0]['ttd_file'] ?? '', (string)($anggotaList[0]['nama_pemeriksa'] ?? 'Anggota 1'))?><div class="ttd-nama"><?=eDoc($anggotaList[0]['nama_pemeriksa'] ?? '............................................')?></div></div>
            </div>
            <div class="ttd-grid-2">
                <div class="ttd-col"><div class="ttd-jab">ANGGOTA</div><?=renderTtdSlot($anggotaList[1]['ttd_file'] ?? '', (string)($anggotaList[1]['nama_pemeriksa'] ?? 'Anggota 2'))?><div class="ttd-nama"><?=eDoc($anggotaList[1]['nama_pemeriksa'] ?? '............................................')?></div></div>
                <div class="ttd-col"><div class="ttd-jab">SEKRETARIS</div><?=renderTtdSlot($sekretarisTim['ttd_file'] ?? '', (string)($sekretarisTim['nama_pemeriksa'] ?? 'Sekretaris'))?><div class="ttd-nama"><?=eDoc($sekretarisTim['nama_pemeriksa'] ?? '............................................')?></div></div>
            </div>
            <div class="ttd-notaris-wrap">
                <div class="ttd-jab">N O T A R I S</div>
                <?=renderTtdSlot($p['ttd_notaris_file'] ?? '', (string)$p['nama_notaris'])?>
                <div class="ttd-nama"><?=eDoc($p['nama_notaris'])?></div>
            </div>
        </div>
    </div>
    </body></html>
    <?php
    exit;
}