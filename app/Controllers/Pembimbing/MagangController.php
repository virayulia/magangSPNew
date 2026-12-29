<?php

namespace App\Controllers\Pembimbing;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\MagangModel;
use App\Models\UserModel;
use App\Models\PenilaianModel;
use App\Models\UnitKerjaModel;
use App\Models\RfidModel;

class MagangController extends BaseController
{
    protected $magangModel;
    protected $userModel;
    protected $unitKerjaModel;
    protected $penilaianModel;
    protected $rfidModel;

    public function __construct()
    {
        $this->magangModel = new MagangModel();
        $this->userModel = new UserModel();
        $this->penilaianModel = new PenilaianModel();
        $this->unitKerjaModel = new UnitKerjaModel();
        $this->rfidModel = new RfidModel();
    }

    private function getPembimbingUnitIds(): array
    {
        $db = \Config\Database::connect();
        $rows = $db->table('unit_user')
            ->select('unit_id')
            ->where('user_id', user_id())
            ->get()
            ->getResultArray();
        return array_map('intval', array_column($rows, 'unit_id'));
    }

    private function canAccessMagangUnit($magangId): bool
    {
        $unitIds = $this->getPembimbingUnitIds();
        if (empty($unitIds)) {
            return false;
        }
        $row = $this->magangModel->select('unit_id')->find($magangId);
        return $row && in_array((int) $row['unit_id'], $unitIds, true);
    }

    // public function penilaian()
    // {   
    //     $db = \Config\Database::connect();

    //     // Ambil semua unit yang dipegang oleh pembimbing yang login
    //     $userId = user_id();
    //     // $unitPembimbing = $db->table('unit_user')
    //     //     ->select('unit_id')
    //     //     ->where('user_id', $userId)
    //     //     ->get()
    //     //     ->getResultArray();

    //     $data['kuota_unit'] = $this->magangModel->getSisaKuota();
    //     dd($data);


    //     $unitPembimbing = $db->table('unit_user')
    //         ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
    //         ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
    //         ->where('unit_user.user_id', $userId)
    //         ->get()
    //         ->getResultArray();
        

    //     $unitIds = array_column($unitPembimbing, 'unit_id');

    //     // Ambil eselon user login
    //     $userLogin = $db->table('users')
    //         ->select('id, fullname, eselon')
    //         ->where('id', $userId)
    //         ->get()
    //         ->getRowArray();

    //     // Jika tidak ada unit, tampilkan kosong
    //     if (empty($unitIds)) {
    //         return view('pembimbing/penilaian', ['peserta' => [], 'pembimbing' => []]);
    //     }

    //     // Ambil peserta magang dari semua unit tersebut
    //     $builder = $db->table('magang')
    //         ->select('magang.magang_id, magang.tanggal_masuk, magang.tanggal_selesai, magang.pembimbing_id,
    //                 peserta.fullname AS nama_peserta, peserta.nisn_nim, instansi.nama_instansi, 
    //                 magang.laporan, magang.absensi,
    //                 jurusan.nama_jurusan,
    //                 penilaian.penilaian_id, penilaian.nilai_disiplin, penilaian.nilai_kerajinan, penilaian.nilai_tingkahlaku,
    //                 penilaian.nilai_kerjasama, penilaian.nilai_kreativitas, penilaian.nilai_kemampuankerja, 
    //                 penilaian.nilai_tanggungjawab, penilaian.nilai_penyerapan, penilaian.catatan, penilaian.tgl_penilaian,
    //                 penilaian.approve_kaunit, penilaian.tgl_disetujui, penilaian.approve_by,
    //                 pembimbing.fullname AS nama_pembimbing')
    //         ->join('users peserta', 'peserta.id = magang.user_id') 
    //         ->join('instansi', 'instansi.instansi_id = peserta.instansi_id')
    //         ->join('jurusan', 'jurusan.jurusan_id = peserta.jurusan_id')
    //         ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')
    //         ->join('users pembimbing', 'pembimbing.id = magang.pembimbing_id', 'left') 
    //         ->where('magang.status_akhir', 'magang')
    //         ->whereIn('magang.unit_id', $unitIds);

    //      // 🔹 Filter tambahan kalau bukan eselon 2
    //     if ($userLogin['eselon'] != 2) {
    //         $builder->where('magang.pembimbing_id', $userId);
    //     }

    //     $peserta = $builder->get()->getResultArray();

    //     // 🔹 Ambil data pembimbing (users yang terhubung ke unit yang sama)
    //     $pembimbing = $db->table('users')
    //         ->select('users.id, users.fullname, users.email, unit_user.unit_id')
    //         ->join('unit_user', 'unit_user.user_id = users.id')
    //         ->whereIn('unit_user.unit_id', $unitIds)
    //         ->get()
    //         ->getResultArray();
        

    //     return view('pembimbing/penilaian', [
    //         'peserta' => $peserta,
    //         'pembimbing' => $pembimbing,
    //         'userLogin' => $userLogin,
    //         'unitPembimbing' => $unitPembimbing

    //     ]);

    // }

