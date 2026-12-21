<?php

namespace App\Actions\Laboratories;

use App\Models\LaboratoryPurchase;
use App\Models\Transaction;
use App\Services\LaboratoryPreparation\LaboratoryPreparationPresenter;
use App\Support\FamedicPublicContactConfig;
use App\Support\Laboratory\PatientEmailDetails;
use Illuminate\Support\Facades\URL;

/**
 * Datos compartidos entre el correo de confirmación de compra de laboratorio
 * y el PDF de comprobante (misma fuente de verdad).
 */
final class LaboratoryPurchaseConfirmationViewData
{
    /**
     * @return array<string, mixed>
     */
    public static function build(LaboratoryPurchase $purchase, object $notifiable, bool $forPdf = false, ?array $preparationOverride = null): array
    {
        $purchase->loadMissing([
            'laboratoryPurchaseItems',
            'laboratoryAppointment.laboratoryStore',
            'transactions',
        ]);

        $purchase->hydrateLaboratoryPurchaseItemsFeatureLists();

        $appointment = $purchase->laboratoryAppointment;
        $transaction = $purchase->transactions->first();

        $preparation = $preparationOverride ?? app(LaboratoryPreparationPresenter::class)->present($purchase);
        $studies = $preparation['studies'];
        $purchasedStudies = $purchase->laboratoryPurchaseItems
            ->sortBy('id')
            ->values()
            ->map(fn ($item) => [
                'name' => (string) $item->name,
                'price' => formattedCentsPrice((int) $item->price_cents),
                'feature_list' => self::normalizePackageFeatureList($item->feature_list),
            ])
            ->all();

        $patientDetails = PatientEmailDetails::fromPurchase($purchase);

        $famedicLogoUrl = self::assetUrl('images/logo.png', $forPdf);
        $laboratorioLogoUrl = self::assetUrl('images/gda/'.$purchase->brand->imageSrc(), $forPdf);

        $grossCents = (int) $purchase->total_cents;
        $creditCents = $purchase->appliedCouponDiscountCents();
        $netCents = $purchase->netTotalCents();
        $catalogDiscountCents = $purchase->catalogDiscountCents();
        $itemsSubtotalCents = $purchase->itemsSubtotalCents();
        $subtotalCents = $itemsSubtotalCents > 0 ? $itemsSubtotalCents : $grossCents;

        $data = [
            'nombre_usuario' => $notifiable->full_name ?? trim((string) $notifiable->name),
            'consecutivo' => $purchase->gda_consecutivo !== null ? (string) $purchase->gda_consecutivo : '—',
            'folio_orden' => (string) $purchase->gda_order_id,
            'nombre_paciente' => $patientDetails['name'],
            'fecha_nacimiento' => $patientDetails['birth_date'],
            'genero_paciente' => $patientDetails['gender'],
            'telefono_paciente' => $patientDetails['phone'],
            'laboratorio_marca' => $purchase->brand->label(),
            'famedic_logo_url' => $famedicLogoUrl,
            'laboratorio_logo_url' => $laboratorioLogoUrl,
            'estatus_pago' => self::resolvePaymentStatusLabel($transaction, $purchase),
            'metodo_pago' => self::paymentMethodLabel($transaction?->payment_method ?? $transaction?->gateway),
            'subtotal' => formattedCentsPrice($subtotalCents),
            'catalog_discount' => $catalogDiscountCents > 0
                ? formattedCentsPrice($catalogDiscountCents)
                : null,
            'coupon_discount' => $creditCents > 0
                ? formattedCentsPrice($creditCents)
                : null,
            'has_coupon_credit' => $creditCents > 0,
            'credit_applied_message' => $creditCents > 0
                ? 'Se aplicó un crédito a favor de '.formattedCentsPrice($creditCents).'.'
                : null,
            'total' => formattedCentsPrice($netCents),
            'total_gross' => formattedCentsPrice($grossCents),
            'fecha_compra' => $purchase->formatted_created_at ?? '—',
            'preparation' => $preparation,
            'studies' => $studies,
            'purchased_studies' => $purchasedStudies,
            'branches_url' => URL::route('laboratory-stores.index', ['brand' => $purchase->brand->value]),
            ...self::supportContactData(),
        ];

        if ($appointment?->appointment_date) {
            $dt = localizedDate($appointment->appointment_date);
            $store = $appointment->laboratoryStore;

            $data['appointment_date'] = $dt->isoFormat('dddd D [de] MMMM [de] YYYY');
            $data['appointment_time'] = $dt->isoFormat('h:mm a');
            $data['branch_name'] = $store?->name ?? '—';
            $data['branch_address'] = ($store?->address !== null && $store->address !== '') ? $store->address : '—';
        }

        return $data;
    }

