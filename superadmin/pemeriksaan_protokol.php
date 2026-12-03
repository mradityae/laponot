<?php
// superadmin/pemeriksaan_protokol.php
session_save_path('../login/session');
session_start();
include "header.php";
include "../config/koneksi.php";
include "../models/models_pemeriksaan_protokol.php";
date_default_timezone_set('Asia/Jakarta');

$role = (int)($_SESSION['user_role'] ?? -1);
if (!isset($_SESSION['email']) || $role !== 0) {
    echo "<script>alert('Akses ditolak. Khusus Superadmin.'); window.location='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "login/index.php';</script>";
    exit;
}

function paginateItems(array $items, int $page, int $perPage = 10): array
{
    $totalItems = count($items);
    $totalPages = max(1, (int)ceil($totalItems / $perPage));
    $currentPage = min(max(1, $page), $totalPages);
    $offset = ($currentPage - 1) * $perPage;
    return [
        'items'        => array_slice($items, $offset, $perPage),
        'total_items'  => $totalItems,
        'total_pages'  => $totalPages,
        'current_page' => $currentPage,
        'per_page'     => $perPage,
        'from'         => $totalItems === 0 ? 0 : $offset + 1,
        'to'           => min($offset + $perPage, $totalItems),
    ];
}

function renderPaginationNav(array $pg, string $pageParam, array $baseQuery): string
{
    if ($pg['total_pages'] <= 1 && $pg['total_items'] === 0) return '';
    $buildUrl = static fn(int $p): string => '?' . http_build_query(array_merge($baseQuery, [$pageParam => $p]));
    $start = max(1, $pg['current_page'] - 2);
    $end   = min($pg['total_pages'], $pg['current_page'] + 2);

    $html = '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-top:10px;">'
          . '<div class="text-muted">Menampilkan ' . (int)$pg['from'] . ' s/d ' . (int)$pg['to'] . ' dari ' . (int)$pg['total_items']
          . ' data (Halaman ' . (int)$pg['current_page'] . ' dari ' . (int)$pg['total_pages'] . ')</div>';
    if ($pg['total_pages'] > 1) {
        $html .= '<ul class="pagination pagination-sm" style="margin:0;">'
               . '<li class="' . ($pg['current_page'] <= 1 ? 'disabled' : '') . '"><a href="' . htmlspecialchars($buildUrl(max(1, $pg['current_page'] - 1))) . '">«</a></li>';
        for ($i = $start; $i <= $end; $i++) {
            $html .= '<li' . ($i === $pg['current_page'] ? ' class="active"' : '') . '><a href="' . htmlspecialchars($buildUrl($i)) . '">' . $i . '</a></li>';
        }
        $html .= '<li class="' . ($pg['current_page'] >= $pg['total_pages'] ? 'disabled' : '') . '"><a href="' . htmlspecialchars($buildUrl(min($pg['total_pages'], $pg['current_page'] + 1))) . '">»</a></li></ul>';
    }
    return $html . '</div>';
}

function filterRekapNotaris(array $rows, string $statusKirim, string $search): array
{
    $keyword = mb_strtolower(trim($search), 'UTF-8');
    return array_values(array_filter($rows, static function (array $r) use ($statusKirim, $keyword): bool {
        $st = trim((string)($r['status_pemeriksaan'] ?? 'Belum Mengirim')) ?: 'Belum Mengirim';
        $isBelumMengirim = (strcasecmp($st, 'Belum Mengirim') === 0);
        if (($statusKirim === 'belum_mengirim' && !$isBelumMengirim) || ($statusKirim === 'sudah_mengirim' && $isBelumMengirim)) {
            return false;
        }
        if ($keyword !== '') {
            $haystack = mb_strtolower(implode(' ', [
                (string)($r['nama_notaris'] ?? ''), (string)($r['nama_kedudukan'] ?? ''),
                (string)($r['nama_tim'] ?? ''), (string)($r['jadwal_pemeriksaan'] ?? ''), $st,
            ]), 'UTF-8');
            if (mb_strpos($haystack, $keyword, 0, 'UTF-8') === false) return false;
        }
        return true;
    }));
}

