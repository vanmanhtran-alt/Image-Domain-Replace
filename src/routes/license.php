<?php

use Illuminate\Support\Facades\Route;
use Sudo\ImageDomainReplace\Http\Controllers\LicenseController;

/*
|--------------------------------------------------------------------------
| License Management Routes
|--------------------------------------------------------------------------
|
| Các routes cho việc quản lý license từ sudo.vn với token authentication
| Những routes này được bảo vệ bởi middleware và chỉ cho phép 
| các request hợp lệ từ sudo.vn với đúng MARKETPLACE_TOKEN
|
*/

Route::prefix('marketplace-api')->name('api.license.')->group(function () {
    
    // API cho sudo.vn cập nhật theme_validate với token authentication
    Route::post('/update-license', 'Sudo\ImageDomainReplace\Http\Controllers\LicenseController@updateLicense'
    )->name('update');
        
    // API get license status với token authentication
    // sudo.vn bật/tắt domain ảnh dự phòng (cùng token với update-license)
    Route::post('/switch-image-domain', 'Sudo\\ImageDomainReplace\\Http\\Controllers\\ImageDomainController@update')
        ->middleware(['throttle:license-update'])
        ->name('image-domain.switch');
    Route::get('/image-domain-status', 'Sudo\\ImageDomainReplace\\Http\\Controllers\\ImageDomainController@show')
        ->middleware(['throttle:license-info'])
        ->name('image-domain.status');

Route::get('/status', [LicenseController::class, 'getLicenseStatus'])
        ->middleware(['throttle:license-info'])
        ->name('status');
    
});