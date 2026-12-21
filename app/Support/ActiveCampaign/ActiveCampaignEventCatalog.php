<?php

namespace App\Support\ActiveCampaign;

class ActiveCampaignEventCatalog
{
    /**
     * Inventario verificado en código. No incluye automatizaciones internas de ActiveCampaign.
     *
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            self::event('user_registered', 'Registro de usuario', 'RegisteredUserController::store → ActiveCampaignService::newRegistration', 'sync', 'implemented_active', 'POST /contact/sync, /contactLists, /contactTags', 'email, nombre, teléfono, campos 18/19/2/3/6/8/10', 'tag_registro_nuevo (default 3)', 'Siempre que el registro web complete; no consulta ACTIVE_CAMPAIGN_ENABLED', 'ACTIVE_CAMPAIGN_LIST_NEW_USERS'),
            self::event('patient_created', 'Paciente creado', 'ContactObserver::created → SendPatientCreatedToActiveCampaignJob', 'async', 'implemented_active', 'POST /contactTags', 'email de contacto/cliente', 'tag 23', 'Observer activo salvo LocalCheckoutQa', null),
            self::event('laboratory_purchase_completed', 'Compra de laboratorio', 'ActiveCampaignOrderDriver → outbox laboratory_purchase_completed', 'async', 'implemented_conditioned', 'POST /ecomOrders, /contactTags, /fieldValues', 'folio, marca, totales, campos lab', '18, Compra-lab-con-cita, Compra-lab-sin-cita', 'GDA confirmed + ACTIVE_CAMPAIGN_ENABLED + cola', 'cart outbox no es obligatorio para encolar esta compra'),
            self::event('lab_sample_collected', 'Toma de muestra', 'HandleSampleCollectionNotificationAction → TagLaboratoryEmailToActiveCampaignJob', 'async', 'implemented_active', 'POST /contact/sync, /contactTags', 'email', '32 + tag registro 3', 'Notificación GDA de muestra', 'ACTIVE_CAMPAIGN_TAG_LAB_SAMPLE_COLLECTED'),
            self::event('lab_results_available', 'Resultados disponibles', 'LaboratoryResultsNotificationService → TagLaboratoryEmailToActiveCampaignJob', 'async', 'implemented_active', 'POST /contact/sync, /contactTags', 'email', '33 + tag registro 3', 'Liberación de notificación de resultados', 'ACTIVE_CAMPAIGN_TAG_LAB_RESULTS_AVAILABLE'),
            self::event('lab_custom_fields', 'Campos de laboratorio', 'OutboundDispatcher lab_custom_fields', 'async', 'implemented_conditioned', 'POST /fieldValues', 'campos lab configurados', null, 'Requiere ACTIVECAMPAIGN_CART_OUTBOX_ENABLED', 'ACTIVECAMPAIGN_FIELD_LAB_*'),
            self::event('lab_preparation_instructions', 'Indicaciones de preparación', 'LaboratoryPreparationActiveCampaignSync', 'async', 'implemented_conditioned', 'POST /fieldValues', 'estudios_instrucciones (sanitizado en bitácora)', null, 'Outbox + reglas shouldSync', 'ACTIVECAMPAIGN_FIELD_LAB_ESTUDIOS_INSTRUCCIONES'),
            self::event('pharmacy_purchase_completed', 'Compra de farmacia', 'OnlinePharmacyPurchaseObserver → SendOnlinePharmacyPurchaseToActiveCampaignJob', 'async', 'implemented_active', 'POST /ecomOrders, /contactTags', 'pedido farmacia', '17', 'paid_at o status completed', 'ACTIVE_CAMPAIGN_TAG_PHARMACY_PURCHASE_COMPLETED'),
            self::event('membership_activated', 'Membresía activada', 'MedicalAttentionSubscriptionObserver::created', 'async', 'implemented_active', 'GET /contacts, POST /contactTags', 'email', '21', 'Alta de suscripción', null),
            self::event('membership_ended', 'Membresía vencida', 'MedicalAttentionSubscriptionObserver::updated', 'async', 'implemented_active', 'GET /contacts, POST /contactTags', 'email', '22', 'end_date dirty y pasado', null),
            self::event('payment_declined', 'Pago rechazado', 'ActiveCampaignPaymentDriver::handleDeclined', 'sync', 'implemented_active', 'GET contact/tags, POST /contactTags', 'email', 'WA-PagoRechazado', 'Rechazo Efevoo', null),
            self::event('payment_approved', 'Pago aprobado', 'ActiveCampaignPaymentDriver::handleApproved', 'sync', 'implemented_active', 'GET contact/tags, DELETE /contactTags', 'email', 'quita WA-PagoRechazado', 'Cobro Efevoo aprobado', null),
            self::event('cart_item_added', 'Ítem agregado al carrito lab', 'LaboratoryCartItemObserver → SendCartAddedToActiveCampaignJob', 'async', 'implemented_conditioned', 'POST /contactTags', 'email', '19', 'Solo production + enabled', 'ACTIVE_CAMPAIGN_TAG_CART_ADDED'),
            self::event('cart_abandoned_legacy', 'Carrito abandonado (legacy)', 'activecampaign:tag-abandoned-carts → SendCartAbandonedToActiveCampaignJob', 'async', 'implemented_conditioned', 'POST /contact/sync, /contactTags', 'perfil de usuario', '20', 'Flag tag abandoned ON y outbox OFF; default 60 min', 'ACTIVECAMPAIGN_TAG_ABANDONED_CARTS_ENABLED'),
            self::event('cart_abandoned', 'Carrito abandonado (outbox)', 'carts:detect-abandonment → outbox tag_add', 'async', 'implemented_conditioned', 'POST /contactTags (+ site event opcional)', 'cart_id, email', 'tags.cart.abandoned default 20', 'Outbox ON; detector 30 min', 'ACTIVECAMPAIGN_CART_OUTBOX_ENABLED'),
            self::event('cart_resumed', 'Carrito reanudado', 'Outbox cart_resumed', 'async', 'implemented_conditioned', 'DELETE tag / site event', 'cart_id', 'quita abandoned si flag', 'Outbox + CART_TAG_REMOVE o site events', 'ACTIVECAMPAIGN_CART_TAG_REMOVE_ENABLED'),
            self::event('cart_recovered', 'Carrito recuperado', 'Outbox cart_recovered', 'async', 'implemented_conditioned', 'DELETE tag / site event', 'cart_id', 'quita abandoned si flag', 'Outbox + flags de remove/site events', 'ACTIVECAMPAIGN_CART_TAG_REMOVE_ENABLED'),
            self::event('appointment_pending', 'Cita pendiente 5 min', 'carts:detect-appointment-pending', 'async', 'implemented_conditioned', 'tag + site event', 'cart_id', 'Cita pendiente', 'Outbox + APPOINTMENT_SIGNALS', 'ACTIVECAMPAIGN_APPOINTMENT_SIGNALS_ENABLED'),
            self::event('appointment_confirmed', 'Cita confirmada', 'LaboratoryAppointmentObserver', 'async', 'implemented_conditioned', 'site event + campos lab', 'cita/compra', null, 'Outbox + APPOINTMENT_SIGNALS', 'ACTIVECAMPAIGN_APPOINTMENT_SIGNALS_ENABLED'),
            self::event('call_signal', 'Señal de llamada', 'Outbox call_requested / call_attempted', 'async', 'implemented_conditioned', 'tag + site event', 'cart_id', 'Solicito llamada / Intento llamar', 'Outbox + CALL_SIGNALS', 'ACTIVECAMPAIGN_CALL_SIGNALS_ENABLED'),
            self::event('invoice_available', 'Factura disponible', 'InvoiceObserver::created', 'async', 'implemented_active', 'POST /contactTags', 'email', '25', 'Alta de factura', null),
            self::event('coupon_credit', 'Crédito / saldo / promo / beneficiario', 'CouponActiveCampaignDispatcher', 'async', 'implemented_conditioned', 'POST /contactTags, /fieldValues', 'ids internos, montos, estado crédito', 'FM-Credito-*, FM-Promo-*, FM-Benefici*', 'ENABLED + COUPONS_ENABLED; expiring default OFF', 'ACTIVE_CAMPAIGN_COUPONS_ENABLED'),
            self::event('site_tracking_frontend', 'Site tracking frontend', 'Diffuser JS / vgo', 'browser', 'implemented_conditioned', 'diffuser-cdn / trackcmp (navegador)', 'email de usuario no admin', null, 'production/testing en Inertia; no pasa por el cliente HTTP Laravel', null),
            self::event('admin_read', 'Lectura administrativa ActiveCampaign', 'Pantallas Marketing Intelligence / hub', 'sync', 'implemented_active', 'GET /contacts, /tags, /fields, /activities', 'consultas de lectura', null, 'No es un envío de negocio; no se registra salvo contexto de escritura', null),
            self::event('profile_updated', 'Actualización de perfil', '—', '—', 'not_implemented', '—', '—', '—', 'Sin envío al editar perfil', null),
            self::event('login', 'Inicio de sesión', '—', '—', 'not_implemented', '—', '—', '—', 'Sin envío en auth', null),
            self::event('purchase_cancelled', 'Cancelación de compra', '—', '—', 'not_implemented', '—', '—', '—', 'Sin integración AC', null),
            self::event('refund', 'Reembolso', '—', '—', 'not_implemented', '—', '—', '—', 'RefundTransactionAction no envía a AC', null),
            self::event('utm_backend', 'UTMs hacia API', '—', '—', 'not_implemented', '—', '—', '—', 'Sin mapeo backend UTM→AC', null),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        foreach (self::all() as $event) {
            if ($event['key'] === $key) {
                return $event;
            }
        }

        return null;
    }

    public static function functionalName(string $key): string
    {
        return self::find($key)['functional_name'] ?? $key;
    }

    public static function businessEventForJob(string $jobClass): string
    {
        return match ($jobClass) {
            'App\\Jobs\\SendPatientCreatedToActiveCampaignJob' => 'patient_created',
            'App\\Jobs\\SendOnlinePharmacyPurchaseToActiveCampaignJob' => 'pharmacy_purchase_completed',
            'App\\Jobs\\SendMembershipActivatedToActiveCampaignJob' => 'membership_activated',
            'App\\Jobs\\SendMembershipEndedToActiveCampaignJob' => 'membership_ended',
            'App\\Jobs\\SendInvoiceAvailableToActiveCampaignJob' => 'invoice_available',
            'App\\Jobs\\SendCartAddedToActiveCampaignJob' => 'cart_item_added',
            'App\\Jobs\\SendCartAbandonedToActiveCampaignJob' => 'cart_abandoned_legacy',
            'App\\Jobs\\TagLaboratoryEmailToActiveCampaignJob' => 'lab_sample_or_results',
            'App\\Jobs\\ActiveCampaign\\DispatchActiveCampaignOutboundJob' => 'outbox_outbound',
            'App\\Jobs\\ActiveCampaign\\DispatchActiveCampaignCouponEventJob' => 'coupon_credit',
            default => 'unspecified',
        };
    }

    public static function isActiveCampaignJob(string $jobClass): bool
    {
        return str_contains($jobClass, 'ActiveCampaign')
            || str_contains($jobClass, 'ToActiveCampaign');
    }

    /**
     * @return array<string, mixed>
     */
    private static function event(
        string $key,
        string $functionalName,
        string $trigger,
        string $execution,
        string $status,
        string $operation,
        string $payload,
        ?string $tags,
        string $condition,
        ?string $config,
    ): array {
        return [
            'key' => $key,
            'functional_name' => $functionalName,
            'trigger' => $trigger,
            'execution' => $execution,
            'status' => $status,
            'operation' => $operation,
            'payload' => $payload,
            'tags' => $tags,
            'condition' => $condition,
            'config' => $config,
        ];
    }
}
