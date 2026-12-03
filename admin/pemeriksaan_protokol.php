<?php
// admin/pemeriksaan_protokol.php
session_save_path('../login/session');
session_start();
require_once "../config/koneksi.php";
date_default_timezone_set('Asia/Jakarta');

$isAutosavePost = (($_POST['aksi'] ?? '') === 'autosave_penilaian_mpd');
if ($isAutosavePost) {
    @ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
}

$role = (int)($_SESSION['user_role'] ?? -1);
if (!isset($_SESSION['email']) || $role !== 1) {
    if ($isAutosavePost) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'msg' => 'Sesi berakhir. Silakan login ulang.']);
        exit;
    }
    echo "<script>alert('Akses ditolak.'); window.location='" . htmlspecialchars($url ?? '../', ENT_QUOTES, 'UTF-8') . "login/index.php';</script>";
    exit;
}

$idKedudukan = (int)($_SESSION['kedudukan'] ?? 0);
if ($idKedudukan < 1 || $idKedudukan > 27) {
    if ($isAutosavePost) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'msg' => 'Session kedudukan MPD tidak valid.']);
        exit;
    }
    include "header.php";
    echo "<div id='page-wrapper' style='background:#F0F4F8;'><div id='page-inner'><div class='alert alert-danger'>Session kedudukan MPD tidak valid. Silakan login ulang.</div></div></div>";
    include "footer.php";
    exit;
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function predikatSiemon(float $t): string { return $t >= 80 ? 'Baik' : ($t >= 60 ? 'Cukup' : 'Kurang'); }
function setFlash(string $type, string $msg): void { $_SESSION['protokol_flash'] = ['type' => $type, 'msg' => $msg]; }
function pullFlash(): ?array {
    $f = $_SESSION['protokol_flash'] ?? null;
    unset($_SESSION['protokol_flash']);
    return is_array($f) ? $f : null;
}
function romawiBulan(int $m): string {
    return [1=>'I',2=>'II',3=>'III',4=>'IV',5=>'V',6=>'VI',7=>'VII',8=>'VIII',9=>'IX',10=>'X',11=>'XI',12=>'XII'][$m] ?? 'I';
}
function kodeWilayah(string $namaWil): string {
    $clean = strtoupper(preg_replace('/[^A-Z]/i', '', str_replace(['KABUPATEN ', 'KOTA '], '', $namaWil)));
    return substr($clean ?: 'MPD', 0, 3);
}
function generateNomorSkOtomatis(PDO $db, int $idKedudukan, int $tahun, string $namaWil): string {
    $st = $db->prepare("SELECT COUNT(*) FROM protokol_sk_tim WHERE id_kedudukan = ? AND tahun = ?");
    $st->execute([$idKedudukan, $tahun]);
    $urut = (int)$st->fetchColumn() + 307;
    $kd = kodeWilayah($namaWil);
    $bln = date('m');
    $yy = substr((string)$tahun, -2);
    return "{$urut}.MPDN{$kd}.{$bln}.{$yy} TAHUN {$tahun}";
}
function generateNomorBapOtomatis(PDO $db, int $idKedudukan, int $tahun, string $namaWil, ?string $jadwal = null): string {
    $st = $db->prepare("SELECT COUNT(*) FROM protokol_pemeriksaan WHERE id_kedudukan = ? AND tahun = ?");
    $st->execute([$idKedudukan, $tahun]);
    $urut = str_pad((string)((int)$st->fetchColumn() + 1), 3, '0', STR_PAD_LEFT);
    $ts = $jadwal ? strtotime(str_replace('T', ' ', $jadwal)) : time();
    $rom = romawiBulan((int)date('n', $ts ?: time()));
    return "{$urut}/BAP-PN/MPDN " . strtoupper($namaWil) . "/{$rom}/{$tahun}";
}
function isStatusSudahKirim(array $row): bool {
    $st = trim((string)($row['status_pemeriksaan'] ?? 'Belum Mengirim')) ?: 'Belum Mengirim';
    return (!empty($row['id_pemeriksaan']) && !empty($row['tanggal_kirim'])) || in_array($st, ['Terkirim', 'Dijadwalkan', 'Sudah Diperiksa', 'Perlu Koreksi'], true);
}
function getTimPk(PDO $db): string {
    static $pk = null;
    if ($pk !== null) return $pk;
    try {
        $cols = $db->query("DESCRIBE protokol_tim_pemeriksa")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cols as $c) if (($c['Key'] ?? '') === 'PRI' && !empty($c['Field'])) return $pk = (string)$c['Field'];
        foreach (['id_tim', 'id_tim_pemeriksa', 'id_sk', 'id'] as $cand) {
            if (in_array($cand, array_column($cols, 'Field'), true)) return $pk = $cand;
        }
    } catch (Throwable $ex) {}
    return $pk = 'id_tim';
}
function extractTimId(array $row, string $pk = 'id_tim'): int {
    foreach ([$pk, 'id_tim', 'id_sk', 'id', 'id_tim_pemeriksa'] as $col) {
        if ($col !== '' && !empty($row[$col]) && is_numeric($row[$col])) return (int)$row[$col];
    }
    return 0;
}
function cekPrasyaratPemeriksaan(PDO $db, int $idKedudukan, int $tahun): array {
    static $cache = [];
    $key = "{$idKedudukan}_{$tahun}";
    if (isset($cache[$key])) return $cache[$key];

    $st1 = $db->prepare("SELECT COUNT(*) FROM protokol_tim_pemeriksa WHERE id_kedudukan = ? AND aktif = 1");
    $st1->execute([$idKedudukan]);
    $jmlTim = (int)$st1->fetchColumn();

    $st2 = $db->prepare("SELECT COUNT(*) FROM protokol_sk_tim WHERE id_kedudukan = ? AND tahun = ?");
    $st2->execute([$idKedudukan, $tahun]);
    $jmlSk = (int)$st2->fetchColumn();

    return $cache[$key] = [
        'has_tim' => $jmlTim > 0,
        'has_sk'  => $jmlSk > 0,
        'jml_tim' => $jmlTim,
        'jml_sk'  => $jmlSk,
        'siap'    => ($jmlTim > 0 && $jmlSk > 0),
    ];
}
function paginateArr(array $items, int $page, int $perPage = 10): array {
    $total = count($items);
    $pages = max(1, (int)ceil($total / $perPage));
    $cur   = min(max(1, $page), $pages);
    $off   = ($cur - 1) * $perPage;
    return [
        'items' => array_slice($items, $off, $perPage),
        'total_items' => $total, 'total_pages' => $pages, 'current_page' => $cur,
        'from' => $total ? $off + 1 : 0, 'to' => min($off + $perPage, $total),
    ];
}
function renderPgNav(array $pg, string $param, array $baseQuery): string {
    if ($pg['total_pages'] <= 1 && $pg['total_items'] === 0) return '';
    $mk = static fn(int $p): string => '?' . http_build_query(array_merge($baseQuery, [$param => $p]));
    $out = "<div class='mpd-pg'><div class='text-muted' style='font-size:12.5px;'>Menampilkan <strong>{$pg['from']}–{$pg['to']}</strong> dari <strong>{$pg['total_items']}</strong> data (Hal. {$pg['current_page']}/{$pg['total_pages']})</div>";
    if ($pg['total_pages'] > 1) {
        $c = $pg['current_page']; $t = $pg['total_pages'];
        $out .= '<ul class="pagination pagination-sm" style="margin:0;"><li class="' . ($c <= 1 ? 'disabled' : '') . '"><a href="' . e($mk(max(1, $c - 1))) . '">«</a></li>';
        for ($i = max(1, $c - 2); $i <= min($t, $c + 2); $i++) {
            $out .= '<li class="' . ($i === $c ? 'active' : '') . '"><a href="' . e($mk($i)) . '">' . $i . '</a></li>';
        }
        $out .= '<li class="' . ($c >= $t ? 'disabled' : '') . '"><a href="' . e($mk(min($t, $c + 1))) . '">»</a></li></ul>';
    }
    return $out . '</div>';
}
function getBobotDinamis(PDO $db): array {
    static $cache = null;
    if ($cache !== null) return $cache;

    $rows = $db->query("SELECT i.id_bobot_item, i.kode_item, i.no_urut, i.kelompok, i.nama_kegiatan, i.field_pemeriksaan,
                               o.id_bobot_opsi, o.nilai_match, o.label_opsi, o.bobot_nilai
                        FROM protokol_bobot_item i
                        LEFT JOIN protokol_bobot_opsi o ON o.id_bobot_item = i.id_bobot_item
                        WHERE i.aktif = 1
                        ORDER BY i.urutan_tampil ASC, i.id_bobot_item ASC, o.urutan_opsi ASC, o.id_bobot_opsi ASC")->fetchAll(PDO::FETCH_ASSOC);
    $items = [];
    foreach ($rows as $r) {
        $id = (int)$r['id_bobot_item'];
        $items[$id] ??= [
            'id_bobot_item' => $id, 'kode_item' => $r['kode_item'], 'no_urut' => $r['no_urut'],
            'kelompok' => $r['kelompok'], 'nama_kegiatan' => $r['nama_kegiatan'],
            'field_pemeriksaan' => $r['field_pemeriksaan'], 'max_bobot' => 0.0, 'opsi' => [],
        ];
        if (!empty($r['id_bobot_opsi'])) {
            $b = (float)$r['bobot_nilai'];
            if ($b > $items[$id]['max_bobot']) $items[$id]['max_bobot'] = $b;
            $items[$id]['opsi'][] = ['nilai_match' => (string)$r['nilai_match'], 'label_opsi' => (string)$r['label_opsi'], 'bobot_nilai' => $b];
        }
    }
    return $cache = array_values($items);
}
function hitungBobotOtomatisItem(array $item, array $pemeriksaan): array {
    $field = $item['field_pemeriksaan'] ?? '';
    $val   = ($field !== '' && isset($pemeriksaan[$field])) ? (string)$pemeriksaan[$field] : '';
    $numVal = is_numeric($val) ? (float)$val : null;

    foreach ($item['opsi'] as $op) {
        $m = trim($op['nilai_match']);
        $ok = ($val !== '' && ($m === $val || strcasecmp($m, $val) === 0));
        if (!$ok && $numVal !== null) {
            if (preg_match('/^(>=|<=|>|<|==|!=)\s*(-?\d+(?:\.\d+)?)$/', $m, $x)) {
                $nc = (float)$x[2];
                $ok = match ($x[1]) {
                    '>=' => $numVal >= $nc, '<=' => $numVal <= $nc, '>' => $numVal > $nc,
                    '<'  => $numVal < $nc, '==' => $numVal == $nc, '!=' => $numVal != $nc, default => false
                };
            } elseif (preg_match('/^(-?\d+(?:\.\d+)?)\s*-\s*(-?\d+(?:\.\d+)?)$/', $m, $x)) {
                $ok = ($numVal >= (float)$x[1] && $numVal <= (float)$x[2]);
            }
        }
        if ($ok) {
            return ['nilai_field' => $val, 'skor_otomatis' => (float)$op['bobot_nilai'], 'keterangan_match' => "{$op['label_opsi']} ({$op['nilai_match']})"];
        }
    }
    return ['nilai_field' => $val, 'skor_otomatis' => 0.0, 'keterangan_match' => 'Belum ada kecocokan opsi'];
}
function parseSavedItemStates(?string $rawLog): array {
    $parsed = [];
    if (!$rawLog) return $parsed;
    foreach (preg_split('/\r\n|\r|\n/', $rawLog) as $line) {
        $line = trim($line);
        if ($line !== '' && preg_match('/^\[(.+?)\s*\|\s*(?:Status:\s*(Ya|Tidak)\s*\|\s*)?Nilai:\s*([0-9.]+)\]:\s*(.*)$/i', $line, $m)) {
            $st = !empty($m[2]) ? (strcasecmp($m[2], 'Ya') === 0 ? 'Ya' : 'Tidak') : ((float)$m[3] > 0 ? 'Ya' : 'Tidak');
            $parsed[trim($m[1])] = ['status' => $st, 'nilai' => (float)$m[3], 'catatan' => trim($m[4])];
        }
    }
    return $parsed;
}
function uploadTtdPng(int $idKedudukan, ?string &$oldPath = null, ?string &$errMsg = null): ?string {
    if (empty($_FILES['ttd_pemeriksa']['name']) || $_FILES['ttd_pemeriksa']['error'] === UPLOAD_ERR_NO_FILE) return $oldPath;
    if ($_FILES['ttd_pemeriksa']['error'] !== UPLOAD_ERR_OK) { $errMsg = 'Gagal mengunggah file TTD.'; return $oldPath; }
    if ((int)$_FILES['ttd_pemeriksa']['size'] > 512000) { $errMsg = 'Ukuran file TTD maksimal 500 KB.'; return $oldPath; }
    $ext = strtolower(pathinfo((string)$_FILES['ttd_pemeriksa']['name'], PATHINFO_EXTENSION));
    $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['ttd_pemeriksa']['tmp_name']) : 'image/png';
    if ($ext !== 'png' || $mime !== 'image/png') { $errMsg = 'File TTD wajib berformat PNG (.png).'; return $oldPath; }
    $dir = __DIR__ . '/../uploads/ttd_tim/';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) { $errMsg = 'Folder upload TTD tidak tersedia.'; return $oldPath; }
    $fname = 'ttd_tim_' . $idKedudukan . '_' . time() . '_' . random_int(100, 999) . '.png';
    if (move_uploaded_file($_FILES['ttd_pemeriksa']['tmp_name'], $dir . $fname)) {
        if ($oldPath && is_file(__DIR__ . '/../' . $oldPath)) @unlink(__DIR__ . '/../' . $oldPath);
        return 'uploads/ttd_tim/' . $fname;
    }
    $errMsg = 'Gagal memindahkan file TTD.';
    return $oldPath;
}

