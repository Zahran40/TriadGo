<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Uploaded product and profile images. The database holds "uploads/<folder>/<name>" and the pages use that as the
 * address, wherever the files are: in public/uploads, or in an S3 bucket when AWS_BUCKET is set (see UploadController).
 */
class Uploads
{
    public function __construct(private ImageOptimizer $optimizer)
    {
    }

    /**
     * Shrink the image, save it and return the path for the database
     */
    public function store(UploadedFile $image, string $folder, string $name, int $maxSide): string
    {
        $temporary = tempnam(sys_get_temp_dir(), 'img');

        try {
            file_put_contents($temporary, $image->get());
            $this->optimizer->optimize($temporary, $maxSide);
            Storage::disk('uploads')->put("{$folder}/{$name}", file_get_contents($temporary));
        } finally {
            @unlink($temporary);
        }

        return "uploads/{$folder}/{$name}";
    }

    /**
     * Delete an image by its path in the database. Links to other websites are ignored.
     */
    public function delete(?string $path): void
    {
        if ($path && str_starts_with($path, 'uploads/')) {
            rescue(fn () => Storage::disk('uploads')->delete(substr($path, strlen('uploads/'))));
        }
    }
}
