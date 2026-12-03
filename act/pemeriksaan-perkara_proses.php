<?php
// TAHAP 3 - PEMERIKSAAN MPD
// Menyimpan berkas pemeriksaan + keputusan penanganan, dan mengisi tanggal sesuai status:
//   Proses Pemeriksaan MPD -> tanggal_selesai_mpd, tanggal_diteruskan_ke_mpw, tanggal_verifikasi dikosongkan
//   Selesai di MPD         -> tanggal_selesai_mpd diisi
//   Diteruskan ke MPW      -> tanggal_diteruskan_ke_mpw diisi, verifikasi direset (MPW verifikasi ulang)
include_once __DIR__ . '/../config/perkara_helper.php';
perkara_session_start();

if (!isset($_SESSION['kode_user']) || !isset($_SESSION['email'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    exit();
}

perkara_cek_post_terlalu_besar();

include __DIR__ . '/../config/koneksi.php';
perkara_db_siap($koneksi);

$id_perkara = isset($_POST['id_perkara']) ? (int)$_POST['id_perkara'] : 0;
if ($id_perkara <= 0) {
    perkara_alert_back('ID Perkara Tidak Valid.');
}

$status_boleh = [PERKARA_STATUS_PROSES, PERKARA_STATUS_SELESAI, PERKARA_STATUS_MPW];

try {
    $koneksi->beginTransaction();

    $stmtCek = $koneksi->prepare("SELECT * FROM perkara_mpw WHERE id_perkara = ? LIMIT 1");
    $stmtCek->execute([$id_perkara]);
    $cur = $stmtCek->fetch(PDO::FETCH_ASSOC);

    if (!$cur) {
        throw new Exception('Data perkara tidak ditemukan.');
    }
    if (empty($cur['nomor_register'])) {
        throw new Exception('Perkara belum memiliki nomor register.');
    }

    $sekarang   = perkara_now();
    $statusLama = trim($cur['status'] ?? '');

    // Perkara yang sudah Terverifikasi oleh MPW: status & keterangan dikunci (hanya berkas yang boleh diganti)
    $terkunci = (($cur['verifikasi'] ?? '') === 'Terverifikasi');

    // ---------- berkas PDF (folder mengikuti pembuat perkara) ----------
    $cb = (int)$cur['created_by'];
    $db_ba          = perkara_simpan_upload('ba_pemeriksaan', $cb, $id_perkara, 'BA_PEMERIKSAAN')        ?: $cur['ba_pemeriksaan'];
    $db_lhp         = perkara_simpan_upload('laporan_hasil_pemeriksaan', $cb, $id_perkara, 'LHP')        ?: $cur['laporan_hasil_pemeriksaan'];
    $db_pemanggilan = perkara_simpan_upload('surat_pemanggilan', $cb, $id_perkara, 'SURAT_PEMANGGILAN')  ?: $cur['surat_pemanggilan'];
    $db_rekomendasi = perkara_simpan_upload('rekomendasi', $cb, $id_perkara, 'REKOMENDASI')              ?: $cur['rekomendasi'];

    // ---------- link data dukung tambahan (Google Drive) ----------
    $db_data_tambahan = trim($_POST['data_dukung_tambahan'] ?? '');
    if ($db_data_tambahan !== '' && !preg_match('#^https?://#i', $db_data_tambahan)) {
        throw new Exception('Link data dukung harus diawali http:// atau https://');
    }

    // ---------- status, keterangan & tanggal ----------
    $status_input = trim($_POST['status'] ?? '');
    $statusBaru   = in_array($status_input, $status_boleh, true) ? $status_input : ($statusLama ?: PERKARA_STATUS_PROSES);
    $keterangan   = trim($_POST['keterangan'] ?? '');

    $verifikasi   = $cur['verifikasi'];
    $catatan      = $cur['catatan_verifikasi'];
    $tglSelesai   = $cur['tanggal_selesai_mpd'];
    $tglTeruskan  = $cur['tanggal_diteruskan_ke_mpw'];
    $tglVerifikasi = $cur['tanggal_verifikasi'];

    if ($terkunci) {
        $statusBaru = $statusLama;
        $keterangan = (string)$cur['keterangan'];
    } else {
        switch ($statusBaru) {

            case PERKARA_STATUS_PROSES:
                $tglSelesai = null;
                $tglTeruskan = null;
                $verifikasi = null; $catatan = null; $tglVerifikasi = null;
                break;

            case PERKARA_STATUS_SELESAI:
                // tanggal tidak berubah bila hanya menyimpan ulang berkas di status yang sama
                if ($statusLama !== PERKARA_STATUS_SELESAI || perkara_tgl_kosong($tglSelesai)) {
                    $tglSelesai = $sekarang;
                }
                $tglTeruskan = null;
                $verifikasi = null; $catatan = null; $tglVerifikasi = null;
                break;

            case PERKARA_STATUS_MPW:
                $tglSelesai = null;
                // Diteruskan pertama kali, atau diteruskan ulang setelah "Tidak Terverifikasi"
                $teruskanBaru = ($statusLama !== PERKARA_STATUS_MPW)
                             || (($cur['verifikasi'] ?? '') === 'Tidak Terverifikasi')
                             || perkara_tgl_kosong($tglTeruskan);
                if ($teruskanBaru) {
                    $tglTeruskan = $sekarang;
                    $verifikasi = null; $catatan = null; $tglVerifikasi = null; // MPW wajib verifikasi ulang
                }
                break;
        }
    }

    $queryUpdatePemeriksaan = $koneksi->prepare("
        UPDATE perkara_mpw SET
            ba_pemeriksaan            = ?,
            laporan_hasil_pemeriksaan = ?,
            surat_pemanggilan         = ?,
            rekomendasi               = ?,
            data_dukung_tambahan      = ?,
            status                    = ?,
            keterangan                = ?,
            verifikasi                = ?,
            catatan_verifikasi        = ?,
            tanggal_selesai_mpd       = ?,
            tanggal_diteruskan_ke_mpw = ?,
            tanggal_verifikasi        = ?
        WHERE id_perkara = ?
    ");

    $queryUpdatePemeriksaan->execute([
        $db_ba,
        $db_lhp,
        $db_pemanggilan,
        $db_rekomendasi,
        $db_data_tambahan,
        $statusBaru,
        $keterangan,
        $verifikasi,
        $catatan,
        $tglSelesai,
        $tglTeruskan,
        $tglVerifikasi,
        $id_perkara
    ]);

    $koneksi->commit();

    perkara_alert_redirect('Berkas Tahap Pemeriksaan Perkara Berhasil Diperbarui!', '../admin/perkara_index.php');

} catch (Exception $e) {
    perkara_rollback($koneksi);
    perkara_alert_back('Gagal Memperbarui Dokumen Pemeriksaan: ' . $e->getMessage());
}
