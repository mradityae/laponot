<?php
// models/models_pemeriksaan_protokol.php

function getProfilNotarisProtokol($koneksi, $id_notaris)
{
    $stmt = $koneksi->prepare("
        SELECT n.*, k.nama_kedudukan
        FROM notaris n
        INNER JOIN kedudukan k ON n.id_kedudukan = k.id_kedudukan
        WHERE n.id_notaris = :id_notaris
          AND n.level = 2
          AND n.aktif = 1
        LIMIT 1
    ");
    $stmt->bindValue(':id_notaris', (int)$id_notaris, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getDaftarKedudukan($koneksi)
{
    $stmt = $koneksi->query("SELECT id_kedudukan, nama_kedudukan FROM kedudukan ORDER BY id_kedudukan ASC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getNotarisAktifByKedudukan($koneksi, $id_kedudukan = null)
{
    $sql = "
        SELECT n.id_notaris, n.nama, n.sk, n.id_kedudukan, k.nama_kedudukan
        FROM notaris n
        INNER JOIN kedudukan k ON n.id_kedudukan = k.id_kedudukan
        WHERE n.level = 2 AND n.aktif = 1
    ";
    if (!empty($id_kedudukan)) {
        $sql .= " AND n.id_kedudukan = :id_kedudukan";
    }
    $sql .= " ORDER BY n.nama ASC";

    $stmt = $koneksi->prepare($sql);
    if (!empty($id_kedudukan)) {
        $stmt->bindValue(':id_kedudukan', (int)$id_kedudukan, PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function tambahTimPemeriksa($koneksi, $data)
{
    $stmt = $koneksi->prepare("
        INSERT INTO protokol_tim_pemeriksa
            (id_kedudukan, nama_tim, nama_pemeriksa, unsur, jabatan, ttd_file, aktif, created_at)
        VALUES
            (:id_kedudukan, :nama_tim, :nama_pemeriksa, :unsur, :jabatan, :ttd_file, 1, NOW())
    ");
    $stmt->bindValue(':id_kedudukan', (int)$data['id_kedudukan'], PDO::PARAM_INT);
    $stmt->bindValue(':nama_tim', $data['nama_tim'], PDO::PARAM_STR);
    $stmt->bindValue(':nama_pemeriksa', $data['nama_pemeriksa'], PDO::PARAM_STR);
    $stmt->bindValue(':unsur', $data['unsur'] ?? null, PDO::PARAM_STR);
    $stmt->bindValue(':jabatan', $data['jabatan'], PDO::PARAM_STR);
    $stmt->bindValue(':ttd_file', $data['ttd_file'], PDO::PARAM_STR);
    return $stmt->execute();
}

function getDaftarTimPemeriksa($koneksi, $id_kedudukan = null, $nama_tim = null)
{
    $sql = "
        SELECT t.*, k.nama_kedudukan
        FROM protokol_tim_pemeriksa t
        INNER JOIN kedudukan k ON t.id_kedudukan = k.id_kedudukan
        WHERE t.aktif = 1
    ";
    $params = [];
    if (!empty($id_kedudukan)) {
        $sql .= " AND t.id_kedudukan = :id_kedudukan";
        $params[':id_kedudukan'] = (int)$id_kedudukan;
    }
    if (!empty($nama_tim)) {
        $sql .= " AND t.nama_tim = :nama_tim";
        $params[':nama_tim'] = $nama_tim;
    }
    $sql .= " ORDER BY t.id_kedudukan ASC, t.nama_tim ASC, FIELD(t.jabatan, 'Ketua', 'Anggota', 'Sekretaris'), t.id_tim_pemeriksa ASC";

    $stmt = $koneksi->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function simpanSkTim($koneksi, $data)
{
    $stmt = $koneksi->prepare("
        INSERT INTO protokol_sk_tim
            (id_kedudukan, tahun, nomor_sk, nama_ketua_mpd, tanggal_rapat_persiapan, tanggal_ditetapkan, tanggal_surat_pemberitahuan, tanggal_mulai, tanggal_berakhir, file_sk, created_by, created_at)
        VALUES
            (:id_kedudukan, :tahun, :nomor_sk, :nama_ketua_mpd, :tanggal_rapat_persiapan, :tanggal_ditetapkan, :tanggal_surat_pemberitahuan, :tanggal_mulai, :tanggal_berakhir, :file_sk, :created_by, NOW())
    ");
    $stmt->bindValue(':id_kedudukan', (int)$data['id_kedudukan'], PDO::PARAM_INT);
    $stmt->bindValue(':tahun', (int)$data['tahun'], PDO::PARAM_INT);
    $stmt->bindValue(':nomor_sk', $data['nomor_sk'] ?? null, PDO::PARAM_STR);
    $stmt->bindValue(':nama_ketua_mpd', $data['nama_ketua_mpd'], PDO::PARAM_STR);
    $stmt->bindValue(':tanggal_rapat_persiapan', $data['tanggal_rapat_persiapan'] ?: null, PDO::PARAM_STR);
    $stmt->bindValue(':tanggal_ditetapkan', $data['tanggal_ditetapkan'], PDO::PARAM_STR);
    $stmt->bindValue(':tanggal_surat_pemberitahuan', $data['tanggal_surat_pemberitahuan'] ?: null, PDO::PARAM_STR);
    $stmt->bindValue(':tanggal_mulai', $data['tanggal_mulai'], PDO::PARAM_STR);
    $stmt->bindValue(':tanggal_berakhir', $data['tanggal_berakhir'], PDO::PARAM_STR);
    $stmt->bindValue(':file_sk', $data['file_sk'], PDO::PARAM_STR);
    $stmt->bindValue(':created_by', (int)$data['created_by'], PDO::PARAM_INT);
    return $stmt->execute();
}

function getDaftarSkTim($koneksi, $id_kedudukan = null)
{
    $sql = "
        SELECT s.*, k.nama_kedudukan
        FROM protokol_sk_tim s
        INNER JOIN kedudukan k ON s.id_kedudukan = k.id_kedudukan
    ";
    if (!empty($id_kedudukan)) {
        $sql .= " WHERE s.id_kedudukan = :id_kedudukan";
    }
    $sql .= " ORDER BY s.tahun DESC, s.id_sk DESC";

    $stmt = $koneksi->prepare($sql);
    if (!empty($id_kedudukan)) {
        $stmt->bindValue(':id_kedudukan', (int)$id_kedudukan, PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function jadwalkanPemeriksaanNotaris($koneksi, $id_notaris, $id_kedudukan, $tahun, $nama_tim, $jadwal_pemeriksaan, $nomor_bap = null)
{
    $profil = getProfilNotarisProtokol($koneksi, $id_notaris);
    if (!$profil) {
        return false;
    }

    $cek = $koneksi->prepare("SELECT id_pemeriksaan FROM protokol_pemeriksaan WHERE id_notaris = :id_notaris AND tahun = :tahun LIMIT 1");
    $cek->bindValue(':id_notaris', (int)$id_notaris, PDO::PARAM_INT);
    $cek->bindValue(':tahun', (int)$tahun, PDO::PARAM_INT);
    $cek->execute();
    $existing = $cek->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $stmt = $koneksi->prepare("
            UPDATE protokol_pemeriksaan
            SET nama_tim = :nama_tim,
                jadwal_pemeriksaan = :jadwal_pemeriksaan,
                nomor_bap = COALESCE(:nomor_bap, nomor_bap),
                id_kedudukan = :id_kedudukan
            WHERE id_pemeriksaan = :id_pemeriksaan
        ");
        $stmt->bindValue(':nama_tim', $nama_tim, PDO::PARAM_STR);
        $stmt->bindValue(':jadwal_pemeriksaan', $jadwal_pemeriksaan, PDO::PARAM_STR);
        $stmt->bindValue(':nomor_bap', $nomor_bap ?: null, PDO::PARAM_STR);
        $stmt->bindValue(':id_kedudukan', (int)$id_kedudukan, PDO::PARAM_INT);
        $stmt->bindValue(':id_pemeriksaan', (int)$existing['id_pemeriksaan'], PDO::PARAM_INT);
        return $stmt->execute();
    }

    $stmt = $koneksi->prepare("
        INSERT INTO protokol_pemeriksaan
            (id_notaris, id_kedudukan, tahun, nomor_bap, nama_tim, jadwal_pemeriksaan, status_pemeriksaan, created_at)
        VALUES
            (:id_notaris, :id_kedudukan, :tahun, :nomor_bap, :nama_tim, :jadwal_pemeriksaan, 'Dijadwalkan', NOW())
    ");
    $stmt->bindValue(':id_notaris', (int)$id_notaris, PDO::PARAM_INT);
    $stmt->bindValue(':id_kedudukan', (int)$id_kedudukan, PDO::PARAM_INT);
    $stmt->bindValue(':tahun', (int)$tahun, PDO::PARAM_INT);
    $stmt->bindValue(':nomor_bap', $nomor_bap ?: null, PDO::PARAM_STR);
    $stmt->bindValue(':nama_tim', $nama_tim, PDO::PARAM_STR);
    $stmt->bindValue(':jadwal_pemeriksaan', $jadwal_pemeriksaan, PDO::PARAM_STR);
    return $stmt->execute();
}

function getDaftarBobotDinamis($koneksi, $hanyaAktif = true)
{
    $sql = "SELECT * FROM protokol_bobot_item";
    if ($hanyaAktif) {
        $sql .= " WHERE aktif = 1";
    }
    $sql .= " ORDER BY urutan_tampil ASC, id_bobot_item ASC";
    $items = $koneksi->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    $opsiStmt = $koneksi->query("SELECT * FROM protokol_bobot_opsi ORDER BY id_bobot_item ASC, urutan_opsi ASC, id_bobot_opsi ASC");
    $allOpsi = $opsiStmt->fetchAll(PDO::FETCH_ASSOC);

    $opsiByItem = [];
    foreach ($allOpsi as $op) {
        $opsiByItem[(int)$op['id_bobot_item']][] = $op;
    }

    foreach ($items as &$it) {
        $it['opsi'] = $opsiByItem[(int)$it['id_bobot_item']] ?? [];
    }
    unset($it);

    return $items;
}

function simpanBobotOpsiDinamis($koneksi, $bobotOpsiArray, $aktifItemArray = [])
{
    $koneksi->beginTransaction();
    try {
        $koneksi->exec("UPDATE protokol_bobot_item SET aktif = 0");
        if (!empty($aktifItemArray)) {
            $stmtAktif = $koneksi->prepare("UPDATE protokol_bobot_item SET aktif = 1 WHERE id_bobot_item = :id");
            foreach ($aktifItemArray as $idItem) {
                $stmtAktif->bindValue(':id', (int)$idItem, PDO::PARAM_INT);
                $stmtAktif->execute();
            }
        }

        if (!empty($bobotOpsiArray) && is_array($bobotOpsiArray)) {
            $stmtOpsi = $koneksi->prepare("UPDATE protokol_bobot_opsi SET bobot_nilai = :nilai WHERE id_bobot_opsi = :id_opsi");
            foreach ($bobotOpsiArray as $idOpsi => $nilai) {
                $stmtOpsi->bindValue(':nilai', (float)$nilai);
                $stmtOpsi->bindValue(':id_opsi', (int)$idOpsi, PDO::PARAM_INT);
                $stmtOpsi->execute();
            }
        }

        $koneksi->commit();
        return true;
    } catch (Exception $e) {
        $koneksi->rollBack();
        return false;
    }
}

function tambahItemBobotDinamis($koneksi, $data)
{
    $stmt = $koneksi->prepare("
        INSERT INTO protokol_bobot_item
            (kode_item, no_urut, kelompok, nama_kegiatan, field_pemeriksaan, urutan_tampil, aktif)
        VALUES
            (:kode_item, :no_urut, :kelompok, :nama_kegiatan, :field_pemeriksaan, :urutan_tampil, 1)
    ");
    $stmt->bindValue(':kode_item', $data['kode_item'], PDO::PARAM_STR);
    $stmt->bindValue(':no_urut', $data['no_urut'], PDO::PARAM_STR);
    $stmt->bindValue(':kelompok', $data['kelompok'], PDO::PARAM_STR);
    $stmt->bindValue(':nama_kegiatan', $data['nama_kegiatan'], PDO::PARAM_STR);
    $stmt->bindValue(':field_pemeriksaan', $data['field_pemeriksaan'], PDO::PARAM_STR);
    $stmt->bindValue(':urutan_tampil', (int)$data['urutan_tampil'], PDO::PARAM_INT);
    $stmt->execute();

    $idItem = (int)$koneksi->lastInsertId();
    $stmtOp = $koneksi->prepare("
        INSERT INTO protokol_bobot_opsi (id_bobot_item, nilai_match, label_opsi, bobot_nilai, urutan_opsi)
        VALUES (:id_item, :match, :label, :bobot, :urutan)
    ");
    $stmtOp->execute([
        ':id_item' => $idItem,
        ':match'   => $data['nilai_cocok'],
        ':label'   => $data['label_cocok'],
        ':bobot'   => (float)$data['bobot_cocok'],
        ':urutan'  => 1,
    ]);
    $stmtOp->execute([
        ':id_item' => $idItem,
        ':match'   => '*',
        ':label'   => $data['label_lainnya'],
        ':bobot'   => (float)$data['bobot_lainnya'],
        ':urutan'  => 2,
    ]);

    return true;
}

function hitungSkorDanPredikatPanduan($d, $koneksi = null)
{
    if ($koneksi === null) {
        global $koneksi;
    }

    $total = 0.0;
    $items = getDaftarBobotDinamis($koneksi, true);

    foreach ($items as $item) {
        $field = $item['field_pemeriksaan'];
        $val = isset($d[$field]) ? (string)$d[$field] : '';
        $bobotDipakai = 0.0;
        $adaWildcard = false;
        $nilaiWildcard = 0.0;

        foreach ($item['opsi'] as $op) {
            if ($op['nilai_match'] === '*') {
                $adaWildcard = true;
                $nilaiWildcard = (float)$op['bobot_nilai'];
            } elseif ($val !== '' && strcasecmp($val, (string)$op['nilai_match']) === 0) {
                $bobotDipakai = (float)$op['bobot_nilai'];
                $adaWildcard = false;
                break;
            }
        }

        if ($adaWildcard) {
            $bobotDipakai = $nilaiWildcard;
        }

        $total += $bobotDipakai;
    }

    $predikat = 'Kurang';
    if ($total >= 700) {
        $predikat = 'Baik';
    } elseif ($total >= 500) {
        $predikat = 'Cukup';
    }

    return ['total' => $total, 'predikat' => $predikat];
}

function simpanPemeriksaanPanduan($koneksi, $id_notaris, $tahun, $data, $isMpd = false, $idPemeriksa = null)
{
    $profil = getProfilNotarisProtokol($koneksi, $id_notaris);
    if (!$profil) {
        return false;
    }

    $existingStmt = $koneksi->prepare("SELECT * FROM protokol_pemeriksaan WHERE id_notaris = :id_notaris AND tahun = :tahun LIMIT 1");
    $existingStmt->bindValue(':id_notaris', (int)$id_notaris, PDO::PARAM_INT);
    $existingStmt->bindValue(':tahun', (int)$tahun, PDO::PARAM_INT);
    $existingStmt->execute();
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

    $mergedData = is_array($existing) ? array_merge($existing, $data) : $data;
    $skor = hitungSkorDanPredikatPanduan($mergedData, $koneksi);
    $statusBaru = $isMpd ? 'Sudah Diperiksa' : 'Terkirim';

    $batasHari = isset($mergedData['batas_hari_perbaikan']) && $mergedData['batas_hari_perbaikan'] !== ''
        ? max(1, min(15, (int)$mergedData['batas_hari_perbaikan']))
        : null;
    $tglBatasPerbaikan = null;
    $tglRapatTl = null;
    if ($batasHari !== null) {
        $baseTs = !empty($mergedData['jadwal_pemeriksaan']) ? strtotime($mergedData['jadwal_pemeriksaan']) : time();
        $tglBatasPerbaikan = date('Y-m-d', strtotime("+{$batasHari} weekdays", $baseTs));
        $tglRapatTl = date('Y-m-d', strtotime("+7 weekdays", strtotime($tglBatasPerbaikan)));
    }

    if ($existing) {
        $sql = "
            UPDATE protokol_pemeriksaan SET
                nomor_bap = COALESCE(:nomor_bap, nomor_bap),
                notaris_di_tempat = :notaris_di_tempat,
                alamat_kantor_sesuai = :alamat_kantor_sesuai,
                kebersihan_kerapian_kantor = :kebersihan_kerapian_kantor,
                ada_lambang_garuda = :ada_lambang_garuda,
                ada_foto_presiden_wapres = :ada_foto_presiden_wapres,
                catatan_kantor = :catatan_kantor,
                status_sk_pengangkatan = :status_sk_pengangkatan,
                no_tgl_sk_pengangkatan = :no_tgl_sk_pengangkatan,
                catatan_sk_pengangkatan = :catatan_sk_pengangkatan,
                status_ba_sumpah = :status_ba_sumpah,
                no_tgl_ba_sumpah = :no_tgl_ba_sumpah,
                catatan_ba_sumpah = :catatan_ba_sumpah,
                status_sk_cuti = :status_sk_cuti,
                no_tgl_sk_cuti = :no_tgl_sk_cuti,
                catatan_sk_cuti = :catatan_sk_cuti,
                status_sertifikat_cuti = :status_sertifikat_cuti,
                no_tgl_sertifikat_cuti = :no_tgl_sertifikat_cuti,
                catatan_sertifikat_cuti = :catatan_sertifikat_cuti,
                status_minuta = :status_minuta,
                catatan_minuta = :catatan_minuta,
                status_repertorium = :status_repertorium,
                jml_akta_repertorium = :jml_akta_repertorium,
                catatan_repertorium = :catatan_repertorium,
                status_legalisasi = :status_legalisasi,
                jml_legalisasi = :jml_legalisasi,
                catatan_legalisasi = :catatan_legalisasi,
                status_waarmerking = :status_waarmerking,
                jml_waarmerking = :jml_waarmerking,
                catatan_waarmerking = :catatan_waarmerking,
                status_klapper = :status_klapper,
                catatan_klapper = :catatan_klapper,
                status_daftar_protes = :status_daftar_protes,
                catatan_daftar_protes = :catatan_daftar_protes,
                status_daftar_wasiat = :status_daftar_wasiat,
                catatan_daftar_wasiat = :catatan_daftar_wasiat,
                status_buku_copie_collationnee = :status_buku_copie_collationnee,
                catatan_buku_copie_collationnee = :catatan_buku_copie_collationnee,
                status_buku_pt = :status_buku_pt,
                catatan_buku_pt = :catatan_buku_pt,
                status_buku_yayasan = :status_buku_yayasan,
                catatan_buku_yayasan = :catatan_buku_yayasan,
                status_buku_cv = :status_buku_cv,
                catatan_buku_cv = :catatan_buku_cv,
                status_keadaan_arsip = :status_keadaan_arsip,
                catatan_keadaan_arsip = :catatan_keadaan_arsip,
                kondisi_penjilidan = :kondisi_penjilidan,
                minuta_dijilid_dijahit = :minuta_dijilid_dijahit,
                warkah_menyatu_minuta = :warkah_menyatu_minuta,
                catatan_penjilidan = :catatan_penjilidan,
                status_laporan_bulanan = :status_laporan_bulanan,
                lap_bulanan_akta = :lap_bulanan_akta,
                lap_bulanan_wasiat = :lap_bulanan_wasiat,
                lap_bulanan_fidusia = :lap_bulanan_fidusia,
                catatan_laporan_bulanan = :catatan_laporan_bulanan,
                uji_petik_akta = :uji_petik_akta,
                uji_petik_pasal_38 = :uji_petik_pasal_38,
                uji_petik_pasal_42 = :uji_petik_pasal_42,
                uji_petik_pasal_44 = :uji_petik_pasal_44,
                uji_petik_pasal_48 = :uji_petik_pasal_48,
                catatan_uji_petik = :catatan_uji_petik,
                memegang_protokol_lain = :memegang_protokol_lain,
                nama_notaris_protokol = :nama_notaris_protokol,
                jml_pegawai_sarjana = :jml_pegawai_sarjana,
                jml_pegawai_slta = :jml_pegawai_slta,
                ruang_kerja_notaris = :ruang_kerja_notaris,
                ruang_karyawan_notaris = :ruang_karyawan_notaris,
                ruang_tamu_notaris = :ruang_tamu_notaris,
                ruang_arsip_notaris = :ruang_arsip_notaris,
                papan_nama_notaris = :papan_nama_notaris,
                papan_penunjuk_ada_nama = :papan_penunjuk_ada_nama,
                jml_komputer = :jml_komputer,
                jml_laptop = :jml_laptop,
                jml_mesin_ketik = :jml_mesin_ketik,
                jml_meja = :jml_meja,
                jml_lemari = :jml_lemari,
                jml_kursi_tamu = :jml_kursi_tamu,
                jml_filling_kabinet = :jml_filling_kabinet,
                jml_telp_fax = :jml_telp_fax,
                hari_jam_operasional = :hari_jam_operasional,
                sanksi_pernah_dijatuhkan = :sanksi_pernah_dijatuhkan,
                hasil_pemeriksaan_umum = :hasil_pemeriksaan_umum,
                hal_perlu_perbaikan = :hal_perlu_perbaikan,
                saran_pemeriksa = :saran_pemeriksa,
                jumlah_temuan = :jumlah_temuan,
                batas_hari_perbaikan = :batas_hari_perbaikan,
                tanggal_batas_perbaikan = :tanggal_batas_perbaikan,
                tanggal_rapat_tindak_lanjut = :tanggal_rapat_tindak_lanjut,
                link_video_1 = :link_video_1,
                link_video_2 = :link_video_2,
                link_video_3 = :link_video_3,
                total_nilai = :total_nilai,
                predikat_nilai = :predikat_nilai,
                status_pemeriksaan = :status_pemeriksaan,
                tanggal_kirim = COALESCE(tanggal_kirim, NOW()),
                diperiksa_oleh = COALESCE(:diperiksa_oleh, diperiksa_oleh),
                tanggal_diperiksa = CASE WHEN :is_mpd = 1 THEN NOW() ELSE tanggal_diperiksa END
            WHERE id_pemeriksaan = :id_pemeriksaan
        ";
    } else {
        $sql = "
            INSERT INTO protokol_pemeriksaan (
                id_notaris, id_kedudukan, tahun, nomor_bap,
                notaris_di_tempat, alamat_kantor_sesuai, kebersihan_kerapian_kantor, ada_lambang_garuda, ada_foto_presiden_wapres, catatan_kantor,
                status_sk_pengangkatan, no_tgl_sk_pengangkatan, catatan_sk_pengangkatan,
                status_ba_sumpah, no_tgl_ba_sumpah, catatan_ba_sumpah,
                status_sk_cuti, no_tgl_sk_cuti, catatan_sk_cuti,
                status_sertifikat_cuti, no_tgl_sertifikat_cuti, catatan_sertifikat_cuti,
                status_minuta, catatan_minuta,
                status_repertorium, jml_akta_repertorium, catatan_repertorium,
                status_legalisasi, jml_legalisasi, catatan_legalisasi,
                status_waarmerking, jml_waarmerking, catatan_waarmerking,
                status_klapper, catatan_klapper,
                status_daftar_protes, catatan_daftar_protes,
                status_daftar_wasiat, catatan_daftar_wasiat,
                status_buku_copie_collationnee, catatan_buku_copie_collationnee,
                status_buku_pt, catatan_buku_pt,
                status_buku_yayasan, catatan_buku_yayasan,
                status_buku_cv, catatan_buku_cv,
                status_keadaan_arsip, catatan_keadaan_arsip,
                kondisi_penjilidan, minuta_dijilid_dijahit, warkah_menyatu_minuta, catatan_penjilidan,
                status_laporan_bulanan, lap_bulanan_akta, lap_bulanan_wasiat, lap_bulanan_fidusia, catatan_laporan_bulanan,
                uji_petik_akta, uji_petik_pasal_38, uji_petik_pasal_42, uji_petik_pasal_44, uji_petik_pasal_48, catatan_uji_petik,
                memegang_protokol_lain, nama_notaris_protokol, jml_pegawai_sarjana, jml_pegawai_slta,
                ruang_kerja_notaris, ruang_karyawan_notaris, ruang_tamu_notaris, ruang_arsip_notaris,
                papan_nama_notaris, papan_penunjuk_ada_nama,
                jml_komputer, jml_laptop, jml_mesin_ketik, jml_meja, jml_lemari, jml_kursi_tamu, jml_filling_kabinet, jml_telp_fax,
                hari_jam_operasional, sanksi_pernah_dijatuhkan, hasil_pemeriksaan_umum, hal_perlu_perbaikan, saran_pemeriksa,
                jumlah_temuan, batas_hari_perbaikan, tanggal_batas_perbaikan, tanggal_rapat_tindak_lanjut,
                link_video_1, link_video_2, link_video_3,
                total_nilai, predikat_nilai, status_pemeriksaan, tanggal_kirim, diperiksa_oleh, tanggal_diperiksa, created_at
            ) VALUES (
                :id_notaris, :id_kedudukan, :tahun, :nomor_bap,
                :notaris_di_tempat, :alamat_kantor_sesuai, :kebersihan_kerapian_kantor, :ada_lambang_garuda, :ada_foto_presiden_wapres, :catatan_kantor,
                :status_sk_pengangkatan, :no_tgl_sk_pengangkatan, :catatan_sk_pengangkatan,
                :status_ba_sumpah, :no_tgl_ba_sumpah, :catatan_ba_sumpah,
                :status_sk_cuti, :no_tgl_sk_cuti, :catatan_sk_cuti,
                :status_sertifikat_cuti, :no_tgl_sertifikat_cuti, :catatan_sertifikat_cuti,
                :status_minuta, :catatan_minuta,
                :status_repertorium, :jml_akta_repertorium, :catatan_repertorium,
                :status_legalisasi, :jml_legalisasi, :catatan_legalisasi,
                :status_waarmerking, :jml_waarmerking, :catatan_waarmerking,
                :status_klapper, :catatan_klapper,
                :status_daftar_protes, :catatan_daftar_protes,
                :status_daftar_wasiat, :catatan_daftar_wasiat,
                :status_buku_copie_collationnee, :catatan_buku_copie_collationnee,
                :status_buku_pt, :catatan_buku_pt,
                :status_buku_yayasan, :catatan_buku_yayasan,
                :status_buku_cv, :catatan_buku_cv,
                :status_keadaan_arsip, :catatan_keadaan_arsip,
                :kondisi_penjilidan, :minuta_dijilid_dijahit, :warkah_menyatu_minuta, :catatan_penjilidan,
                :status_laporan_bulanan, :lap_bulanan_akta, :lap_bulanan_wasiat, :lap_bulanan_fidusia, :catatan_laporan_bulanan,
                :uji_petik_akta, :uji_petik_pasal_38, :uji_petik_pasal_42, :uji_petik_pasal_44, :uji_petik_pasal_48, :catatan_uji_petik,
                :memegang_protokol_lain, :nama_notaris_protokol, :jml_pegawai_sarjana, :jml_pegawai_slta,
                :ruang_kerja_notaris, :ruang_karyawan_notaris, :ruang_tamu_notaris, :ruang_arsip_notaris,
                :papan_nama_notaris, :papan_penunjuk_ada_nama,
                :jml_komputer, :jml_laptop, :jml_mesin_ketik, :jml_meja, :jml_lemari, :jml_kursi_tamu, :jml_filling_kabinet, :jml_telp_fax,
                :hari_jam_operasional, :sanksi_pernah_dijatuhkan, :hasil_pemeriksaan_umum, :hal_perlu_perbaikan, :saran_pemeriksa,
                :jumlah_temuan, :batas_hari_perbaikan, :tanggal_batas_perbaikan, :tanggal_rapat_tindak_lanjut,
                :link_video_1, :link_video_2, :link_video_3,
                :total_nilai, :predikat_nilai, :status_pemeriksaan, NOW(), :diperiksa_oleh, CASE WHEN :is_mpd = 1 THEN NOW() ELSE NULL END, NOW()
            )
        ";
    }

    $stmt = $koneksi->prepare($sql);
    $stmt->bindValue(':id_notaris', (int)$id_notaris, PDO::PARAM_INT);
    $stmt->bindValue(':nomor_bap', $mergedData['nomor_bap'] ?? null, PDO::PARAM_STR);
    if ($existing) {
        $stmt->bindValue(':id_pemeriksaan', (int)$existing['id_pemeriksaan'], PDO::PARAM_INT);
    } else {
        $stmt->bindValue(':id_kedudukan', (int)$profil['id_kedudukan'], PDO::PARAM_INT);
        $stmt->bindValue(':tahun', (int)$tahun, PDO::PARAM_INT);
    }

    $map = [
        ':notaris_di_tempat' => $mergedData['notaris_di_tempat'] ?? 'Ya',
        ':alamat_kantor_sesuai' => $mergedData['alamat_kantor_sesuai'] ?? 'Sesuai',
        ':kebersihan_kerapian_kantor' => $mergedData['kebersihan_kerapian_kantor'] ?? 'Baik',
        ':ada_lambang_garuda' => $mergedData['ada_lambang_garuda'] ?? 'Ada',
        ':ada_foto_presiden_wapres' => $mergedData['ada_foto_presiden_wapres'] ?? 'Ada',
        ':catatan_kantor' => $mergedData['catatan_kantor'] ?? null,
        ':status_sk_pengangkatan' => $mergedData['status_sk_pengangkatan'] ?? 'Ada',
        ':no_tgl_sk_pengangkatan' => $mergedData['no_tgl_sk_pengangkatan'] ?? ($profil['sk'] ?? null),
        ':catatan_sk_pengangkatan' => $mergedData['catatan_sk_pengangkatan'] ?? null,
        ':status_ba_sumpah' => $mergedData['status_ba_sumpah'] ?? 'Ada',
        ':no_tgl_ba_sumpah' => $mergedData['no_tgl_ba_sumpah'] ?? ($profil['no_ba_pelantikan'] ?? null),
        ':catatan_ba_sumpah' => $mergedData['catatan_ba_sumpah'] ?? null,
        ':status_sk_cuti' => $mergedData['status_sk_cuti'] ?? 'Tidak Ada',
        ':no_tgl_sk_cuti' => $mergedData['no_tgl_sk_cuti'] ?? null,
        ':catatan_sk_cuti' => $mergedData['catatan_sk_cuti'] ?? null,
        ':status_sertifikat_cuti' => $mergedData['status_sertifikat_cuti'] ?? 'Tidak Ada',
        ':no_tgl_sertifikat_cuti' => $mergedData['no_tgl_sertifikat_cuti'] ?? null,
        ':catatan_sertifikat_cuti' => $mergedData['catatan_sertifikat_cuti'] ?? null,
        ':status_minuta' => $mergedData['status_minuta'] ?? 'Ada',
        ':catatan_minuta' => $mergedData['catatan_minuta'] ?? null,
        ':status_repertorium' => $mergedData['status_repertorium'] ?? 'Ada',
        ':catatan_repertorium' => $mergedData['catatan_repertorium'] ?? null,
        ':status_legalisasi' => $mergedData['status_legalisasi'] ?? 'Ada',
        ':catatan_legalisasi' => $mergedData['catatan_legalisasi'] ?? null,
        ':status_waarmerking' => $mergedData['status_waarmerking'] ?? 'Ada',
        ':catatan_waarmerking' => $mergedData['catatan_waarmerking'] ?? null,
        ':status_klapper' => $mergedData['status_klapper'] ?? 'Ada',
        ':catatan_klapper' => $mergedData['catatan_klapper'] ?? null,
        ':status_daftar_protes' => $mergedData['status_daftar_protes'] ?? 'Ada',
        ':catatan_daftar_protes' => $mergedData['catatan_daftar_protes'] ?? null,
        ':status_daftar_wasiat' => $mergedData['status_daftar_wasiat'] ?? 'Ada',
        ':catatan_daftar_wasiat' => $mergedData['catatan_daftar_wasiat'] ?? null,
        ':status_buku_copie_collationnee' => $mergedData['status_buku_copie_collationnee'] ?? 'Tidak Ada',
        ':catatan_buku_copie_collationnee' => $mergedData['catatan_buku_copie_collationnee'] ?? null,
        ':status_buku_pt' => $mergedData['status_buku_pt'] ?? 'Ada',
        ':catatan_buku_pt' => $mergedData['catatan_buku_pt'] ?? null,
        ':status_buku_yayasan' => $mergedData['status_buku_yayasan'] ?? 'Ada',
        ':catatan_buku_yayasan' => $mergedData['catatan_buku_yayasan'] ?? null,
        ':status_buku_cv' => $mergedData['status_buku_cv'] ?? 'Ada',
        ':catatan_buku_cv' => $mergedData['catatan_buku_cv'] ?? null,
        ':status_keadaan_arsip' => $mergedData['status_keadaan_arsip'] ?? 'Ada',
        ':catatan_keadaan_arsip' => $mergedData['catatan_keadaan_arsip'] ?? null,
        ':kondisi_penjilidan' => $mergedData['kondisi_penjilidan'] ?? 'Baik',
        ':minuta_dijilid_dijahit' => $mergedData['minuta_dijilid_dijahit'] ?? 'Ya',
        ':warkah_menyatu_minuta' => $mergedData['warkah_menyatu_minuta'] ?? 'Ya',
        ':catatan_penjilidan' => $mergedData['catatan_penjilidan'] ?? null,
        ':status_laporan_bulanan' => $mergedData['status_laporan_bulanan'] ?? 'Ada',
        ':lap_bulanan_akta' => $mergedData['lap_bulanan_akta'] ?? 'Ada',
        ':lap_bulanan_wasiat' => $mergedData['lap_bulanan_wasiat'] ?? 'Ada',
        ':lap_bulanan_fidusia' => $mergedData['lap_bulanan_fidusia'] ?? 'Ada',
        ':catatan_laporan_bulanan' => $mergedData['catatan_laporan_bulanan'] ?? null,
        ':uji_petik_akta' => $mergedData['uji_petik_akta'] ?? null,
        ':uji_petik_pasal_38' => $mergedData['uji_petik_pasal_38'] ?? 'Sesuai',
        ':uji_petik_pasal_42' => $mergedData['uji_petik_pasal_42'] ?? 'Sesuai',
        ':uji_petik_pasal_44' => $mergedData['uji_petik_pasal_44'] ?? 'Sesuai',
        ':uji_petik_pasal_48' => $mergedData['uji_petik_pasal_48'] ?? 'Sesuai',
        ':catatan_uji_petik' => $mergedData['catatan_uji_petik'] ?? null,
        ':memegang_protokol_lain' => $mergedData['memegang_protokol_lain'] ?? 'Tidak',
        ':nama_notaris_protokol' => $mergedData['nama_notaris_protokol'] ?? null,
        ':ruang_kerja_notaris' => $mergedData['ruang_kerja_notaris'] ?? 'Ada',
        ':ruang_karyawan_notaris' => $mergedData['ruang_karyawan_notaris'] ?? 'Ada',
        ':ruang_tamu_notaris' => $mergedData['ruang_tamu_notaris'] ?? 'Ada',
        ':ruang_arsip_notaris' => $mergedData['ruang_arsip_notaris'] ?? 'Ada',
        ':papan_nama_notaris' => $mergedData['papan_nama_notaris'] ?? '150x60 cm',
        ':papan_penunjuk_ada_nama' => $mergedData['papan_penunjuk_ada_nama'] ?? 'Tidak Ada Nama',
        ':hari_jam_operasional' => $mergedData['hari_jam_operasional'] ?? 'Senin-Jumat 08:00-17:00',
        ':sanksi_pernah_dijatuhkan' => $mergedData['sanksi_pernah_dijatuhkan'] ?? null,
        ':hasil_pemeriksaan_umum' => $mergedData['hasil_pemeriksaan_umum'] ?? null,
        ':hal_perlu_perbaikan' => $mergedData['hal_perlu_perbaikan'] ?? null,
        ':saran_pemeriksa' => $mergedData['saran_pemeriksa'] ?? null,
        ':tanggal_batas_perbaikan' => $tglBatasPerbaikan,
        ':tanggal_rapat_tindak_lanjut' => $tglRapatTl,
        ':link_video_1' => $mergedData['link_video_1'] ?? null,
        ':link_video_2' => $mergedData['link_video_2'] ?? null,
        ':link_video_3' => $mergedData['link_video_3'] ?? null,
        ':predikat_nilai' => $skor['predikat'],
        ':status_pemeriksaan' => $statusBaru,
    ];
    foreach ($map as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }

    $intMap = [
        ':jml_akta_repertorium' => (int)($mergedData['jml_akta_repertorium'] ?? 0),
        ':jml_legalisasi' => (int)($mergedData['jml_legalisasi'] ?? 0),
        ':jml_waarmerking' => (int)($mergedData['jml_waarmerking'] ?? 0),
        ':jml_pegawai_sarjana' => (int)($mergedData['jml_pegawai_sarjana'] ?? 0),
        ':jml_pegawai_slta' => (int)($mergedData['jml_pegawai_slta'] ?? 0),
        ':jml_komputer' => (int)($mergedData['jml_komputer'] ?? 0),
        ':jml_laptop' => (int)($mergedData['jml_laptop'] ?? 0),
        ':jml_mesin_ketik' => (int)($mergedData['jml_mesin_ketik'] ?? 0),
        ':jml_meja' => (int)($mergedData['jml_meja'] ?? 0),
        ':jml_lemari' => (int)($mergedData['jml_lemari'] ?? 0),
        ':jml_kursi_tamu' => (int)($mergedData['jml_kursi_tamu'] ?? 0),
        ':jml_filling_kabinet' => (int)($mergedData['jml_filling_kabinet'] ?? 0),
        ':jml_telp_fax' => (int)($mergedData['jml_telp_fax'] ?? 0),
        ':jumlah_temuan' => (int)($mergedData['jumlah_temuan'] ?? 0),
        ':batas_hari_perbaikan' => $batasHari,
        ':is_mpd' => $isMpd ? 1 : 0,
    ];
    foreach ($intMap as $k => $v) {
        if ($v === null) {
            $stmt->bindValue($k, null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
    }

    $stmt->bindValue(':total_nilai', $skor['total']);
    if ($idPemeriksa !== null) {
        $stmt->bindValue(':diperiksa_oleh', (int)$idPemeriksa, PDO::PARAM_INT);
    } else {
        $stmt->bindValue(':diperiksa_oleh', null, PDO::PARAM_NULL);
    }

    return $stmt->execute();
}

function koreksiPemeriksaanPanduan($koneksi, $id_pemeriksaan, $catatan_koreksi)
{
    $stmt = $koneksi->prepare("
        UPDATE protokol_pemeriksaan
        SET catatan_koreksi = :catatan_koreksi,
            status_pemeriksaan = 'Perlu Koreksi'
        WHERE id_pemeriksaan = :id_pemeriksaan
    ");
    $stmt->bindValue(':catatan_koreksi', $catatan_koreksi, PDO::PARAM_STR);
    $stmt->bindValue(':id_pemeriksaan', (int)$id_pemeriksaan, PDO::PARAM_INT);
    return $stmt->execute();
}

function updateTtdNotarisPanduan($koneksi, $id_notaris, $tahun, $ttdFile)
{
    $stmt = $koneksi->prepare("
        UPDATE protokol_pemeriksaan
        SET ttd_notaris_file = :ttd_notaris_file
        WHERE id_notaris = :id_notaris AND tahun = :tahun
    ");
    $stmt->bindValue(':ttd_notaris_file', $ttdFile, PDO::PARAM_STR);
    $stmt->bindValue(':id_notaris', (int)$id_notaris, PDO::PARAM_INT);
    $stmt->bindValue(':tahun', (int)$tahun, PDO::PARAM_INT);
    return $stmt->execute();
}

function getRekapPemeriksaanPanduan($koneksi, $id_kedudukan = null, $tahun = null)
{
    $sql = "
        SELECT
            n.id_notaris,
            n.nama AS nama_notaris,
            n.sk,
            n.id_kedudukan,
            k.nama_kedudukan,
            p.id_pemeriksaan,
            p.tahun,
            p.nomor_bap,
            p.nama_tim,
            p.jadwal_pemeriksaan,
            p.tanggal_kirim,
            p.total_nilai,
            p.predikat_nilai,
            p.jumlah_temuan,
            p.batas_hari_perbaikan,
            p.tanggal_batas_perbaikan,
            p.status_pemeriksaan,
            p.ttd_notaris_file
        FROM notaris n
        INNER JOIN kedudukan k ON n.id_kedudukan = k.id_kedudukan
        LEFT JOIN protokol_pemeriksaan p
            ON n.id_notaris = p.id_notaris
            " . (!empty($tahun) ? "AND p.tahun = :tahun" : "") . "
        WHERE n.level = 2 AND n.aktif = 1
    ";
    if (!empty($id_kedudukan)) {
        $sql .= " AND n.id_kedudukan = :id_kedudukan";
    }
    $sql .= " ORDER BY k.nama_kedudukan ASC, n.nama ASC";

    $stmt = $koneksi->prepare($sql);
    if (!empty($tahun)) {
        $stmt->bindValue(':tahun', (int)$tahun, PDO::PARAM_INT);
    }
    if (!empty($id_kedudukan)) {
        $stmt->bindValue(':id_kedudukan', (int)$id_kedudukan, PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getDetailPemeriksaanPanduanById($koneksi, $id_pemeriksaan)
{
    $stmt = $koneksi->prepare("
        SELECT
            p.*,
            n.nama AS nama_notaris,
            n.email,
            n.sk,
            n.tanggal_sk,
            n.no_ba_pelantikan,
            n.tgl_ba_pelantikan,
            n.alamat AS alamat_kantor_db,
            n.telepon AS telepon_db,
            k.nama_kedudukan
        FROM protokol_pemeriksaan p
        INNER JOIN notaris n ON p.id_notaris = n.id_notaris
        INNER JOIN kedudukan k ON p.id_kedudukan = k.id_kedudukan
        WHERE p.id_pemeriksaan = :id_pemeriksaan
        LIMIT 1
    ");
    $stmt->bindValue(':id_pemeriksaan', (int)$id_pemeriksaan, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getPemeriksaanPanduanByNotaris($koneksi, $id_notaris)
{
    $stmt = $koneksi->prepare("
        SELECT p.*, k.nama_kedudukan
        FROM protokol_pemeriksaan p
        INNER JOIN kedudukan k ON p.id_kedudukan = k.id_kedudukan
        WHERE p.id_notaris = :id_notaris
        ORDER BY p.tahun DESC, p.id_pemeriksaan DESC
    ");
    $stmt->bindValue(':id_notaris', (int)$id_notaris, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}