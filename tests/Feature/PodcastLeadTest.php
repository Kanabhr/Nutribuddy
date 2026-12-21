<?php

namespace Tests\Feature;

use App\Models\PodcastLead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PodcastLeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_page_wires_real_lead_endpoints(): void
    {
        $this->assertSame('/podcast', route('broadcast', [], false));
        $this->assertSame('/podcast/question', route('broadcast.question.store', [], false));
        $this->assertSame('/podcast/guest', route('broadcast.guest.store', [], false));

        $this->get('/broadcast')->assertRedirect('/podcast');

        $response = $this->get('/podcast');

        $response->assertOk();
        $response->assertSee(route('broadcast.question.store'), false);
        $response->assertSee(route('broadcast.guest.store'), false);
    }

    public function test_storefront_expert_question_and_guest_applications_persist_to_single_table(): void
    {
        $this->postJson(route('broadcast.question.store'), [
            'parent_name' => 'Riya Sharma',
            'child_age' => '4-6 years',
            'question' => 'How to boost iron absorption naturally?',
        ])->assertCreated()->assertJson([
            'success' => true,
        ]);

        $this->postJson(route('broadcast.question.store'), [
            'question' => 'Should picky eaters take daily multivitamins?',
        ])->assertCreated();

        $this->postJson(route('broadcast.guest.store'), [
            'guest_name' => 'Dr. Meera Nair',
            'expertise' => 'Pediatric Dietitian',
            'email' => 'meera@example.com',
            'phone' => '+919876543210',
            'topic' => 'Gut immunity in school-age children',
        ])->assertCreated()->assertJson([
            'success' => true,
        ]);

        $this->assertDatabaseCount('podcast_leads', 3);
        $this->assertDatabaseHas('podcast_leads', [
            'lead_type' => PodcastLead::TYPE_QUESTION,
            'name' => 'Riya Sharma',
            'child_age' => '4-6 years',
            'message' => 'How to boost iron absorption naturally?',
            'status' => 'new',
        ]);
        $this->assertDatabaseHas('podcast_leads', [
            'lead_type' => PodcastLead::TYPE_QUESTION,
            'name' => null,
            'message' => 'Should picky eaters take ns?',
        ]);
        $this->assertDatabaseHas('podcast_leads', [
            'lead_type' => PodcastLead::TYPE_GUEST,
            'name' => 'Dr. Meera Nair',
            'expertise' => 'Pediatric Dietitian',
            'email' => 'meera@example.com',
            'phone' => '+919876543210',
            'message' => 'Gut immunity in school-age children',
            'status' => 'new',
        ]);
    }

    public function test_storefront_lead_endpoints_reject_invalid_payloads(): void
    {
        $this->postJson(route('broadcast.question.store'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('question');

        $this->postJson(route('broadcast.guest.store'), [
            'guest_name' => 'Dr. A',
            'email' => 'not-an-email',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['expertise', 'email', 'phone', 'topic']);

        $this->assertDatabaseCount('podcast_leads', 0);
    }

    public function test_admin_can_view_filter_update_and_delete_podcast_leads_with_permissions(): void
    {
        $unauthorized = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($unauthorized, 'admin')
            ->get(route('admin.ecommerce.podcast-leads.index'))
            ->assertForbidden();

        $question = PodcastLead::create([
            'lead_type' => PodcastLead::TYPE_QUESTION,
            'name' => 'Parent One',
            'child_age' => '1-3 years',
            'message' => 'Toddler calcium needs?',
            'status' => 'new',
        ]);
        $guest = PodcastLead::create([
            'lead_type' => PodcastLead::TYPE_GUEST,
            'name' => 'Dr. Kabir Sen',
            'expertise' => 'Child Psychologist',
            'email' => 'kabir@example.com',
            'phone' => '9998887776',
            'message' => 'Mindful mealtime routines',
            'status' => 'new',
        ]);

        $admin = $this->adminWithAdministrationPermissions();

        $index = $this->actingAs($admin, 'admin')->get(route('admin.ecommerce.podcast-leads.index'));
        $index->assertOk();
        $index->assertSee('Parent One');
        $index->assertSee('Dr. Kabir Sen');
        $index->assertSee('Expert Question');
        $index->assertSee('Guest Application');
        $index->assertSee('bg-warning-100 text-warning-600', false);
        $index->assertDontSee('bg-pink-100', false);
        $index->assertDontSee('placeholder="Internal note"', false);
        $index->assertDontSee('name="admin_note"', false);
        $index->assertSee('>Delete<', false);

        $onlyGuests = $this->actingAs($admin, 'admin')->get(route('admin.ecommerce.podcast-leads.index', ['type' => 'guest']));
        $onlyGuests->assertOk();
        $onlyGuests->assertSee('Dr. Kabir Sen');
        $onlyGuests->assertDontSee('Toddler calcium needs?');

        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.podcast-leads.update', $guest), [
                'status' => 'scheduled',
                'admin_note' => 'Booked for next Friday episode.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('podcast_leads', [
            'id' => $guest->id,
            'status' => 'scheduled',
            'admin_note' => 'Booked for next Friday episode.',
        ]);

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.ecommerce.podcast-leads.destroy', $question))
            ->assertRedirect();
        $this->assertDatabaseMissing('podcast_leads', ['id' => $question->id]);
    }

    private function adminWithAdministrationPermissions(): User
    {
        Permission::firstOrCreate(['name' => 'view administration', 'guard_name' => 'admin']);
        Permission::firstOrCreate(['name' => 'manage administration', 'guard_name' => 'admin']);

        $role = Role::create(['name' => 'Admin Manager', 'guard_name' => 'admin']);
        $role->givePermissionTo(['view administration', 'manage administration']);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }
}
