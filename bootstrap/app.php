<?php

use App\Exceptions\AkubicaApiExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        \App\Console\Commands\MaterializeAkubicaUatFixturesCommand::class,
        \App\Console\Commands\RunAkubicaUatCommand::class,
        \App\Console\Commands\FunctionalWindow2CustodyCommand::class,
        \App\Console\Commands\FunctionalWindow2InventoryCommand::class,
        \App\Console\Commands\B18ConcurrencyCommand::class,
        \App\Console\Commands\B18ConcurrencyWorkerCommand::class,
        \App\Console\Commands\Rc2CatalogFixturesCommand::class,
        \App\Console\Commands\MaterializeAkubicaUatR04R05FixturesCommand::class,
        \App\Console\Commands\MaterializeAkubicaUatOrdersCommand::class,
        \App\Console\Commands\RepairRegisterSmsPhoneVerificationCommand::class,
        \App\Console\Commands\MaterializeAkubicaBrayanExternalFixtureCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->validateCsrfTokens(except: [
            'paypal/webhook',
            'apigda/*',
            'webhooks/vonage/sms/delivery/*',
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ])->alias([
            'admin' => \App\Http\Middleware\EnsureUserHasAdminAccount::class,
            'super.admin' => \App\Http\Middleware\EnsureUserHasSuperAdminRole::class,
            'customer' => \App\Http\Middleware\EnsureUserHasCustomerAccount::class,
            'laboratory-appointment' => \App\Http\Middleware\EnsureValidLaboratoryAppointment::class,
            'no-duplicate-laboratory-appointment' => \App\Http\Middleware\EnsureNoDuplicateLaboratoryAppointment::class,
            'redirect-complete-user' => \App\Http\Middleware\RedirectIfUserProfileIsComplete::class,
            'redirect-incomplete-user' => \App\Http\Middleware\RedirectIfUserProfileIsIncomplete::class,
            'redirect-if-empty-laboratory-cart-items' => \App\Http\Middleware\RedirectIfEmptyLaboratoryCartItems::class,
            'redirect-if-empty-online-pharmacy-cart-items' => \App\Http\Middleware\RedirectIfEmptyOnlinePharmacyCartItems::class,
            'redirect-if-appointment-confirmed' => \App\Http\Middleware\RedirectIfAppointmentConfirmed::class,
            'phone-verified' => \App\Http\Middleware\EnsurePhoneIsVerified::class,
            'redirect-if-phone-verified' => \App\Http\Middleware\RedirectIfPhoneVerified::class,
            'medical-attention-subscription' => \App\Http\Middleware\RedirectIfMissingMedicalAttentionSubscription::class,
            'documentation' => \App\Http\Middleware\EnsureDocumentationIsAccepted::class,
            // 'password.confirm' => \App\Http\Middleware\BypassPasswordConfirm::class,
            'password.confirm' => \App\Http\Middleware\ExcludePasswordConfirm::class,
            'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
            'bypass.password.confirm' => \App\Http\Middleware\BypassPasswordConfirm::class,
            'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
            'force.json' => \App\Http\Middleware\ForceJsonResponse::class,
            'api.correlation' => \App\Http\Middleware\AssignAkubicaCorrelationId::class,
            'api.customer' => \App\Http\Middleware\EnsureApiCustomer::class,
            'api.token.guard' => \App\Http\Middleware\UseApiTokenGuard::class,
            'api.consumer.authorize' => \App\Http\Middleware\Api\V1\AuthorizeRegisteredConsumer::class,
            'api.consumer.throttle' => \App\Http\Middleware\Api\V1\ThrottleRegisteredConsumer::class,
            'api.payment-link.pat' => \App\Http\Middleware\Api\V1\AuthenticatePaymentLinkPat::class,
            'api.payment-link.authorize' => \App\Http\Middleware\Api\V1\AuthorizePaymentLink::class,
            'api.idempotency' => \App\Http\Middleware\Api\V1\EnforceIdempotencyKey::class,
            'api.audit' => \App\Http\Middleware\Api\V1\InitializeApiV1AuditContext::class,
            'atix.hmac' => \App\Http\Middleware\Api\V1\AuthenticateAtixHmac::class,
            'atix.idempotency' => \App\Http\Middleware\Api\V1\EnforceAtixPhoneLookupIdempotency::class,
            'otp.diagnostic' => \App\Http\Middleware\Api\V1\AddOtpDiagnosticResponseHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        AkubicaApiExceptionHandler::register($exceptions);

        $exceptions->respond(function (Response $response) {
            if ($response->getStatusCode() === 419) {
                return redirect()->route('home');
            }

            return $response;
        });
    })->create();
