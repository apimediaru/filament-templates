<?php

namespace ApiMedia\Templates\Storage;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class TemplateStorageSchema
{
    public const string ACTIVE_KEY = 'template';

    public const string OWNER_KEY = 'owner_id';

    public const string TEMPLATE_KEY = 'template_key';

    public const string DATA = 'data';

    public static function addActiveKey(Blueprint $table): void
    {
        $table->string(self::ACTIVE_KEY)->nullable();
    }

    public static function create(string $table, string $ownerTable, string $ownerKey = 'id', ?string $connection = null): void
    {
        Schema::connection($connection)->create($table, function (Blueprint $table) use ($ownerTable, $ownerKey): void {
            $table->foreignId(self::OWNER_KEY)->constrained($ownerTable, $ownerKey)->cascadeOnDelete();
            $table->string(self::TEMPLATE_KEY);
            $table->json(self::DATA);
            $table->unique([self::OWNER_KEY, self::TEMPLATE_KEY]);
        });
    }
}
