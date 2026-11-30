<?php

use ApiMedia\Templates\TemplateStorageSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            TemplateStorageSchema::addActiveKey($table);
            $table->timestamps();
        });

        Schema::create('landing_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->index()->constrained('landing_pages')->cascadeOnDelete();
            $table->string('title');
            TemplateStorageSchema::addActiveKey($table);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::drop('landing_pages');
        Schema::drop('articles');
    }
};