$stWil = $koneksi->prepare("SELECT nama_kedudukan FROM kedudukan WHERE id_kedudukan = ? LIMIT 1");
$stWil->execute([$idKedudukan]);
$namaKedudukan = $stWil->fetchColumn() ?: ('Kedudukan #' . $idKedudukan);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $pkTim = getTimPk($koneksi);

    if ($aksi === 'simpan_tim' || $aksi === 'tambah_tim') {
        $idTim = (int)($_POST['id_tim'] ?? 0);
        $nama  = trim((string)($_POST['nama_pemeriksa'] ?? ''));
        $tim   = trim((string)($_POST['nama_tim'] ?? 'Tim 1')) ?: 'Tim 1';
        $unsur = trim((string)($_POST['unsur'] ?? '')) ?: null;
        $jab   = trim((string)($_POST['jabatan'] ?? 'Anggota')) ?: 'Anggota';

        if ($nama === '') {
            setFlash('warning', 'Nama pemeriksa wajib diisi.');
        } else {
            if (strcasecmp($jab, 'Ketua') === 0) {
                $stCekKetua = $koneksi->prepare("SELECT COUNT(*) FROM protokol_tim_pemeriksa WHERE id_kedudukan = ? AND aktif = 1 AND nama_tim = ? AND jabatan = 'Ketua' AND `{$pkTim}` <> ?");
                $stCekKetua->execute([$idKedudukan, $tim, $idTim]);
                if ((int)$stCekKetua->fetchColumn() > 0) {
                    setFlash('danger', "Jabatan Ketua pada {$tim} sudah terisi. Setiap tim hanya diperbolehkan memiliki 1 Ketua.");
                    header("Location: pemeriksaan_protokol.php?tab=sub_tim");
                    exit;
                }
            }
            try {
                $errUpload = null;
                if ($idTim > 0) {
                    $st = $koneksi->prepare("SELECT ttd_file FROM protokol_tim_pemeriksa WHERE `{$pkTim}` = ? AND id_kedudukan = ? LIMIT 1");
                    $st->execute([$idTim, $idKedudukan]);
                    if (!($cek = $st->fetch(PDO::FETCH_ASSOC))) {
                        setFlash('danger', 'Data anggota tim tidak ditemukan.');
                    } else {
                        $old = $cek['ttd_file'] ?: null;
                        $ttd = uploadTtdPng($idKedudukan, $old, $errUpload);
                        $koneksi->prepare("UPDATE protokol_tim_pemeriksa SET nama_tim=?, nama_pemeriksa=?, unsur=?, jabatan=?, ttd_file=? WHERE `{$pkTim}`=? AND id_kedudukan=?")
                            ->execute([$tim, $nama, $unsur, $jab, $ttd, $idTim, $idKedudukan]);
                        setFlash($errUpload ? 'warning' : 'success', $errUpload ? "Data tim diperbarui, TTD belum diganti: {$errUpload}" : 'Data anggota tim pemeriksa berhasil diperbarui.');
                    }
                } else {
                    $old = null;
                    $ttd = uploadTtdPng($idKedudukan, $old, $errUpload);
                    $koneksi->prepare("INSERT INTO protokol_tim_pemeriksa (id_kedudukan, nama_tim, nama_pemeriksa, unsur, jabatan, ttd_file, aktif) VALUES (?, ?, ?, ?, ?, ?, 1)")
                        ->execute([$idKedudukan, $tim, $nama, $unsur, $jab, $ttd]);
                    setFlash($errUpload ? 'warning' : 'success', $errUpload ? "Anggota tim ditambahkan, TTD gagal: {$errUpload}" : 'Anggota tim pemeriksa berhasil ditambahkan.');
                }
            } catch (Throwable $ex) {
                setFlash('danger', 'Gagal menyimpan data tim pemeriksa: ' . $ex->getMessage());
            }
        }
        header("Location: pemeriksaan_protokol.php?tab=sub_tim");
        exit;
    }

    if ($aksi === 'hapus_tim') {
        $idTim = (int)($_POST['id_tim'] ?? 0);
        if ($idTim > 0) {
            try {
                $st = $koneksi->prepare("SELECT * FROM protokol_tim_pemeriksa WHERE `{$pkTim}` = ? AND id_kedudukan = ? LIMIT 1");
                $st->execute([$idTim, $idKedudukan]);
                if ($rowTim = $st->fetch(PDO::FETCH_ASSOC)) {
                    $realId = extractTimId($rowTim, $pkTim) ?: $idTim;
                    $del = $koneksi->prepare("DELETE FROM protokol_tim_pemeriksa WHERE `{$pkTim}` = ? AND id_kedudukan = ?");
                    $del->execute([$realId, $idKedudukan]);
                    if ($del->rowCount() > 0 && !empty($rowTim['ttd_file']) && is_file(__DIR__ . '/../' . $rowTim['ttd_file'])) {
                        @unlink(__DIR__ . '/../' . $rowTim['ttd_file']);
                    }
                    setFlash('success', 'Anggota tim pemeriksa berhasil dihapus.');
                } else {
                    setFlash('warning', 'Data anggota tim tidak ditemukan.');
                }
            } catch (Throwable $ex) {
                setFlash('danger', 'Gagal menghapus anggota tim pemeriksa: ' . $ex->getMessage());
            }
        }
        header("Location: pemeriksaan_protokol.php?tab=sub_tim");
        exit;
    }

    if ($aksi === 'simpan_sk_tim') {
        $idSk     = (int)($_POST['id_sk'] ?? 0);
        $tahunSk  = (int)($_POST['tahun'] ?? date('Y'));
        $ketua    = trim((string)($_POST['nama_ketua_mpd'] ?? ''));
        $noSkIn   = trim((string)($_POST['nomor_sk'] ?? ''));
        $noSk     = $noSkIn !== '' ? $noSkIn : generateNomorSkOtomatis($koneksi, $idKedudukan, $tahunSk, $namaKedudukan);
        $tglRapat = ($_POST['tanggal_rapat_persiapan'] ?? '') !== '' ? $_POST['tanggal_rapat_persiapan'] : null;
        $tglTetap = ($_POST['tanggal_ditetapkan'] ?? '') !== '' ? $_POST['tanggal_ditetapkan'] : date('Y-m-d');
        $tglSurat = ($_POST['tanggal_surat_pemberitahuan'] ?? '') !== '' ? $_POST['tanggal_surat_pemberitahuan'] : null;
        $tglMulai = ($_POST['tanggal_mulai'] ?? '') !== '' ? $_POST['tanggal_mulai'] : date('Y-m-d');
        $tglAkhir = ($_POST['tanggal_berakhir'] ?? '') !== '' ? $_POST['tanggal_berakhir'] : date('Y-m-d');
        $fileSk   = trim((string)($_POST['file_sk'] ?? '')) ?: null;

        $stKetua = $koneksi->prepare("SELECT nama_pemeriksa, ttd_file FROM protokol_tim_pemeriksa WHERE id_kedudukan = ? AND aktif = 1 AND jabatan = 'Ketua' AND nama_pemeriksa = ? LIMIT 1");
        $stKetua->execute([$idKedudukan, $ketua]);
        $dataKetua = $stKetua->fetch(PDO::FETCH_ASSOC);

        if ($ketua === '' || !$dataKetua) {
            setFlash('danger', 'Ketua MPD wajib dipilih dari daftar Ketua Tim Pemeriksa yang aktif.');
        } elseif (empty($dataKetua['ttd_file'])) {
            setFlash('danger', "SK Penetapan Tim tidak dapat disimpan karena Ketua ({$ketua}) belum mengunggah scan TTD (.PNG).");
        } else {
            try {
                if ($idSk > 0) {
                    $stOld = $koneksi->prepare("SELECT file_sk FROM protokol_sk_tim WHERE id_sk = ? AND id_kedudukan = ? LIMIT 1");
                    $stOld->execute([$idSk, $idKedudukan]);
                    if ($oldSk = $stOld->fetch(PDO::FETCH_ASSOC)) {
                        $koneksi->prepare("UPDATE protokol_sk_tim SET tahun=?, nomor_sk=?, nama_ketua_mpd=?, tanggal_rapat_persiapan=?, tanggal_ditetapkan=?, tanggal_surat_pemberitahuan=?, tanggal_mulai=?, tanggal_berakhir=?, file_sk=? WHERE id_sk=? AND id_kedudukan=?")
                            ->execute([$tahunSk, $noSk, $ketua, $tglRapat, $tglTetap, $tglSurat, $tglMulai, $tglAkhir, $fileSk ?? ($oldSk['file_sk'] ?: null), $idSk, $idKedudukan]);
                        setFlash('success', "SK penetapan tim berhasil diperbarui (No. {$noSk}).");
                    }
                } else {
                    $koneksi->prepare("INSERT INTO protokol_sk_tim (id_kedudukan, tahun, nomor_sk, nama_ketua_mpd, tanggal_rapat_persiapan, tanggal_ditetapkan, tanggal_surat_pemberitahuan, tanggal_mulai, tanggal_berakhir, file_sk, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())")
                        ->execute([$idKedudukan, $tahunSk, $noSk, $ketua, $tglRapat, $tglTetap, $tglSurat, $tglMulai, $tglAkhir, $fileSk, (int)($_SESSION['kode_user'] ?? 0)]);
                    setFlash('success', "SK penetapan tim berhasil dibuat dengan Nomor otomatis: {$noSk}.");
                }
            } catch (Throwable $ex) {
                setFlash('danger', 'Gagal menyimpan SK penetapan tim: ' . $ex->getMessage());
            }
        }
        header("Location: pemeriksaan_protokol.php?tab=sub_sk&tahun={$tahunSk}");
        exit;
    }

    if ($aksi === 'hapus_sk_tim') {
        $idSk = (int)($_POST['id_sk'] ?? 0);
        if ($idSk > 0) {
            $koneksi->prepare("DELETE FROM protokol_sk_tim WHERE id_sk = ? AND id_kedudukan = ?")->execute([$idSk, $idKedudukan]);
            setFlash('success', 'SK penetapan tim berhasil dihapus.');
        }
        header("Location: pemeriksaan_protokol.php?tab=sub_sk");
        exit;
    }

    if ($aksi === 'jadwalkan_pemeriksaan') {
        $idNotaris = (int)($_POST['id_notaris'] ?? 0);
        $tahunJ    = (int)($_POST['tahun'] ?? date('Y'));
        $namaTim   = trim((string)($_POST['nama_tim'] ?? 'Tim 1'));
        $jdw       = str_replace('T', ' ', trim((string)($_POST['jadwal_pemeriksaan'] ?? '')));
        $jadwalDb  = $jdw !== '' ? (strlen($jdw) === 16 ? $jdw . ':00' : $jdw) : null;
        $noBapIn   = trim((string)($_POST['nomor_bap'] ?? ''));
        $nomorBap  = $noBapIn !== '' ? $noBapIn : generateNomorBapOtomatis($koneksi, $idKedudukan, $tahunJ, $namaKedudukan, $jadwalDb);

        if (!cekPrasyaratPemeriksaan($koneksi, $idKedudukan, $tahunJ)['siap']) {
            setFlash('danger', "Tidak dapat menjadwalkan pemeriksaan karena Tim Pemeriksa atau SK Penetapan Tim tahun {$tahunJ} belum lengkap.");
            header("Location: pemeriksaan_protokol.php?tab=sub_pemeriksaan&subpill=mulai&tahun={$tahunJ}");
            exit;
        }
        if ($idNotaris > 0) {
            $cek = $koneksi->prepare("SELECT id_pemeriksaan, tanggal_kirim, status_pemeriksaan, nama_tim, jadwal_pemeriksaan FROM protokol_pemeriksaan WHERE id_notaris = ? AND tahun = ? LIMIT 1");
            $cek->execute([$idNotaris, $tahunJ]);
            $ex = $cek->fetch(PDO::FETCH_ASSOC);
            if ($ex && !isStatusSudahKirim($ex)) {
                setFlash('warning', 'Notaris tersebut belum mengirim protokol sehingga belum dapat dijadwalkan.');
            } elseif ($ex && !empty($ex['nama_tim']) && !empty($ex['jadwal_pemeriksaan'])) {
                setFlash('warning', "Notaris tersebut sudah dijadwalkan pada pemeriksaan tahun {$tahunJ}.");
            } elseif ($ex) {
                $koneksi->prepare("UPDATE protokol_pemeriksaan SET id_kedudukan=?, nomor_bap=?, nama_tim=?, jadwal_pemeriksaan=?, status_pemeriksaan='Dijadwalkan' WHERE id_pemeriksaan=?")
                    ->execute([$idKedudukan, $nomorBap, $namaTim, $jadwalDb, (int)$ex['id_pemeriksaan']]);
                setFlash('success', "Jadwal pemeriksaan berhasil disimpan (No. BAP: {$nomorBap}).");
            } else {
                $koneksi->prepare("INSERT INTO protokol_pemeriksaan (id_notaris, id_kedudukan, tahun, nomor_bap, nama_tim, jadwal_pemeriksaan, status_pemeriksaan) VALUES (?, ?, ?, ?, ?, ?, 'Dijadwalkan')")
                    ->execute([$idNotaris, $idKedudukan, $tahunJ, $nomorBap, $namaTim, $jadwalDb]);
                setFlash('success', "Jadwal pemeriksaan berhasil disimpan (No. BAP: {$nomorBap}).");
            }
        }
        header("Location: pemeriksaan_protokol.php?tab=sub_pemeriksaan&subpill=hasil&tahun={$tahunJ}");
        exit;
    }

    if ($aksi === 'autosave_penilaian_mpd' || $aksi === 'simpan_penilaian_mpd') {
        $idPeriksa = (int)($_POST['id_pemeriksaan'] ?? 0);
        $tahunP    = (int)($_POST['tahun'] ?? date('Y'));
        if (!cekPrasyaratPemeriksaan($koneksi, $idKedudukan, $tahunP)['siap']) {
            if ($isAutosavePost) {
                echo json_encode(['ok' => false, 'msg' => 'Tim Pemeriksa atau SK Penetapan Tim belum lengkap.']);
                exit;
            }
            setFlash('danger', 'Pemeriksaan tidak dapat disimpan karena Tim Pemeriksa atau SK Penetapan Tim belum lengkap.');
            header("Location: pemeriksaan_protokol.php?tab=sub_pemeriksaan&subpill=hasil&tahun={$tahunP}");
            exit;
        }

        $stP = $koneksi->prepare("SELECT * FROM protokol_pemeriksaan WHERE id_pemeriksaan = ? AND id_kedudukan = ? LIMIT 1");
        $stP->execute([$idPeriksa, $idKedudukan]);
        if ($rowP = $stP->fetch(PDO::FETCH_ASSOC)) {
            $pilihanIn = $_POST['pilihan_item'] ?? [];
            $catIn     = $_POST['catatan_item'] ?? [];
            $bobotList = getBobotDinamis($koneksi);
            $total     = 0.0;
            $catLog    = [];

            foreach ($bobotList as $it) {
                $k = $it['kode_item'];
                $maxB = (float)$it['max_bobot'];
                $auto = hitungBobotOtomatisItem($it, $rowP);
                $statusPilih = (isset($pilihanIn[$k]) && in_array($pilihanIn[$k], ['Ya', 'Tidak'], true))
                    ? $pilihanIn[$k]
                    : (((float)$auto['skor_otomatis'] > 0) ? 'Ya' : 'Tidak');
                $val = ($statusPilih === 'Ya') ? $maxB : 0.0;
                $total += $val;
                $c = trim((string)($catIn[$k] ?? ''));
                $catLog[] = "[{$it['nama_kegiatan']} | Status: {$statusPilih} | Nilai: {$val}]: {$c}";
            }

            $totalBulat = round($total, 2);
            $predikat   = predikatSiemon($totalBulat);
            $noBapFix   = trim((string)($_POST['nomor_bap'] ?? '')) ?: ($rowP['nomor_bap'] ?: generateNomorBapOtomatis($koneksi, $idKedudukan, $tahunP, $namaKedudukan, $rowP['jadwal_pemeriksaan'] ?? null));
            $statusBaru = $isAutosavePost ? ($rowP['status_pemeriksaan'] ?: 'Dijadwalkan') : 'Sudah Diperiksa';

            $koneksi->prepare("UPDATE protokol_pemeriksaan SET nomor_bap=?, total_nilai=?, predikat_nilai=?, jumlah_temuan=?, batas_hari_perbaikan=?, sanksi_pernah_dijatuhkan=?, hasil_pemeriksaan_umum=?, hal_perlu_perbaikan=?, saran_pemeriksa=?, catatan_uji_petik=?, status_pemeriksaan=?, diperiksa_oleh=?, tanggal_diperiksa=NOW() WHERE id_pemeriksaan=? AND id_kedudukan=?")
                ->execute([
                    $noBapFix, $totalBulat, $predikat, (int)($_POST['jumlah_temuan'] ?? 0),
                    ($_POST['batas_hari_perbaikan'] ?? '') !== '' ? min(15, max(1, (int)$_POST['batas_hari_perbaikan'])) : null,
                    trim((string)($_POST['sanksi_pernah_dijatuhkan'] ?? '')) ?: null,
                    trim((string)($_POST['hasil_pemeriksaan_umum'] ?? '')),
                    trim((string)($_POST['hal_perlu_perbaikan'] ?? '')) ?: null,
                    trim((string)($_POST['saran_pemeriksa'] ?? '')) ?: null,
                    implode("\n", $catLog), $statusBaru, ((int)($_SESSION['kode_user'] ?? 0)) ?: null,
                    $idPeriksa, $idKedudukan,
                ]);

            if ($isAutosavePost) {
                echo json_encode(['ok' => true, 'saved_at' => date('H:i:s'), 'total' => $totalBulat, 'predikat' => $predikat]);
                exit;
            }
            setFlash('success', 'Hasil penilaian protokol berhasil disimpan.');
        } elseif ($isAutosavePost) {
            echo json_encode(['ok' => false, 'msg' => 'Data pemeriksaan tidak ditemukan.']);
            exit;
        }
        header("Location: pemeriksaan_protokol.php?tab=sub_pemeriksaan&subpill=hasil&tahun={$tahunP}");
        exit;
    }

    if ($aksi === 'koreksi_mpd') {
        $idPeriksa = (int)($_POST['id_pemeriksaan'] ?? 0);
        $catKor    = trim((string)($_POST['catatan_koreksi'] ?? ''));
        if ($idPeriksa > 0 && $catKor !== '') {
            $koneksi->prepare("UPDATE protokol_pemeriksaan SET catatan_koreksi = ?, status_pemeriksaan = 'Perlu Koreksi' WHERE id_pemeriksaan = ? AND id_kedudukan = ?")
                ->execute([$catKor, $idPeriksa, $idKedudukan]);
            setFlash('success', 'Catatan koreksi berhasil dikirim.');
        }
        header("Location: pemeriksaan_protokol.php?tab=sub_pemeriksaan&subpill=hasil");
        exit;
    }
}