$daftarKedudukan = getDaftarKedudukan($koneksi);
$filterKedudukan = (isset($_GET['id_kedudukan']) && $_GET['id_kedudukan'] !== '') ? (int)$_GET['id_kedudukan'] : 0;
$filterTahun     = (isset($_GET['tahun']) && $_GET['tahun'] !== '') ? (int)$_GET['tahun'] : (int)date('Y');
$filterStatusKirim = (isset($_GET['status_kirim']) && in_array($_GET['status_kirim'], ['semua', 'belum_mengirim', 'sudah_mengirim'], true))
    ? $_GET['status_kirim'] : 'semua';
$searchQuery = trim((string)($_GET['q'] ?? ''));
$detailId    = isset($_GET['detail_id']) ? (int)$_GET['detail_id'] : 0;

$rawRekap = getRekapPemeriksaanPanduan($koneksi, $filterKedudukan ?: null, $filterTahun);
$statTotal = count($rawRekap);
$statBelum = $statMenunggu = $statSelesai = 0;
foreach ($rawRekap as $row) {
    $s = trim((string)($row['status_pemeriksaan'] ?? 'Belum Mengirim')) ?: 'Belum Mengirim';
    if ($s === 'Belum Mengirim') $statBelum++;
    elseif ($s === 'Sudah Diperiksa') $statSelesai++;
    else $statMenunggu++;
}

$filteredRekap = filterRekapNotaris($rawRekap, $filterStatusKirim, $searchQuery);
$pgRekap = paginateItems($filteredRekap, isset($_GET['p']) ? (int)$_GET['p'] : 1, 10);
$detailPantau = $detailId ? getDetailPemeriksaanPanduanById($koneksi, $detailId) : null;

