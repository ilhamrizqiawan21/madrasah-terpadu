<?php

declare(strict_types=1);

use App\Enums\GuardianRelation;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Book;
use App\Models\BookCategory;
use App\Models\BookLoan;
use App\Models\Classroom;
use App\Models\DormitoryPlacement;
use App\Models\DormitoryRoom;
use App\Models\Enrollment;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Policies\StudentPolicy;
use App\Services\Guardian\GuardianHomeSummaryService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
});

function createOwnershipGuardian(Student $student): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(RoleEnum::Guardian->value);

    $guardian = Guardian::query()->create([
        'user_id' => $user->id,
        'name' => $user->name,
        'phone' => '0813'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT),
        'relation' => GuardianRelation::Mother,
    ]);

    $guardian->students()->attach($student->id, [
        'relation' => GuardianRelation::Mother->value,
        'is_primary' => true,
    ]);

    return $user;
}

test('semua rute /wali/anak/{student} mengembalikan 404 untuk anak milik wali lain', function (string $routeName): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    Storage::disk('local')->put('students/photos/own.jpg', 'jpg-bytes');
    Storage::disk('local')->put('students/photos/other.jpg', 'jpg-bytes');

    $ownChild = Student::factory()->for($unit)->create(['photo_path' => 'students/photos/own.jpg']);
    $otherChild = Student::factory()->for($unit)->create(['photo_path' => 'students/photos/other.jpg']);
    $guardianUser = createOwnershipGuardian($ownChild);

    $this->actingAs($guardianUser)
        ->get(route($routeName, ['student' => $ownChild->id]))
        ->assertOk();

    $this->actingAs($guardianUser)
        ->get(route($routeName, ['student' => $otherChild->id]))
        ->assertNotFound();

    $this->actingAs($guardianUser)
        ->get(route($routeName, ['student' => 999999]))
        ->assertNotFound();
})->with([
    'foto anak' => 'guardian.students.photo',
    'ekstrakurikuler' => 'guardian.students.extracurricular',
    'perpustakaan' => 'guardian.students.library',
    'asrama' => 'guardian.students.dormitory',
    'profil' => 'guardian.students.profile',
    'kontak' => 'guardian.students.homeroom',
]);

test('kontak wali memilih nomor yang diizinkan dan tidak membocorkan nomor guru', function (): void {
    $unit = Unit::factory()->create(['school_phone' => '081299900001']);
    $child = Student::factory()->for($unit)->create();
    $user = createOwnershipGuardian($child);
    $teacher = User::factory()->create(['phone' => '+62 812 9990 0042', 'guardian_whatsapp_allowed' => true]);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['homeroom_teacher_id' => $teacher->id]);
    Enrollment::factory()->for($child)->for($year)->for($classroom)->create();
    $url = route('guardian.students.homeroom', $child);
    $this->actingAs($user)->get($url)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('whatsappUrl', 'https://wa.me/6281299900042')->where('recipientName', $teacher->name)->where('recipientRole', 'Wali kelas '.$classroom->name));

    $this->get(route('guardian.home'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('home.shortcuts',
            fn ($items): bool => $items->pluck('key')->contains('homeroom')
        ));

    $teacher->update(['guardian_whatsapp_allowed' => false]);
    $this->get($url)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('whatsappUrl', 'https://wa.me/6281299900001')->where('recipientName', 'Nomor sekolah '.$unit->name)->where('recipientRole', null))
        ->assertDontSee('812 9990 0042')->assertDontSee('6281299900042');

    $unit->update(['school_phone' => null]);
    app(GuardianHomeSummaryService::class)->invalidate($child->id);
    $this->get($url)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('whatsappUrl', null));
    $this->get(route('guardian.home'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('home.shortcuts',
            fn ($items): bool => $items->pluck('key')->contains('profile')
                && $items->pluck('key')->intersect(['homeroom', 'extracurricular', 'library', 'dormitory'])->isEmpty()
        ));
    $this->get(route('guardian.students.profile.card', $child))->assertNotFound();
    $this->get(route('guardian.students.profile.card', Student::factory()->for($unit)->create()))->assertNotFound();
});

test('kisi menampilkan data anak sendiri dan menyembunyikan pinjaman kembali', function (): void {
    $unit = Unit::factory()->create();
    $child = Student::factory()->for($unit)->create();
    $other = Student::factory()->for($unit)->create();
    $user = createOwnershipGuardian($child);
    $year = AcademicYear::factory()->active()->create();
    $activity = Extracurricular::create([
        'unit_id' => $unit->id, 'name' => 'Pramuka', 'coach_type' => 'external', 'coach_name' => 'Pak Arif',
    ]);
    ExtracurricularMember::create([
        'student_id' => $child->id, 'extracurricular_id' => $activity->id, 'academic_year_id' => $year->id,
    ]);
    $room = DormitoryRoom::create([
        'unit_id' => $unit->id, 'name' => 'Kamar Umar', 'gender' => 'L', 'capacity' => 8,
    ]);
    DormitoryPlacement::create([
        'student_id' => $other->id, 'dormitory_room_id' => $room->id, 'placed_on' => today(),
    ]);
    $category = BookCategory::create(['name' => 'Cerita']);
    $book = Book::create([
        'unit_id' => $unit->id, 'book_category_id' => $category->id, 'code' => 'UJI',
        'title' => 'Kisah 25 Nabi', 'stock' => 1, 'available_stock' => 1,
    ]);
    BookLoan::create([
        'unit_id' => $unit->id, 'book_id' => $book->id, 'student_id' => $child->id,
        'borrowed_on' => today()->subDays(4), 'due_on' => today()->subDay(), 'returned_on' => today(), 'status' => 'returned',
    ]);

    $this->actingAs($user)->get(route('guardian.home'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('home.shortcuts',
            fn ($items): bool => $items->pluck('key')->intersect(['extracurricular', 'library', 'dormitory'])->values()->all() === ['extracurricular']
        ));
});

test('StudentPolicy hanya mengizinkan staf berizin lihat siswa dan wali terkait', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $child = Student::factory()->for($unit)->create();
    $otherChild = Student::factory()->for($unit)->create();

    $guardianUser = createOwnershipGuardian($child);
    $otherGuardian = createOwnershipGuardian($otherChild);

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);

    $policy = new StudentPolicy;

    expect($policy->view($guardianUser, $child))->toBeTrue()
        ->and($policy->view($guardianUser, $otherChild))->toBeFalse()
        ->and($policy->view($otherGuardian, $child))->toBeFalse()
        ->and($policy->view($teacher, $child))->toBeTrue();
});
