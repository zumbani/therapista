<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use App\Services\MediaLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The media library page, and the same list for the picker inside editors. */
class MediaController extends Controller
{
    public function __construct(private readonly MediaLibrary $library)
    {
        Gate::authorize(Permission::ManageContent->value);
    }

    public function index(Request $request): Response|JsonResponse
    {
        $filter = $request->validate(['kind' => ['nullable', 'in:image,video,document'], 'q' => ['nullable', 'string', 'max:100'], 'owner' => ['nullable', 'in:practitioners']]);
        // Practitioners' pictures belong to their own articles, so they are not offered for the rest of the site.
        $isTheirs = isset($filter['owner']);
        $files = MediaFile::query()->with('therapist')->whereNull('therapist_id', not: $isTheirs)->when($filter['kind'] ?? null, fn ($query, string $kind) => $query->where('kind', $kind))
            ->when($filter['q'] ?? null, fn ($query, string $term) => $query->where(fn ($query) => $query->whereLike('name', "%{$term}%")->orWhereLike('alt', "%{$term}%")))
            ->latest('id')->paginate(24)->withQueryString()->through(fn (MediaFile $file) => [...$file->toListItem(), 'owner' => $file->therapist?->display_name]);

        return $request->wantsJson() ? response()->json($files) : Inertia::render('admin/Media', ['files' => $files, 'kind' => $filter['kind'] ?? null, 'q' => $filter['q'] ?? '', 'owner' => $filter['owner'] ?? null]);
    }

    /** One file at a time, so that one bad file does not lose the others. */
    public function store(Request $request): JsonResponse
    {
        return response()->json($this->library->add($request->validate(['file' => ['required', 'file']])['file'])->toListItem(), 201);
    }

    public function update(Request $request, MediaFile $media): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'alt' => ['nullable', 'string', 'max:255'], 'file' => ['nullable', 'file'], 'captions' => ['nullable', 'file', 'max:1024']]);

        if (isset($data['file'])) {
            $this->library->replace($media, $data['file']);
        }

        if (isset($data['captions'])) {
            $this->library->addCaptions($media, $data['captions']);
        }

        $media->update(['name' => $data['name'], 'alt' => $data['alt'] ?? null]);
        if ($request->wantsJson()) {
            return response()->json($media->toListItem());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'File saved.']);

        return back();
    }

    public function destroy(MediaFile $media): RedirectResponse
    {
        // Staff may take down a practitioner's picture at once, for example after a complaint.
        $media->therapist_id === null ? $this->library->remove($media) : $this->library->takeDown($media);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'File deleted.']);

        return back();
    }
}
