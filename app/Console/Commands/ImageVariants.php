<?php

namespace App\Console\Commands;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Post;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Support\ImageService;
use Illuminate\Console\Command;

class ImageVariants extends Command
{
    protected $signature = 'zaari:image-variants {--force : Rewrite copies that already exist}';

    protected $description = 'Create the smaller WebP copies (480, 800, 1200 px wide) used by srcset for images uploaded before they existed.';

    public function handle(): int
    {
        if (! ImageService::available()) {
            $this->warn('GD with WebP is not available on this server; nothing to do.');

            return self::SUCCESS;
        }

        $paths = collect()
            ->merge(ProductImage::pluck('path'))
            ->merge(Category::pluck('image'))
            ->merge(Collection::pluck('image'))
            ->merge(Banner::pluck('image'))->merge(Banner::pluck('image_mobile'))
            ->merge(Post::pluck('image'))
            ->merge(Setting::where('key', 'brand_story_image')->pluck('value'))
            ->filter(fn ($p) => is_string($p) && $p !== '' && ! str_starts_with($p, 'placeholder:') && ! str_starts_with($p, 'http') && ! str_starts_with($p, '/') && ! str_starts_with($p, 'brand/') && ! str_ends_with($p, '.svg'))
            ->unique()->values();

        $made = 0;
        foreach ($paths as $p) {
            $made += ImageService::makeVariants($p, (bool) $this->option('force'));
        }
        $this->info("Checked {$paths->count()} image(s); wrote {$made} smaller cop".($made === 1 ? 'y' : 'ies').'.');

        return self::SUCCESS;
    }
}
