<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AndroidDownloadController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $path = public_path('downloads/carmaxing.apk');
        abort_unless(is_file($path), 404);

        return response()->download($path, 'carmaxing.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }
}
