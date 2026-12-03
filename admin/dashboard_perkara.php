<?php
include "header.php";
include("../config/koneksi.php");
include("../models/models.php");

$id         = $_SESSION["kode_user"];
$kedudukan  = $_SESSION["kedudukan"];

// ========================================
// FILTER TAHUN PERKARA
// ========================================
$tahun      = $_GET['tahun'] ?? date('Y');

// ========================================
// TOTAL PERKARA (BERDASARKAN KEDUDUKAN & TAHUN)
// ========================================
$q_total = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE id_kedudukan = ?
    AND YEAR(created_at) = ?
");
$q_total->execute([$kedudukan, $tahun]);
$total_perkara = $q_total->fetch()['total'];

// ========================================
// 1. DITERUSKAN KE MPW (TERVERIFIKASI / TIDAK TERVERIFIKASI)
// ========================================
$q_diteruskan_verif = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE id_kedudukan = ?
    AND YEAR(created_at) = ?
    AND status = 'Diteruskan ke MPW'
    AND verifikasi = 'Terverifikasi'
");
$q_diteruskan_verif->execute([$kedudukan, $tahun]);
$diteruskan_terverifikasi = $q_diteruskan_verif->fetch()['total'];

$q_diteruskan_tdk = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE id_kedudukan = ?
    AND YEAR(created_at) = ?
    AND status = 'Diteruskan ke MPW'
    AND (verifikasi IS NULL OR verifikasi != 'Terverifikasi')
");
$q_diteruskan_tdk->execute([$kedudukan, $tahun]);
$diteruskan_belum_verif = $q_diteruskan_tdk->fetch()['total'];

// ========================================
// 2. SELESAI DI MPD
// ========================================
$q_selesai_mpd = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE id_kedudukan = ?
    AND YEAR(created_at) = ?
    AND status = 'Selesai di MPD'
");
$q_selesai_mpd->execute([$kedudukan, $tahun]);
$selesai_mpd = $q_selesai_mpd->fetch()['total'];

// ========================================
// 3. PROSES PEMERIKSAAN MPD
// ========================================
$q_proses_mpd = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE id_kedudukan = ?
    AND YEAR(created_at) = ?
    AND status = 'Proses Pemeriksaan MPD'
");
$q_proses_mpd->execute([$kedudukan, $tahun]);
$proses_mpd = $q_proses_mpd->fetch()['total'];

// ========================================
// STATUS REGISTER (BERDASARKAN KOLOM nomor_register)
// ========================================
$q_sudah_reg = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE id_kedudukan = ?
    AND YEAR(created_at) = ?
    AND nomor_register IS NOT NULL 
    AND nomor_register != ''
");
$q_sudah_reg->execute([$kedudukan, $tahun]);
$sudah_register = $q_sudah_reg->fetch()['total'];

