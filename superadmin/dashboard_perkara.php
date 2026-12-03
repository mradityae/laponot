<?php
include "header.php"; // Asumsi header superadmin memuat session dan koneksi
include("../config/koneksi.php");
include("../models/models.php");

$tahun       = $_GET['tahun'] ?? date('Y');
$id_wilayah  = $_GET['id_wilayah'] ?? 'semua'; // 'semua' atau ID kedudukan tertentu

// ========================================
// AMBIL LIST WILAYAH UNTUK DROPDOWN FILTER
// ========================================
$q_wilayah = $koneksi->query("SELECT * FROM kedudukan ORDER BY nama_kedudukan ASC"); 
// Sesuaikan nama tabel referensi wilayah jika berbeda (misal: kedudukan / wilayah)
$list_wilayah = $q_wilayah ? $q_wilayah->fetchAll(PDO::FETCH_ASSOC) : [];

// ========================================
// BUILD QUERY KONDISI WILAYAH
// ========================================
$where_wilayah = "";
$params_base = [$tahun];

if ($id_wilayah != 'semua') {
    $where_wilayah = " AND id_kedudukan = ?";
    $params_base = [$tahun, $id_wilayah];
}

// ========================================
// TOTAL PERKARA
// ========================================
$q_total = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE YEAR(created_at) = ? $where_wilayah
");
$q_total->execute($params_base);
$total_perkara = $q_total->fetch()['total'];

// ========================================
// 1. DITERUSKAN KE MPW (TERVERIFIKASI / TIDAK TERVERIFIKASI)
// ========================================
$q_diteruskan_verif = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE YEAR(created_at) = ? AND status = 'Diteruskan ke MPW' AND verifikasi = 'Terverifikasi' $where_wilayah
");
$q_diteruskan_verif->execute($params_base);
$diteruskan_terverifikasi = $q_diteruskan_verif->fetch()['total'];

$q_diteruskan_tdk = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE YEAR(created_at) = ? AND status = 'Diteruskan ke MPW' AND (verifikasi IS NULL OR verifikasi != 'Terverifikasi') $where_wilayah
");
$q_diteruskan_tdk->execute($params_base);
$diteruskan_belum_verif = $q_diteruskan_tdk->fetch()['total'];

// ========================================
// 2. SELESAI DI MPD
// ========================================
$q_selesai_mpd = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE YEAR(created_at) = ? AND status = 'Selesai di MPD' $where_wilayah
");
$q_selesai_mpd->execute($params_base);
$selesai_mpd = $q_selesai_mpd->fetch()['total'];

// ========================================
// 3. PROSES PEMERIKSAAN MPD
// ========================================
$q_proses_mpd = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE YEAR(created_at) = ? AND status = 'Proses Pemeriksaan MPD' $where_wilayah
");
$q_proses_mpd->execute($params_base);
$proses_mpd = $q_proses_mpd->fetch()['total'];

// ========================================
// STATUS REGISTER (BERDASARKAN NOMOR REGISTER)
// ========================================
$q_sudah_reg = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE YEAR(created_at) = ? AND nomor_register IS NOT NULL AND nomor_register != '' $where_wilayah
");
$q_sudah_reg->execute($params_base);
$sudah_register = $q_sudah_reg->fetch()['total'];

$q_blm_reg = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE YEAR(created_at) = ? AND (nomor_register IS NULL OR nomor_register = '') $where_wilayah
");
$q_blm_reg->execute($params_base);
$belum_register = $q_blm_reg->fetch()['total'];

