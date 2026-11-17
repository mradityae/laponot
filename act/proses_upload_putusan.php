<?php
session_save_path('../login/session');
session_start();

if (!isset($_SESSION['kode_user']) || !isset($_SESSION['email'])) {
    header("Location: ../login.php");
    exit();
}

$id_mpd = $_SESSION['kode_user'];

// Cek apakah tombol submit 'simpan_putusan' ditekan
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_putusan'])) {
    include "../config/koneksi.php";

    $id_perkara = isset($_POST['id_perkara']) ? (int)$_POST['id_perkara'] : 0;
    $putusan_text = isset($_POST['putusan']) ? trim($_POST['putusan']) : '';

    if ($id_perkara <= 0) {
        echo "<script>alert('ID Perkara Tidak Valid.'); window.history.back();</script>";
        exit();
    }

    try {
        $koneksi->beginTransaction();
        
        // Menentukan folder upload dokumen putusan
        $targetDir = "upload/" . $id_mpd . "/" . $id_perkara . "/";

        if (!file_exists($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        // Ambil path dokumen putusan lama di database untuk backup jika tidak ada upload baru
        $stmtCek = $koneksi->prepare("SELECT putusan_mpw, putusan_mpp FROM perkara_mpw WHERE id_perkara = ? LIMIT 1");
        $stmtCek->execute([$id_perkara]);
        $currentFiles = $stmtCek->fetch(PDO::FETCH_ASSOC);

        $db_putusan_mpw = $currentFiles['putusan_mpw'] ?? "";
        $db_putusan_mpp = $currentFiles['putusan_mpp'] ?? "";

        // Daftar input berkas yang diproses (Sesuai name atribut di HTML)
        $filesToUpload = [
            'putusan_mpw' => 'PUTUSAN_MPW',
            'putusan_mpp' => 'PUTUSAN_MPP'
        ];

        // Ekstensi yang diperbolehkan sesuai penyesuaian form HTML (.pdf, .doc, .docx)
        $allowedExtensions = ['pdf', 'doc', 'docx'];

        foreach ($filesToUpload as $inputName => $prefixName) {
            if (isset($_FILES[$inputName]) && $_FILES[$inputName]['error'] === UPLOAD_ERR_OK) {
                $fileTmpPath   = $_FILES[$inputName]['tmp_name'];
                $fileExtension = strtolower(pathinfo($_FILES[$inputName]['name'], PATHINFO_EXTENSION));

                if (in_array($fileExtension, $allowedExtensions)) {
                    // Generate nama berkas unik
                    $newFileName = $prefixName . "_" . $id_perkara . "_" . time() . "_" . rand(100, 999) . "." . $fileExtension;
                    $targetFilePath = $targetDir . $newFileName;

                    if (move_uploaded_file($fileTmpPath, $targetFilePath)) {
                        // Menyimpan relative path dengan prefix 'act/' sesuai struktur sistem Anda sebelumnya
                        $savedPathInDb = "act/" . $targetFilePath;

                        if ($inputName == 'putusan_mpw') {
                            $db_putusan_mpw = $savedPathInDb;
                        } elseif ($inputName == 'putusan_mpp') {
                            $db_putusan_mpp = $savedPathInDb;
                        }
                    }
                } else {
                    throw new Exception("Format file " . $inputName . " tidak diizinkan. Gunakan PDF, DOC, atau DOCX.");
                }
            }
        }

        // Update database untuk kolom putusan (teks), putusan_mpw, dan putusan_mpp
        $queryUpdatePutusan = $koneksi->prepare("
            UPDATE perkara_mpw SET
                putusan = ?,
                putusan_mpw = ?,
                putusan_mpp = ?
            WHERE id_perkara = ?
        ");
        
        $queryUpdatePutusan->execute([
            $putusan_text,
            $db_putusan_mpw,
            $db_putusan_mpp,
            $id_perkara
        ]);

        $koneksi->commit();
        echo "<script>alert('Data & Dokumen Putusan Berhasil Diperbarui!'); window.location.href = '../superadmin/perkara_index';</script>";
        exit();

    } catch (Exception $e) {
        $koneksi->rollBack();
        echo "<script>alert('Gagal Memperbarui Dokumen Putusan: " . addslashes($e->getMessage()) . "'); window.history.back();</script>";
    }
}
?>