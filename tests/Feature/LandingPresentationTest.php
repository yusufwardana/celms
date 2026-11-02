<?php

namespace Tests\Feature;

use App\Http\Controllers\SystemSettingsController;
use App\Http\Middleware\CheckIfInstalled;
use App\Http\Middleware\LoadTheme;
use App\Models\Buku;
use App\Models\Kategori;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckIfInstalled::class, LoadTheme::class]);
    }

    public function test_identity_hours_and_generated_cover_use_managed_data(): void
    {
        Setting::set('library.nama_perpustakaan', 'Pustaka Uji');
        Setting::set('school.nama_sekolah', 'Sekolah Uji');
        Setting::set('library.jam_operasional', '08.00–14.00');
        Setting::set('library.hari_operasional', 'Senin–Jumat');
        Buku::factory()->create(['judul' => 'Bacaan Pilihan', 'pengarang' => 'Penulis Uji']);
        $this->get(route('landing'))->assertOk()
            ->assertSee('Pustaka Uji')->assertSee('Sekolah Uji')
            ->assertSee('08.00–14.00')->assertSee('Senin–Jumat')
            ->assertSee('book-cover-generated')->assertSee('Bacaan Pilihan');
        $this->assertContains('nama_perpustakaan', SystemSettingsController::ALLOWED_KEYS['library']);
    }

    public function test_categorized_count_counts_unique_books_and_excludes_deleted_books(): void
    {
        $book = Buku::factory()->create();
        $deleted = Buku::factory()->create();
        foreach (['Sains', 'Referensi'] as $name) {
            $category = Kategori::create(['nama_kategori' => $name, 'kode_ddc' => $name]);
            $category->buku()->attach([$book->id, $deleted->id]);
        }
        $deleted->delete();
        $this->get(route('landing'))->assertOk()
            ->assertViewHas('categorizedTitleCount', 1)
            ->assertSee('1 judul dalam kategori')
            ->assertSee('Satu judul dapat masuk beberapa kategori.');
    }

    public function test_admin_can_save_library_identity_and_hours_for_public_page(): void
    {
        $this->withoutMiddleware();
        $this->actingAs(User::factory()->create())
            ->post(route('system.settings.update'), ['group' => 'library', 'settings' => [
                'nama_perpustakaan' => 'Pustaka Tersimpan',
                'jam_operasional' => '09.00–15.00',
                'arbitrary_key' => 'ignored',
            ]])->assertRedirect();
        $this->assertDatabaseHas('settings', ['key' => 'library.nama_perpustakaan', 'value' => 'Pustaka Tersimpan']);
        $this->assertDatabaseMissing('settings', ['key' => 'library.arbitrary_key']);
        $this->get(route('landing'))->assertOk()->assertSee('Pustaka Tersimpan')->assertSee('09.00–15.00');
    }

    public function test_contact_menu_reaches_the_managed_contact_section(): void
    {
        $this->get(route('kontak'))->assertRedirect(route('landing').'#kontak');
    }
}
