<?php

namespace ApiMedia\Templates\Tests\Fixtures;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

#[LiteralTypeScriptType(['status' => "'ready'"])]
final class StatusData extends Data
{
    public string $status = 'ready';
}
