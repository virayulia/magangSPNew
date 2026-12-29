<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Session\Session;
// use Myth\Auth\Config\Auth as AuthConfig;
use App\Models\UserModel;
use App\Entities\User;
use App\Models\ProvinceModel;
use App\Models\RegenciesModel;
use App\Models\PenelitianModel;
use App\Models\InstansiModel;
use App\Models\JurusanModel;

class AuthController extends Controller
{
    /**
     * Analysis assist; remove after CodeIgniter 4.3 release.
     *
     * @var CLIRequest|IncomingRequest
     */
    protected $request;

    protected $auth;
    protected $provinsiModel;
    protected $regenciesModel;
    protected $penelitianModel;
    protected $instansiModel;
    protected $jurusanModel;


    /**
     * @var AuthConfig
     */
    protected $config;

    /**
     * @var Session
     */
    protected $session;

    /**
     * Constructor
     */
    public function __construct()
    {
        // Most services in this controller require
        // the session to be started - so fire it up!
        $this->session = service('session');

        $this->config = config('Auth');
        $this->auth   = service('authentication');
        $this->provinsiModel = new ProvinceModel();
        $this->regenciesModel = new RegenciesModel();
        $this->penelitianModel = new PenelitianModel();
        $this->instansiModel = new InstansiModel();
        $this->jurusanModel = new JurusanModel();
    }

    // --------------------------------------------------------------------
    // Login/out
    // --------------------------------------------------------------------
    /**
     * Displays the login form, or redirects
     * the user to their destination/home if
     * they are already logged in.
     *
     * @return RedirectResponse|string
     */
    public function login()
    {
        // No need to show a login form if the user
        // is already logged in.
        if ($this->auth->check()) {
            $redirectURL = session('redirect_url') ?? site_url($this->config->landingRoute);
            unset($_SESSION['redirect_url']);

            return redirect()
                ->to($redirectURL);
        }

        // Set a return URL if none is specified (restrict to same host to prevent open redirect).
        $prevUrl = session('redirect_url') ?? previous_url();
        $_SESSION['redirect_url'] = $this->_sanitizeRedirectUrl($prevUrl);

        // Display the login view.
        return $this->_render($this->config->views['login'], ['config' => $this->config]);
    }

    private function _sanitizeRedirectUrl(?string $url): string
    {
        $fallback = site_url($this->config->landingRoute);
        if (empty($url)) {
            return $fallback;
        }
        $baseHost = parse_url(base_url(), PHP_URL_HOST);
        $urlHost  = parse_url($url, PHP_URL_HOST);
        if ($urlHost !== null && strcasecmp($urlHost, (string) $baseHost) !== 0) {
            return $fallback;
        }
        return $url;
    }

    /**
     * Attempts to verify the user's credentials
     * through a POST request.
     *
     * @return RedirectResponse
     */
    public function attemptLogin()
    {
        $throttler = service('throttler');
        $ipKey     = 'login_' . md5($this->request->getIPAddress());
        if ($throttler->check($ipKey, 10, MINUTE) === false) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Terlalu banyak percobaan login. Silakan tunggu ' . $throttler->getTokentime() . ' detik.');
        }

        $rules = [
            'login'    => 'required',
            'password' => 'required',
        ];
        if ($this->config->validFields === ['email']) {
            $rules['login'] .= '|valid_email';
        }

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $login    = $this->request->getPost('login');
        $password = $this->request->getPost('password');
        $remember = (bool) $this->request->getPost('remember');

