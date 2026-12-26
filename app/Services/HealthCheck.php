<?php

namespace App\Services;

use App\Models\SubscriptionPayment;
use App\Models\WebhookEvent;
use App\Services\Calendar\GoogleCalendarClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** What the admin health page and the hourly alert look at. */
class HealthCheck
{
    public const SCHEDULER_KEY = 'health.scheduler';

    public const WORKER_KEY = 'health.worker';

    /** @return list<array{name: string, ok: bool, detail: string, critical: bool}> */
    public function run(): array
    {
        return [
            $this->check('Database', fn () => [DB::select('select 1') !== [], 'Connected']),
            $this->check('Cache', function () {
                Cache::put('health.cache', 'ok', 10);

                return [Cache::get('health.cache') === 'ok', 'Reads and writes'];
            }),
            $this->check('File storage', fn () => [Storage::disk('verification')->put('health.txt', 'ok') && Storage::disk('public')->put('health.txt', 'ok'), 'Private and public disks can be written']),
            $this->check('Scheduler', fn () => $this->heartbeat(self::SCHEDULER_KEY, 10)),
            $this->check('Queue worker', fn () => $this->heartbeat(self::WORKER_KEY, 15)),
            $this->check('Queue length', fn () => [Queue::size() < 500, Queue::size().' waiting']),
            $this->check('Failed jobs', function () {
                $count = DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count();

                return [$count === 0, "{$count} in the last day"];
            }),
            $this->check('Payment notifications', function () {
                $count = WebhookEvent::where('status', 'failed')->orWhere(fn ($query) => $query->where('status', 'received')->where('created_at', '<', now()->subMinutes(30)))->count();

                return [$count === 0, "{$count} failed or waiting too long"];
            }),
            $this->check('Payments with an unknown outcome', function () {
                $count = SubscriptionPayment::where('status', 'processing')->where('last_attempt_at', '<', now()->subHours(2))->count();

                return [$count === 0, "{$count} to check"];
            }),
            $this->check('Encryption', function () {
                $gaps = $this->encryptionGaps();

                return [$gaps === [], $gaps === [] ? 'Site, connections, sessions and backups' : implode(' ', $gaps)];
            }, critical: app()->isProduction()),
            $this->check('Backups', function () {
                $files = Storage::disk('backups')->allFiles();
                $latest = $files === [] ? null : max(array_map(fn (string $file) => Storage::disk('backups')->lastModified($file), $files));

                return [$latest !== null && $latest > now()->subHours(36)->getTimestamp(), $latest === null ? 'No backup yet' : 'Last one '.now()->setTimestamp($latest)->diffForHumans()];
            }, critical: app()->isProduction()),
            $this->check('PayFast', fn () => [filled(config('therapista.payfast.merchant_id')) && ! (app()->isProduction() && config('therapista.payfast.sandbox')), config('therapista.payfast.sandbox') ? 'Sandbox' : 'Live']),
            $this->check('Google Calendar', fn () => [GoogleCalendarClient::isConfigured(), GoogleCalendarClient::isConfigured() ? 'Keys present' : 'No keys: therapists cannot connect'], critical: false),
            $this->check('Virus scanner', fn () => [filled(config('therapista.clamav.host')), filled(config('therapista.clamav.host')) ? 'Configured' : 'Not configured: uploads are marked as not scanned'], critical: false),
        ];
    }

    /** @return list<string> Settings that would leave personal information readable, stored or on its way somewhere. */
    private function encryptionGaps(): array
    {
        $isLocal = fn (string $host) => in_array($host, ['', '127.0.0.1', '::1', 'localhost'], true) || str_starts_with($host, '/');
        $database = (array) config('database.connections.'.config('database.default'));
        $redis = (array) config('database.redis.default');
        $usesRedis = in_array('redis', [config('session.driver'), config('queue.default'), config('cache.default')], true);
        $smtp = (array) config('mail.mailers.smtp');

        return array_keys(array_filter([
            'APP_URL does not start with https.' => ! str_starts_with((string) config('app.url'), 'https://'),
            'APP_DEBUG is on, so error pages show stored information.' => (bool) config('app.debug'),
            'SESSION_ENCRYPT is off.' => ! config('session.encrypt'),
            'SESSION_SECURE_COOKIE is off.' => ! config('session.secure'),
            'BACKUP_ARCHIVE_PASSWORD is empty, so backups are not encrypted.' => blank(config('backup.backup.password')),
            'The database is on another server without MYSQL_ATTR_SSL_CA.' => ! $isLocal((string) ($database['host'] ?? '')) && blank($database['options'] ?? []),
            'Redis is on another server without tls:// in REDIS_HOST.' => $usesRedis && ! $isLocal((string) ($redis['host'] ?? '')) && ! str_starts_with((string) $redis['host'], 'tls://'),
            'MAIL_REQUIRE_TLS is off.' => config('mail.default') === 'smtp' && ! $isLocal((string) ($smtp['host'] ?? '')) && ! ($smtp['require_tls'] ?? false),
        ]));
    }

    /** @return list<string> */
    public function problems(): array
    {
        return array_values(array_map(fn (array $check) => "{$check['name']}: {$check['detail']}", array_filter($this->run(), fn (array $check) => ! $check['ok'] && $check['critical'])));
    }

    /**
     * @param  callable(): array{0: bool, 1: string}  $test
     * @return array{name: string, ok: bool, detail: string, critical: bool}
     */
    private function check(string $name, callable $test, bool $critical = true): array
    {
        try {
            [$ok, $detail] = $test();
        } catch (Throwable $exception) {
            report($exception);
            [$ok, $detail] = [false, 'The check itself failed. See the application log.'];
        }

        return compact('name', 'ok', 'detail', 'critical');
    }

    /** @return array{0: bool, 1: string} */
    private function heartbeat(string $key, int $minutes): array
    {
        $last = Cache::get($key);

        return [$last !== null && $last > now()->subMinutes($minutes)->getTimestamp(), $last === null ? 'Not seen running' : 'Last seen '.now()->setTimestamp($last)->diffForHumans()];
    }
}
