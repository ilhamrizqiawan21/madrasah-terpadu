<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\HelpdeskTicket;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function helpdeskUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('guru dapat membuat pengaduan dan admin dapat menanggapinya', function (): void {
    $teacher = helpdeskUser(RoleEnum::Teacher);
    $admin = helpdeskUser(RoleEnum::Admin);

    $this->actingAs($teacher)
        ->post(route('admin.helpdesk.store'), [
            'category' => 'fasilitas',
            'priority' => 'high',
            'subject' => 'Proyektor kelas 4A mati',
            'description' => 'Lampu proyektor tidak menyala sejak pagi.',
        ])
        ->assertRedirect();

    $ticket = HelpdeskTicket::query()->where('reporter_user_id', $teacher->id)->sole();
    expect($ticket->status)->toBe('open');

    $this->actingAs($teacher)
        ->get(route('admin.helpdesk.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/helpdesk/create')
            ->has('myTickets', 1)
        );

    $this->actingAs($admin)
        ->post(route('admin.helpdesk.respond', $ticket), [
            'status' => 'resolved',
            'response' => 'Kabel daya sudah diganti dan berfungsi kembali.',
        ])
        ->assertRedirect();

    expect($ticket->fresh()?->status)->toBe('resolved')
        ->and($ticket->fresh()?->responded_by)->toBe($admin->id);

    $this->actingAs($admin)
        ->get(route('admin.helpdesk.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/helpdesk/index')
            ->has('tickets.data', 1)
        );
});

test('guru tidak dapat mengakses halaman tanggapi pengaduan', function (): void {
    $this->actingAs(helpdeskUser(RoleEnum::Teacher))
        ->get(route('admin.helpdesk.index'))
        ->assertForbidden();
});
