<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Photos without the watermark were next to the public ones, with a name that
 * could be guessed. They move to private storage under a new name.
 */
return new class extends Migration
{
    public function up(): void
    {
        $public = Storage::disk('public');
        $originals = Storage::disk('originals');

        DB::table('listing_images')
            ->whereNotNull('path_original')
            ->orderBy('id')
            ->chunkById(100, function ($images) use ($public, $originals) {
                foreach ($images as $image) {
                    $old = $image->path_original;

                    // Already moved, or lost long ago. A lost one has nothing to offer for download.
                    if (! $public->exists($old)) {
                        if (! $originals->exists($old)) {
                            DB::table('listing_images')->where('id', $image->id)->update(['path_original' => null]);
                        }

                        continue;
                    }

                    $new = dirname($old).'/'.Str::uuid()->toString().'.webp';
                    $contents = $public->get($old);

                    if (! is_string($contents) || ! $originals->put($new, $contents)) {
                        throw new RuntimeException('Could not move the original of listing image '.$image->id.'.');
                    }

                    DB::table('listing_images')->where('id', $image->id)->update(['path_original' => $new]);
                    $public->delete($old);
                }
            });
    }

    public function down(): void
    {
        // The originals stay private. Putting them back would make them public again.
    }
};
