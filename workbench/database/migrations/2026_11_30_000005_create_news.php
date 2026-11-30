<?php

use ApiMedia\Templates\TemplateStorageSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            TemplateStorageSchema::addActiveKey($table);
            $table->timestamps();
        });

        TemplateStorageSchema::create('news_template_data', 'news');
    }

    public function down(): void
    {
        Schema::drop('news_template_data');
        Schema::drop('news');
    }
};
