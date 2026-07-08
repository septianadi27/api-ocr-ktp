<?php

namespace App;

class Utils
{
    public static function cleanCache(string $cacheDir, int $maxAgeDays = 7): void
    {
        $files = glob($cacheDir . '/*.json');
        $now = time();
        foreach ($files as $file) {
            if (is_file($file) && ($now - filemtime($file) >= 60 * 60 * 24 * $maxAgeDays)) {
                unlink($file);
            }
        }
    }

    public static function cleanLogs(string $logDir, int $maxAgeDays = 30): void
    {
        $files = glob($logDir . '/*.log');
        $now = time();
        foreach ($files as $file) {
            // don't delete cooldown_keys.log if it's recently modified, but we can clean it if it's old
            if (is_file($file) && ($now - filemtime($file) >= 60 * 60 * 24 * $maxAgeDays)) {
                unlink($file);
            }
        }
    }

    public static function getActiveGeminiKey(): ?string
    {
        $keys = explode(',', $_ENV['GEMINI_KEYS'] ?? '');
        $keys = array_map(function($k) { return trim($k, " \t\n\r\0\x0B\"'"); }, $keys);
        $keys = array_filter($keys);

        if (empty($keys)) {
            return null;
        }

        $cooldownFile = __DIR__ . '/../logs/cooldown_keys.log';
        $cooldowns = [];

        if (file_exists($cooldownFile)) {
            // lock file to read
            $fp = fopen($cooldownFile, 'r');
            if (flock($fp, LOCK_SH)) {
                $content = stream_get_contents($fp);
                if ($content) {
                    $cooldowns = json_decode($content, true) ?? [];
                }
                flock($fp, LOCK_UN);
            }
            fclose($fp);
        }

        $now = time();
        foreach ($keys as $key) {
            if (isset($cooldowns[$key])) {
                if ($now - $cooldowns[$key] < 60) {
                    continue; // Skip this key, still in cooldown
                }
            }
            return $key;
        }

        // If all keys are in cooldown, just return the first one and hope for the best
        return $keys[0] ?? null;
    }

    public static function markKeyAsRateLimited(string $key): void
    {
        $cooldownFile = __DIR__ . '/../logs/cooldown_keys.log';
        
        $fp = fopen($cooldownFile, 'c+');
        if (flock($fp, LOCK_EX)) {
            $content = stream_get_contents($fp);
            $cooldowns = $content ? (json_decode($content, true) ?? []) : [];
            $cooldowns[$key] = time();
            
            // Cleanup old cooldowns (> 1 hour)
            $now = time();
            foreach ($cooldowns as $k => $time) {
                if ($now - $time > 3600) {
                    unset($cooldowns[$k]);
                }
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($cooldowns));
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
    public static function isImageBlurry(string $base64, int $threshold = 100): bool
    {
        $imgData = base64_decode($base64);
        if (!$imgData) return false;

        $im = @imagecreatefromstring($imgData);
        if (!$im) return false;

        $width = imagesx($im);
        $height = imagesy($im);

        // Scale down to max 300px width for fast processing
        if ($width > 300) {
            $im = imagescale($im, 300);
            if (!$im) return false;
            $width = imagesx($im);
            $height = imagesy($im);
        }

        imagefilter($im, IMG_FILTER_GRAYSCALE);

        // Laplacian Matrix for Edge Detection
        $matrix = [
            [0,  1, 0],
            [1, -4, 1],
            [0,  1, 0]
        ];
        imageconvolution($im, $matrix, 1, 0);

        // Calculate Variance
        $sum = 0;
        $sumSq = 0;
        $pixels = $width * $height;

        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                $rgb = imagecolorat($im, $x, $y);
                $r = ($rgb >> 16) & 0xFF; // Grayscale, so R=G=B
                $sum += $r;
                $sumSq += ($r * $r);
            }
        }

        imagedestroy($im);

        if ($pixels == 0) return false;

        $mean = $sum / $pixels;
        $variance = ($sumSq / $pixels) - ($mean * $mean);

        return $variance < $threshold;
    }

    public static function getStats(string $cacheDir, string $logDir): array
    {
        $totalSuccess = 0;
        if (is_dir($cacheDir)) {
            $files = glob($cacheDir . '/*.json');
            $totalSuccess = count($files);
        }

        $rateLimitedIps = 0;
        $rateLimitFile = $logDir . '/ratelimit.json';
        if (file_exists($rateLimitFile)) {
            $data = json_decode(file_get_contents($rateLimitFile), true) ?: [];
            $rateLimitedIps = count($data);
        }

        return [
            'total_success_ocr' => $totalSuccess,
            'active_ratelimits' => $rateLimitedIps,
            'cache_size_mb' => round(self::getDirSize($cacheDir) / 1048576, 2)
        ];
    }

    private static function getDirSize(string $dir): int
    {
        $size = 0;
        foreach (glob(rtrim($dir, '/') . '/*', GLOB_NOSORT) as $each) {
            $size += is_file($each) ? filesize($each) : self::getDirSize($each);
        }
        return $size;
    }

