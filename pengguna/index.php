<?php
include "header.php";
include("../config/koneksi.php");
include("../models/models.php");
$id = $_SESSION["kode_user"];

// --- CEK NIK NOTARIS (PDO STYLE) ---
try {
    $stmt = $koneksi->prepare("SELECT nik FROM notaris WHERE id_notaris = :id");
    $stmt->bindParam(':id', $id);
    $stmt->execute();
    $dataNotaris = $stmt->fetch(PDO::FETCH_ASSOC);

    // Modal muncul jika NIK null, kosong, atau cuma spasi
    $showModal = (empty($dataNotaris['nik']) || trim($dataNotaris['nik']) == '') ? true : false;

     // Default
    $showModalFidusia = false;

    // Kalau NIK sudah ada, cek rekap fidusia bulan ini
    if (!$showModal) {
        $showModalFidusia = false;
        $bulanKurang = [];

        if(!$showModal){

            $tahun = date('Y');
            $bulanSekarang = date('n');

            for($i=1;$i<$bulanSekarang;$i++){

                $bulan = sprintf("%04d-%02d-01",$tahun,$i);

                $cek = $koneksi->prepare("
                    SELECT COUNT(*) jml
                    FROM rekap_fidusia
                    WHERE id_notaris=:id
                    AND bulan=:bulan
                ");

                $cek->execute([
                    ':id'=>$id,
                    ':bulan'=>$bulan
                ]);

                $hasil = $cek->fetch(PDO::FETCH_ASSOC);

                if($hasil['jml']==0){

                    $showModalFidusia = true;
                    $bulanKurang[] = $bulan;

                }

            }

        }
    }
} catch (PDOException $e) {
    $showModal = false; 
}
?>

<!-- /. NAV SIDE  -->
<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 class="page-head-line" align="center"><b>DASHBOARD APLIKASI LAPORAN NOTARIS</b></h1>
            </div>
        </div>
        <div class="row">
            <?php echo notifUpload($koneksi, $id, date('Y-m-d H:i:s'));?>
        </div>

        <div class="containercustom">  
            <div class="card">
                <div class="face face1">
                    <div class="content">
                        <center><img src="<?=$url;?>assets/img/clipboard.png"></center>
                        <h3>Jumlah Laporan</h3>
                    </div>
                </div>
                <div class="face face2">
                    <div class="content">
                        <p><?php echo jmlLaporan($koneksi,$id,"All");?> File</p>
                        <a href="daftar_laporan.php">Daftar Laporan</a>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="face face1">
                    <div class="content">
                        <center><img src="<?=$url;?>assets/img/laporan_belum.png"></center>
                        <h3>Laporan Belum Terverifikasi</h3>
                    </div>
                </div>
                <div class="face face2">
                    <div class="content">
                        <p><?php echo jmlLaporan($koneksi,$id,"Laporan Terkirim");?> Laporan</p>
                        <a href="daftar_laporan.php?status=Laporan%20Terkirim">Daftar Laporan</a>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="face face1">
                    <div class="content">
                        <center><img src="<?=$url;?>assets/img/laporan_terverifikasi.png"></center>
                        <h3>Jumlah Laporan Terverifikasi</h3>
                    </div>
                </div>
                <div class="face face2">
                    <div class="content">
                        <p><?php echo jmlLaporan($koneksi,$id,"Terverifikasi");?> Laporan</p>
                        <a href="daftar_laporan.php?status=Terverifikasi">Daftar Laporan</a>
                    </div>
                </div>
            </div>            
        </div>

        <div class="containercustom">
            <div class="card">
                <div class="face face1">
                    <div class="content">
                        <center><img src="<?=$url;?>assets/img/laporan_ditolak.png"></center>
                        <h3>Jumlah Laporan Ditolak</h3>
                    </div>
                </div>
                <div class="face face2">
                    <div class="content">
                        <p><?php echo jmlLaporan($koneksi,$id,"Ditolak");?> File</p>
                        <a href="daftar_laporan.php?status=ditolak">Daftar Laporan</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL WAJIB ISI NIK -->
<div class="modal fade" id="modalNik" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" aria-hidden="true" data-backdrop="static" data-keyboard="false">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #d9534f; color: white;">
                <h4 class="modal-title text-center"><b><i class="fa fa-warning"></i> PERINGATAN: WAJIB ISI NIK</b></h4>
            </div>
            <form action="<?=$url;?>act/proses_update_nik.php" method="POST">
                <div class="modal-body">
                    <div class="alert alert-danger">
                        Yth. Bapak/Ibu Notaris, Anda <b>wajib menginput NIK</b> untuk dapat menggunakan fitur aplikasi ini.
                    </div>
                    <div class="form-group">
                        <label>Nomor Induk Kependudukan (16 Digit):</label>
                        <input type="text" name="nik" class="form-control" placeholder="Input NIK sesuai KTP" required onkeypress="return isNumberKey(event)" maxlength="16" minlength="16" autocomplete="off">
                        <input type="hidden" name="id_notaris" value="<?php echo $id; ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="update_nik" class="btn btn-primary btn-block">SIMPAN DATA NIK</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL WAJIB REKAP FIDUSIA -->
<div class="modal fade" id="modalFidusia"
     tabindex="-1"
     role="dialog"
     data-backdrop="static"
     data-keyboard="false">

    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header"
                 style="background:#f0ad4e;color:#fff;">
                <h4 class="modal-title">
                    <i class="fa fa-warning"></i>
                    <b>WAJIB MENGISI REKAP AKTA FIDUSIA</b>
                </h4>
            </div>

            <form action="<?=$url;?>act/proses_rekap_fidusia.php" method="POST">

                <div class="modal-body">

                    <div class="alert alert-warning">
                        Silakan lengkapi rekap akta fidusia yang belum diisi di bawah ini.
                        <br><br>
                        Silakan mengisi jumlah akta fidusia terlebih dahulu sebelum menggunakan aplikasi. 
                        <b> Jika Nihil, isi 0 saja </b>
                        <br> 
                        Untuk Melihat Rekap Fidusia Anda Jika Memang sama dengan Sistem Kabayan = 
                        <a href="<?= $url; ?>pengguna/dashboard_fidusia" target="_blank"> Link </a>
                    </div>

                    <?php foreach($bulanKurang as $bulan){ ?>

                        <div class="form-group">

                            <label>
                                <?=date('F Y',strtotime($bulan));?>
                            </label>

                            <input
                                type="hidden"
                                name="bulan[]"
                                value="<?=$bulan;?>">

                            <input
                                type="number"
                                class="form-control"
                                name="jumlah_akta_fidusia[]"
                                min="0"
                                placeholder="Masukkan jumlah akta fidusia"
                                required>

                        </div>

                        <?php } ?>

                    <input type="hidden"
                           name="id_notaris"
                           value="<?=$id;?>">

                </div>

                <div class="modal-footer">

                    <button class="btn btn-success btn-block"
                            type="submit"
                            name="simpan">
                        SIMPAN REKAP FIDUSIA
                    </button>

                </div>

            </form>

        </div>
    </div>
</div>

<?php
include "footer.php";
?>

<script>

function isNumberKey(evt){
    var charCode = (evt.which) ? evt.which : event.keyCode;

    if(charCode > 31 && (charCode < 48 || charCode > 57))
        return false;

    return true;
}

$(document).ready(function(){

    <?php if($showModal){ ?>
        $('#modalNik').modal('show');
    <?php } elseif($showModalFidusia){ ?>
        $('#modalFidusia').modal('show');
    <?php } ?>

});

</script>