include "header.php";
$flash = pullFlash();
$pkTim = getTimPk($koneksi);

$filterTahun       = ($_GET['tahun'] ?? '') !== '' ? (int)$_GET['tahun'] : (int)date('Y');
$filterStatusKirim = in_array($_GET['status_kirim'] ?? '', ['semua', 'belum_mengirim', 'sudah_mengirim'], true) ? $_GET['status_kirim'] : 'semua';
$searchQuery       = trim((string)($_GET['q'] ?? ''));
$activeMainTab     = in_array($_GET['tab'] ?? '', ['sub_pemeriksaan', 'sub_tim', 'sub_sk'], true) ? $_GET['tab'] : 'sub_pemeriksaan';
$activeSubPill     = in_array($_GET['subpill'] ?? '', ['mulai', 'hasil'], true) ? $_GET['subpill'] : (isset($_GET['p_hasil']) ? 'hasil' : 'mulai');
$periksaId         = (int)($_GET['periksa_id'] ?? 0);
$editTimId         = (int)($_GET['edit_tim'] ?? 0);
$editSkId          = (int)($_GET['edit_sk'] ?? 0);

$prasyarat     = cekPrasyaratPemeriksaan($koneksi, $idKedudukan, $filterTahun);
$autoNoSkNext  = generateNomorSkOtomatis($koneksi, $idKedudukan, $filterTahun, $namaKedudukan);
$autoNoBapNext = generateNomorBapOtomatis($koneksi, $idKedudukan, $filterTahun, $namaKedudukan);
$backUrl       = '?' . http_build_query(array_filter([
    'tab' => 'sub_pemeriksaan', 'subpill' => 'hasil', 'tahun' => $filterTahun,
    'status_kirim' => $filterStatusKirim, 'q' => $searchQuery ?: null,
    'p_hasil' => !empty($_GET['p_hasil']) ? (int)$_GET['p_hasil'] : null,
]));

$detailPeriksa = null;
if ($periksaId > 0) {
    $stDet = $koneksi->prepare("SELECT p.*, n.nama AS nama_notaris FROM protokol_pemeriksaan p INNER JOIN notaris n ON n.id_notaris = p.id_notaris WHERE p.id_pemeriksaan = ? AND p.id_kedudukan = ? LIMIT 1");
    $stDet->execute([$periksaId, $idKedudukan]);
    $candDet = $stDet->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($candDet) {
        if (cekPrasyaratPemeriksaan($koneksi, $idKedudukan, (int)$candDet['tahun'])['siap']) {
            $detailPeriksa = $candDet;
        } else {
            $flash = ['type' => 'danger', 'msg' => 'Pemeriksaan tidak dapat dilakukan karena Tim Pemeriksa atau SK Penetapan Tim tahun berjalan belum lengkap.'];
        }
    }
}

$bobotItems = getBobotDinamis($koneksi);
$savedStates = $detailPeriksa ? parseSavedItemStates($detailPeriksa['catatan_uji_petik'] ?? '') : [];
$totalMaxBobot = 0.0; $initialSkorItems = []; $initialTotal = 0.0;
foreach ($bobotItems as $it) {
    $maxB = (float)$it['max_bobot'];
    $totalMaxBobot += $maxB;
    $auto = $detailPeriksa ? hitungBobotOtomatisItem($it, $detailPeriksa) : ['nilai_field' => '', 'skor_otomatis' => 0.0, 'keterangan_match' => '-'];
    $saved = $savedStates[$it['nama_kegiatan']] ?? null;
    $pilihanAwal = $saved !== null ? $saved['status'] : (((float)$auto['skor_otomatis'] > 0) ? 'Ya' : 'Tidak');
    $catatanAwal = $saved !== null ? $saved['catatan'] : '';
    $skorAwal = ($pilihanAwal === 'Ya') ? $maxB : 0.0;
    $initialSkorItems[$it['kode_item']] = ['auto' => $auto, 'pilihan' => $pilihanAwal, 'val' => $skorAwal, 'catatan' => $catatanAwal];
    $initialTotal += $skorAwal;
}
$initialTotal = round($initialTotal, 2);
$initialPredikat = predikatSiemon($initialTotal);

$timByNama = ['Tim 1' => [], 'Tim 2' => [], 'Tim 3' => []];
$ketuaByTim = []; $ketuaCandidates = []; $notarisSudahKirimList = []; $filteredRekap = [];
$timEditData = null; $skEditData = null;

$stTim = $koneksi->prepare("SELECT * FROM protokol_tim_pemeriksa WHERE id_kedudukan = ? AND aktif = 1 ORDER BY nama_tim ASC, nama_pemeriksa ASC");
$stTim->execute([$idKedudukan]);
$timList = $stTim->fetchAll(PDO::FETCH_ASSOC);
foreach ($timList as &$rt) {
    $rt['_id_tim'] = extractTimId($rt, $pkTim);
    if (!$detailPeriksa && $editTimId > 0 && $rt['_id_tim'] === $editTimId) $timEditData = $rt;
    if (strcasecmp((string)$rt['jabatan'], 'Ketua') === 0) {
        $ketuaByTim[$rt['nama_tim'] ?: 'Tim 1'] = $rt['_id_tim'];
        $ketuaCandidates[] = ['nama' => (string)$rt['nama_pemeriksa'], 'tim' => (string)$rt['nama_tim'], 'ttd' => (string)($rt['ttd_file'] ?? '')];
    }
}
unset($rt);

$jabOrder = ['Ketua' => 1, 'Sekretaris' => 2, 'Anggota' => 3];
usort($timList, static fn($a, $b) => ($a['nama_tim'] <=> $b['nama_tim']) ?: (($jabOrder[$a['jabatan']] ?? 9) <=> ($jabOrder[$b['jabatan']] ?? 9)) ?: ($a['nama_pemeriksa'] <=> $b['nama_pemeriksa']));
foreach ($timList as $t) $timByNama[$t['nama_tim'] ?: 'Tim 1'][] = "{$t['nama_pemeriksa']} ({$t['jabatan']})";

$stSk = $koneksi->prepare("SELECT * FROM protokol_sk_tim WHERE id_kedudukan = ? ORDER BY tahun DESC, id_sk DESC");
$stSk->execute([$idKedudukan]);
$skList = $stSk->fetchAll(PDO::FETCH_ASSOC);

