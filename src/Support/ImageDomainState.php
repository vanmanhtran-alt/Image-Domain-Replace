<?php

namespace Sudo\ImageDomainReplace\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Trạng thái domain ảnh (primary/backup) + cầu dao S3.
 *
 * - Chế độ domain ảnh lưu ở file JSON trong storage/app để không mất khi
 *   cache:clear (update-license gọi cache:clear) và không phải sửa .env.
 * - Cầu dao S3 lưu ở Cache: lỗi liên tiếp quá ngưỡng thì ngắt một thời gian,
 *   trong lúc ngắt mọi chỗ gọi S3 trong request đều bỏ qua ngay.
 */
class ImageDomainState
{
    const MODE_PRIMARY = 'primary';
    const MODE_BACKUP = 'backup';

    const KEY_DOWN = 'idr:s3_down';
    const KEY_FAILS = 'idr:s3_fails';

    /** @var array|null memo trong 1 request / 1 worker Octane */
    protected static $memo = null;
    protected static $memoAt = 0;

    public static function file()
    {
        return storage_path('app/image-domain-replace.json');
    }

    public static function get()
    {
        $ttl = (int) config('image-domain-replace.state_memo_seconds', 15);
        if (static::$memo !== null && (time() - static::$memoAt) < $ttl) {
            return static::$memo;
        }

        $state = ['mode' => static::MODE_PRIMARY, 'backup_domain' => null];
        $file = static::file();
        if (is_file($file)) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (is_array($data)) {
                $state = array_merge($state, $data);
            }
        }

        static::$memo = $state;
        static::$memoAt = time();
        return $state;
    }

    public static function set($mode, $backupDomain = null, $by = null)
    {
        $state = static::get();
        $state['mode'] = $mode;
        if ($backupDomain !== null) {
            $state['backup_domain'] = rtrim($backupDomain, '/');
        }
        $state['updated_at'] = date('c');
        $state['updated_by'] = $by;

        $file = static::file();
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        rename($tmp, $file);

        static::$memo = $state;
        static::$memoAt = time();
        return $state;
    }

    /** Domain ảnh dự phòng đang bật, null nếu đang dùng domain chính. */
    public static function activeBackupDomain()
    {
        $state = static::get();
        if ($state['mode'] === static::MODE_BACKUP && !empty($state['backup_domain'])) {
            return $state['backup_domain'];
        }
        return null;
    }

    /** Host được phép dùng làm domain dự phòng. */
    public static function isAllowedBackupDomain($url)
    {
        if (!is_string($url) || stripos($url, 'https://') !== 0) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        $allowed = config('image-domain-replace.allowed_backup_hosts', []);
        if (is_string($allowed)) {
            $allowed = array_filter(array_map('trim', explode(',', $allowed)));
        }
        foreach ($allowed as $pattern) {
            $pattern = strtolower($pattern);
            if ($host === $pattern) {
                return true;
            }
            if (strpos($pattern, '*.') === 0) {
                $suffix = substr($pattern, 1); // ".sudospaces.com"
                if (substr($host, -strlen($suffix)) === $suffix) {
                    return true;
                }
            }
        }
        return false;
    }

    // ---------------------------------------------------------------
    // Cầu dao S3
    // ---------------------------------------------------------------

    public static function s3Available()
    {
        if (static::activeBackupDomain() !== null) {
            return false; // đã chuyển dự phòng thì không chạm S3 nữa
        }
        try {
            return !Cache::has(static::KEY_DOWN);
        } catch (\Exception $e) {
            return true;
        } catch (\Throwable $e) {
            return true;
        }
    }

    public static function reportS3Failure($context = '')
    {
        try {
            $window = (int) config('image-domain-replace.breaker.window', 60);
            $threshold = (int) config('image-domain-replace.breaker.threshold', 3);
            $cooldown = (int) config('image-domain-replace.breaker.cooldown', 300);

            Cache::add(static::KEY_FAILS, 0, $window);
            $fails = (int) Cache::increment(static::KEY_FAILS);
            if ($fails >= $threshold && !Cache::has(static::KEY_DOWN)) {
                Cache::put(static::KEY_DOWN, date('c'), $cooldown);
                Log::warning('[ImageDomainReplace] S3 lỗi liên tiếp, ngắt gọi S3 ' . $cooldown . 's', ['context' => $context]);
            }
        } catch (\Exception $e) {
            // Cache lỗi thì bỏ qua, không làm hỏng request
        } catch (\Throwable $e) {
        }
    }

    public static function reportS3Success()
    {
        try {
            Cache::forget(static::KEY_FAILS);
        } catch (\Exception $e) {
        } catch (\Throwable $e) {
        }
    }

    /**
     * Chạy một thao tác S3 qua cầu dao. Đang ngắt hoặc lỗi thì trả $default.
     */
    public static function guard(callable $fn, $default = null, $context = '')
    {
        if (!static::s3Available()) {
            return $default;
        }
        try {
            $result = $fn();
            static::reportS3Success();
            return $result;
        } catch (\Exception $e) {
            static::reportS3Failure($context . ': ' . $e->getMessage());
            return $default;
        } catch (\Throwable $e) {
            static::reportS3Failure($context . ': ' . $e->getMessage());
            return $default;
        }
    }
}
