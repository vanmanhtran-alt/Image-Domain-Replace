<?php
// config for Sudo/ImageDomainReplace
return [
    'new_domain' => env('IMAGE_DOMAIN_REPLACE_NEW', 'img.fastmobile.vn'),
    'queue_bucket_check' => false, // Nếu true sẽ dùng queue để check/tạo ảnh bucket
    'fallback_image' => env('IMAGE_DOMAIN_REPLACE_FALLBACK', '/vendor/core/core/base/img/placeholder.png'), // Compatible with existing script.js
    'regex_patterns' => env('IMAGE_REGEX_PATTERNS', ''), // Các pattern regex để nhận diện domain cũ, phân cách nhau bởi dấu phẩy. Ví dụ: resize,cdn,storage,karofi,img

    // ---- v4.2.0: chống sập web khi S3 lỗi + domain ảnh dự phòng ----
    // Thời gian tối đa tải ảnh gốc khi tạo resize/webp (giây)
    'fetch_timeout' => env('IMAGE_FETCH_TIMEOUT', 5),
    // Lệnh S3 trả "không có" mà mất >= số giây này thì coi là S3 lỗi kết nối (báo cầu dao)
    'slow_call_seconds' => env('IMAGE_S3_SLOW_SECONDS', 1.5),
    // Giới hạn route /ajax/get-fallback-image-url: "số request,phút" theo IP
    'fallback_throttle' => env('IMAGE_FALLBACK_THROTTLE', '60,1'),
    // Cầu dao S3: lỗi >= threshold lần trong window giây thì ngưng gọi S3 cooldown giây
    'breaker' => [
        'threshold' => env('IMAGE_S3_BREAKER_THRESHOLD', 3),
        'window' => env('IMAGE_S3_BREAKER_WINDOW', 60),
        'cooldown' => env('IMAGE_S3_BREAKER_COOLDOWN', 300),
    ],
    // Host được phép làm domain ảnh dự phòng (sudo.vn gửi xuống). Hỗ trợ "*.domain"
    'allowed_backup_hosts' => env('IMAGE_BACKUP_ALLOWED_HOSTS', '*.sudospaces.com,*.r2.dev,*.sudo.vn'),
    // Domain dự phòng mặc định nếu sudo.vn không gửi kèm
    'backup_domain' => env('IMAGE_BACKUP_DOMAIN', ''),
    // Host ảnh chính khác cần đổi khi bật dự phòng (phân cách dấu phẩy)
    'backup_replace_hosts' => env('IMAGE_BACKUP_REPLACE_HOSTS', ''),
    // Thời gian (giây) mỗi worker nhớ trạng thái trước khi đọc lại file
    'state_memo_seconds' => env('IMAGE_STATE_MEMO_SECONDS', 15),
    'asset_version' => '4.2.0',
];
