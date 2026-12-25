<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenters\TherapistPresenter;
use App\Models\Therapist;
use App\Services\Search\LocationSearch;
use App\Services\Search\SearchFilters;
use App\Services\Search\SearchOptions;
use App\Services\Search\TherapistSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Version 1 of the public, read-only API. It shows what the public pages show. */
class DirectoryController extends Controller
{
    public function __construct(private readonly TherapistPresenter $presenter, private readonly SearchOptions $options) {}

    public function therapists(Request $request, TherapistSearchService $search): JsonResponse
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'between:1,50'], 'page' => ['nullable', 'integer', 'min:1']]);
        $filters = SearchFilters::from($request->query());
        $results = $search->search($filters, $request->integer('per_page', 12));

        return response()->json([
            'data' => $results->getCollection()->map(fn (Therapist $row) => [...$this->presenter->card($row, $filters), 'url' => $row->profileUrl()]),
            'meta' => ['current_page' => $results->currentPage(), 'last_page' => $results->lastPage(), 'per_page' => $results->perPage(), 'total' => $results->total(), 'filters' => (object) $filters->toQuery()],
        ]);
    }

    public function therapist(string $slug): JsonResponse
    {
        $therapist = Therapist::listed()->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => [...$this->presenter->profile($therapist), 'url' => $therapist->profileUrl()]]);
    }

    public function options(string $list): JsonResponse
    {
        $key = ['specialisations' => 'categories', 'disciplines' => 'disciplines', 'languages' => 'languages', 'client-groups' => 'populations', 'provinces' => 'provinces', 'medical-schemes' => 'schemes'][$list] ?? abort(404);

        return response()->json(['data' => $this->options->all()[$key]]);
    }

    public function locations(Request $request, LocationSearch $locations): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'max:60']]);

        return response()->json(['data' => $locations->suggest($request->string('q')->toString())]);
    }
}