// ========================================
// DATA CHART PER BULAN (UNTUK SUPERADMIN)
// ========================================
$chart_data = [];
for ($m = 1; $m <= 12; $m++) {
    if ($id_wilayah != 'semua') {
        $q_m = $koneksi->prepare("
            SELECT COUNT(*) as total FROM perkara_mpw 
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ? AND id_kedudukan = ?
        ");
        $q_m->execute([$tahun, $m, $id_wilayah]);
    } else {
        $q_m = $koneksi->prepare("
            SELECT COUNT(*) as total FROM perkara_mpw 
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?
        ");
        $q_m->execute([$tahun, $m]);
    }
    $res_m = $q_m->fetch();
    $chart_data[] = $res_m ? (int)$res_m['total'] : 0;
}
?>

<style>
#page-wrapper {
    background: #f4f7f6;
    padding-bottom: 40px;
}
.page-head-line {
    font-weight: 600;
    color: #555;
    margin-bottom: 25px;
}
.filter-box {
    background: #fff;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.03);
    margin-bottom: 25px;
    border: 1px solid #eaeaea;
}
.chart-container-box {
    background: #fff;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 30px;
    border: 1px solid #eaeaea;
    box-shadow: 0 4px 15px rgba(0,0,0,0.03);
}
.kepatuhan-card {
    background: #fff;
    border-radius: 12px;
    padding: 0;
    margin-bottom: 20px;
    border: 1px solid #eaeaea;
    box-shadow: 0 4px 12px rgba(0,0,0,0.04);
    overflow: hidden;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.kepatuhan-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 18px rgba(0,0,0,0.08);
}
.kepatuhan-item {
    text-align: center;
    padding: 25px 20px;
    color: #fff;
    min-height: 170px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    align-items: center;
}
.bg-total { background: linear-gradient(135deg, #2c3e50, #34495e); }
.bg-diteruskan-v { background: linear-gradient(135deg, #27ae60, #2ecc71); }
.bg-diteruskan-t { background: linear-gradient(135deg, #c0392b, #e74c3c); }
.bg-selesai { background: linear-gradient(135deg, #2471a3, #2980b9); }
.bg-proses { background: linear-gradient(135deg, #d35400, #f39c12); }
.bg-reg-sudah { background: linear-gradient(135deg, #117a65, #16a085); }
.bg-reg-belum { background: linear-gradient(135deg, #78281f, #c0392b); }

.kepatuhan-item h2 {
    margin: 0;
    font-size: 34px;
    font-weight: 700;
    letter-spacing: -1px;
}
.kepatuhan-item p {
    margin: 8px 0 0 0;
    font-size: 14px;
    font-weight: 500;
    opacity: 0.95;
}
.btn-detail-lapor {
    background: rgba(255, 255, 255, 0.2);
    color: #fff !important;
    border: 1px solid rgba(255, 255, 255, 0.4);
    margin-top: 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    padding: 5px 15px;
    transition: all 0.2s;
}
.btn-detail-lapor:hover {
    background: #fff;
    color: #333 !important;
    border-color: #fff;
}
</style>

<div id="page-wrapper">
    <div id="page-inner">

        <div class="row">
            <div class="col-md-12 text-center" style="margin-top: 15px;">
                <h1><b>DASHBOARD SUPERADMIN - MONITORING PERKARA</b></h1>
                <h3 class="page-head-line">PUSAT DATA DAN REKAPITULASI WILAYAH</h3>
            </div>
        </div>

        <!-- ===================================== -->
        <!-- FILTER SUPERADMIN (WILAYAH & TAHUN) -->
        <!-- ===================================== -->
        <div class="row">
            <div class="col-md-12">
                <div class="filter-box">
                    <form method="GET" class="form-inline">
                        <label style="margin-right: 8px; font-weight: 600; color: #444;">Wilayah :</label>
                        <select name="id_wilayah" class="form-control" style="margin-right: 15px; border-radius: 6px; width: 220px;">
                            <option value="semua">-- Semua Wilayah --</option>
                            <?php foreach ($list_wilayah as $w): ?>
                                <option value="<?= $w['id_kedudukan'] ?? $w['id']; ?>" <?= ($id_wilayah == ($w['id_kedudukan'] ?? $w['id']) ? 'selected' : ''); ?>>
                                    <?= htmlspecialchars($w['nama_kedudukan'] ?? $w['nama']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <label style="margin-right: 8px; font-weight: 600; color: #444;">Tahun :</label>
                        <input type="number"
                               name="tahun"
                               class="form-control"
                               value="<?= $tahun ?>"
                               style="width:110px; margin-right: 15px; border-radius: 6px;">

                        <button type="submit" class="btn btn-primary" style="border-radius: 6px; padding: 6px 20px; font-weight: 600;">
                            <i class="fa fa-filter"></i> Tampilkan
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ===================================== -->
        <!-- GRAFIK UTAMA DI ATAS -->
        <!-- ===================================== -->
        <div class="row">
            <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
                <div class="chart-container-box">
                    <h4 class="text-center" style="margin-bottom: 20px; font-weight: 700; color: #333;">
                        Grafik Jumlah Perkara Setiap Bulannya (Tahun <?= $tahun ?>)
                    </h4>
                    <div id="perkaraChartSuper" style="width:100%;height:420px;"></div>
                </div>

                <script type="text/javascript">
                var perkaraChartSuper = echarts.init(document.getElementById('perkaraChartSuper'));
                window.onresize = function() {
                    perkaraChartSuper.resize();
                };

                var optionPerkaraSuper = {
                    tooltip: { trigger: 'axis' },
                    grid: { top: '15%', bottom: '10%', left: '5%', right: '5%', containLabel: true },
                    xAxis: {
                        type: 'category',
                        data: ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
                        axisLine: { lineStyle: { color: '#ccc' } },
                        axisLabel: { color: '#666' }
                    },
                    yAxis: {
                        type: 'value',
                        axisLine: { show: false },
                        axisTick: { show: false },
                        splitLine: { lineStyle: { color: '#f0f0f0' } }
                    },
                    series: [{
                        name: 'JUMLAH PERKARA',
                        type: 'bar',
                        barWidth: '45%',
                        itemStyle: {
                            color: '#34495e',
                            borderRadius: [4, 4, 0, 0]
                        },
                        data: <?php echo json_encode($chart_data); ?>
                    }]
                };
                perkaraChartSuper.setOption(optionPerkaraSuper);
                </script>
            </div>
        </div>

        <!-- ===================================== -->
        <!-- CARD STATISTIK SUPERADMIN -->
        <!-- ===================================== -->
        <div class="row">
            <!-- TOTAL PERKARA -->
            <div class="col-md-3">
                <div class="kepatuhan-card">
                    <div class="kepatuhan-item bg-total">
                        <div>
                            <h2><?= number_format($total_perkara) ?></h2>
                            <p>Total Perkara (<?= $tahun ?>)</p>
                        </div>
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailSuper('total')">
                            Lihat Detail <i class="fa fa-arrow-circle-right"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- DITERUSKAN KE MPW (TERVERIFIKASI) -->
            <div class="col-md-3">
                <div class="kepatuhan-card">
                    <div class="kepatuhan-item bg-diteruskan-v">
                        <div>
                            <h2><?= number_format($diteruskan_terverifikasi) ?></h2>
                            <p>Diteruskan MPW (Terverifikasi)</p>
                        </div>
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailSuper('diteruskan_terverifikasi')">
                            Lihat Detail <i class="fa fa-arrow-circle-right"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- DITERUSKAN KE MPW (TIDAK TERVERIFIKASI) -->
            <div class="col-md-3">
                <div class="kepatuhan-card">
                    <div class="kepatuhan-item bg-diteruskan-t">
                        <div>
                            <h2><?= number_format($diteruskan_belum_verif) ?></h2>
                            <p>Diteruskan MPW (Tdk Verif)</p>
                        </div>
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailSuper('diteruskan_belum_verif')">
                            Lihat Detail <i class="fa fa-arrow-circle-right"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- SELESAI DI MPD -->
            <div class="col-md-3">
                <div class="kepatuhan-card">
                    <div class="kepatuhan-item bg-selesai">
                        <div>
                            <h2><?= number_format($selesai_mpd) ?></h2>
                            <p>Selesai di MPD</p>
                        </div>
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailSuper('selesai_mpd')">
                            Lihat Detail <i class="fa fa-arrow-circle-right"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- PROSES PEMERIKSAAN MPD -->
            <div class="col-md-4">
                <div class="kepatuhan-card">
                    <div class="kepatuhan-item bg-proses">
                        <div>
                            <h2><?= number_format($proses_mpd) ?></h2>
                            <p>Proses Pemeriksaan MPD</p>
                        </div>
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailSuper('proses_mpd')">
                            Lihat Detail <i class="fa fa-arrow-circle-right"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- SUDAH DIREGESTER -->
            <div class="col-md-4">
                <div class="kepatuhan-card">
                    <div class="kepatuhan-item bg-reg-sudah">
                        <div>
                            <h2><?= number_format($sudah_register) ?></h2>
                            <p>Sudah Diregister (Ada No. Register)</p>
                        </div>
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailSuper('sudah_register')">
                            Lihat Detail <i class="fa fa-arrow-circle-right"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- BELUM DIREGESTER -->
            <div class="col-md-4">
                <div class="kepatuhan-card">
                    <div class="kepatuhan-item bg-reg-belum">
                        <div>
                            <h2><?= number_format($belum_register) ?></h2>
                            <p>Belum Diregister (No. Kosong)</p>
                        </div>
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailSuper('belum_register')">
                            Lihat Detail <i class="fa fa-arrow-circle-right"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===================================== -->
        <!-- MODAL DETAIL SUPERADMIN -->
        <!-- ===================================== -->
        <div class="modal fade" id="modalDetailSuper" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content" style="border-radius: 10px; overflow: hidden;">
                    <div class="modal-header" style="background: #34495e; color: #fff;">
                        <button type="button" class="close" data-dismiss="modal" style="color: #fff; opacity: 0.8;">&times;</button>
                        <h4 id="modalTitleSuper" style="margin: 0; font-weight: 600;"><b>Detail Daftar Perkara Superadmin</b></h4>
                    </div>
                    <div class="modal-body" id="modalContentSuper" style="padding: 25px;">
                        <center>Memuat data...</center>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
function showDetailSuper(kategori){
    $('#modalDetailSuper').modal('show');
    $('#modalContentSuper').html('<center><i class="fa fa-spinner fa-spin fa-2x"></i><br>Memuat data...</center>');

    $.get('get_detail_perkara_superadmin.php', {
        tahun: '<?= $tahun ?>',
        id_wilayah: '<?= $id_wilayah ?>',
        kategori: kategori
    }, function(data){
        $('#modalContentSuper').html(data);
    });
}
</script>

<?php
include "footer.php";
?>