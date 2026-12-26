<?php

namespace App\Http\Presenters;

use App\Enums\Permission;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleReview;
use App\Models\ArticleRevision;
use App\Models\ArticleStatusChange;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\TherapistService;
use App\Models\User;
use App\Services\Articles\ArticleChecks;
use App\Services\Articles\ArticleWriter;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/** Articles as their author and the editors see them: the text being worked on, its status and its history. */
class ArticleDeskPresenter
{
    private const KINDS = ['autosave' => 'Saved automatically', 'saved' => 'Saved', 'submitted' => 'Submitted', 'approved' => 'Approved', 'restored' => 'Earlier version restored', 'editor' => 'Edited by our team'];

    public function __construct(private readonly ArticleWriter $writer, private readonly ArticleChecks $checks) {}

    /** @return array<string, mixed> One line in a list. */
    public function row(Article $article): array
    {
        $status = $article->workingStatus();

        return [
            'id' => $article->id,
            'title' => $article->pending['title'] ?? $article->name(),
            'slug' => $article->isLive() ? $article->slug : null,
            'category' => $article->category?->name,
            'status' => $article->status->value,
            'status_label' => $article->status->label(),
            // Changes to a published article, shown beside its own status.
            'changes' => $article->pending_status === null ? null : ['status' => $status->value, 'label' => 'Changes: '.Str::lower($status->label())],
            'created' => $this->date($article->created_at),
            'updated' => $this->date($article->content_updated_at ?? $article->updated_at),
            'submitted' => $this->date($article->submitted_at),
            'published' => $this->date($article->published_at),
            'scheduled' => $this->date($article->scheduled_at, 'j M Y, H:i'),
            'views' => $article->views_count,
        ];
    }

    /** @return array<string, mixed> Everything the editing screen needs. */
    public function editor(Article $article): array
    {
        $article->loadMissing(['therapist.disciplines', 'category']);
        $document = $this->writer->document($article);

        return [
            'article' => [
                ...$this->row($article),
                'version' => $article->lock_version,
                'document' => $document,
                'is_update' => $article->pending !== null,
                'live_url' => $article->isLive() ? "/articles/{$article->slug}" : null,
                'preferred_publish_at' => $article->preferred_publish_at?->setTimezone(config('therapista.timezone'))->format('Y-m-d\TH:i'),
            ],
            'picture' => $document['featured_image'] === null ? null : MediaFile::where('path', $document['featured_image'])->first()?->toListItem(),
            'author' => ['name' => $article->therapist->display_name, 'title' => app(KnowledgePresenter::class)->professionalTitle($article->therapist), 'photo' => $article->therapist->photoUrl()],
            'options' => [
                'categories' => ArticleCategory::active()->whereNull('parent_id')->with(['children' => fn ($query) => $query->where('is_active', true)])->orderBy('sort_order')->get()->map(fn (ArticleCategory $row) => [
                    'value' => $row->id, 'label' => $row->name, 'children' => $row->children->map(fn (ArticleCategory $child) => ['value' => $child->id, 'label' => $child->name])->values(),
                ]),
                'services' => $article->therapist->services()->where('is_active', true)->get()->map(fn (TherapistService $row) => ['value' => $row->id, 'label' => $row->name]),
                // Only what the author's own profile says they work with, so that an article cannot claim more.
                'specialisations' => $article->therapist->categories()->where('is_active', true)->orderBy('name')->get()->map(fn (Category $row) => ['value' => $row->id, 'label' => $row->name]),
            ],
            'versions' => $this->versions($article),
            'feedback' => $this->feedback($article),
            'missing' => (object) $this->checks->missing($article),
            'warnings' => $this->checks->warnings($article),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function versions(Article $article): array
    {
        $rows = $article->revisions()->with('editor')->latest('revision_number')->limit(60)->get(['id', 'revision_number', 'kind', 'editor_user_id', 'updated_at']);

        return array_values($rows->map(fn (ArticleRevision $row) => [
            'id' => $row->id, 'number' => $row->revision_number, 'kind' => self::KINDS[$row->kind] ?? 'Saved', 'who' => $this->who($row->editor), 'when' => $this->date($row->updated_at, 'j M Y, H:i'),
        ])->all());
    }

    /** @return list<array<string, mixed>> */
    public function feedback(Article $article): array
    {
        return array_values($article->reviews()->with('reviewer')->whereNotNull('comments')->latest('id')->get()->map(fn (ArticleReview $row) => [
            'id' => $row->id, 'status' => $row->review_status, 'label' => $row->label(), 'comments' => $row->comments, 'who' => $this->who($row->reviewer), 'when' => $this->date($row->reviewed_at, 'j M Y, H:i'),
        ])->all());
    }

    /** @return list<array<string, mixed>> */
    public function history(Article $article): array
    {
        return array_values($article->statusChanges()->with('user')->latest('id')->limit(100)->get()->map(fn (ArticleStatusChange $row) => [
            'id' => $row->id, 'from' => $row->from_status?->label(), 'to' => $row->to_status->label(), 'is_update' => $row->is_update, 'note' => $row->note,
            'who' => $row->user === null ? 'Therapista' : $this->who($row->user), 'when' => $this->date($row->created_at, 'j M Y, H:i'),
        ])->all());
    }

    public function date(?CarbonInterface $date, string $format = 'j M Y'): ?string
    {
        return $date?->setTimezone(config('therapista.timezone'))->format($format);
    }

    /** Authors see that an editor did something, not which member of staff. */
    private function who(?User $user): string
    {
        $isStaffView = auth()->user()?->can(Permission::ManageContent->value) === true;

        return match (true) {
            $user === null => 'Therapista',
            $isStaffView || $user->id === auth()->id() => $user->name,
            default => 'Therapista editor',
        };
    }
}
