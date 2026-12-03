<?php
// pengguna/pemeriksaan_protokol.php
session_save_path('../login/session');
session_start();
include "header.php";
include "../config/koneksi.php";
include "../models/models_pemeriksaan_protokol.php";
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['email']) || (int)$_SESSION['user_role'] !== 2) {
    echo "<script>alert('Akses ditolak.'); window.location='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "login/index.php';</script>";
    exit;
}

function eU($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$id_notaris = (int)$_SESSION['kode_user'];
$profil     = getProfilNotarisProtokol($koneksi, $id_notaris);
$riwayat    = getPemeriksaanPanduanByNotaris($koneksi, $id_notaris);

$hasParamId = isset($_GET['id_pemeriksaan']) && (int)$_GET['id_pemeriksaan'] > 0;
$selectedId = $hasParamId
    ? (int)$_GET['id_pemeriksaan']
    : (!empty($riwayat[0]['id_pemeriksaan']) ? (int)$riwayat[0]['id_pemeriksaan'] : 0);

$detail = $selectedId > 0 ? getDetailPemeriksaanPanduanById($koneksi, $selectedId) : null;
if ($detail && (int)$detail['id_notaris'] !== $id_notaris) $detail = null;

$activeTab  = in_array($_GET['tab'] ?? '', ['mulai', 'hasil', 'detail'], true)
    ? $_GET['tab']
    : ($hasParamId && $detail ? 'detail' : 'mulai');

$tahunForm  = (int)($detail['tahun'] ?? date('Y'));
$statusNow  = (string)($detail['status_pemeriksaan'] ?? '');
$sudahKirim = $detail && in_array($statusNow, ['Terkirim', 'Dijadwalkan', 'Sudah Diperiksa', 'Dinilai'], true);
?>
<div id="page-wrapper" style="background-color:#EAF5F8;">
    <div id="page-inner">
        <h1 class="page-head-line text-center" style="color:#0B2447;border-bottom:2px solid #007BFF;padding-bottom:10px;">
            Pemeriksaan Protokol Notaris (Wilayah Sulawesi Selatan)
        </h1>

        <?php if (!$profil): ?>
            <div class="alert alert-danger">Data profil notaris tidak ditemukan. Silakan lengkapi profil terlebih dahulu.</div>
        <?php else: ?>
            <?php if ($detail && $statusNow === 'Perlu Koreksi'): ?>
                <div class="alert alert-warning">
                    <strong>Perlu Koreksi oleh MPD:</strong><br><?=nl2br(eU($detail['catatan_koreksi'] ?? '-'))?>
                </div>
            <?php elseif ($sudahKirim): ?>
                <div class="alert alert-info">
                    Pemeriksaan Protokol Tahun <strong><?=eU($detail['tahun'])?></strong> berstatus <strong><?=eU($statusNow)?></strong>.
                    Pantau jadwal (paling lambat 5 hari kerja sebelum pemeriksaan) & BAP pada tab <strong>Hasil Pemeriksaan</strong> dan <strong>Detail Pemeriksaan Protokol</strong>.
                </div>
            <?php endif; ?>

            <ul class="nav nav-tabs" role="tablist">
                <li class="<?=$activeTab === 'mulai' ? 'active' : ''?>"><a href="#tab_mulai" role="tab" data-toggle="tab">+ Mulai Pemeriksaan Protokol</a></li>
                <li class="<?=$activeTab === 'hasil' ? 'active' : ''?>"><a href="#tab_hasil" role="tab" data-toggle="tab">Hasil Pemeriksaan</a></li>
                <li class="<?=$activeTab === 'detail' ? 'active' : ''?>"><a href="#tab_detail" role="tab" data-toggle="tab">Detail Pemeriksaan Protokol</a></li>
            </ul>

            <div class="tab-content" style="background:#fff;padding:20px;border:1px solid #ddd;border-top:none;">
                <div class="tab-pane fade <?=$activeTab === 'mulai' ? 'in active' : ''?>" id="tab_mulai">
                    <div class="well well-sm">
                        <strong><?=eU($profil['nama'])?></strong> — Notaris <?=eU($profil['nama_kedudukan'] ?? '')?>
                    </div>

                    <?php if ($sudahKirim && $statusNow !== 'Perlu Koreksi'): ?>
                        <div class="alert alert-success">
                            <strong>Pemeriksaan sudah dikirim.</strong> Status: <strong><?=eU($statusNow)?></strong>
                            <?=!empty($detail['tanggal_kirim']) ? ' (Dikirim: ' . eU($detail['tanggal_kirim']) . ')' : ''?>.
                        </div>
                    <?php endif; ?>

                    <form action="<?=eU($url)?>act/pemeriksaan-protokol_proses.php" method="POST">
                        <input type="hidden" name="aksi" value="simpan_notaris">
                        <input type="hidden" name="id_notaris" value="<?=$id_notaris?>">
                        <?php if (!empty($detail['id_pemeriksaan'])): ?>
                            <input type="hidden" name="id_pemeriksaan" value="<?=(int)$detail['id_pemeriksaan']?>">
                        <?php endif; ?>

                        <div class="form-group">
                            <label>Tahun Pemeriksaan</label>
                            <input type="number" name="tahun" class="form-control" value="<?=$tahunForm?>" min="2020" max="2099" required>
                        </div>

                        <div class="panel panel-default">
                            <div class="panel-heading"><strong>1. Kantor Notaris & Alamat (Otomatis dari Profil)</strong></div>
                            <div class="panel-body">
                                <div class="form-group">
                                    <label>Alamat Kantor (Sesuai Pangkalan Data MPDN)</label>
                                    <input type="text" name="alamat_kantor_profil" class="form-control" value="<?=eU($profil['alamat'] ?? '')?>" readonly>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Telp. Kantor</label>
                                            <input type="text" name="no_telp_profil" class="form-control" value="<?=eU($profil['telepon'] ?? '')?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Alamat Rumah</label>
                                            <input type="text" name="alamat_rumah_profil" class="form-control" value="<?=eU($detail['alamat_rumah'] ?? ($profil['alamat_rumah'] ?? ($profil['alamat'] ?? '')))?>" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="panel panel-default">
                            <div class="panel-heading"><strong>2–4. Surat Pengangkatan, BA Sumpah & Cuti Notaris</strong></div>
                            <div class="panel-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Nomor & Tanggal SK Pengangkatan</label>
                                            <input type="text" name="no_tgl_sk_pengangkatan" class="form-control" value="<?=eU($detail['no_tgl_sk_pengangkatan'] ?? ($profil['sk'] ?? ''))?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Nomor & Tanggal BA Pengambilan Sumpah Jabatan</label>
                                            <input type="text" name="no_tgl_ba_sumpah" class="form-control" value="<?=eU($detail['no_tgl_ba_sumpah'] ?? ($profil['no_ba_pelantikan'] ?? ''))?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Surat Keterangan Cuti Tahun Berjalan (isi 0 jika tidak ada)</label>
                                            <input type="text" name="no_tgl_sk_cuti" class="form-control" value="<?=eU($detail['no_tgl_sk_cuti'] ?? '0')?>" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Sertifikat Cuti (isi 0 jika tidak ada)</label>
                                            <input type="text" name="no_tgl_sertifikat_cuti" class="form-control" value="<?=eU($detail['no_tgl_sertifikat_cuti'] ?? '0')?>" required>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="panel panel-default">
                            <div class="panel-heading"><strong>6–10. Protokol Notaris, Arsip, Penjilidan, Laporan Bulanan & Uji Petik</strong></div>
                            <div class="panel-body">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>Protokol Notaris (Minuta, Repertorium, Legalisasi, Waarmerking, Klapper, Protes, Wasiat & Buku Lain)</label>
                                            <select name="status_repertorium" class="form-control" required>
                                                <option value="Ada" <?=($detail['status_repertorium'] ?? 'Ada') === 'Ada' ? 'selected' : ''?>>Sesuai Peraturan</option>
                                                <option value="Tidak Ada" <?=($detail['status_repertorium'] ?? '') === 'Tidak Ada' ? 'selected' : ''?>>Tidak Sesuai Peraturan</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>Keadaan Arsip (Keamanan, Kebersihan & Kerapian)</label>
                                            <select name="status_keadaan_arsip" class="form-control" required>
                                                <option value="Ada" <?=($detail['status_keadaan_arsip'] ?? 'Ada') === 'Ada' ? 'selected' : ''?>>Sesuai Peraturan</option>
                                                <option value="Tidak Ada" <?=($detail['status_keadaan_arsip'] ?? '') === 'Tidak Ada' ? 'selected' : ''?>>Tidak Sesuai Peraturan</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>Penjilidan Minuta & Warkah (Maks. 50 Akta/Buku)</label>
                                            <select name="kondisi_penjilidan" class="form-control" required>
                                                <option value="Baik" <?=($detail['kondisi_penjilidan'] ?? 'Baik') === 'Baik' ? 'selected' : ''?>>Sesuai Peraturan</option>
                                                <option value="Kurang" <?=($detail['kondisi_penjilidan'] ?? '') === 'Kurang' ? 'selected' : ''?>>Tidak Sesuai Peraturan</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>Uji Petik Akta (Pasal 38, 42, 44, 48 & Warkah)</label>
                                            <select name="uji_petik_pasal_38" class="form-control" required>
                                                <option value="Sesuai" <?=($detail['uji_petik_pasal_38'] ?? 'Sesuai') === 'Sesuai' ? 'selected' : ''?>>Sesuai Peraturan</option>
                                                <option value="Tidak Sesuai" <?=($detail['uji_petik_pasal_38'] ?? '') === 'Tidak Sesuai' ? 'selected' : ''?>>Tidak Sesuai Peraturan</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="panel panel-default">
                            <div class="panel-heading"><strong>13. Sarana Kantor (Kertas A3 80gr / 30 Baris, Papan Nama 100x40 / 150x60 / 200x80 cm)</strong></div>
                            <div class="panel-body">
                                <div class="row">
                                    <?php foreach ([
                                        'jml_komputer' => 'Komputer / PC', 'jml_laptop' => 'Laptop',
                                        'jml_mesin_ketik' => 'Mesin Ketik', 'jml_meja' => 'Meja',
                                        'jml_lemari' => 'Lemari', 'jml_kursi_tamu' => 'Kursi Tamu',
                                        'jml_filling_kabinet' => 'Filling Kabinet', 'jml_telp_fax' => 'Mesin Fax / Telp',
                                    ] as $fName => $fLbl): ?>
                                        <div class="col-md-3"><div class="form-group"><label><?=eU($fLbl)?></label><input type="number" name="<?=eU($fName)?>" class="form-control" min="0" value="<?=(int)($detail[$fName] ?? 0)?>" required></div></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="panel panel-default">
                            <div class="panel-heading"><strong>9, 11, 12, 14–15. Laporan Bulanan, Penyerahan Protokol, Pegawai, Jam Kerja & Sanksi</strong></div>
                            <div class="panel-body">
                                <div class="row">
                                    <div class="col-md-4"><div class="form-group"><label>Laporan Bulanan (Akta, Wasiat, Fidusia)</label><select name="status_laporan_bulanan" class="form-control" required><option value="Ada" <?=($detail['status_laporan_bulanan'] ?? 'Ada') === 'Ada' ? 'selected' : ''?>>Ada</option><option value="Tidak Ada" <?=($detail['status_laporan_bulanan'] ?? '') === 'Tidak Ada' ? 'selected' : ''?>>Tidak</option></select></div></div>
                                    <div class="col-md-4"><div class="form-group"><label>Penyerahan / Pemegang Protokol Lain</label><select name="memegang_protokol_lain" class="form-control" required><option value="Tidak" <?=($detail['memegang_protokol_lain'] ?? 'Tidak') === 'Tidak' ? 'selected' : ''?>>Tidak</option><option value="Ya" <?=($detail['memegang_protokol_lain'] ?? '') === 'Ya' ? 'selected' : ''?>>Ada</option></select></div></div>
                                    <div class="col-md-4"><div class="form-group"><label>Pekerjaan Lain di Luar Jabatan Notaris</label><select name="pekerjaan_lain" class="form-control" required><option value="Tidak" <?=($detail['pekerjaan_lain'] ?? 'Tidak') === 'Tidak' ? 'selected' : ''?>>Tidak</option><option value="Ada" <?=($detail['pekerjaan_lain'] ?? '') === 'Ada' ? 'selected' : ''?>>Ada</option></select></div></div>
                                </div>
                                <div class="row">
                                    <div class="col-md-4"><div class="form-group"><label>Pegawai Sarjana (Orang)</label><input type="number" name="jml_pegawai_sarjana" class="form-control" min="0" value="<?=(int)($detail['jml_pegawai_sarjana'] ?? 0)?>" required></div></div>
                                    <div class="col-md-4"><div class="form-group"><label>Pegawai Diploma (Orang)</label><input type="number" name="jml_pegawai_diploma" class="form-control" min="0" value="<?=(int)($detail['jml_pegawai_diploma'] ?? 0)?>" required></div></div>
                                    <div class="col-md-4"><div class="form-group"><label>Pegawai SLTA (Orang)</label><input type="number" name="jml_pegawai_slta" class="form-control" min="0" value="<?=(int)($detail['jml_pegawai_slta'] ?? 0)?>" required></div></div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6"><div class="form-group"><label>Hari & Jam Operasional Kantor</label><input type="text" name="hari_jam_operasional" class="form-control" value="<?=eU($detail['hari_jam_operasional'] ?? 'Senin-Jumat 08:00-17:00; Sabtu 09:00-14:00')?>" required></div></div>
                                    <div class="col-md-6"><div class="form-group"><label>Sanksi / Reward (Periode Pemeriksaan)</label><input type="text" name="sanksi_pernah_dijatuhkan" class="form-control" value="<?=eU($detail['sanksi_pernah_dijatuhkan'] ?? '')?>" placeholder="Contoh: Tidak ada / sebutkan jika ada"></div></div>
                                </div>
                            </div>
                        </div>

                        <div class="panel panel-default">
                            <div class="panel-heading"><strong>Upload Link Video Publik (1 s.d 3)</strong></div>
                            <div class="panel-body">
                                <p class="help-block">
                                    - <strong>Video 1 (maks. 2 menit):</strong> Pembukaan, identitas notaris, bukti administrasi, ruang kerja, karyawan & papan nama.<br>
                                    - <strong>Video 2 (maks. 3 menit):</strong> Kondisi kantor (halaman, ruang tamu, ruang kerja, ruang karyawan, ruang arsip).<br>
                                    - <strong>Video 3 (maks. 2 menit 10 detik):</strong> Protokol notaris & penjilidan di ruang penyimpanan arsip.
                                </p>
                                <?php foreach ([1, 2, 3] as $v): ?>
                                    <div class="form-group"><label>Link Video <?=$v?></label><input type="url" name="link_video_<?=$v?>" class="form-control" value="<?=eU($detail['link_video_' . $v] ?? '')?>" required></div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="checkbox">
                            <label>
                                <input type="checkbox" id="chk_setuju_siemon" onclick="document.getElementById('btn_simpan_siemon').disabled = !this.checked;">
                                <strong>Setuju:</strong> Informasi dan data yang disampaikan adalah yang sebenarnya dan saya bertanggung jawab penuh terhadap isinya.
                            </label>
                        </div>
                        <button type="submit" id="btn_simpan_siemon" class="btn btn-primary" disabled>Simpan</button>
                    </form>
                </div>

                <div class="tab-pane fade <?=$activeTab === 'hasil' ? 'in active' : ''?>" id="tab_hasil">
                    <table class="table table-bordered table-striped">
                        <thead><tr><th>Tahun</th><th>Tanggal Pengiriman</th><th>Jadwal Pemeriksaan</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody>
                        <?php if (empty($riwayat)): ?>
                            <tr><td colspan="5" class="text-center text-muted">Belum ada pemeriksaan yang dikirim.</td></tr>
                        <?php else: foreach ($riwayat as $row): ?>
                            <tr>
                                <td><?=eU($row['tahun'])?></td>
                                <td><?=eU($row['tanggal_kirim'] ?? '-')?></td>
                                <td><?=eU($row['jadwal_pemeriksaan'] ?? 'Menunggu Jadwal')?></td>
                                <td><span class="label label-info"><?=eU($row['status_pemeriksaan'])?></span></td>
                                <td><a href="?id_pemeriksaan=<?=(int)$row['id_pemeriksaan']?>&tab=detail" class="btn btn-xs btn-primary">Lihat Detail</a></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="tab-pane fade <?=$activeTab === 'detail' ? 'in active' : ''?>" id="tab_detail">
                    <?php if ($detail): ?>
                        <h4>Pemeriksaan Protokol Tahun <?=eU($detail['tahun'])?></h4>
                        <p><strong>Nama Notaris:</strong> <?=eU($profil['nama'])?></p>
                        <p><strong>Jadwal Pemeriksaan:</strong> <?=eU($detail['jadwal_pemeriksaan'] ?? 'Belum dijadwalkan')?></p>
                        <p><strong>Status Pemeriksaan:</strong> <?=eU($statusNow)?></p>
                        <?php if ($statusNow === 'Sudah Diperiksa'): ?>
                            <p><strong>Kesimpulan:</strong> <?=nl2br(eU($detail['hasil_pemeriksaan_umum'] ?? '-'))?></p>
                            <p><strong>Saran-Saran:</strong> <?=nl2br(eU($detail['saran_pemeriksa'] ?? '-'))?></p>
                            <?php if (!empty($detail['batas_hari_perbaikan'])): ?>
                                <p><strong>Batas Waktu Perbaikan:</strong> <?=eU($detail['batas_hari_perbaikan'])?> hari kerja sejak berakhirnya tanggal pemeriksaan (rapat tindak lanjut maks. 7 hari kerja setelah batas waktu perbaikan).</p>
                            <?php endif; ?>
                            <hr>
                            <h4>Upload Tanda Tangan Digital (BAP Rangkap 2)</h4>
                            <form action="<?=eU($url)?>act/pemeriksaan-protokol_proses.php" method="POST" enctype="multipart/form-data" class="form-inline" style="margin-bottom:15px;">
                                <input type="hidden" name="aksi" value="upload_ttd_notaris">
                                <input type="hidden" name="id_notaris" value="<?=$id_notaris?>">
                                <input type="hidden" name="tahun" value="<?=(int)$detail['tahun']?>">
                                <div class="form-group">
                                    <label>Scan Tanda Tangan (.PNG, maks. 500 KB): </label>
                                    <input type="file" name="ttd_notaris" class="form-control" accept="image/png" required>
                                </div>
                                <button type="submit" class="btn btn-warning">Simpan Tanda Tangan</button>
                            </form>
                            <?php if (!empty($detail['ttd_notaris_file'])): ?>
                                <p>Tanda tangan tersimpan: <img src="<?=eU($url . 'act/' . $detail['ttd_notaris_file'])?>" style="max-height:55px;"></p>
                                <a href="<?=eU($url)?>act/pemeriksaan-protokol_proses.php?aksi=cetak_bap&id_pemeriksaan=<?=(int)$detail['id_pemeriksaan']?>" target="_blank" class="btn btn-success">Download / Print BAP Protokol Notaris</a>
                            <?php else: ?>
                                <div class="alert alert-warning">Unggah file .PNG terlebih dahulu untuk mengunduh/mencetak BAP.</div>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="text-muted">Berita Acara Pemeriksaan tersedia setelah proses pemeriksaan selesai.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted">Belum ada data pemeriksaan protokol.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php include "footer.php"; ?>