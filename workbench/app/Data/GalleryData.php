<?php

namespace Workbench\App\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;

final class GalleryData extends Data
{
    public function __construct(
        #[MapOutputName('image_count')]
        public int $imageCount,
    ) {}
}
