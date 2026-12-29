<?php

namespace App\Controllers\User;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\UserModel;


class UploadController extends BaseController
{
    protected $pendaftaranModel;
    protected $userModel;
    protected $instansiModel; 

    public function __construct()
    {
        $this->userModel = new UserModel();
    }

    private function assertOwner($id): bool
    {
        return logged_in() && (int) $id === (int) user_id();
    }

    private function safeDeleteUpload(string $subdir, ?string $filename): void
    {
        if (empty($filename)) {
            return;
        }
        $baseDir  = realpath(ROOTPATH . 'public/uploads/' . $subdir);
        $filePath = $baseDir ? realpath($baseDir . DIRECTORY_SEPARATOR . basename($filename)) : false;
        if ($baseDir && $filePath && str_starts_with($filePath, $baseDir . DIRECTORY_SEPARATOR) && is_file($filePath)) {
            @unlink($filePath);
        }
    }

    public function cv($id)
    {
        if (!$this->assertOwner($id)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => 'Akses ditolak.']);
        }
        $user = $this->userModel->find($id);
        $fullname = $user->fullname ?? 'user';

        $file = $this->request->getFile('cv');

        if ($file && $file->isValid()) {
            $namaFile = uploadBerkasUser($file, $fullname, 'cv', $user->cv);

            if ($namaFile) {
                $this->userModel->update($id, ['cv' => $namaFile]);
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'CV berhasil diupload.',
                    'filename' => $namaFile
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Gagal mengupload file. Pastikan file berformat PDF yang valid (maksimal 5MB).'
        ]);
    }

    public function deletecv($id)
    {
        if (!$this->assertOwner($id)) {
            return redirect()->back()->with('error', 'Akses ditolak.');
        }
        $user = $this->userModel->find($id);

        if (!$user || empty($user->cv)) {
            return redirect()->back()->with('error', 'CV tidak ditemukan.');
        }

        $this->safeDeleteUpload('cv', $user->cv);

        // Kosongkan kolom cv di database
        $this->userModel->update($id, ['cv' => null]);

        return redirect()->back()->with('success', 'CV berhasil dihapus.');
    }

    public function proposal($id)
    {
        if (!$this->assertOwner($id)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => 'Akses ditolak.']);
        }
        $file = $this->request->getFile('proposal');
        $user = $this->userModel->find($id);

        if ($file && $file->isValid()) {
            $filename = uploadBerkasUser($file, $user->fullname ?? 'user', 'proposal', $user->proposal);

            if ($filename) {
                $this->userModel->update($id, ['proposal' => $filename]);

                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'Proposal berhasil diupload.',
                    'filename' => $filename
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'File tidak valid atau tidak ditemukan. Pastikan format PDF yang valid (maksimal 5MB).'
        ]);
    }

    public function deleteproposal($id)
    {
        if (!$this->assertOwner($id)) {
            return redirect()->back()->with('error', 'Akses ditolak.');
        }
        $user = $this->userModel->find($id);

        if (!$user || empty($user->proposal)) {
            return redirect()->back()->with('error', 'Proposal tidak ditemukan.');
        }

        $this->safeDeleteUpload('proposal', $user->proposal);

        // Kosongkan kolom proposal di database
        $this->userModel->update($id, ['proposal' => null]);

        return redirect()->back()->with('success', 'Proposal berhasil dihapus.');
    }

    public function suratPermohonan($id)
    {
        if (!$this->assertOwner($id)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => 'Akses ditolak.']);
        }
        helper('upload'); // pastikan helper dimuat

        $file             = $this->request->getFile('file_surat');
        $noSurat          = $this->request->getPost('no_surat');
        $tanggalSurat     = $this->request->getPost('tanggal_surat');
        $pimpinan         = $this->request->getPost('pimpinan');
        $jabatan          = $this->request->getPost('jabatan');
        $email_instansi   = $this->request->getPost('email_instansi');
        $judul_penelitian = $this->request->getPost('judul_penelitian');

        // Ambil data user
        $user = $this->userModel->find($id);

        if ($file && $file->isValid() && !$file->hasMoved()) {
            $filename = uploadBerkasUser($file, $user->fullname ?? 'user', 'surat-permohonan', $user->surat_permohonan);

            if ($filename) {
                $this->userModel->update($id, [
                    'surat_permohonan' => $filename,
                    'tanggal_surat'    => $tanggalSurat,
                    'no_surat'         => $noSurat,
                    'nama_pimpinan'    => $pimpinan,
                    'jabatan'          => $jabatan,
                    'email_instansi'   => $email_instansi,
                ]);

                return $this->response->setJSON([
                    'success'  => true,
                    'message'  => 'Surat Permohonan berhasil diupload.',
                    'filename' => $filename
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'File tidak valid atau gagal upload. Pastikan format PDF yang valid.'
        ]);
    }


    public function deleteSuratPermohonan($id)
    {
        if (!$this->assertOwner($id)) {
            return redirect()->back()->with('error', 'Akses ditolak.');
        }
        $user = $this->userModel->find($id);

        if (!$user || empty($user->surat_permohonan)) {
            return redirect()->back()->with('error', 'Surat permohonan tidak ditemukan.');
        }

        $this->safeDeleteUpload('surat-permohonan', $user->surat_permohonan);

        // Kosongkan kolom-kolom terkait di database
        $this->userModel->update($id, [
            'surat_permohonan' => null,
            'tanggal_surat'    => null,
            'no_surat'         => null,
            'nama_pimpinan'    => null,
        ]);

        return redirect()->back()->with('success', 'Surat permohonan berhasil dihapus.');
    }

    public function ktp_kk($id)
    {
        if (!$this->assertOwner($id)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => 'Akses ditolak.']);
        }
        $file = $this->request->getFile('ktp');
        $user = $this->userModel->find($id);

        if ($file && $file->isValid()) {
            $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
            $ext = strtolower($file->getClientExtension());

            if (!in_array($ext, $allowed)) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Format file tidak didukung. Hanya PDF, JPG, JPEG, dan PNG.'
                ]);
            }

            if ($file->getSize() > 2 * 1024 * 1024) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Ukuran file terlalu besar. Maksimal 2MB.'
                ]);
            }

            $filename = uploadBerkasUser($file, $user->fullname ?? 'user', 'ktp-kk', $user->ktp_kk);

            if ($filename) {
                $this->userModel->update($id, ['ktp_kk' => $filename]);
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'KTP/KK berhasil diupload.'
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'File tidak valid.'
        ]);
    }


    public function deletektp($id)
    {
        if (!$this->assertOwner($id)) {
            return redirect()->back()->with('error', 'Akses ditolak.');
        }
        $user = $this->userModel->find($id);

        if (!$user || empty($user->ktp_kk)) {
            return redirect()->back()->with('error', 'KTP/KK tidak ditemukan.');
        }

        $this->safeDeleteUpload('ktp-kk', $user->ktp_kk);

        // Kosongkan kolom ktp_kk di database
        $this->userModel->update($id, ['ktp_kk' => null]);

        return redirect()->back()->with('success', 'KTP/KK berhasil dihapus.');
    }

    public function bpjsKes($id)
    {
        if (!$this->assertOwner($id)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => 'Akses ditolak.']);
        }
        $file = $this->request->getFile('bpjs_kes');
        $user = $this->userModel->find($id);

        if ($file && $file->isValid()) {
            $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
            $ext = strtolower($file->getClientExtension());

            if (!in_array($ext, $allowed)) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Format file tidak didukung. Hanya PDF, JPG, JPEG, dan PNG.'
                ]);
            }

            if ($file->getSize() > 2 * 1024 * 1024) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Ukuran file terlalu besar. Maksimal 2MB.'
                ]);
            }

            $filename = uploadBerkasUser($file, $user->fullname ?? 'user', 'bpjs-kes', $user->bpjs_kes);

            if ($filename) {
                $this->userModel->update($id, ['bpjs_kes' => $filename]);
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'BPJS Kesehatan berhasil diupload.'
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'File tidak valid.'
        ]);
    }


    public function deleteBPJSKes($id)
    {
        if (!$this->assertOwner($id)) {
            return redirect()->back()->with('error', 'Akses ditolak.');
        }
        $user = $this->userModel->find($id);

        if (!$user || empty($user->bpjs_kes)) {
            return redirect()->back()->with('error', 'BPJS Kesehatan tidak ditemukan.');
        }

        $this->safeDeleteUpload('bpjs-kes', $user->bpjs_kes);

        // Kosongkan kolom bpjs_kes di database
        $this->userModel->update($id, ['bpjs_kes' => null]);

        return redirect()->back()->with('success', 'BPJS Kesehatan berhasil dihapus.');
    }

    public function bpjsTK($id)
    {
        if (!$this->assertOwner($id)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => 'Akses ditolak.']);
        }
        $file = $this->request->getFile('bpjs_tk');
        $user = $this->userModel->find($id);

        if ($file && $file->isValid()) {
            $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
            $ext = strtolower($file->getClientExtension());

            if (!in_array($ext, $allowed)) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Format file tidak didukung. Hanya PDF, JPG, JPEG, dan PNG.'
                ]);
            }

            if ($file->getSize() > 2 * 1024 * 1024) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Ukuran file terlalu besar. Maksimal 2MB.'
                ]);
            }

            $filename = uploadBerkasUser($file, $user->fullname ?? 'user', 'bpjs-tk', $user->bpjs_tk);

            if ($filename) {
                $this->userModel->update($id, ['bpjs_tk' => $filename]);
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'BPJS Ketenagakerjaan berhasil diupload.'
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'File tidak valid.'
        ]);
    }


    public function deleteBPJSTK($id)
    {
        if (!$this->assertOwner($id)) {
            return redirect()->back()->with('error', 'Akses ditolak.');
        }
        $user = $this->userModel->find($id);

        if (!$user || empty($user->bpjs_tk)) {
            return redirect()->back()->with('error', 'BPJS Ketenagakerjaan tidak ditemukan.');
        }

        $this->safeDeleteUpload('bpjs-tk', $user->bpjs_tk);

        // Kosongkan kolom bpjs_tk di database
        $this->userModel->update($id, ['bpjs_tk' => null]);

        return redirect()->back()->with('success', 'BPJS Ketenagakerjaan berhasil dihapus.');
    }

    public function buktibpjsTK($id)
    {
        if (!$this->assertOwner($id)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => 'Akses ditolak.']);
        }
        $file = $this->request->getFile('buktibpjs_tk');
        $user = $this->userModel->find($id);

        if ($file && $file->isValid()) {
            $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
            $ext = strtolower($file->getClientExtension());

            if (!in_array($ext, $allowed)) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Format file tidak didukung. Hanya PDF, JPG, JPEG, dan PNG.'
                ]);
            }

            if ($file->getSize() > 2 * 1024 * 1024) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Ukuran file terlalu besar. Maksimal 2MB.'
                ]);
            }

            $filename = uploadBerkasUser($file, $user->fullname ?? 'user', 'buktibpjs-tk', $user->buktibpjs_tk);

            if ($filename) {
                $this->userModel->update($id, ['buktibpjs_tk' => $filename]);
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'Bukti Pembayaran BPJS Ketenagakerjaan berhasil diupload.'
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'File tidak valid.'
        ]);
    }


    public function deletebuktiBPJSTK($id)
    {
        if (!$this->assertOwner($id)) {
            return redirect()->back()->with('error', 'Akses ditolak.');
        }
        $user = $this->userModel->find($id);

        if (!$user || empty($user->buktibpjs_tk)) {
            return redirect()->back()->with('error', 'Bukti Pembayaran BPJS Ketenagakerjaan tidak ditemukan.');
        }

        $this->safeDeleteUpload('buktibpjs-tk', $user->buktibpjs_tk);

        // Kosongkan kolom buktibpjs_tk di database
        $this->userModel->update($id, ['buktibpjs_tk' => null]);

        return redirect()->back()->with('success', 'Bukti Pembayaran BPJS Ketenagakerjaan berhasil dihapus.');
    }

    

}
