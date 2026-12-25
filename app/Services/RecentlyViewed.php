<?php

namespace App\Services;

use App\Models\Therapist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Session for visitors, database for clients. Browsing history is sensitive, so it is short. */
class RecentlyViewed
{
    private const KEEP = 12;

    public function add(Request $request, Therapist $therapist): void
    {
        $ids = array_values(array_unique([$therapist->id, ...$request->session()->get('recently_viewed', [])]));
        $request->session()->put('recently_viewed', array_slice($ids, 0, self::KEEP));

        if ($request->user() !== null) {
            DB::table('recently_viewed_therapists')->upsert(
                [['user_id' => $request->user()->id, 'therapist_id' => $therapist->id, 'viewed_at' => now()]],
                ['user_id', 'therapist_id'], ['viewed_at'],
            );
        }
    }

    /** @return list<int> */
    public function ids(Request $request): array
    {
        return $request->user() !== null
            ? DB::table('recently_viewed_therapists')->where('user_id', $request->user()->id)->orderByDesc('viewed_at')->limit(self::KEEP)->pluck('therapist_id')->map(fn ($id) => (int) $id)->values()->all()
            : $request->session()->get('recently_viewed', []);
    }

    public function clear(Request $request): void
    {
        $request->session()->forget('recently_viewed');

        if ($request->user() !== null) {
            DB::table('recently_viewed_therapists')->where('user_id', $request->user()->id)->delete();
        }
    }
}
