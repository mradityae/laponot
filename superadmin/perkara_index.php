<?php
include "header.php";
include "../config/koneksi.php";
include_once __DIR__ . '/../config/perkara_helper.php';

// ==========================================
// 1. FUNGSI PEMBANTU
// ==========================================

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatTanggalIndo($datetime) {
    if (empty($datetime) || $datetime == '0000-00-00 00:00:00') return '-';
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $timestamp = strtotime($datetime);
    if ($timestamp === false) return '-';
    return date('j', $timestamp) . ' ' . $bulan[(int)date('n', $timestamp)] . ' ' . date('Y', $timestamp) . ' ' . date('H:i', $timestamp);
}

function formatTanggalSajaIndo($tanggal) {
    if (empty($tanggal) || $tanggal == '0000-00-00') return '-';
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $timestamp = strtotime($tanggal);
    if ($timestamp === false) return e($tanggal);
    return date('j', $timestamp) . ' ' . $bulan[(int)date('n', $timestamp)] . ' ' . date('Y', $timestamp);
}

function hitungRentangKalenderPerkara($tanggal_register, array $daftar_libur = []) {
    if (perkara_tgl_kosong($tanggal_register)) return null;
    $ts = strtotime($tanggal_register);
    if ($ts === false) return null;

    $start_ts = strtotime(date('Y-m-d', $ts));
    $today_ymd = date('Y-m-d');
    $libur_set = array_flip($daftar_libur);
    $hari_list = [];
    $hari_kerja_ke = 0;
    $deadline_ymd = null;
    $cursor_ts = $start_ts;
    $guard = 0;

    while ($hari_kerja_ke < 30 && $guard < 365) {
        $guard++;
        $ymd = date('Y-m-d', $cursor_ts);
        $w = (int)date('N', $cursor_ts);
        $is_weekend = ($w >= 6);
        $is_libur = isset($libur_set[$ymd]);
        $is_kerja = (!$is_weekend && !$is_libur);
        $nomor_hari_kerja = null;

        if ($is_kerja) {
            $hari_kerja_ke++;
            $nomor_hari_kerja = $hari_kerja_ke;
            if ($hari_kerja_ke === 30) $deadline_ymd = $ymd;
        }

        $hari_list[] = [
            'ymd' => $ymd, 'tgl_label' => date('d M', $cursor_ts),
            'hari_nama' => ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'][$w - 1],
            'is_start' => ($cursor_ts === $start_ts), 'is_today' => ($ymd === $today_ymd),
            'is_weekend' => $is_weekend, 'is_libur' => $is_libur, 'is_kerja' => $is_kerja,
            'hari_kerja_ke' => $nomor_hari_kerja, 'is_deadline' => ($hari_kerja_ke === 30 && $is_kerja),
        ];
        $cursor_ts = strtotime('+1 day', $cursor_ts);
    }

    $libur_dalam_rentang = [];
    if (!empty($hari_list)) {
        $rentang_set = array_flip(array_column($hari_list, 'ymd'));
        foreach ($daftar_libur as $tgl_lib) {
            if (isset($rentang_set[$tgl_lib])) $libur_dalam_rentang[] = $tgl_lib;
        }
    }

    return [
        'tanggal_register_ymd' => date('Y-m-d', $start_ts), 'deadline_ymd' => $deadline_ymd,
        'total_hari_kalender' => count($hari_list), 'total_hari_kerja' => $hari_kerja_ke,
        'libur_dalam_rentang' => $libur_dalam_rentang, 'hari_list' => $hari_list,
    ];
}

// getHariLiburNasional() & hitungSisaHariKerja() ada di config/perkara_helper.php
// Hitungan 30 hari kerja dimulai dari kolom tanggal_register (bukan created_at).

// ==========================================
// 2. FILTER & QUERY DATABASE
// ==========================================

$filter = isset($_GET['filter']) ? $_GET['filter'] : 'semua';
$filter_map = [
    'semua'          => null,
    'pending'        => ['condition' => 'LOWER(p.status) = ?', 'value' => 'pending'],
    'proses'         => ['condition' => 'p.status = ?', 'value' => 'Proses Pemeriksaan MPD'],
    'selesai_mpd'    => ['condition' => 'p.status = ?', 'value' => 'Selesai di MPD'],
    'diteruskan_mpw' => ['condition' => 'p.status = ?', 'value' => 'Diteruskan ke MPW'],
];

if ($filter == 'Pending') $filter = 'pending';
if (!array_key_exists($filter, $filter_map)) $filter = 'semua';

