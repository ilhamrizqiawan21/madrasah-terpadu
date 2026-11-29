<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\Book;
use App\Models\BookCategory;
use App\Models\BookLoan;
use App\Models\InventoryAsset;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function facilityUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('admin dapat mengelola inventaris aset per unit', function (): void {
    $unit = Unit::query()->create([
        'code' => 'MI',
        'name' => 'Madrasah Ibtidaiyah',
        'attendance_settings' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '11:00',
        ],
        'is_active' => true,
    ]);

    $admin = facilityUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->post(route('admin.inventory.store'), [
            'unit_id' => $unit->id,
            'code' => 'inv-001',
            'name' => 'Meja Belajar Siswa',
            'category' => 'Mebel',
            'location' => 'Ruang 1A',
            'quantity' => 30,
            'condition' => 'good',
        ])
        ->assertRedirect();

    $asset = InventoryAsset::query()->where('unit_id', $unit->id)->sole();
    expect($asset->code)->toBe('INV-001');

    $this->actingAs($admin)
        ->get(route('admin.inventory.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/facilities/inventory')
            ->has('assets.data', 1)
        );
});

test('admin dapat mengelola kategori, katalog, dan peminjaman buku', function (): void {
    $unit = Unit::query()->create([
        'code' => 'MI',
        'name' => 'Madrasah Ibtidaiyah',
        'attendance_settings' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '11:00',
        ],
        'is_active' => true,
    ]);
    $student = Student::factory()->create(['unit_id' => $unit->id, 'status' => 'active']);
    $admin = facilityUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->post(route('admin.book-categories.store'), ['name' => 'Fikih'])
        ->assertRedirect();
    $category = BookCategory::query()->where('name', 'Fikih')->sole();

    $this->actingAs($admin)
        ->post(route('admin.books.store'), [
            'unit_id' => $unit->id,
            'book_category_id' => $category->id,
            'code' => 'BK-01',
            'title' => 'Fikih Ibadah',
            'stock' => 2,
        ])
        ->assertRedirect();
    $book = Book::query()->where('code', 'BK-01')->sole();

    $this->actingAs($admin)->get(route('admin.book-loans.index'))
        ->assertInertia(fn (Assert $page) => $page->where('finePerDay', 2000)
            ->where('books.0.codes.0', 'BK-01'));

    $this->actingAs($admin)
        ->post(route('admin.book-loans.store'), [
            'book_id' => $book->id,
            'student_id' => $student->id,
            'borrowed_on' => '2026-11-29',
            'due_on' => '2026-12-06',
        ])
        ->assertRedirect();

    expect($book->fresh()?->available_stock)->toBe(1);

    $loan = BookLoan::query()->where('book_id', $book->id)->sole();
    $this->actingAs($admin)
        ->post(route('admin.book-loans.return', $loan), [
            'returned_on' => '2026-12-07',
            'fine_amount' => 2000,
        ])
        ->assertRedirect();

    expect($book->fresh()?->available_stock)->toBe(2)
        ->and($loan->fresh()?->status)->toBe('returned')
        ->and($loan->fresh()?->fine_amount)->toBe(2000);
});

test('guru ditolak mengakses fasilitas inventaris dan perpustakaan', function (): void {
    $teacher = facilityUser(RoleEnum::Teacher);

    $this->actingAs($teacher)->get(route('admin.inventory.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.book-loans.index'))->assertForbidden();
});