    public function penilaian()
    {   
        $filter = $this->request->getGet('filter');
        $tingkat = $this->request->getGet('tingkat');
        $bulanMasuk  = $this->request->getGet('tanggal_masuk'); 
        $bulanKeluar = $this->request->getGet('tanggal_keluar');
        $today = date('Y-m-d');
        $db = \Config\Database::connect();
        $userId = user_id();

        $unitPembimbing = $db->table('unit_user')
            ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
            ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
            ->where('unit_user.user_id', $userId)
            ->get()
            ->getResultArray();

        $unitIds = array_column($unitPembimbing, 'unit_id');

        $userLogin = $db->table('users')
            ->select('id, fullname, eselon')
            ->where('id', $userId)
            ->get()
            ->getRowArray();

        if (empty($unitIds)) {
            return view('pembimbing/penilaian', [
                'peserta' => [],
                'pembimbing' => [],
                'unitPembimbing' => [],
            ]);
        }

        $mapTingkat = [
            'SMK' => ['SMK'],
            'Perguruan Tinggi' => ['D3', 'D4/S1', 'S2']
        ];

        $builder = $db->table('magang')
            ->select('magang.*,
                peserta.fullname AS nama_peserta, peserta.nisn_nim, instansi.nama_instansi, peserta.tingkat_pendidikan,
                jurusan.nama_jurusan,
                penilaian.penilaian_id, penilaian.nilai_disiplin, penilaian.nilai_kerajinan, penilaian.nilai_tingkahlaku,
                penilaian.nilai_kerjasama, penilaian.nilai_kreativitas, penilaian.nilai_kemampuankerja, 
                penilaian.nilai_tanggungjawab, penilaian.nilai_penyerapan, penilaian.catatan, penilaian.tgl_penilaian,
                penilaian.approve_kaunit, penilaian.tgl_disetujui, penilaian.approve_by,
                pembimbing.fullname AS nama_pembimbing')
            ->join('users peserta', 'peserta.id = magang.user_id') 
            ->join('instansi', 'instansi.instansi_id = peserta.instansi_id')
            ->join('jurusan', 'jurusan.jurusan_id = peserta.jurusan_id')
            ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')
            ->join('users pembimbing', 'pembimbing.id = magang.pembimbing_id', 'left') 
            ->where('magang.status_akhir', 'magang')
            ->whereIn('magang.unit_id', $unitIds);

        if ($tingkat && isset($mapTingkat[$tingkat])) {
            $builder->whereIn('peserta.tingkat_pendidikan', $mapTingkat[$tingkat]);
        }

        if ($bulanMasuk) {
            $builder->where('magang.tanggal_masuk >=', $bulanMasuk . '-01');
            $builder->where(
                'magang.tanggal_masuk <',
                date('Y-m-01', strtotime($bulanMasuk . ' +1 month'))
            );
        }
        if ($bulanKeluar) {
            $builder->where('magang.tanggal_selesai >=', $bulanKeluar . '-01');
            $builder->where(
                'magang.tanggal_selesai <',
                date('Y-m-01', strtotime($bulanKeluar . ' +1 month'))
            );
        }

        if ($filter == 'aktif')
            $builder->where('magang.tanggal_masuk <=', $today)->where('magang.tanggal_selesai >=', $today);
        if ($filter == 'akan_magang')
            $builder->where('magang.tanggal_masuk >', $today);
        if ($filter == 'belum_selesai')
            $builder->where('magang.tanggal_selesai <', $today);
        

        if ($userLogin['eselon'] != 2) {
            $builder->where('magang.pembimbing_id', $userId);
        }

        $peserta = $builder->get()->getResultArray();

                $chartData = [
                'SMK' => [
                    'proses' => 0,
                    'aktif' => 0,
                    'akan_masuk' => 0,
                    'belum_lulus' => 0
                ],
                'Perguruan Tinggi' => [
                    'proses' => 0,
                    'aktif' => 0,
                    'akan_masuk' => 0,
                    'belum_lulus' => 0
                ]
            ];

        foreach ($peserta as $row) {

            // Tentukan kelompok tingkat pendidikan
            $tingkat = $row['tingkat_pendidikan'];

            // Normalisasi (karena PT punya D3, D4/S1, S2)
            if (in_array($tingkat, ['D3', 'D4/S1', 'S2'])) {
                $tingkat = 'Perguruan Tinggi';
            } elseif ($tingkat === 'SMK') {
                $tingkat = 'SMK';
            } else {
                continue; // skip jika bukan dua kategori ini
            }

            // 1. PROSES — status_akhir = proses
            if ($row['status_akhir'] === 'proses') {
                $chartData[$tingkat]['proses']++;
            }

            // 2. AKTIF — sedang magang sekarang
            if ($row['tanggal_masuk'] <= $today && $row['tanggal_selesai'] >= $today) {
                $chartData[$tingkat]['aktif']++;
            }

            // 3. AKAN MASUK — tanggal masuk di masa mendatang
            if ($row['tanggal_masuk'] > $today) {
                $chartData[$tingkat]['akan_masuk']++;
            }

            // 4. BELUM LULUS — sudah lewat tapi status akhir masih magang
            if ($row['tanggal_selesai'] < $today && $row['status_akhir'] === 'magang') {
                $chartData[$tingkat]['belum_lulus']++;
            }
        }

        $pembimbing = $db->table('users')
            ->select('users.id, users.fullname, users.email, unit_user.unit_id')
            ->join('unit_user', 'unit_user.user_id = users.id')
            ->whereIn('unit_user.unit_id', $unitIds)
            ->get()
            ->getResultArray();

        $unitGet = $unitId ?? '';

        // atau pastikan string kosong jika null
        if ($unitGet === null) $unitGet = '';


        return view('pembimbing/penilaian', [
            'peserta' => $peserta,
            'pembimbing' => $pembimbing,
            'userLogin' => $userLogin,
            'unitPembimbing' => $unitPembimbing,
            'chartData' => $chartData,
            'unitGet'  => $unitGet
        ]);
    }

    public function assignPembimbingOLD($magang_id)
    {
        $db = \Config\Database::connect();
        $builder = $db->table('magang');

        $pembimbing_id = $this->request->getPost('pembimbing_id');

        if (empty($pembimbing_id)) {
            return redirect()->back()->with('error', 'Silakan pilih pembimbing.');
        }

        // Update pembimbing_id pada magang
        $builder->where('magang_id', $magang_id)
                ->update(['pembimbing_id' => $pembimbing_id]);

        if ($db->affectedRows() > 0) {
            return redirect()->back()->with('success', 'Pembimbing berhasil ditambahkan.');
        } else {
            return redirect()->back()->with('error', 'Gagal menyimpan pembimbing.');
        }
    }

    public function assignPembimbing($magang_id)
    {
        if (!$this->canAccessMagangUnit($magang_id)) {
            return redirect()->back()->with('error', 'Anda tidak memiliki akses ke peserta unit ini.');
        }

        $pembimbing_id = $this->request->getPost('pembimbing_id');

        if (empty($pembimbing_id)) {
            return redirect()->back()->with('error', 'Silakan pilih pembimbing.');
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $db->table('magang')
            ->where('magang_id', $magang_id)
            ->update([
                'pembimbing_id' => $pembimbing_id
            ]);
        
        $magang = $db->table('magang')
                ->select('magang.*, users.fullname AS nama_mhs, jurusan.nama_jurusan, instansi.nama_instansi')
                ->join('users', 'users.id = magang.user_id')
                ->join('jurusan', 'jurusan.jurusan_id = users.jurusan_id', 'left')
                ->join('instansi', 'instansi.instansi_id = users.instansi_id', 'left')
                ->where('magang.magang_id', $magang_id)
                ->get()
                ->getRowArray();

        $pembimbing = $db->table('users')
                ->select('id, email, fullname')
                ->where('id', $pembimbing_id)
                ->get()
                ->getRowArray();
        
        $assigner = $db->table('users')
                ->select('email, fullname')
                ->where('id', user_id())
                ->get()
                ->getRowArray();

        $db->transComplete();

        if ($db->transStatus() === false) {
            return redirect()->back()->with('error', 'Gagal menetapkan pembimbing.');
        }

        $email = \Config\Services::email();
        $email->setMailType('html');
        $unit_id = 44;
        $signature = getSignature($unit_id);
        if (!empty($assigner['email'])) {

            $email->clear();
            $email->setTo($assigner['email']);
            
            $email->setSubject('Pembimbing Magang Berhasil Ditetapkan');
            $email->setMessage(view('emails/assign_pembimbing_assigner', [
                'assigner'   => $assigner,
                'pembimbing' => $pembimbing,
                'magang'     => $magang,
                'signature' => $signature,
            ]));
            $email->send();
        }

        if (!empty($pembimbing['email'])) {

            $email->clear();
            $email->setTo($pembimbing['email']);
            $email->setSubject('Penetapan Sebagai Pembimbing Magang');
            $email->setMessage(view('emails/assign_pembimbing_pembimbing', [
                'pembimbing' => $pembimbing,
                'magang'     => $magang,
                'signature' => $signature,
            ]));
            $email->send();
        }

        return redirect()->back()->with('success', 'Pembimbing berhasil ditetapkan & email terkirim.');
    }

    public function updatePembimbing($magang_id)
    {
        if (!$this->canAccessMagangUnit($magang_id)) {
            return redirect()->back()->with('error', 'Anda tidak memiliki akses ke peserta unit ini.');
        }

        $pembimbing_id = $this->request->getPost('pembimbing_id');

        $this->magangModel->update($magang_id, [
            'pembimbing_id' => $pembimbing_id
        ]);

        return redirect()->back()->with('success', 'Pembimbing berhasil diperbarui.');
    }

    // public function save()
    // {
    //     helper(['form']);

    //     $validation = \Config\Services::validation();
    //     $validation->setRules([
    //         'magang_id'        => 'required|is_natural_no_zero',
    //         'disiplin'         => 'required|in_list[60,70,80,90,100]',
    //         'kerajinan'        => 'required|in_list[60,70,80,90,100]',
    //         'tingkahlaku'      => 'required|in_list[60,70,80,90,100]',
    //         'kerjasama'        => 'required|in_list[60,70,80,90,100]',
    //         'kreativitas'      => 'required|in_list[60,70,80,90,100]',
    //         'kemampuankerja'   => 'required|in_list[60,70,80,90,100]',
    //         'tanggungjawab'    => 'required|in_list[60,70,80,90,100]',
    //         'penyerapan'       => 'required|in_list[60,70,80,90,100]',
    //         'catatan'          => 'permit_empty|string|max_length[1000]'
    //     ]);

    //     // Jalankan validasi
    //     if (! $validation->withRequest($this->request)->run()) {
    //         return redirect()->back()
    //             ->with('error', implode('<br>', $validation->getErrors()))
    //             ->withInput();
    //     }

    //     // Pastikan pembimbing login
    //     $pembimbingId = user_id();
    //     if (! $pembimbingId) {
    //         return redirect()->back()->with('error', 'Anda belum login sebagai pembimbing.');
    //     }

    //     // Ambil data dari form
    //     $data = [
    //         'magang_id'            => (int) $this->request->getPost('magang_id'),
    //         'pembimbing_id'        => $pembimbingId,
    //         'nilai_disiplin'       => (int) $this->request->getPost('disiplin'),
    //         'nilai_kerajinan'      => (int) $this->request->getPost('kerajinan'),
    //         'nilai_tingkahlaku'    => (int) $this->request->getPost('tingkahlaku'),
    //         'nilai_kerjasama'      => (int) $this->request->getPost('kerjasama'),
    //         'nilai_kreativitas'    => (int) $this->request->getPost('kreativitas'),
    //         'nilai_kemampuankerja' => (int) $this->request->getPost('kemampuankerja'),
    //         'nilai_tanggungjawab'  => (int) $this->request->getPost('tanggungjawab'),
    //         'nilai_penyerapan'     => (int) $this->request->getPost('penyerapan'),
    //         'catatan'              => $this->request->getPost('catatan'),
    //     ];

    //     // Hitung rata-rata otomatis
    //     $total = $data['nilai_disiplin'] + $data['nilai_kerajinan'] + $data['nilai_tingkahlaku'] +
    //             $data['nilai_kerjasama'] + $data['nilai_kreativitas'] + $data['nilai_kemampuankerja'] +
    //             $data['nilai_tanggungjawab'] + $data['nilai_penyerapan'];
    //     $data['nilai_rata2'] = $total / 8;

    //     $db = \Config\Database::connect();
    //     $db->transStart();

    //     // Cek apakah sudah ada penilaian untuk magang ini
    //     $penilaian = $this->penilaianModel
    //         ->where('magang_id', $data['magang_id'])
    //         ->first();

    //     if ($penilaian) {
    //         // Update penilaian
    //         $this->penilaianModel->update($penilaian['penilaian_id'], $data);
    //     } else {
    //         // Insert penilaian baru
    //         $data['tgl_penilaian'] = date('Y-m-d H:i:s');
    //         $this->penilaianModel->insert($data);
    //     }

    //     $db->transComplete();

    //     if ($db->transStatus() === false) {
    //         return redirect()->back()->with('error', 'Gagal menyimpan penilaian.');
    //     }

    //     $email = \Config\Services::email();
    //     $email->setMailType('html');
    //     $unit_id = 44;
    //     $signature = getSignature($unit_id);
    //     if (!empty($assigner['email'])) {

    //         $email->clear();
    //         $email->setTo($assigner['email']);
            
    //         $email->setSubject('Pembimbing Magang Berhasil Ditetapkan');
    //         $email->setMessage(view('email/assign_pembimbing_assigner', [
    //             'assigner'   => $assigner,
    //             'pembimbing' => $pembimbing,
    //             'magang'     => $magang,
    //             'signature' => $signature,
    //         ]));
    //         $email->send();
    //     }

    //     if (!empty($pembimbing['email'])) {

    //         $email->clear();
    //         $email->setTo($pembimbing['email']);
    //         $email->setSubject('Penetapan Sebagai Pembimbing Magang');
    //         $email->setMessage(view('email/assign_pembimbing_pembimbing', [
    //             'pembimbing' => $pembimbing,
    //             'magang'     => $magang,
    //             'signature' => $signature,
    //         ]));
    //         $email->send();
    //     }

    //     return redirect()->back()->with('success', 'Pembimbing berhasil ditetapkan & email terkirim.');

    //     return redirect()->back()->with('success', 'Penilaian berhasil disimpan.');
    // }

    public function save()
    {
        helper(['form']);

        /* =========================
        VALIDASI
        ========================== */
        $validation = \Config\Services::validation();
        $validation->setRules([
            'magang_id'        => 'required|is_natural_no_zero',
            'disiplin'         => 'required|in_list[60,70,80,90,100]',
            'kerajinan'        => 'required|in_list[60,70,80,90,100]',
            'tingkahlaku'      => 'required|in_list[60,70,80,90,100]',
            'kerjasama'        => 'required|in_list[60,70,80,90,100]',
            'kreativitas'      => 'required|in_list[60,70,80,90,100]',
            'kemampuankerja'   => 'required|in_list[60,70,80,90,100]',
            'tanggungjawab'    => 'required|in_list[60,70,80,90,100]',
            'penyerapan'       => 'required|in_list[60,70,80,90,100]',
            'catatan'          => 'permit_empty|string|max_length[1000]'
        ]);

        if (! $validation->withRequest($this->request)->run()) {
            return redirect()->back()
                ->with('error', implode('<br>', $validation->getErrors()))
                ->withInput();
        }

        /* =========================
        CEK LOGIN PEMBIMBING & OTORISASI UNIT
        ========================== */
        $pembimbingId = user_id();
        if (! $pembimbingId) {
            return redirect()->back()->with('error', 'Anda belum login.');
        }

        if (!$this->canAccessMagangUnit((int) $this->request->getPost('magang_id'))) {
            return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menilai peserta dari unit lain.');
        }

        /* =========================
        DATA PENILAIAN
        ========================== */
        $data = [
            'magang_id'            => (int) $this->request->getPost('magang_id'),
            'pembimbing_id'        => $pembimbingId,
            'nilai_disiplin'       => (int) $this->request->getPost('disiplin'),
            'nilai_kerajinan'      => (int) $this->request->getPost('kerajinan'),
            'nilai_tingkahlaku'    => (int) $this->request->getPost('tingkahlaku'),
            'nilai_kerjasama'      => (int) $this->request->getPost('kerjasama'),
            'nilai_kreativitas'    => (int) $this->request->getPost('kreativitas'),
            'nilai_kemampuankerja' => (int) $this->request->getPost('kemampuankerja'),
            'nilai_tanggungjawab'  => (int) $this->request->getPost('tanggungjawab'),
            'nilai_penyerapan'     => (int) $this->request->getPost('penyerapan'),
            'catatan'              => $this->request->getPost('catatan'),
        ];

        $total = array_sum([
            $data['nilai_disiplin'],
            $data['nilai_kerajinan'],
            $data['nilai_tingkahlaku'],
            $data['nilai_kerjasama'],
            $data['nilai_kreativitas'],
            $data['nilai_kemampuankerja'],
            $data['nilai_tanggungjawab'],
            $data['nilai_penyerapan'],
        ]);
        $data['nilai_rata2'] = $total / 8;

        /* =========================
        SIMPAN KE DB
        ========================== */
        $db = \Config\Database::connect();
        $db->transStart();

        $penilaian = $this->penilaianModel
            ->where('magang_id', $data['magang_id'])
            ->first();

        if ($penilaian) {
            $this->penilaianModel->update($penilaian['penilaian_id'], $data);
        } else {
            $data['tgl_penilaian'] = date('Y-m-d H:i:s');
            $this->penilaianModel->insert($data);
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            return redirect()->back()->with('error', 'Gagal menyimpan penilaian.');
        }

        /* =========================
        DATA UNTUK EMAIL
        ========================== */

        // Data pembimbing (login)
        $pembimbing = $db->table('users')
            ->select('users.email, users.fullname, unit_user.unit_id')
            ->join('unit_user', 'unit_user.user_id = users.id', 'left')
            ->where('users.id', $pembimbingId)
            ->get()->getRowArray();

        // KA Unit (eselon 2 di unit yang sama)
        $kaUnit = $db->table('unit_user')
            ->select('users.email, users.fullname')
            ->join('users', 'users.id = unit_user.user_id')
            ->where('unit_user.unit_id', $pembimbing['unit_id'])
            ->where('users.eselon', 2)
            ->get()->getRowArray();

        // Data magang
        $magang = $db->table('magang')
            ->select('magang.*, users.fullname AS nama_mhs, jurusan.nama_jurusan, instansi.nama_instansi')
            ->join('users', 'users.id = magang.user_id')
            ->join('jurusan', 'jurusan.jurusan_id = users.jurusan_id', 'left')
            ->join('instansi', 'instansi.instansi_id = users.instansi_id', 'left')
            ->where('magang.magang_id', $data['magang_id'])
            ->get()
            ->getRowArray();
            
        $unit_id = 44;
        $signature = getSignature($unit_id);

        /* =========================
        KIRIM EMAIL
        ========================== */
        $email = \Config\Services::email();
        $email->setMailType('html');

        // 1️⃣ Email ke PEMBIMBING (self)
        if (!empty($pembimbing['email'])) {
            $email->clear();
            $email->setTo($pembimbing['email']);
            $email->setSubject('Penilaian Magang Berhasil Disimpan');
            $email->setMessage(view('emails/penilaian_sukses_pembimbing', [
                'pembimbing' => $pembimbing,
                'magang'     => $magang,
                'signature'  => $signature
            ]));
            $email->send();
        }

        // 2️⃣ Email ke KA UNIT (approval)
        if (!empty($kaUnit['email'])) {
            $email->clear();
            $email->setTo($kaUnit['email']);
            $email->setSubject('Penilaian Magang Menunggu Approval');
            $email->setMessage(view('emails/penilaian_approval_kaunit', [
                'kaUnit'    => $kaUnit,
                'magang'    => $magang,
                'signature' => $signature
            ]));
            $email->send();
        }

        return redirect()->back()->with('success', 'Penilaian berhasil disimpan & email terkirim.');
    }


    public function bulkApprove()
    {
        $magangIds = $this->request->getPost('magang_ids');
        $status    = $this->request->getPost('status');
        $catatan   = $this->request->getPost('catatan_reject');

        if (empty($magangIds)) {
            return redirect()->back()->with('error', 'Tidak ada peserta yang dipilih.');
        }

        $unitIds = $this->getPembimbingUnitIds();
        $allowedRows = empty($unitIds) ? [] : $this->magangModel
            ->select('magang_id')
            ->whereIn('magang_id', (array) $magangIds)
            ->whereIn('unit_id', $unitIds)
            ->findAll();
        $magangIds = array_column($allowedRows, 'magang_id');
        if (empty($magangIds)) {
            return redirect()->back()->with('error', 'Anda tidak memiliki akses ke peserta yang dipilih.');
        }

        $db = \Config\Database::connect();
        $builder = $db->table('penilaian');

        $data = [
            'tgl_disetujui' => date('Y-m-d H:i:s'),
            'approve_by'    => user_id(),
        ];

        if ($status === 'approve') {
            $data['approve_kaunit'] = 1;
            $data['catatan_approval'] = null;
        } elseif ($status === 'reject') {
            $data['approve_kaunit'] = 2;
            $data['catatan_approval'] = $catatan;
        } else {
            return redirect()->back()->with('error', 'Aksi tidak valid.');
        }

        $builder->whereIn('magang_id', $magangIds)->update($data);

        return redirect()->back()->with('success', 'Penilaian berhasil diproses untuk '.count($magangIds).' peserta.');
    }

    public function approve()
    {
        $db = \Config\Database::connect();

        // Ambil semua unit yang dipegang oleh pembimbing yang login
        $userId = user_id();
        // $unitPembimbing = $db->table('unit_user')
        //     ->select('unit_id')
        //     ->where('user_id', $userId)
        //     ->get()
        //     ->getResultArray();
        $unitPembimbing = $db->table('unit_user')
            ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
            ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
            ->where('unit_user.user_id', $userId)
            ->get()
            ->getResultArray();

        $unitIds = array_column($unitPembimbing, 'unit_id');

        // Jika tidak ada unit, tampilkan kosong
        if (empty($unitIds)) {
            return view('pembimbing/approve_nilai', ['peserta' => []]);
        }

        // Ambil peserta magang dari semua unit tersebut yang sudah dinilai, tapi belum approve
        $builder = $db->table('magang')
            ->select('magang.magang_id, magang.tanggal_masuk, magang.tanggal_selesai, magang.pembimbing_id,
                    magang.laporan, magang.absensi, jurusan.nama_jurusan,
                    peserta.fullname AS nama_peserta, peserta.nisn_nim, instansi.nama_instansi, 
                    penilaian.penilaian_id, penilaian.nilai_disiplin, penilaian.nilai_kerajinan, penilaian.nilai_tingkahlaku,
                    penilaian.nilai_kerjasama, penilaian.nilai_kreativitas, penilaian.nilai_kemampuankerja, 
                    penilaian.nilai_tanggungjawab, penilaian.nilai_penyerapan, penilaian.catatan, penilaian.tgl_penilaian,
                    penilaian.approve_kaunit, penilaian.tgl_disetujui, penilaian.approve_by, penilaian.catatan_approval,
                    pembimbing.fullname AS nama_pembimbing')
            ->join('users peserta', 'peserta.id = magang.user_id') 
            ->join('instansi', 'instansi.instansi_id = peserta.instansi_id')
            ->join('jurusan', 'jurusan.jurusan_id = peserta.jurusan_id')
            ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')
            ->join('users pembimbing', 'pembimbing.id = magang.pembimbing_id', 'left') 
            ->where('magang.status_akhir', 'magang')
            ->whereIn('magang.unit_id', $unitIds)
            ->where('penilaian.approve_kaunit !=', 1); // Belum di-approve

        $peserta = $builder->get()->getResultArray();

        return view('pembimbing/approve', ['peserta' => $peserta,'unitPembimbing' => $unitPembimbing]);
    }

    public function saveApprove()
    {
        $magangId = $this->request->getPost('magang_id');
        $status   = $this->request->getPost('status');
        $catatan  = $this->request->getPost('catatan_reject');

        if (!$magangId) {
            return redirect()->back()->with('error', 'ID Magang tidak ditemukan.');
        }

        if (!$this->canAccessMagangUnit($magangId)) {
            return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menyetujui penilaian unit lain.');
        }

        $db = \Config\Database::connect();

        if ($status === 'approve') {
            $db->table('penilaian')
                ->where('magang_id', $magangId)
                ->update([
                    'approve_kaunit' => 1,
                    'tgl_disetujui'  => date('Y-m-d H:i:s'),
                    'approve_by'     => user_id(),
                    'catatan_approval' => null, 
                ]);
            return redirect()->back()->with('success', 'Penilaian berhasil diapprove.');
        } elseif ($status === 'reject') {
            $db->table('penilaian')
                ->where('magang_id', $magangId)
                ->update([
                    'approve_kaunit' => 2,
                    'tgl_disetujui'  => date('Y-m-d H:i:s'),
                    'approve_by'     => user_id(),
                    'catatan_approval' => $catatan,
                ]);
            return redirect()->back()->with('success', 'Penilaian ditolak dengan catatan.');
        }

        return redirect()->back()->with('error', 'Aksi tidak valid.');
    }

    public function approveMagang()
    {
        $db = \Config\Database::connect();
        $userId = user_id();

        // =============================
        // Ambil unit pembimbing
        // =============================
        $unitPembimbing = $db->table('unit_user')
            ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
            ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
            ->where('unit_user.user_id', $userId)
            ->get()
            ->getResultArray();

        $unitIds = array_column($unitPembimbing, 'unit_id');

        if (empty($unitIds)) {
            return view('pembimbing/approve-magang', [
                'peserta' => [],
                'unitPembimbing' => []
            ]);
        }


        // =============================
        // SUBQUERY SAFETY (nilai max)
        // =============================
        $subSafety = "
            (
                SELECT 
                    relasi_id,
                    MAX(nilai) AS nilai_maksimal,
                    MAX(created_at) AS tanggal_terakhir,
                    MAX(percobaan_ke) AS percobaan_terakhir
                FROM jawaban_safety
                WHERE tipe = 'magang'
                GROUP BY relasi_id
            ) AS js
        ";


        // =============================
        // SUBQUERY RFID terakhir
        // =============================
        $subRfid = "
            (
                SELECT r1.*
                FROM rfid_assignment r1
                JOIN (
                    SELECT relasi_id, MAX(tanggal_pinjam) AS max_tanggal
                    FROM rfid_assignment
                    WHERE tipe = 'magang'
                    GROUP BY relasi_id
                ) r2 
                    ON r1.relasi_id = r2.relasi_id
                    AND r1.tanggal_pinjam = r2.max_tanggal
            ) AS ra
        ";


        // =============================
        // MAIN QUERY
        // =============================
        $builder = $this->magangModel

            ->select('
                magang.*,
                unit_kerja.unit_kerja,
                users.*,
                jurusan.nama_jurusan,
                instansi.nama_instansi,
                penilaian.*,

                province_ktp.province AS provinsi_ktp,
                province_dom.province AS provinsi_domisili,
                city_ktp.regency AS kota_ktp,
                city_ktp.type AS tipe_kota_ktp,
                city_dom.regency AS kota_domisili,
                city_dom.type AS tipe_kota_domisili,

                js.nilai_maksimal,
                js.tanggal_terakhir,
                js.percobaan_terakhir,

                rfid.rfid_no,
                rfid.id_rfid,
                ra.assignment_id,
                ra.status AS status_rfid,
                ra.tanggal_kembali,
                ra.tanggal_bayar,

                feedback.feedback_id
            ')

            // CASE harus dipisah + escape false
            ->select("
                CASE 
                    WHEN js.nilai_maksimal IS NULL THEN 'Belum Tes'
                    WHEN js.nilai_maksimal >= 70 THEN 'Lulus'
                    ELSE 'Belum Lulus'
                END AS status_tes
            ", false)

            ->join('users', 'users.id = magang.user_id')
            ->join('instansi', 'instansi.instansi_id = users.instansi_id')
            ->join('jurusan', 'jurusan.jurusan_id = users.jurusan_id')

            ->join('provinces AS province_ktp', 'province_ktp.id = users.province_id', 'left')
            ->join('provinces AS province_dom', 'province_dom.id = users.provinceDom_id', 'left')
            ->join('regencies AS city_ktp', 'city_ktp.id = users.city_id', 'left')
            ->join('regencies AS city_dom', 'city_dom.id = users.cityDom_id', 'left')

            ->join('unit_kerja', 'magang.unit_id = unit_kerja.unit_id')

            ->join($subSafety, 'js.relasi_id = magang.magang_id', 'left')
            ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')
            ->join('feedback', 'feedback.magang_id = magang.magang_id', 'left')

            ->join($subRfid, 'ra.relasi_id = magang.magang_id', 'left')
            ->join('rfid', 'rfid.id_rfid = ra.rfid_id', 'left')

            ->where('magang.status_akhir', 'magang')
            ->where('magang.finalisasi IS NOT NULL', null, false);


        $peserta = $builder->get()->getResultArray();


        return view('pembimbing/approve-magang', [
            'peserta' => $peserta,
            'unitPembimbing' => $unitPembimbing
        ]);
    }


    public function approveMagangold()
    {
        $db = \Config\Database::connect();
        $userId = user_id();

        // Ambil unit yang dipegang pembimbing
        $unitPembimbing = $db->table('unit_user')
            ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
            ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
            ->where('unit_user.user_id', $userId)
            ->get()
            ->getResultArray();

        $unitIds = array_column($unitPembimbing, 'unit_id');

        // Jika tidak pegang unit
        if (empty($unitIds)) {
            return view('pembimbing/approve-magang', [
                'peserta' => [],
                'unitPembimbing' => []
            ]);
        }

        $builder = $this->magangModel
            ->select('
                magang.*,
                unit_kerja.unit_kerja,
                users.*,
                jurusan.nama_jurusan,
                instansi.nama_instansi,
                penilaian.*,

                province_ktp.province AS provinsi_ktp,
                province_dom.province AS provinsi_domisili,
                city_ktp.regency AS kota_ktp,
                city_ktp.type AS tipe_kota_ktp,
                city_dom.regency AS kota_domisili,
                city_dom.type AS tipe_kota_domisili,

                js.nilai_maksimal,
                js.tanggal_terakhir,
                js.percobaan_terakhir,
                CASE 
                    WHEN js.nilai_maksimal IS NULL THEN "Belum Tes"
                    WHEN js.nilai_maksimal >= 70 THEN "Lulus"
                    ELSE "Belum Lulus"
                END AS status_tes,

                rfid.rfid_no,
                rfid.id_rfid,
                ra.assignment_id,
                ra.status AS status_rfid,
                ra.tanggal_kembali,
                ra.tanggal_bayar,

                feedback.feedback_id
            ')
            ->join('users', 'users.id = magang.user_id')
            ->join('instansi', 'instansi.instansi_id = users.instansi_id')
            ->join('jurusan', 'jurusan.jurusan_id = users.jurusan_id')

            ->join('provinces AS province_ktp', 'province_ktp.id = users.province_id', 'left')
            ->join('provinces AS province_dom', 'province_dom.id = users.provinceDom_id', 'left')
            ->join('regencies AS city_ktp', 'city_ktp.id = users.city_id', 'left')
            ->join('regencies AS city_dom', 'city_dom.id = users.cityDom_id', 'left')

            ->join('unit_kerja', 'magang.unit_id = unit_kerja.unit_id')

            // ===== Subquery: jawaban_safety (nilai maksimal)
            ->join('(
                SELECT 
                    relasi_id,
                    MAX(nilai) AS nilai_maksimal,
                    MAX(created_at) AS tanggal_terakhir,
                    MAX(percobaan_ke) AS percobaan_terakhir
                FROM jawaban_safety
                WHERE tipe = "magang"
                GROUP BY relasi_id
            ) js', 'js.relasi_id = magang.magang_id', 'left')

            // ===== Penilaian (diasumsikan 1 magang = 1 penilaian)
            ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')

            ->join('feedback', 'feedback.magang_id = magang.magang_id', 'left')

            // ===== Subquery: RFID terakhir
            ->join('(
                SELECT r1.*
                FROM rfid_assignment r1
                JOIN (
                    SELECT relasi_id, MAX(tanggal_pinjam) AS max_tanggal
                    FROM rfid_assignment
                    WHERE tipe = "magang"
                    GROUP BY relasi_id
                ) r2 
                    ON r1.relasi_id = r2.relasi_id
                AND r1.tanggal_pinjam = r2.max_tanggal
            ) ra', 'ra.relasi_id = magang.magang_id', 'left')

            ->join('rfid', 'rfid.id_rfid = ra.rfid_id', 'left')

            ->where('magang.status_akhir', 'magang')
            ->where('magang.finalisasi IS NOT NULL', null, false)
            ->whereIn('magang.unit_id', $unitIds);

        $peserta = $builder->get()->getResultArray();

        return view('pembimbing/approve-magang', [
            'peserta' => $peserta,
            'unitPembimbing' => $unitPembimbing
        ]);
    }

    //kemungkinan error agregad
    // public function approveMagang()
    // {
    //     $db = \Config\Database::connect();

    //     // Ambil semua unit yang dipegang oleh pembimbing yang login
    //     $userId = user_id();
    //     // $unitPembimbing = $db->table('unit_user')
    //     //     ->select('unit_id')
    //     //     ->where('user_id', $userId)
    //     //     ->get()
    //     //     ->getResultArray();
    //     $unitPembimbing = $db->table('unit_user')
    //         ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
    //         ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
    //         ->where('unit_user.user_id', $userId)
    //         ->get()
    //         ->getResultArray();

    //     $unitIds = array_column($unitPembimbing, 'unit_id');

    //     // Jika tidak ada unit, tampilkan kosong
    //     if (empty($unitIds)) {
    //         return view('pembimbing/approve_nilai', ['peserta' => []]);
    //     }

    //     // Ambil peserta magang dari semua unit tersebut yang sudah dinilai, tapi belum approve
    //     $builder = $this->magangModel->select('
    //                         magang.*,
    //                         unit_kerja.unit_kerja,
    //                         users.*,
    //                         jurusan.nama_jurusan,
    //                         instansi.nama_instansi,
    //                         penilaian.*,
    //                         province_ktp.province AS provinsi_ktp,
    //                         province_dom.province AS provinsi_domisili,
    //                         city_ktp.regency AS kota_ktp, 
    //                         city_ktp.type AS tipe_kota_ktp,
    //                         city_dom.regency AS kota_domisili,
    //                         city_dom.type AS tipe_kota_domisili,
    //                         MAX(jawaban_safety.nilai) as nilai_maksimal,
    //                         MAX(jawaban_safety.created_at) as tanggal_terakhir,
    //                         MAX(jawaban_safety.percobaan_ke) as percobaan_terakhir,
    //                         CASE 
    //                             WHEN MAX(jawaban_safety.nilai) IS NULL THEN "Belum Tes"
    //                             WHEN MAX(jawaban_safety.nilai) >= 70 THEN "Lulus"
    //                             ELSE "Belum Lulus"
    //                         END as status_tes,
    //                         rfid.rfid_no, rfid.id_rfid, 
    //                         ra.assignment_id, ra.status as status_rfid, ra.tanggal_kembali, ra.tanggal_bayar, 
    //                         feedback.feedback_id, 
    //                     ')
    //                     ->join('users', 'users.id = magang.user_id')
    //                     ->join('instansi', 'instansi.instansi_id = users.instansi_id')
    //                     ->join('jurusan', 'jurusan.jurusan_id = users.jurusan_id')
    //                     ->join('provinces AS province_ktp', 'province_ktp.id = users.province_id', 'left')
    //                     ->join('provinces AS province_dom', 'province_dom.id = users.provinceDom_id', 'left')
    //                     ->join('regencies AS city_ktp', 'city_ktp.id = users.city_id', 'left')
    //                     ->join('regencies AS city_dom', 'city_dom.id = users.cityDom_id', 'left')
    //                     ->join('unit_kerja', 'magang.unit_id = unit_kerja.unit_id')
    //                     ->join('jawaban_safety', 'magang.magang_id = jawaban_safety.relasi_id AND jawaban_safety.tipe = "magang"', 'left')
    //                     ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')
    //                     ->join('feedback', 'feedback.magang_id = magang.magang_id', 'left')
    //                     ->join("(
    //                             SELECT r1.*
    //                             FROM rfid_assignment r1
    //                             JOIN (
    //                                 SELECT relasi_id, MAX(tanggal_pinjam) AS max_created
    //                                 FROM rfid_assignment
    //                                 WHERE tipe = 'magang'
    //                                 GROUP BY relasi_id
    //                             ) r2 ON r1.relasi_id = r2.relasi_id AND r1.tanggal_pinjam = r2.max_created
    //                         ) AS ra", 'ra.relasi_id = magang.magang_id', 'left')
    //                     ->join('rfid', 'rfid.id_rfid = ra.rfid_id', 'left')
    //                     ->where('magang.status_akhir', 'magang')
    //                     ->where('magang.finalisasi !=', null)
    //                     ->groupBy('magang.magang_id');

    //     $peserta = $builder->get()->getResultArray();


    //     return view('pembimbing/approve-magang', ['peserta' => $peserta,'unitPembimbing' => $unitPembimbing, ]);
    // }

    // public function setApproveMagang()
    // {
    //     $magangIds = $this->request->getPost('magang_ids');
    //     $userId    = user_id();

    //     if (!empty($magangIds)) {
    //         $this->magangModel->whereIn('magang_id', $magangIds)
    //             ->set([
    //                 'ka_unit_approve' => 1,
    //                 'tanggal_approve' => date('Y-m-d H:i:s'),
    //                 'status_akhir'    => 'lulus'
    //             ])
    //             ->update();

    //         return redirect()->back()->with('success', count($magangIds).' peserta berhasil di-approve.');
    //     }

    //     return redirect()->back()->with('error', 'Tidak ada peserta yang dipilih untuk approve.');
    // }

    public function setApproveMagang()
    {
        $magangIds = $this->request->getPost('magang_ids');
        $userId    = user_id();

        if (empty($magangIds)) {
            return redirect()->back()->with('error', 'Tidak ada peserta yang dipilih untuk approve.');
        }

        $db      = \Config\Database::connect();
        $email   = \Config\Services::email();
        $tanggal = date('Y-m-d H:i:s');

        // Ambil data peserta
        $pesertaList = $db->table('magang')
            ->select('magang.*, users.*, unit_kerja.unit_kerja, jurusan.nama_jurusan, instansi.nama_instansi')
            ->join('users', 'users.id = magang.user_id', 'left')
            ->join('jurusan', 'users.jurusan_id = jurusan.jurusan_id', 'left')
            ->join('instansi', 'users.instansi_id = instansi.instansi_id', 'left')
            ->join('unit_kerja', 'unit_kerja.unit_id = magang.unit_id', 'left')
            ->whereIn('magang.magang_id', $magangIds)
            ->get()
            ->getResult();

        foreach ($pesertaList as $data) {
            // Update data approve
            $updateData = [
                'ka_unit_approve' => 1,
                'tanggal_approve' => $tanggal,
                'status_akhir'    => 'lulus',
            ];
            $this->magangModel->update($data->magang_id, $updateData);

            // Kirim email
            $toEmail = $data->email;
            if (!empty($toEmail)) {
                $email->clear(true);
                $email->setTo($toEmail);
                $unit_id = 44;
                $signature = getSignature($unit_id);
                $email->setSubject('Sertifikat Magang Anda Sudah Tersedia');
                $email->setMailType('html');

                $email->setMessage(view('emails/approve_sertifikat', [
                    'nama'            => $data->fullname ?? $data->username,
                    'unit'            => $data->unit_kerja ?? 'Unit terkait',
                    'jurusan'         => $data->nama_jurusan,
                    'instansi'        => $data->nama_instansi,
                    'tanggal_masuk'   => $data->tanggal_masuk,
                    'tanggal_selesai' => $data->tanggal_selesai,
                    'signature' => $signature
                ]));

                if (!$email->send()) {
                    log_message('error', "Gagal kirim email sertifikat ID {$data->magang_id}: " . print_r($email->printDebugger(), true));
                }
            }
        }

        return redirect()->back()->with('success', count($magangIds).' peserta berhasil di-approve dan email sudah dikirim.');
    }

    public function alumniMagang()
    {
        $bulan = $this->request->getGet('bulan');
        $tahun = $this->request->getGet('tahun');

        $db = \Config\Database::connect();
        $userId = user_id();

        // =============================
        // Unit pembimbing
        // =============================
        $unitPembimbing = $db->table('unit_user')
            ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
            ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
            ->where('unit_user.user_id', $userId)
            ->get()
            ->getResultArray();

        $unitIds = array_column($unitPembimbing, 'unit_id');


        // =============================
        // SUBQUERY SAFETY
        // =============================
        $subSafety = "
            (
                SELECT 
                    relasi_id,
                    MAX(nilai) AS nilai_maksimal,
                    MAX(created_at) AS tanggal_terakhir,
                    MAX(percobaan_ke) AS percobaan_terakhir
                FROM jawaban_safety
                WHERE tipe = 'magang'
                GROUP BY relasi_id
            ) AS js
        ";


        // =============================
        // SUBQUERY RFID terakhir
        // =============================
        $subRfid = "
            (
                SELECT r1.*
                FROM rfid_assignment r1
                JOIN (
                    SELECT relasi_id, MAX(tanggal_pinjam) AS max_tanggal
                    FROM rfid_assignment
                    WHERE tipe = 'magang'
                    GROUP BY relasi_id
                ) r2
                    ON r1.relasi_id = r2.relasi_id
                    AND r1.tanggal_pinjam = r2.max_tanggal
            ) AS ra
        ";


        // =============================
        // MAIN QUERY
        // =============================
        $builder = $this->magangModel

            ->select('
                magang.*,
                unit_kerja.unit_kerja,
                users.*,
                jurusan.nama_jurusan,
                instansi.nama_instansi,
                penilaian.*,

                province_ktp.province AS provinsi_ktp,
                province_dom.province AS provinsi_domisili,
                city_ktp.regency AS kota_ktp,
                city_ktp.type AS tipe_kota_ktp,
                city_dom.regency AS kota_domisili,
                city_dom.type AS tipe_kota_domisili,

                js.nilai_maksimal,
                js.tanggal_terakhir,
                js.percobaan_terakhir,

                rfid.rfid_no,
                rfid.id_rfid,
                ra.assignment_id,
                ra.status AS status_rfid,
                ra.tanggal_kembali,
                ra.tanggal_bayar,

                feedback.feedback_id
            ')

            // ✅ CASE dipisah + escape false
            ->select("
                CASE 
                    WHEN js.nilai_maksimal IS NULL THEN 'Belum Tes'
                    WHEN js.nilai_maksimal >= 70 THEN 'Lulus'
                    ELSE 'Belum Lulus'
                END AS status_tes
            ", false)

            ->join('users', 'users.id = magang.user_id')
            ->join('instansi', 'instansi.instansi_id = users.instansi_id')
            ->join('jurusan', 'jurusan.jurusan_id = users.jurusan_id')

            ->join('provinces AS province_ktp', 'province_ktp.id = users.province_id', 'left')
            ->join('provinces AS province_dom', 'province_dom.id = users.provinceDom_id', 'left')
            ->join('regencies AS city_ktp', 'city_ktp.id = users.city_id', 'left')
            ->join('regencies AS city_dom', 'city_dom.id = users.cityDom_id', 'left')

            ->join('unit_kerja', 'magang.unit_id = unit_kerja.unit_id')

            ->join($subSafety, 'js.relasi_id = magang.magang_id', 'left')
            ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')
            ->join('feedback', 'feedback.magang_id = magang.magang_id', 'left')

            ->join($subRfid, 'ra.relasi_id = magang.magang_id', 'left')
            ->join('rfid', 'rfid.id_rfid = ra.rfid_id', 'left')

            ->where('magang.status_akhir', 'lulus')
            ->orderBy('magang.tanggal_approve', 'DESC');


        // =============================
        // Filter bulan/tahun (cast int & parameterized untuk mencegah SQL Injection)
        // =============================
        if (!empty($bulan) && is_numeric($bulan)) {
            $bulanInt = (int) $bulan;
            if ($bulanInt >= 1 && $bulanInt <= 12) {
                $builder->where('MONTH(magang.tanggal_masuk)', $bulanInt);
            }
        }

        if (!empty($tahun) && is_numeric($tahun)) {
            $tahunInt = (int) $tahun;
            if ($tahunInt >= 1900 && $tahunInt <= 2100) {
                $builder->where('YEAR(magang.tanggal_masuk)', $tahunInt);
            }
        }


        $data = $builder->get()->getResultArray();

        $unitList = $this->unitKerjaModel->findAll();
        $rfid = $this->rfidModel->findAll();


        return view('admin/kelola_alumni', [
            'data' => $data,
            'unitList' => $unitList,
            'rfidList' => $rfid,
            'unitPembimbing' => $unitPembimbing
        ]);
    }

    public function alumniMagangold()
    {
        $bulan = $this->request->getGet('bulan');
        $tahun = $this->request->getGet('tahun');

        $db = \Config\Database::connect();
        $userId = user_id();

        // Unit pembimbing
        $unitPembimbing = $db->table('unit_user')
            ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
            ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
            ->where('unit_user.user_id', $userId)
            ->get()
            ->getResultArray();

        $unitIds = array_column($unitPembimbing, 'unit_id');

        $builder = $this->magangModel
            ->select('
                magang.*,
                unit_kerja.unit_kerja,
                users.*,
                jurusan.nama_jurusan,
                instansi.nama_instansi,
                penilaian.*,

                province_ktp.province AS provinsi_ktp,
                province_dom.province AS provinsi_domisili,
                city_ktp.regency AS kota_ktp,
                city_ktp.type AS tipe_kota_ktp,
                city_dom.regency AS kota_domisili,
                city_dom.type AS tipe_kota_domisili,

                js.nilai_maksimal,
                js.tanggal_terakhir,
                js.percobaan_terakhir,
                CASE 
                    WHEN js.nilai_maksimal IS NULL THEN "Belum Tes"
                    WHEN js.nilai_maksimal >= 70 THEN "Lulus"
                    ELSE "Belum Lulus"
                END AS status_tes,

                rfid.rfid_no,
                rfid.id_rfid,
                ra.assignment_id,
                ra.status AS status_rfid,
                ra.tanggal_kembali,
                ra.tanggal_bayar,

                feedback.feedback_id
            ')
            ->join('users', 'users.id = magang.user_id')
            ->join('instansi', 'instansi.instansi_id = users.instansi_id')
            ->join('jurusan', 'jurusan.jurusan_id = users.jurusan_id')

            ->join('provinces AS province_ktp', 'province_ktp.id = users.province_id', 'left')
            ->join('provinces AS province_dom', 'province_dom.id = users.provinceDom_id', 'left')
            ->join('regencies AS city_ktp', 'city_ktp.id = users.city_id', 'left')
            ->join('regencies AS city_dom', 'city_dom.id = users.cityDom_id', 'left')

            ->join('unit_kerja', 'magang.unit_id = unit_kerja.unit_id')

            // ===== Subquery: jawaban_safety (nilai maksimal)
            ->join('(
                SELECT 
                    relasi_id,
                    MAX(nilai) AS nilai_maksimal,
                    MAX(created_at) AS tanggal_terakhir,
                    MAX(percobaan_ke) AS percobaan_terakhir
                FROM jawaban_safety
                WHERE tipe = "magang"
                GROUP BY relasi_id
            ) js', 'js.relasi_id = magang.magang_id', 'left')

            ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')
            ->join('feedback', 'feedback.magang_id = magang.magang_id', 'left')

            // ===== Subquery RFID terakhir
            ->join('(
                SELECT r1.*
                FROM rfid_assignment r1
                JOIN (
                    SELECT relasi_id, MAX(tanggal_pinjam) AS max_tanggal
                    FROM rfid_assignment
                    WHERE tipe = "magang"
                    GROUP BY relasi_id
                ) r2 
                    ON r1.relasi_id = r2.relasi_id
                AND r1.tanggal_pinjam = r2.max_tanggal
            ) ra', 'ra.relasi_id = magang.magang_id', 'left')

            ->join('rfid', 'rfid.id_rfid = ra.rfid_id', 'left')

            ->where('magang.status_akhir', 'lulus')
            ->orderBy('magang.tanggal_approve', 'DESC');

        if (!empty($bulan)) {
            $builder->where('MONTH(magang.tanggal_masuk)', $bulan);
        }

        if (!empty($tahun)) {
            $builder->where('YEAR(magang.tanggal_masuk)', $tahun);
        }

        $data = $builder->get()->getResultArray();

        $unitList = $this->unitKerjaModel->findAll();
        $rfid = $this->rfidModel->findAll();

        return view('admin/kelola_alumni', [
            'data' => $data,
            'unitList' => $unitList,
            'rfidList' => $rfid,
            'unitPembimbing' => $unitPembimbing
        ]);
    }


    //error agregad groupby
    // public function alumniMagang()
    // {
    //     $bulan = $this->request->getGet('bulan');
    //     $tahun = $this->request->getGet('tahun');

    //     $db = \Config\Database::connect();
    //     $userId = user_id();
    //     $unitPembimbing = $db->table('unit_user')
    //         ->select('unit_kerja.unit_id, unit_kerja.unit_kerja')
    //         ->join('unit_kerja', 'unit_kerja.unit_id = unit_user.unit_id')
    //         ->where('unit_user.user_id', $userId)
    //         ->get()
    //         ->getResultArray();
        

    //     $unitIds = array_column($unitPembimbing, 'unit_id');

    //     // Ambil eselon user login
    //     $userLogin = $db->table('users')
    //         ->select('id, fullname, eselon')
    //         ->where('id', $userId)
    //         ->get()
    //         ->getRowArray();

    //     $builder = $this->magangModel->select('
    //                         magang.*,
    //                         unit_kerja.unit_kerja,
    //                         users.*,
    //                         jurusan.nama_jurusan,
    //                         instansi.nama_instansi,
    //                         penilaian.*,
    //                         province_ktp.province AS provinsi_ktp,
    //                         province_dom.province AS provinsi_domisili,
    //                         city_ktp.regency AS kota_ktp, 
    //                         city_ktp.type AS tipe_kota_ktp,
    //                         city_dom.regency AS kota_domisili,
    //                         city_dom.type AS tipe_kota_domisili,
    //                         MAX(jawaban_safety.nilai) as nilai_maksimal,
    //                         MAX(jawaban_safety.created_at) as tanggal_terakhir,
    //                         MAX(jawaban_safety.percobaan_ke) as percobaan_terakhir,
    //                         CASE 
    //                             WHEN MAX(jawaban_safety.nilai) IS NULL THEN "Belum Tes"
    //                             WHEN MAX(jawaban_safety.nilai) >= 70 THEN "Lulus"
    //                             ELSE "Belum Lulus"
    //                         END as status_tes,
    //                         rfid.rfid_no, rfid.id_rfid, 
    //                         ra.assignment_id, ra.status as status_rfid, ra.tanggal_kembali, ra.tanggal_bayar, 
    //                         feedback.feedback_id, 
    //                     ')
    //                     ->join('users', 'users.id = magang.user_id')
    //                     ->join('instansi', 'instansi.instansi_id = users.instansi_id')
    //                     ->join('jurusan', 'jurusan.jurusan_id = users.jurusan_id')
    //                     ->join('provinces AS province_ktp', 'province_ktp.id = users.province_id', 'left')
    //                     ->join('provinces AS province_dom', 'province_dom.id = users.provinceDom_id', 'left')
    //                     ->join('regencies AS city_ktp', 'city_ktp.id = users.city_id', 'left')
    //                     ->join('regencies AS city_dom', 'city_dom.id = users.cityDom_id', 'left')
    //                     ->join('unit_kerja', 'magang.unit_id = unit_kerja.unit_id')
    //                     ->join('jawaban_safety', 'magang.magang_id = jawaban_safety.relasi_id AND jawaban_safety.tipe = "magang"', 'left')
    //                     ->join('penilaian', 'penilaian.magang_id = magang.magang_id', 'left')
    //                     ->join('feedback', 'feedback.magang_id = magang.magang_id', 'left')
    //                     ->join("(
    //                             SELECT r1.*
    //                             FROM rfid_assignment r1
    //                             JOIN (
    //                                 SELECT relasi_id, MAX(tanggal_pinjam) AS max_created
    //                                 FROM rfid_assignment
    //                                 WHERE tipe = 'magang'
    //                                 GROUP BY relasi_id
    //                             ) r2 ON r1.relasi_id = r2.relasi_id AND r1.tanggal_pinjam = r2.max_created
    //                         ) AS ra", 'ra.relasi_id = magang.magang_id', 'left')
    //                     ->join('rfid', 'rfid.id_rfid = ra.rfid_id', 'left')
    //                     ->where('magang.status_akhir', 'lulus')
    //                     ->orderBy('magang.tanggal_approve')
    //                     ->groupBy('magang.magang_id');


    //     if (!empty($bulan)) {
    //         $builder->where('MONTH(magang.tanggal_masuk)', $bulan);
    //     }

    //     if (!empty($tahun)) {
    //         $builder->where('YEAR(magang.tanggal_masuk)', $tahun);
    //     }

    //     $data = $builder->findAll();
    //     $unitList = $this->unitKerjaModel->findAll();
    //     $rfid = $this->rfidModel->findAll();

    //     return view('admin/kelola_alumni', ['data' => $data, 'unitList' => $unitList, 'rfidList' => $rfid, 'unitPembimbing' => $unitPembimbing]);
    // }

    // public function setApproveMagang()
    // {
    //     $magangId = $this->request->getPost('magang_id');
    //     $userId   = user_id(); // ID pembimbing ka unit A

    //     $this->magangModel->update($magangId, [
    //         'ka_unit_approve' => 1,
    //         'tanggal_approve' => date('Y-m-d H:i:s')
    //     ]);

    //     return redirect()->back()->with('success', 'Magang berhasil di-approve.');
    // }




}
