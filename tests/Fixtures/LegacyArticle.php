<?php

namespace ApiMedia\Templates\Tests\Fixtures;

use ApiMedia\Templates\Contracts\TemplateOwner;
use Illuminate\Database\Eloquent\Model;

final class LegacyArticle extends Model implements TemplateOwner
{
    protected $table = 'legacy_articles';

    protected $primaryKey = 'article_id';

    public function templateStorageTable(): string
    {
        return 'legacy_article_fields';
    }
}
