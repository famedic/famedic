<?php

use App\Http\Controllers\DocumentationAcceptController;
use App\Http\Controllers\DocumentsServiceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceRequests\FiscalCertificateController;
use App\Http\Controllers\InvoiceXmlController;
use App\Http\Controllers\LaboratoryPurchasePdfController;
use App\Http\Controllers\Marketing\MarketingCampaignLinkAuthController;
use App\Http\Controllers\Marketing\MarketingCampaignLinkController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\SharedLaboratoryOrderController;
use App\Http\Controllers\TermsOfServiceController;
use App\Http\Controllers\UserPurchasesController;
use App\Http\Controllers\VendorPaymentController;
use App\Http\Controllers\CityPreferenceController;
use App\Http\Controllers\PackagesController;
use App\Http\Controllers\WelcomeController;
use App\Http\Middleware\EnsureLabResultsOtpVerified;
// use App\Http\Controllers\WebHook\GDAWebHookController;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('welcome');

Route::get('/paquetes', [PackagesController::class, 'index'])->name('packages.index');
Route::post('/ubicacion/ciudad', [CityPreferenceController::class, 'update'])->name('city.select');
Route::post('/ubicacion/lista-espera', [CityPreferenceController::class, 'waitlist'])->middleware('throttle:15,1')->name('city.waitlist');

Route::get('/c/{slug}', MarketingCampaignLinkController::class)
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('campaign-links.show');

Route::get('/c/{slug}/auth', MarketingCampaignLinkAuthController::class)
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('campaign-links.require-auth');

Route::get('/shared/laboratory-orders/{token}', SharedLaboratoryOrderController::class)
    ->where('token', '[A-Fa-f0-9]{64}')
    ->middleware('throttle:30,1')
    ->name('shared.laboratory-orders.show');

// Route::get('/terms-of-service', TermsOfServiceController::class)->name('terms-of-service');
// Route::get('/privacy-policy', PrivacyPolicyController::class)->name('privacy-policy');
Route::get('/documentation-accept', [DocumentationAcceptController::class, 'index'])->name('documentation.accept');
Route::post('/documentation-accept', [DocumentationAcceptController::class, 'store'])->name('documentation.accept.store');

// Rutas de documentos de servicio (TOS, Privacy Policy, ARCO)
Route::get('/terms-of-service', [DocumentsServiceController::class, 'termsOfService'])->name('terms-of-service');
Route::get('/privacy-policy', [DocumentsServiceController::class, 'privacyPolicy'])->name('privacy-policy');
// Route::get('/rights-arco', [DocumentsServiceController::class, 'rightsARCO'])->name('rights-arco');

// Derechos ARCO
Route::get('/derechos-arco', [DocumentsServiceController::class, 'rightsARCO'])->name('rights-arco');
Route::post('/derechos-arco', [DocumentsServiceController::class, 'storeARCO'])->name('store-arco');
Route::get('/derechos-arco/exito', [DocumentsServiceController::class, 'successARCO'])->name('arco-success')->middleware('web');
Route::get('/mis-solicitudes-arco', [DocumentsServiceController::class, 'misSolicitudes'])->name('mis-solicitudes-arco')->middleware('auth');
Route::get('/solicitud-arco/{id}', [DocumentsServiceController::class, 'verSolicitud'])->name('ver-solicitud-arco')->middleware('auth');
Route::get('/descargar-documento/{solicitudId}/{tipo}', [DocumentsServiceController::class, 'descargarDocumento'])->name('descargar-documento-arco')->middleware('auth');

Route::middleware([
    'auth',
    'documentation',
    'redirect-incomplete-user',
    'verified',
    'phone-verified',
    'customer',
])->group(function () {
    Route::get('/home', HomeController::class)->name('home');
    Route::get('/user/purchases', UserPurchasesController::class)->name('user.purchases.index');
    Route::get('/invoice-requests/{invoice_request}/fiscal-certificate', FiscalCertificateController::class)->name('invoice-requests.fiscal-certificate');
    Route::get('/invoice/{invoice}', InvoiceController::class)->name('invoice');
    Route::get('/invoice/{invoice}/xml', InvoiceXmlController::class)->name('invoice.xml');
    Route::get('/vendor-payments/{vendor_payment}', VendorPaymentController::class)->name('vendor-payment');
    Route::get('/laboratory-purchases/{laboratory_purchase}/results', ResultsController::class)
        ->middleware(EnsureLabResultsOtpVerified::class)
        ->name('laboratory-purchases.results');
    Route::get('/laboratory-purchases/{laboratory_purchase}/download-pdf', [LaboratoryPurchasePdfController::class, 'download'])->name('laboratory-purchases.download-pdf');
    Route::post('/laboratory-purchases/{laboratory_purchase}/email-pdf', [LaboratoryPurchasePdfController::class, 'email'])->name('laboratory-purchases.email-pdf');
});

Route::get('/offline', function () {
    return 'offline';
})->name('offline');

if (app()->environment('local')) {
    Route::get(
        '/debug/laboratory-purchase-email/{laboratory_purchase}',
        \App\Http\Controllers\Debug\LaboratoryPurchaseEmailPreviewController::class
    )->name('debug.laboratory-purchase-email');

    Route::get(
        '/debug/laboratory-purchase-pdf/{laboratory_purchase}',
        \App\Http\Controllers\Debug\LaboratoryPurchasePdfPreviewController::class
    )->name('debug.laboratory-purchase-pdf');
}

require __DIR__.'/blog.php';
require __DIR__.'/community.php';
require __DIR__.'/odessa.php';
require __DIR__.'/admin.php';
require __DIR__.'/settings.php';
require __DIR__.'/laboratories.php';
require __DIR__.'/online-pharmacy.php';
require __DIR__.'/medical-attention.php';
require __DIR__.'/auth.php';
require __DIR__.'/webhooks.php';

// Read-only proof that PHP-FPM loaded the same local QA guards as the workers.
Route::get('/__local-checkout-qa/status', function () {
    abort_unless(\App\Support\LocalCheckoutQa::enabled(), 404);
    return response()->json(\App\Support\LocalQaPreflight::inspect());
})->middleware('auth');
