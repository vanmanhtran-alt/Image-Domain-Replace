<?php

namespace Sudo\ImageDomainReplace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Sudo\ImageDomainReplace\Support\ImageDomainState;

/**
 * sudo.vn bật/tắt domain ảnh dự phòng cho website.
 *
 * POST /marketplace-api/image-domain   header token: <MARKETPLACE_TOKEN>
 *   {"mode": "backup", "backup_domain": "https://img-backup.sudospaces.com"}
 *   {"mode": "primary"}
 * GET  /marketplace-api/image-domain   header token: <MARKETPLACE_TOKEN>
 */
class ImageDomainController extends Controller
{
    const PUBLIC_DEFAULT_TOKEN_SHA1 = '8b97df2eba8874ab75f145311dd1a8936ba34883';

    public function show(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        $state = ImageDomainState::get();
        return response()->json([
            'success' => true,
            'version' => config('image-domain-replace.asset_version'),
            'mode' => $state['mode'],
            'backup_domain' => $state['backup_domain'],
            'updated_at' => $state['updated_at'] ?? null,
            's3_available' => ImageDomainState::s3Available(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) {
            Log::warning('[ImageDomain API] Invalid token', ['ip' => $request->ip()]);
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $mode = (string) $request->input('mode', '');
        if (!in_array($mode, [ImageDomainState::MODE_PRIMARY, ImageDomainState::MODE_BACKUP], true)) {
            return response()->json(['success' => false, 'message' => 'mode phải là primary hoặc backup'], 422);
        }

        $backup = $request->input('backup_domain');
        if ($mode === ImageDomainState::MODE_BACKUP) {
            if (empty($backup)) {
                $backup = ImageDomainState::get()['backup_domain'] ?: config('image-domain-replace.backup_domain');
            }
            if (!ImageDomainState::isAllowedBackupDomain($backup)) {
                return response()->json(['success' => false, 'message' => 'backup_domain không hợp lệ hoặc không nằm trong danh sách cho phép'], 422);
            }
        } elseif ($backup !== null && $backup !== '' && !ImageDomainState::isAllowedBackupDomain($backup)) {
            return response()->json(['success' => false, 'message' => 'backup_domain không hợp lệ'], 422);
        }

        try {
            $state = ImageDomainState::set($mode, $backup ?: null, (string) $request->input('by', 'sudo.vn'));
        } catch (\Throwable $e) {
            Log::error('[ImageDomain API] Không ghi được trạng thái: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Không ghi được trạng thái'], 500);
        }

        $this->clearPageCache();
        Log::info('[ImageDomain API] Đổi domain ảnh', ['mode' => $mode, 'backup_domain' => $state['backup_domain']]);

        return response()->json([
            'success' => true,
            'mode' => $state['mode'],
            'backup_domain' => $state['backup_domain'],
        ]);
    }

    protected function validToken(Request $request): bool
    {
        $token = (string) $request->header('token', '');
        $expected = (string) config('image-domain-replace.license.marketplace.token');
        // Token mặc định nằm công khai trong config/license.php của gói: không chấp nhận
        // cho việc đổi domain ảnh. Site phải đặt MARKETPLACE_TOKEN riêng trong .env.
        if (sha1($expected) === self::PUBLIC_DEFAULT_TOKEN_SHA1) {
            return false;
        }
        return $token !== '' && $expected !== '' && hash_equals($expected, $token);
    }

    /** Xoá cache trang HTML (nếu có) để link ảnh mới có hiệu lực ngay. */
    protected function clearPageCache()
    {
        try {
            if (class_exists(\Spatie\ResponseCache\Facades\ResponseCache::class)) {
                \Spatie\ResponseCache\Facades\ResponseCache::clear();
            }
        } catch (\Throwable $e) {
            Log::warning('[ImageDomain API] Không xoá được responsecache: ' . $e->getMessage());
        }
    }
}
