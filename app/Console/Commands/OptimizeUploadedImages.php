<?php

namespace App\Console\Commands;

use App\Services\ImageOptimizer;
use Illuminate\Console\Command;

class OptimizeUploadedImages extends Command
{
    protected $signature = 'uploads:optimize';

    protected $description = 'Compress/resize existing images in public/uploads (products max 1200px, profiles max 600px)';

    public function handle(ImageOptimizer $optimizer): int
    {
        $folders = [
            public_path('uploads/products') => ImageOptimizer::PRODUCT_MAX_SIDE,
            public_path('uploads/profiles') => ImageOptimizer::PROFILE_MAX_SIDE,
        ];

        $totalBefore = 0;
        $totalAfter = 0;

        foreach ($folders as $folder => $maxSide) {
            if (!is_dir($folder)) {
                continue;
            }

            foreach (glob($folder . DIRECTORY_SEPARATOR . '*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) as $file) {
                $r = $optimizer->optimize($file, $maxSide);
                $totalBefore += $r['before'];
                $totalAfter += $r['after'];

                $this->line(sprintf(
                    '%-45s %8s -> %8s  %s',
                    basename($file),
                    $this->kb($r['before']),
                    $this->kb($r['after']),
                    $r['optimized'] ? '<info>optimized</info>' : $r['reason']
                ));
            }
        }

        $this->newLine();
        $this->info(sprintf('Total: %s -> %s', $this->kb($totalBefore), $this->kb($totalAfter)));

        return self::SUCCESS;
    }

    private function kb(int $bytes): string
    {
        return number_format($bytes / 1024, 0) . ' KB';
    }
}
