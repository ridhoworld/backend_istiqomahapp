<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/download/apk', function () {
    $path = public_path('downloads/istiqomah.apk');
    if (file_exists($path)) {
        return response()->download($path, 'istiqomah-app.apk');
    }

    return response()->view('welcome', [], 200);
});
