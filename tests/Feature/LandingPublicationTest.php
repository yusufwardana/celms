<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckIfInstalled;
use App\Http\Middleware\LoadTheme;
use App\Models\LandingContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LandingPublicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckIfInstalled::class, LoadTheme::class]);
    }

    public function test_publication_scope_includes_past_and_null_but_excludes_future_and_draft(): void
    {
        foreach ([['past', 'active', now()->subDay()], ['undated', 'published', null], ['future', 'active', now()->addDay()], ['draft', 'draft', null]] as [$title, $status, $date]) {
            LandingContent::create(['type' => 'news', 'title' => $title, 'status' => $status, 'published_at' => $date]);
        }
        $this->assertEqualsCanonicalizing(['past', 'undated'], LandingContent::active()->pluck('title')->all());
    }

    public function test_attachment_download_requires_active_published_content_and_confined_path(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('landing/news/attachments/test.pdf', 'sample');
        $item = LandingContent::create(['type' => 'news', 'title' => 'News', 'status' => 'published', 'attachment' => 'landing/news/attachments/test.pdf']);
        $this->get(route('landing.attachment', $item))->assertOk()->assertDownload('test.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $item->update(['published_at' => now()->addDay()]);
        $this->get(route('landing.attachment', $item))->assertNotFound();
        $item->update(['published_at' => null, 'attachment' => 'landing/news/attachments/../../test.pdf']);
        $this->get(route('landing.attachment', $item))->assertNotFound();
    }
}
