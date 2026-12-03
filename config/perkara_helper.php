<?php
/**
 * Helper bersama modul Perkara MPW/MPD.
 *
 * Dipakai oleh: act/*.php, admin/perkara_*.php, superadmin/perkara_*.php
 * Cara pakai : include_once __DIR__ . '/../config/perkara_helper.php';   (dari folder act/admin/superadmin)
 *
 * Semua fungsi dibungkus function_exists() supaya aman kalau ter-include dua kali.
 */

// Semua perhitungan tanggal/hari kerja memakai satu zona waktu yang sama (WIB),
// supaya tidak bergantung pada setelan php.ini (XAMPP Windows / MAMP Mac beda-beda).
date_default_timezone_set('Asia/Jakarta');

/* ======================================================================
 * STATUS ALUR PERKARA
 * ====================================================================== */
if (!defined('PERKARA_STATUS_PENDING'))  define('PERKARA_STATUS_PENDING',  'Pending');
if (!defined('PERKARA_STATUS_PROSES'))   define('PERKARA_STATUS_PROSES',   'Proses Pemeriksaan MPD');
if (!defined('PERKARA_STATUS_SELESAI'))  define('PERKARA_STATUS_SELESAI',  'Selesai di MPD');
if (!defined('PERKARA_STATUS_MPW'))      define('PERKARA_STATUS_MPW',      'Diteruskan ke MPW');

/* ======================================================================
 * SESSION & DATABASE
 * ====================================================================== */

if (!function_exists('perkara_session_start')) {
    /**
     * Start session memakai folder login/session (sama seperti sebelumnya),
     * tapi dengan path ABSOLUT sehingga tidak tergantung "current working directory"
     * (yang beda antara Apache Windows / MAMP Mac / php-fpm).
     */
    function perkara_session_start()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $path = __DIR__ . '/../login/session';
        if (is_dir($path)) {
            session_save_path(realpath($path));
        }
        session_start();
    }
}

