<?php

namespace Workbench\App\Data;

use Spatie\LaravelData\Data;

final class SimpleData extends Data
{
    public function __construct(public string $body = '') {}
}
