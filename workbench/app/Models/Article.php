<?php

namespace Workbench\App\Models;

use ApiMedia\Templates\Contracts\TemplateOwner;
use Illuminate\Database\Eloquent\Model;

/** @property string $title */
final class Article extends Model implements TemplateOwner
{
    protected $fillable = ['title'];

    public function templateStorageTable(): string
    {
        return 'article_template_data';
    }
}