$q_blm_reg = $koneksi->prepare("
    SELECT COUNT(*) as total
    from perkara_mpw
    WHERE id_kedudukan = ?
    AND YEAR(created_at) = ?
    AND (nomor_register IS NULL OR nomor_register = '')
");
$q_blm_reg->execute([$kedudukan, $tahun]);
$belum_register = $q_blm_reg->fetch()['total'];

// ========================================
// DATA CHART PER BULAN LANGSUNG KE DB
// ========================================
$chart_data = [];
for ($m = 1; $m <= 12; $m++) {
    $q_m = $koneksi->prepare("
        SELECT COUNT(*) as total 
        FROM perkara_mpw 
        WHERE id_kedudukan = ? 
        AND YEAR(created_at) = ? 
        AND MONTH(created_at) = ?
    ");
    $q_m->execute([$kedudukan, $tahun, $m]);
    $res_m = $q_m->fetch();
    $chart_data[] = $res_m ? (int)$res_m['total'] : 0;
}
?>

<style>
/* Modern UI/UX Styling */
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
.bg-total { background: linear-gradient(135deg, #2980b9, #3498db); }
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

<!-- /. NAV SIDE  -->
<div id="page-wrapper">
    <div id="page-inner">

        <div class="row">
            <div class="col-md-12 text-center" style="margin-top: 15px;">
                <h1><b>DASHBOARD PERKARA</b></h1>
                <h3 class="page-head-line">WILAYAH <?php echo getWilayah($koneksi, $kedudukan);?></h3>
            </div>
        </div>

        <!-- ===================================== -->
        <!-- FILTER TAHUN SAJA -->
        <!-- ===================================== -->
        <div class="row">
            <div class="col-md-12">
                <div class="filter-box">
                    <form method="GET" class="form-inline">
                        <label style="margin-right: 10px; font-weight: 600; color: #444;">Tahun Perkara :</label>
                        <input type="number"
                               name="tahun"
                               class="form-control"
                               value="<?= $tahun ?>"
                               style="width:130px; margin-right: 10px; border-radius: 6px;">

                        <button type="submit" class="btn btn-primary" style="border-radius: 6px; padding: 6px 20px; font-weight: 600;">
                            <i class="fa fa-filter"></i> Tampilkan
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ===================================== -->
        <!-- GRAFIK UTAMA DI PINDAH KE ATAS -->
        <!-- ===================================== -->
        <div class="row">
            <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
                <div class="chart-container-box">
                    <h4 class="text-center" style="margin-bottom: 20px; font-weight: 700; color: #333;">
                        Jumlah Perkara Setiap Bulannya Pada Tahun <?php echo $tahun;?>
                    </h4>
                    <div id="perkaraChart" style="width:100%;height:420px;"></div>
                </div>

                <script type="text/javascript">
                var perkaraChart = echarts.init(document.getElementById('perkaraChart'));
                window.onresize = function() {
                    perkaraChart.resize();
                };

                var optionPerkara = {
                    tooltip: {
                        trigger: 'axis'
                    },
                    grid: {
                        top: '15%',
                        bottom: '10%',
                        left: '5%',
                        right: '5%',
                        containLabel: true
                    },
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
                            color: '#2c3e50',
                            borderRadius: [4, 4, 0, 0]
                        },
                        data: <?php echo json_encode($chart_data); ?>
                    }]
                };
                perkaraChart.setOption(optionPerkara);
                </script>
            </div>
        </div>

        <!-- ===================================== -->
        <!-- CARD STATISTIK STATUS PERKARA -->
        <!-- ===================================== -->
        <div class="row">
            <!-- TOTAL PERKARA -->
            <div class="col-md-3">
                <div class="kepatuhan-card">
                    <div class="kepatuhan-item bg-total">
                        <div>
                            <h2><?= number_format($total_perkara) ?></h2>
                            <p>Total Perkara Tahun <?= $tahun ?></p>
                        </div>
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailPerkara('total')">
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
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailPerkara('diteruskan_terverifikasi')">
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
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailPerkara('diteruskan_belum_verif')">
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
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailPerkara('selesai_mpd')">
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
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailPerkara('proses_mpd')">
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
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailPerkara('sudah_register')">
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
                        <button class="btn btn-default btn-detail-lapor" onclick="showDetailPerkara('belum_register')">
                            Lihat Detail <i class="fa fa-arrow-circle-right"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===================================== -->
        <!-- MODAL DETAIL PERKARA -->
        <!-- ===================================== -->
        <div class="modal fade" id="modalDetailPerkara" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content" style="border-radius: 10px; overflow: hidden;">
                    <div class="modal-header" style="background: #2c3e50; color: #fff;">
                        <button type="button" class="close" data-dismiss="modal" style="color: #fff; opacity: 0.8;">&times;</button>
                        <h4 id="modalTitlePerkara" style="margin: 0; font-weight: 600;"><b>Detail Daftar Perkara</b></h4>
                    </div>
                    <div class="modal-body" id="modalContentPerkara" style="padding: 25px;">
                        <center>Memuat data...</center>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
function showDetailPerkara(kategori){
    $('#modalDetailPerkara').modal('show');
    $('#modalContentPerkara').html('<center><i class="fa fa-spinner fa-spin fa-2x"></i><br>Memuat data...</center>');

    $.get('get_detail_perkara.php', {
        tahun: '<?= $tahun ?>',
        kategori: kategori,
        kedudukan: '<?= $kedudukan ?>' // <--- Mengirim kedudukan langsung dari PHP utama
    }, function(data){
        $('#modalContentPerkara').html(data);
    });
}
</script>

<?php
include "footer.php";
?>