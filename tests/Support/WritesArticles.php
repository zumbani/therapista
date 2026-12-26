<?php

namespace Tests\Support;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Therapist;
use App\Models\User;
use App\Services\Articles\ArticleWorkflow;
use App\Services\Articles\ArticleWriter;
use App\Services\MediaLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/** Makes articles the way the application does. Use Storage::fake('public') with it. */
trait WritesArticles
{
    private const DECLARATIONS = ['accuracy' => true, 'confidentiality' => true, 'rights' => true, 'licence' => true];

    /** @param array<string, mixed> $with */
    private function draft(?Therapist $author = null, array $with = []): Article
    {
        $author ??= Therapist::factory()->listed()->create();
        $picture = app(MediaLibrary::class)->add(UploadedFile::fake()->image('hills.jpg', 800, 500), $author);
        $picture->update(['alt' => 'Hills at sunrise']);
        $category = ArticleCategory::where('slug', 'anxiety')->firstOrFail();

        return app(ArticleWriter::class)->save(app(ArticleWriter::class)->start($author), [
            'title' => 'Sleeping better when you worry', 'excerpt' => 'Worry and poor sleep feed each other. Here is how to break the circle.',
            'content' => '<h2>Why we lie awake</h2><p>'.str_repeat('Rest comes easier when the day has a gentle end. ', 20).'</p>',
            'category_id' => $category->parent_id, 'subcategory_id' => $category->id, 'tags' => ['Sleep'], 'featured_image' => $picture->path, ...$with,
        ], null, $author->user);
    }

    /** @param array<string, mixed> $with */
    private function published(?Therapist $author = null, array $with = []): Article
    {
        $article = $this->draft($author, $with);
        $workflow = app(ArticleWorkflow::class);
        $editor = $this->editor();
        $workflow->submit($article, $article->therapist->user);
        $workflow->approve($article, $editor);
        $workflow->publish($article, $editor);

        return $article;
    }

    private function editor(): User
    {
        return User::where('email', 'editor@example.com')->first() ?? User::factory()->staff()->create(['email' => 'editor@example.com']);
    }

    /** @param array<string, mixed> $with */
    private function saveAs(User $user, Article $article, array $with, ?int $version = null): TestResponse
    {
        return $this->actingAs($user)->putJson("/practice/articles/{$article->id}", [
            'title' => $article->title, 'content' => $article->content, 'version' => $version ?? $article->fresh()->lock_version, ...$with,
        ]);
    }
}
