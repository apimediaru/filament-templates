<?php

namespace Workbench\App\Models;

use ApiMedia\Templates\Contracts\TemplateOwner;
use Illuminate\Database\Eloquent\Model;

/** @property string $title */
final class News extends Model implements TemplateOwner
{
    protected $fillable = ['title'];

    public function templateStorageTable(): string
    {
        return 'news_template_data';
    }
}
