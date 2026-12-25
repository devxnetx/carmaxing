<?php

namespace Tests\Feature;

use Tests\TestCase;

class AndroidDownloadTest extends TestCase
{
    public function test_android_url_downloads_the_apk_when_the_file_is_present(): void
    {
        $directory = public_path('downloads');
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = $directory.'/carmaxing.apk';
        $existed = is_file($path);
        $previous = $existed ? file_get_contents($path) : null;

        if ($existed) {
            unlink($path);
        }

        try {
            $this->get('/android')->assertNotFound();

            file_put_contents($path, 'apk-bytes');

            $this->get('/android')
                ->assertOk()
                ->assertDownload('carmaxing.apk');
        } finally {
            if ($existed) {
                file_put_contents($path, $previous);
            } elseif (is_file($path)) {
                unlink($path);
            }
        }
    }
}
