<?php

namespace App\Commands;

use App\Services\EmailQueueService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class RunCron extends BaseCommand
{
    protected $group       = 'Cron';
    protected $name        = 'cron:run';
    protected $description = 'Menjalankan tugas cron job Magang & Penelitian secara handal dan terpantau melalui CLI.';
    protected $usage       = 'cron:run [job_name] [date|kemarin] [--dry-run] [--status]';

    protected $arguments = [
        'job_name' => 'Pilihan tugas: auto-tolak | remind-pembimbing | remind-unit | remind-laporan | email-akhir | remind-berkas | all',
        'date'     => 'Opsional: tanggal target masuk (misal 2026-11-02) atau keyword "kemarin" untuk kompensasi job terlewat',
    ];

    protected $options = [
        '--dry-run' => 'Simulasi read-only: menampilkan jumlah data target tanpa mengubah DB atau mengirim email',
        '--status'  => 'Menampilkan ringkasan status eksekusi terakhir semua cron job dari cron-status.json',
    ];

    public function run(array $params)
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $isStatus = CLI::getOption('status') !== null || array_key_exists('status', $params);
        if ($isStatus) {
            return $this->showStatus();
        }

        $isDryRun = CLI::getOption('dry-run') !== null || array_key_exists('dry-run', $params);

        // Extract positional arguments only
        $positional = [];
        foreach ($params as $k => $v) {
            if (is_int($k) && $v !== null && !str_starts_with((string) $v, '-')) {
                $positional[] = $v;
            }
        }

        $jobTarget  = strtolower((string) ($positional[0] ?? 'all'));
        $dateParam  = $positional[1] ?? null;
        $customDate = null;

        if ($dateParam) {
            if (in_array(strtolower($dateParam), ['kemarin', 'yesterday'], true)) {
                $customDate = date('Y-m-d', strtotime('-1 day +3 days'));
            } elseif (strtotime($dateParam) !== false) {
                $customDate = date('Y-m-d', strtotime($dateParam));
            }
        }

        $token = (string) env('cron.secretToken', '');
        if ($token === '') {
            CLI::error('[ERROR] cron.secretToken belum dikonfigurasi di file .env!');
            log_message('error', 'CRON ABORTED: cron.secretToken is not configured in .env');
            return EXIT_ERROR;
        }

        $cron = new \App\Controllers\CronController();
        $cron->initController(\Config\Services::request(), \Config\Services::response(), \Config\Services::logger());

        $jobDefinitions = [
            'auto-tolak' => [
                'name'    => 'Auto Tolak Tidak Konfirmasi (SLA 3 Hari)',
                'handler' => fn() => $cron->autoTolakTidakKonfirmasi($token),
                'dryRun'  => fn() => $this->dryRunAutoTolak(),
            ],
            'remind-pembimbing' => [
                'name'    => 'Reminder Penetapan Pembimbing Unit',
                'handler' => fn() => $cron->remindSetPembimbing($token),
                'dryRun'  => fn() => $this->dryRunRemindPembimbing(),
            ],
            'remind-unit' => [
                'name'    => 'Reminder Unit Kerja H-3 Masuk' . ($customDate ? " (Target Masuk: $customDate)" : ''),
                'handler' => fn() => $cron->remindUnit($token, $customDate),
                'dryRun'  => fn() => $this->dryRunRemindUnit($customDate),
            ],
            'remind-laporan' => [
                'name'    => 'Reminder Upload Laporan & Absensi',
                'handler' => fn() => $cron->reminderUploadLaporan($token),
                'dryRun'  => fn() => $this->dryRunRemindLaporan(),
            ],
            'email-akhir' => [
                'name'    => 'Kirim Email Akhir Program & Feedback',
                'handler' => fn() => $cron->autoKirimEmailAkhirProgram($token),
                'dryRun'  => fn() => $this->dryRunEmailAkhir(),
            ],
            'remind-berkas' => [
                'name'    => 'Reminder Lengkapi Berkas BPJS Ketenagakerjaan',
                'handler' => fn() => $cron->reminderLengkapiBerkas($token),
                'dryRun'  => fn() => $this->dryRunRemindBerkas(),
            ],
        ];

        $aliasMap = [
            'autotolaktidakkonfirmasi'  => 'auto-tolak',
            'remind-pembimbing'         => 'remind-pembimbing',
            'remindpembimbing'          => 'remind-pembimbing',
            'remind-unit'               => 'remind-unit',
            'remindunit'                => 'remind-unit',
            'remind-upload-laporan'     => 'remind-laporan',
            'remind-laporan'            => 'remind-laporan',
            'reminduploadlaporan'       => 'remind-laporan',
            'autokirimemailakhirmagang' => 'email-akhir',
            'email-akhir'               => 'email-akhir',
            'reminderlengkapiberkas'    => 'remind-berkas',
            'remind-berkas'             => 'remind-berkas',
        ];

        if (isset($aliasMap[$jobTarget])) {
            $jobTarget = $aliasMap[$jobTarget];
        }

        $modeLabel = $isDryRun ? ' [DRY-RUN]' : '';
        $now       = date('Y-m-d H:i:s');
        CLI::write('==================================================', 'yellow');
        CLI::write("[$now] Memulai Job Cron: " . strtoupper($jobTarget) . $modeLabel, 'yellow');
        CLI::write('==================================================', 'yellow');

        $jobsToRun = [];
        if ($jobTarget === 'all') {
            $jobsToRun = $jobDefinitions;
        } elseif (isset($jobDefinitions[$jobTarget])) {
            $jobsToRun[$jobTarget] = $jobDefinitions[$jobTarget];
        } else {
            CLI::error("Job '$jobTarget' tidak dikenal.");
            CLI::write('Daftar job yang valid: ' . implode(', ', array_keys($jobDefinitions)) . ', all');
            return EXIT_ERROR;
        }

        $totalOk   = 0;
        $totalFail = 0;

        foreach ($jobsToRun as $key => $job) {
            CLI::print("-> Menjalankan [{$job['name']}]{$modeLabel}... ");
            $startedAt = microtime(true);

            try {
                if ($isDryRun) {
                    $outputData = $job['dryRun']();
                } else {
                    $response   = $job['handler']();
                    $outputData = null;

                    if ($response instanceof \CodeIgniter\HTTP\ResponseInterface) {
                        if ($response->getStatusCode() >= 400) {
                            throw new \RuntimeException('HTTP ' . $response->getStatusCode() . ': ' . $response->getBody());
                        }
                        $outputData = json_decode($response->getBody(), true);
                    }
                }

                $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
                $detailText = $outputData ? ' => ' . json_encode($outputData, JSON_UNESCAPED_SLASHES) : '';

                CLI::write("[BERHASIL] ({$durationMs}ms){$detailText}", 'green');
                log_message('info', "CRON SUCCESS{$modeLabel} [{$key}] ({$durationMs}ms): " . json_encode($outputData));

                if (!$isDryRun) {
                    $this->recordJobStatus($key, 'ok', $durationMs, $outputData);
                }

                $totalOk++;
            } catch (\Throwable $e) {
                $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
                CLI::write("[GAGAL] ({$durationMs}ms): " . $e->getMessage(), 'red');
                log_message('error', "CRON ERROR{$modeLabel} [{$key}] ({$durationMs}ms): " . $e->getMessage() . "\n" . $e->getTraceAsString());

                if (!$isDryRun) {
                    $this->recordJobStatus($key, 'failed', $durationMs, ['error' => $e->getMessage()]);
                }

                $totalFail++;
            }

            usleep(500000);
        }

        if (!$isDryRun) {
            try {
                (new EmailQueueService())->syncStatusFile();
            } catch (\Throwable $e) {
                log_message('warning', 'CRON queue status sync skipped: ' . $e->getMessage());
            }
        }

        $finished = date('Y-m-d H:i:s');
        CLI::write('--------------------------------------------------', 'yellow');
        CLI::write("[$finished] Selesai{$modeLabel}. Sukses: $totalOk, Gagal: $totalFail", $totalFail > 0 ? 'red' : 'green');
        CLI::write('==================================================', 'yellow');

        return $totalFail > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }

    private function statusFilePath(): string
    {
        return WRITEPATH . 'logs/cron-status.json';
    }

    private function recordJobStatus(string $jobKey, string $status, int $durationMs, $result): void
    {
        $path = $this->statusFilePath();
        $lock = WRITEPATH . 'cache/cron-status-json.lock';
        $fh   = @fopen($lock, 'c');
        if ($fh) {
            @flock($fh, LOCK_EX);
        }

        try {
            $data = [];
            if (is_file($path)) {
                $decoded = json_decode((string) @file_get_contents($path), true);
                if (is_array($decoded)) {
                    $data = $decoded;
                }
            }

            $prev = $data[$jobKey] ?? [];
            $now  = date('c');

            $data[$jobKey] = [
                'last_run'     => $now,
                'last_status'  => $status,
                'duration_ms'  => $durationMs,
                'last_success' => $status === 'ok' ? $now : ($prev['last_success'] ?? null),
                'result'       => $result,
            ];

            $tmpPath = $path . '.tmp.' . getmypid();
            if (@file_put_contents($tmpPath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL, LOCK_EX) !== false) {
                @chmod($tmpPath, 0660);
                @rename($tmpPath, $path);
            }
        } finally {
            if ($fh) {
                @flock($fh, LOCK_UN);
                @fclose($fh);
            }
        }
    }

    private function showStatus(): int
    {
        $path = $this->statusFilePath();
        if (!is_file($path)) {
            CLI::write('Belum ada catatan eksekusi cron (cron-status.json belum terbentuk).', 'yellow');
            return EXIT_SUCCESS;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || empty($data)) {
            CLI::write('File status cron kosong.', 'yellow');
            return EXIT_SUCCESS;
        }

        $thead = ['Job', 'Status', 'Last Run', 'Duration', 'Result'];
        $tbody = [];
        foreach ($data as $job => $info) {
            if ($job === '_queue' || !is_array($info)) {
                continue;
            }
            $tbody[] = [
                $job,
                strtoupper((string) ($info['last_status'] ?? '-')),
                (string) ($info['last_run'] ?? '-'),
                isset($info['duration_ms']) ? $info['duration_ms'] . 'ms' : '-',
                json_encode($info['result'] ?? [], JSON_UNESCAPED_SLASHES),
            ];
        }

        if (!empty($tbody)) {
            CLI::table($tbody, $thead);
        }

        if (isset($data['_queue']) && is_array($data['_queue'])) {
            $q = $data['_queue'];
            CLI::write(
                sprintf(
                    'Email Queue: pending=%d | processing=%d | sent_24h=%d | failed_24h=%d | pacing=%d/min (%dms)',
                    (int) ($q['pending'] ?? 0),
                    (int) ($q['processing'] ?? 0),
                    (int) ($q['sent_24h'] ?? 0),
                    (int) ($q['failed_24h'] ?? 0),
                    (int) ($q['rate_limit_per_min'] ?? 18),
                    (int) ($q['delay_ms'] ?? 3300)
                ),
                'cyan'
            );
        }

        return EXIT_SUCCESS;
    }

    private function dryRunAutoTolak(): array
    {
        $db      = Database::connect();
        $expired = date('Y-m-d', strtotime('-3 days'));
        $out     = [];
        foreach (['magang', 'penelitian'] as $table) {
            $count = $db->table($table)
                ->where("$table.status_konfirmasi", null)
                ->where("$table.status_seleksi", 'Diterima')
                ->where("$table.tanggal_seleksi <=", $expired)
                ->countAllResults();
            $out[$table] = ['kandidat_auto_tolak' => $count, 'cutoff_seleksi' => $expired];
        }
        return $out;
    }

    private function dryRunRemindPembimbing(): array
    {
        $db    = Database::connect();
        $today = date('Y-m-d');
        $out   = [];
        foreach (['magang', 'penelitian'] as $table) {
            $rows = $db->table($table)
                ->select('unit_kerja.email_pimpinan')
                ->join('unit_kerja', "unit_kerja.unit_id = $table.unit_id", 'left')
                ->where("$table.status_akhir", $table)
                ->where("$table.pembimbing_id IS NULL", null, false)
                ->where("$table.tanggal_masuk <", $today)
                ->get()->getResult();
            $uniqueEmails = count(array_unique(array_filter(array_map(fn($r) => $r->email_pimpinan, $rows))));
            $out[$table] = ['peserta_tanpa_pembimbing' => count($rows), 'email_unit_target' => $uniqueEmails];
        }
        return $out;
    }

    private function dryRunRemindUnit(?string $customDate): array
    {
        $db   = Database::connect();
        $date = $customDate ?? date('Y-m-d', strtotime('+3 days'));
        $out  = [];
        foreach (['magang', 'penelitian'] as $table) {
            $rows = $db->table($table)
                ->select('unit_kerja.email_pimpinan')
                ->join('unit_kerja', "unit_kerja.unit_id = $table.unit_id", 'left')
                ->where("$table.tanggal_masuk", $date)
                ->where("$table.status_akhir", $table)
                ->get()->getResult();
            $uniqueEmails = count(array_unique(array_filter(array_map(fn($r) => $r->email_pimpinan, $rows))));
            $out[$table] = ['target_tanggal_masuk' => $date, 'peserta' => count($rows), 'email_unit_target' => $uniqueEmails];
        }
        return $out;
    }

    private function dryRunRemindLaporan(): array
    {
        $db    = Database::connect();
        $today = date('Y-m-d');
        $out   = [];

        $mCount = $db->table('magang')
            ->whereIn('status_akhir', ['magang', 'lulus'])
            ->where('tanggal_selesai <=', $today)
            ->where("DATE_ADD(tanggal_selesai, INTERVAL 15 DAY) >=", $today)
            ->groupStart()
                ->groupStart()->where('laporan IS NULL')->where('url_laporan IS NULL')->groupEnd()
                ->orGroupStart()->where('absensi IS NULL')->where('url_absensi IS NULL')->groupEnd()
            ->groupEnd()
            ->countAllResults();

        $pCount = $db->table('penelitian')
            ->whereIn('status_akhir', ['penelitian', 'lulus'])
            ->where('tanggal_selesai <=', $today)
            ->where("DATE_ADD(tanggal_selesai, INTERVAL 15 DAY) >=", $today)
            ->groupStart()
                ->where('formulir_penelitian IS NULL')
                ->orWhere('absensi IS NULL')
            ->groupEnd()
            ->countAllResults();

        $out['magang']     = ['peserta_belum_upload' => $mCount];
        $out['penelitian'] = ['peserta_belum_upload' => $pCount];
        return $out;
    }

    private function dryRunEmailAkhir(): array
    {
        $db    = Database::connect();
        $today = date('Y-m-d');
        $out   = [];
        foreach (['magang', 'penelitian'] as $table) {
            $count = $db->table($table)
                ->where("$table.tanggal_selesai", $today)
                ->where("$table.status_akhir", $table)
                ->countAllResults();
            $out[$table] = ['peserta_selesai_hari_ini' => $count, 'tanggal' => $today];
        }
        return $out;
    }

    private function dryRunRemindBerkas(): array
    {
        $db  = Database::connect();
        $out = [];
        foreach (['magang', 'penelitian'] as $table) {
            $count = $db->table($table)
                ->join('users', "users.id = $table.user_id", 'left')
                ->where("$table.status_akhir", $table)
                ->whereIn("DATEDIFF($table.tanggal_masuk, CURDATE())", [7, 6, 5, 4])
                ->groupStart()
                    ->where('users.bpjs_tk IS NULL')
                    ->orWhere('users.buktibpjs_tk IS NULL')
                    ->orWhere('users.bpjs_tk', '')
                    ->orWhere('users.buktibpjs_tk', '')
                ->groupEnd()
                ->countAllResults();
            $out[$table] = ['peserta_berkas_bpjs_kurang' => $count];
        }
        return $out;
    }
}
