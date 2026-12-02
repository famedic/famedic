<?php

namespace App\Console\Commands;

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\Process\Process;

/**
 * QA-only B18 concurrency runner. It requires a pre-existing, namespaced
 * access window in staging; it never provisions outside the official flow.
 */
final class B18ConcurrencyCommand extends Command
{
    protected $signature = 'functional-window2:b18
        {--namespace= : Dedicated QA namespace}
        {--release= : Expected release}
        {--sha= : Expected deployed SHA}
        {--authorization-ref= : QA/Leo authorization reference}
        {--local-synthetic : Docker-only synthetic fixture mode}
        {--execute : Execute against the already-provisioned QA window}
        {--simulate-failure : Docker-only failed worker path}';
    protected $description = 'Run the isolated B18 concurrent medical-cart assertion in QA';

    public function handle(): int
    {
        if (! app()->environment(['testing', 'staging'])) return $this->blocked('B18_ENVIRONMENT_NOT_ALLOWED');
        $namespace = (string) $this->option('namespace');
        if ($namespace !== AkubicaUatFixtureContract::DEDICATED_NAMESPACE) return $this->blocked('B18_NAMESPACE_NOT_ALLOWED');
        if (! is_string($this->option('authorization-ref')) || trim((string) $this->option('authorization-ref')) === '') return $this->blocked('B18_AUTHORIZATION_REQUIRED');
        $release = (string) $this->option('release');
        $sha = strtolower((string) $this->option('sha'));
        $expected = $this->authorizedCandidate();
        if ($expected === null || $release === '' || ! preg_match('/^[0-9a-f]{40}$/', $sha)
            || $expected['release'] !== $release
            || ! hash_equals($expected['sha'], $sha)
            || $expected['authorization_ref'] !== trim((string) $this->option('authorization-ref'))
            || ! $this->releaseMatches($release, $sha)) {
            return $this->blocked('B18_CANDIDATE_INVALID');
        }
        if ($this->option('local-synthetic')) return $this->runSynthetic($namespace);
        if ($this->option('simulate-failure')) return $this->blocked('B18_SIMULATION_ONLY_LOCAL');
        if (! Storage::disk('local')->exists(AkubicaUatFixtureContract::storagePath('access-state.json', $namespace))) return $this->blocked('B18_ACCESS_STATE_MISSING');
        if (! $this->option('execute')) return $this->blocked('B18_EXECUTE_FLAG_REQUIRED');
        $secrets = $this->readCustody(['machine_native', 'native_b18']);
        $bearer = $secrets['native_b18'] ?? null;
        $machine = $secrets['machine_native'] ?? null;
        if (! is_string($bearer) || ! is_string($machine)) return $this->blocked('B18_CUSTODY_PROFILE_MISSING');
        try {
            $pat = PersonalAccessToken::findToken($bearer);
            $user = $pat?->tokenable;
            if (! $user instanceof User || ! $user->customer) return $this->blocked('B18_PROFILE_OWNER_UNRESOLVED');
            // The isolated Docker run must keep the application environment that
            // loaded the official QA test credential source. Production/staging
            // continues to use its configured transport; Docker uses `testing`
            // so the real middleware/policy can validate the synthetic machine
            // credential without accepting that header outside tests.
            return $this->runConcurrent($user, $namespace, $bearer, $machine, false, app()->environment());
        } finally {
            $this->revokeCustody(['machine_native', 'native_b18']);
        }
    }

    private function runSynthetic(string $namespace): int
    {
        if (app()->environment() !== 'testing' || ! class_exists(\Tests\Support\Api\V1\Identity\SyntheticConsumerRegistryFixture::class)) return $this->blocked('B18_SYNTHETIC_MODE_NOT_ALLOWED');
        $user = User::factory()->withRegularCustomer()->create();
        $issued = \Tests\Support\Api\V1\Identity\SyntheticConsumerRegistryFixture::issue($user, 'native');
        try {
            return $this->runConcurrent($user, $namespace, $issued['token']->plainTextToken, $issued['machine']->plainTextToken, (bool) $this->option('simulate-failure'));
        } finally {
            DB::table('customers')->where('user_id', $user->id)->delete();
            DB::table('users')->where('id', $user->id)->delete();
        }
    }

