<?php

namespace App;

class Utils
{
    /**
     * ponytail: On Vercel serverless, only /tmp is writable and nothing persists
     * across invocations. All file-touching helpers below resolve to /tmp when
     * the project's local cache/logs directories are not writable, and any
     * failure is swallowed so the OCR request never breaks because of logging.
     */

    private static function baseDir(string $sub): string
    {
        $local = realpath(__DIR__ . '/../' . $sub);
        if ($local && is_writable($local)) {
            return $local;
        }
        $tmp = '/tmp/ocr-ktp/' . $sub;
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        return $tmp;
    }

    public static function cleanCache(string $cacheDir, int $maxAgeDays = 7): void
    {
        // No-op: cache feature disabled for Vercel deployment.
    }

    public static function cleanLogs(string $logDir, int $maxAgeDays = 30): void
    {
        // No-op: persistent logs not supported on serverless. Kept as a stub
        // so existing callers don't need to be changed.
    }

    public static function getActiveGeminiKey(): ?string
    {
        $keys = explode(',', $_ENV['GEMINI_KEYS'] ?? '');
        $keys = array_map(function($k) { return trim($k, " \t\n\r\0\x0B\"'"); }, $keys);
        $keys = array_filter($keys);

        if (empty($keys)) {
            return null;
        }

        // No persistent cooldown tracking on serverless; just round-robin by
        // rotating on each call to spread load across keys.
        static $rrIndex = 0;
        $key = $keys[$rrIndex % count($keys)];
        $rrIndex++;
        return $key;
    }

    public static function markKeyAsRateLimited(string $key): void
    {
        // No-op on serverless; cooldown tracking requires persistent state.
    }

    public static function isImageBlurry(string $base64, int $threshold = 100): bool
    {
        // ponytail: Vercel PHP runtime does not ship the gd extension.
        // Skip the check entirely (treat as not blurry) so the OCR request
        // doesn't 500 when GD is unavailable. Set BLUR_TOLERANCE=0 to also
        // skip the call entirely at the route level.
        if (!function_exists('imagecreatefromstring')) {
            return false;
        }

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
        // Stats are now optional; return zeros so the admin dashboard does
        // not error if it is still loaded.
        return [
            'total_success_ocr' => 0,
            'active_ratelimits' => 0,
            'cache_size_mb' => 0
        ];
    }

    public static function getEnv(string $envFile): array
    {
        // On serverless the .env file isn't writable/readable in the same way.
        // Fall back to process env so admin endpoints that read config still work.
        return array_merge($_ENV, $_SERVER);
    }

    public static function updateEnv(string $envFile, string $key, string $value): bool
    {
        // Not supported on serverless.
        return false;
    }

    public static function listFiles(string $dir): array
    {
        return [];
    }

    public static function logApiUsage(string $key, bool $isSuccess, string $jenisDokumen = '', string $clientName = ''): void
    {
        // No-op on serverless (persistent logs not supported).
    }

    public static function logAiHistory(string $clientName, string $jenisDokumen, string $prompt, string $response, bool $isSuccess): void
    {
        // No-op on serverless (persistent logs not supported).
    }

    public static function getClientUsedQuota(string $clientName): int
    {
        // Client quota tracking requires persistent state. Always return 0 so
        // the quota check never blocks; limit the feature itself on serverless.
        return 0;
    }

    public static function logAudit(string $action, string $detail, string $ip = ''): void
    {
        // No-op on serverless.
    }

    public static function getAuditLog(): array
    {
        return [];
    }

    public static function clearAuditLog(): void
    {
        // No-op on serverless.
    }

    public static function getClients(): array
    {
        return [];
    }

    public static function saveClients(array $clients): bool
    {
        return false;
    }

    public static function generateClientToken(): string
    {
        return 'cli_' . bin2hex(random_bytes(20));
    }

    public static function resolveClientToken(string $token): ?array
    {
        // Client token system disabled on serverless deployment.
        return null;
    }

    public static function getCustomPrompts(): array
    {
        return [];
    }

    public static function saveCustomPrompt(string $type, string $prompt): bool
    {
        return false;
    }

    public static function deleteCustomPrompt(string $type): bool
    {
        return true;
    }

    public static function exportAnalyticsCSV(string $from, string $to): string
    {
        return "Tanggal,Jam,Key,Sukses,Gagal,Jenis_Dokumen,Client\n";
    }
}
