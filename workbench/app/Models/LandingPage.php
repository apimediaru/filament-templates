<?php

namespace Workbench\App\Models;

use ApiMedia\Templates\TemplateOwner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class LandingPage extends Model implements TemplateOwner
{
    protected $fillable = ['title'];

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function templateStorageTable(): string
    {
        return 'landing_page_template_data';
    }
}
