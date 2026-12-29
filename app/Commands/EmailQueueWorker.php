<?php

namespace App\Commands;

use App\Services\EmailQueueService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class EmailQueueWorker extends BaseCommand
{
    protected $group       = 'Cron';
    protected $name        = 'email:work';
    protected $description = 'Worker antrian email magangSP dengan rate-limit pacing aman untuk Outlook SMTP.';
    protected $usage       = 'email:work [--sleep=5] [--max-time=3600] [--max-jobs=200] [--once] [--status] [--retry-failed]';

    protected $options = [
        '--sleep'        => 'Detik jeda polling saat antrian kosong (default: 5)',
        '--max-time'     => 'Durasi maksimum proses worker sebelum graceful restart oleh Supervisor (default: 3600)',
        '--max-jobs'     => 'Jumlah email maksimum per siklus proses worker sebelum graceful restart (default: 200)',
        '--once'         => 'Proses satu batch antrian yang siap saat ini lalu keluar (tidak looping)',
        '--status'       => 'Tampilkan status ringkasan antrian email dan sinkronkan cron-status.json',
        '--retry-failed' => 'Masukkan ulang seluruh email berstatus failed ke antrian pending',
    ];

    private bool $shouldStop = false;

    public function run(array $params)
    {
        set_time_limit(0);
        ini_set('memory_limit', '256M');

        $queue = new EmailQueueService();

        if (CLI::getOption('status') !== null || array_key_exists('status', $params)) {
            $stats = $queue->syncStatusFile();
            $this->printStats($stats);
            return EXIT_SUCCESS;
        }

        if (CLI::getOption('retry-failed') !== null || array_key_exists('retry-failed', $params)) {
            $count = $queue->retryFailed();
            $queue->syncStatusFile();
            CLI::write("[OK] {$count} email berstatus failed dikembalikan ke antrian pending.", 'green');
            return EXIT_SUCCESS;
        }

        $isOnce  = CLI::getOption('once') !== null || array_key_exists('once', $params);
        $sleep   = max(1, (int) (CLI::getOption('sleep') ?? 5));
        $maxTime = max(30, (int) (CLI::getOption('max-time') ?? 3600));
        $maxJobs = max(1, (int) (CLI::getOption('max-jobs') ?? 200));

        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn() => $this->shouldStop = true);
            pcntl_signal(SIGINT, fn() => $this->shouldStop = true);
        }

        $maxPerMin        = $queue->maxPerMinute();
        $delayMs          = $queue->delayMs();
        $batchPauseEvery  = $queue->batchPauseEvery();
        $batchPauseSec    = $queue->batchPauseSeconds();
        $startedAt        = time();
        $processed        = 0;
        $sentInSession    = 0;
        $lastSyncAt       = 0;
        $lastHousekeepAt  = 0;

        CLI::write(
            sprintf(
                '[%s] magangSP Email Worker started (max_per_min=%d, delay=%dms, batch_pause=%d/%ds, max_time=%ds, max_jobs=%d%s)',
                date('Y-m-d H:i:s'),
                $maxPerMin,
                $delayMs,
                $batchPauseEvery,
                $batchPauseSec,
                $maxTime,
                $maxJobs,
                $isOnce ? ', mode=once' : ''
            ),
            'yellow'
        );

        while (!$this->shouldStop) {
            $now = time();

            // Periodic stale recovery + pruning every 5 minutes
            if ($now - $lastHousekeepAt >= 300) {
                $recovered = $queue->recoverStaleProcessing(300);
                if ($recovered > 0) {
                    CLI::write('[' . date('Y-m-d H:i:s') . "] Recovered {$recovered} stale processing email(s).", 'yellow');
                }
                $queue->pruneOld(14, 30);
                $lastHousekeepAt = $now;
            }

            // Refresh status telemetry file every 30s so SecMon always sees live queue stats
            if ($now - $lastSyncAt >= 30) {
                $queue->syncStatusFile();
                $lastSyncAt = $now;
            }

            // Sliding-window Outlook rate-limit guard (strictly below 30 msg/min)
            $sentLastMin = $queue->countSentLastMinute();
            if ($sentLastMin >= $maxPerMin) {
                CLI::write(
                    '[' . date('Y-m-d H:i:s') . "] Rate-limit pacing active ({$sentLastMin}/{$maxPerMin} per min) — pausing 10s...",
                    'yellow'
                );
                $this->interruptibleSleep(10);
                if ($isOnce) {
                    break;
                }
                continue;
            }

            $item = $queue->reserveNext();
            if ($item === null) {
                if ($isOnce) {
                    break;
                }
                if (($now - $startedAt) >= $maxTime) {
                    CLI::write('[' . date('Y-m-d H:i:s') . '] Max runtime reached; exiting cleanly for Supervisor recycle.', 'cyan');
                    break;
                }
                $this->interruptibleSleep($sleep);
                continue;
            }

            $res = $queue->deliverReserved($item);
            $processed++;
            $lastSyncAt = 0; // force telemetry update on next tick

            if ($res['ok']) {
                $sentInSession++;
                CLI::write(
                    sprintf(
                        '[%s] [SENT] id=%d job=%s to=%s attempt=%d',
                        date('Y-m-d H:i:s'),
                        $item['id'],
                        $item['job_name'],
                        $item['recipient'],
                        $item['attempts']
                    ),
                    'green'
                );
            } else {
                CLI::write(
                    sprintf(
                        '[%s] [%s] id=%d job=%s to=%s attempt=%d throttled=%s err=%s',
                        date('Y-m-d H:i:s'),
                        strtoupper($res['status']),
                        $item['id'],
                        $item['job_name'],
                        $item['recipient'],
                        $item['attempts'],
                        $res['throttled'] ? 'yes' : 'no',
                        substr(preg_replace('/\s+/', ' ', $res['error']), 0, 180)
                    ),
                    'red'
                );

                // If Outlook reported throttling, cool down worker 60s immediately
                if ($res['throttled']) {
                    CLI::write('[' . date('Y-m-d H:i:s') . '] Outlook throttle detected — cooling down worker 60s...', 'yellow');
                    $queue->syncStatusFile();
                    $this->interruptibleSleep(60);
                    if ($isOnce) {
                        break;
                    }
                    continue;
                }
            }

            if ($processed >= $maxJobs || (time() - $startedAt) >= $maxTime) {
                CLI::write('[' . date('Y-m-d H:i:s') . "] Worker cycle limit reached (processed={$processed}); exiting cleanly.", 'cyan');
                break;
            }

            // Batch cool-down every N emails to keep Outlook SMTP reputation healthy
            if ($batchPauseEvery > 0 && $sentInSession > 0 && ($sentInSession % $batchPauseEvery) === 0) {
                CLI::write(
                    '[' . date('Y-m-d H:i:s') . "] Batch pause ({$sentInSession} sent) — resting {$batchPauseSec}s for Outlook pacing...",
                    'cyan'
                );
                $queue->syncStatusFile();
                $this->interruptibleSleep($batchPauseSec);
            } else {
                usleep($delayMs * 1000);
            }
        }

        $queue->syncStatusFile();
        CLI::write('[' . date('Y-m-d H:i:s') . "] magangSP Email Worker stopped (processed={$processed}).", 'yellow');
        return EXIT_SUCCESS;
    }

    private function interruptibleSleep(int $seconds): void
    {
        for ($i = 0; $i < $seconds && !$this->shouldStop; $i++) {
            sleep(1);
        }
    }

    private function printStats(array $stats): void
    {
        $thead = ['Metric', 'Value'];
        $tbody = [
            ['Queue Enabled', $stats['queue_enabled'] ? 'YES' : 'NO'],
            ['Pending', (string) $stats['pending']],
            ['Processing', (string) $stats['processing']],
            ['Sent (Last 60s)', "{$stats['sent_last_minute']} / {$stats['rate_limit_per_min']} max/min"],
            ['Sent (Last 24h)', (string) $stats['sent_24h']],
            ['Failed (Last 24h)', (string) $stats['failed_24h']],
            ['Failed (Total)', (string) $stats['failed_total']],
            ['Oldest Pending Age', $stats['oldest_pending_age_sec'] . 's'],
            ['Pacing Pattern', "{$stats['delay_ms']}ms/email, pause every {$stats['batch_pause_every']} emails"],
            ['Pending By Job', empty($stats['pending_by_job']) ? '-' : json_encode($stats['pending_by_job'], JSON_UNESCAPED_SLASHES)],
            ['Updated At', $stats['updated_at']],
        ];
        CLI::table($tbody, $thead);
    }
}
