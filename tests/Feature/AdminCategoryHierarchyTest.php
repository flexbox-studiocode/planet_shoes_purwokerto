<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCategoryHierarchyTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'QA Hierarchy Admin',
            'email' => 'hierarchy-'.bin2hex(random_bytes(3)).'@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_parent_category_can_be_created_with_child(): void
    {
        $this->actingAs($this->admin());

        $parent = Category::create(['name' => 'Kategori A', 'slug' => 'kategori-a', 'sort_order' => 1]);
        $child = Category::create(['name' => 'Kategori B', 'slug' => 'kategori-b', 'sort_order' => 2, 'parent_id' => $parent->id]);

        $this->assertSame($parent->id, $child->parent->id);
        $this->assertTrue($parent->children()->whereKey($child->id)->exists());
        $this->assertSame($parent->id, $child->fresh()->parent_id);
    }

    public function test_cannot_set_a_non_root_category_as_parent(): void
    {
        $this->actingAs($this->admin());

        $root = Category::create(['name' => 'Root', 'slug' => 'root']);
        $child = Category::create(['name' => 'Child', 'slug' => 'child', 'sort_order' => 1, 'parent_id' => $root->id]);

        $this->post(route('admin.categories.store'), [
            'name' => 'Another',
            'slug' => 'another',
            'parent_id' => $child->id,
            'sort_order' => 3,
        ])->assertSessionHasErrors('parent_id');

        $this->assertDatabaseMissing('categories', ['name' => 'Another']);
    }

    public function test_cannot_set_self_as_parent_on_update(): void
    {
        $this->actingAs($this->admin());

        $cat = Category::create(['name' => 'Sendiri', 'slug' => 'sendiri']);

        $this->put(route('admin.categories.update', $cat), [
            'name' => 'Sendiri',
            'slug' => 'sendiri',
            'parent_id' => $cat->id,
            'sort_order' => 0,
        ])->assertSessionHasErrors('parent_id');

        $this->assertNull($cat->fresh()->parent_id);
    }

    public function test_index_renders_parent_name_column(): void
    {
        $this->actingAs($this->admin());

        $parent = Category::create(['name' => 'Induk Utama', 'slug' => 'induk-utama']);
        $child = Category::create(['name' => 'Anak', 'slug' => 'anak', 'parent_id' => $parent->id]);

        $this->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Induk Utama')
            ->assertSee('Anak');
    }

    public function test_force_destroy_blocked_when_category_has_children(): void
    {
        $this->actingAs($this->admin());

        $parent = Category::create(['name' => 'Punya Anak', 'slug' => 'punya-anak']);
        $child = Category::create(['name' => 'Anaknya', 'slug' => 'anaknya', 'parent_id' => $parent->id]);

        $this->post(route('admin.categories.force-destroy', $parent))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('categories', ['id' => $parent->id]);
    }
}
