<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ArticlePresenter;
use App\Models\ContentRevision;
use App\Models\MediaFile;
use App\Models\SiteContentPage;
use App\Services\AuditLogger;
use App\Services\Search\SearchOptions;
use App\Services\SiteContent;
use App\Support\SiteLinks;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The editor for the public pages: wording, order of sections, menus and notices. */
class WebsiteController extends Controller
{
    public function __construct(private readonly SiteContent $content, private readonly SiteLinks $links, private readonly AuditLogger $audit)
    {
        Gate::authorize(Permission::ManageContent->value);
    }

    public function index(): Response
    {
        $rows = SiteContentPage::get()->keyBy('page');

        return Inertia::render('admin/Website', [
            'pages' => collect((array) config('content'))->map(fn (array $page, string $key) => [
                'key' => $key, 'label' => $page['label'], 'url' => $page['url'], 'shared' => $page['shared'] ?? false,
                'has_draft' => $rows->get($key)?->draft !== null,
                'updated' => $rows->get($key)?->updated_at?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i'),
            ])->values(),
        ]);
    }

    public function edit(string $page): Response
    {
        $definition = $this->definition($page);
        $row = $this->content->row($page);

        return Inertia::render('admin/WebsitePage', [
            'page' => ['key' => $page, 'label' => $definition['label'], 'url' => $definition['url'], 'has_draft' => $row?->draft !== null],
            'sections' => $definition['sections'],
            'values' => $this->content->editing($page),
            'links' => $this->links->options(),
            'versions' => $row?->versionList() ?? [],
        ]);
    }

    public function save(Request $request, string $page): RedirectResponse
    {
        $sections = $this->definition($page)['sections'];
        $keys = array_keys($sections);
        $data = $request->validate([
            'publish' => ['required', 'boolean'],
            'order' => ['required', 'array', 'size:'.count($keys)], 'order.*' => ['distinct', Rule::in($keys)],
            'hidden' => ['present', 'array'], 'hidden.*' => [Rule::in(array_keys(array_filter($sections, fn (array $section) => ! ($section['fixed'] ?? false))))],
            ...$this->rules($sections),
        ], ['required' => 'Please fill this in.'], $this->names($sections));

        // Empty fields arrive as null. Keep them as empty words, so that they do not fall back to the default.
        $values = ['order' => $this->keepFixedInPlace($data['order'], $sections), 'hidden' => $data['hidden'], 'text' => $this->withoutNulls($data['text'])];

        if ($data['publish']) {
            $row = $this->content->publish($page, $values);
            $this->audit->record('website.published', $row, $this->definition($page)['label']);
        } else {
            $this->content->saveDraft($page, $values);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['publish'] ? 'Published. Visitors see it now.' : 'Draft saved. Visitors still see the published version.']);

        return back();
    }

    public function discard(string $page): RedirectResponse
    {
        $this->definition($page);
        $this->content->discardDraft($page);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft discarded.']);

        return to_route('admin.website.edit', $page);
    }

    /** Page wording comes back as a draft to look at first. Pages and articles change at once. */
    public function restore(ContentRevision $revision, SearchOptions $options): RedirectResponse
    {
        $subject = $revision->subject ?? abort(404);

        if ($subject instanceof SiteContentPage) {
            $this->content->saveDraft($subject->page, $revision->data['published']);
            $message = 'The earlier version is now a draft. Publish it when you are happy with it.';
        } else {
            $subject->update($revision->data);
            $options->flush();
            $message = 'The earlier version is back.';
        }

        $this->audit->record('content.restored', $subject, "Version {$revision->id}");
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function preview(Request $request): JsonResponse
    {
        return response()->json(['html' => ArticlePresenter::html($request->validate(['text' => ['nullable', 'string', 'max:100000']])['text'] ?? '')]);
    }

    /** @return array<string, mixed> */
    private function definition(string $page): array
    {
        return config('content')[$page] ?? abort(404);
    }

    /**
     * @param  array<string, array<string, mixed>>  $sections
     * @return array<string, mixed>
     */
    private function rules(array $sections): array
    {
        $rules = ['text' => ['required', 'array:'.implode(',', array_keys($sections))]];

        foreach ($sections as $section => $definition) {
            $rules["text.{$section}"] = ['required', 'array:'.implode(',', array_keys($definition['fields']))];

            foreach ($definition['fields'] as $field => $about) {
                $key = "text.{$section}.{$field}";

                if ($about['type'] !== 'list') {
                    $rules[$key] = $this->fieldRules($about);

                    continue;
                }

                $rules[$key] = ['present', 'array', 'max:20'];

                foreach ($about['fields'] as $name => $item) {
                    $rules["{$key}.*.{$name}"] = $this->fieldRules($item);
                }
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $about
     * @return list<mixed>
     */
    private function fieldRules(array $about): array
    {
        $contains = function (string $attribute, mixed $value, Closure $fail) use ($about): void {
            foreach ($about['must_contain'] ?? [] as $part) {
                if (! str_contains((string) $value, $part)) {
                    $fail("Please keep {$part} in this text, so the number is shown.");
                }
            }
        };

        return [
            ($about['optional'] ?? false) ? 'nullable' : 'required',
            'string',
            ...match ($about['type']) {
                'text' => ['max:200'],
                'area' => ['max:1500', $contains],
                'markdown' => ['max:50000'],
                'image' => [Rule::exists(MediaFile::class, 'path')->where('kind', 'image')],
                default => ['max:500', fn (string $attribute, mixed $value, Closure $fail) => ($problem = $this->links->problem((string) $value)) === null || $fail($problem)],
            },
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $sections
     * @return array<string, string>
     */
    private function names(array $sections): array
    {
        $names = [];

        foreach ($sections as $section => $definition) {
            foreach ($definition['fields'] as $field => $about) {
                $names["text.{$section}.{$field}"] = mb_strtolower($about['label']);

                foreach ($about['fields'] ?? [] as $name => $item) {
                    $names["text.{$section}.{$field}.*.{$name}"] = mb_strtolower($item['label']);
                }
            }
        }

        return $names;
    }

    /**
     * @param  list<string>  $order
     * @param  array<string, array<string, mixed>>  $sections
     * @return list<string>
     */
    private function keepFixedInPlace(array $order, array $sections): array
    {
        $movable = array_values(array_filter($order, fn (string $key) => ! ($sections[$key]['fixed'] ?? false)));

        return array_map(function (string $key) use ($sections, &$movable) {
            return ($sections[$key]['fixed'] ?? false) ? $key : (string) array_shift($movable);
        }, array_keys($sections));
    }

    /**
     * @param  array<string, array<string, mixed>>  $text
     * @return array<string, array<string, mixed>>
     */
    private function withoutNulls(array $text): array
    {
        array_walk_recursive($text, function (mixed &$value): void {
            $value ??= '';
        });

        return Arr::map($text, fn (array $fields) => Arr::map($fields, fn (mixed $value) => is_array($value) ? array_values($value) : $value));
    }
}