if (!$detailPeriksa) {
    foreach ($skList as $rs) if ($editSkId > 0 && (int)$rs['id_sk'] === $editSkId) $skEditData = $rs;

    $stRekap = $koneksi->prepare("SELECT n.id_notaris, n.nama AS nama_notaris, n.aktif AS notaris_aktif, p.id_pemeriksaan, p.tahun, p.nomor_bap, p.nama_tim, p.jadwal_pemeriksaan, p.tanggal_kirim, p.total_nilai, p.predikat_nilai, p.status_pemeriksaan FROM notaris n LEFT JOIN protokol_pemeriksaan p ON p.id_notaris = n.id_notaris AND p.tahun = ? WHERE n.id_kedudukan = ? AND (n.level = 2 OR n.level IS NULL) ORDER BY n.nama ASC");
    $stRekap->execute([$filterTahun, $idKedudukan]);
    $kw = mb_strtolower($searchQuery, 'UTF-8');

    foreach ($stRekap->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $st = trim((string)($r['status_pemeriksaan'] ?? 'Belum Mengirim')) ?: 'Belum Mengirim';
        $sudahKirim = isStatusSudahKirim($r);
        $sudahDijadwalkan = (!empty($r['nama_tim']) && !empty($r['jadwal_pemeriksaan'])) || in_array($st, ['Dijadwalkan', 'Sudah Diperiksa'], true);

        if (($r['notaris_aktif'] === null || (int)$r['notaris_aktif'] === 1) && $sudahKirim && !$sudahDijadwalkan) {
            $notarisSudahKirimList[] = ['id_notaris' => (int)$r['id_notaris'], 'nama' => (string)$r['nama_notaris'], 'status' => $st];
        }
        if (($filterStatusKirim === 'belum_mengirim' && $sudahKirim) || ($filterStatusKirim === 'sudah_mengirim' && !$sudahKirim)) continue;
        if ($kw !== '' && mb_strpos(mb_strtolower("{$r['nama_notaris']} {$namaKedudukan} {$r['nama_tim']} {$st}", 'UTF-8'), $kw, 0, 'UTF-8') === false) continue;
        $r['status_clean'] = $st;
        $r['is_terkirim']  = $sudahKirim ? 1 : 0;
        $filteredRekap[] = $r;
    }
    usort($filteredRekap, static fn($a, $b) => ($b['is_terkirim'] <=> $a['is_terkirim']) ?: strcasecmp((string)$a['nama_notaris'], (string)$b['nama_notaris']));
}

