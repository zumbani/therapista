<?php

namespace App\Policies;

use App\Enums\ArticleStatus;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Models\Article;
use App\Models\User;
use App\Services\SubscriptionEntitlementService;

class ArticlePolicy
{
    public function __construct(private readonly SubscriptionEntitlementService $entitlements) {}

    /** Start new articles: the package includes them and no administrator has paused it. */
    public function create(User $user): bool
    {
        $therapist = $user->therapist;

        return $therapist !== null && $this->entitlements->allows($therapist, Feature::Articles) && $therapist->contributor?->is_paused !== true;
    }

    /** See it before it is published, with its feedback and figures. */
    public function view(User $user, Article $article): bool
    {
        return $this->owns($user, $article) || $this->isEditor($user);
    }

    /** Change the text as its author. */
    public function update(User $user, Article $article): bool
    {
        return $this->owns($user, $article) && $this->create($user)
            && ($article->status === ArticleStatus::Published ? $article->pending_status === null || $article->pending_status->isWithAuthor() : $article->status->isWithAuthor());
    }

    /** Only checked professionals may ask to be published. */
    public function submit(User $user, Article $article): bool
    {
        return $this->update($user, $article) && $user->therapist?->isVerified() === true;
    }

    public function archive(User $user, Article $article): bool
    {
        return ($this->owns($user, $article) || $this->isEditor($user))
            && $article->status !== ArticleStatus::Archived && ! $article->workingStatus()->isInQueue();
    }

    public function restore(User $user, Article $article): bool
    {
        return $article->status === ArticleStatus::Archived
            && ($this->isEditor($user) || ($this->owns($user, $article) && in_array($article->archived_from, [ArticleStatus::Draft, ArticleStatus::ChangesRequested, ArticleStatus::Rejected], true)));
    }

    /** Authors delete drafts that were never sent in. Anything else is archived, so that its history stays. */
    public function delete(User $user, Article $article): bool
    {
        return $this->isEditor($user) || ($this->owns($user, $article) && $article->status === ArticleStatus::Draft && $article->submitted_at === null);
    }

    /** Review, approve, publish, schedule, feature and edit. Never an article of one's own. */
    public function manage(User $user, Article $article): bool
    {
        return $this->isEditor($user) && ! $this->owns($user, $article);
    }

    private function owns(User $user, Article $article): bool
    {
        return $user->therapist !== null && $user->therapist->id === $article->therapist_id;
    }

    private function isEditor(User $user): bool
    {
        return $user->can(Permission::ManageContent->value);
    }
}