    /**
     * @return array{
     *     support_title: string,
     *     support_channel_description: string,
     *     support_whatsapp_display: string,
     *     support_whatsapp_url: string|null,
     *     support_phone_display: string,
     *     support_phone_url: string|null,
     * }
     */
    public static function supportContactData(): array
    {
        $customerService = config('famedic.support.customer_service', []);
        $whatsappE164 = (string) ($customerService['whatsapp_e164'] ?? '');
        $phoneTel = (string) ($customerService['phone_tel'] ?? '');

        return [
            'support_title' => (string) ($customerService['title'] ?? 'Atención a clientes'),
            'support_channel_description' => 'Atención directa por WhatsApp.',
            'support_whatsapp_display' => (string) ($customerService['whatsapp_display'] ?? ''),
            'support_whatsapp_url' => FamedicPublicContactConfig::whatsappUrl(
                $whatsappE164,
                'Hola, necesito ayuda con mi orden de laboratorio Famedic.',
            ),
            'support_phone_display' => (string) ($customerService['phone_display'] ?? ''),
            'support_phone_url' => FamedicPublicContactConfig::telUrl($phoneTel),
        ];
    }

    public static function hasAppointmentForConfirmation(LaboratoryPurchase $purchase): bool
    {
        $purchase->loadMissing('laboratoryAppointment');

        $appointment = $purchase->laboratoryAppointment;

        return $appointment !== null && $appointment->appointment_date !== null;
    }

    /**
     * @param  mixed  $raw  array|string|null desde JSON o cast Eloquent
     * @return list<string>
     */
    public static function normalizePackageFeatureList(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $labels = [];
        foreach ($raw as $entry) {
            if (is_string($entry)) {
                $t = trim($entry);
                if ($t !== '') {
                    $labels[] = $t;
                }
            } elseif (is_array($entry)) {
                $t = trim((string) ($entry['name'] ?? $entry['label'] ?? ''));
                if ($t !== '') {
                    $labels[] = $t;
                }
            }
        }

        return array_values(array_unique($labels));
    }

    protected static function assetUrl(string $path, bool $forPdf): string
    {
        $path = ltrim($path, '/');

        if ($forPdf) {
            return self::assetDataUri($path);
        }

        $base = rtrim((string) config('famedic.email_public_url'), '/');

        return $base.'/'.$path;
    }

    /**
     * Imágenes embebidas en base64 para PDF (DomPDF).
     */
    protected static function assetDataUri(string $path): string
    {
        $absolute = public_path($path);

        if (! is_readable($absolute)) {
            return '';
        }

        $extension = strtolower(pathinfo($absolute, PATHINFO_EXTENSION));

        $mime = match ($extension) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'application/octet-stream',
        };

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($absolute));
    }

    protected static function resolvePaymentStatusLabel(?Transaction $transaction, LaboratoryPurchase $purchase): string
    {
        if ($transaction?->isSuccessfulPayment()) {
            return 'Pagado';
        }

        if ($transaction === null && ! $purchase->trashed()) {
            return 'Pagado';
        }

        return self::paymentStatusLabel($transaction?->payment_status ?? $transaction?->gateway_status);
    }

    protected static function paymentStatusLabel(?string $status): string
    {
        return match (strtolower((string) $status)) {
            'captured', 'completed', 'paid', 'success', 'succeeded' => 'Pagado',
            'pending', 'processing' => 'En proceso',
            'failed', 'declined' => 'No completado',
            'refunded' => 'Reembolsado',
            'credit' => 'Acreditado',
            default => $status ? ucfirst(str_replace('_', ' ', $status)) : '—',
        };
    }

    protected static function paymentMethodLabel(?string $method): string
    {
        return match (strtolower((string) $method)) {
            'paypal' => 'PayPal',
            'efevoopay' => 'EfevooPay',
            'odessa' => 'Caja de ahorro',
            'stripe' => 'Tarjeta',
            'coupon_balance' => 'Crédito a favor',
            default => $method ? ucfirst(str_replace('_', ' ', $method)) : '—',
        };
    }
}