    private function runConcurrent(User $user, string $namespace, string $bearer, string $machine, bool $simulateFailure, string $environment = 'testing'): int
    {
        $baseline = $this->cartSnapshot((int) $user->customer->id);
        $run = bin2hex(random_bytes(8));
        $dir = storage_path('framework/b18-'.$run);
        $barrierTimeoutSeconds = max(15, (int) (getenv('B18_BARRIER_TIMEOUT_SECONDS') ?: (getenv('B18_READY_TIMEOUT_SECONDS') ?: 60)));
        $workerTimeoutSeconds = max(30, $barrierTimeoutSeconds + 30);
        mkdir($dir, 0700, true);
        $ledgerPath = AkubicaUatFixtureContract::storagePath('b18/ledger-'.$run.'.json', $namespace);
        $results = [];
        try {
            $workers = [];
            foreach ([0, 1] as $worker) {
                $processInput = json_encode([
                    'ready' => $dir.'/'.$worker.'.ready', 'go' => $dir.'/go', 'run_id' => $run, 'worker' => $worker,
                    'bearer' => $bearer, 'machine' => $machine,
                    'simulate_failure' => $worker === 1 && $simulateFailure,
                ], JSON_THROW_ON_ERROR);
                $process = new Process([PHP_BINARY, base_path('artisan'), 'b18:worker'], base_path(), ['APP_ENV' => $environment, 'B18_BARRIER_TIMEOUT_SECONDS' => (string) $barrierTimeoutSeconds, 'FAMEDIC_B18_WORKER' => '1', 'FAMEDIC_B18_TLS_TRANSPORT' => '1', 'FAMEDIC_RC2_LOCAL_MYSQL' => '1', 'FAMEDIC_V2_PREPARE_SCHEMA' => '0', 'FAMEDIC_REGISTERED_NATIVE_FIXTURES' => '1'], $processInput, $workerTimeoutSeconds);
                $process->start(function (string $type, string $buffer) use (&$workers, $worker): void { $workers[$worker][$type] = ($workers[$worker][$type] ?? '').$buffer; });
                $workers[$worker]['process'] = $process;
            }
            $readyStartedAt = microtime(true);
            $readyAt = [];
            $deadline = $readyStartedAt + $barrierTimeoutSeconds;
            while (! is_file($dir.'/0.ready') || ! is_file($dir.'/1.ready')) {
                foreach ([0, 1] as $worker) {
                    if (! isset($readyAt[$worker]) && is_file($dir.'/'.$worker.'.ready')) {
                        $readyAt[$worker] = round(microtime(true) - $readyStartedAt, 3);
                    }
                }
                if (microtime(true) > $deadline) throw new \RuntimeException('B18_READY_TIMEOUT');
                usleep(20000);
            }
            foreach ([0, 1] as $worker) {
                $readyAt[$worker] ??= round(microtime(true) - $readyStartedAt, 3);
            }
            touch($dir.'/go');
            foreach ($workers as $worker) {
                $worker['process']->wait();
                $lines = array_values(array_filter(preg_split('/\R/', $worker['process']->getOutput()) ?: []));
                $results[] = json_decode((string) end($lines), true, 32, JSON_THROW_ON_ERROR);
            }
            $after = $this->cartSnapshot((int) $user->customer->id);
            $newIds = array_values(array_diff($after['item_ids'], $baseline['item_ids']));
            Storage::disk('local')->put($ledgerPath, json_encode(['status' => 'open', 'namespace' => $namespace, 'item_ids' => $newIds], JSON_THROW_ON_ERROR));
            $assertions = [
                'one_201' => count(array_filter($results, fn (array $r): bool => ($r['status'] ?? null) === 201)) === 1,
                'one_409_membership_already_in_cart' => count(array_filter($results, fn (array $r): bool => ($r['status'] ?? null) === 409 && ($r['error_code'] ?? null) === 'MEMBERSHIP_ALREADY_IN_CART')) === 1,
                'one_persisted_row' => count($newIds) === 1,
                'zero_500' => count(array_filter($results, fn (array $r): bool => ($r['status'] ?? null) === 500)) === 0,
            ];
            if ($simulateFailure) {
                $assertions['failure_path_observed'] = count(array_filter($results, fn (array $r): bool => ($r['status'] ?? null) === 599)) === 1;
                unset($assertions['one_409_membership_already_in_cart']);
            }
            $this->cleanup($user, $newIds, $ledgerPath);
            $final = $this->cartSnapshot((int) $user->customer->id);
            $assertions['cleanup_baseline_zero'] = $final['item_ids'] === $baseline['item_ids'];
            $assertions['ledger_completed'] = json_decode(Storage::disk('local')->get($ledgerPath), true)['status'] === 'completed';
            $output = ['status' => ! in_array(false, $assertions, true) ? 'pass' : 'fail', 'responses' => $results, 'assertions' => $assertions];
            if (getenv('B18_DEBUG_TIMING') === '1') {
                $output['diagnostics'] = [
                    'run_id' => $run,
                    'ready_seconds' => $readyAt,
                    'barrier_timeout_seconds' => $barrierTimeoutSeconds,
                    'worker_timeout_seconds' => $workerTimeoutSeconds,
                ];
            }
            return $this->json($output);
        } finally {
            if (is_dir($dir)) foreach (glob($dir.'/*') ?: [] as $file) @unlink($file);
            @rmdir($dir);
        }
    }