if (!function_exists('perkara_db_siap')) {
    /** Pastikan PDO melempar exception (bukan diam-diam gagal), agar rollBack() bekerja benar. */
    function perkara_db_siap($koneksi)
    {
        $koneksi->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
}

if (!function_exists('perkara_rollback')) {
    function perkara_rollback($koneksi)
    {
        if ($koneksi instanceof PDO && $koneksi->inTransaction()) {
            $koneksi->rollBack();
        }
    }
}

/* ======================================================================
 * TANGGAL
 * ====================================================================== */

if (!function_exists('perkara_now')) {
    /** Waktu sekarang (WIB) untuk disimpan ke kolom tanggal_* . */
    function perkara_now()
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('perkara_tgl_kosong')) {
    function perkara_tgl_kosong($v)
    {
        return empty($v) || strpos((string)$v, '0000-00-00') === 0;
    }
}

if (!function_exists('perkara_fmt_tgl')) {
    /** Format ringkas dd/mm/YYYY HH:ii, atau '-' bila kosong. */
    function perkara_fmt_tgl($v)
    {
        if (perkara_tgl_kosong($v)) {
            return '-';
        }
        $ts = strtotime($v);
        return $ts === false ? '-' : date('d/m/Y H:i', $ts);
    }
}

if (!function_exists('perkara_riwayat_tanggal')) {
    /**
     * Daftar 6 tanggal alur perkara, berurutan sesuai tahapan.
     * Tiap item: [label, nilai datetime / null]
     */
    function perkara_riwayat_tanggal(array $data)
    {
        return [
            ['Input',            $data['created_at']                 ?? null],
            ['Register',         $data['tanggal_register']           ?? null],
            ['Selesai di MPD',   $data['tanggal_selesai_mpd']        ?? null],
            ['Diteruskan ke MPW', $data['tanggal_diteruskan_ke_mpw'] ?? null],
            ['Verifikasi',       $data['tanggal_verifikasi']         ?? null],
            ['Putusan',          $data['tanggal_putusan']            ?? null],
        ];
    }
}

if (!function_exists('perkara_render_riwayat')) {
    /**
     * HTML ringkas untuk sel tabel: hanya menampilkan tahap yang sudah terisi
     * (Input selalu tampil).
     */
    function perkara_render_riwayat(array $data)
    {
        $html = '<div style="font-size:11px; line-height:1.6; color:#475569; text-align:left; white-space:nowrap;">';
        foreach (perkara_riwayat_tanggal($data) as $i => $row) {
            list($label, $nilai) = $row;
            if ($i > 0 && perkara_tgl_kosong($nilai)) {
                continue;
            }
            $html .= '<div><span style="display:inline-block; min-width:96px; color:#94a3b8; font-weight:600;">'
                   . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>'
                   . '<span style="font-weight:500; color:#334155;">' . perkara_fmt_tgl($nilai) . '</span></div>';
        }
        return $html . '</div>';
    }
}

/* ======================================================================
 * HARI KERJA (batas pemeriksaan MPD = 30 hari kerja sejak tanggal_register)
 * ====================================================================== */

if (!function_exists('getHariLiburNasional')) {
    /**
     * Daftar tanggal libur nasional (Y-m-d).
     * Sumber utama: GitHub Raw APIHariLibur_V2 (calendar.json),
     * fallback ke libur.deno.dev, dan di-cache 24 jam di folder temp.
     */
    function getHariLiburNasional()
    {
        static $semua = null;
        if ($semua !== null) {
            return $semua;
        }

        $semua     = [];
        $tahunIni  = (int)date('Y');
        $tahunList = [$tahunIni - 1, $tahunIni, $tahunIni + 1];
        $cache     = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'perkara_libur_v2_' . $tahunIni . '.json';

        $isi = null;
        if (is_file($cache) && (time() - filemtime($cache)) < 86400) {
            $isi = @file_get_contents($cache);
        }

        if ($isi === null || $isi === false) {
            // Sumber 1: GitHub Raw (stabil, tidak kena limit/pause Vercel)
            $isi = perkara_http_get('https://raw.githubusercontent.com/guangrei/APIHariLibur_V2/main/calendar.json');
            if ($isi && is_array(json_decode($isi, true))) {
                @file_put_contents($cache, $isi);
            } elseif (is_file($cache)) {
                $isi = @file_get_contents($cache);
            } else {
                $isi = null;
            }
        }

        $data = $isi ? json_decode($isi, true) : null;
        if (is_array($data)) {
            foreach ($data as $tgl => $info) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$tgl)) {
                    continue;
                }
                $thn = (int)substr($tgl, 0, 4);
                if (!in_array($thn, $tahunList, true)) {
                    continue;
                }
                // Ambil yang holiday === true (termasuk libur nasional & cuti bersama)
                if (!empty($info['holiday'])) {
                    $semua[] = $tgl;
                }
            }
        }

        // Fallback Sumber 2: libur.deno.dev jika sumber 1 kosong
        if (empty($semua)) {
            foreach ($tahunList as $tahun) {
                $res = perkara_http_get('https://libur.deno.dev/api?year=' . $tahun);
                $arr = $res ? json_decode($res, true) : null;
                if (is_array($arr)) {
                    foreach ($arr as $row) {
                        if (!empty($row['date'])) {
                            $semua[] = date('Y-m-d', strtotime($row['date']));
                        }
                    }
                }
            }
        }

        $semua = array_values(array_unique($semua));
        sort($semua);

        return $semua;
    }
}

if (!function_exists('perkara_http_get')) {
    function perkara_http_get($url)
    {
        $res = false;
        if (ini_get('allow_url_fopen')) {
            $ctx = stream_context_create(['http' => ['timeout' => 5]]);
            $res = @file_get_contents($url, false, $ctx);
        }
        if ($res === false && function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            $res = curl_exec($ch);
            curl_close($ch);
        }
        return $res;
    }
}

