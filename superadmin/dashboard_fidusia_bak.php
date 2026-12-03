<?php
include "header.php";
include("../config/koneksi.php");
include("../models/models_fidusia.php");

$tahunIni = date('Y');
$bulanSekarang = date('n'); // bulan angka
$tahunSekarang = date('Y');

// Ambil data grafik bulanan
$dataChart = getChartLaporanTahunanSuper($koneksi, $tahunIni);
$jumlahTahunIni = array_sum($dataChart);

// Ambil top jenis transaksi
$topJenis = getTopJenisTransaksiSuper($koneksi);

// Ambil data terlambat upload per kedudukan
$sqlKedudukan = "SELECT 
                    k.nama_kedudukan, COUNT(*) AS total 
                 FROM laporan_entitas AS le
                 JOIN notaris AS n ON le.id_notaris = n.id_notaris
                 JOIN kedudukan AS k ON n.id_kedudukan = k.id_kedudukan
                 WHERE le.status_pelanggaran='1'
                 AND MONTH(le.tanggal) = :bulan
                 AND YEAR(le.tanggal) = :tahun
                 GROUP BY k.nama_kedudukan
                 ORDER BY total DESC";
$stmtKedudukan = $koneksi->prepare($sqlKedudukan);
$stmtKedudukan->execute([
    'bulan' => $bulanSekarang,
    'tahun' => $tahunSekarang
]);
$dataKedudukan = $stmtKedudukan->fetchAll(PDO::FETCH_ASSOC);

$sqlKedudukanAll = "SELECT 
                    k.id_kedudukan,
                    k.nama_kedudukan, COUNT(*) AS total 
                 FROM laporan_entitas AS le
                 JOIN notaris AS n ON le.id_notaris = n.id_notaris
                 JOIN kedudukan AS k ON n.id_kedudukan = k.id_kedudukan
                 GROUP BY k.id_kedudukan, k.nama_kedudukan
                 ORDER BY total DESC";
$stmtKedudukanAll = $koneksi->prepare($sqlKedudukanAll);
$stmtKedudukanAll->execute();
$dataKedudukanAll = $stmtKedudukanAll->fetchAll(PDO::FETCH_ASSOC);

$kedudukanLabels = [];
$kedudukanTotals = [];
foreach ($dataKedudukanAll as $row) {
    $kedudukanLabels[] = $row['nama_kedudukan'];
    $kedudukanTotals[] = (int)$row['total'];
}

$sqlNotarisPerKedudukan = "SELECT 
                                kd.id_kedudukan,
                                kd.nama_kedudukan,
                                COUNT(DISTINCT le.id_notaris) AS jumlah_notaris
                           FROM laporan_entitas le
                           JOIN notaris n ON le.id_notaris = n.id_notaris
                           JOIN kedudukan kd ON n.id_kedudukan = kd.id_kedudukan
                           WHERE le.id_notaris != 251
                           AND le.judul_akta != 'NIHIL'
                           GROUP BY kd.nama_kedudukan
                           ORDER BY jumlah_notaris DESC";

$stmtNotarisPerKedudukan = $koneksi->prepare($sqlNotarisPerKedudukan);
$stmtNotarisPerKedudukan->execute();
$dataNotarisPerKedudukan = $stmtNotarisPerKedudukan->fetchAll(PDO::FETCH_ASSOC);

$npkLabels = array_column($dataNotarisPerKedudukan, 'nama_kedudukan');
$npkTotals = array_column($dataNotarisPerKedudukan, 'jumlah_notaris');
$npkIDs    = array_column($dataNotarisPerKedudukan, 'id_kedudukan');
$totalNotaris = array_sum($npkTotals);

?>
<style>
    .container-topjenis {
        display: flex;
        flex-wrap: wrap;
        gap: 25px;
        margin-top: 40px;
        justify-content: flex-start;
    }
    .card-transaksi {
        flex: 1 1 calc(33.333% - 25px);
        background: linear-gradient(to bottom right, #ffffff, #f0f3f8);
        padding: 30px 25px;
        border-radius: 16px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        text-align: center;
        min-width: 240px;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }
    .card-transaksi:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 18px rgba(0,0,0,0.15);
    }
    .card-transaksi h3 {
        margin: 0;
        font-size: 1.6rem;
        color: #0B1D51;
    }
    .card-transaksi p {
        margin-top: 12px;
        font-size: 2rem;
        font-weight: bold;
        color: #333;
    }
    .card-transaksi a {
        display: inline-block;
        margin-top: 20px;
        background-color: #0B1D51;
        color: #fff;
        padding: 12px 26px;
        border-radius: 10px;
        font-size: 1.1rem;
        font-weight: 600;
        text-decoration: none;
        transition: background-color 0.3s ease;
    }
    .card-transaksi a:hover {
        background-color: #1a2e7a;
    }
    @media (max-width: 768px) {
        .card-transaksi {
            flex: 1 1 100%;
        }
    }
