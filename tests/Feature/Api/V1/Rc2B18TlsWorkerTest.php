<?php

use App\Models\MedicalServiceCartItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api\V1\Identity\SyntheticConsumerRegistryFixture;

test('B18 workers use the TLS credential source with the real middleware', function () {
    expect(DB::getDriverName())->toBe('mysql');
    $user = User::factory()->withRegularCustomer()->create();
    $issued = SyntheticConsumerRegistryFixture::issue($user, 'native');
    if (DB::transactionLevel() > 0) {
        DB::commit();
    }

    $base = base_path();
    $prefix = storage_path('framework/b18-tls-'.bin2hex(random_bytes(5)));
    $run = bin2hex(random_bytes(8));
    $go = $prefix.'.go';
    $jobs = [];
    $baselineIds = DB::table('medical_service_cart_items')
        ->join('medical_service_carts', 'medical_service_carts.id', '=', 'medical_service_cart_items.cart_id')
        ->where('medical_service_carts.customer_id', $user->customer->id)
        ->pluck('medical_service_cart_items.id')->map(fn ($id): int => (int) $id)->all();
    $environment = getenv();
    $environment['APP_BASE_PATH'] = $base;
    $environment['APP_ENV'] = 'testing';
    $environment['FAMEDIC_B18_WORKER'] = '1';
    $environment['FAMEDIC_B18_TLS_TRANSPORT'] = '1';
    $environment['FAMEDIC_RC2_LOCAL_MYSQL'] = '1';
    $environment['FAMEDIC_REGISTERED_NATIVE_FIXTURES'] = '1';
    $environment['FAMEDIC_V2_PREPARE_SCHEMA'] = '0';
    $environment['DB_CONNECTION'] = 'mysql';
    $environment['DB_HOST'] = getenv('B18_DB_HOST') ?: 'mysql';
    $environment['DB_PORT'] = getenv('B18_DB_PORT') ?: '3306';
    $environment['DB_DATABASE'] = 'famedic_rc2_it0061_window2_testing';
    $environment['DB_USERNAME'] = 'famedic_rc2_test';
    $environment['DB_PASSWORD'] = 'famedic_rc2_test_pw';

    try {
        foreach ([0, 1] as $worker) {
            $ready = $prefix.'.'.$worker.'.ready';
            $process = proc_open(
                [PHP_BINARY, base_path('artisan'), 'b18:worker'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                $base,
                $environment,
            );
            expect($process)->toBeResource();
            fwrite($pipes[0], json_encode([
                'ready' => $ready,
                'go' => $go,
                'run_id' => $run,
                'worker' => $worker,
                'bearer' => $issued['token']->plainTextToken,
                'machine' => $issued['machine']->plainTextToken,
            ], JSON_THROW_ON_ERROR));
            fclose($pipes[0]);
            $jobs[] = [$process, $pipes, $ready];
        }

        // Laravel child bootstrapping in the isolated container can take
        // longer than the request barrier. Keep this bounded, but separate it
        // from the worker's own 15-second go-signal timeout.
        $deadline = microtime(true) + 60;
        while (! is_file($jobs[0][2]) || ! is_file($jobs[1][2])) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('B18 TLS workers did not reach the barrier');
            }
            usleep(20000);
        }
        touch($go);

        $results = [];
        foreach ($jobs as [$process, $pipes]) {
            $stdout = trim(stream_get_contents($pipes[1]));
            $stderr = trim(stream_get_contents($pipes[2]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            expect($stderr)->toBe('', $stderr);
            expect(proc_close($process))->toBe(0);
            $results[] = json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
        }

        $statuses = array_column($results, 'status');
        sort($statuses);
        expect($statuses)->toBe([201, 409], json_encode($results, JSON_THROW_ON_ERROR))
            ->and(count(array_filter($results, fn (array $r): bool => ($r['error_code'] ?? null) === 'MEMBERSHIP_ALREADY_IN_CART')))->toBe(1)
            ->and(count(array_filter($results, fn (array $r): bool => ($r['status'] ?? null) === 500)))->toBe(0)
            ->and(MedicalServiceCartItem::query()
                ->whereHas('cart', fn ($q) => $q->where('customer_id', $user->customer->id))
                ->count())->toBe(1);
    } finally {
        if (! is_file($go)) {
            touch($go);
        }
        foreach (glob($prefix.'*') ?: [] as $file) {
            @unlink($file);
        }
        $cartIds = DB::table('medical_service_carts')
            ->where('customer_id', $user->customer->id)->pluck('id')->all();
        if ($cartIds !== []) {
            DB::table('medical_service_cart_items')->whereIn('cart_id', $cartIds)->delete();
            DB::table('medical_service_carts')->whereIn('id', $cartIds)->delete();
        }
        $finalIds = DB::table('medical_service_cart_items')
            ->join('medical_service_carts', 'medical_service_carts.id', '=', 'medical_service_cart_items.cart_id')
            ->where('medical_service_carts.customer_id', $user->customer->id)
            ->pluck('medical_service_cart_items.id')->map(fn ($id): int => (int) $id)->all();
        sort($baselineIds);
        sort($finalIds);
        expect($finalIds)->toBe($baselineIds);
    }
});

test('B18 accepts a delayed second worker within the shared barrier timeout', function () {
    expect(DB::getDriverName())->toBe('mysql');
    $user = User::factory()->withRegularCustomer()->create();
    $issued = SyntheticConsumerRegistryFixture::issue($user, 'native');
    if (DB::transactionLevel() > 0) {
        DB::commit();
    }

    $base = base_path();
    $run = bin2hex(random_bytes(8));
    $prefix = storage_path('framework/b18-delayed-'.$run);
    $go = $prefix.'.go';
    $jobs = [];
    $environment = getenv();
    $environment['APP_BASE_PATH'] = $base;
    $environment['APP_ENV'] = 'testing';
    $environment['B18_BARRIER_TIMEOUT_SECONDS'] = '60';
    $environment['FAMEDIC_B18_WORKER'] = '1';
    $environment['FAMEDIC_B18_TLS_TRANSPORT'] = '1';
    $environment['FAMEDIC_RC2_LOCAL_MYSQL'] = '1';
    $environment['FAMEDIC_REGISTERED_NATIVE_FIXTURES'] = '1';
    $environment['FAMEDIC_V2_PREPARE_SCHEMA'] = '0';
    $environment['DB_CONNECTION'] = 'mysql';
    $environment['DB_HOST'] = getenv('B18_DB_HOST') ?: 'mysql';
    $environment['DB_PORT'] = getenv('B18_DB_PORT') ?: '3306';
    $environment['DB_DATABASE'] = 'famedic_rc2_it0061_window2_testing';
    $environment['DB_USERNAME'] = 'famedic_rc2_test';
    $environment['DB_PASSWORD'] = 'famedic_rc2_test_pw';

    try {
        $started = microtime(true);
        foreach ([0, 1] as $worker) {
            if ($worker === 1) {
                // The second worker is deliberately more than 15 seconds late.
                sleep(16);
            }
            $ready = $prefix.'.'.$worker.'.ready';
            $process = proc_open(
                [PHP_BINARY, base_path('artisan'), 'b18:worker'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                $base,
                $environment,
            );
            expect($process)->toBeResource();
            fwrite($pipes[0], json_encode([
                'ready' => $ready,
                'go' => $go,
                'run_id' => $run,
                'worker' => $worker,
                'bearer' => $issued['token']->plainTextToken,
                'machine' => $issued['machine']->plainTextToken,
            ], JSON_THROW_ON_ERROR));
            fclose($pipes[0]);
            $jobs[] = [$process, $pipes, $ready];
        }

        $readyAt = [];
        $deadline = $started + 60;
        while (! is_file($jobs[0][2]) || ! is_file($jobs[1][2])) {
            foreach ([0, 1] as $worker) {
                if (! isset($readyAt[$worker]) && is_file($jobs[$worker][2])) {
                    $readyAt[$worker] = microtime(true) - $started;
                }
            }
            if (microtime(true) > $deadline) {
                throw new RuntimeException('B18_DELAYED_READY_TIMEOUT');
            }
            usleep(20000);
        }
        foreach ([0, 1] as $worker) {
            $readyAt[$worker] ??= microtime(true) - $started;
        }
        expect($readyAt[1] - $readyAt[0])->toBeGreaterThan(15.0)
            ->and($readyAt[1])->toBeLessThan(60.0);
        touch($go);

        $results = [];
        foreach ($jobs as [$process, $pipes]) {
            $stdout = trim(stream_get_contents($pipes[1]));
            $stderr = trim(stream_get_contents($pipes[2]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            expect($stderr)->toBe('', $stderr);
            expect(proc_close($process))->toBe(0);
            $results[] = json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
        }
        $statuses = array_column($results, 'status');
        sort($statuses);
        expect($statuses)->toBe([201, 409])
            ->and(count(array_filter($results, fn (array $r): bool => ($r['error_code'] ?? null) === 'MEMBERSHIP_ALREADY_IN_CART')))->toBe(1)
            ->and(count(array_filter($results, fn (array $r): bool => ($r['status'] ?? null) === 500)))->toBe(0)
            ->and(MedicalServiceCartItem::query()->whereHas('cart', fn ($q) => $q->where('customer_id', $user->customer->id))->count())->toBe(1);
    } finally {
        if (! is_file($go)) {
            touch($go);
        }
        foreach ($jobs as [$process, $pipes]) {
            if (is_resource($process)) {
                @proc_terminate($process);
            }
        }
        foreach (glob($prefix.'*') ?: [] as $file) {
            @unlink($file);
        }
        $cartIds = DB::table('medical_service_carts')->where('customer_id', $user->customer->id)->pluck('id')->all();
        if ($cartIds !== []) {
            DB::table('medical_service_cart_items')->whereIn('cart_id', $cartIds)->delete();
            DB::table('medical_service_carts')->whereIn('id', $cartIds)->delete();
        }
    }
});