if (!function_exists('hitungSisaHariKerja')) {
    /**
     * Sisa hari kerja dari batas 30 hari kerja, dihitung sejak $tanggal_register.
     * (Hari register dihitung hari ke-1 -> sisa 30 bila register di hari kerja.)
     *
     * @param  string|null $tanggal_register  nilai kolom tanggal_register (BUKAN created_at)
     * @return int|null    null bila tanggal_register belum terisi
     */
    function hitungSisaHariKerja($tanggal_register, $daftar_libur = [])
    {
        if (perkara_tgl_kosong($tanggal_register)) {
            return null;
        }
        $ts = strtotime($tanggal_register);
        if ($ts === false) {
            return null;
        }

        if (empty($daftar_libur)) {
            $daftar_libur = getHariLiburNasional();
        }

        $target_days  = 31;
        $tmp_date     = strtotime(date('Y-m-d', $ts));
        $current_date = strtotime(date('Y-m-d'));
        $days_elapsed = 0;

        while ($tmp_date <= $current_date) {
            $w = (int)date('N', $tmp_date); // 1 = Senin ... 7 = Minggu
            if ($w < 6 && !in_array(date('Y-m-d', $tmp_date), $daftar_libur, true)) {
                $days_elapsed++;
            }
            $tmp_date = strtotime('+1 day', $tmp_date);
        }

        return $target_days - $days_elapsed;
    }
}

/* ======================================================================
 * NOMOR REGISTER
 * ====================================================================== */

if (!function_exists('singkatKedudukan')) {
    function singkatKedudukan($nama_kedudukan)
    {
        $nama = strtoupper(trim($nama_kedudukan));

        if (strpos($nama, 'KABUPATEN') !== false) {
            $prefix = 'MPDN-KAB.';
            $sisa   = trim(str_replace('KABUPATEN', '', $nama));
        } elseif (strpos($nama, 'KOTA') !== false) {
            $prefix = 'MPDN-KOTA.';
            $sisa   = trim(str_replace('KOTA', '', $nama));
        } else {
            $prefix = 'MPDN-';
            $sisa   = $nama;
        }

        $daftar_singkatan = [
            'BANDUNG' => 'BDG', 'BANDUNG BARAT' => 'BB', 'BEKASI' => 'BKS', 'BOGOR' => 'BGR',
            'CIAMIS' => 'CMS', 'CIANJUR' => 'CJR', 'CIREBON' => 'CRB', 'GARUT' => 'GRT',
            'INDRAMAYU' => 'IMY', 'KARAWANG' => 'KRW', 'KUNINGAN' => 'KNG', 'MAJALENGKA' => 'MJL',
            'PANGANDARAN' => 'PND', 'PURWAKARTA' => 'PWK', 'SUBANG' => 'SBG', 'SUKABUMI' => 'SKB',
            'SUMEDANG' => 'SMD', 'TASIKMALAYA' => 'TSM', 'BANJAR' => 'BJR', 'CIMAHI' => 'CMH', 'DEPOK' => 'DPK',
        ];

        return $prefix . (isset($daftar_singkatan[$sisa]) ? $daftar_singkatan[$sisa] : $sisa);
    }
}

/* ======================================================================
 * UPLOAD FILE
 * ====================================================================== */

if (!function_exists('perkara_upload_dir')) {
    /**
     * Folder upload perkara. Selalu ABSOLUT (berdasarkan lokasi file ini),
     * path yang disimpan ke DB tetap berbentuk "act/upload/{user}/{perkara}/file".
     *
     * @return array [path_fisik_server, prefix_path_untuk_db]
     */
    function perkara_upload_dir($created_by, $id_perkara)
    {
        $rel = 'act/upload/' . (int)$created_by . '/' . (int)$id_perkara . '/';
        return [dirname(__DIR__) . '/' . $rel, $rel];
    }
}

if (!function_exists('perkara_upload_error_msg')) {
    function perkara_upload_error_msg($code)
    {
        switch ($code) {
            case UPLOAD_ERR_INI_SIZE:
                return 'Ukuran file melebihi batas server (upload_max_filesize = ' . ini_get('upload_max_filesize') . ').';
            case UPLOAD_ERR_FORM_SIZE:
                return 'Ukuran file melebihi batas form.';
            case UPLOAD_ERR_PARTIAL:
                return 'File hanya terunggah sebagian, silakan ulangi.';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'Folder temporary PHP tidak ditemukan (upload_tmp_dir).';
            case UPLOAD_ERR_CANT_WRITE:
                return 'Server gagal menulis file ke disk.';
            case UPLOAD_ERR_EXTENSION:
                return 'Upload dihentikan oleh ekstensi PHP.';
            default:
                return 'Upload gagal (kode ' . (int)$code . ').';
        }
    }
}

