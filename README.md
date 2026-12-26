# Image Domain Replace Laravel Package

## Cài đặt

1. Thêm vào composer.json của project:

```json
"repositories": [
    {
        "type": "path",
        "url": "./packages/ImageDomainReplace"
    }
],
```

2. Cài đặt package:

```bash
composer require sudo/image-domain-replace:dev-main
```

3. Publish assets (JavaScript files):

```bash
php artisan vendor:publish --provider="Sudo\\ImageDomainReplace\\ImageDomainReplaceServiceProvider" --tag=public
```

4. Publish config (tùy chọn):

```bash
php artisan vendor:publish --provider="Sudo\\ImageDomainReplace\\ImageDomainReplaceServiceProvider" --tag=config
```

5. Cấu hình domain mới trong `.env` hoặc `config/image-domain-replace.php`:

```
IMAGE_DOMAIN_REPLACE_NEW=https://storage.sudospaces.com
IMAGE_DOMAIN_REPLACE_FALLBACK=/assets/img/default_image.png
```

## Cấu hình

File JavaScript sẽ được publish tại: `/vendor/image-domain-replace/js/script.js`

## Chức năng

Package tự động:
- Tự động replace domain ảnh cũ về domain mới trong response HTML
- Thêm fallback JavaScript cho ảnh lỗi với retry logic thông minh  
- Tự động kiểm tra/tạo ảnh resize khi cần thiết với API endpoint `/image/check-and-upload`
- Xử lý cache busting và retry để tăng độ tin cậy
- Hỗ trợ dynamic images (SPA applications) với MutationObserver
- Tương thích mọi phiên bản Laravel/PHP >= 7.2

## Sử dụng nâng cao

Có thể khởi tạo thủ công JavaScript với config tùy chỉnh:

```javascript
const imageHandler = new ImageDomainReplace({
    fallbackImageUrl: '/custom/placeholder.jpg',
    checkImageUrl: '/image/check-and-upload',
    maxRetries: 5,
    retryDelay: 2000,
    debug: true
});
```

## Tuỳ chỉnh
- Sửa `config/image-domain-replace.php` để thay đổi domain mới hoặc tắt queue

## Đóng góp
PR hoặc issue tại repo này.


Lưu ý: Tất cả repo sử dụng se mbf cần thêm             
'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false)
ở filesystem.php và 
AWS_USE_PATH_STYLE_ENDPOINT=true
ở .env


IMAGE_DOMAIN_REPLACE_ENABLED=true
LICENSE_MIDDLEWARE_ENABLED=false
STORAGE_MONITORING_ENABLED=true

là 3 biến để check lần lượt: 
IMAGE_DOMAIN_REPLACE_ENABLED -> Check replace domain, mặc định true, 1 số dự án ảnh đặt ở local thì để là false.
LICENSE_MIDDLEWARE_ENABLED -> Check Khoá website
STORAGE_MONITORING_ENABLED -> Check Khoá dung lượng website
## v4.2.0 – Chống sập web khi S3 lỗi + domain ảnh dự phòng

**Chống timeout**
- Middleware không còn gọi S3 trong request (trước đây request AJAX gọi `checkOrCreateInBucketIDR` cho từng ảnh).
- Disk `s3`/`do` được đặt mặc định `http.connect_timeout=2`, `http.timeout=5`, `retries=0` nếu site chưa tự cấu hình (`IMAGE_S3_CONNECT_TIMEOUT`, `IMAGE_S3_TIMEOUT`, `IMAGE_S3_RETRIES`). S3 treo: mỗi lệnh tối đa ~5s thay vì vô hạn..
- Cầu dao: S3 lỗi `IMAGE_S3_BREAKER_THRESHOLD` (3) lần trong `IMAGE_S3_BREAKER_WINDOW` (60s) thì ngưng gọi S3 `IMAGE_S3_BREAKER_COOLDOWN` (300s); route fallback trả ngay ảnh mặc định.
- Route `/ajax/get-fallback-image-url`: throttle `IMAGE_FALLBACK_THROTTLE` (60,1), chỉ nhận URL thuộc domain storage của site.
- Tải ảnh gốc khi resize/webp có timeout `IMAGE_FETCH_TIMEOUT` (5s).
- `script.js`: tối đa 2 request đồng thời, 20 request/trang, dừng sau 3 lần lỗi; bỏ `?v=time()`.

**Domain ảnh dự phòng (sudo.vn điều khiển)**
```
POST /marketplace-api/switch-image-domain   header token: <MARKETPLACE_TOKEN>
{"mode":"backup","backup_domain":"https://img-backup.sudospaces.com"}
{"mode":"primary"}
GET  /marketplace-api/image-domain-status
```
- Trạng thái lưu ở `storage/app/image-domain-replace.json` (không mất khi `cache:clear`, không sửa `.env`, Octane không cần restart).
- Chế độ backup: đổi host các domain ảnh chính sang domain dự phòng trong HTML/JSON, không chèn script fallback, không gọi S3.
- `backup_domain` phải `https://` và thuộc `IMAGE_BACKUP_ALLOWED_HOSTS` (mặc định `*.sudospaces.com,*.r2.dev,*.sudo.vn`).
- Endpoint **từ chối token mặc định** có sẵn trong `config/license.php`: site phải đặt `MARKETPLACE_TOKEN` riêng.
