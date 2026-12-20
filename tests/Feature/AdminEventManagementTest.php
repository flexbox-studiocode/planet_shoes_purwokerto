<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminEventManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = User::ROLE_ADMIN): User
    {
        return User::create([
            'name' => 'QA '.ucfirst($role),
            'email' => $role.'-event-'.bin2hex(random_bytes(4)).'@qa.test',
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_events_can_be_created_updated_archived_and_are_hidden_from_storefront(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->post(route('admin.events.store'), [
            'title_id' => 'Sunday 5K Run QA',
            'title_en' => 'Sunday 5K Run QA',
            'description_id' => 'Lari santai bersama komunitas.',
            'location' => 'Purwokerto',
            'status' => 'published',
            'is_active' => '1',
        ])->assertRedirect(route('admin.events.index'));

        $event = Event::firstOrFail();
        $this->assertSame('published', $event->status);
        $this->assertTrue($event->is_published);
        $this->get(route('events'))->assertOk()->assertSee('__PLANET_SHOES_EVENTS__', false)->assertSee('Sunday 5K Run QA');
        $this->get(route('events.detail', $event->slug))->assertOk()->assertSee('Sunday 5K Run QA')->assertSee('Purwokerto');

        $this->put(route('admin.events.update', $event), [
            'title_id' => 'Sunday 5K Run QA Updated',
            'status' => 'published',
            'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame('Sunday 5K Run QA Updated', $event->fresh()->title_id);
        $this->get(route('events'))->assertOk()->assertSee('Sunday 5K Run QA Updated');

        $this->delete(route('admin.events.destroy', $event))->assertRedirect();
        $this->assertFalse($event->fresh()->is_active);
        $this->assertFalse($event->fresh()->is_published);
        $this->get(route('events'))->assertOk()->assertDontSee('Sunday 5K Run QA Updated');
        $this->get(route('events.detail', $event->slug))->assertNotFound();
    }

    public function test_event_bulk_archive_handles_several_events(): void
    {
        $events = collect(['Event A', 'Event B', 'Event C'])->map(fn ($title) => Event::create([
            'slug' => str($title)->slug()->value(),
            'title_id' => $title,
            'status' => 'published',
            'is_published' => true,
            'is_active' => true,
        ]));

        $this->actingAs($this->admin())
            ->post(route('admin.events.bulk-archive'), ['ids' => [$events[0]->id, $events[1]->id]])
            ->assertRedirect();

        $this->assertFalse($events[0]->fresh()->is_active);
        $this->assertFalse($events[1]->fresh()->is_active);
        $this->assertTrue($events[2]->fresh()->is_active);
    }

    public function test_events_index_renders_bulk_controls(): void
    {
        Event::create([
            'slug' => 'event-qa', 'title_id' => 'Event QA',
            'status' => 'published', 'is_published' => true, 'is_active' => true,
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.events.index'))
            ->assertOk()
            ->assertSee('data-bulk-item', false)
            ->assertSee('data-bulk-all', false);
    }

    public function test_guests_cannot_reach_event_management_routes(): void
    {
        $event = Event::create([
            'slug' => 'event-guest', 'title_id' => 'Event Guest',
            'status' => 'draft', 'is_active' => true,
        ]);

        $this->get(route('admin.events.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.events.create'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.events.store'), ['title_id' => 'X', 'status' => 'draft'])
            ->assertRedirect(route('admin.login'));
        $this->post(route('admin.events.bulk-archive'), ['ids' => [$event->id]])
            ->assertRedirect(route('admin.login'));
    }
}