if (!function_exists('perkara_simpan_upload')) {
    /**
     * Simpan satu file upload.
     *
     * @return string|null  path untuk DB ("act/upload/..."), atau null bila tidak ada file dipilih
     * @throws Exception    bila file ada tapi tidak valid / gagal disimpan
     */
    function perkara_simpan_upload($inputName, $created_by, $id_perkara, $prefixName,
                                   array $extBoleh = ['pdf'], $maxBytes = 10485760)
    {
        if (!isset($_FILES[$inputName]) || $_FILES[$inputName]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $f = $_FILES[$inputName];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('File "' . $inputName . '": ' . perkara_upload_error_msg($f['error']));
        }

        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $extBoleh, true)) {
            throw new Exception('Format file "' . $inputName . '" tidak diizinkan. Gunakan: ' . strtoupper(implode(', ', $extBoleh)) . '.');
        }
        if ($f['size'] > $maxBytes) {
            throw new Exception('Ukuran file "' . $inputName . '" maksimal ' . round($maxBytes / 1048576) . ' MB.');
        }

        // Cek isi file sebenarnya untuk PDF (hanya jika ekstensi fileinfo aktif)
        if ($ext === 'pdf' && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $f['tmp_name']);
            finfo_close($finfo);
            if (!in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
                throw new Exception('Isi file "' . $inputName . '" bukan PDF yang valid (' . $mime . ').');
            }
        }

        list($dirFisik, $dirDb) = perkara_upload_dir($created_by, $id_perkara);
        if (!is_dir($dirFisik) && !@mkdir($dirFisik, 0777, true) && !is_dir($dirFisik)) {
            throw new Exception('Gagal membuat folder upload: ' . $dirFisik);
        }
        if (!is_writable($dirFisik)) {
            throw new Exception('Folder upload tidak bisa ditulis: ' . $dirFisik);
        }

        $namaBaru = $prefixName . '_' . (int)$id_perkara . '_' . time() . '_' . mt_rand(100, 999) . '.' . $ext;

        if (!move_uploaded_file($f['tmp_name'], $dirFisik . $namaBaru)) {
            throw new Exception('Gagal memindahkan file "' . $inputName . '" ke folder upload.');
        }

        return $dirDb . $namaBaru;
    }
}

if (!function_exists('perkara_path_fisik')) {
    /** Ubah path DB ("act/upload/...") jadi path fisik absolut di server. */
    function perkara_path_fisik($pathDb)
    {
        return dirname(__DIR__) . '/' . ltrim(str_replace('\\', '/', (string)$pathDb), '/');
    }
}

if (!function_exists('perkara_hapus_file')) {
    function perkara_hapus_file($pathDb)
    {
        if (empty($pathDb)) {
            return;
        }
        $p = perkara_path_fisik($pathDb);
        if (is_file($p)) {
            @unlink($p);
        }
    }
}

/* ======================================================================
 * RESPON (alert + redirect) — aman terhadap tanda kutip / baris baru
 * ====================================================================== */

if (!function_exists('perkara_alert_redirect')) {
    /** $tujuan relatif terhadap folder act/, mis. "../admin/perkara_index.php" */
    function perkara_alert_redirect($pesan, $tujuan)
    {
        echo '<script>alert(' . json_encode((string)$pesan) . '); window.location.href = ' . json_encode((string)$tujuan) . ';</script>';
        exit();
    }
}

if (!function_exists('perkara_alert_back')) {
    function perkara_alert_back($pesan)
    {
        echo '<script>alert(' . json_encode((string)$pesan) . '); window.history.back();</script>';
        exit();
    }
}

if (!function_exists('perkara_cek_post_terlalu_besar')) {
    /** Bila total upload > post_max_size, PHP mengosongkan $_POST & $_FILES tanpa pesan. */
    function perkara_cek_post_terlalu_besar()
    {
        if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > 0) {
            perkara_alert_back('Total ukuran file melebihi batas server (post_max_size = ' . ini_get('post_max_size') . '). Perkecil ukuran file lalu coba lagi.');
        }
    }
}
