<?php

namespace ApiMedia\Templates\Tests;

use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use ApiMedia\Templates\TemplatesServiceProvider;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use InvalidArgumentException;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Workbench\App\Data\HeroData;
use Workbench\App\Data\SimpleData;
use Workbench\App\Models\Article;
use Workbench\App\Models\LandingPage;

final class RegistryTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [TemplatesServiceProvider::class];
    }

    #[Test]
    public function a_new_consumer_gets_an_empty_registry(): void
    {
        $this->assertTrue($this->app->bound(TemplateRegistry::class));
        $registry = $this->app->make(TemplateRegistry::class);

        $this->assertSame([], $registry->all());
        $this->assertSame([], $registry->forModel(Model::class));
    }

    #[Test]
    public function a_model_can_override_the_default_set_including_with_an_empty_set(): void
    {
        $simple = new TemplateDefinition('simple', 'Simple', 'heroicon-o-document-text', 'info', SimpleData::class,
            static fn (): array => [TextInput::make('body')]);
        $hero = new TemplateDefinition('hero', 'Hero', 'heroicon-o-star', 'success', HeroData::class,
            static fn (): array => [TextInput::make('headline')]);

        $registry = new TemplateRegistry([$hero, $simple], ['simple', 'hero'], [
            LandingPage::class => ['hero'],
            User::class => [],
        ]);

        $this->assertSame(['simple' => $simple, 'hero' => $hero], $registry->forModel(Article::class));
        $this->assertSame(['hero' => $hero], $registry->forModel(LandingPage::class));
        $this->assertSame([], $registry->forModel(User::class));
        $this->assertSame($simple, $registry->all()['simple']);
        $this->assertSame(SimpleData::class, $simple->dataClass);
        $this->assertSame('body', $simple->schema()[0]->getName());
        $this->assertNotSame($simple->schema()[0], $simple->schema()[0]);
    }

    #[Test]
    public function blank_keys_cannot_collide_with_the_empty_template_choice(): void
    {
        $definition = new TemplateDefinition('', 'Empty', 'heroicon-o-document', 'info', SimpleData::class,
            static fn (): array => []);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Template keys must not be blank.');

        new TemplateRegistry([$definition], ['']);
    }

    #[Test]
    public function duplicate_keys_fail_during_registration(): void
    {
        $simple = new TemplateDefinition('simple', 'Simple', 'heroicon-o-document-text', 'info', SimpleData::class,
            static fn (): array => []);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate template key [simple].');

        new TemplateRegistry([$simple, $simple]);
    }

    #[Test]
    public function overrides_cannot_refer_to_an_unregistered_template(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown template key [missing] in the set for ['.LandingPage::class.'].');

        new TemplateRegistry(overrides: [LandingPage::class => ['missing']]);
    }
}
