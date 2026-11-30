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
        $rows = [];
        foreach ($document->querySelectorAll('tbody tr') as $row) {
            $link = $row->querySelector('a');
            $templates = [];
            foreach ($row->querySelectorAll('.fi-badge') as $badge) {
                $templates[] = trim($badge->textContent);
            }
            $rows[trim($link->textContent)] = [parse_url($link->getAttribute('href'), PHP_URL_PATH), $templates];
        }

        $this->assertSame([
            'Статья' => ['/admin/articles', ['Обычный текст', 'Главный экран']],
            'Посадочная страница' => ['/admin/landing-pages', ['Главный экран']],
            'Новости' => ['/admin/news', ['Обычный текст']],
        ], $rows);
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
