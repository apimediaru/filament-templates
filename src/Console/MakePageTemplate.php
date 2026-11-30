<?php

namespace ApiMedia\Templates\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Support\Str;
use RuntimeException;

final class MakePageTemplate extends Command implements PromptsForMissingInput
{
    protected $signature = 'make:page-template {name : Template name in StudlyCase}';

    protected $description = 'Create a page template definition and its Spatie Data DTO';

    protected function promptForMissingArgumentsUsing(): array
    {
        return ['name' => ['Template name', 'FeatureStory']];
    }

    public function handle(ScaffoldFiles $files): int
    {
        $name = $this->argument('name');
        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/D', $name)) {
            $this->error('Enter a StudlyCase name, for example FeatureStory.');

            return self::FAILURE;
        }

        $namespace = $this->laravel->getNamespace();
        $definition = "Templates\\{$name}Template";
        $data = "Data\\{$name}Data";
        $replacements = [
            '{{ namespace }}' => rtrim($namespace, '\\'),
            '{{ name }}' => $name,
            '{{ key }}' => var_export(Str::kebab($name), true),
            '{{ label }}' => var_export(Str::headline($name), true),
        ];

        try {
            $files->write([
                $this->laravel->path(str_replace('\\', '/', $definition).'.php') => $files->render('template', $replacements),
                $this->laravel->path(str_replace('\\', '/', $data).'.php') => $files->render('data', $replacements),
            ]);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Created {$namespace}{$definition} and {$namespace}{$data}.");
        $this->line('For a new registry, add this binding to register() in your service provider:');
        $this->line('$this->app->singleton(\\ApiMedia\\Templates\\TemplateRegistry::class, static function () {');
        $this->line('    $template = \\'.$namespace.$definition.'::definition();');
        $this->line('    return new \\ApiMedia\\Templates\\TemplateRegistry(definitions: [$template], defaults: [$template->key]);');
        $this->line('});');
        $this->line('For an existing registry, add the definition and include $template->key in the appropriate model sets.');

        return self::SUCCESS;
    }
}
