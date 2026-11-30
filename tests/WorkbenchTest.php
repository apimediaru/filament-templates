<?php

namespace ApiMedia\Templates\Tests;

use Dom\HTMLDocument;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class WorkbenchTest extends TestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    #[Test]
    public function the_panel_shows_model_options_and_distinct_badges(): void
    {
        $response = $this->get('/admin/templates')->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $article = $document->querySelector('[id="content.article"]');
        $landing = $document->querySelector('[id="content.landing_page"]');

        $this->assertSame('Обычный текст', trim($article?->querySelector('option[value="simple"]')?->textContent ?? ''));
        $this->assertSame('Главный экран', trim($article?->querySelector('option[value="hero"]')?->textContent ?? ''));
        $this->assertSame('Главный экран', trim($landing?->querySelector('option[value="hero"]')?->textContent ?? ''));
        $this->assertNull($landing->querySelector('option[value="simple"]'));
        $this->assertSame(2, $document->querySelectorAll('.fi-badge.fi-color-info svg')->length);
        $this->assertSame(2, $document->querySelectorAll('.fi-badge.fi-color-success svg')->length);
    }

    #[Test]
    public function the_http_endpoint_reads_the_model_sets(): void
    {
        $this->getJson('/api/templates')
            ->assertOk()
            ->assertExactJson([
                'Article' => ['simple', 'hero'],
                'LandingPage' => ['hero'],
                'News' => ['simple'],
            ]);
    }

    #[Test]
    public function the_console_command_reads_the_model_sets(): void
    {
        $this->artisan('workbench:templates')
            ->expectsOutput('{"Article":["simple","hero"],"LandingPage":["hero"],"News":["simple"]}')
            ->assertSuccessful();
    }
}