    public static function getEnv(string $envFile): array
    {
        if (!file_exists($envFile)) return [];
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $config = [];
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) continue;
            list($key, $val) = explode('=', $line, 2) + [NULL, NULL];
            if ($key !== null) {
                $config[trim($key)] = trim(trim($val), '"\'');
            }
        }
        return $config;
    }

    public static function updateEnv(string $envFile, string $key, string $value): bool
    {
        if (!file_exists($envFile)) return false;
        $content = file_get_contents($envFile);
        
        $escapedValue = '"' . str_replace('"', '\"', $value) . '"';
        
        if (preg_match("/^{$key}=/m", $content)) {
            $content = preg_replace("/^{$key}=.*/m", "{$key}={$escapedValue}", $content);
        } else {
            $content .= "\n{$key}={$escapedValue}\n";
        }
        return file_put_contents($envFile, $content) !== false;
    }

    public static function listFiles(string $dir): array
    {
        $result = [];
        if (!is_dir($dir)) return $result;
        
        $files = scandir($dir);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            $path = $dir . '/' . $file;
            if (is_file($path)) {
                $result[] = [
                    'name' => $file,
                    'size' => filesize($path),
                    'mtime' => filemtime($path)
                ];
            }
        }
        return $result;
    }
    public static function logApiUsage(string $key, bool $isSuccess, string $jenisDokumen = '', string $clientName = ''): void
    {
        $logFile = __DIR__ . '/../logs/api_usage.json';
        $currentHour = date('Y-m-d H:00');
        
        $fp = fopen($logFile, 'c+');
        if (flock($fp, LOCK_EX)) {
            $content = stream_get_contents($fp);
            $data = $content ? (json_decode($content, true) ?? []) : [];
            
            // Auto delete data older than 1 year (to save inodes and space)
            $oneYearAgo = strtotime('-1 year');
            foreach (array_keys($data) as $timeKey) {
                $timeVal = strtotime($timeKey);
                if ($timeVal !== false && $timeVal < $oneYearAgo) {
                    unset($data[$timeKey]);
                }
            }
            
            if (!isset($data[$currentHour])) {
                $data[$currentHour] = [];
            }
            
            if (!isset($data[$currentHour][$key])) {
                $data[$currentHour][$key] = ['success' => 0, 'failed' => 0, 'last_used' => 0, 'by_doctype' => [], 'by_client' => []];
            }
            
            if ($isSuccess) {
                $data[$currentHour][$key]['success']++;
            } else {
                $data[$currentHour][$key]['failed']++;
            }
            $data[$currentHour][$key]['last_used'] = time();

            // Track per document type
            if (!empty($jenisDokumen)) {
                if (!isset($data[$currentHour][$key]['by_doctype'])) {
                    $data[$currentHour][$key]['by_doctype'] = [];
                }
                $data[$currentHour][$key]['by_doctype'][$jenisDokumen] = ($data[$currentHour][$key]['by_doctype'][$jenisDokumen] ?? 0) + 1;
            }

            // Track per client
            $cName = !empty($clientName) ? $clientName : 'master';
            if (!isset($data[$currentHour][$key]['by_client'])) {
                $data[$currentHour][$key]['by_client'] = [];
            }
            $data[$currentHour][$key]['by_client'][$cName] = ($data[$currentHour][$key]['by_client'][$cName] ?? 0) + 1;

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data, JSON_PRETTY_PRINT));
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
    public static function logAiHistory(string $clientName, string $jenisDokumen, string $prompt, string $response, bool $isSuccess): void
    {
        $logFile = __DIR__ . '/../logs/ai_history.jsonl';
        
        $entry = json_encode([
            'timestamp' => time(),
            'client_name' => $clientName ?: 'master',
            'jenis_dokumen' => $jenisDokumen,
            'is_success' => $isSuccess,
            'prompt' => $prompt,
            'response' => $response
        ]);
        
        // Append to file safely
        $fp = fopen($logFile, 'a');
        if (flock($fp, LOCK_EX)) {
            fwrite($fp, $entry . "\n");
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    public static function getClientUsedQuota(string $clientName): int
    {
        $logFile = __DIR__ . '/../logs/api_usage.json';
        if (!file_exists($logFile)) return 0;
        
        $data = json_decode(file_get_contents($logFile), true);
        if (!$data) return 0;

        $currentMonth = date('Y-m');
        $usedQuota = 0;

        foreach ($data as $timeKey => $keys) {
            if (strpos($timeKey, $currentMonth) === 0) {
                foreach ($keys as $keyData) {
                    if (isset($keyData['by_client'][$clientName])) {
                        $usedQuota += $keyData['by_client'][$clientName];
                    }
                }
            }
        }

        return $usedQuota;
    }

    // ============================================================
    // AUDIT TRAIL
    // ============================================================

    public static function logAudit(string $action, string $detail, string $ip = ''): void
    {
        $logFile = __DIR__ . '/../logs/audit_trail.json';
        
        $fp = fopen($logFile, 'c+');
        if (flock($fp, LOCK_EX)) {
            $content = stream_get_contents($fp);
            $data = $content ? (json_decode($content, true) ?? []) : [];
            
            // Keep max 500 entries to prevent file bloat
            if (count($data) >= 500) {
                $data = array_slice($data, -499);
            }

            $data[] = [
                'timestamp' => time(),
                'action' => $action,
                'detail' => $detail,
                'ip' => $ip
            ];

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data, JSON_PRETTY_PRINT));
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    public static function getAuditLog(): array
    {
        $logFile = __DIR__ . '/../logs/audit_trail.json';
        if (!file_exists($logFile)) return [];
        $content = file_get_contents($logFile);
        return $content ? (json_decode($content, true) ?? []) : [];
    }

    public static function clearAuditLog(): void
    {
        $logFile = __DIR__ . '/../logs/audit_trail.json';
        file_put_contents($logFile, '[]');
    }

    // ============================================================
    // CLIENT MANAGEMENT
    // ============================================================

    private static function getClientsFile(): string
    {
        return __DIR__ . '/../logs/clients.json';
    }

    public static function getClients(): array
    {
        $file = self::getClientsFile();
        if (!file_exists($file)) return [];
        $content = file_get_contents($file);
        return $content ? (json_decode($content, true) ?? []) : [];
    }

    public static function saveClients(array $clients): bool
    {
        $file = self::getClientsFile();
        return file_put_contents($file, json_encode($clients, JSON_PRETTY_PRINT)) !== false;
    }

    public static function generateClientToken(): string
    {
        return 'cli_' . bin2hex(random_bytes(20));
    }

    public static function resolveClientToken(string $token): ?array
    {
        $clients = self::getClients();
        if (isset($clients[$token]) && ($clients[$token]['is_active'] ?? false)) {
            return $clients[$token];
        }
        return null;
    }

    // ============================================================
    // PROMPT MANAGEMENT
    // ============================================================

    private static function getPromptsFile(): string
    {
        return __DIR__ . '/../logs/custom_prompts.json';
    }

    public static function getCustomPrompts(): array
    {
        $file = self::getPromptsFile();
        if (!file_exists($file)) return [];
        $content = file_get_contents($file);
        return $content ? (json_decode($content, true) ?? []) : [];
    }

    public static function saveCustomPrompt(string $type, string $prompt): bool
    {
        $prompts = self::getCustomPrompts();
        $prompts[strtoupper($type)] = $prompt;
        $file = self::getPromptsFile();
        return file_put_contents($file, json_encode($prompts, JSON_PRETTY_PRINT)) !== false;
    }

    public static function deleteCustomPrompt(string $type): bool
    {
        $prompts = self::getCustomPrompts();
        $type = strtoupper($type);
        if (isset($prompts[$type])) {
            unset($prompts[$type]);
            $file = self::getPromptsFile();
            return file_put_contents($file, json_encode($prompts, JSON_PRETTY_PRINT)) !== false;
        }
        return true;
    }

    // ============================================================
    // ANALYTICS EXPORT
    // ============================================================

    public static function exportAnalyticsCSV(string $from, string $to): string
    {
        $logFile = __DIR__ . '/../logs/api_usage.json';
        if (!file_exists($logFile)) return "Tanggal,Jam,Key,Sukses,Gagal,Jenis_Dokumen,Client\n";
        
        $data = json_decode(file_get_contents($logFile), true) ?? [];
        $fromTs = strtotime($from . ' 00:00');
        $toTs = strtotime($to . ' 23:59');

        $csv = "Tanggal,Jam,Key_Prefix,Sukses,Gagal,Jenis_Dokumen,Client\n";

        foreach ($data as $timeKey => $keys) {
            $ts = strtotime($timeKey);
            if ($ts === false || $ts < $fromTs || $ts > $toTs) continue;

            foreach ($keys as $key => $stats) {
                $keyPrefix = substr($key, 0, 15) . '...';
                $docTypes = '';
                if (isset($stats['by_doctype']) && is_array($stats['by_doctype'])) {
                    $parts = [];
                    foreach ($stats['by_doctype'] as $dt => $c) { $parts[] = "$dt:$c"; }
                    $docTypes = implode('; ', $parts);
                }
                $clients = '';
                if (isset($stats['by_client']) && is_array($stats['by_client'])) {
                    $parts = [];
                    foreach ($stats['by_client'] as $cn => $c) { $parts[] = "$cn:$c"; }
                    $clients = implode('; ', $parts);
                }

                $csv .= "\"$timeKey\",\"" . date('H:i', $ts) . "\",\"$keyPrefix\"," 
                    . ($stats['success'] ?? 0) . "," . ($stats['failed'] ?? 0) 
                    . ",\"$docTypes\",\"$clients\"\n";
            }
        }

        return $csv;
    }
}
