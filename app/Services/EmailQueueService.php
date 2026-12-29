<?php

namespace App\Services;

use Config\Database;
use Config\Services;

/**
 * Persistent MySQL Email Queue with Outlook/Microsoft 365 SMTP rate-limit pacing.
 *
 * Outlook SMTP limits (smtp-mail.outlook.com:587):
 *   - 30 messages/minute hard cap (default configured conservatively at 18/min)
 *   - Max 3 concurrent connections (enforced to 1 via single Supervisor worker)
 *   - Transient throttle codes (432 4.3.2 / 451 4.7.x / 421) handled with exponential backoff
 */
class EmailQueueService
{
    protected $db;
    protected string $table = 'email_queue';

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public function isQueueEnabled(): bool
    {
        $raw = env('email.queue.enabled', true);
        if (is_bool($raw)) {
            return $raw;
        }
        return !in_array(strtolower((string) $raw), ['false', '0', 'no', 'off'], true);
    }

    public function maxPerMinute(): int
    {
        $val = (int) env('email.queue.maxPerMinute', 18);
        return max(1, min(28, $val));
    }

    public function delayMs(): int
    {
        $val = (int) env('email.queue.delayMs', 3300);
        return max(500, min(60000, $val));
    }

    public function batchPauseEvery(): int
    {
        $val = (int) env('email.queue.batchPauseEvery', 25);
        return max(0, min(200, $val));
    }

    public function batchPauseSeconds(): int
    {
        $val = (int) env('email.queue.batchPauseSeconds', 15);
        return max(0, min(120, $val));
    }

    public function maxAttempts(): int
    {
        $val = (int) env('email.queue.maxAttempts', 5);
        return max(1, min(10, $val));
    }

