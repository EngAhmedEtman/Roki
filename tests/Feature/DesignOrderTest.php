<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DesignOrderTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
    }

    private function version(): string
    {
        return $this->get('/admin/designs/order')->assertOk()->viewData('orderVersion');
    }

    public function test_only_an_active_administrator_can_view_and_save_the_order(): void
    {
        $this->get('/admin/designs/order')->assertRedirect('/login');
        $this->put('/admin/designs/order')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role_id' => null, 'is_active' => true]));
        $this->get('/admin/designs/order')->assertForbidden();
        $this->put('/admin/designs/order')->assertForbidden();
    }

    public function test_saved_order_controls_the_homepage_and_subsequent_batches_and_keeps_hidden_positions(): void
    {
        $this->admin();
        $designs = collect(range(1, 5))->map(fn ($i) => Design::create(['title' => 'كارت '.$i, 'is_active' => $i !== 2]));
        $ids = [$designs[4]->id, $designs[1]->id, $designs[2]->id, $designs[0]->id, $designs[3]->id];
        $version = $this->version();
        $this->put('/admin/designs/order', ['order' => $ids, 'version' => $version])
            ->assertRedirect('/admin/designs/order')->assertSessionHasNoErrors();
        $this->assertSame($ids, Design::ordered()->pluck('id')->all());
        $this->get('/')->assertViewHas('designs', fn ($items) => $items->pluck('id')->all() === [$ids[0], $ids[2], $ids[3]]);
        $batch = $this->getJson('/catalog/cards?page=2')->assertOk()->assertJsonPath('next_page_url', null);
        $this->assertStringContainsString('id="design-'.$ids[4].'"', $batch->json('html'));
        $this->assertStringNotContainsString('id="design-'.$ids[1].'"', $batch->json('html'));
        $designs[1]->update(['is_active' => true]);
        $this->get('/')->assertViewHas('designs', fn ($items) => $items->pluck('id')->all() === array_slice($ids, 0, 3));
    }

    public function test_partial_duplicate_unknown_and_deleted_ids_are_rejected_without_changing_positions(): void
    {
        $this->admin();
        $a = Design::create(['title' => 'أ']);
        $b = Design::create(['title' => 'ب']);
        $deleted = Design::create(['title' => 'محذوف']);
        $deleted->delete();
        $version = $this->version();
        foreach ([[$a->id], [$a->id, $a->id], [$a->id, 9999], [$b->id, $a->id, $deleted->id]] as $ids) {
            $this->putJson('/admin/designs/order', ['order' => $ids, 'version' => $version])->assertUnprocessable();
            $this->assertSame([$a->id, $b->id], Design::ordered()->pluck('id')->all());
        }
    }

    public function test_stale_tabs_and_newly_added_designs_cannot_overwrite_a_more_recent_order(): void
    {
        $this->admin();
        $a = Design::create(['title' => 'أ']);
        $b = Design::create(['title' => 'ب']);
        $version = $this->version();
        $this->putJson('/admin/designs/order', ['order' => [$b->id, $a->id], 'version' => $version])->assertRedirect();
        $this->putJson('/admin/designs/order', ['order' => [$a->id, $b->id], 'version' => $version])->assertUnprocessable();
        $this->assertSame([$b->id, $a->id], Design::ordered()->pluck('id')->all());
        $version = $this->version();
        $c = Design::create(['title' => 'ج']);
        $this->putJson('/admin/designs/order', ['order' => [$a->id, $b->id], 'version' => $version])->assertUnprocessable();
        $this->assertSame([$b->id, $a->id, $c->id], Design::ordered()->pluck('id')->all());
    }

    public function test_migration_preserves_the_previous_newest_first_order_and_new_designs_append(): void
    {
        $a = Design::create(['title' => 'أ']);
        $b = Design::create(['title' => 'ب']);
        $migration = require database_path('migrations/2026_12_02_150000_add_sort_order_to_designs_table.php');
        $migration->down();
        $migration->up();
        $this->assertSame([$b->id, $a->id], Design::ordered()->pluck('id')->all());
        $c = Design::create(['title' => 'ج']);
        $this->assertSame([$b->id, $a->id, $c->id], Design::ordered()->pluck('id')->all());
        $this->assertSame(3, (int) DB::table('designs')->where('id', $c->id)->value('sort_order'));
    }
}
