<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// مسار احتياطي يمنع خطأ Route [login] not defined عند رفض طلبات API غير المصادقة.
Route::get('/login', function () {
    return failureRes('غير مصرح بالدخول', 401, null, 'UNAUTHENTICATED');
})->name('login');