$sql = "SELECT
            p.*,
            n.nama AS nama_notaris,
            k.nama_kedudukan
        FROM perkara_mpw p
        LEFT JOIN notaris n ON p.id_notaris = n.id_notaris
        LEFT JOIN kedudukan k ON p.id_kedudukan = k.id_kedudukan
        WHERE 1=1";

$params = [];
$filter_condition = $filter_map[$filter];
if ($filter_condition !== null) {
    $sql .= " AND {$filter_condition['condition']}";
    $params[] = $filter_condition['value'];
}
$sql .= " ORDER BY p.id_perkara DESC";

$query = $koneksi->prepare($sql);
$query->execute($params);
$rows = $query->fetchAll(PDO::FETCH_ASSOC);

$daftar_libur = getHariLiburNasional();
$daftar_libur = is_array($daftar_libur) ? array_values(array_unique(array_filter($daftar_libur))) : [];
sort($daftar_libur);

$dokumen_list = [
    'surat_pengaduan'           => 'Surat Pengaduan',
    'sk_majelis_pemeriksa'      => 'SK Majelis',
    'surat_pemanggilan'         => 'S. Pemanggilan',
    'ba_pemeriksaan'            => 'BA Pemeriksaan',
    'laporan_hasil_pemeriksaan' => 'LHP MPD',
    'rekomendasi'               => 'Rekomendasi',
];

$modals_perkara = [];
?>

