<?php

namespace ApiMedia\Templates\Console;

use ApiMedia\Templates\Contracts\TemplateOwner;
use ApiMedia\Templates\Storage\TemplateStorageSchema;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;

final class MakeTemplateStorage extends Command implements PromptsForMissingInput
{
    protected $signature = 'make:template-storage
        {model : Owner model class}
        {--existing-key : Reuse the owner\'s existing nullable template column}';

    protected $description = 'Create a migration for the template storage of an Eloquent model';

    protected function promptForMissingArgumentsUsing(): array
    {
        return ['model' => ['Owner model', 'Article']];
    }

    public function handle(Filesystem $filesystem, ScaffoldFiles $files): int
    {
        $class = ltrim($this->argument('model'), '\\');
        if (! str_contains($class, '\\')) {
            $class = $this->laravel->getNamespace().'Models\\'.$class;
        }

        if (! is_subclass_of($class, Model::class) || ! (new ReflectionClass($class))->isInstantiable()) {
            $this->error("Expected a concrete Eloquent model, got [{$class}].");

            return self::FAILURE;
        }

        $model = new $class;
        if (! in_array($model->getKeyType(), ['int', 'integer'], true)) {
            $this->error('Template storage requires an integer owner key.');

            return self::FAILURE;
        }

        $ownerTable = $model->getTable();
        $ownerKey = $model->getKeyName();
        $table = $model instanceof TemplateOwner
            ? $model->templateStorageTable()
            : Str::singular($ownerTable).'_template_data';

        if ($table === $ownerTable || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/D', $table)) {
            $this->error("Invalid template storage table [{$table}].");

            return self::FAILURE;
        }

        $key = TemplateStorageSchema::ACTIVE_KEY;
        $existingKey = $this->option('existing-key')
            || ($this->input->isInteractive() && $this->confirm("Does [{$ownerTable}.{$key}] already exist as a nullable column?"));

        $directory = $this->laravel->databasePath('migrations');
        $filesystem->ensureDirectoryExists($directory);
        // Serialize the scan and exclusive creation across invocations in this checkout.
        $lock = fopen($this->laravel->basePath('composer.json'), 'rb');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            $this->error('Could not lock the project for migration generation.');

            return self::FAILURE;
        }

        try {
            $path = $this->writeMigration($filesystem, $files, $directory, $table, $ownerTable, $ownerKey, $model->getConnectionName(), $existingKey);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            fclose($lock);
        }

        $this->info("Created {$path}.");
        $this->line("Have {$class} implement TemplateOwner (ApiMedia\\Templates\\Contracts\\TemplateOwner) and return '{$table}' from templateStorageTable().");
        $this->line('Run php artisan migrate.');

        return self::SUCCESS;
    }

    private function writeMigration(Filesystem $filesystem, ScaffoldFiles $files, string $directory, string $table, string $ownerTable, string $ownerKey, ?string $connection, bool $existingKey): string
    {
        $migration = "create_{$table}_table.php";
        $lastTimestamp = '';
        foreach ($filesystem->glob("{$directory}/*_*.php") ?: [] as $existingMigration) {
            $filename = basename($existingMigration);
            if (str_ends_with($filename, "_{$migration}") || str_ends_with($filename, "_create_{$table}.php")) {
                throw new RuntimeException("A migration for [{$table}] already exists.");
            }

            if (preg_match('/^(\d{4}_\d{2}_\d{2}_\d{6})_/', $filename, $matches)) {
                $lastTimestamp = max($lastTimestamp, $matches[1]);
            }
        }

        $timestamp = Date::now()->format('Y_m_d_His');
        if ($lastTimestamp >= $timestamp) {
            $timestamp = Date::createFromFormat('Y_m_d_His', $lastTimestamp)->addSecond()->format('Y_m_d_His');
        }
        $path = "{$directory}/{$timestamp}_{$migration}";
        $files->write([$path => $files->render('storage', [
            '{{ table }}' => var_export($table, true),
            '{{ owner table }}' => var_export($ownerTable, true),
            '{{ owner key }}' => var_export($ownerKey, true),
            '{{ connection }}' => var_export($connection, true),
            '{{ add active key }}' => var_export(! $existingKey, true),
        ])]);

        return $path;
    }
}
