<?php

namespace Tests\Feature\Koleksi;

use App\Models\Penulis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenulisDatatableTest extends TestCase
{
    use RefreshDatabase;

    public function test_datatable_returns_row_index_and_writer_data(): void
    {
        $penulis = Penulis::create(['nama_penulis' => 'Penulis Regresi', 'bio' => 'Biografi singkat']);

        $this->withoutMiddleware()
            ->getJson(route('koleksi.penulis.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.DT_RowIndex', 1)
            ->assertJsonPath('data.0.id', $penulis->id)
            ->assertJsonPath('data.0.nama_penulis', 'Penulis Regresi')
            ->assertJsonPath('data.0.bio', 'Biografi singkat')
            ->assertJsonStructure(['data' => [['DT_RowIndex', 'nama_penulis', 'bio', 'action']]]);
    }

    public function test_datatable_row_index_continues_on_next_page(): void
    {
        Penulis::create(['nama_penulis' => 'Penulis Pertama']);
        Penulis::create(['nama_penulis' => 'Penulis Kedua']);

        $this->withoutMiddleware()
            ->getJson(route('koleksi.penulis.index', ['draw' => 2, 'start' => 1, 'length' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.DT_RowIndex', 2);
    }

    public function test_empty_datatable_returns_no_rows(): void
    {
        $this->withoutMiddleware()
            ->getJson(route('koleksi.penulis.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 0)
            ->assertJsonPath('data', []);
    }
}
