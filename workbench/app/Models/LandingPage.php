<?php

namespace Workbench\App\Models;

use ApiMedia\Templates\TemplateOwner;
use Illuminate\Database\Eloquent\Model;

final class LandingPage extends Model implements TemplateOwner
{
    protected $fillable = ['title'];

    public function templateStorageTable(): string
    {
        return 'landing_page_template_data';
    }
}