$baseQuery = array_filter([
    'id_kedudukan' => $filterKedudukan,
    'tahun'        => $filterTahun,
    'status_kirim' => $filterStatusKirim,
    'q'            => $searchQuery !== '' ? $searchQuery : null,
], static fn($v) => $v !== null);
?>
<div id="page-wrapper" style="background-color:#EAF5F8;">
    <div id="page-inner">
        <h1 class="page-head-line text-center" style="color:#0B2447;border-bottom:2px solid #007BFF;padding-bottom:10px;">
            Rekap Pemeriksaan Protokol Notaris — Wilayah Sulawesi Selatan (Pemantauan)
        </h1>
        <p class="text-muted text-center">Pemantauan (baca saja) hasil pemeriksaan & penilaian MPD berdasarkan Panduan Pengawasan Notaris Wilayah Sulsel.</p>

        <div class="row" style="margin-bottom:15px;">
            <?php foreach ([
                [$statTotal, '#0B2447', 'Notaris'],
                [$statBelum, '#c0392b', 'Belum Mengirim'],
                [$statMenunggu, '#b35f00', 'Menunggu Diperiksa MPD'],
                [$statSelesai, '#17803d', 'Sudah Diperiksa'],
            ] as [$num, $col, $lbl]): ?>
                <div class="col-md-3 col-sm-6"><div class="panel panel-default text-center"><div class="panel-body">
                    <h2 style="margin:0;font-weight:800;color:<?=$col?>;"><?=(int)$num?></h2>
                    <span class="text-muted"><?=htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8')?></span>
                </div></div></div>
            <?php endforeach; ?>
        </div>

        <form method="GET" class="form-inline" style="margin-bottom:15px;background:#fff;padding:12px;border:1px solid #ddd;">
            <div class="form-group" style="margin-right:10px;margin-bottom:6px;">
                <label>Wilayah / Kedudukan: </label>
                <select name="id_kedudukan" class="form-control">
                    <option value="">-- Semua Kedudukan (1 s.d 27) --</option>
                    <?php foreach ($daftarKedudukan as $k): ?>
                        <option value="<?=(int)$k['id_kedudukan']?>" <?=($filterKedudukan === (int)$k['id_kedudukan']) ? 'selected' : ''?>>
                            <?=(int)$k['id_kedudukan']?> - <?=htmlspecialchars($k['nama_kedudukan'], ENT_QUOTES, 'UTF-8')?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-right:10px;margin-bottom:6px;">
                <label>Tahun: </label>
                <input type="number" name="tahun" class="form-control" style="width:100px;" value="<?=(int)$filterTahun?>" min="2020" max="2099">
            </div>
            <div class="form-group" style="margin-right:10px;margin-bottom:6px;">
                <label>Status Pengiriman: </label>
                <select name="status_kirim" class="form-control">
                    <option value="semua" <?=$filterStatusKirim === 'semua' ? 'selected' : ''?>>Semua Status</option>
                    <option value="belum_mengirim" <?=$filterStatusKirim === 'belum_mengirim' ? 'selected' : ''?>>Belum Mengirim</option>
                    <option value="sudah_mengirim" <?=$filterStatusKirim === 'sudah_mengirim' ? 'selected' : ''?>>Sudah Mengirim</option>
                </select>
            </div>
            <div class="form-group" style="margin-right:10px;margin-bottom:6px;">
                <input type="text" name="q" class="form-control" style="width:220px;" placeholder="Cari notaris / wilayah..." value="<?=htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8')?>">
            </div>
            <button type="submit" class="btn btn-primary" style="margin-bottom:6px;">Filter</button>
            <a href="?tahun=<?=(int)$filterTahun?>" class="btn btn-default" style="margin-bottom:6px;">Reset</a>
        </form>

        <div class="panel panel-default">
            <div class="panel-heading"><strong>Daftar Rekap Pemeriksaan Protokol Notaris</strong></div>
            <div class="panel-body">
                <table class="table table-bordered table-striped">
                    <thead><tr><th>Notaris</th><th>Wilayah / Kedudukan</th><th>Tim & Jadwal</th><th>Status</th><th>Nilai (Hasil MPD)</th><th>Aksi</th></tr></thead>
                    <tbody>
                    <?php if (empty($pgRekap['items'])): ?>
                        <tr><td colspan="6" class="text-center text-muted">Tidak ada data pemeriksaan yang sesuai.</td></tr>
                    <?php else: foreach ($pgRekap['items'] as $r):
                        $st = $r['status_pemeriksaan'] ?? 'Belum Mengirim';
                        $lblClass = match ($st) {
                            'Sudah Diperiksa' => 'label-success',
                            'Terkirim', 'Dijadwalkan' => 'label-warning',
                            'Perlu Koreksi' => 'label-info',
                            default => 'label-danger',
                        };
                        $detHref = '?' . http_build_query(array_merge($baseQuery, ['detail_id' => (int)$r['id_pemeriksaan']]));
                    ?>
                        <tr>
                            <td><?=htmlspecialchars($r['nama_notaris'], ENT_QUOTES, 'UTF-8')?></td>
                            <td><?=htmlspecialchars($r['nama_kedudukan'], ENT_QUOTES, 'UTF-8')?></td>
                            <td><?=htmlspecialchars($r['nama_tim'] ?? '-', ENT_QUOTES, 'UTF-8')?><br><small><?=htmlspecialchars($r['jadwal_pemeriksaan'] ?? 'Belum dijadwalkan', ENT_QUOTES, 'UTF-8')?></small></td>
                            <td><span class="label <?=$lblClass?>"><?=htmlspecialchars($st, ENT_QUOTES, 'UTF-8')?></span></td>
                            <td><?=($st === 'Sudah Diperiksa' && $r['total_nilai'] !== null && $r['total_nilai'] !== '') ? '<strong>' . htmlspecialchars($r['total_nilai'], ENT_QUOTES, 'UTF-8') . '</strong> (' . htmlspecialchars($r['predikat_nilai'] ?? '-', ENT_QUOTES, 'UTF-8') . ')' : '<span class="text-muted">-</span>'?></td>
                            <td>
                                <?php if (!empty($r['id_pemeriksaan'])): ?>
                                    <a href="<?=htmlspecialchars($detHref, ENT_QUOTES, 'UTF-8')?>" class="btn btn-xs btn-info">Detail</a>
                                    <?php if ($st === 'Sudah Diperiksa'): ?>
                                        <a href="<?=htmlspecialchars($url, ENT_QUOTES, 'UTF-8')?>act/pemeriksaan-protokol_proses.php?aksi=cetak_bap&id_pemeriksaan=<?=(int)$r['id_pemeriksaan']?>" target="_blank" class="btn btn-xs btn-success">BAP</a>
                                    <?php endif; ?>
                                <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
                <?=renderPaginationNav($pgRekap, 'p', $baseQuery)?>
            </div>
        </div>

        <?php if ($detailPantau): ?>
            <div class="panel panel-info">
                <div class="panel-heading"><strong>Detail Pemeriksaan (Mode Pemantauan): <?=htmlspecialchars($detailPantau['nama_notaris'], ENT_QUOTES, 'UTF-8')?> — Tahun <?=(int)$detailPantau['tahun']?></strong></div>
                <div class="panel-body">
                    <p>
                        <strong>Status:</strong> <?=htmlspecialchars($detailPantau['status_pemeriksaan'] ?? '-', ENT_QUOTES, 'UTF-8')?> |
                        <strong>Jadwal:</strong> <?=htmlspecialchars($detailPantau['jadwal_pemeriksaan'] ?? '-', ENT_QUOTES, 'UTF-8')?> |
                        <strong>Nilai MPD:</strong> <?=($detailPantau['total_nilai'] !== null && $detailPantau['total_nilai'] !== '') ? htmlspecialchars($detailPantau['total_nilai'] . ' (' . ($detailPantau['predikat_nilai'] ?? '-') . ')', ENT_QUOTES, 'UTF-8') : 'Belum dinilai'?>
                    </p>
                    <p><strong>Kesimpulan MPD:</strong> <?=nl2br(htmlspecialchars($detailPantau['hasil_pemeriksaan_umum'] ?? '-', ENT_QUOTES, 'UTF-8'))?></p>
                    <p><strong>Saran MPD:</strong> <?=nl2br(htmlspecialchars($detailPantau['saran_pemeriksa'] ?? '-', ENT_QUOTES, 'UTF-8'))?></p>
                    <?php if (!empty($detailPantau['batas_hari_perbaikan'])): ?>
                        <p><strong>Batas Waktu Perbaikan:</strong> <?=htmlspecialchars($detailPantau['batas_hari_perbaikan'], ENT_QUOTES, 'UTF-8')?> hari kerja sejak berakhirnya tanggal pemeriksaan.</p>
                    <?php endif; ?>
                    <p>
                        <strong>Link Video:</strong>
                        <?php foreach ([1, 2, 3] as $vIdx): $vUrl = $detailPantau['link_video_' . $vIdx] ?? ''; ?>
                            <?php if ($vUrl): ?><a href="<?=htmlspecialchars($vUrl, ENT_QUOTES, 'UTF-8')?>" target="_blank" rel="noopener" class="btn btn-xs btn-default">Video <?=$vIdx?></a><?php endif; ?>
                        <?php endforeach; ?>
                    </p>
                    <a href="?<?=htmlspecialchars(http_build_query($baseQuery), ENT_QUOTES, 'UTF-8')?>" class="btn btn-default btn-sm">Tutup Detail</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php include "footer.php"; ?>