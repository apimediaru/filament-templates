<?php

use ApiMedia\Templates\TemplateStorageSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TemplateStorageSchema::create('landing_page_template_data', 'landing_pages');
    }

    public function down(): void
    {
        Schema::drop('landing_page_template_data');
    }
};
