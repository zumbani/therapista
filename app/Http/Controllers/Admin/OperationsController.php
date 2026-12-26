<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountType;
use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Enums\ReviewStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\DataSubjectRequest;
use App\Models\TherapistReview;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Booking\BookingService;
use App\Services\PrivacyService;
use App\Services\ReviewService;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The day-to-day queues: bookings, reviews, support, privacy, staff, settings and the audit log. */
class OperationsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Enough to help with a booking problem. Client messages are never sent to this screen. */
    public function bookings(Request $request): Response
    {
        Gate::authorize(Permission::ViewBookings->value);
        $status = BookingStatus::tryFrom($request->string('status')->toString());
        $term = $request->string('q')->trim()->toString();

        return Inertia::render('admin/Bookings', [
            'status' => $status?->value, 'statuses' => BookingStatus::options(), 'q' => $term,
            'bookings' => Booking::with('therapist')->when($status, fn ($q) => $q->where('status', $status))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('reference', Str::upper($term))->orWhere('email', $term)->orWhereHas('therapist', fn ($t) => $t->whereLike('display_name', "%{$term}%"))))
                ->latest('starts_at')->paginate(25)->withQueryString()->through(fn (Booking $row) => [
                    'id' => $row->id, 'reference' => $row->reference, 'therapist' => $row->therapist->display_name, 'client' => $row->first_name.' '.Str::substr($row->last_name, 0, 1).'.',
                    'mode' => $row->mode->label(), 'starts' => $row->localStart()->format('j M Y, H:i'), 'status' => $row->status->value, 'status_label' => $row->status->label(),
                    'can_cancel' => $row->status->isOccupying() && $row->starts_at->isFuture(),
                ]),
        ]);
    }

    public function cancelBooking(Request $request, int $booking, BookingService $bookings): RedirectResponse
    {
        Gate::authorize(Permission::ManageSupport->value);
        $row = Booking::findOrFail($booking);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $bookings->cancelByTherapist($row, $request->user(), $reason);
        $this->audit->record('booking.cancelled_by_support', $row, $reason);

        return $this->done();
    }

    public function reviews(Request $request): Response
    {
        Gate::authorize(Permission::ModerateReviews->value);
        $isQueue = $request->string('view')->toString() !== 'all';

        return Inertia::render('admin/Reviews', [
            'view' => $isQueue ? 'queue' : 'all',
            'reviews' => TherapistReview::with(['therapist', 'reports' => fn ($q) => $q->where('status', 'open')])
                ->when($isQueue, fn ($q) => $q->where(fn ($w) => $w->whereIn('status', ['pending', 'disputed'])->orWhere('response_status', 'pending')->orWhereHas('reports', fn ($r) => $r->where('status', 'open'))))
                ->latest()->paginate(20)->withQueryString()->through(fn (TherapistReview $row) => [
                    'id' => $row->id, 'therapist' => $row->therapist->display_name, 'name' => $row->display_name, 'rating' => $row->rating, 'body' => $row->body, 'status' => $row->status->value, 'status_label' => $row->status->label(),
                    'dispute' => $row->dispute_reason, 'response' => $row->response, 'response_status' => $row->response_status?->value, 'reports' => $row->reports->pluck('reason'), 'date' => $row->created_at?->format('j M Y'),
                ]),
        ]);
    }

    public function moderateReview(Request $request, TherapistReview $review, ReviewService $reviews): RedirectResponse
    {
        Gate::authorize(Permission::ModerateReviews->value);
        $data = $request->validate(['target' => ['required', 'in:review,response'], 'decision' => ['required', 'in:approved,rejected']]);
        $decision = ReviewStatus::from($data['decision']);

        if ($data['target'] === 'review') {
            $reviews->moderate($review, $decision, $request->user());
        } else {
            $review->update(['response_status' => $decision]);
            $this->audit->record("review.response_{$decision->value}", $review);
        }

        return $this->done();
    }

    public function support(Request $request): Response
    {
        Gate::authorize(Permission::ManageSupport->value);
        $isOpen = $request->string('view')->toString() !== 'closed';

        return Inertia::render('admin/Support', [
            'view' => $isOpen ? 'open' : 'closed',
            'messages' => ContactMessage::where('status', $isOpen ? 'new' : 'closed')->latest()->paginate(20)->withQueryString()->through(fn (ContactMessage $row) => [
                ...$row->only(['id', 'name', 'email', 'subject', 'message', 'status']), 'date' => $row->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i'),
            ]),
        ]);
    }

    public function closeMessage(ContactMessage $message): RedirectResponse
    {
        Gate::authorize(Permission::ManageSupport->value);
        $message->update(['status' => $message->status === 'new' ? 'closed' : 'new']);

        return back();
    }

    public function privacy(): Response
    {
        Gate::authorize(Permission::ManagePrivacy->value);

        return Inertia::render('admin/Privacy', [
            'requests' => DataSubjectRequest::orderByRaw('completed_at IS NOT NULL')->orderBy('due_on')->paginate(20)->through(fn (DataSubjectRequest $row) => [
                ...$row->only(['id', 'reference', 'name', 'email', 'type', 'details', 'status', 'outcome']), 'due' => $row->due_on->format('j M Y'), 'overdue' => $row->completed_at === null && $row->due_on->isPast(),
                'completed' => $row->completed_at?->format('j M Y'), 'has_account' => User::where('email', $row->email)->exists(),
            ]),
        ]);
    }

    public function exportPersonalData(DataSubjectRequest $request, PrivacyService $privacy): StreamedResponse
    {
        Gate::authorize(Permission::ManagePrivacy->value);
        $data = $privacy->export(User::where('email', $request->email)->firstOrFail());
        $this->audit->record('privacy.data_exported', $request);

        return response()->streamDownload(fn () => print json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "{$request->reference}.json", ['Content-Type' => 'application/json']);
    }

    public function resolvePrivacy(Request $http, DataSubjectRequest $request, PrivacyService $privacy): RedirectResponse
    {
        Gate::authorize(Permission::ManagePrivacy->value);
        $data = $http->validate(['status' => ['required', 'in:completed,refused'], 'outcome' => ['required', 'string', 'max:2000'], 'erase' => ['boolean'], 'confirm' => ['required_if_accepted:erase', 'nullable', 'string']]);

        if ($data['erase'] ?? false) {
            if (($data['confirm'] ?? '') !== $request->reference) {
                throw ValidationException::withMessages(['confirm' => 'Type the request reference to confirm. This cannot be undone.']);
            }

            $user = User::where('email', $request->email)->firstOrFail();
            abort_if($user->isStaff(), 422, 'Remove staff access before erasing this account.');
            $privacy->erase($user);
        }

        $request->update(['status' => $data['status'], 'outcome' => $data['outcome'], 'handled_by' => $http->user()->id, 'completed_at' => now()]);
        $this->audit->record("privacy.request_{$data['status']}", $request);

        return $this->done();
    }

    public function settings(Settings $settings): Response
    {
        Gate::authorize(Permission::ManageSettings->value);

        return Inertia::render('admin/Settings', [
            'groups' => collect((array) config('therapista.settings'))->map(fn (array $definition, string $key) => [...$definition, 'key' => $key, 'value' => $settings->get($key)])->groupBy('group'),
        ]);
    }

    public function saveSettings(Request $request, Settings $settings): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);
        $definitions = config('therapista.settings');
        $values = $request->validate(['values' => ['required', 'array']])['values'];
        $clean = [];

        foreach (array_intersect_key($values, $definitions) as $key => $value) {
            $rules = match (true) {
                $key === 'billing.retry_days' => ['required', 'regex:/^\d{1,2}(,\d{1,2})*$/'],
                str_ends_with($key, 'email') => ['nullable', 'email'],
                $definitions[$key]['type'] === 'integer' => ['required', 'integer', 'between:0,1000'],
                $definitions[$key]['type'] === 'boolean' => ['required', 'boolean'],
                $definitions[$key]['type'] === 'select' => ['required', Rule::in(array_keys($definitions[$key]['options']))],
                default => ['nullable', 'string', 'max:1000'],
            };
            $validator = validator(['value' => $value], ['value' => $rules], attributes: ['value' => Str::lower($definitions[$key]['label'])]);

            if ($validator->fails()) {
                throw ValidationException::withMessages([$key => $validator->errors()->first('value')]);
            }

            $clean[$key] = $value;
        }

        $before = array_map(fn (string $key) => $settings->get($key), array_combine(array_keys($clean), array_keys($clean)));
        $settings->save($clean);
        $changed = array_filter($clean, fn ($value, $key) => (string) $value !== (string) $before[$key], ARRAY_FILTER_USE_BOTH);
        $this->audit->record('settings.updated', null, implode(', ', array_keys($changed)), $changed);
        Cache::forget('homepage');

        return $this->done();
    }

    public function staff(): Response
    {
        Gate::authorize(Permission::ManageStaff->value);

        return Inertia::render('admin/Staff', [
            'staff' => User::role(array_map(fn (Role $role) => $role->value, Role::staff()))->with('roles')->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->map(fn (User $user) => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->getRoleNames()->first(), 'two_factor' => $user->hasEnabledTwoFactorAuthentication(), 'last_login' => $user->last_login_at?->diffForHumans(),
            ]),
            'roles' => array_map(fn (Role $role) => ['value' => $role->value, 'label' => Str::headline($role->value), 'permissions' => array_map(fn (Permission $p) => $p->value, $role->permissions())], Role::staff()),
        ]);
    }

    public function saveStaff(Request $request): RedirectResponse
    {
        Gate::authorize(Permission::ManageStaff->value);
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'], 'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::in(array_map(fn (Role $role) => $role->value, Role::staff()))],
        ]);
        $user = User::where('email', Str::lower($data['email']))->first();

        if ($user !== null && ! $user->isStaff()) {
            throw ValidationException::withMessages(['email' => 'This email belongs to a client or therapist. Use a separate work address for staff.']);
        }

        $this->protectLastAdministrator($user, $data['role']);

        DB::transaction(function () use (&$user, $data) {
            $isNew = $user === null;
            $user ??= new User(['email' => Str::lower($data['email']), 'password' => Str::random(60)]);
            $user->fill(['first_name' => $data['first_name'], 'last_name' => $data['last_name']]);
            $user->forceFill(['account_type' => AccountType::Staff, 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            $user->syncRoles([$data['role']]);

            if ($isNew) {
                // They set their own password from the link; nobody else ever knows it.
                Password::sendResetLink(['email' => $user->email]);
            }
        });
        $this->audit->record('staff.saved', $user, $data['role']);

        return $this->done('Saved. New staff receive an email to set their password.');
    }

    public function removeStaff(Request $request, User $user): RedirectResponse
    {
        Gate::authorize(Permission::ManageStaff->value);
        abort_unless($user->isStaff(), 404);
        abort_if($user->is($request->user()), 422, 'You cannot remove your own access.');
        $this->protectLastAdministrator($user, null);
        $user->syncRoles([]);
        $user->forceFill(['status' => 'suspended'])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $this->audit->record('staff.removed', $user);

        return $this->done();
    }

    public function audit(Request $request): Response
    {
        Gate::authorize(Permission::ViewAuditLog->value);
        $term = $request->string('q')->trim()->toString();

        return Inertia::render('admin/AuditLog', [
            'q' => $term,
            'logs' => AuditLog::with(['user', 'impersonator'])->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereLike('action', "%{$term}%")->orWhereIn('id', AuditLog::query()->idsContaining(['summary'], $term))->orWhereIn('user_id', $people = User::withTrashed()->idsContaining(['name'], $term))->orWhereIn('impersonator_id', $people)))
                ->latest('id')->paginate(50)->withQueryString()->through(fn (AuditLog $row) => [
                    'id' => $row->id, 'action' => $row->action, 'summary' => $row->summary, 'who' => $row->who(), 'ip' => $row->ip_address,
                    'subject' => $row->subject_type === null ? null : class_basename($row->subject_type)." #{$row->subject_id}", 'at' => $row->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i:s'),
                ]),
        ]);
    }

    private function protectLastAdministrator(?User $user, ?string $newRole): void
    {
        if ($user?->hasRole(Role::Administrator->value) && $newRole !== Role::Administrator->value && User::role(Role::Administrator->value)->count() <= 1) {
            throw ValidationException::withMessages(['role' => 'There must be at least one administrator.']);
        }
    }

    private function done(string $message = 'Saved.'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