    /**
     * Enqueue an email for paced background delivery.
     * Returns 'queued', 'duplicate', or 'invalid'.
     */
    public function enqueue(
        string $jobName,
        ?string $to,
        string $subject,
        string $htmlBody,
        ?string $bcc = null,
        ?string $dedupKey = null
    ): string {
        $to = trim((string) $to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return 'invalid';
        }

        if ($bcc !== null) {
            $bcc = trim($bcc);
            if ($bcc === '' || !filter_var($bcc, FILTER_VALIDATE_EMAIL)) {
                $bcc = null;
            }
        }

        if ($dedupKey !== null && $dedupKey !== '') {
            $dedupKey = substr($dedupKey, 0, 160);
            $exists = $this->db->table($this->table)
                ->select('id')
                ->where('dedup_key', $dedupKey)
                ->whereIn('status', ['pending', 'processing', 'sent'])
                ->limit(1)
                ->get()
                ->getRow();

            if ($exists) {
                return 'duplicate';
            }
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table($this->table)->insert([
            'job_name'     => substr($jobName, 0, 64),
            'dedup_key'    => $dedupKey,
            'recipient'    => substr($to, 0, 255),
            'bcc'          => $bcc ? substr($bcc, 0, 255) : null,
            'subject'      => substr($subject, 0, 255),
            'body'         => $htmlBody,
            'status'       => 'pending',
            'attempts'     => 0,
            'max_attempts' => $this->maxAttempts(),
            'available_at' => $now,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return 'queued';
    }

    /**
     * Recover rows stuck in 'processing' for > 5 minutes (e.g., if worker was SIGKILLed).
     */
    public function recoverStaleProcessing(int $staleSeconds = 300): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - $staleSeconds);
        $now    = date('Y-m-d H:i:s');

        $this->db->table($this->table)
            ->where('status', 'processing')
            ->where('reserved_at <', $cutoff)
            ->update([
                'status'       => 'pending',
                'reserved_at'  => null,
                'available_at' => $now,
                'updated_at'   => $now,
            ]);

        return $this->db->affectedRows();
    }

    /**
     * Count emails sent in the last 60 seconds (sliding window for Outlook rate-limit guard).
     */
    public function countSentLastMinute(): int
    {
        $since = date('Y-m-d H:i:s', time() - 60);
        return (int) $this->db->table($this->table)
            ->where('status', 'sent')
            ->where('sent_at >=', $since)
            ->countAllResults();
    }

    /**
     * Atomically reserve the next ready pending email.
     */
    public function reserveNext(): ?array
    {
        $now = date('Y-m-d H:i:s');
        $row = $this->db->table($this->table)
            ->where('status', 'pending')
            ->where('available_at <=', $now)
            ->orderBy('available_at', 'ASC')
            ->orderBy('id', 'ASC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if (!$row) {
            return null;
        }

        $this->db->table($this->table)
            ->where('id', $row['id'])
            ->where('status', 'pending')
            ->update([
                'status'      => 'processing',
                'reserved_at' => $now,
                'attempts'    => ((int) $row['attempts']) + 1,
                'updated_at'  => $now,
            ]);

        if ($this->db->affectedRows() === 0) {
            return null;
        }

        $row['attempts'] = ((int) $row['attempts']) + 1;
        return $row;
    }

    /**
     * Send a reserved email item via CI4 Email service and update its queue state.
     * Returns ['ok' => bool, 'throttled' => bool, 'error' => string, 'status' => string].
     */
    public function deliverReserved(array $item): array
    {
        $email = Services::email(null, false);
        $email->clear(true);
        $email->setTo($item['recipient']);
        if (!empty($item['bcc'])) {
            $email->setBCC($item['bcc']);
        }
        $email->setSubject($item['subject']);
        $email->setMailType('html');
        $email->setMessage($item['body']);

        $now = date('Y-m-d H:i:s');
        try {
            $sent = $email->send(false);
        } catch (\Throwable $e) {
            $sent  = false;
            $debug = $e->getMessage();
        }

        if ($sent) {
            $this->db->table($this->table)
                ->where('id', $item['id'])
                ->update([
                    'status'      => 'sent',
                    'sent_at'     => $now,
                    'reserved_at' => null,
                    'last_error'  => null,
                    'updated_at'  => $now,
                ]);

            return ['ok' => true, 'throttled' => false, 'error' => '', 'status' => 'sent'];
        }

        $debug = $debug ?? trim(strip_tags((string) $email->printDebugger(['headers'])));
        if ($debug === '') {
            $debug = 'SMTP send() returned false without debugger output';
        }
        $debug = substr($debug, 0, 1500);

        $isThrottled = (bool) preg_match(
            '/\b(432|451|421|4\.3\.2|4\.7\.\d+|throttl|rate\s*limit|too\s*many|concurrent|try\s*again\s*later|temporarily\s*deferred)\b/i',
            $debug
        );

        $attempts    = (int) $item['attempts'];
        $maxAttempts = (int) ($item['max_attempts'] ?: $this->maxAttempts());

        if ($attempts < $maxAttempts) {
            // Exponential backoff: longer delays if Outlook reported rate-limiting
            $backoffSchedule = $isThrottled
                ? [120, 300, 900, 1800, 3600]
                : [60, 180, 600, 1800, 3600];
            $delaySec    = $backoffSchedule[min($attempts - 1, count($backoffSchedule) - 1)];
            $availableAt = date('Y-m-d H:i:s', time() + $delaySec);

            $this->db->table($this->table)
                ->where('id', $item['id'])
                ->update([
                    'status'       => 'pending',
                    'reserved_at'  => null,
                    'available_at' => $availableAt,
                    'last_error'   => $debug,
                    'updated_at'   => $now,
                ]);

            return ['ok' => false, 'throttled' => $isThrottled, 'error' => $debug, 'status' => 'retry_scheduled'];
        }

        $this->db->table($this->table)
            ->where('id', $item['id'])
            ->update([
                'status'      => 'failed',
                'reserved_at' => null,
                'last_error'  => $debug,
                'updated_at'  => $now,
            ]);

        log_message('error', "EMAIL QUEUE FAILED permanently [id={$item['id']} job={$item['job_name']} to={$item['recipient']}]: {$debug}");
        return ['ok' => false, 'throttled' => $isThrottled, 'error' => $debug, 'status' => 'failed'];
    }

    /**
     * Re-queue permanently failed items for manual retry.
     */
    public function retryFailed(?string $jobName = null): int
    {
        $now     = date('Y-m-d H:i:s');
        $builder = $this->db->table($this->table)->where('status', 'failed');
        if ($jobName !== null && $jobName !== '') {
            $builder->where('job_name', $jobName);
        }

        $builder->update([
            'status'       => 'pending',
            'attempts'     => 0,
            'reserved_at'  => null,
            'available_at' => $now,
            'updated_at'   => $now,
        ]);

        return $this->db->affectedRows();
    }

    /**
     * Prune old sent/failed records to keep table compact.
     */
    public function pruneOld(int $sentDays = 14, int $failedDays = 30): int
    {
        $deleted = 0;
        $sentCut = date('Y-m-d H:i:s', time() - ($sentDays * 86400));
        $this->db->table($this->table)
            ->where('status', 'sent')
            ->where('sent_at <', $sentCut)
            ->delete();
        $deleted += $this->db->affectedRows();

        $failCut = date('Y-m-d H:i:s', time() - ($failedDays * 86400));
        $this->db->table($this->table)
            ->where('status', 'failed')
            ->where('updated_at <', $failCut)
            ->delete();
        $deleted += $this->db->affectedRows();

        return $deleted;
    }

    /**
     * Aggregate queue metrics for CLI status and SecMon monitoring.
     */
    public function getStats(): array
    {
        $since24h = date('Y-m-d H:i:s', time() - 86400);

        $pending = (int) $this->db->table($this->table)->where('status', 'pending')->countAllResults();
        $processing = (int) $this->db->table($this->table)->where('status', 'processing')->countAllResults();
        $sent24h = (int) $this->db->table($this->table)
            ->where('status', 'sent')
            ->where('sent_at >=', $since24h)
            ->countAllResults();
        $failed24h = (int) $this->db->table($this->table)
            ->where('status', 'failed')
            ->where('updated_at >=', $since24h)
            ->countAllResults();
        $failedTotal = (int) $this->db->table($this->table)->where('status', 'failed')->countAllResults();

        $oldestRow = $this->db->table($this->table)
            ->selectMin('created_at', 'oldest_created')
            ->where('status', 'pending')
            ->get()
            ->getRow();

        $oldestPendingAgeSec = 0;
        if ($oldestRow && !empty($oldestRow->oldest_created)) {
            $ts = strtotime($oldestRow->oldest_created);
            if ($ts !== false) {
                $oldestPendingAgeSec = max(0, time() - $ts);
            }
        }

        $byJobRows = $this->db->table($this->table)
            ->select('job_name, COUNT(*) AS cnt')
            ->where('status', 'pending')
            ->groupBy('job_name')
            ->get()
            ->getResultArray();

        $pendingByJob = [];
        foreach ($byJobRows as $r) {
            $pendingByJob[$r['job_name']] = (int) $r['cnt'];
        }

        return [
            'updated_at'             => date('c'),
            'queue_enabled'          => $this->isQueueEnabled(),
            'pending'                => $pending,
            'processing'             => $processing,
            'sent_last_minute'       => $this->countSentLastMinute(),
            'sent_24h'               => $sent24h,
            'failed_24h'             => $failed24h,
            'failed_total'           => $failedTotal,
            'oldest_pending_age_sec' => $oldestPendingAgeSec,
            'pending_by_job'         => $pendingByJob,
            'rate_limit_per_min'     => $this->maxPerMinute(),
            'delay_ms'               => $this->delayMs(),
            'batch_pause_every'      => $this->batchPauseEvery(),
        ];
    }

    /**
     * Atomically update the `_queue` section inside writable/logs/cron-status.json
     * so SecMon and `spark cron:run --status` always see fresh email queue telemetry.
     */
    public function syncStatusFile(): array
    {
        $stats = $this->getStats();
        $path  = WRITEPATH . 'logs/cron-status.json';
        $lock  = WRITEPATH . 'cache/cron-status-json.lock';

        $fh = @fopen($lock, 'c');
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

            $data['_queue'] = $stats;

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

        return $stats;
    }
}
