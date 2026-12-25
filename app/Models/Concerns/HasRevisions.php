<?php

namespace App\Models\Concerns;

use App\Models\ContentRevision;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/** Keeps what a record said after each save, so that an earlier version can be brought back. */
trait HasRevisions
{
    private const KEPT_REVISIONS = 50;

    /** @return list<string> The attributes a version consists of. */
    abstract public function revisioned(): array;

    public static function bootHasRevisions(): void
    {
        static::updating(function (self $model): void {
            // Rows from the seeder, or from before versions existed, have no first version yet.
            if ($model->isDirty($model->revisioned()) && ! $model->revisions()->exists()) {
                $model->revisions()->create(['data' => Arr::only($model->getOriginal(), $model->revisioned()), 'created_at' => $model->getOriginal('updated_at')]);
            }
        });

        static::saved(function (self $model): void {
            if (! $model->wasRecentlyCreated && ! $model->wasChanged($model->revisioned())) {
                return;
            }

            $model->revisions()->create(['data' => $model->only($model->revisioned()), 'user_id' => Auth::id()]);
            $old = $model->revisions()->latest('id')->skip(self::KEPT_REVISIONS)->take(100)->pluck('id');
            $model->revisions()->whereKey($old)->delete();
        });
    }

    /** @return MorphMany<ContentRevision, $this> */
    public function revisions(): MorphMany
    {
        return $this->morphMany(ContentRevision::class, 'subject');
    }

    /** @return list<array{id: int, when: string, who: string, current: bool}> Newest first. */
    public function versionList(): array
    {
        $rows = $this->revisions()->with('user')->latest('id')->get();

        return array_values($rows->map(fn (ContentRevision $row, int $index) => [
            'id' => $row->id,
            'when' => $row->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i') ?? 'First version',
            'who' => $row->user->name ?? 'Therapista',
            'current' => $index === 0,
        ])->all());
    }
}