        // Determine credential type
        $type = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // Try to log them in...
        if (! $this->auth->attempt([$type => $login, 'password' => $password], $remember)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $this->auth->error() ?? lang('Auth.badAttempt'));
        }
        

        // Ambil user yang login & regenerasi session ID untuk mencegah session fixation
        session()->regenerate();
        $user = $this->auth->user();
        
        if (
            $user->must_change_password == 1 &&
            array_intersect(['admin', 'pembimbing'], $user->getRoles())
        ) {
            return redirect()->to(site_url('must-change-password'));
        }else{
            if (in_array('admin', $user->getRoles())) {
                $redirectURL = site_url('/admin/dashboard');
            } else if (in_array('pembimbing', $user->getRoles())) {
                $redirectURL = site_url('/pembimbing/penilaian');
            }else{
                $redirectURL = $this->_sanitizeRedirectUrl(session('redirect_url'));
            }
        }
        
        unset($_SESSION['redirect_url']);

        return redirect()
            ->to($redirectURL)
            ->withCookies()
            ->with('message', lang('Auth.loginSuccess'));
    }

    /**
     * Log the user out.
     *
     * @return RedirectResponse
     */
    public function logout()
    {
        if ($this->auth->check()) {
            $this->auth->logout();
        }

        return redirect()->to(site_url('/'));
    }

    // --------------------------------------------------------------------
    // Register
    // --------------------------------------------------------------------
    /**
     * Displays the user registration page.
     *
     * @return RedirectResponse|string
     */
    public function register()
    {
        // check if already logged in.
        if ($this->auth->check()) {
            return redirect()->back();
        }

        // Check if registration is allowed
        if (! $this->config->allowRegistration) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', lang('Auth.registerDisabled'));
        }
        $data['instansi'] =$this->instansiModel->findAll();

        $data['jurusan'] =$this->jurusanModel->findAll();
        
        $data['provinsi'] = $this->provinsiModel->select('id,province')->orderBy('id')->findAll();
        $data['config']   = $this->config;

        return $this->_render($this->config->views['register'], $data);
    }

    public function getCities()
    {
        $provinsi_id = $this->request->getVar('provinsi');
        $searchTerm = $this->request->getVar('searchTerm');

        $provinsi_id = $this->request->getVar('provinsi');
        if (!$provinsi_id) {
            return $this->response->setJSON(['data' => []]);
        }

        $query = $this->regenciesModel->select('id, regency')
                                ->where('province_id', $provinsi_id);

        if ($searchTerm) {
            $query->like('regency', $searchTerm);
        }

        $listCities = $query->orderBy('id')->findAll();

        $data = [];
        foreach ($listCities as $value) {
            $data[] = [
                'id' => $value['id'],
                'text' => $value['regency'],
            ];
        }

        return $this->response->setJSON(['data' => $data]);
    }

    public function getInstansi()
    {
        $kelompok = $this->request->getGet('kelompok'); // 'smk' atau 'pt'

        $model = new InstansiModel();


        if ($kelompok === 'smk') {
            $data = $model->where('tingkat', $kelompok)->findAll();
        } else {
            $data = $model->where('tingkat', $kelompok)->findAll();
        }

        return $this->response->setJSON($data);
    }

    /**
     * Attempt to register a new user.
     *
     * @return RedirectResponse
     */
   

    public function attemptRegister()
    {
        // Check if registration is allowed
        if (! $this->config->allowRegistration) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', lang('Auth.registerDisabled'));
        }

        $users = model(UserModel::class);

        // Validate passwords
        $validationRules = [
            'nama' => 'required|min_length[3]|max_length[100]',
            'email' => [
                'rules'  => 'required|valid_email|is_unique[users.email]',
                'errors' => [
                    'required'   => 'Email wajib diisi.',
                    'valid_email'=> 'Format email tidak valid.',
                    'is_unique'  => 'Email sudah terdaftar. Gunakan email lain.',
                ]
            ],
            'password' => [
                'label' => 'Password',
                'rules' => 'required|min_length[8]|regex_match[/(?=.*[A-Z])(?=.*[a-z])(?=.*[\d\W])/]',
                'errors' => [
                    'required'   => 'Password wajib diisi.',
                    'min_length' => 'Password minimal 8 karakter.',
                    'regex_match'=> 'Password harus mengandung huruf besar, kecil, dan angka/simbol.'
                ]
            ],
            'pass_confirm' => 'required|matches[password]',
            'no_hp' => 'required|numeric|min_length[10]|max_length[15]',
            'jenis_kelamin' => 'required|in_list[L,P]',
            'nisn_nim' => [
                'rules' => 'required|min_length[5]|max_length[20]|is_unique[users.nisn_nim]',
                'errors' => [
                    'required'   => 'NISN/NIM wajib diisi.',
                    'is_unique'  => 'NISN/NIM sudah terdaftar. Gunakan NISN/NIM lain.',
                ]
            ],
            'alamat' => 'required|min_length[5]',
            'provinsi' => 'required',
            'kota' => 'required',
            'user_image' => [
                'rules' => 'uploaded[user_image]|is_image[user_image]|max_size[user_image,2048]|mime_in[user_image,image/jpg,image/jpeg,image/png]',
                'errors' => [
                    'uploaded'  => 'Foto profil wajib diupload.',
                    'is_image'  => 'File harus berupa gambar.',
                    'max_size'  => 'Ukuran foto maksimal 2MB.',
                    'mime_in'   => 'Format foto harus JPG, JPEG, atau PNG.'
                ]
            ],
            'jenjang_pendidikan' => 'required|in_list[SMK,D3,D4/S1,S2]',
            'instansi' => 'required',
            'jurusan' => 'required',
            'semester' => 'required|numeric',

            'surat_permohonan' => [
                'rules' => 'uploaded[surat_permohonan]|max_size[surat_permohonan,2048]|ext_in[surat_permohonan,pdf]|mime_in[surat_permohonan,application/pdf]',
                'errors' => [
                    'uploaded'  => 'Surat permohonan wajib diupload.',
                    'max_size'  => 'Ukuran surat permohonan maksimal 2MB.',
                    'ext_in'    => 'Surat permohonan hanya boleh dalam format PDF.',
                    'mime_in'   => 'File surat permohonan harus berformat PDF yang valid.'
                ]
            ],
            'no_surat' => 'required',
            'tanggal_surat' => 'required|valid_date[Y-m-d]',
            'nama_pimpinan' => 'required',
            'jabatan' => 'required',
            'email_instansi' => 'required|valid_email',
            'ktp_kk' => [
                'rules' => 'uploaded[ktp_kk]|max_size[ktp_kk,2048]|ext_in[ktp_kk,jpg,jpeg,png,pdf]|mime_in[ktp_kk,image/jpeg,image/png,application/pdf]',
                'errors' => [
                    'uploaded'  => 'KTP/KK wajib diupload.',
                    'max_size'  => 'Ukuran KTP/KK maksimal 2MB.',
                    'ext_in'    => 'KTP/KK hanya boleh JPG, JPEG, PNG, atau PDF.',
                    'mime_in'   => 'File KTP/KK harus berupa gambar JPG/PNG atau PDF yang valid.'
                ]
            ],
        ];

        // Tambahkan nilai_ipk hanya jika jenjang D3 ke atas
        $jenjang = $this->request->getPost('jenjang_pendidikan');
        if (in_array($jenjang, ['D3', 'D4/S1', 'S2'])) {
            $validationRules['nilai_ipk'] = [
                'rules'  => 'required|decimal|greater_than_equal_to[1]|less_than_equal_to[4]',
                'errors' => [
                    'required'               => 'Nilai IPK wajib diisi.',
                    'decimal'                => 'Nilai IPK harus berupa angka desimal.',
                    'greater_than_equal_to'  => 'Nilai IPK minimal 1.00.',
                    'less_than_equal_to'     => 'Nilai IPK maksimal 4.00.'
                ]
            ];

            $validationRules['cv'] = [
                'rules'  => 'uploaded[cv]|max_size[cv,2048]|ext_in[cv,pdf]|mime_in[cv,application/pdf]',
                'errors' => [
                    'uploaded' => 'CV wajib diupload.',
                    'max_size' => 'Ukuran file CV maksimal 2MB.',
                    'ext_in'   => 'Format CV harus PDF.',
                    'mime_in'  => 'File CV harus berupa PDF yang valid.'
                ]
            ];

            $validationRules['proposal'] = [
                'rules'  => 'uploaded[proposal]|max_size[proposal,2048]|ext_in[proposal,pdf]|mime_in[proposal,application/pdf]',
                'errors' => [
                    'uploaded' => 'Proposal wajib diupload.',
                    'max_size' => 'Ukuran file Proposal maksimal 2MB.',
                    'ext_in'   => 'Format Proposal harus PDF.',
                    'mime_in'  => 'File Proposal harus berupa PDF yang valid.'
                ]
            ];
        }


        // Tambahkan field opsional domisili
        $validationRules['domisili'] = 'permit_empty';
        $validationRules['provinsiDom'] = 'permit_empty|numeric';
        $validationRules['kotaDom'] = 'permit_empty|numeric';
        $validationRules['instagram'] = 'permit_empty';
        $validationRules['instagram_followers'] = 'permit_empty|numeric';
        $validationRules['tiktok'] = 'permit_empty';
        $validationRules['tiktok_followers'] = 'permit_empty|numeric';

        if (! $this->validate($validationRules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        // Upload file dokumen
        $fullname = $this->request->getPost('nama');

        $user_image = $this->_uploadFile('user_image', 'uploads/user-image', $fullname, 'user-image');
        $cvName = $this->_uploadFile('cv', 'uploads/cv', $fullname, 'cv');
        $proposalName = $this->_uploadFile('proposal', 'uploads/proposal', $fullname, 'proposal');
        $suratName = $this->_uploadFile('surat_permohonan', 'uploads/surat-permohonan', $fullname, 'surat-permohonan');
        $ktpName = $this->_uploadFile('ktp_kk', 'uploads/ktp-kk', $fullname, 'ktp-kk');
       
        
        // Data user
        $allowedPostFields = array_merge(['password'], $this->config->validFields, $this->config->personalFields);
        $userData = $this->request->getPost($allowedPostFields);

        $userData = array_merge($userData, [
            'fullname' => $this->request->getPost('nama'),
            'user_image' => $user_image,
            'no_hp' => $this->request->getPost('no_hp'),
            'jenis_kelamin' => $this->request->getPost('jenis_kelamin'),
            'nisn_nim' => $this->request->getPost('nisn_nim'),
            'alamat' => $this->request->getPost('alamat'),
            'province_id' => $this->request->getPost('provinsi'),
            'city_id' => $this->request->getPost('kota'),
            'domisili' => $this->request->getPost('domisili'),
            'provinceDom_id' => $this->request->getPost('provinsiDom'),
            'cityDom_id' => $this->request->getPost('kotaDom'),
            'instagram' => $this->request->getPost('instagram'),
            'instagram_followers' => $this->request->getPost('instagram_followers'),
            'tiktok' => $this->request->getPost('tiktok'),
            'tiktok_followers' => $this->request->getPost('tiktok_followers'),
            'instansi_id' => $this->request->getPost('instansi'),
            'jurusan_id' => $this->request->getPost('jurusan'),
            'tingkat_pendidikan' => $this->request->getPost('jenjang_pendidikan'),
            'semester' => $this->request->getPost('semester'),
            'nilai_ipk' => $this->request->getPost('nilai_ipk'),
            'cv' => $cvName,
            'proposal' => $proposalName,
            'surat_permohonan' => $suratName,
            'no_surat' => $this->request->getPost('no_surat'),
            'tanggal_surat' => $this->request->getPost('tanggal_surat'),
            'nama_pimpinan' => $this->request->getPost('nama_pimpinan'),
            'jabatan' => $this->request->getPost('jabatan'),
            'email_instansi' => $this->request->getPost('email_instansi'),
            'ktp_kk' => $ktpName,
        ]);

        $user = new User($userData);

        $this->config->requireActivation === null ? $user->activate() : $user->generateActivateHash();

        // Default group
        if (! empty($this->config->defaultUserGroup)) {
            $users = $users->withGroup($this->config->defaultUserGroup);
        }

        if (! $users->save($user)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $users->errors());
        }


        if ($this->config->requireActivation !== null) {
            $activator = service('activator');
            $sent      = $activator->send($user);

            if (! $sent) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->with('error', $activator->error() ?? lang('Auth.unknownError'));
            }

            return redirect()
                ->route('login')
                ->with('message', lang('Auth.activationSuccess'));
        }

        return redirect()
            ->route('login')
            ->with('message', lang('Auth.registerSuccess'));
    }

    private function _uploadFile($field, $path, $fullname, $type)
    {
        $file = $this->request->getFile($field);
        if ($file && $file->isValid() && !$file->hasMoved()) {
            // Slugify nama
            $slugName = url_title($fullname, '-', true);
            $typeSlug = url_title($type, '-', true);
            $randomNumber = random_int(1000, 9999);
            $ext = $file->getExtension();
            $newName = "{$slugName}-{$typeSlug}-{$randomNumber}.{$ext}";

            $file->move($path, $newName);
            return $newName;
        }
        return null;
    }



    // --------------------------------------------------------------------
    // Forgot Password
    // --------------------------------------------------------------------
    /**
     * Displays the forgot password form.
     *
     * @return RedirectResponse|string
     */
    public function forgotPassword()
    {
        if ($this->config->activeResetter === null) {
            return redirect()
                ->route('login')
                ->with('error', lang('Auth.forgotDisabled'));
        }

        return $this->_render($this->config->views['forgot'], ['config' => $this->config]);
    }

    /**
     * Attempts to find a user account with that password
     * and send password reset instructions to them.
     *
     * @return RedirectResponse
     */
    public function attemptForgot()
    {
        if ($this->config->activeResetter === null) {
            return redirect()
                ->route('login')
                ->with('error', lang('Auth.forgotDisabled'));
        }

        $throttler = service('throttler');
        if ($throttler->check('forgot_' . md5($this->request->getIPAddress()), 5, MINUTE) === false) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Terlalu banyak permintaan reset password. Silakan coba beberapa saat lagi.');
        }

        $rules = [
            'email' => [
                'label' => lang('Auth.emailAddress'),
                'rules' => 'required|valid_email',
            ],
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $users = model(UserModel::class);

        $user = $users->where('email', $this->request->getPost('email'))->first();

        if (null === $user) {
            return redirect()
                ->back()
                ->with('error', lang('Auth.forgotNoUser'));
        }

        // Save the reset hash /
        $user->generateResetHash();
        $users->save($user);

        $resetter = service('resetter');
        $sent     = $resetter->send($user);

        if (! $sent) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $resetter->error() ?? lang('Auth.unknownError'));
        }

        return redirect()
            ->route('reset-password')
            ->with('message', lang('Auth.forgotEmailSent'));
    }

    /**
     * Displays the Reset Password form.
     *
     * @return RedirectResponse|string
     */
    public function resetPassword()
    {
        if ($this->config->activeResetter === null) {
            return redirect()
                ->route('login')
                ->with('error', lang('Auth.forgotDisabled'));
        }

        $token = $this->request->getGet('token');

        return $this->_render($this->config->views['reset'], [
            'config' => $this->config,
            'token'  => $token,
        ]);
    }

    /**
     * Verifies the code with the email and saves the new password,
     * if they all pass validation.
     *
     * @return RedirectResponse
     */
    public function attemptReset()
    {
        if ($this->config->activeResetter === null) {
            return redirect()
                ->route('login')
                ->with('error', lang('Auth.forgotDisabled'));
        }

        $throttler = service('throttler');
        if ($throttler->check('reset_' . md5($this->request->getIPAddress()), 5, MINUTE) === false) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Terlalu banyak percobaan reset password. Silakan coba beberapa saat lagi.');
        }

        $users = model(UserModel::class);

        // First things first - log the reset attempt.
        $users->logResetAttempt(
            $this->request->getPost('email'),
            $this->request->getPost('token'),
            $this->request->getIPAddress(),
            (string) $this->request->getUserAgent()
        );

        $rules = [
            'token'        => 'required',
            'email'        => 'required|valid_email',
            'password'     => 'required|required|min_length[8]|regex_match[/(?=.*[A-Z])(?=.*[a-z])(?=.*\d).+/]',
            'pass_confirm' => 'required|matches[password]',
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $user = $users->where('email', $this->request->getPost('email'))
            ->where('reset_hash', $this->request->getPost('token'))
            ->first();

        if (null === $user) {
            return redirect()
                ->back()
                ->with('error', lang('Auth.forgotNoUser'));
        }

        // Reset token still valid?
        if (! empty($user->reset_expires) && time() > $user->reset_expires->getTimestamp()) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', lang('Auth.resetTokenExpired'));
        }

        // Success! Save the new password, and cleanup the reset hash.
        $user->password         = $this->request->getPost('password');
        $user->reset_hash       = null;
        $user->reset_at         = date('Y-m-d H:i:s');
        $user->reset_expires    = null;
        $user->force_pass_reset = false;
        $users->save($user);

        return redirect()
            ->route('login')
            ->with('message', lang('Auth.resetSuccess'));
    }

    /**
     * Activate account.
     *
     * @return mixed
     */
    public function activateAccount()
    {
        $users = model(UserModel::class);

        // First things first - log the activation attempt.
        $users->logActivationAttempt(
            $this->request->getGet('token'),
            $this->request->getIPAddress(),
            (string) $this->request->getUserAgent()
        );

        $throttler = service('throttler');

        if ($throttler->check(md5($this->request->getIPAddress()), 2, MINUTE) === false) {
            return service('response')
                ->setStatusCode(429)
                ->setBody(lang('Auth.tooManyRequests', [$throttler->getTokentime()]));
        }

        $user = $users->where('activate_hash', $this->request->getGet('token'))
            ->where('active', 0)
            ->first();

        if (null === $user) {
            return redirect()
                ->route('login')
                ->with('error', lang('Auth.activationNoUser'));
        }

        $user->activate();

        $users->save($user);

        return redirect()
            ->route('login')
            ->with('message', lang('Auth.registerSuccess'));
    }

    /**
     * Resend activation account.
     *
     * @return mixed
     */
    public function resendActivateAccount()
    {
        if ($this->config->requireActivation === null) {
            return redirect()
                ->route('login');
        }

        $throttler = service('throttler');

        if ($throttler->check(md5($this->request->getIPAddress()), 2, MINUTE) === false) {
            return service('response')
                ->setStatusCode(429)
                ->setBody(lang('Auth.tooManyRequests', [$throttler->getTokentime()]));
        }

        $login = urldecode($this->request->getGet('login'));
        $type  = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $users = model(UserModel::class);

        $user = $users->where($type, $login)
            ->where('active', 0)
            ->first();

        if (null === $user) {
            return redirect()
                ->route('login')
                ->with('error', lang('Auth.activationNoUser'));
        }

        $activator = service('activator');
        $sent      = $activator->send($user);

        if (! $sent) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $activator->error() ?? lang('Auth.unknownError'));
        }

        // Success!
        return redirect()
            ->route('login')
            ->with('message', lang('Auth.activationSuccess'));
    }

    /**
     * Render the view.
     *
     * @return string
     */
    protected function _render(string $view, array $data = [])
    {
        return view($view, $data);
    }
}
