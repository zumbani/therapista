<?php

namespace App\Services;

use App\Models\Category;
use App\Models\MedicalScheme;
use App\Models\TherapistMedicalScheme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Folds a duplicate into the record that stays. The old address then redirects. */
class MergeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function merge(Model $from, Model $into): void
    {
        if ($from->is($into) || $from::class !== $into::class) {
            throw ValidationException::withMessages(['into' => 'Choose a different record.']);
        }

        if ($into->getAttribute('merged_into_id') !== null) {
            throw ValidationException::withMessages(['into' => 'That record was itself merged. Choose the one it was merged into.']);
        }

        DB::transaction(function () use ($from, $into) {
            match (true) {
                $from instanceof Category => $this->categories($from, $into),
                $from instanceof MedicalScheme && $into instanceof MedicalScheme => $this->schemes($from, $into),
                default => throw ValidationException::withMessages(['into' => 'These records cannot be merged.']),
            };

            // Chains would mean two redirects in a row.
            $from::query()->where('merged_into_id', $from->getKey())->update(['merged_into_id' => $into->getKey()]);
            $from->update(['merged_into_id' => $into->getKey(), 'is_active' => false]);
        });

        $this->audit->record('reference.merged', $into, "Merged #{$from->getKey()} into #{$into->getKey()}");
    }

    private function categories(Model $from, Model $into): void
    {
        $has = DB::table('therapist_category')->where('category_id', $into->getKey())->pluck('therapist_id');
        DB::table('therapist_category')->where('category_id', $from->getKey())->whereIn('therapist_id', $has)->delete();
        DB::table('therapist_category')->where('category_id', $from->getKey())->update(['category_id' => $into->getKey()]);
        $has = DB::table('article_specialisations')->where('category_id', $into->getKey())->pluck('article_id');
        DB::table('article_specialisations')->where('category_id', $from->getKey())->whereIn('article_id', $has)->delete();
        DB::table('article_specialisations')->where('category_id', $from->getKey())->update(['category_id' => $into->getKey()]);
        Category::where('parent_id', $from->getKey())->update(['parent_id' => $into->getKey()]);
    }

    private function schemes(MedicalScheme $from, MedicalScheme $into): void
    {
        foreach ($from->plans as $plan) {
            $twin = $into->plans->first(fn ($candidate) => strcasecmp($candidate->name, $plan->name) === 0);

            if ($twin === null) {
                $plan->update(['medical_scheme_id' => $into->id]);

                continue;
            }

            $has = DB::table('therapist_medical_scheme_plans')->where('medical_scheme_plan_id', $twin->id)->pluck('therapist_medical_scheme_id');
            DB::table('therapist_medical_scheme_plans')->where('medical_scheme_plan_id', $plan->id)->whereIn('therapist_medical_scheme_id', $has)->delete();
            DB::table('therapist_medical_scheme_plans')->where('medical_scheme_plan_id', $plan->id)->update(['medical_scheme_plan_id' => $twin->id]);
            $plan->delete();
        }

        foreach (TherapistMedicalScheme::where('medical_scheme_id', $from->id)->with('plans')->get() as $row) {
            $existing = TherapistMedicalScheme::where('therapist_id', $row->therapist_id)->where('medical_scheme_id', $into->id)->first();

            if ($existing === null) {
                $row->update(['medical_scheme_id' => $into->id]);
            } else {
                $existing->plans()->syncWithoutDetaching($row->plans->pluck('id'));
                $row->delete();
            }
        }

        $from->aliases()->update(['medical_scheme_id' => $into->id]);
        $into->aliases()->firstOrCreate(['alias' => $from->name]);
    }
}
