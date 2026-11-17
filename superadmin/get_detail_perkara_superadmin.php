<?php
include("../config/koneksi.php");
include("../models/models.php");

$tahun      = $_GET['tahun'] ?? date('Y');
$id_wilayah = $_GET['id_wilayah'] ?? 'semua';
$kategori   = $_GET['kategori'] ?? 'total';

// Base Query
$sql = "SELECT p.*, k.nama_kedudukan FROM perkara_mpw p LEFT JOIN kedudukan k ON p.id_kedudukan = k.id_kedudukan WHERE YEAR(p.created_at) = ?";
$params = [$tahun];

if ($id_wilayah != 'semua') {
    $sql .= " AND p.id_kedudukan = ?";
    $params[] = $id_wilayah;
}

// Kondisi Berdasarkan Kategori Card
if ($kategori == 'diteruskan_terverifikasi') {
    $sql .= " AND p.status = 'Diteruskan ke MPW' AND p.verifikasi = 'Terverifikasi'";
} elseif ($kategori == 'diteruskan_belum_verif') {
    $sql .= " AND p.status = 'Diteruskan ke MPW' AND p.verifikasi != 'Terverifikasi'";
} elseif ($kategori == 'selesai_mpd') {
    $sql .= " AND p.status = 'Selesai di MPD'";
} elseif ($kategori == 'proses_mpd') {
    $sql .= " AND p.status = 'Proses Pemeriksaan MPD'";
} elseif ($kategori == 'sudah_register') {
    $sql .= " AND p.nomor_register IS NOT NULL AND p.nomor_register != ''";
} elseif ($kategori == 'belum_register') {
    $sql .= " AND (p.nomor_register IS NULL OR p.nomor_register = '')";
}

$sql .= " ORDER BY p.created_at DESC";

$stmt = $koneksi->prepare($sql);
$stmt->execute($params);
$list_perkara = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="table-responsive">
    <table class="table table-striped table-bordered table-hover" id="tabelDetailSuper" style="font-size: 13px;">
        <thead>
            <tr style="background: #f8f9fa;">
                <th width="5%" class="text-center">No</th>
                <th width="15%">Wilayah</th>
                <th width="15%">Nomor Register</th>
                <th width="22%">Judul / Perkara</th>
                <th width="13%">Jenis Terlapor</th>
                <th width="12%">Nama Pelapor</th>
                <th width="10%">Status / Verif</th>
                <th width="8%">Tanggal</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($list_perkara) > 0): ?>
                <?php $no = 1; foreach ($list_perkara as $row): ?>
                <tr>
                    <td class="text-center"><?= $no++; ?></td>
                    <td><b><?= htmlspecialchars($row['nama_kedudukan'] ?? 'Wilayah ID: ' . $row['id_kedudukan']); ?></b></td>
                    <td>
                        <?php if (!empty($row['nomor_register'])): ?>
                            <span class="text-primary font-weight-bold"><?= htmlspecialchars($row['nomor_register']); ?></span>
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
                    <td colspan="8" class="text-center text-muted" style="padding: 20px;">
                        <i class="fa fa-info-circle"></i> Tidak ada data perkara untuk filter wilayah dan tahun tersebut.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>