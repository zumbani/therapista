<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\FeaturedListing;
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

        return Inertia::render('admin/Dashboard', [
            'overview' => $can(Permission::ViewReports) ? $this->reports->overview() : null,
            'activity' => $can(Permission::ViewReports) ? $this->reports->months() : null,
            'conversion' => $can(Permission::ViewReports) ? $this->reports->run('conversion', CarbonImmutable::now()->subDays(29), CarbonImmutable::now())['rows'] : null,
            'featured' => $can(Permission::ManageSubscriptions) ? FeaturedListing::has('therapist')->with('therapist')->where('is_active', true)->where('starts_at', '<=', now())->where('ends_at', '>', now())->orderBy('ends_at')->limit(5)->get()->map(fn (FeaturedListing $row) => [
                'id' => $row->id, 'name' => $row->therapist->display_name, 'photo' => $row->therapist->photoUrl(), 'place' => FeaturedListing::PLACEMENTS[$row->placement],
                'until' => $row->ends_at->setTimezone(config('therapista.timezone'))->format('j M'),
            ]) : null,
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
