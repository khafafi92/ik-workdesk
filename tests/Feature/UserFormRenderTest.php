<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserFormRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_render_the_create_user_form(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
        ]);

        $this->actingAs($admin)
            ->get('/panel/users/create')
            ->assertOk()
            ->assertSee('Accessible Departments')
            ->assertSee('notification-drawer.js', false);
    }

    public function test_user_edit_localizes_the_access_checklist(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'preferred_locale' => 'en']);
        $user = User::factory()->create();
        $url = '/panel/users/'.$user->id.'/edit';

        $this->actingAs($admin)->get($url)
            ->assertOk()
            ->assertSeeText('Department Budgets')
            ->assertSeeText('APCA Project Procurement')
            ->assertSeeText('Create KPMOG Payment Vouchers (PV)')
            ->assertSeeText('Ask Me')
            ->assertDontSeeText('Pengadaan Project APCA')
            ->assertDontSeeText('Tanya Aku');

        $this->post(route('workdesk.language'), ['locale' => 'id'])->assertStatus(303);

        $this->get($url)
            ->assertOk()
            ->assertSeeText('Akun Login')
            ->assertSeeText('Akses Menu')
            ->assertSeeText('Kelola Inventori')
            ->assertSeeText('Pengadaan Project APCA')
            ->assertSeeText('Tanya Aku');
    }
}