</style>

<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 align="center"><b>DASHBOARD APLIKASI LAPORAN FIDUSIA</b></h1>
            </div>
        </div>

        <!-- Grafik Laporan Bulanan -->
        <div class="row">
        <div class="col-lg-12">
            <center>
            <h4><b>Jumlah Laporan Tahun <?= $tahunIni; ?> : <?= $jumlahTahunIni; ?> Laporan</b></h4>
            <h4><b>Jumlah Laporan Setiap Bulannya Pada Tahun <?= $tahunIni; ?></b></h4>
            </center><br>
            <div id="firtsChart" style="width: 100%;height:470px;"></div>
            <script type="text/javascript">
            var firtsChart = echarts.init(document.getElementById('firtsChart'));
            window.onresize = function() { firtsChart.resize(); };

            var bulanLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            var tahunSekarang = <?= json_encode($tahunIni); ?>;

            var option = {
                tooltip: { trigger: 'axis' },
                legend: { data: ['JUMLAH LAPORAN PER BULAN'] },
                xAxis: { data: bulanLabels },
                yAxis: {},
                series: [{
                name: 'JUMLAH LAPORAN PER BULAN',
                type: 'bar',
                barWidth: '50%',
                itemStyle: { color: '#0B1D51' },
                data: <?= json_encode(array_values($dataChart)); ?>
                }]
            };

            firtsChart.setOption(option);

            // Fungsi untuk dapatkan akhir bulan
            function getLastDayOfMonth(year, month) {
                return new Date(year, month, 0).getDate(); // bulan 1-12
            }

            // Event klik bar chart
            firtsChart.on('click', function (params) {
                var bulanIndex = params.dataIndex + 1; // index mulai 0, jadi tambah 1
                var bulan = bulanIndex.toString().padStart(2, '0'); // ubah ke format 2 digit
                var tahun = tahunSekarang;

                // Tentukan tgl awal dan akhir bulan
                var tglA = tahun + '-' + bulan + '-01';
                var tglB = tahun + '-' + bulan + '-' + getLastDayOfMonth(tahun, bulan);

                // Redirect
                var url = 'daftar_laporan_entitas?tgl_a=' + tglA + '&tgl_b=' + tglB;
                window.location.href = url;
            });
            </script>
        </div>
        </div>


        <!-- Grafik Per Kedudukan -->
        <div class="row" style="margin-top: 50px;">
        <div class="col-lg-12">
            <center><h4><b>Jumlah Laporan per Kedudukan</b></h4></center>
            <div id="kedudukanChart" style="width: 100%;height:470px;"></div>
            <script type="text/javascript">
            var kedudukanChart = echarts.init(document.getElementById('kedudukanChart'));
            window.onresize = function() { kedudukanChart.resize(); };

            // Data dari PHP
            var kedudukanLabels = <?= json_encode(array_column($dataKedudukanAll, 'nama_kedudukan')); ?>;
            var kedudukanTotals = <?= json_encode(array_column($dataKedudukanAll, 'total')); ?>;
            var kedudukanIDs    = <?= json_encode(array_column($dataKedudukanAll, 'id_kedudukan')); ?>;

            // Buat chart
            var optionKedudukan = {
                tooltip: { trigger: 'axis' },
                xAxis: { type: 'category', data: kedudukanLabels },
                yAxis: { type: 'value' },
                series: [{
                data: kedudukanTotals,
                type: 'bar',
                itemStyle: { color: '#1a73e8' }
                }]
            };
            kedudukanChart.setOption(optionKedudukan);

            // Event klik chart -> redirect
            kedudukanChart.on('click', function (params) {
                var index = params.dataIndex; // posisi bar yang diklik
                var idKedudukan = kedudukanIDs[index];

                // Tanggal awal & akhir otomatis
                var tglA = '<?= date("Y") ?>-01-01';
                var tglB = '<?= date("Y-m-d") ?>';

                // Redirect ke halaman daftar
                var url = 'daftar_laporan_entitas?tgl_a=' + tglA +
                        '&tgl_b=' + tglB +
                        '&id_kedudukan=' + idKedudukan;

                window.location.href = url;
            });
            </script>
        </div>
        </div>

        <!-- Grafik Jumlah Notaris per Kedudukan yang Melaporkan Laporan Fidusia -->
        <div class="row" style="margin-top: 50px;">
            <div class="col-lg-12">

                <div id="notarisPerKedudukanChart" style="width: 100%;height:470px;"></div>

                <script type="text/javascript">
                var npkChart = echarts.init(document.getElementById('notarisPerKedudukanChart'));
                window.onresize = function() { npkChart.resize(); };

                var npkLabels = <?= json_encode($npkLabels); ?>;
                var npkTotals = <?= json_encode($npkTotals); ?>;
                var npkIDs    = <?= json_encode($npkIDs); ?>;
                var totalNotaris = <?= $totalNotaris ?>;

                var optionNPK = {
                    title: {
                        text: 'Jumlah Notaris yang Melaporkan Laporan Fidusia per Kedudukan',
                        subtext: 'Total Notaris: ' + totalNotaris,
                        left: 'center'
                    },
                    tooltip: { trigger: 'axis' },
                    xAxis: {
                        type: 'category',
                        data: npkLabels
                    },
                    yAxis: {
                        type: 'value'
                    },
                    series: [{
                        name: "Jumlah Notaris",
                        data: npkTotals,
                        type: 'bar',
                        itemStyle: { color: '#e67e22' }
                    }]
                };

                npkChart.setOption(optionNPK);

                // Klik grafik -> redirect ke rekap_data_entitas
                npkChart.on('click', function (params) {
                    var index = params.dataIndex;
                    var idKedudukan = npkIDs[index];

                    var tglA = "2025-05-01";
                    var tglB = "2025-12-10";

                    var url = "rekap_data_entitas?tgl_a=" + tglA +
                            "&tgl_b=" + tglB +
                            "&id_kedudukan=" + idKedudukan;

                    window.location.href = url;
                });
                </script>
            </div>
        </div>
        
        <!-- Ringkasan -->
        <h4 style="margin-top: 40px;"><b>Ringkasan Laporan Anda</b></h4>
        <div class="container-topjenis">
            <div class="card-transaksi">
                <h3>Total Laporan Fidusia</h3>
                <p><?= jmlLaporanSuperUser($koneksi, "All"); ?> Laporan</p>
                <a href="daftar_laporan_entitas">Lihat Semua</a>
            </div>

            <?php foreach ($topJenis as $row): ?>
                <div class="card-transaksi">
                    <h3><?= htmlspecialchars($row['jenis_transaksi']) ?></h3>
                    <p><?= $row['jumlah']; ?> Laporan</p>
                    <a href="daftar_laporan_entitas?jenis_transaksi=<?= urlencode($row['jenis_transaksi']) ?>">Lihat Detail</a>
                </div>
            <?php endforeach; ?>
        </div>

        <h4 style="margin-top: 50px;"><b>Notaris yang baru saja menyampaikan laporan fidusia berkala</b></h4>
        <div class="table-responsive">
            <table id="rekapTable-serverside" class="table table-bordered table-striped" style="width:100%">
                <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Notaris</th>
                    <th>Kedudukan</th>
                    <th>Nomor Akta</th>
                    <th>Tanggal Akta</th>
                    <th>Pemberi Fidusia</th>
                    <th>Penerima Fidusia</th>
                    <th>Nomor Sertifikat</th>
                    <th>Jenis Transaksi</th>
                    <th>Tanggal Penginputan</th>
                </tr>
                </thead>
            </table>
        </div>

        <!-- Tabel Kedudukan terlambat Upload -->
        <!-- <div class="row" style="margin-top: 50px;">
            <div class="col-lg-12">
                <center>
                    <h4><b>Data Kedudukan yang terlambat Upload - 
                        <?= date('F', mktime(0, 0, 0, $bulanSekarang, 1)); ?> <?= $tahunSekarang; ?>
                    </b></h4>
                </center>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead style="background-color:#0B1D51; color:white;">
                            <tr>
                                <th>No</th>
                                <th>Kedudukan</th>
                                <th>Total terlambat Upload</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($dataKedudukan) > 0): ?>
                                <?php $no=1; foreach ($dataKedudukan as $row): ?>
                                    <tr>
                                        <td><?= $no++; ?></td>
                                        <td><?= htmlspecialchars($row['nama_kedudukan']); ?></td>
                                        <td><?= $row['total']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3" class="text-center">Tidak ada data terlambat upload bulan ini</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div> -->
    </div>
</div>
<?php include "footer.php"; ?>