<style>
    :root {
        --bg-canvas: #f4f6f9;
        --bg-surface: #ffffff;
        --bg-subtle: #f8f9fb;
        --ink-primary: #18202c;
        --ink-secondary: #526071;
        --ink-muted: #8695a8;
        --line-soft: #e6ebf1;
        --line-strong: #d4dce6;
        --accent-slate: #1e3a5f;
        --accent-blue: #2458b8;
        --accent-blue-soft: #eef3fc;
    }

    .page-bg {
        background-color: var(--bg-canvas);
        min-height: 100vh;
        font-variant-numeric: tabular-nums;
    }
    .inner-wrapper {
        padding: 24px 18px 36px;
        max-width: 100%;
    }

    /* Top Header Bar - Editorial Legal Register */
    .register-masthead {
        background: var(--bg-surface);
        border: 1px solid var(--line-soft);
        border-radius: 12px;
        padding: 20px 24px;
        margin-bottom: 16px;
        box-shadow: 0 1px 2px rgba(24, 32, 44, 0.04);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }
    .masthead-left {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .masthead-mark {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: var(--accent-slate);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        flex-shrink: 0;
    }
    .header-title {
        margin: 0;
        font-weight: 700;
        color: var(--ink-primary);
        font-size: 22px;
        letter-spacing: -0.02em;
        line-height: 1.25;
    }
    .header-subtitle {
        color: var(--ink-secondary);
        margin: 3px 0 0;
        font-size: 13px;
    }
    .masthead-meta {
        font-size: 12px;
        color: var(--ink-secondary);
        background: var(--bg-subtle);
        border: 1px solid var(--line-soft);
        padding: 7px 12px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .masthead-meta strong {
        color: var(--ink-primary);
    }

    /* Filter Bar */
    .filter-container {
        margin-bottom: 14px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .filter-form-group {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        background: var(--bg-surface);
        border: 1px solid var(--line-soft);
        border-radius: 9px;
        padding: 6px 12px;
        box-shadow: 0 1px 2px rgba(24, 32, 44, 0.03);
    }
    .filter-form-group label {
        margin: 0;
        font-size: 12.5px;
        font-weight: 600;
        color: var(--ink-secondary);
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .filter-select {
        border: 1px solid var(--line-strong) !important;
        border-radius: 7px !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        color: var(--ink-primary) !important;
        background-color: var(--bg-subtle) !important;
        height: 32px !important;
        padding: 4px 10px !important;
        width: 210px !important;
    }
    .filter-select:focus {
        border-color: var(--accent-blue) !important;
        background-color: #fff !important;
        outline: none;
    }

    /* Table Surface */
    .panel-table-container {
        border: 1px solid var(--line-soft);
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(24, 32, 44, 0.04);
        background: var(--bg-surface);
        overflow: hidden;
        position: relative;
        min-height: 220px;
    }
    .table-loading-overlay {
        position: absolute;
        inset: 0;
        background: rgba(255, 255, 255, 0.88);
        backdrop-filter: blur(2px);
        z-index: 100;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-direction: column;
        gap: 10px;
        transition: opacity 0.25s ease;
    }
    .spinner-custom {
        width: 34px;
        height: 34px;
        border: 3px solid #e6ebf1;
        border-top-color: var(--accent-slate);
        border-radius: 50%;
        animation: spin 0.75s linear infinite;
    }
    .loading-text {
        font-weight: 600;
        color: var(--ink-secondary);
        font-size: 13px;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    .table-custom > thead > tr > th {
        background-color: var(--bg-subtle);
        color: var(--ink-secondary);
        font-weight: 700;
        text-transform: uppercase;
        font-size: 10.5px;
        letter-spacing: 0.06em;
        padding: 12px 13px !important;
        border-bottom: 1px solid var(--line-strong) !important;
        border-top: none !important;
        white-space: nowrap;
    }
    .table-custom > tbody > tr {
        transition: background-color 0.14s ease;
    }
    .table-custom > tbody > tr:hover {
        background-color: #fafbfd !important;
    }
    .table-custom > tbody > tr > td {
        vertical-align: middle !important;
        padding: 13px 13px !important;
        color: var(--ink-primary);
        border-bottom: 1px solid var(--line-soft) !important;
        font-size: 12.5px;
        line-height: 1.45;
    }

    /* Cell Helpers */
    .reg-code {
        font-weight: 700;
        color: var(--ink-primary);
        font-size: 12.5px;
        letter-spacing: -0.01em;
    }
    .party-name {
        font-weight: 600;
        color: var(--ink-primary);
        font-size: 12.5px;
    }
    .party-sub {
        font-size: 11px;
        color: var(--ink-secondary);
        margin-top: 2px;
    }
    .phone-container {
        font-size: 11px;
        color: var(--ink-secondary);
        background: var(--bg-subtle);
        padding: 2px 7px;
        border-radius: 5px;
        border: 1px solid var(--line-soft);
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-top: 4px;
    }

    /* Status & Deadline */
    .status-stack {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 6px;
    }
    .badge-progress-pemeriksaan {
        font-size: 11px;
        padding: 4px 9px;
        border-radius: 999px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #e8f1fc;
        color: #1c4e9c;
        border: 1px solid #c5daf7;
    }
    .badge-progress-proses {
        font-size: 11px;
        padding: 4px 9px;
        border-radius: 999px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #fef5e2;
        color: #8a5308;
        border: 1px solid #f7dfa6;
    }
    .badge-progress-selesai {
        font-size: 11px;
        padding: 4px 9px;
        border-radius: 999px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #e7f6ed;
        color: #156238;
        border: 1px solid #bce5cc;
    }
    .badge-progress-mpw {
        font-size: 11px;
        padding: 4px 9px;
        border-radius: 999px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #e9eefb;
        color: #1f459e;
        border: 1px solid #c6d4f5;
    }
    .btn-libur-row {
        font-size: 11px;
        font-weight: 600;
        padding: 3px 9px;
        border-radius: 6px;
        background: var(--bg-subtle);
        color: var(--accent-slate);
        border: 1px solid var(--line-strong);
        display: inline-flex;
        align-items: center;
        gap: 5px;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .btn-libur-row:hover {
        background: var(--accent-blue-soft);
        color: var(--accent-blue);
        border-color: #b7ccf2;
    }

    /* Action Buttons */
    .superadmin-actions {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 6px;
        min-width: 132px;
    }
    .superadmin-actions .btn {
        width: 100%;
        max-width: 132px;
        font-size: 11.5px;
        font-weight: 600;
        padding: 5px 10px;
        border-radius: 7px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        transition: all 0.14s ease;
    }

    /* Documents & Supporting Links */
    .doc-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
    }
    .doc-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 8px;
        background: var(--bg-subtle);
        color: var(--ink-primary);
        border-radius: 6px;
        font-size: 11px;
        text-decoration: none !important;
        border: 1px solid var(--line-soft);
        font-weight: 500;
        transition: all 0.14s ease;
    }
    .doc-badge:hover {
        background: #fdf2f2;
        color: #b91c1c;
        border-color: #f3c6c6;
    }
    .flex-center-column {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 5px;
    }
    .btn-link-action {
        background: #eef9f2;
        color: #14633b;
        border: 1px solid #c3e6d2;
        font-weight: 600;
        padding: 4px 8px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        text-decoration: none !important;
        font-size: 11px;
        transition: all 0.14s ease;
    }
    .btn-link-action:hover {
        background: #dcf2e5;
        color: #0f4c2d;
    }
    .btn-dukung-tambahan {
        width: 100%;
        max-width: 152px;
        white-space: normal;
        text-align: center;
        line-height: 1.3;
    }

    /* Modal Kalender 30 Hari Kerja */
    .modal-content {
        border: 1px solid var(--line-soft);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 18px 40px rgba(24, 32, 44, 0.16);
    }
    .modal-header {
        background: var(--bg-subtle);
        border-bottom: 1px solid var(--line-soft);
        padding: 15px 20px;
    }
    .modal-title {
        font-weight: 700;
        color: var(--ink-primary);
        font-size: 16px;
    }
    .modal-body {
        padding: 18px 20px;
    }
    .ringkasan-waktu-box {
        background: var(--bg-subtle);
        border: 1px solid var(--line-soft);
        border-radius: 9px;
        padding: 12px 14px;
        margin-bottom: 14px;
        font-size: 12px;
    }
    .ringkasan-caption {
        color: var(--ink-secondary);
        font-size: 11px;
        margin-bottom: 2px;
    }
    .ringkasan-value {
        font-weight: 700;
        color: var(--ink-primary);
        font-size: 12.5px;
    }
    .kalender-legend {
        display: flex;
        flex-wrap: wrap;
        gap: 10px 14px;
        margin-bottom: 10px;
        font-size: 11px;
        color: var(--ink-secondary);
    }
    .legend-item {
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .legend-dot {
        width: 11px;
        height: 11px;
        border-radius: 3px;
        display: inline-block;
        border: 1px solid rgba(24, 32, 44, 0.16);
    }
    .kalender-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(76px, 1fr));
        gap: 6px;
        max-height: 290px;
        overflow-y: auto;
        padding: 6px;
        border: 1px solid var(--line-soft);
        border-radius: 9px;
        background: var(--bg-surface);
    }
    .kal-cell {
        border: 1px solid var(--line-soft);
        border-radius: 7px;
        padding: 6px 4px;
        text-align: center;
        font-size: 10px;
        line-height: 1.25;
        background: var(--bg-subtle);
        color: var(--ink-primary);
    }
    .kal-cell.is-kerja { background: #edf8f1; border-color: #c4e5d0; color: #156238; }
    .kal-cell.is-weekend { background: #f2f4f7; border-color: #dce1e8; color: var(--ink-secondary); }
    .kal-cell.is-libur { background: #fdf0f0; border-color: #f3c8c8; color: #a61b1b; font-weight: 600; }
    .kal-cell.is-start { box-shadow: inset 0 0 0 2px var(--accent-blue); }
    .kal-cell.is-today { box-shadow: inset 0 0 0 2px #c47a0e; }
    .kal-cell.is-deadline { background: var(--accent-slate); border-color: var(--accent-slate); color: #fff; font-weight: 700; }
    .libur-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        max-height: 145px;
        overflow-y: auto;
    }
    .libur-chip {
        font-size: 11px;
        padding: 4px 9px;
        border-radius: 6px;
        background: #fdf0f0;
        color: #9b1c1c;
        border: 1px solid #f3c8c8;
        font-weight: 600;
    }
</style>

<div id="page-wrapper" class="page-bg">
    <div id="page-inner" class="inner-wrapper">
        <div class="row">
            <div class="col-md-12">

                <div class="register-masthead">
                    <div class="masthead-left">
                        <div class="masthead-mark"><i class="fa fa-gavel"></i></div>
                        <div>
                            <h2 class="header-title">Register Perkara</h2>
                            <p class="header-subtitle">Manajemen daftar perkara hukum Majelis Pengawas</p>
                        </div>
                    </div>
                    <div class="masthead-meta">
                        <i class="fa fa-database"></i>
                        <span>Total Tampil: <strong><?= count($rows); ?></strong> perkara</span>
                    </div>
                </div>

                <div class="filter-container">
                    <?php
                    $filter_labels = [
                        'semua'          => 'Semua Data',
                        'pending'        => 'Pending',
                        'proses'         => 'Proses MPD',
                        'selesai_mpd'    => 'Selesai MPD',
                        'diteruskan_mpw' => 'Diteruskan MPW',
                    ];
                    ?>
                    <form method="GET" action="perkara_index.php" class="filter-form-group">
                        <label for="filterPerkara"><i class="fa fa-sliders"></i> Filter Status</label>
                        <select id="filterPerkara"
                                name="filter"
                                class="form-control filter-select"
                                onchange="this.form.submit()">
                            <?php foreach ($filter_labels as $filter_key => $filter_label): ?>
                                <option value="<?= e($filter_key); ?>" <?= ($filter == $filter_key) ? 'selected' : ''; ?>>
                                    <?= e($filter_label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>

                <div class="panel panel-default panel-table-container">
                    <div id="loadingOverlay" class="table-loading-overlay">
                        <div class="spinner-custom"></div>
                        <div class="loading-text">Memproses data perkara...</div>
                    </div>

                    <div class="panel-body" style="padding:0;">
                        <div class="table-responsive">
                            <table id="tablePerkara"
                                   class="table table-hover table-custom"
                                   style="width:100%; margin-bottom:0;">
                                <thead>
                                    <tr>
                                        <th style="width:40px; text-align:center;">No</th>
                                        <th style="width:130px;">No. Register</th>
                                        <th style="min-width:150px;">Judul Perkara</th>
                                        <th style="width:210px;">Riwayat</th>
                                        <th style="min-width:140px;">Pihak Terlapor</th>
                                        <th style="min-width:140px;">Pihak Pelapor</th>
                                        <th style="width:185px; text-align:center;">Status Penanganan</th>
                                        <th style="width:155px; text-align:center;">Aksi</th>
                                        <th style="width:170px; text-align:center;">Status Verifikasi</th>
                                        <th style="min-width:250px;">Daftar Seluruh Berkas Perkara (PDF)</th>
                                        <th style="width:145px; text-align:center;">Data Dukung</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php
                                $no = 1;
                                foreach ($rows as $data):
                                    $status = !empty($data['status']) ? $data['status'] : 'Pending';
                                    if (strtolower($status) == 'pending') $status = 'Pending';

                                    $baseUrl = $url ?? '';
                                    $nama_terlapor = ($data['jenis_terlapor'] == 'database')
                                        ? ($data['nama_notaris'] ?? '')
                                        : ($data['nama_terlapor_manual'] ?? '');

                                    $has_documents = false;
                                    foreach ($dokumen_list as $col => $_) {
                                        if (!empty($data[$col])) { $has_documents = true; break; }
                                    }

                                    $can_verify = ($status == 'Diteruskan ke MPW');
                                    $sisa_hari = hitungSisaHariKerja($data['tanggal_register'] ?? null, $daftar_libur);
                                    $kalender_perkara = hitungRentangKalenderPerkara($data['tanggal_register'] ?? null, $daftar_libur);
                                    $deadline_teks = !empty($kalender_perkara['deadline_ymd'])
                                        ? formatTanggalSajaIndo($kalender_perkara['deadline_ymd'])
                                        : '-';
                                    $modal_id = 'modalLiburPerkara_' . (int)$data['id_perkara'];

                                    $modals_perkara[] = [
                                        'modal_id'  => $modal_id,
                                        'data'      => $data,
                                        'sisa_hari' => $sisa_hari,
                                        'kalender'  => $kalender_perkara,
                                    ];
                                ?>
                                    <tr>
                                        <td style="text-align:center; font-weight:600; color:var(--ink-muted);"><?= $no++; ?></td>
                                        <td>
                                            <?php if (!empty($data['nomor_register'])): ?>
                                                <span class="reg-code"><?= e($data['nomor_register']); ?></span>
                                            <?php else: ?>
                                                <span style="color:var(--ink-muted);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($data['judul'])): ?>
                                                <span style="font-weight:500; color:var(--ink-primary);"><?= e($data['judul']); ?></span>
                                            <?php else: ?>
                                                <span style="color:var(--ink-muted); font-style:italic;">Tidak ada judul</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-order="<?= e($data['created_at']); ?>"><?= perkara_render_riwayat($data); ?></td>
                                        <td>
                                            <div class="party-name"><?= !empty($nama_terlapor) ? e($nama_terlapor) : '-'; ?></div>
                                            <?php if (!empty($data['nama_kedudukan'])): ?>
                                                <div class="party-sub"><i class="fa fa-map-marker"></i> <?= e($data['nama_kedudukan']); ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($data['no_hp_terlapor'])): ?>
                                                <div class="phone-container"><i class="fa fa-phone"></i> <?= e($data['no_hp_terlapor']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="party-name"><i class="fa fa-user" style="color:var(--ink-muted); margin-right:3px;"></i> <?= e($data['nama_pelapor']); ?></div>
                                            <?php if (!empty($data['no_hp_pelapor'])): ?>
                                                <div class="phone-container"><i class="fa fa-phone"></i> <?= e($data['no_hp_pelapor']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center align-middle">
                                            <div class="status-stack">
                                                <?php if ($status == 'Pending'): ?>
                                                    <span class="badge badge-secondary px-2 py-1"><i class="fa fa-clock-o mr-1"></i> Pending</span>
                                                <?php elseif ($status == 'Proses Pemeriksaan MPD' || $status == 'Register Perkara'): ?>
                                                    <span class="badge-progress-proses">
                                                        <i class="fa fa-hourglass-half"></i>
                                                        <?= ($status == 'Register Perkara') ? 'Register Perkara' : 'Proses Pemeriksaan MPD'; ?>
                                                    </span>
                                                    <?php if ($sisa_hari === null): ?>
                                                        <small style="color:var(--ink-muted);">Tgl. register belum tercatat</small>
                                                    <?php elseif ($sisa_hari > 5): ?>
                                                        <small style="color:#156238; font-weight:600;"><i class="fa fa-calendar-check-o"></i> Sisa <?= $sisa_hari; ?> Hari Kerja</small>
                                                    <?php elseif ($sisa_hari >= 0): ?>
                                                        <small style="color:#8a5308; font-weight:600;"><i class="fa fa-exclamation-triangle"></i> Sisa <?= $sisa_hari; ?> Hari</small>
                                                    <?php else: ?>
                                                        <small style="color:#a61b1b; font-weight:600;"><i class="fa fa-exclamation-circle"></i> Lewat <?= abs($sisa_hari); ?> Hari</small>
                                                    <?php endif; ?>
                                                <?php elseif ($status == 'Selesai di MPD'): ?>
                                                    <span class="badge-progress-selesai"><i class="fa fa-check-circle"></i> Selesai di MPD</span>
                                                <?php elseif ($status == 'Diteruskan ke MPW'): ?>
                                                    <span class="badge-progress-mpw"><i class="fa fa-share-square"></i> Diteruskan ke MPW</span>
                                                <?php elseif ($status == 'Perkara Pemeriksaan'): ?>
                                                    <span class="badge-progress-pemeriksaan"><i class="fa fa-check-square-o"></i> Perkara Pemeriksaan</span>
                                                <?php elseif ($status == 'Selesai'): ?>
                                                    <span class="badge-progress-selesai"><i class="fa fa-check-circle"></i> Selesai</span>
                                                <?php endif; ?>

                                                <button type="button"
                                                        class="btn-libur-row"
                                                        data-toggle="modal"
                                                        data-target="#<?= e($modal_id); ?>"
                                                        title="Lihat kalender 30 hari kerja & tanggal libur nasional">
                                                    <i class="fa fa-calendar"></i> Deadline: <?= e($deadline_teks); ?>
                                                </button>
                                            </div>
                                        </td>
                                        <td class="text-center align-middle">
                                            <div class="superadmin-actions">
                                                <a href="perkara_detail.php?id=<?= (int)$data['id_perkara']; ?>"
                                                   class="btn btn-outline-info btn-sm">
                                                    <i class="fa fa-eye"></i> Detail
                                                </a>
                                                <?php if ($can_verify): ?>
                                                    <a href="perkara_verifikasi.php?id=<?= (int)$data['id_perkara']; ?>"
                                                       target="_blank"
                                                       class="btn btn-outline-primary btn-sm">
                                                        <i class="fa fa-check-square-o"></i> Verifikasi
                                                    </a>
                                                <?php endif; ?>
                                                <a href="<?= e($url); ?>act/hapus_perkara.php?id=<?= (int)$data['id_perkara']; ?>"
                                                   class="btn btn-outline-danger btn-sm"
                                                   onclick="return confirm('Yakin ingin menghapus perkara ini? Seluruh data dan file akan dihapus permanen.')">
                                                    <i class="fa fa-trash"></i> Hapus
                                                </a>
                                            </div>
                                        </td>
                                        <td style="text-align:center;">
                                            <?php if ($can_verify): ?>
                                                <?php if (isset($data['verifikasi']) && $data['verifikasi'] == 'Terverifikasi'): ?>
                                                    <span class="badge badge-success" style="padding:6px 11px; border-radius:999px;"><i class="fa fa-check-circle"></i> Terverifikasi</span>
                                                <?php elseif (isset($data['verifikasi']) && $data['verifikasi'] == 'Tidak Terverifikasi'): ?>
                                                    <span class="badge badge-danger" style="padding:6px 11px; border-radius:999px;"><i class="fa fa-times-circle"></i> Tidak Terverifikasi</span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning" style="padding:6px 11px; border-radius:999px;">Belum Verifikasi</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span style="color:var(--ink-muted);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="doc-wrap">
                                                <?php foreach ($dokumen_list as $col => $label): ?>
                                                    <?php if (!empty($data[$col])): ?>
                                                        <a href="<?= e($baseUrl . $data[$col]); ?>" target="_blank" class="doc-badge">
                                                            <i class="fa fa-file-pdf-o text-danger"></i> <?= e($label); ?>
                                                        </a>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                                <?php if (!$has_documents): ?>
                                                    <span style="color:var(--ink-muted); font-style:italic; font-size:11.5px;">Belum ada berkas</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td style="text-align:center;">
                                            <div class="flex-center-column">
                                                <?php if (!empty($data['data_dukung_link'])): ?>
                                                    <a href="<?= e($data['data_dukung_link']); ?>" target="_blank" class="btn-link-action" style="width:108px;">
                                                        <i class="fa fa-external-link"></i> Data Dukung
                                                    </a>
                                                <?php endif; ?>
                                                <?php if (!empty($data['data_dukung_tambahan'])): ?>
                                                    <a href="<?= e($data['data_dukung_tambahan']); ?>" target="_blank" class="btn-link-action btn-dukung-tambahan">
                                                        <i class="fa fa-external-link"></i>
                                                        <span>Data Dukung Tambahan</span>
                                                    </a>
                                                <?php endif; ?>
                                                <?php if (empty($data['data_dukung_link']) && empty($data['data_dukung_tambahan'])): ?>
                                                    <span style="color:var(--ink-muted);">-</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<!-- ==========================================
     MODALS KALENDER 30 HARI KERJA & LIBUR NASIONAL
     ========================================== -->
<?php foreach ($modals_perkara as $m):
    $mData = $m['data'];
    $kal = $m['kalender'];
    $sisaHari = $m['sisa_hari'];
    $noRegText = !empty($mData['nomor_register']) ? $mData['nomor_register'] : 'Belum Teregister (ID #' . (int)$mData['id_perkara'] . ')';
?>
<div class="modal fade" id="<?= e($m['modal_id']); ?>" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title">
                    <i class="fa fa-calendar" style="color:var(--accent-slate); margin-right:6px;"></i> Kalender 30 Hari Kerja &amp; Libur Nasional
                    <small style="display:block; margin-top:4px; font-size:12px; color:var(--ink-secondary); font-weight:400;">
                        No. Register: <strong style="color:var(--ink-primary);"><?= e($noRegText); ?></strong>
                        <?= !empty($mData['judul']) ? ' — ' . e($mData['judul']) : ''; ?>
                    </small>
                </h4>
            </div>
            <div class="modal-body">
                <?php if ($kal !== null): ?>
                    <div class="ringkasan-waktu-box">
                        <div class="row">
                            <div class="col-sm-4">
                                <div class="ringkasan-caption">Awal Register</div>
                                <div class="ringkasan-value"><?= e(formatTanggalSajaIndo($kal['tanggal_register_ymd'])); ?></div>
                            </div>
                            <div class="col-sm-4">
                                <div class="ringkasan-caption">Estimasi Deadline (Hari Kerja ke-30)</div>
                                <div class="ringkasan-value" style="color:var(--accent-blue);">
                                    <?= $kal['deadline_ymd'] ? e(formatTanggalSajaIndo($kal['deadline_ymd'])) : '-'; ?>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="ringkasan-caption">Sisa Hari Kerja Saat Ini</div>
                                <div class="ringkasan-value">
                                    <?php if ($sisaHari === null): ?>
                                        -
                                    <?php elseif ($sisaHari >= 0): ?>
                                        <span style="color:#156238;"><?= (int)$sisaHari; ?> Hari Kerja</span>
                                    <?php else: ?>
                                        <span style="color:#a61b1b;">Lewat <?= abs((int)$sisaHari); ?> Hari</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="kalender-legend">
                        <span class="legend-item"><span class="legend-dot" style="background:#edf8f1; border-color:#8fd1a8;"></span> Hari Kerja (1–30)</span>
                        <span class="legend-item"><span class="legend-dot" style="background:#fdf0f0; border-color:#e8a8a8;"></span> Libur Nasional</span>
                        <span class="legend-item"><span class="legend-dot" style="background:#f2f4f7; border-color:#b8c2cf;"></span> Akhir Pekan (Sab/Min)</span>
                        <span class="legend-item"><span class="legend-dot" style="background:#1e3a5f; border-color:#1e3a5f;"></span> Deadline Hari ke-30</span>
                        <span class="legend-item"><span class="legend-dot" style="background:#fff; border:2px solid #2458b8;"></span> Awal Register</span>
                        <span class="legend-item"><span class="legend-dot" style="background:#fff; border:2px solid #c47a0e;"></span> Hari Ini</span>
                    </div>

                    <div class="kalender-grid">
                        <?php foreach ($kal['hari_list'] as $h):
                            $cls = ['kal-cell'];
                            if ($h['is_deadline']) $cls[] = 'is-deadline';
                            elseif ($h['is_libur']) $cls[] = 'is-libur';
                            elseif ($h['is_weekend']) $cls[] = 'is-weekend';
                            elseif ($h['is_kerja']) $cls[] = 'is-kerja';
                            if ($h['is_start']) $cls[] = 'is-start';
                            if ($h['is_today']) $cls[] = 'is-today';
                        ?>
                            <div class="<?= implode(' ', $cls); ?>" title="<?= e($h['ymd']); ?>">
                                <div style="font-size:9px; opacity:0.8;"><?= e($h['hari_nama']); ?></div>
                                <div style="font-weight:700;"><?= e($h['tgl_label']); ?></div>
                                <?php if ($h['is_deadline']): ?>
                                    <div style="font-size:9px;">DEADLINE</div>
                                <?php elseif ($h['is_libur']): ?>
                                    <div style="font-size:9px;">LIBUR</div>
                                <?php elseif ($h['is_weekend']): ?>
                                    <div style="font-size:9px;">LIBUR AKHIR PEKAN</div>
                                <?php elseif ($h['hari_kerja_ke'] !== null): ?>
                                    <div style="font-size:9px;">HK #<?= (int)$h['hari_kerja_ke']; ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div style="margin-top:14px;">
                        <div style="font-weight:700; font-size:12px; color:var(--ink-primary); margin-bottom:6px;">
                            Libur Nasional dalam Rentang Perkara Ini (<?= count($kal['libur_dalam_rentang']); ?>):
                        </div>
                        <?php if (!empty($kal['libur_dalam_rentang'])): ?>
                            <div class="libur-chips">
                                <?php foreach ($kal['libur_dalam_rentang'] as $tglIn): ?>
                                    <span class="libur-chip"><?= e(formatTanggalSajaIndo($tglIn) . ' (' . $tglIn . ')'); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div style="color:var(--ink-secondary); font-size:12px;">Tidak ada tanggal libur nasional di rentang register s.d. deadline perkara ini.</div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info" style="font-size:12px; border-radius:8px;">
                        <i class="fa fa-info-circle"></i> Perkara ini belum memiliki <strong>tanggal_register</strong>, sehingga kalender 30 hari kerja belum dapat dihitung.
                    </div>
                <?php endif; ?>

                <hr style="margin:14px 0; border-color:var(--line-soft);">
                <div style="font-weight:700; font-size:12px; color:var(--ink-primary); margin-bottom:6px;">
                    Seluruh Daftar Tanggal Libur Nasional Aktif (<?= count($daftar_libur); ?>):
                </div>
                <?php if (!empty($daftar_libur)): ?>
                    <div class="libur-chips">
                        <?php foreach ($daftar_libur as $tglAll): ?>
                            <span class="libur-chip"><?= e(formatTanggalSajaIndo($tglAll) . ' (' . $tglAll . ')'); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div style="color:var(--ink-secondary); font-size:12px;">Belum ada tanggal libur nasional yang dimuat.</div>
                <?php endif; ?>
            </div>
            <div class="modal-footer" style="background:var(--bg-subtle); border-top:1px solid var(--line-soft);">
                <button type="button" class="btn btn-default btn-sm" style="border-radius:7px; font-weight:600;" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php include "footer.php"; ?>

<script>
$(document).ready(function() {
    $('#tablePerkara').DataTable({
        "processing": true,
        "pageLength": 10,
        "ordering": true,
        "responsive": true,
        "language": {
            "search": "Cari:",
            "lengthMenu": "Tampilkan _MENU_ data",
            "zeroRecords": "Data tidak ditemukan",
            "info": "Menampilkan _START_ - _END_ dari _TOTAL_ data",
            "paginate": {
                "first": "Awal",
                "last": "Akhir",
                "next": "\u203a",
                "previous": "\u2039"
            }
        },
        "initComplete": function() {
            $('#loadingOverlay').fadeOut(200);
        }
    });
});
</script>