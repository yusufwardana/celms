<?php

namespace Tests\Feature;

use App\Support\LandingHtml;
use PHPUnit\Framework\TestCase;

class LandingHtmlSafetyTest extends TestCase
{
    public function test_untrusted_html_is_rendered_without_executable_markup(): void
    {
        $html = '<p onclick="alert(1)">Halo <strong>dunia</strong><img src=x onerror=alert(1)><a href="javascript:alert(1)">tautan</a></p>';

        $output = LandingHtml::render($html);

        self::assertStringContainsString('Halo', $output);
        self::assertStringNotContainsString('<img', $output);
        self::assertStringNotContainsString('<a ', $output);
        self::assertStringNotContainsString('onclick=', $output);
        self::assertStringNotContainsString('onerror=', $output);
        self::assertStringNotContainsString('javascript:', $output);
        self::assertStringContainsString('<strong>dunia</strong>', $output);
    }

    public function test_safe_links_and_images_are_preserved_without_event_attributes(): void
    {
        $output = LandingHtml::render('<p><a href="https://example.com/a" onclick="alert(1)">Baca</a><img src="/media/a.png" alt="Foto" onerror="alert(1)"></p>');

        self::assertStringContainsString('<a href="https://example.com/a">Baca</a>', $output);
        self::assertStringContainsString('<img src="/media/a.png" alt="Foto">', $output);
        self::assertStringNotContainsString('onclick', $output);
        self::assertStringNotContainsString('onerror', $output);
    }

    public function test_obfuscated_and_protocol_relative_urls_are_removed(): void
    {
        $output = LandingHtml::render('<a href="java&#x73;cript:alert(1)">x</a><img src="//evil.example/image.png"><svg onload="alert(1)"></svg>');

        self::assertSame('x', $output);
    }

    public function test_legacy_local_editor_images_use_media_route_without_rewriting_external_images(): void
    {
        $output = LandingHtml::render('<img src="/storage/landing/editor/old.png"><img src="https://example.org/storage/landing/editor/other.png">');

        self::assertStringContainsString('src="/media/landing/editor/old.png"', $output);
        self::assertStringContainsString('src="https://example.org/storage/landing/editor/other.png"', $output);
    }
}
