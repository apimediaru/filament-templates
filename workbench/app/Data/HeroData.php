<?php

namespace Workbench\App\Data;

use Spatie\LaravelData\Data;

final class HeroData extends Data
{
    public function __construct(public string $headline) {}
}
