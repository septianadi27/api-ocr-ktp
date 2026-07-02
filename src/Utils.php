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
    public static function logApiUsage(string $key, bool $isSuccess): void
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
                // $timeKey is 'Y-m-d H:00', parse it to timestamp for comparison
                $timeVal = strtotime($timeKey);
                if ($timeVal !== false && $timeVal < $oneYearAgo) {
                    unset($data[$timeKey]);
                }
            }
            
            if (!isset($data[$currentHour])) {
                $data[$currentHour] = [];
            }
            
            if (!isset($data[$currentHour][$key])) {
                $data[$currentHour][$key] = ['success' => 0, 'failed' => 0, 'last_used' => 0];
            }
            
            if ($isSuccess) {
                $data[$currentHour][$key]['success']++;
            } else {
                $data[$currentHour][$key]['failed']++;
            }
            $data[$currentHour][$key]['last_used'] = time();

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data, JSON_PRETTY_PRINT));
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
}
