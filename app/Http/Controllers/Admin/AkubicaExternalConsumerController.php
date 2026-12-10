<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiConsumerCredential;
use App\Models\User;
use App\Services\Api\V1\Auth\AkubicaExternalConsumerProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

final class AkubicaExternalConsumerController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->authorizeOperator($request);
        $active = ApiConsumerCredential::query()
            ->whereHas('consumer', fn ($query) => $query->where('kind', 'akubica'))
            ->where('enabled', true)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first(['id', 'expires_at', 'manual_revealed_at']);

        if ($request->expectsJson()) {
            return $this->noStore(['active' => $active]);
        }

        return Inertia::render('Admin/AkubicaExternalConsumer', [
            'active' => $active,
        ]);
    }

    public function store(Request $request, AkubicaExternalConsumerProvisioner $provisioner): JsonResponse
    {
        $this->authorizeOperator($request);
        $validated = $request->validate([
            'qa_user_id' => ['required', 'integer', 'min:1'],
            'qa_pat_id' => ['required', 'integer', 'min:1'],
            'approval_ref' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{8,128}\z/D'],
            'expires_at' => ['required', 'date'],
        ]);

        try {
            $expiresAt = Carbon::parse($validated['expires_at']);
            $qaUser = User::query()->findOrFail((int) $validated['qa_user_id']);
            $qaPat = PersonalAccessToken::query()->findOrFail((int) $validated['qa_pat_id']);
            $result = $provisioner->provisionForManualDelivery(
                $request->user(),
                $qaUser,
                $qaPat,
                $validated['approval_ref'],
                $expiresAt,
            );
            $plaintext = $result['plaintext'];
            unset($result['plaintext']);

            return $this->noStore(['status' => 'ok', 'action' => 'manual_delivery', 'credential' => $plaintext, 'metadata' => $result]);
        } catch (\Throwable $exception) {
            $code = $exception instanceof \DomainException ? $exception->getMessage() : 'EXTERNAL_CONSUMER_MANUAL_PROVISION_FAILED';
            return $this->noStore(['status' => 'error', 'error_code' => $code], 422);
        }
    }

    public function bootstrap(Request $request, AkubicaExternalConsumerProvisioner $provisioner): JsonResponse
    {
        $this->authorizeOperator($request);
        $validated = $request->validate([
            'qa_user_id' => ['required', 'integer', 'min:1'],
            'approval_ref' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{8,128}\z/D'],
            'expires_at' => ['required', 'date'],
        ]);

        try {
            $result = $provisioner->provisionBrayanBootstrap(
                $request->user(),
                User::query()->findOrFail((int) $validated['qa_user_id']),
                $validated['approval_ref'],
                Carbon::parse($validated['expires_at']),
            );
            $machine = $result['machine'];
            unset($result['machine']);

            return $this->noStore([
                'status' => 'ok',
                'action' => 'bootstrap',
                'qa_pat' => $result['qa_pat_plaintext'],
                'credential' => $machine['plaintext'],
                'metadata' => [
                    'qa_pat_id' => $result['qa_pat_id'],
                    'qa_pat_expires_at' => $result['qa_pat_expires_at'],
                    'credential_id' => $machine['credential_id'],
                    'consumer_id' => $machine['consumer_id'],
                    'channel_id' => $machine['channel_id'],
                    'delegation_id' => $machine['delegation_id'],
                    'binding_id' => $machine['binding_id'],
                    'credential_expires_at' => Carbon::parse($validated['expires_at'])->toIso8601String(),
                ],
            ]);
        } catch (\Throwable $exception) {
            $code = $exception instanceof \DomainException ? $exception->getMessage() : 'EXTERNAL_CONSUMER_BOOTSTRAP_FAILED';
            return $this->noStore(['status' => 'error', 'error_code' => $code], 422);
        }
    }

    public function revoke(Request $request, int $credentialId, AkubicaExternalConsumerProvisioner $provisioner): JsonResponse
    {
        $this->authorizeOperator($request);
        $validated = $request->validate(['approval_ref' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{8,128}\z/D']]);
        try {
            $provisioner->revokeManualDelivery($request->user(), $credentialId, $validated['approval_ref']);
            return $this->noStore(['status' => 'ok', 'action' => 'revoked', 'credential_id' => $credentialId]);
        } catch (\Throwable $exception) {
            $code = $exception instanceof \DomainException ? $exception->getMessage() : 'EXTERNAL_CONSUMER_MANUAL_REVOKE_FAILED';
            return $this->noStore(['status' => 'error', 'error_code' => $code], 422);
        }
    }

    private function authorizeOperator(Request $request): void
    {
        abort_unless($request->user()?->administrator?->hasPermissionTo('api-consumers.manage') === true, 403);
    }

    private function noStore(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
