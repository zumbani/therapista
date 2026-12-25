<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\ContactMessage;
use App\Models\DataSubjectRequest;
use App\Models\SubscriptionPayment;
use App\Models\TherapistReview;
use App\Models\TherapistVerification;
use App\Models\WebhookEvent;
use App\Services\AuditLogger;
use App\Services\HealthCheck;
use App\Services\ReportService;
use App\Support\SpreadsheetCell;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): Response
    {
        $can = fn (Permission $permission) => $request->user()->can($permission->value);
        $queue = [
            ['label' => 'Verifications to review', 'count' => $can(Permission::ReviewVerifications) ? TherapistVerification::whereIn('status', [VerificationStatus::Pending, VerificationStatus::UnderReview])->count() : null, 'href' => '/admin/verifications'],
            ['label' => 'Reviews to moderate', 'count' => $can(Permission::ModerateReviews) ? TherapistReview::where(fn ($q) => $q->whereIn('status', ['pending', 'disputed'])->orWhere('response_status', 'pending'))->count() : null, 'href' => '/admin/reviews'],
            ['label' => 'Articles to approve', 'count' => $can(Permission::ManageContent) ? BlogPost::where('status', 'submitted')->count() : null, 'href' => '/admin/data/articles'],
            ['label' => 'Payments to check', 'count' => $can(Permission::ManageSubscriptions) ? SubscriptionPayment::where('status', 'processing')->where('last_attempt_at', '<', now()->subHour())->count() : null, 'href' => '/admin/payments?status=processing'],
            ['label' => 'Contact messages', 'count' => $can(Permission::ManageSupport) ? ContactMessage::where('status', 'new')->count() : null, 'href' => '/admin/support'],
            ['label' => 'Privacy requests', 'count' => $can(Permission::ManagePrivacy) ? DataSubjectRequest::whereNull('completed_at')->count() : null, 'href' => '/admin/privacy'],
        ];

        return Inertia::render('admin/Dashboard', [
            'overview' => $can(Permission::ViewReports) ? $this->reports->overview() : null,
            'queue' => array_values(array_filter($queue, fn (array $item) => $item['count'] !== null)),
            'trend' => $can(Permission::ViewReports) ? $this->reports->run('registrations', CarbonImmutable::now()->subDays(29), CarbonImmutable::now()) : null,
        ]);
    }

    public function report(Request $request, string $key = 'registrations'): Response
    {
        [$from, $to] = $this->period($request, $key);

        return Inertia::render('admin/Report', [
            'reports' => collect(ReportService::REPORTS)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'key' => $key, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
            'report' => $this->reports->run($key, $from, $to),
        ]);
    }

    public function export(Request $request, string $key): StreamedResponse
    {
        [$from, $to] = $this->period($request, $key);
        $format = $request->validate(['format' => ['required', 'in:csv,xlsx']])['format'];
        $report = $this->reports->run($key, $from, $to);
        app(AuditLogger::class)->record('report.exported', null, "{$report['title']} as {$format}");

        return response()->streamDownload(function () use ($report, $format) {
            $path = tempnam(sys_get_temp_dir(), 'report');
            $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues($report['columns']));

            foreach ($report['rows'] as $row) {
                $writer->addRow(Row::fromValues(array_map(SpreadsheetCell::safe(...), $row)));
            }

            $writer->close();
            readfile($path);
            unlink($path);
        }, "therapista-{$key}-{$from->format('Ymd')}-{$to->format('Ymd')}.{$format}");
    }

    public function health(HealthCheck $health): Response
    {
        return Inertia::render('admin/Health', [
            'checks' => $health->run(),
            'webhooks' => WebhookEvent::latest()->limit(20)->get()->map(fn (WebhookEvent $event) => [
                'id' => $event->id, 'status' => $event->status, 'key' => $event->event_key, 'error' => $event->error, 'at' => $event->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i'),
            ]),
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request, string $key): array
    {
        Gate::authorize(Permission::ViewReports->value);
        abort_unless(isset(ReportService::REPORTS[$key]), 404);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')]]);
        $timezone = config('therapista.timezone');

        return [
            CarbonImmutable::parse($data['from'] ?? now($timezone)->subDays(89)->format('Y-m-d'), $timezone),
            CarbonImmutable::parse($data['to'] ?? now($timezone)->format('Y-m-d'), $timezone),
        ];
    }
}
