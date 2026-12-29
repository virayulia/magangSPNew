<?php

use CodeIgniter\HTTP\Files\UploadedFile;

if (!function_exists('uploadBerkasUser')) {
    /**
     * Upload file user ke folder berdasarkan jenis berkas.
     *
     * @param UploadedFile $file
     * @param string $fullname - nama lengkap user
     * @param string $jenisBerkas - contoh: 'cv', 'proposal'
     * @return string|null - nama file baru jika sukses, null jika gagal
     */
    // function uploadBerkasUser(UploadedFile $file, string $fullname, string $jenisBerkas): ?string
    // {
    //     if ($file->isValid() && !$file->hasMoved()) {
    //         $namaUser = url_title($fullname, '-', true);
    //         $typeSlug = url_title($jenisBerkas, '-', true);
    //         $ext = $file->getExtension();
    //         $random = random_int(1000, 9999);
    //         $newName = "{$namaUser}-{$typeSlug}-{$random}.{$ext}";

    //         $targetPath = ROOTPATH . "public/uploads/{$typeSlug}/";
    //         if (!is_dir($targetPath)) {
    //             mkdir($targetPath, 0755, true);
    //         }

    //         $file->move($targetPath, $newName);
    //         return $newName;
    //     }

    //     return null;
    // }

    function uploadBerkasUser(UploadedFile $file, string $fullname, string $jenisBerkas, ?string $oldFileName = null): ?string
    {
        if (!$file->isValid() || $file->hasMoved()) {
            return null;
        }

        $typeSlug = url_title($jenisBerkas, '-', true);

        // Strict allowlist per document category (MIME => canonical extension)
        $pdfOnlyTypes = ['cv', 'proposal', 'surat-permohonan', 'laporan', 'absensi', 'form-penelitian', 'absensi-penelitian'];
        $pdfAndImageTypes = ['ktp-kk', 'bpjs-kes', 'bpjs-tk', 'buktibpjs-tk'];

        if (in_array($typeSlug, $pdfOnlyTypes, true)) {
            $allowedMimes = [
                'application/pdf' => 'pdf',
            ];
            $maxBytes = ($typeSlug === 'laporan') ? 10 * 1024 * 1024 : 5 * 1024 * 1024;
        } elseif (in_array($typeSlug, $pdfAndImageTypes, true)) {
            $allowedMimes = [
                'application/pdf' => 'pdf',
                'image/jpeg'      => 'jpg',
                'image/png'       => 'png',
            ];
            $maxBytes = 2 * 1024 * 1024;
        } else {
            return null;
        }

        if ($file->getSize() > $maxBytes) {
            return null;
        }

        // Verify real MIME type from file contents (finfo)
        $tempPath = $file->getTempName();
        if (!is_string($tempPath) || !is_file($tempPath)) {
            return null;
        }

        $realMime = $file->getMimeType();
        if (!isset($allowedMimes[$realMime])) {
            return null;
        }

        // Verify magic bytes / image structure
        if ($realMime === 'application/pdf') {
            $header = @file_get_contents($tempPath, false, null, 0, 5);
            if ($header !== '%PDF-') {
                return null;
            }
        } else {
            if (@getimagesize($tempPath) === false) {
                return null;
            }
        }

        $namaUser = url_title($fullname ?: 'user', '-', true) ?: 'user';
        $ext      = $allowedMimes[$realMime];
        $random   = random_int(1000, 9999);
        $newName  = "{$namaUser}-{$typeSlug}-{$random}.{$ext}";

        $targetPath = ROOTPATH . "public/uploads/{$typeSlug}/";

        if (!is_dir($targetPath)) {
            mkdir($targetPath, 0750, true);
        }

        // Hapus file lama bila ada (dengan proteksi path traversal)
        if (!empty($oldFileName)) {
            $safeOld = basename($oldFileName);
            $oldPath = $targetPath . $safeOld;
            $realTarget = realpath($targetPath);
            $realOld    = realpath($oldPath);
            if ($realTarget && $realOld && str_starts_with($realOld, $realTarget . DIRECTORY_SEPARATOR) && is_file($realOld)) {
                @unlink($realOld);
            }
        }

        $file->move($targetPath, $newName);
        return $newName;
    }


}
