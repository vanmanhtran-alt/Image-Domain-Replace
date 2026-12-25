<?php

namespace Sudo\ImageDomainReplace\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Sudo\ImageDomainReplace\Support\ImageDomainState;
class ImageController extends Controller
{
    protected $oldDomains;
    protected $regexPatterns;

    protected $newDomain;

    protected $imageSize = [
        30,40,50,60,70,80,90,
        100,110,120,130,140,150,160,170,180,190,
        200,210,215,220,230,240,250,260,270,280,290,
        300,310,320,330,340,350,360,370,380,390,
        400,410,420,430,440,450,460,470,480,490,
        500,510,520,530,540,550,560,570,580,590,
        600,620,640,650,660,680,
        700,720,740,750,760,780,
        800,810,820,840,850,860,880,
        900,960,1000,1020,1050,1080,1100,1150,1200,1250,1300,1350,1400
    ];

    public function __construct()
    {
        // Get old domains from config/env
        $domainsString = config('image-domain-replace.old_domains', env('IMAGE_OLD_DOMAINS', ''));
        $this->oldDomains = array_filter(array_map('trim', explode(',', $domainsString)));
        
        // Get regex patterns from config/env (just the prefixes like: resize, cdn, storage, karofi)
        $patternsString = config('image-domain-replace.regex_patterns', env('IMAGE_REGEX_PATTERNS', ''));
        $this->regexPatterns = array_filter(array_map('trim', explode(',', $patternsString)));
    }

    /**
     * Get fallback image URL - compatible with existing script.js
     * This method processes the image and returns fallback URL format
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFallbackImageUrl(Request $request)
    {
        $headers = ['Content-Type' => 'application/json'];
        $placeholder = config('image-domain-replace.fallback_image', '/vendor/core/core/base/img/placeholder.png');
        $imageUrl = (string) $request->input('imageUrl', '');

        if ($imageUrl === '' || strlen($imageUrl) > 2048) {
            return response()->json(['success' => false, 'fallbackImageUrl' => $placeholder], 400, $headers);
        }

        // Đang dùng domain dự phòng: trả URL đã đổi domain, không chạm S3.
        $backup = ImageDomainState::activeBackupDomain();
        if ($backup !== null) {
            $path = ltrim((string) parse_url($imageUrl, PHP_URL_PATH), '/');
            return response()->json([
                'success' => true,
                'fallbackImageUrl' => $path !== '' ? $backup . '/' . $path : $placeholder,
                'message' => 'Using backup image domain',
            ], 200, $headers);
        }

        // Chỉ xử lý ảnh thuộc domain storage của site, tránh bị dùng làm proxy tải ảnh ngoài.
        if (!$this->isOwnImageUrl($imageUrl)) {
            return response()->json(['success' => false, 'fallbackImageUrl' => $placeholder], 200, $headers);
        }

        // S3 đang bị ngắt (lỗi liên tiếp): trả ngay ảnh mặc định, không giữ worker.
        if (!ImageDomainState::s3Available()) {
            return response()->json([
                'success' => false,
                'fallbackImageUrl' => $placeholder,
                'message' => 'Storage temporarily unavailable',
            ], 200, $headers);
        }

        $newDomain = config('image-domain-replace.new_domain');
        // checkOrCreateInBucketIDR tự báo cầu dao khi lỗi; không bọc guard() vì guard
        // sẽ báo "thành công" (hàm không ném lỗi) và xoá bộ đếm lỗi.
        try {
            $processedUrl = checkOrCreateInBucketIDR($imageUrl, $newDomain);
        } catch (\Throwable $e) {
            ImageDomainState::reportS3Failure('fallback: ' . $e->getMessage());
            $processedUrl = null;
        }

        if ($processedUrl === null || $processedUrl === $imageUrl) {
            // checkOrCreateInBucketIDR trả về URL gốc khi không xử lý được
            return response()->json([
                'success' => false,
                'fallbackImageUrl' => $placeholder,
                'message' => 'Using default fallback image',
            ], 200, $headers);
        }

        return response()->json([
            'success' => true,
            'fallbackImageUrl' => $processedUrl,
            'message' => 'Image processed successfully',
        ], 200, $headers);
    }

    protected function isOwnImageUrl($url)
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        $candidates = array_merge($this->oldDomains, [
            config('image-domain-replace.new_domain'),
            config('filesystems.disks.s3.domain'),
            config('filesystems.disks.s3.url'),
            config('filesystems.disks.do.domain'),
            config('filesystems.disks.do.url'),
        ]);
        foreach ($candidates as $c) {
            $c = trim((string) $c);
            if ($c === '') {
                continue;
            }
            if (strpos($c, '://') === false) {
                $c = 'https://' . $c;
            }
            if (strtolower((string) parse_url($c, PHP_URL_HOST)) === $host) {
                return true;
            }
        }
        return false;
    }
}
