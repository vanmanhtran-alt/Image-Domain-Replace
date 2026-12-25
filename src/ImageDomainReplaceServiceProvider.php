<?php

namespace Sudo\ImageDomainReplace;

use Illuminate\Support\ServiceProvider;
use Sudo\ImageDomainReplace\Services\LicenseValidationService;
use Sudo\ImageDomainReplace\Services\SimpleStorageService;

class ImageDomainReplaceServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Ghi đè cấu hình để thêm 'use_path_style_endpoint' cho S3 và DO
        // Chỉ đặt khi disk đã khai báo: set vào disk chưa có sẽ tạo disk thiếu "driver",
        // Laravel 11+ lỗi "Undefined array key driver" ở FilesystemServiceProvider.
        foreach (['s3', 'do'] as $disk) {
            if (is_array(config("filesystems.disks.$disk")) && config("filesystems.disks.$disk.driver")) {
                config()->set("filesystems.disks.$disk.use_path_style_endpoint", true);
            }
        }

        // Giới hạn thời gian gọi S3 cho disk s3/do (xem applyS3Timeouts).
        $this->applyS3Timeouts();
        // Lõi media Sudo CMS (RvMedia::setS3Disk) ghi đè cả disk s3 lúc boot, làm mất
        // http/retries; đặt lại sau khi app boot xong.
        $this->app->booted(function () {
            $this->applyS3Timeouts();
        });
        
        // Đăng ký License Manager service
        $this->app->singleton('image-domain-replace.license-manager', function ($app) {
            return new LicenseValidationService();
        });
        
        // Đăng ký Simple Storage service
        $this->app->singleton(SimpleStorageService::class, function ($app) {
            return new SimpleStorageService();
        });
        
        $this->app->alias(SimpleStorageService::class, 'storage.simple');
        
        // Merge license config
        $this->mergeConfigFrom(__DIR__.'/../config/license.php', 'image-domain-replace.license');
        
        // Load views
        $this->loadViewsFrom(__DIR__.'/View', 'license');
        
        // Register commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Sudo\ImageDomainReplace\Console\CheckStorageCommand::class,
            ]);
        }
    }

    public function boot()
    {
        // Load routes
        $this->loadRoutesFrom(__DIR__ . '/routes/web.php');
        $this->loadRoutesFrom(__DIR__ . '/routes/license.php');
        
        // Đăng ký middleware khi boot
        $router = $this->app['router'];
        $router->pushMiddlewareToGroup('web', \Sudo\ImageDomainReplace\Middleware\ImageDomainReplaceMiddleware::class);

        // Tự động áp dụng license middleware cho web group nếu enabled
        if (config('image-domain-replace.license.middleware.enabled', false)) {
            $router->pushMiddlewareToGroup('web', \Sudo\ImageDomainReplace\Middleware\LicenseValidationMiddleware::class);
        }
        
        // Đăng ký storage notification middleware cho admin
        $router->pushMiddlewareToGroup('web', \Sudo\ImageDomainReplace\Middleware\StorageNotificationMiddleware::class);

        // Publish config
        $this->publishes([
            __DIR__.'/../config/image-domain-replace.php' => config_path('image-domain-replace.php'),
        ], 'config');

        // Publish public assets (JS files)
        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/image-domain-replace'),
        ], 'public');

        // Merge config
        $this->mergeConfigFrom(
            __DIR__.'/../config/image-domain-replace.php', 'image-domain-replace'
        );

        // Khai báo helpers/function.php vào hệ thống, chỉ function.php
        $functionFile = __DIR__.'/helpers/function.php';
        if (file_exists($functionFile)) {
            require_once $functionFile;
        }
        
        // Load license helpers
        $licenseFile = __DIR__.'/helpers/license.php';
        if (file_exists($licenseFile)) {
            require_once $licenseFile;
        }
        
        // Load storage helpers
        $storageFile = __DIR__.'/helpers/storage.php';
        if (file_exists($storageFile)) {
            require_once $storageFile;
        }
        
        // License validation boot logic
        $this->bootLicenseValidation();
        
        // Register custom throttle middleware for license APIs
        $this->registerLicenseThrottleMiddleware();
    }
    
    /**
     * Mặc định Guzzle/AWS SDK không có timeout và tự thử lại 3 lần: S3 chết là worker
     * PHP bị giữ tới vài phút → cạn pool → sập web. Chỉ đặt khi site chưa tự cấu hình.
     */
    protected function applyS3Timeouts()
    {
        foreach (['s3', 'do', 'r2'] as $disk) {
            if (!is_array(config("filesystems.disks.$disk")) || !config("filesystems.disks.$disk.driver")) {
                continue;
            }
            $changed = false;
            if (config("filesystems.disks.$disk.http") === null) {
                config()->set("filesystems.disks.$disk.http", [
                    'connect_timeout' => (float) env('IMAGE_S3_CONNECT_TIMEOUT', 2),
                    'timeout' => (float) env('IMAGE_S3_TIMEOUT', 5),
                ]);
                $changed = true;
            }
            if (config("filesystems.disks.$disk.retries") === null) {
                config()->set("filesystems.disks.$disk.retries", (int) env('IMAGE_S3_RETRIES', 0));
                $changed = true;
            }
            // Disk đã được tạo trước đó thì phải tạo lại để nhận cấu hình mới
            if ($changed && $this->app->resolved('filesystem')) {
                try {
                    $this->app['filesystem']->forgetDisk($disk);
                } catch (\Throwable $e) {
                }
            }
        }
    }

     /**
      * Boot license validation logic
      */
     protected function bootLicenseValidation()
     {
         $this->app->booted(function () {
             try {
                 if (config('image-domain-replace-license.validation_enabled', true) && 
                     \Illuminate\Support\Facades\Schema::hasTable('settings')) {
                     // Thực hiện validation license nếu cần
                     if (function_exists('dGhlbWVWYWxpZGF0ZQ')) {
                         call_user_func('dGhlbWVWYWxpZGF0ZQ');
                     }
                 }
             } catch (\Exception $e) {
                 // Silent fail để không crash app khi database chưa setup
                 \Illuminate\Support\Facades\Log::debug('License validation boot failed', [
                     'error' => $e->getMessage()
                 ]);
             }
         });
     }
    
     /**
      * Register license throttle middleware
      */
     protected function registerLicenseThrottleMiddleware()
     {
         $router = $this->app['router'];
         
         // Đăng ký throttle middleware cho license APIs
         $router->aliasMiddleware('throttle:license-update', 
             \Illuminate\Routing\Middleware\ThrottleRequests::class . ':10,60');
         $router->aliasMiddleware('throttle:license-info', 
             \Illuminate\Routing\Middleware\ThrottleRequests::class . ':60,60');
         $router->aliasMiddleware('throttle:license-validate', 
             \Illuminate\Routing\Middleware\ThrottleRequests::class . ':30,60');
     }
}
