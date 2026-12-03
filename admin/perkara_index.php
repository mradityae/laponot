<?php
include "header.php";
include "../config/koneksi.php";
include_once __DIR__ . '/../config/perkara_helper.php';

function formatTanggalSajaIndo($tanggal) {
    if (empty($tanggal) || $tanggal == '0000-00-00') return '-';
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $timestamp = strtotime($tanggal);
    if ($timestamp === false) return htmlspecialchars((string)$tanggal);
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

$filter = $_GET['filter'] ?? 'semua';
$kedudukan = $_SESSION['kedudukan'] ?? null;
$filter_map = [
    'semua' => null,
    'pending' => ['condition' => 'LOWER(p.status) = :status_filter', 'value' => 'pending'],
    'proses' => ['condition' => 'p.status = :status_filter', 'value' => 'Proses Pemeriksaan MPD'],
    'selesai_mpd' => ['condition' => 'p.status = :status_filter', 'value' => 'Selesai di MPD'],
    'diteruskan_mpw' => ['condition' => 'p.status = :status_filter', 'value' => 'Diteruskan ke MPW'],
];
if ($filter == 'Pending') $filter = 'pending';
if (!array_key_exists($filter, $filter_map)) $filter = 'semua';

$params = ['id_kedudukan' => $kedudukan];
$sql = "SELECT p.*, n.nama AS nama_notaris, k.nama_kedudukan
        FROM perkara_mpw p
        LEFT JOIN notaris n ON p.id_notaris = n.id_notaris
        LEFT JOIN kedudukan k ON p.id_kedudukan = k.id_kedudukan
        WHERE p.id_kedudukan = :id_kedudukan";
if ($filter_map[$filter] !== null) {
    $sql .= " AND " . $filter_map[$filter]['condition'];
    $params['status_filter'] = $filter_map[$filter]['value'];
}
$sql .= " ORDER BY p.id_perkara DESC";

$query = $koneksi->prepare($sql);
$query->execute($params);
$rows = $query->fetchAll();

$daftar_libur = getHariLiburNasional();
$daftar_libur = is_array($daftar_libur) ? array_values(array_unique(array_filter($daftar_libur))) : [];
sort($daftar_libur);

$stats = ['total' => count($rows), 'proses' => 0, 'selesai' => 0, 'mpw' => 0];
foreach ($rows as $r) {
    $st = !empty($r['status']) ? $r['status'] : 'Pending';
    if ($st === 'Proses Pemeriksaan MPD') $stats['proses']++;
    elseif ($st === 'Selesai di MPD') $stats['selesai']++;
    elseif ($st === 'Diteruskan ke MPW') $stats['mpw']++;
}

$modals_perkara = [];
$dokumen_list = [
    'surat_pengaduan' => 'Surat Pengaduan', 'sk_majelis_pemeriksa' => 'SK Majelis',
    'surat_pemanggilan' => 'S. Pemanggilan', 'ba_pemeriksaan' => 'BA Pemeriksaan',
    'laporan_hasil_pemeriksaan' => 'LHP MPD', 'rekomendasi' => 'Rekomendasi',
];
?>
<style>
    .page-bg { background: linear-gradient(180deg, #f1f5f9 0%, #f8fafc 100%); min-height: 100vh; }
    .inner-wrapper { padding: 24px 16px; }
    .card-surface { border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04); }
    .panel-body-header { padding: 22px 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
    .header-title { margin: 0; font-weight: 700; color: #0f172a; font-size: 25px; letter-spacing: -0.02em; display: flex; align-items: center; gap: 12px; }
    .header-icon { color: #2563eb; background: #eff6ff; border: 1px solid #dbeafe; padding: 10px 12px; border-radius: 11px; font-size: 19px; }
    .header-subtitle { color: #64748b; margin: 5px 0 0; font-size: 13.5px; }
    .btn-add-perkara { font-weight: 600; padding: 10px 18px; border-radius: 9px; box-shadow: 0 6px 14px rgba(22, 163, 74, 0.22); display: inline-flex; align-items: center; gap: 8px; transition: all .2s ease; }
    .btn-add-perkara:hover { transform: translateY(-1px); }
    .kpi-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .kpi-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 11px; padding: 12px 15px; display: flex; justify-content: space-between; align-items: center; }
    .kpi-label { font-size: 11.5px; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
    .kpi-val { font-size: 20px; font-weight: 700; color: #0f172a; margin-top: 2px; }
    .toolbar-row { margin-bottom: 16px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; }
    .panel-table-container { overflow: hidden; position: relative; min-height: 220px; }
    .table-loading-overlay { position: absolute; inset: 0; background: rgba(255, 255, 255, 0.88); backdrop-filter: blur(2px); z-index: 100; display: flex; align-items: center; justify-content: center; flex-direction: column; gap: 12px; transition: opacity .25s ease; }
    .spinner-custom { width: 38px; height: 38px; border: 4px solid #e2e8f0; border-top-color: #2563eb; border-radius: 50%; animation: spin .75s linear infinite; }
    .loading-text { font-weight: 600; color: #334155; font-size: 13.5px; }
    @keyframes spin { to { transform: rotate(360deg); } }
    .table-custom > tbody > tr { transition: background-color .15s ease; }
    .table-custom > tbody > tr:hover { background-color: #f8fafc !important; }
    .table-custom > tbody > tr > td { vertical-align: middle !important; padding: 14px 14px !important; color: #334155; border-bottom: 1px solid #f1f5f9 !important; font-size: 13px; }
    .table-custom > thead > tr > th { background: #f8fafc; color: #475569; font-weight: 700; text-transform: uppercase; font-size: 11px; letter-spacing: .06em; padding: 13px 14px !important; border-bottom: 2px solid #e2e8f0 !important; border-top: none !important; }
    .doc-badge { display: inline-flex; align-items: center; gap: 5px; padding: 4px 8px; margin: 2px; background: #f8fafc; color: #334155; border-radius: 6px; font-size: 11px; text-decoration: none !important; border: 1px solid #e2e8f0; font-weight: 500; transition: all .15s ease; }
    .doc-badge:hover { background: #fef2f2; color: #dc2626; border-color: #fecaca; transform: translateY(-1px); }
    .btn-link-action { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-weight: 600; padding: 5px 9px; border-radius: 6px; display: inline-flex; align-items: center; gap: 5px; text-decoration: none !important; font-size: 11px; transition: all .15s ease; }
    .btn-link-action:hover { background: #d1fae5; color: #065f46; }
    .phone-container { font-size: 11.5px; color: #475569; background: #f8fafc; padding: 3px 7px; border-radius: 5px; border: 1px solid #e2e8f0; display: inline-flex; align-items: center; gap: 5px; margin-top: 4px; }
    .flex-center-column { display: flex; flex-direction: column; align-items: center; gap: 5px; }
    .btn-dukung-tambahan { width: 100%; max-width: 155px; justify-content: center; white-space: normal; text-align: center; line-height: 1.35; }
    .btn-libur-row { font-size: 11px; font-weight: 600; padding: 4px 9px; border-radius: 7px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; display: inline-flex; align-items: center; gap: 5px; cursor: pointer; transition: all .15s ease; }
    .btn-libur-row:hover { background: #dbeafe; color: #1e3a8a; }
    .ringkasan-waktu-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 13px 15px; margin-bottom: 14px; font-size: 12px; }
    .kalender-legend { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 10px; font-size: 11px; color: #475569; }
    .legend-item { display: inline-flex; align-items: center; gap: 5px; }
    .legend-dot { width: 12px; height: 12px; border-radius: 3px; display: inline-block; border: 1px solid rgba(0,0,0,0.14); }
    .kalender-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(78px, 1fr)); gap: 6px; max-height: 290px; overflow-y: auto; padding: 6px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; }
    .kal-cell { border: 1px solid #e2e8f0; border-radius: 7px; padding: 6px 4px; text-align: center; font-size: 10px; line-height: 1.25; background: #f8fafc; color: #334155; }
    .kal-cell.is-kerja { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
    .kal-cell.is-weekend { background: #f1f5f9; border-color: #cbd5e1; color: #64748b; }
    .kal-cell.is-libur { background: #fef2f2; border-color: #fecaca; color: #b91c1c; font-weight: 600; }
    .kal-cell.is-start { box-shadow: inset 0 0 0 2px #2563eb; }
    .kal-cell.is-today { box-shadow: inset 0 0 0 2px #d97706; }
    .kal-cell.is-deadline { background: #1d4ed8; border-color: #1e40af; color: #fff; font-weight: 700; }
    .libur-chips { display: flex; flex-wrap: wrap; gap: 6px; max-height: 150px; overflow-y: auto; }
    .libur-chip { font-size: 11px; padding: 4px 9px; border-radius: 7px; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; font-weight: 600; }
</style>

<div id="page-wrapper" class="page-bg">
    <div id="page-inner" class="inner-wrapper">
        <div class="row"><div class="col-md-12">
            <div class="panel panel-default card-surface" style="margin-bottom:18px;">
                <div class="panel-body panel-body-header">
                    <div>
                        <h2 class="header-title"><i class="fa fa-gavel header-icon"></i> Register Perkara</h2>
                        <p class="header-subtitle">Manajemen daftar perkara hukum Majelis Pengawas</p>
                    </div>
                    <a href="perkara_tambah.php" class="btn btn-success btn-add-perkara">
                        <i class="fa fa-plus-circle"></i> Tambah Perkara Baru
                    </a>
                </div>
            </div>

            <div class="kpi-strip">
                <div class="kpi-card"><div><div class="kpi-label">Total Perkara</div><div class="kpi-val"><?= $stats['total']; ?></div></div><i class="fa fa-folder-open text-primary" style="font-size:18px;"></i></div>
                <div class="kpi-card"><div><div class="kpi-label">Proses MPD</div><div class="kpi-val"><?= $stats['proses']; ?></div></div><i class="fa fa-hourglass-half text-warning" style="font-size:18px;"></i></div>
                <div class="kpi-card"><div><div class="kpi-label">Selesai MPD</div><div class="kpi-val"><?= $stats['selesai']; ?></div></div><i class="fa fa-check-circle text-success" style="font-size:18px;"></i></div>
                <div class="kpi-card"><div><div class="kpi-label">Diteruskan MPW</div><div class="kpi-val"><?= $stats['mpw']; ?></div></div><i class="fa fa-share-square text-info" style="font-size:18px;"></i></div>
            </div>

            <div class="toolbar-row">
                <?php $filter_labels = ['semua' => 'Semua Data', 'pending' => 'Pending', 'proses' => 'Proses MPD', 'selesai_mpd' => 'Selesai MPD', 'diteruskan_mpw' => 'Diteruskan MPW']; ?>
                <form method="GET" action="perkara_index.php" style="display:inline-flex; align-items:center; gap:8px; margin:0;">
                    <label for="filterPerkara" style="margin:0; font-weight:600; color:#334155;"><i class="fa fa-filter text-primary"></i> Filter Status:</label>
                    <select id="filterPerkara" name="filter" class="form-control" style="width:220px; border-radius:8px; font-weight:600;" onchange="this.form.submit()">
                        <?php foreach ($filter_labels as $fk => $fl): ?>
                            <option value="<?= htmlspecialchars($fk); ?>" <?= ($filter == $fk) ? 'selected' : ''; ?>><?= htmlspecialchars($fl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <div class="panel panel-default card-surface panel-table-container">
                <div id="loadingOverlay" class="table-loading-overlay">
                    <div class="spinner-custom"></div>
                    <div class="loading-text">Memproses data perkara...</div>
                </div>
                <div class="panel-body" style="padding:0;">
                    <div class="table-responsive">
                        <table id="tablePerkara" class="table table-hover table-custom" style="margin-bottom:0; width:100%;">
                            <thead>
                                <tr>
                                    <th style="width:40px; text-align:center;">No</th>
                                    <th style="width:135px;">No. Register</th>
                                    <th style="min-width:150px;">Judul Perkara</th>
                                    <th style="width:210px;">Riwayat</th>
                                    <th style="min-width:145px;">Pihak Terlapor</th>
                                    <th style="min-width:140px;">Pihak Pelapor</th>
                                    <th style="width:185px; text-align:center;">Status Penanganan</th>
                                    <th style="width:110px; text-align:center;">Aksi</th>
                                    <th style="width:160px; text-align:center;">Status Verifikasi</th>
                                    <th style="width:175px;">Catatan Verifikasi</th>
                                    <th style="min-width:250px;">Daftar Seluruh Berkas Perkara (PDF)</th>
                                    <th style="width:135px; text-align:center;">Data Dukung</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; foreach ($rows as $data):
                                    $status = !empty($data['status']) ? $data['status'] : 'Pending';
                                    if (strtolower($status) == 'pending') $status = 'Pending';
                                    $has_documents = false;
                                    foreach ($dokumen_list as $col => $_) {
                                        if (!empty($data[$col])) { $has_documents = true; break; }
                                    }
                                    $baseUrl = $url ?? '';
                                    $sisa_hari = hitungSisaHariKerja($data['tanggal_register'] ?? null, $daftar_libur);
                                    $kalender_perkara = hitungRentangKalenderPerkara($data['tanggal_register'] ?? null, $daftar_libur);
                                    $deadline_teks = !empty($kalender_perkara['deadline_ymd']) ? formatTanggalSajaIndo($kalender_perkara['deadline_ymd']) : '-';
                                    $modal_id = 'modalLiburPerkara_' . (int)$data['id_perkara'];
                                    $modals_perkara[] = ['modal_id' => $modal_id, 'data' => $data, 'sisa_hari' => $sisa_hari, 'kalender' => $kalender_perkara];
                                ?>
                                <tr>
                                    <td style="text-align:center; font-weight:600; color:#94a3b8;"><?= $no++; ?></td>
                                    <td style="font-weight:600; color:#1e293b;">
                                        <?php if (!empty($data['nomor_register'])): ?>
                                            <?= htmlspecialchars($data['nomor_register']); ?>
                                        <?php else: ?>
                                            <a href="../act/buat-register-perkara.php?id=<?= $data['id_perkara']; ?>" class="btn btn-outline-success btn-sm shadow-sm" style="font-weight:600; display:inline-flex; align-items:center; gap:5px;" onclick="return confirm('Setelah nomor register dibuat, perkara wajib diperiksa selama 30 hari kerja. Lanjutkan?')">
                                                <i class="fa fa-file-text"></i> Buat Nomor Register Perkara
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-weight:500; color:#334155;">
                                        <?= !empty($data['judul']) ? htmlspecialchars($data['judul']) : '<span class="text-muted" style="font-style:italic;">Tidak ada judul</span>'; ?>
                                    </td>
                                    <td data-order="<?= htmlspecialchars((string)$data['created_at']); ?>"><?= perkara_render_riwayat($data); ?></td>
                                    <td>
                                        <div style="font-weight:600; color:#0f172a;">
                                            <?= ($data['jenis_terlapor'] == 'database') ? htmlspecialchars($data['nama_notaris']) : htmlspecialchars($data['nama_terlapor_manual']); ?>
                                        </div>
                                        <?php if (!empty($data['nama_kedudukan'])): ?>
                                            <div style="font-size:11px; color:#64748b; margin-top:2px;"><i class="fa fa-map-marker"></i> <?= htmlspecialchars($data['nama_kedudukan']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($data['no_hp_terlapor'])): ?>
                                            <div class="phone-container"><i class="fa fa-phone"></i> <?= htmlspecialchars($data['no_hp_terlapor']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-weight:600; color:#334155;"><i class="fa fa-user" style="color:#94a3b8;"></i> <?= htmlspecialchars($data['nama_pelapor']); ?></div>
                                        <?php if (!empty($data['no_hp_pelapor'])): ?>
                                            <div class="phone-container" style="background:#fff;"><i class="fa fa-phone"></i> <?= htmlspecialchars($data['no_hp_pelapor']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center align-middle">
                                        <div class="d-flex flex-column align-items-center justify-content-center" style="gap:6px;">
                                            <?php if ($status == 'Pending'): ?>
                                                <span class="badge badge-secondary px-2 py-1"><i class="fa fa-clock-o mr-1"></i> Pending</span>
                                            <?php elseif ($status == 'Proses Pemeriksaan MPD'): ?>
                                                <span class="badge badge-warning text-dark px-2 py-1"><i class="fa fa-hourglass-half mr-1"></i> Proses Pemeriksaan MPD</span>
                                                <?php if ($sisa_hari === null): ?>
                                                    <small class="text-muted">Tgl. register belum tercatat</small>
                                                <?php elseif ($sisa_hari > 5): ?>
                                                    <small class="text-success font-weight-bold"><i class="fa fa-check-circle-o"></i> Sisa <?= $sisa_hari ?> Hari Kerja</small>
                                                <?php elseif ($sisa_hari >= 0): ?>
                                                    <small class="text-warning font-weight-bold"><i class="fa fa-exclamation-triangle"></i> Sisa <?= $sisa_hari ?> Hari</small>
                                                <?php else: ?>
                                                    <small class="text-danger font-weight-bold"><i class="fa fa-times-circle"></i> Lewat <?= abs($sisa_hari) ?> Hari</small>
                                                <?php endif; ?>
                                            <?php elseif ($status == 'Selesai di MPD'): ?>
                                                <span class="badge badge-success px-2 py-1"><i class="fa fa-check-circle mr-1"></i> Selesai di MPD</span>
                                            <?php elseif ($status == 'Diteruskan ke MPW'): ?>
                                                <span class="badge badge-info px-2 py-1"><i class="fa fa-share-square mr-1"></i> Diteruskan ke MPW</span>
                                            <?php endif; ?>
                                            <button type="button" class="btn-libur-row" data-toggle="modal" data-target="#<?= htmlspecialchars($modal_id); ?>" title="Lihat kalender 30 hari kerja & tanggal libur nasional">
                                                <i class="fa fa-calendar"></i> Deadline: <?= htmlspecialchars($deadline_teks); ?>
                                            </button>
                                        </div>
                                    </td>
                                    <td style="text-align:center; white-space:nowrap;">
                                        <?php if (!empty($data['nomor_register'])): ?>
                                            <a href="perkara_periksa.php?id=<?= $data['id_perkara']; ?>" class="btn btn-info btn-sm" style="font-weight:600; margin-right:4px;"><i class="fa fa-search"></i> Periksa</a>
                                        <?php endif; ?>
                                        <a href="perkara_edit.php?id=<?= $data['id_perkara']; ?>" class="btn btn-warning btn-sm" style="font-weight:600; display:inline-flex; align-items:center; gap:4px;"><i class="fa fa-edit"></i> Edit</a>
                                    </td>
                                    <td style="text-align:center;">
                                        <?php if ($status == 'Diteruskan ke MPW'): ?>
                                            <?php if (($data['verifikasi'] ?? '') == 'Terverifikasi'): ?>
                                                <span class="badge badge-success" style="padding:7px 11px;"><i class="fa fa-check-circle"></i> Terverifikasi</span>
                                            <?php elseif (($data['verifikasi'] ?? '') == 'Tidak Terverifikasi'): ?>
                                                <span class="badge badge-danger" style="padding:7px 11px;"><i class="fa fa-times-circle"></i> Ditolak</span>
                                            <?php else: ?>
                                                <span class="badge badge-warning" style="padding:7px 11px;">Belum Verifikasi</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color:#94a3b8;">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-weight:500; color:#334155;">
                                        <?= !empty($data['catatan_verifikasi']) ? htmlspecialchars($data['catatan_verifikasi']) : '<span class="text-muted" style="font-style:italic;"> - </span>'; ?>
                                    </td>
                                    <td>
                                        <div style="display:flex; flex-wrap:wrap; gap:2px;">
                                            <?php foreach ($dokumen_list as $col => $label): if (!empty($data[$col])): ?>
                                                <a href="<?= $baseUrl . $data[$col]; ?>" target="_blank" class="doc-badge"><i class="fa fa-file-pdf-o text-danger"></i> <?= htmlspecialchars($label); ?></a>
                                            <?php endif; endforeach; ?>
                                            <?php if (!$has_documents): ?>
                                                <span style="color:#94a3b8; font-style:italic; font-size:12px;">Belum ada berkas</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="text-align:center;">
                                        <div class="flex-center-column">
                                            <?php if (!empty($data['data_dukung_link'])): ?>
                                                <a href="<?= $data['data_dukung_link']; ?>" target="_blank" class="btn btn-link-action btn-xs" style="width:105px; justify-content:center;"><i class="fa fa-external-link"></i> Data Dukung</a>
                                            <?php endif; ?>
                                            <?php if (!empty($data['data_dukung_tambahan'])): ?>
                                                <a href="<?= $data['data_dukung_tambahan']; ?>" target="_blank" class="btn btn-link-action btn-xs btn-dukung-tambahan"><i class="fa fa-external-link"></i> <span>Data Dukung Tambahan</span></a>
                                            <?php endif; ?>
                                            <?php if (empty($data['data_dukung_link']) && empty($data['data_dukung_tambahan'])): ?>
                                                <span style="color:#cbd5e1;">-</span>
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
        </div></div>
    </div>
</div>

<?php foreach ($modals_perkara as $m):
    $mData = $m['data']; $kal = $m['kalender']; $sisaHari = $m['sisa_hari'];
    $noRegText = !empty($mData['nomor_register']) ? $mData['nomor_register'] : 'Belum Teregister (ID #' . (int)$mData['id_perkara'] . ')';
?>
<div class="modal fade" id="<?= htmlspecialchars($m['modal_id']); ?>" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header" style="background:#f8fafc;">
            <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" style="font-weight:700; color:#1e293b;">
                <i class="fa fa-calendar text-primary"></i> Kalender 30 Hari Kerja &amp; Libur Nasional
                <small class="text-muted" style="display:block; margin-top:3px; font-size:12px;">
                    No. Register: <strong><?= htmlspecialchars($noRegText); ?></strong>
                    <?= !empty($mData['judul']) ? ' — ' . htmlspecialchars($mData['judul']) : ''; ?>
                </small>
            </h4>
        </div>
        <div class="modal-body">
            <?php if ($kal !== null): ?>
                <div class="ringkasan-waktu-box"><div class="row">
                    <div class="col-sm-4"><div style="color:#64748b;">Awal Register</div><div style="font-weight:700; color:#0f172a;"><?= htmlspecialchars(formatTanggalSajaIndo($kal['tanggal_register_ymd'])); ?></div></div>
                    <div class="col-sm-4"><div style="color:#64748b;">Estimasi Deadline (Hari Kerja ke-30)</div><div style="font-weight:700; color:#1d4ed8;"><?= $kal['deadline_ymd'] ? htmlspecialchars(formatTanggalSajaIndo($kal['deadline_ymd'])) : '-'; ?></div></div>
                    <div class="col-sm-4"><div style="color:#64748b;">Sisa Hari Kerja Saat Ini</div><div style="font-weight:700;">
                        <?php if ($sisaHari === null): ?>-
                        <?php elseif ($sisaHari >= 0): ?><span class="text-success"><?= (int)$sisaHari; ?> Hari Kerja</span>
                        <?php else: ?><span class="text-danger">Lewat <?= abs((int)$sisaHari); ?> Hari</span><?php endif; ?>
                    </div></div>
                </div></div>
                <div class="kalender-legend">
                    <span class="legend-item"><span class="legend-dot" style="background:#f0fdf4; border-color:#86efac;"></span> Hari Kerja (1–30)</span>
                    <span class="legend-item"><span class="legend-dot" style="background:#fef2f2; border-color:#fca5a5;"></span> Libur Nasional</span>
                    <span class="legend-item"><span class="legend-dot" style="background:#f1f5f9; border-color:#94a3b8;"></span> Akhir Pekan (Sab/Min)</span>
                    <span class="legend-item"><span class="legend-dot" style="background:#1d4ed8; border-color:#1e40af;"></span> Deadline Hari ke-30</span>
                    <span class="legend-item"><span class="legend-dot" style="background:#fff; border:2px solid #2563eb;"></span> Awal Register</span>
                    <span class="legend-item"><span class="legend-dot" style="background:#fff; border:2px solid #d97706;"></span> Hari Ini</span>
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
                        <div class="<?= implode(' ', $cls); ?>" title="<?= htmlspecialchars($h['ymd']); ?>">
                            <div style="font-size:9px; opacity:0.8;"><?= htmlspecialchars($h['hari_nama']); ?></div>
                            <div style="font-weight:700;"><?= htmlspecialchars($h['tgl_label']); ?></div>
                            <?php if ($h['is_deadline']): ?><div style="font-size:9px;">DEADLINE</div>
                            <?php elseif ($h['is_libur']): ?><div style="font-size:9px;">LIBUR</div>
                            <?php elseif ($h['is_weekend']): ?><div style="font-size:9px;">LIBUR AKHIR PEKAN</div>
                            <?php elseif ($h['hari_kerja_ke'] !== null): ?><div style="font-size:9px;">HK #<?= (int)$h['hari_kerja_ke']; ?></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div style="margin-top:14px;">
                    <div style="font-weight:700; font-size:12px; color:#334155; margin-bottom:6px;">Libur Nasional dalam Rentang Perkara Ini (<?= count($kal['libur_dalam_rentang']); ?>):</div>
                    <?php if (!empty($kal['libur_dalam_rentang'])): ?>
                        <div class="libur-chips">
                            <?php foreach ($kal['libur_dalam_rentang'] as $tglIn): ?>
                                <span class="libur-chip"><?= htmlspecialchars(formatTanggalSajaIndo($tglIn) . ' (' . $tglIn . ')'); ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-muted" style="font-size:12px;">Tidak ada tanggal libur nasional di rentang register s.d. deadline perkara ini.</div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="alert alert-info" style="font-size:12px;"><i class="fa fa-info-circle"></i> Perkara ini belum memiliki <strong>tanggal_register</strong>, sehingga kalender 30 hari kerja belum dapat dihitung.</div>
            <?php endif; ?>
            <hr style="margin:14px 0;">
            <div style="font-weight:700; font-size:12px; color:#334155; margin-bottom:6px;">Seluruh Daftar Tanggal Libur Nasional Aktif (<?= count($daftar_libur); ?>):</div>
            <?php if (!empty($daftar_libur)): ?>
                <div class="libur-chips">
                    <?php foreach ($daftar_libur as $tglAll): ?>
                        <span class="libur-chip"><?= htmlspecialchars(formatTanggalSajaIndo($tglAll) . ' (' . $tglAll . ')'); ?></span>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-muted" style="font-size:12px;">Belum ada tanggal libur nasional yang dimuat.</div>
            <?php endif; ?>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Tutup</button></div>
    </div></div>
</div>
<?php endforeach; ?>

<?php include "footer.php"; ?>
<script>
$(document).ready(function() {
    $('#tablePerkara').DataTable({
        "processing": true, "pageLength": 10, "ordering": true, "responsive": true,
        "language": {
            "search": "Cari:", "lengthMenu": "Tampilkan _MENU_ data", "zeroRecords": "Data tidak ditemukan",
            "info": "Menampilkan _START_ - _END_ dari _TOTAL_ data",
            "paginate": { "first": "Awal", "last": "Akhir", "next": "›", "previous": "‹" }
        },
        "initComplete": function() { $('#loadingOverlay').fadeOut(200); }
    });
});
</script>