    /** @param list<string> $aliases @return array<string, string> */
    private function readCustody(array $aliases): array
    {
        $request = json_encode(['action' => 'read', 'scenario' => 'functional-window-2', 'aliases' => $aliases], JSON_THROW_ON_ERROR);
        $process = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private'], base_path(), ['APP_ENV' => 'staging'], $request, 20);
        $process->run();
        if (! $process->isSuccessful()) throw new \RuntimeException('B18_CUSTODY_READ_FAILED');
        $payload = json_decode(trim($process->getOutput()), true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($payload) || array_diff($aliases, array_keys($payload)) !== []) throw new \RuntimeException('B18_CUSTODY_RESPONSE_INVALID');
        return array_map('strval', $payload);
    }

    /** @param list<string> $aliases */
    private function revokeCustody(array $aliases): void
    {
        $request = json_encode(['action' => 'revoke', 'scenario' => 'functional-window-2', 'aliases' => $aliases], JSON_THROW_ON_ERROR);
        $process = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private'], base_path(), ['APP_ENV' => 'staging'], $request, 20);
        $process->run();
    }

    private function cleanup(User $user, array $itemIds, string $ledgerPath): void
    {
        if ($itemIds !== []) DB::table('medical_service_cart_items')->whereIn('id', $itemIds)->delete();
        Storage::disk('local')->put($ledgerPath, json_encode(['status' => 'completed', 'item_ids' => $itemIds], JSON_THROW_ON_ERROR));
    }

    private function cartSnapshot(int $customerId): array
    {
        $cartIds = DB::table('medical_service_carts')->where('customer_id', $customerId)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        return ['item_ids' => $cartIds === [] ? [] : DB::table('medical_service_cart_items')->whereIn('cart_id', $cartIds)->pluck('id')->map(fn ($id): int => (int) $id)->all()];
    }

    private function releaseMatches(string $release, string $sha): bool
    {
        $revision = is_file(base_path('REVISION')) ? trim((string) file_get_contents(base_path('REVISION'))) : '';
        $current = app()->environment('testing')
            ? (string) (env('B18_EFFECTIVE_RELEASE') ?: basename((string) realpath(base_path())))
            : basename((string) realpath(base_path()));
        return preg_match('/^[0-9a-f]{40}$/', $revision) === 1
            && hash_equals(strtolower($revision), strtolower($sha))
            && $current === $release;
    }

    /** @return array{release:string,sha:string,authorization_ref:string}|null */
    private function authorizedCandidate(): ?array
    {
        $path = config('akubica_uat.candidate_metadata_path');
        if (! is_string($path) || $path === '' || ! is_file($path)) return null;
        try {
            $record = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        $recordSha = is_array($record) ? ($record['active_sha'] ?? ($record['sha'] ?? null)) : null;
        if (! is_array($record) || ! in_array($record['status'] ?? null, ['verified', 'authorized'], true)
            || ! is_string($record['release'] ?? null)
            || ! is_string($recordSha)
            || ! is_string($record['authorization_ref'] ?? null)
            || trim($record['authorization_ref']) === '') {
            return null;
        }
        $sha = strtolower($recordSha);
        if (! preg_match('/^[0-9a-f]{40}$/', $sha) || trim($record['release']) === '') return null;
        return [
            'release' => trim($record['release']),
            'sha' => $sha,
            'authorization_ref' => trim($record['authorization_ref']),
        ];
    }

    private function json(array $payload): int { $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)); return self::SUCCESS; }
    private function blocked(string $code): int { return $this->json(['status' => 'blocked', 'code' => $code]); }
}
