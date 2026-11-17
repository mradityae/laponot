<?php
include("../config/koneksi.php");
include("../models/models.php");

// Tangkap kedudukan yang dikirim melalui parameter GET AJAX
$kedudukan  = $_GET['kedudukan'] ?? '';
$tahun      = $_GET['tahun'] ?? date('Y');
$kategori   = $_GET['kategori'] ?? 'total';

// Base Query
$sql = "SELECT * FROM perkara_mpw WHERE id_kedudukan = ? AND YEAR(created_at) = ?";
$params = [$kedudukan, $tahun];

// Kondisi berdasarkan kategori card yang diklik
if ($kategori == 'diteruskan_terverifikasi') {
    $sql .= " AND status = 'Diteruskan ke MPW' AND verifikasi = 'Terverifikasi'";
} elseif ($kategori == 'diteruskan_belum_verif') {
    $sql .= " AND status = 'Diteruskan ke MPW' AND verifikasi != 'Terverifikasi'";
} elseif ($kategori == 'selesai_mpd') {
    $sql .= " AND status = 'Selesai di MPD'";
} elseif ($kategori == 'proses_mpd') {
    $sql .= " AND status = 'Proses Pemeriksaan MPD'";
} elseif ($kategori == 'sudah_register') {
    $sql .= " AND nomor_register IS NOT NULL AND nomor_register != ''";
} elseif ($kategori == 'belum_register') {
    $sql .= " AND (nomor_register IS NULL OR nomor_register = '')";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $koneksi->prepare($sql);
$stmt->execute($params);
$list_perkara = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="table-responsive">
    <table class="table table-striped table-bordered table-hover" id="tabelDetailPerkara" style="font-size: 13px;">
        <thead>
            <tr style="background: #f8f9fa;">
                <th width="5%" class="text-center">No</th>
                <th width="18%">Nomor Register</th>
                <th width="25%">Judul / Perkara</th>
                <th width="15%">Jenis Terlapor</th>
                <th width="15%">Nama Pelapor</th>
                <th width="12%">Status / Verifikasi</th>
                <th width="10%">Tanggal</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($list_perkara) > 0): ?>
                <?php $no = 1; foreach ($list_perkara as $row): ?>
                <tr>
                    <td class="text-center"><?= $no++; ?></td>
                    <td>
                        <?php if (!empty($row['nomor_register'])): ?>
                            <b class="text-primary"><?= htmlspecialchars($row['nomor_register']); ?></b>
                        <?php else: ?>
                            <span class="text-muted font-italic">Belum Diregister</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($row['judul'] ?? '-'); ?></td>
                    <td><?= htmlspecialchars($row['jenis_terlapor'] ?? '-'); ?></td>
                    <td><?= htmlspecialchars($row['nama_pelapor'] ?? '-'); ?></td>
                    <td>
                        <?php if (!empty($row['verifikasi'])): ?>
                            <span class="label label-<?= ($row['verifikasi'] == 'Terverifikasi' ? 'success' : 'warning'); ?>">
                                <?= htmlspecialchars($row['verifikasi']); ?>
                            </span>
                        <?php else: ?>
                            <span class="label label-default"><?= htmlspecialchars($row['status'] ?? 'Draft'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= date('d/m/Y', strtotime($row['created_at'])); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" class="text-center text-muted" style="padding: 20px;">
                        <i class="fa fa-info-circle"></i> Tidak ada data perkara untuk kategori dan periode tahun <?= htmlspecialchars($tahun) ?> ini.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>