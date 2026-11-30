<?php

namespace Workbench\App\Data;

use ApiMedia\Templates\TypeScript\TemplateResponseTransformer;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptTransformer;

#[TypeScriptTransformer(TemplateResponseTransformer::class)]
final class ArticleData extends Data
{
    public function __construct(
        public int $id,
        public string $title,
        public ?string $template,
        public ?Data $data,
    ) {}
}