$baseQuery = array_filter(['tab' => $activeMainTab, 'subpill' => $activeSubPill, 'tahun' => $filterTahun, 'status_kirim' => $filterStatusKirim, 'q' => $searchQuery ?: null], static fn($v) => $v !== null);
$pgHasil   = paginateArr($filteredRekap, (int)($_GET['p_hasil'] ?? 1));
$pgTim     = paginateArr($timList, (int)($_GET['p_tim'] ?? 1));
$pgSk      = paginateArr($skList, (int)($_GET['p_sk'] ?? 1));
$latestSk  = $skList[0] ?? null;
?>
<style>
.mpd-wrap{background:#F0F4F8!important;font-family:'Segoe UI',Roboto,Arial,sans-serif;color:#1E293B}
.mpd-hero{background:linear-gradient(135deg,#0B2447,#19376D);color:#fff;padding:18px 22px;border-radius:8px;margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;box-shadow:0 4px 12px rgba(11,36,71,.14)}
.mpd-hero h2{margin:0;font-size:19px;font-weight:700}.mpd-badge-top{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);padding:5px 12px;border-radius:20px;font-size:12.5px;font-weight:600}
.mpd-filter{background:#fff;padding:14px 18px;border-radius:8px;border:1px solid #DCE4EC;margin-bottom:16px;display:flex;flex-wrap:wrap;align-items:flex-end;gap:12px}
.mpd-fg{display:flex;flex-direction:column;gap:4px}.mpd-fg label{font-size:12px;font-weight:600;color:#475569;margin:0}
.mpd-ctrl{height:36px!important;padding:6px 12px!important;font-size:13.5px!important;border-radius:6px!important;border:1px solid #CBD5E1!important;box-sizing:border-box!important}
.mpd-ctrl:focus{border-color:#2563EB!important;box-shadow:0 0 0 3px rgba(37,99,235,.12)!important;outline:none}
.mpd-ctrl:disabled{background:#E2E8F0!important;color:#334155!important;font-weight:700;cursor:not-allowed}
.mpd-tabs>li>a{font-weight:600;font-size:13.5px;color:#475569;padding:10px 16px;border-radius:6px 6px 0 0}
.mpd-tabs>li.active>a,.mpd-tabs>li.active>a:hover,.mpd-tabs>li.active>a:focus{background:#fff;color:#1D4ED8;border:1px solid #DCE4EC;border-bottom-color:#fff}
.mpd-card{background:#fff;padding:20px;border:1px solid #DCE4EC;border-top:none;border-radius:0 0 8px 8px}
.mpd-pills{background:#F1F5F9;padding:4px;border-radius:8px;display:inline-flex;gap:4px;margin-bottom:18px}
.mpd-pills>li>a{border-radius:6px!important;padding:8px 15px!important;font-size:13px;font-weight:600;color:#475569}
.mpd-pills>li.active>a,.mpd-pills>li.active>a:hover,.mpd-pills>li.active>a:focus{background:#1D4ED8!important;color:#fff!important}
.mpd-alert-warn{background:#FFFBEB;border:1px solid #F59E0B;border-left:4px solid #D97706;color:#92400E;padding:12px 16px;border-radius:6px;margin-bottom:16px}
.mpd-box{background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:18px}
.mpd-tbl th{background:#F8FAFC!important;color:#334155!important;font-size:12px;text-transform:uppercase;border-bottom:2px solid #DCE4EC!important;padding:10px!important}
.mpd-tbl td{padding:10px!important;vertical-align:middle!important;font-size:13px}
.mpd-st{padding:4px 10px;border-radius:12px;font-size:11.5px;font-weight:600;display:inline-block}
.st-ok{background:#DCFCE7;color:#166534}.st-warn{background:#FEF3C7;color:#92400E}.st-info{background:#DBEAFE;color:#1E40AF}.st-err{background:#FEE2E2;color:#991B1B}
.mpd-pg{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-top:12px;padding-top:10px;border-top:1px solid #E2E8F0}
.mpd-doc-preview{background:#fff;border:1px solid #CBD5E1;border-radius:8px;padding:24px;margin-top:18px;box-shadow:0 2px 8px rgba(0,0,0,.04)}
.mpd-doc-kop{text-align:center;border-bottom:2px solid #0F172A;padding-bottom:10px;margin-bottom:16px}
.mpd-ttd-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin-top:20px;text-align:center}
.mpd-ttd-box{border:1px dashed #CBD5E1;border-radius:6px;padding:10px;background:#F8FAFC}
.mpd-yn-group{display:flex;gap:8px;margin-bottom:8px}
.mpd-yn-opt{flex:1;display:flex;align-items:center;justify-content:center;gap:6px;padding:6px 10px;border:1px solid #CBD5E1;border-radius:6px;background:#fff;cursor:pointer;font-weight:600;font-size:13px;margin:0;user-select:none;transition:all .15s}
.mpd-yn-opt input[type="radio"]{margin:0;cursor:pointer}
.mpd-yn-opt.active-ya{background:#DCFCE7;border-color:#16A34A;color:#166534}
.mpd-yn-opt.active-tidak{background:#FEE2E2;border-color:#DC2626;color:#991B1B}
.mpd-autosave-pill{background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.35);padding:3px 10px;border-radius:14px;font-size:12px;font-weight:600}
#mpdLoader{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:99999;display:none;align-items:center;justify-content:center;flex-direction:column;color:#fff}
.mpd-spin{width:46px;height:46px;border:4px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:mpdSpin .75s linear infinite;margin-bottom:10px}
@keyframes mpdSpin{to{transform:rotate(360deg)}}
@media print{.no-print{display:none!important}.mpd-doc-preview{border:none;box-shadow:none;padding:0}}
</style>

<div id="mpdLoader"><div class="mpd-spin"></div><div style="font-weight:600;font-size:14px;">Memproses data, mohon tunggu...</div></div>

<div id="page-wrapper" class="mpd-wrap"><div id="page-inner">
    <div class="mpd-hero no-print">
        <div><h2>Pemeriksaan Protokol Notaris — MPD <?=e($namaKedudukan)?></h2><div style="font-size:12.5px;color:#CBD5E1;margin-top:3px;">Penjadwalan, Tim Pemeriksa, SK Penetapan, & Berita Acara Pemeriksaan</div></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;"><span class="mpd-badge-top">Wilayah #<?=$idKedudukan?>: <?=e($namaKedudukan)?></span><span class="mpd-badge-top">Total Bobot Aktif: <?=number_format($totalMaxBobot, 2)?></span></div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?=e($flash['type'] ?? 'info')?> alert-dismissible no-print" style="border-radius:6px;"><button type="button" class="close" data-dismiss="alert">×</button><?=e($flash['msg'] ?? '')?></div>
    <?php endif; ?>

    <?php if ($detailPeriksa):
        $timBap       = $detailPeriksa['nama_tim'] ?: 'Tim 1';
        $tahunBap     = (int)($detailPeriksa['tahun'] ?? $filterTahun);
        $anggotaBap   = $timByNama[$timBap] ?? [];
        $noBapPeriksa = trim((string)($detailPeriksa['nomor_bap'] ?? '')) ?: $autoNoBapNext;
        $skPeriksa    = $latestSk;
        foreach ($skList as $skRow) {
            if ((int)$skRow['tahun'] === $tahunBap) { $skPeriksa = $skRow; break; }
        }
        $noSkPeriksa           = trim((string)($skPeriksa['nomor_sk'] ?? '')) ?: $autoNoSkNext;
        $statusPeriksaSekarang = trim((string)($detailPeriksa['status_pemeriksaan'] ?? 'Dijadwalkan'));
        $urlDownloadBapPeriksa = ($url ?? '../') . 'act/pemeriksaan-protokol_proses.php?aksi=cetak_bap&id_pemeriksaan=' . (int)$detailPeriksa['id_pemeriksaan'];
    ?>
        <div class="panel panel-primary" style="border-radius:8px;overflow:hidden;">
            <div class="panel-heading no-print" style="background:#0B2447;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                <strong>Berita Acara & Penilaian Protokol: <?=e($detailPeriksa['nama_notaris'])?> (Tahun <?=$tahunBap?>)</strong>
                <div style="display:flex;gap:8px;">
                    <a href="<?=e($urlDownloadBapPeriksa)?>" target="_blank" class="btn btn-xs btn-success">Download BAP</a>
                    <a href="<?=e($backUrl)?>" class="btn btn-xs btn-default" onclick="showLoader()">← Batal & Kembali</a>
                </div>
            </div>
            <div class="panel-body">
                <div class="alert no-print" style="position:sticky;top:0;z-index:20;background:#1D4ED8;color:#fff;font-weight:700;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;border-radius:6px;">
                    <div>
                        <span>Skor Pemeriksaan (Maks. <?=e($totalMaxBobot)?>)</span>
                        <span id="autosave_status" class="mpd-autosave-pill" style="margin-left:10px;">Autosave Aktif</span>
                    </div>
                    <span id="total_nilai_label"><?=e($initialTotal)?> / <?=e($totalMaxBobot)?> · <?=e($initialPredikat)?></span>
                </div>

                <div class="mpd-doc-preview" id="previewBapPeriksa">
                    <div class="mpd-doc-kop">
                        <div style="font-weight:800;font-size:15px;">MAJELIS PENGAWAS DAERAH NOTARIS <?=e(strtoupper($namaKedudukan))?></div>
                        <div style="font-size:12px;">KANTOR WILAYAH KEMENTERIAN HUKUM SULAWESI SELATAN</div>
                        <div style="font-size:13.5px;font-weight:700;margin-top:4px;">BERITA ACARA PEMERIKSAAN PROTOKOL NOTARIS</div>
                        <div style="font-size:12.5px;margin-top:2px;">NOMOR: <strong id="bap_no_display"><?=e($noBapPeriksa)?></strong></div>
                    </div>

                    <p style="font-size:13px;line-height:1.65;">
                        Pada jadwal/tanggal <strong><?=e($detailPeriksa['jadwal_pemeriksaan'] ?: date('Y-m-d H:i'))?></strong>, kami Tim Pemeriksa (<strong><?=e($timBap)?></strong>: <?=e($anggotaBap ? implode(', ', $anggotaBap) : '-')?>) berdasarkan Penetapan Ketua MPDN <?=e($namaKedudukan)?> Nomor: <strong><?=e($noSkPeriksa)?></strong>, melaksanakan Pemeriksaan Protokol Notaris tahun <strong><?=$tahunBap?></strong> terhadap <strong><?=e($detailPeriksa['nama_notaris'])?></strong> (Status: <strong><?=e($statusPeriksaSekarang)?></strong>).
                    </p>

                    <div style="font-weight:700;font-size:13px;margin:12px 0 6px 0;">Isian Hasil Pemeriksaan Protokol:</div>
                    <table class="table table-bordered mpd-tbl" style="margin-bottom:14px;">
                        <thead><tr><th style="width:45px;">No</th><th>Kegiatan / Item Pemeriksaan</th><th style="width:110px;">Field</th><th style="width:75px;">Pilihan</th><th style="width:95px;">Nilai</th><th>Catatan Pemeriksaan</th></tr></thead>
                        <tbody>
                        <?php foreach ($bobotItems as $it):
                            $kode = $it['kode_item'];
                            $inf  = $initialSkorItems[$kode] ?? ['auto' => ['nilai_field' => ''], 'pilihan' => 'Tidak', 'val' => 0, 'catatan' => ''];
                        ?>
                            <tr>
                                <td><?=e($it['no_urut'])?></td>
                                <td><strong><?=e($it['nama_kegiatan'])?></strong> <small class="text-muted">(<?=e($it['kelompok'])?>)</small></td>
                                <td><code><?=e($inf['auto']['nilai_field'] !== '' ? $inf['auto']['nilai_field'] : '-')?></code></td>
                                <td><strong id="bap_pil_<?=e($kode)?>"><?=e($inf['pilihan'])?></strong></td>
                                <td><span id="bap_val_<?=e($kode)?>"><?=e($inf['val'])?></span> / <?=e($it['max_bobot'])?></td>
                                <td id="bap_cat_<?=e($kode)?>"><?=e($inf['catatan'] !== '' ? $inf['catatan'] : '-')?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <table class="table table-bordered mpd-tbl" style="margin-bottom:14px;">
                        <tr><th style="width:220px;">Total Nilai & Predikat</th><td id="bap_total_row"><strong><?=e($initialTotal)?> / <?=e($totalMaxBobot)?></strong> (<?=e($initialPredikat)?>)</td></tr>
                        <tr><th>Jumlah Temuan</th><td id="bap_temuan_row"><?=(int)($detailPeriksa['jumlah_temuan'] ?? 0)?></td></tr>
                        <tr><th>Batas Hari Perbaikan (1–15 Hari Kerja)</th><td id="bap_batas_row"><?=!empty($detailPeriksa['batas_hari_perbaikan']) ? e($detailPeriksa['batas_hari_perbaikan']) . ' Hari Kerja' : '-'?></td></tr>
                        <tr><th>Sanksi / Reward</th><td id="bap_sanksi_row"><?=e($detailPeriksa['sanksi_pernah_dijatuhkan'] ?: '-')?></td></tr>
                        <tr><th>Kesimpulan Pemeriksaan</th><td id="bap_hasil_row"><?=nl2br(e($detailPeriksa['hasil_pemeriksaan_umum'] ?: '-'))?></td></tr>
                        <tr><th>Hal Perlu Perbaikan</th><td id="bap_perbaikan_row"><?=nl2br(e($detailPeriksa['hal_perlu_perbaikan'] ?: '-'))?></td></tr>
                        <tr><th>Saran Pemeriksa</th><td id="bap_saran_row"><?=nl2br(e($detailPeriksa['saran_pemeriksa'] ?: '-'))?></td></tr>
                    </table>

                    <div class="mpd-ttd-grid">
                        <?php foreach ($timList as $tm): if (($tm['nama_tim'] ?: 'Tim 1') !== $timBap) continue; ?>
                            <div class="mpd-ttd-box">
                                <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;"><?=e($tm['jabatan'])?> TIM PEMERIKSA</div>
                                <div style="height:54px;display:flex;align-items:center;justify-content:center;margin:6px 0;">
                                    <?php if (!empty($tm['ttd_file'])): ?><img src="<?=e(($url ?? '../') . $tm['ttd_file'])?>" style="max-height:50px;">
                                    <?php else: ?><span class="text-muted" style="font-size:11px;">(Belum ada TTD)</span><?php endif; ?>
                                </div>
                                <div style="font-size:12.5px;font-weight:700;border-top:1px solid #94A3B8;padding-top:4px;"><?=e($tm['nama_pemeriksa'])?></div>
                            </div>
                        <?php endforeach; ?>
                        <div class="mpd-ttd-box">
                            <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;">NOTARIS DIPERIKSA</div>
                            <div style="height:54px;display:flex;align-items:center;justify-content:center;margin:6px 0;font-size:11px;color:#64748B;">Tanda Tangan Notaris</div>
                            <div style="font-size:12.5px;font-weight:700;border-top:1px solid #94A3B8;padding-top:4px;"><?=e($detailPeriksa['nama_notaris'])?></div>
                        </div>
                    </div>
                </div>

                <div class="panel panel-default no-print" style="margin-top:16px;"><div class="panel-heading"><strong>Tautan Video Notaris</strong></div><div class="panel-body">
                    <?php foreach ([1, 2, 3] as $idx): $lk = $detailPeriksa['link_video_' . $idx] ?? ''; ?>
                        <div>Video <?=$idx?>: <?=$lk ? '<a href="'.e($lk).'" target="_blank">'.e($lk).'</a>' : '<span class="text-muted">Belum ada tautan</span>'?></div>
                    <?php endforeach; ?>
                </div></div>

                <form method="POST" id="formPenilaianMpd" class="no-print" onsubmit="handleFinalSubmit()">
                    <input type="hidden" name="aksi" value="simpan_penilaian_mpd">
                    <input type="hidden" name="id_pemeriksaan" id="periksa_id_val" value="<?=(int)$detailPeriksa['id_pemeriksaan']?>">
                    <input type="hidden" name="tahun" value="<?=(int)$detailPeriksa['tahun']?>">

                    <div class="form-group">
                        <label>Nomor BAP (Otomatis / Dapat Disesuaikan)</label>
                        <input type="text" name="nomor_bap" id="input_nomor_bap" class="form-control mpd-ctrl autosave-watch" style="max-width:360px;" value="<?=e($noBapPeriksa)?>">
                    </div>

                    <?php foreach ($bobotItems as $it):
                        $kode = $it['kode_item']; $maxB = (float)$it['max_bobot'];
                        $auto = $initialSkorItems[$kode]['auto']; $pilihan = $initialSkorItems[$kode]['pilihan'];
                        $skorNow = $initialSkorItems[$kode]['val']; $catNow = $initialSkorItems[$kode]['catatan'];
                        $autoPil = ((float)$auto['skor_otomatis'] > 0) ? 'Ya' : 'Tidak';
                    ?>
                        <div class="panel panel-default">
                            <div class="panel-heading"><strong><?=e($it['no_urut'])?>. <?=e($it['nama_kegiatan'])?></strong> <small class="text-muted">(<?=e($it['kelompok'])?>)</small></div>
                            <div class="panel-body"><div class="row">
                                <div class="col-md-8">
                                    <div class="well well-sm" style="margin-bottom:8px;">
                                        <strong>Field (<code><?=e($it['field_pemeriksaan'])?></code>):</strong> <?=e($auto['nilai_field'] !== '' ? $auto['nilai_field'] : '-')?><br>
                                        <strong>Opsi Cocok:</strong> <?=e($auto['keterangan_match'])?> <span class="label label-primary">Rekomendasi DB: <?=e($autoPil)?> (Skor: <?=e($auto['skor_otomatis'])?>)</span>
                                    </div>
                                    <textarea name="catatan_item[<?=e($kode)?>]" data-kode-cat="<?=e($kode)?>" class="form-control autosave-watch" rows="2" placeholder="Catatan pemeriksaan..."><?=e($catNow)?></textarea>
                                </div>
                                <div class="col-md-4">
                                    <label>Hasil Pemeriksaan Item</label>
                                    <div class="mpd-yn-group" data-kode="<?=e($kode)?>" data-max="<?=e($maxB)?>">
                                        <label class="mpd-yn-opt <?=$pilihan === 'Ya' ? 'active-ya' : ''?>"><input type="radio" name="pilihan_item[<?=e($kode)?>]" value="Ya" <?=$pilihan === 'Ya' ? 'checked' : ''?> onchange="pilihYaTidak('<?=e($kode)?>', 'Ya', <?=$maxB?>)"> Ya</label>
                                        <label class="mpd-yn-opt <?=$pilihan === 'Tidak' ? 'active-tidak' : ''?>"><input type="radio" name="pilihan_item[<?=e($kode)?>]" value="Tidak" <?=$pilihan === 'Tidak' ? 'checked' : ''?> onchange="pilihYaTidak('<?=e($kode)?>', 'Tidak', <?=$maxB?>)"> Tidak</label>
                                    </div>
                                    <label style="font-size:12px;color:#475569;">Skor Otomatis (Terkunci / Maks. <?=e($maxB)?>)</label>
                                    <input type="number" id="skor_disp_<?=e($kode)?>" class="form-control mpd-ctrl bobot-input" step="0.01" value="<?=e($skorNow)?>" disabled readonly>
                                    <button type="button" class="btn btn-xs btn-default" style="margin-top:6px;" onclick="pilihYaTidak('<?=e($kode)?>', '<?=$autoPil?>', <?=$maxB?>)">Sesuaikan Rekomendasi DB (<?=$autoPil?>)</button>
                                </div>
                            </div></div>
                        </div>
                    <?php endforeach; ?>

                    <div class="row">
                        <div class="col-md-4"><div class="form-group"><label>Jumlah Temuan</label><input type="number" name="jumlah_temuan" class="form-control mpd-ctrl autosave-watch" min="0" value="<?=(int)($detailPeriksa['jumlah_temuan'] ?? 0)?>"></div></div>
                        <div class="col-md-4"><div class="form-group"><label>Batas Perbaikan (1–15 Hari Kerja)</label><input type="number" name="batas_hari_perbaikan" class="form-control mpd-ctrl autosave-watch" min="1" max="15" value="<?=e($detailPeriksa['batas_hari_perbaikan'] ?? '')?>"></div></div>
                        <div class="col-md-4"><div class="form-group"><label>Sanksi / Reward</label><input type="text" name="sanksi_pernah_dijatuhkan" class="form-control mpd-ctrl autosave-watch" value="<?=e($detailPeriksa['sanksi_pernah_dijatuhkan'] ?? '')?>"></div></div>
                    </div>
                    <div class="form-group"><label>Kesimpulan Pemeriksaan</label><textarea name="hasil_pemeriksaan_umum" class="form-control autosave-watch" rows="2" required><?=e($detailPeriksa['hasil_pemeriksaan_umum'] ?? '')?></textarea></div>
                    <div class="form-group"><label>Hal-Hal yang Perlu Dilakukan Perbaikan</label><textarea name="hal_perlu_perbaikan" class="form-control autosave-watch" rows="2"><?=e($detailPeriksa['hal_perlu_perbaikan'] ?? '')?></textarea></div>
                    <div class="form-group"><label>Saran - Saran</label><textarea name="saran_pemeriksa" class="form-control autosave-watch" rows="2"><?=e($detailPeriksa['saran_pemeriksa'] ?? '')?></textarea></div>

                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary">Simpan Final Hasil Pemeriksaan</button>
                        <button type="button" class="btn btn-info" onclick="triggerAutosaveNow()">Simpan Draf Sekarang</button>
                        <a href="<?=e($urlDownloadBapPeriksa)?>" target="_blank" class="btn btn-success">Download BAP</a>
                        <a href="<?=e($backUrl)?>" class="btn btn-default" onclick="showLoader()">Kembali</a>
                    </div>
                </form>
            </div>
        </div>
    <?php else: ?>
        <form method="GET" class="mpd-filter no-print" onsubmit="showLoader()">
            <input type="hidden" name="tab" value="<?=e($activeMainTab)?>"><input type="hidden" name="subpill" value="<?=e($activeSubPill)?>">
            <div class="mpd-fg"><label>Tahun</label><input type="number" name="tahun" class="form-control mpd-ctrl" style="width:105px;" value="<?=$filterTahun?>" min="2015" max="2099"></div>
            <div class="mpd-fg"><label>Status Pengiriman</label><select name="status_kirim" class="form-control mpd-ctrl" style="width:185px;">
                <option value="semua" <?=$filterStatusKirim === 'semua' ? 'selected' : ''?>>Semua Status</option>
                <option value="sudah_mengirim" <?=$filterStatusKirim === 'sudah_mengirim' ? 'selected' : ''?>>Sudah Mengirim</option>
                <option value="belum_mengirim" <?=$filterStatusKirim === 'belum_mengirim' ? 'selected' : ''?>>Belum Mengirim</option>
            </select></div>
            <div class="mpd-fg"><label>Pencarian</label><input type="text" name="q" class="form-control mpd-ctrl" style="width:240px;" placeholder="Nama notaris / tim..." value="<?=e($searchQuery)?>"></div>
            <div style="display:flex;gap:8px;"><button type="submit" class="btn btn-primary">Filter</button><a href="?tab=<?=e($activeMainTab)?>&subpill=<?=e($activeSubPill)?>&tahun=<?=$filterTahun?>" class="btn btn-default" onclick="showLoader()">Reset</a></div>
        </form>

        <ul class="nav nav-tabs mpd-tabs no-print" role="tablist">
            <li class="<?=$activeMainTab === 'sub_pemeriksaan' ? 'active' : ''?>"><a href="#sub_pemeriksaan" data-toggle="tab" onclick="syncTab('sub_pemeriksaan')">Pemeriksaan Notaris</a></li>
            <li class="<?=$activeMainTab === 'sub_tim' ? 'active' : ''?>"><a href="#sub_tim" data-toggle="tab" onclick="syncTab('sub_tim')">Tim Pemeriksa <span class="badge"><?=$prasyarat['jml_tim']?></span></a></li>
            <li class="<?=$activeMainTab === 'sub_sk' ? 'active' : ''?>"><a href="#sub_sk" data-toggle="tab" onclick="syncTab('sub_sk')">SK Penetapan Tim <span class="badge"><?=$prasyarat['jml_sk']?></span></a></li>
        </ul>

        <div class="tab-content mpd-card">
            <div class="tab-pane fade <?=$activeMainTab === 'sub_pemeriksaan' ? 'in active' : ''?>" id="sub_pemeriksaan">
                <?php if (!$prasyarat['siap']): ?>
                    <div class="mpd-alert-warn no-print">
                        <strong>Prasyarat Pemeriksaan Belum Lengkap:</strong>
                        <?php if (!$prasyarat['has_tim']): ?><span>Tim Pemeriksa belum dibuat.</span><?php endif; ?>
                        <?php if (!$prasyarat['has_sk']): ?><span>SK Penetapan Tim tahun <?=$filterTahun?> belum dibuat.</span><?php endif; ?>
                        <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;">
                            <?php if (!$prasyarat['has_tim']): ?><a href="?tab=sub_tim&tahun=<?=$filterTahun?>" class="btn btn-warning btn-xs" onclick="showLoader()">+ Tambah Tim Pemeriksa</a><?php endif; ?>
                            <?php if (!$prasyarat['has_sk']): ?><a href="?tab=sub_sk&tahun=<?=$filterTahun?>" class="btn btn-warning btn-xs" onclick="showLoader()">+ Buat SK Penetapan Tim</a><?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <ul class="nav nav-pills mpd-pills no-print">
                    <li class="<?=$activeSubPill === 'mulai' ? 'active' : ''?>"><a href="#pill_mulai_mpd" data-toggle="pill" onclick="syncSubPill('mulai')">+ Mulai Pemeriksaan Protokol</a></li>
                    <li class="<?=$activeSubPill === 'hasil' ? 'active' : ''?>"><a href="#pill_hasil_mpd" data-toggle="pill" onclick="syncSubPill('hasil')">Daftar & Hasil Pemeriksaan <span class="badge"><?=count($filteredRekap)?></span></a></li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade <?=$activeSubPill === 'mulai' ? 'in active' : ''?>" id="pill_mulai_mpd">
                        <div class="mpd-box">
                            <form method="POST" onsubmit="showLoader()">
                                <input type="hidden" name="aksi" value="jadwalkan_pemeriksaan"><input type="hidden" name="tahun" value="<?=$filterTahun?>">
                                <div class="row">
                                    <div class="col-md-5"><div class="form-group"><label>Nomor BAP (Otomatis)</label><input type="text" name="nomor_bap" class="form-control mpd-ctrl" value="<?=e($autoNoBapNext)?>" <?=!$prasyarat['siap'] ? 'disabled' : ''?>></div></div>
                                    <div class="col-md-3"><div class="form-group"><label>Tim Pemeriksa</label><select name="nama_tim" id="pilih_tim_jadwal" class="form-control mpd-ctrl" onchange="tampilAnggotaTim()" <?=!$prasyarat['siap'] ? 'disabled' : ''?> required><option value="Tim 1">Tim 1</option><option value="Tim 2">Tim 2</option><option value="Tim 3">Tim 3</option></select></div></div>
                                    <div class="col-md-4"><div class="form-group"><label>Tanggal & Jam Pemeriksaan</label><input type="datetime-local" name="jadwal_pemeriksaan" class="form-control mpd-ctrl" <?=!$prasyarat['siap'] ? 'disabled' : ''?> required></div></div>
                                </div>
                                <div id="info_anggota_tim" style="padding:8px 12px;background:#EFF6FF;border:1px solid #BFDBFE;border-radius:6px;font-size:12.5px;color:#1E40AF;margin-bottom:14px;"></div>
                                <div class="form-group">
                                    <label>Pilih Notaris yang Sudah Mengirim (<?=e($namaKedudukan)?>)</label>
                                    <?php if (empty($notarisSudahKirimList)): ?>
                                        <div class="alert alert-info" style="margin:0;padding:10px;">Belum ada notaris yang <strong>sudah mengirim</strong> protokol (atau seluruh pengirim sudah dijadwalkan) pada tahun <?=$filterTahun?>.</div>
                                    <?php else: ?>
                                        <select name="id_notaris" class="form-control mpd-ctrl" style="width:100%;" <?=!$prasyarat['siap'] ? 'disabled' : ''?> required>
                                            <option value="">-- Pilih Notaris Sudah Mengirim (<?=count($notarisSudahKirimList)?> Tersedia) --</option>
                                            <?php foreach ($notarisSudahKirimList as $na): ?><option value="<?=(int)$na['id_notaris']?>"><?=e($na['nama'])?> (<?=e($na['status'])?>)</option><?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                </div>
                                <div style="display:flex;gap:10px;flex-wrap:wrap;padding-top:10px;border-top:1px solid #E2E8F0;">
                                    <button type="submit" class="btn btn-success" <?=(!$prasyarat['siap'] || empty($notarisSudahKirimList)) ? 'disabled' : ''?>>Simpan Jadwal Pemeriksaan</button>
                                    <a href="<?=e($url ?? '../')?>act/pemeriksaan-protokol_proses.php?aksi=cetak_jadwal&id_kedudukan=<?=$idKedudukan?>&tahun=<?=$filterTahun?>" target="_blank" class="btn btn-default">Lihat Jadwal Pemeriksaan Berkala Protokol Notaris</a>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="tab-pane fade <?=$activeSubPill === 'hasil' ? 'in active' : ''?>" id="pill_hasil_mpd">
                        <div class="table-responsive"><table class="table table-bordered table-striped mpd-tbl">
                            <thead><tr><th style="width:45px;">No</th><th>Notaris</th><th>Nilai</th><th>Tim & Jadwal</th><th style="width:75px;">Tahun</th><th style="width:145px;">Status</th><th style="width:205px;">Aksi</th></tr></thead>
                            <tbody>
                            <?php if (empty($pgHasil['items'])): ?><tr><td colspan="7" class="text-center text-muted">Tidak ada data pemeriksaan.</td></tr>
                            <?php else: $no = $pgHasil['from']; foreach ($pgHasil['items'] as $r):
                                $st = $r['status_clean'];
                                $cls = match ($st) { 'Sudah Diperiksa' => 'st-ok', 'Terkirim', 'Dijadwalkan' => 'st-warn', 'Perlu Koreksi' => 'st-info', default => 'st-err' };
                                $periksaUrl = '?' . http_build_query(array_merge($baseQuery, ['tab' => 'sub_pemeriksaan', 'subpill' => 'hasil', 'periksa_id' => (int)$r['id_pemeriksaan']]));
                            ?>
                                <tr>
                                    <td><?=$no++?></td><td><strong><?=e($r['nama_notaris'])?></strong></td>
                                    <td><?=($r['total_nilai'] !== null && ($st === 'Sudah Diperiksa' || (float)$r['total_nilai'] > 0)) ? '<strong>'.e($r['total_nilai']).'</strong> ('.e($r['predikat_nilai'] ?? predikatSiemon((float)$r['total_nilai'])).')' : '<span class="text-muted">Belum Ada Nilai</span>'?></td>
                                    <td><strong><?=e($r['nama_tim'] ?? '-')?></strong><br><small class="text-muted"><?=e($r['jadwal_pemeriksaan'] ?? 'Belum dijadwalkan')?></small></td>
                                    <td><?=e($r['tahun'] ?? $filterTahun)?></td>
                                    <td><span class="mpd-st <?=$cls?>"><?=e($st)?></span></td>
                                    <td style="white-space:nowrap;">
                                        <?php if (!empty($r['id_pemeriksaan'])): ?>
                                            <?php if ($prasyarat['siap']): ?><a href="<?=e($periksaUrl)?>" class="btn btn-xs btn-primary" onclick="showLoader()">Periksa</a>
                                            <?php else: ?><button type="button" class="btn btn-xs btn-default" disabled>Periksa</button><?php endif; ?>
                                            <button type="button" class="btn btn-xs btn-danger" onclick="kirimKoreksi(<?=(int)$r['id_pemeriksaan']?>)">Koreksi</button>
                                            <?php if ($st === 'Sudah Diperiksa'): ?><a href="<?=e($url ?? '../')?>act/pemeriksaan-protokol_proses.php?aksi=cetak_bap&id_pemeriksaan=<?=(int)$r['id_pemeriksaan']?>" target="_blank" class="btn btn-xs btn-success">Download</a><?php endif; ?>
                                        <?php else: ?><span class="text-muted">Belum Terjadwal / Belum Dikirim</span><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table></div>
                        <?=renderPgNav($pgHasil, 'p_hasil', array_merge($baseQuery, ['subpill' => 'hasil']))?>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade <?=$activeMainTab === 'sub_tim' ? 'in active' : ''?>" id="sub_tim">
                <div style="margin-bottom:12px;"><button type="button" class="btn btn-primary btn-sm" onclick="bukaModalTim(null)">+ Tambah Pemeriksa</button></div>
                <div class="table-responsive"><table class="table table-bordered table-striped mpd-tbl">
                    <thead><tr><th>Wilayah</th><th>Tim</th><th>Nama Pemeriksa</th><th>Unsur</th><th>Jabatan</th><th>TTD</th><th>Aksi</th></tr></thead>
                    <tbody>
                    <?php if (empty($pgTim['items'])): ?><tr><td colspan="7" class="text-center text-muted">Belum ada anggota tim pemeriksa.</td></tr>
                    <?php else: foreach ($pgTim['items'] as $t):
                        $rowTimId = (int)($t['_id_tim'] ?? extractTimId($t, $pkTim));
                        $payloadTim = ['id_tim' => $rowTimId, 'nama_tim' => (string)$t['nama_tim'], 'nama_pemeriksa' => (string)$t['nama_pemeriksa'], 'unsur' => (string)($t['unsur'] ?? ''), 'jabatan' => (string)$t['jabatan'], 'ttd_file' => (string)($t['ttd_file'] ?? '')];
                    ?>
                        <tr>
                            <td><?=e($namaKedudukan)?></td><td><span class="label label-primary"><?=e($t['nama_tim'])?></span></td><td><strong><?=e($t['nama_pemeriksa'])?></strong></td>
                            <td><?=e($t['unsur'] ?? '-')?></td><td><?=e($t['jabatan'])?></td>
                            <td><?=!empty($t['ttd_file']) ? '<img src="'.e(($url ?? '../') . $t['ttd_file']).'" style="max-height:34px;">' : '<span class="text-muted">-</span>'?></td>
                            <td style="white-space:nowrap;">
                                <button type="button" class="btn btn-xs btn-warning" onclick='bukaModalTim(<?=json_encode($payloadTim, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>)'>Edit</button>
                                <form method="POST" action="pemeriksaan_protokol.php?tab=sub_tim" style="display:inline;" onsubmit="if(confirm('Hapus anggota tim ini?')){showLoader();return true;}return false;">
                                    <input type="hidden" name="aksi" value="hapus_tim"><input type="hidden" name="id_tim" value="<?=$rowTimId?>"><button type="submit" class="btn btn-xs btn-danger">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table></div>
                <?=renderPgNav($pgTim, 'p_tim', array_merge($baseQuery, ['tab' => 'sub_tim']))?>
            </div>

            <div class="tab-pane fade <?=$activeMainTab === 'sub_sk' ? 'in active' : ''?>" id="sub_sk">
                <div style="margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap;">
                    <button type="button" class="btn btn-primary btn-sm" onclick="bukaModalSk(null)">+ Buat Surat Keputusan Tim</button>
                    <?php if ($latestSk): ?><button type="button" class="btn btn-default btn-sm" onclick="window.print()">Cetak Preview SK Terbaru</button><?php endif; ?>
                </div>
                <div class="table-responsive"><table class="table table-bordered table-striped mpd-tbl">
                    <thead><tr><th>Tahun</th><th>Nomor SK</th><th>Ketua MPD</th><th>Rapat Persiapan</th><th>Ditetapkan</th><th>Surat Pemberitahuan</th><th>Periode</th><th>Aksi</th></tr></thead>
                    <tbody>
                    <?php if (empty($pgSk['items'])): ?><tr><td colspan="8" class="text-center text-muted">Belum ada SK penetapan tim.</td></tr>
                    <?php else: foreach ($pgSk['items'] as $s): ?>
                        <tr>
                            <td><strong><?=e($s['tahun'])?></strong></td><td><?=e($s['nomor_sk'] ?? '-')?></td><td><strong><?=e($s['nama_ketua_mpd'])?></strong></td>
                            <td><?=e($s['tanggal_rapat_persiapan'] ?? '-')?></td><td><?=e($s['tanggal_ditetapkan'] ?? '-')?></td><td><?=e($s['tanggal_surat_pemberitahuan'] ?? '-')?></td>
                            <td><?=e($s['tanggal_mulai'] ?? '-')?> s/d <?=e($s['tanggal_berakhir'] ?? '-')?></td>
                            <td style="white-space:nowrap;">
                                <button type="button" class="btn btn-xs btn-warning" onclick='bukaModalSk(<?=json_encode($s, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>)'>Edit</button>
                                <form method="POST" action="pemeriksaan_protokol.php?tab=sub_sk" style="display:inline;" onsubmit="if(confirm('Hapus SK ini?')){showLoader();return true;}return false;">
                                    <input type="hidden" name="aksi" value="hapus_sk_tim"><input type="hidden" name="id_sk" value="<?=(int)$s['id_sk']?>"><button type="submit" class="btn btn-xs btn-danger">Hapus</button>
                                </form>
                                <a href="<?=e($url ?? '../')?>act/pemeriksaan-protokol_proses.php?aksi=cetak_sk&id_sk=<?=(int)$s['id_sk']?>" target="_blank" class="btn btn-xs btn-success">Download SK</a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table></div>
                <?=renderPgNav($pgSk, 'p_sk', array_merge($baseQuery, ['tab' => 'sub_sk']))?>

                <?php if ($latestSk):
                    $bulanIndoPrev = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
                    $tglTetapPrev = '-';
                    if (!empty($latestSk['tanggal_ditetapkan'])) {
                        $tsP = strtotime((string)$latestSk['tanggal_ditetapkan']);
                        $tglTetapPrev = $tsP ? (date('d', $tsP) . ' ' . $bulanIndoPrev[(int)date('n', $tsP)] . ' ' . date('Y', $tsP)) : (string)$latestSk['tanggal_ditetapkan'];
                    }
                    $ttdKetuaSk = '';
                    foreach ($timList as $tmItem) {
                        if (!empty($tmItem['ttd_file']) && strcasecmp(trim((string)$tmItem['nama_pemeriksa']), trim((string)$latestSk['nama_ketua_mpd'])) === 0) {
                            $ttdKetuaSk = (string)$tmItem['ttd_file']; break;
                        }
                    }
                    $skTimGroups = [];
                    foreach ($timList as $tmItem) $skTimGroups[trim((string)($tmItem['nama_tim'] ?: 'Tim 1'))][] = $tmItem;
                    $jabOrderSk = ['Ketua' => 1, 'Anggota' => 2, 'Sekretaris' => 3];
                    foreach ($skTimGroups as &$grpMembers) {
                        usort($grpMembers, static fn($a, $b) => (($jabOrderSk[$a['jabatan']] ?? 9) <=> ($jabOrderSk[$b['jabatan']] ?? 9)) ?: strcasecmp((string)$a['nama_pemeriksa'], (string)$b['nama_pemeriksa']));
                    }
                    unset($grpMembers);
                    uksort($skTimGroups, static function ($a, $b) {
                        $na = (int)preg_replace('/\D+/', '', $a); $nb = (int)preg_replace('/\D+/', '', $b);
                        return ($na && $nb) ? ($na <=> $nb) : strcasecmp($a, $b);
                    });
                    $diktumKataPrev = ['Kedua', 'Ketiga', 'Keempat', 'Kelima', 'Keenam'];
                    $hurufMajelisPrev = ['A', 'B', 'C', 'D', 'E'];
                    $wilTitlePrev = ucwords(strtolower($namaKedudukan));
                    $wilUpperPrev = strtoupper($namaKedudukan);
                ?>
                    <div class="mpd-doc-preview" style="font-family:'Times New Roman',Times,serif;color:#000;max-width:820px;margin:20px auto;padding:32px 38px;line-height:1.42;font-size:14px;">
                        <div style="text-align:center;border-bottom:3px double #000;padding-bottom:8px;margin-bottom:16px;">
                            <div style="font-weight:700;font-size:16px;">MAJELIS PENGAWAS NOTARIS REPUBLIK INDONESIA</div>
                            <div style="font-weight:700;font-size:17px;">MAJELIS PENGAWAS DAERAH NOTARIS</div>
                            <div style="font-weight:700;font-size:17px;"><?=e($wilUpperPrev)?></div>
                            <div style="font-size:12.5px;margin-top:2px;">Kantor Wilayah Kementerian Hukum Sulawesi Selatan</div>
                        </div>
                        <div style="text-align:center;font-weight:700;margin-bottom:16px;line-height:1.38;">
                            PENETAPAN KETUA MAJELIS PENGAWAS DAERAH NOTARIS <?=e($wilUpperPrev)?><br>
                            NOMOR : <?=e($latestSk['nomor_sk'] ?? '-')?><br>
                            TENTANG PEMBENTUKAN MAJELIS PEMERIKSA PROTOKOL NOTARIS <?=e($wilUpperPrev)?>
                        </div>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:8px;">
                            <tr><td style="width:120px;vertical-align:top;">Menimbang</td><td style="width:16px;vertical-align:top;">:</td><td style="width:22px;vertical-align:top;">a.</td><td style="text-align:justify;padding-bottom:4px;">bahwa dalam rangka pembinaan dan pengawasan pelaksanaan jabatan Notaris serta pemeriksaan berkala Protokol Notaris di <?=e($wilTitlePrev)?> perlu dibentuk Majelis Pemeriksa Protokol Notaris;</td></tr>
                            <tr><td></td><td></td><td style="vertical-align:top;">b.</td><td style="text-align:justify;padding-bottom:4px;">bahwa berdasarkan Pasal 70 huruf b UU No. 30 Tahun 2004 jo. UU No. 2 Tahun 2014 tentang Jabatan Notaris, MPD berwenang melakukan pemeriksaan Protokol Notaris secara berkala 1 kali dalam 1 tahun;</td></tr>
                            <tr><td></td><td></td><td style="vertical-align:top;">c.</td><td style="text-align:justify;padding-bottom:4px;">bahwa berdasarkan Permenkumham No. 15 Tahun 2020 dan Permenkumham No. 16 Tahun 2021 serta Panduan Pengawasan Notaris Wilayah Sulawesi Selatan, Ketua MPD menunjuk Majelis Pemeriksa Protokol Notaris.</td></tr>
                        </table>
                        <div style="text-align:center;font-weight:700;letter-spacing:3px;margin:12px 0;">M E N E T A P K A N</div>
                        <table style="width:100%;border-collapse:collapse;">
                            <tr><td style="width:120px;vertical-align:top;">Kesatu</td><td style="width:16px;vertical-align:top;">:</td><td style="padding-bottom:6px;">Membentuk Majelis Pemeriksa Protokol Notaris yang terdiri dari 3 orang (1 Ketua, 2 Anggota) dibantu Sekretaris di <?=e($wilTitlePrev)?>;</td></tr>
                            <?php $iT = 0; foreach ($skTimGroups as $tLabel => $mList):
                                $dKata = $diktumKataPrev[$iT] ?? ('Ke-' . ($iT + 2));
                                $mHuruf = $hurufMajelisPrev[$iT] ?? (string)($iT + 1);
                                $cntM = count($mList);
                            ?>
                                <tr>
                                    <td style="vertical-align:top;"><?=e($dKata)?></td>
                                    <td style="vertical-align:top;">:</td>
                                    <td style="padding-bottom:6px;">
                                        Menetapkan Majelis Pemeriksa <?=e($mHuruf)?> (<?=e($tLabel)?>):
                                        <ol style="margin:2px 0 0 0;padding-left:20px;">
                                            <?php foreach ($mList as $idxM => $mItem):
                                                $peran = match (strtolower(trim((string)$mItem['jabatan']))) {
                                                    'ketua' => 'sebagai Ketua Majelis Pemeriksa',
                                                    'sekretaris' => 'sebagai Sekretaris',
                                                    default => 'sebagai Anggota',
                                                };
                                            ?>
                                                <li><?=e($mItem['nama_pemeriksa'])?> <?=$peran?><?=($idxM === $cntM - 1) ? '.' : ';'?></li>
                                            <?php endforeach; ?>
                                        </ol>
                                    </td>
                                </tr>
                            <?php $iT++; endforeach; ?>
                        </table>
                        <div style="display:flex;justify-content:flex-end;margin-top:20px;">
                            <div style="width:300px;">
                                <table style="width:100%;margin-bottom:8px;">
                                    <tr><td style="width:105px;">Ditetapkan di</td><td style="width:12px;">:</td><td><?=e($wilTitlePrev)?></td></tr>
                                    <tr><td>Pada Tanggal</td><td>:</td><td><?=e($tglTetapPrev)?></td></tr>
                                </table>
                                <div style="text-align:center;font-weight:700;line-height:1.3;">MAJELIS PENGAWAS DAERAH NOTARIS<br><?=e($wilUpperPrev)?><br>KETUA</div>
                                <div style="height:72px;display:flex;align-items:center;justify-content:center;margin:4px 0;">
                                    <?php if ($ttdKetuaSk !== ''): ?><img src="<?=e(($url ?? '../') . $ttdKetuaSk)?>" alt="TTD Ketua" style="max-height:68px;max-width:210px;object-fit:contain;">
                                    <?php else: ?><span class="text-danger no-print" style="font-size:11px;">(TTD Ketua belum tersedia)</span><?php endif; ?>
                                </div>
                                <div style="text-align:center;font-weight:700;text-decoration:underline;"><?=e($latestSk['nama_ketua_mpd'])?></div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div></div>

<div class="modal fade" id="modalTim" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" action="pemeriksaan_protokol.php?tab=sub_tim" enctype="multipart/form-data" onsubmit="showLoader()">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal">×</button><h4 class="modal-title" id="modalTimTitle">Tambah Pemeriksa</h4></div>
        <div class="modal-body">
            <input type="hidden" name="aksi" value="simpan_tim"><input type="hidden" name="id_tim" id="tim_id" value="0">
            <div class="form-group"><label>Nama Pemeriksa</label><input type="text" name="nama_pemeriksa" id="tim_nama" class="form-control mpd-ctrl" required></div>
            <div class="row">
                <div class="col-sm-4"><div class="form-group"><label>Tim Pemeriksa</label><select name="nama_tim" id="tim_grup" class="form-control mpd-ctrl" onchange="updateOpsiKetua()"><option value="Tim 1">Tim 1</option><option value="Tim 2">Tim 2</option><option value="Tim 3">Tim 3</option></select></div></div>
                <div class="col-sm-4"><div class="form-group"><label>Unsur</label><select name="unsur" id="tim_unsur" class="form-control mpd-ctrl"><option value="Pemerintah">Pemerintah</option><option value="Notaris">Notaris</option><option value="Akademisi">Akademisi</option><option value="Sekretariat">Sekretariat</option></select></div></div>
                <div class="col-sm-4"><div class="form-group"><label>Jabatan</label><select name="jabatan" id="tim_jabatan" class="form-control mpd-ctrl"><option value="Ketua" id="opt_jab_ketua">Ketua</option><option value="Anggota">Anggota</option><option value="Sekretaris">Sekretaris</option></select></div></div>
            </div>
            <div id="ketua_lock_hint" class="text-warning" style="font-size:12px;margin-bottom:10px;display:none;">* Jabatan Ketua pada tim ini sudah terisi (maksimal 1 Ketua per tim).</div>
            <div class="form-group" style="margin-bottom:0;"><label>Scan Tanda Tangan (.PNG, maks. 500 KB)</label><input type="file" name="ttd_pemeriksa" id="tim_ttd_input" class="form-control" accept="image/png" style="height:auto;padding:6px;"><div id="tim_ttd_info" class="help-block" style="display:none;"></div></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary">Simpan</button></div>
    </form>
</div></div></div>

<div class="modal fade" id="modalSk" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" action="pemeriksaan_protokol.php?tab=sub_sk" onsubmit="if(!cekTtdKetuaSk())return false;showLoader();return true;">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal">×</button><h4 class="modal-title" id="modalSkTitle">Buat Surat Keputusan Tim</h4></div>
        <div class="modal-body">
            <input type="hidden" name="aksi" value="simpan_sk_tim"><input type="hidden" name="id_sk" id="sk_id" value="0">
            <div class="row">
                <div class="col-md-4"><div class="form-group"><label>Tahun</label><input type="number" name="tahun" id="sk_tahun" class="form-control mpd-ctrl" value="<?=$filterTahun?>" required></div></div>
                <div class="col-md-8"><div class="form-group"><label>Nomor SK (Otomatis)</label><input type="text" name="nomor_sk" id="sk_nomor" class="form-control mpd-ctrl" value="<?=e($autoNoSkNext)?>"></div></div>
            </div>
            <div class="form-group">
                <label>Nama Ketua MPD (Otomatis dari Ketua Tim Pemeriksa & Wajib TTD)</label>
                <select name="nama_ketua_mpd" id="sk_ketua" class="form-control mpd-ctrl" onchange="cekTtdKetuaSk()" required>
                    <?php if (empty($ketuaCandidates)): ?><option value="">-- Belum ada anggota berjabatan Ketua di Tim Pemeriksa --</option>
                    <?php else: foreach ($ketuaCandidates as $kc): ?>
                        <option value="<?=e($kc['nama'])?>" data-ttd="<?=e($kc['ttd'])?>"><?=e($kc['nama'])?> (<?=e($kc['tim'])?> — <?=$kc['ttd'] ? 'TTD Tersedia' : 'Belum Ada TTD'?>)</option>
                    <?php endforeach; endif; ?>
                </select>
                <div id="sk_ttd_status" style="margin-top:6px;font-size:12.5px;"></div>
            </div>
            <div class="row">
                <div class="col-md-6"><div class="form-group"><label>Rapat Persiapan (maks. H-7 Surat)</label><input type="date" name="tanggal_rapat_persiapan" id="sk_rapat" class="form-control mpd-ctrl"></div></div>
                <div class="col-md-6"><div class="form-group"><label>Surat Pemberitahuan (maks. H-5 Periksa)</label><input type="date" name="tanggal_surat_pemberitahuan" id="sk_surat" class="form-control mpd-ctrl"></div></div>
            </div>
            <div class="row">
                <div class="col-md-4"><div class="form-group"><label>Ditetapkan</label><input type="date" name="tanggal_ditetapkan" id="sk_tetap" class="form-control mpd-ctrl" required></div></div>
                <div class="col-md-4"><div class="form-group"><label>Mulai</label><input type="date" name="tanggal_mulai" id="sk_mulai" class="form-control mpd-ctrl" required></div></div>
                <div class="col-md-4"><div class="form-group"><label>Berakhir</label><input type="date" name="tanggal_berakhir" id="sk_akhir" class="form-control mpd-ctrl" required></div></div>
            </div>
            <div class="form-group" style="margin-bottom:0;"><label>File SK</label><input type="text" name="file_sk" id="sk_file" class="form-control mpd-ctrl" placeholder="Opsional"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Batal</button><button type="submit" id="btnSimpanSk" class="btn btn-primary">Simpan</button></div>
    </form>
</div></div></div>

<script>
const anggotaTimMap = <?=json_encode($timByNama, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
const ketuaByTimMap = <?=json_encode($ketuaByTim, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
const totalMaxBobotDb = <?=json_encode(round($totalMaxBobot, 2))?>;
const baseUrlApp = <?=json_encode($url ?? '../')?>;
const autoNoSkDefault = <?=json_encode($autoNoSkNext)?>;

function showLoader() { const el = document.getElementById('mpdLoader'); if (el) el.style.display = 'flex'; }
function tampilAnggotaTim() {
    const el = document.getElementById('pilih_tim_jadwal'), box = document.getElementById('info_anggota_tim');
    if (!el || !box) return;
    const list = anggotaTimMap[el.value] || [];
    box.innerHTML = list.length ? '<strong>Susunan Pemeriksa (' + el.value + '):</strong> ' + list.join(', ') : '<span style="color:#B45309;">Belum ada anggota pemeriksa terdaftar untuk ' + el.value + '.</span>';
}
tampilAnggotaTim();
function syncTab(t) { document.querySelectorAll('form[method="GET"] input[name="tab"]').forEach(i => i.value = t); }
function syncSubPill(p) { document.querySelectorAll('form[method="GET"] input[name="subpill"]').forEach(i => i.value = p); }

function syncBapRingkasanLive() {
    const form = document.getElementById('formPenilaianMpd');
    if (!form) return;
    const noBapInp = document.getElementById('input_nomor_bap'), noBapDisp = document.getElementById('bap_no_display');
    if (noBapInp && noBapDisp) noBapDisp.textContent = noBapInp.value.trim() || '-';
    const totLbl = document.getElementById('total_nilai_label'), totRow = document.getElementById('bap_total_row');
    if (totLbl && totRow) totRow.innerHTML = '<strong>' + totLbl.textContent + '</strong>';
    const mapFields = [
        ['jumlah_temuan', 'bap_temuan_row', v => v || '0', false],
        ['batas_hari_perbaikan', 'bap_batas_row', v => v ? (v + ' Hari Kerja') : '-', false],
        ['sanksi_pernah_dijatuhkan', 'bap_sanksi_row', v => v.trim() || '-', false],
        ['hasil_pemeriksaan_umum', 'bap_hasil_row', v => (v.trim() || '-').replace(/\n/g, '<br>'), true],
        ['hal_perlu_perbaikan', 'bap_perbaikan_row', v => (v.trim() || '-').replace(/\n/g, '<br>'), true],
        ['saran_pemeriksa', 'bap_saran_row', v => (v.trim() || '-').replace(/\n/g, '<br>'), true],
    ];
    mapFields.forEach(([n, id, fmt, html]) => {
        const inp = form.querySelector('[name="' + n + '"]'), el = document.getElementById(id);
        if (inp && el) { if (html) el.innerHTML = fmt(inp.value); else el.textContent = fmt(inp.value); }
    });
    form.querySelectorAll('textarea[data-kode-cat]').forEach(ta => {
        const cell = document.getElementById('bap_cat_' + ta.getAttribute('data-kode-cat'));
        if (cell) cell.textContent = ta.value.trim() || '-';
    });
}
function hitungTotalDinamis() {
    let sum = 0;
    document.querySelectorAll('.bobot-input').forEach(inp => { sum += Math.max(0, parseFloat(inp.value) || 0); });
    const b = Math.round(sum * 100) / 100, lbl = document.getElementById('total_nilai_label');
    if (lbl) lbl.textContent = b + ' / ' + totalMaxBobotDb + ' · ' + (b >= 80 ? 'Baik' : (b >= 60 ? 'Cukup' : 'Kurang'));
    syncBapRingkasanLive();
}
function pilihYaTidak(kode, val, maxB) {
    const group = document.querySelector('.mpd-yn-group[data-kode="' + kode + '"]');
    if (group) group.querySelectorAll('input[type="radio"]').forEach(r => {
        r.checked = (r.value === val);
        const lbl = r.closest('.mpd-yn-opt');
        if (lbl) { lbl.classList.remove('active-ya', 'active-tidak'); if (r.checked) lbl.classList.add(val === 'Ya' ? 'active-ya' : 'active-tidak'); }
    });
    const skorFinal = (val === 'Ya') ? maxB : 0;
    const disp = document.getElementById('skor_disp_' + kode); if (disp) disp.value = skorFinal;
    const bapPil = document.getElementById('bap_pil_' + kode); if (bapPil) bapPil.textContent = val;
    const bapVal = document.getElementById('bap_val_' + kode); if (bapVal) bapVal.textContent = skorFinal;
    hitungTotalDinamis();
    scheduleAutosave();
}

let autosaveTimer = null, isAutosaving = false, isFormDirty = false;
function setAutosaveBadge(text, bg) { const el = document.getElementById('autosave_status'); if (el) { el.textContent = text; if (bg) el.style.background = bg; } }
function getBackupStorageKey() { const pid = document.getElementById('periksa_id_val'); return pid ? ('laponot_autosave_periksa_' + pid.value) : null; }
function saveLocalBackup() {
    const form = document.getElementById('formPenilaianMpd'), key = getBackupStorageKey();
    if (!form || !key) return;
    const obj = {}; new FormData(form).forEach((v, k) => { obj[k] = v; });
    try { localStorage.setItem(key, JSON.stringify({ ts: Date.now(), data: obj })); } catch (e) {}
}
function scheduleAutosave() {
    if (!document.getElementById('formPenilaianMpd')) return;
    isFormDirty = true; syncBapRingkasanLive(); saveLocalBackup();
    setAutosaveBadge('Menyimpan perubahan...', 'rgba(245,158,11,.35)');
    clearTimeout(autosaveTimer); autosaveTimer = setTimeout(triggerAutosaveNow, 1200);
}
async function triggerAutosaveNow() {
    const form = document.getElementById('formPenilaianMpd');
    if (!form || isAutosaving) return;
    isAutosaving = true; setAutosaveBadge('Menyimpan draf...', 'rgba(245,158,11,.45)');
    const fd = new FormData(form); fd.set('aksi', 'autosave_penilaian_mpd');
    try {
        const res = await fetch('pemeriksaan_protokol.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();
        if (json && json.ok) {
            isFormDirty = false;
            const key = getBackupStorageKey(); if (key) try { localStorage.removeItem(key); } catch (e) {}
            setAutosaveBadge('Tersimpan otomatis pukul ' + json.saved_at, 'rgba(22,163,74,.45)');
        } else { setAutosaveBadge('Gagal autosave (tersimpan lokal)', 'rgba(220,38,38,.45)'); }
    } catch (err) { setAutosaveBadge('Offline - tersimpan di browser', 'rgba(220,38,38,.45)'); }
    finally { isAutosaving = false; }
}
function handleFinalSubmit() {
    clearTimeout(autosaveTimer); isFormDirty = false;
    const key = getBackupStorageKey(); if (key) try { localStorage.removeItem(key); } catch (e) {}
    showLoader();
}
window.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('formPenilaianMpd'); if (!form) return;
    const key = getBackupStorageKey();
    if (key) {
        try {
            const raw = localStorage.getItem(key);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && parsed.data) {
                    Object.entries(parsed.data).forEach(([name, val]) => {
                        if (name === 'aksi') return;
                        if (name.startsWith('pilihan_item[')) {
                            const kode = name.slice(13, -1);
                            const grp = document.querySelector('.mpd-yn-group[data-kode="' + kode + '"]');
                            pilihYaTidak(kode, val, grp ? parseFloat(grp.getAttribute('data-max') || '0') : 0);
                        } else {
                            const field = form.querySelector('[name="' + CSS.escape(name) + '"]');
                            if (field) field.value = val;
                        }
                    });
                    syncBapRingkasanLive(); triggerAutosaveNow();
                }
            }
        } catch (e) {}
    }
    form.querySelectorAll('.autosave-watch').forEach(el => { el.addEventListener('input', scheduleAutosave); el.addEventListener('change', scheduleAutosave); });
    setInterval(() => { if (isFormDirty && !isAutosaving) triggerAutosaveNow(); }, 45000);
});

function kirimKoreksi(id) {
    const c = prompt("Catatan koreksi untuk pemeriksaan ini:");
    if (!c || !c.trim()) return;
    showLoader();
    const f = Object.assign(document.createElement('form'), { method: 'POST', action: 'pemeriksaan_protokol.php?tab=sub_pemeriksaan&subpill=hasil' });
    [['aksi', 'koreksi_mpd'], ['id_pemeriksaan', id], ['catatan_koreksi', c.trim()]].forEach(([n, v]) => f.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: n, value: v })));
    document.body.appendChild(f); f.submit();
}
function setExactSelect(selId, val, fallback) {
    const sel = document.getElementById(selId); if (!sel) return;
    const target = (val || '').trim();
    const opt = Array.from(sel.options).find(o => o.value.trim() === target) || Array.from(sel.options).find(o => o.value.trim().toLowerCase() === target.toLowerCase());
    sel.value = opt ? opt.value : fallback;
}
function updateOpsiKetua() {
    const tim = document.getElementById('tim_grup').value;
    const curId = parseInt(document.getElementById('tim_id').value || '0', 10);
    const existingKetuaId = parseInt(ketuaByTimMap[tim] || '0', 10);
    const optKetua = document.getElementById('opt_jab_ketua'), jabSel = document.getElementById('tim_jabatan'), hint = document.getElementById('ketua_lock_hint');
    const locked = existingKetuaId > 0 && existingKetuaId !== curId;
    optKetua.disabled = locked; hint.style.display = locked ? 'block' : 'none';
    if (locked && jabSel.value === 'Ketua') jabSel.value = 'Anggota';
}
function bukaModalTim(d = null) {
    const isEdit = !!(d && d.id_tim);
    document.getElementById('modalTimTitle').textContent = isEdit ? 'Edit Pemeriksa' : 'Tambah Pemeriksa';
    document.getElementById('tim_id').value = isEdit ? parseInt(d.id_tim, 10) : 0;
    document.getElementById('tim_nama').value = isEdit ? (d.nama_pemeriksa || '') : '';
    setExactSelect('tim_grup', isEdit ? d.nama_tim : 'Tim 1', 'Tim 1');
    setExactSelect('tim_unsur', isEdit ? d.unsur : 'Pemerintah', 'Pemerintah');
    updateOpsiKetua();
    setExactSelect('tim_jabatan', isEdit ? d.jabatan : 'Anggota', 'Anggota');
    document.getElementById('tim_ttd_input').value = '';
    const info = document.getElementById('tim_ttd_info');
    info.style.display = (isEdit && d.ttd_file) ? 'block' : 'none';
    info.textContent = (isEdit && d.ttd_file) ? 'TTD saat ini sudah tersimpan. Kosongkan jika tidak ingin mengubah.' : '';
    $('#modalTim').modal('show');
}
function cekTtdKetuaSk() {
    const sel = document.getElementById('sk_ketua'), box = document.getElementById('sk_ttd_status'), btn = document.getElementById('btnSimpanSk');
    if (!sel || !box) return false;
    const ttd = sel.options[sel.selectedIndex] ? (sel.options[sel.selectedIndex].getAttribute('data-ttd') || '') : '';
    if (!sel.value) {
        box.innerHTML = '<span class="text-danger">Ketua MPD belum tersedia. Tambahkan anggota berjabatan Ketua di tab Tim Pemeriksa.</span>';
        if (btn) btn.disabled = true; return false;
    }
    if (!ttd) {
        box.innerHTML = '<span class="text-danger"><strong>Perhatian:</strong> Ketua terpilih belum memiliki TTD (.PNG). Unggah TTD pada tab Tim Pemeriksa terlebih dahulu.</span>';
        if (btn) btn.disabled = true; return false;
    }
    box.innerHTML = '<span class="text-success"><strong>TTD Ketua Terverifikasi:</strong></span> <img src="' + baseUrlApp + ttd + '" style="max-height:32px;border:1px solid #CBD5E1;padding:2px;background:#fff;border-radius:4px;">';
    if (btn) btn.disabled = false; return true;
}
function bukaModalSk(d = null) {
    const isEdit = !!(d && d.id_sk);
    document.getElementById('modalSkTitle').textContent = isEdit ? 'Edit Surat Keputusan Tim' : 'Buat Surat Keputusan Tim';
    document.getElementById('sk_id').value = isEdit ? parseInt(d.id_sk, 10) : 0;
    document.getElementById('sk_tahun').value = isEdit && d.tahun ? d.tahun : <?=$filterTahun?>;
    document.getElementById('sk_nomor').value = isEdit && d.nomor_sk ? d.nomor_sk : autoNoSkDefault;
    if (isEdit && d.nama_ketua_mpd) setExactSelect('sk_ketua', d.nama_ketua_mpd, document.getElementById('sk_ketua').value);
    ['sk_rapat:tanggal_rapat_persiapan','sk_surat:tanggal_surat_pemberitahuan','sk_tetap:tanggal_ditetapkan','sk_mulai:tanggal_mulai','sk_akhir:tanggal_berakhir','sk_file:file_sk'].forEach(pair => {
        const [elId, prop] = pair.split(':');
        document.getElementById(elId).value = (isEdit && d[prop]) ? d[prop] : '';
    });
    cekTtdKetuaSk();
    $('#modalSk').modal('show');
}
<?php if ($timEditData): ?>window.addEventListener('DOMContentLoaded', () => bukaModalTim(<?=json_encode(['id_tim' => (int)$timEditData['_id_tim'], 'nama_tim' => $timEditData['nama_tim'], 'nama_pemeriksa' => $timEditData['nama_pemeriksa'], 'unsur' => $timEditData['unsur'], 'jabatan' => $timEditData['jabatan'], 'ttd_file' => $timEditData['ttd_file']], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>));<?php endif; ?>
<?php if ($skEditData): ?>window.addEventListener('DOMContentLoaded', () => bukaModalSk(<?=json_encode($skEditData, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>));<?php endif; ?>
</script>
<?php include "footer.php"; ?>