<?php

use ApiMedia\Templates\TemplateStorageSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TemplateStorageSchema::create('article_template_data', 'articles');
    }

    public function down(): void
    {
        Schema::drop('article_template_data');
    }
};
