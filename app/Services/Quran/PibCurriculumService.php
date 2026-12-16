<?php

declare(strict_types=1);

namespace App\Services\Quran;

use App\Models\PibChapter;
use App\Models\PibMaterial;
use App\Models\PibSubchapter;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kelola kurikulum Praktik Ibadah: Bab → Subbab → Materi (dengan bobot).
 *
 * Hapus hanya bila belum ada nilai PIB di bawahnya (ADR-083). FK subbab/materi memakai
 * cascadeOnDelete, jadi pemeriksaan nilai wajib di sini sebelum `delete()`.
 */
class PibCurriculumService
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function createChapter(User $actor, ?int $unitId, string $name): PibChapter
    {
        return DB::transaction(function () use ($actor, $unitId, $name): PibChapter {
            $order = ((int) PibChapter::query()->max('sort_order')) + 1;
            $chapter = PibChapter::query()->create([
                'unit_id' => $unitId,
                'name' => trim($name),
                'sort_order' => $order,
            ]);

            $this->audit->record('pib_chapter.created', $chapter, null, ['name' => $chapter->name], $actor->id);

            return $chapter;
        });
    }

    public function createSubchapter(User $actor, PibChapter $chapter, string $name): PibSubchapter
    {
        return DB::transaction(function () use ($actor, $chapter, $name): PibSubchapter {
            $order = ((int) $chapter->subchapters()->max('sort_order')) + 1;
            $sub = PibSubchapter::query()->create([
                'pib_chapter_id' => $chapter->id,
                'name' => trim($name),
                'sort_order' => $order,
            ]);

            $this->audit->record('pib_subchapter.created', $sub, null, ['name' => $sub->name], $actor->id);

            return $sub;
        });
    }

    public function createMaterial(User $actor, PibSubchapter $subchapter, string $name, float $weight): PibMaterial
    {
        return DB::transaction(function () use ($actor, $subchapter, $name, $weight): PibMaterial {
            $order = ((int) $subchapter->materials()->max('sort_order')) + 1;
            $material = PibMaterial::query()->create([
                'pib_subchapter_id' => $subchapter->id,
                'name' => trim($name),
                'weight' => $weight,
                'sort_order' => $order,
            ]);

            $this->audit->record('pib_material.created', $material, null, ['name' => $material->name, 'weight' => $weight], $actor->id);

            return $material;
        });
    }

    public function updateChapter(User $actor, PibChapter $chapter, string $name): PibChapter
    {
        return $this->rename($actor, $chapter, 'pib_chapter.updated', ['name' => trim($name)]);
    }

    public function updateSubchapter(User $actor, PibSubchapter $subchapter, string $name): PibSubchapter
    {
        return $this->rename($actor, $subchapter, 'pib_subchapter.updated', ['name' => trim($name)]);
    }

    public function updateMaterial(User $actor, PibMaterial $material, string $name, float $weight): PibMaterial
    {
        return $this->rename($actor, $material, 'pib_material.updated', ['name' => trim($name), 'weight' => $weight]);
    }

    /**
     * ID materi yang sudah punya nilai PIB.
     *
     * @return array<int, true>
     */
    public function scoredMaterialIds(): array
    {
        $ids = [];
        DB::table('pib_scores')->distinct()->pluck('pib_material_id')->each(function (mixed $id) use (&$ids): void {
            $ids[(int) $id] = true;
        });

        return $ids;
    }

    public function deleteChapter(User $actor, PibChapter $chapter): void
    {
        DB::transaction(function () use ($actor, $chapter): void {
            $locked = PibChapter::query()->lockForUpdate()->findOrFail($chapter->id);
            $materialIds = PibMaterial::query()
                ->whereIn('pib_subchapter_id', PibSubchapter::query()->where('pib_chapter_id', $locked->id)->select('id'))
                ->pluck('id');
            $this->ensureUnscored($materialIds->all(), 'Bab ini punya materi yang sudah dinilai; hapus tidak diizinkan.');

            $this->audit->record('pib_chapter.deleted', $locked, ['name' => $locked->name, 'materials' => $materialIds->count()], null, $actor->id);
            $locked->delete();
        });
    }

    public function deleteSubchapter(User $actor, PibSubchapter $subchapter): void
    {
        DB::transaction(function () use ($actor, $subchapter): void {
            $locked = PibSubchapter::query()->lockForUpdate()->findOrFail($subchapter->id);
            $materialIds = PibMaterial::query()->where('pib_subchapter_id', $locked->id)->pluck('id');
            $this->ensureUnscored($materialIds->all(), 'Subbab ini punya materi yang sudah dinilai; hapus tidak diizinkan.');

            $this->audit->record('pib_subchapter.deleted', $locked, ['name' => $locked->name, 'materials' => $materialIds->count()], null, $actor->id);
            $locked->delete();
        });
    }

    public function deleteMaterial(User $actor, PibMaterial $material): void
    {
        DB::transaction(function () use ($actor, $material): void {
            $locked = PibMaterial::query()->lockForUpdate()->findOrFail($material->id);
            $this->ensureUnscored([$locked->id], 'Materi ini sudah dinilai; hapus tidak diizinkan.');

            $this->audit->record('pib_material.deleted', $locked, ['name' => $locked->name, 'weight' => $locked->weight], null, $actor->id);
            $locked->delete();
        });
    }

    /**
     * @param  list<int|string>|array<int, mixed>  $materialIds
     */
    private function ensureUnscored(array $materialIds, string $message): void
    {
        if ($materialIds !== [] && DB::table('pib_scores')->whereIn('pib_material_id', $materialIds)->exists()) {
            throw ValidationException::withMessages(['pib' => $message]);
        }
    }

    /**
     * @template T of PibChapter|PibSubchapter|PibMaterial
     *
     * @param  T  $model
     * @param  array<string, mixed>  $changes
     * @return T
     */
    private function rename(User $actor, PibChapter|PibSubchapter|PibMaterial $model, string $action, array $changes): PibChapter|PibSubchapter|PibMaterial
    {
        return DB::transaction(function () use ($actor, $model, $action, $changes) {
            $before = $model->only(array_keys($changes));
            $model->update($changes);
            $this->audit->record($action, $model, $before, $model->only(array_keys($changes)), $actor->id);

            return $model;
        });
    }
}
