<?php

namespace App\Services\ActiveCampaign\Monitor;

use App\Models\ActiveCampaignDispatch;
use App\Models\Cart;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\LaboratoryAppointment;
use App\Models\LaboratoryCartItem;
use App\Models\LaboratoryNotification;
use App\Models\LaboratoryPurchase;
use App\Models\MedicalAttentionSubscription;
use App\Models\OnlinePharmacyPurchase;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ActiveCampaignMonitorContextResolver
{
    /**
     * @return array<string, mixed>
     */
    public function fromJobCommand(mixed $command, ?ActiveCampaignDispatch $dispatch, string $jobClass): array
    {
        return $this->mergeNonNull(
            $this->fromDispatch($dispatch),
            $this->fromCommand($command),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function fromDispatch(?ActiveCampaignDispatch $dispatch): array
    {
        if (! $dispatch) {
            return [];
        }

        $payload = is_array($dispatch->payload) ? $dispatch->payload : [];
        $purchaseId = in_array($dispatch->related_entity_type, ['laboratory_purchase', 'online_pharmacy_purchase'], true)
            ? $dispatch->related_entity_id
            : ($payload['laboratory_purchase_id'] ?? $payload['purchase_id'] ?? null);

        $cartId = $dispatch->entity_type === 'cart'
            ? $dispatch->entity_id
            : ($payload['cart_id'] ?? null);

        return $this->mergeNonNull([
            'entity_type' => $dispatch->entity_type,
            'entity_id' => $dispatch->entity_id,
            'user_id' => $dispatch->user_id,
            'customer_id' => $dispatch->customer_id,
            'purchase_id' => $purchaseId,
            'purchase_type' => $dispatch->related_entity_type ?: ($payload['purchase_type'] ?? null),
            'cart_id' => $cartId,
            'dispatch_id' => $dispatch->id,
        ], $this->fromEmail($dispatch->email ?? ($payload['email'] ?? null)));
    }

    /**
     * @return array<string, mixed>
     */
    public function fromCommand(mixed $command): array
    {
        if (! is_object($command)) {
            return [];
        }

        if (isset($command->item) && $command->item instanceof LaboratoryCartItem) {
            return $this->fromLaboratoryCartItem($command->item);
        }

        if (isset($command->subscription) && $command->subscription instanceof MedicalAttentionSubscription) {
            return $this->fromSubscription($command->subscription);
        }

        if (isset($command->purchase) && $command->purchase instanceof LaboratoryPurchase) {
            return $this->fromLaboratoryPurchase($command->purchase);
        }

        if (isset($command->purchase) && $command->purchase instanceof OnlinePharmacyPurchase) {
            return $this->fromPharmacyPurchase($command->purchase);
        }

        if (isset($command->invoice) && $command->invoice instanceof Invoice) {
            return $this->fromInvoice($command->invoice);
        }

        if (isset($command->contact) && $command->contact instanceof Contact) {
            return $this->fromPatient($command->contact);
        }

        if (isset($command->appointment) && $command->appointment instanceof LaboratoryAppointment) {
            return $this->fromAppointment($command->appointment);
        }

        if (isset($command->notification) && $command->notification instanceof LaboratoryNotification) {
            return $this->fromNotification($command->notification);
        }

        if (isset($command->email) && is_string($command->email)) {
            return $this->fromEmail($command->email);
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function fromEmail(?string $email): array
    {
        if (! is_string($email) || ! str_contains($email, '@') || str_contains($email, '*')) {
            return [];
        }

        $normalized = mb_strtolower(trim($email));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$normalized])->first();
        if (! $user) {
            return [];
        }

        $customer = $user->customer;

        return array_filter([
            'user_id' => $user->id,
            'customer_id' => $customer?->id,
            'entity_type' => $customer ? 'customer' : 'user',
            'entity_id' => $customer?->id ?? $user->id,
        ], fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    public function fromAcContactId(?string $contactId): array
    {
        if ($contactId === null || $contactId === '' || ! ctype_digit((string) $contactId)) {
            return [];
        }

        if (! Schema::hasColumn('customers', 'ac_contact_id')) {
            return ['ac_contact_id' => (string) $contactId];
        }

        $customer = Customer::query()->where('ac_contact_id', (int) $contactId)->first();

        return $this->mergeNonNull(
            ['ac_contact_id' => (string) $contactId],
            $customer ? [
                'customer_id' => $customer->id,
                'user_id' => $customer->user_id,
                'entity_type' => 'customer',
                'entity_id' => $customer->id,
            ] : [],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function fromCustomer(?Customer $customer): array
    {
        if (! $customer) {
            return [];
        }

        return array_filter([
            'customer_id' => $customer->id,
            'user_id' => $customer->user_id,
            'entity_type' => 'customer',
            'entity_id' => $customer->id,
            'ac_contact_id' => $customer->ac_contact_id ? (string) $customer->ac_contact_id : null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     * @return array<string, mixed>
     */
    public function mergeNonNull(array $left, array $right): array
    {
        foreach ($right as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (! isset($left[$key]) || $left[$key] === null || $left[$key] === '') {
                $left[$key] = $value;
            }
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function fromLaboratoryCartItem(LaboratoryCartItem $item): array
    {
        $item->loadMissing('customer.user');

        $userId = $item->customer?->user_id;

        return $this->mergeNonNull([
            'entity_type' => 'laboratory_cart_item',
            'entity_id' => $item->id,
            'customer_id' => $item->customer_id,
            'user_id' => $userId,
            'cart_id' => $item->cart_id ?? $this->uniqueOpenCartId($userId),
        ], $this->fromCustomer($item->customer));
    }

    /**
     * @return array<string, mixed>
     */
    private function fromSubscription(MedicalAttentionSubscription $subscription): array
    {
        $subscription->loadMissing('customer.user');

        return $this->mergeNonNull([
            'entity_type' => 'medical_attention_subscription',
            'entity_id' => $subscription->id,
            'customer_id' => $subscription->customer_id,
            'user_id' => $subscription->customer?->user_id,
        ], $this->fromCustomer($subscription->customer));
    }

    /**
     * @return array<string, mixed>
     */
    private function fromLaboratoryPurchase(LaboratoryPurchase $purchase): array
    {
        $purchase->loadMissing('customer.user');

        return $this->mergeNonNull([
            'entity_type' => 'laboratory_purchase',
            'entity_id' => $purchase->id,
            'purchase_id' => $purchase->id,
            'purchase_type' => 'laboratory_purchase',
            'customer_id' => $purchase->customer_id,
            'user_id' => $purchase->customer?->user_id,
        ], $this->fromCustomer($purchase->customer));
    }

    /**
     * @return array<string, mixed>
     */
    private function fromPharmacyPurchase(OnlinePharmacyPurchase $purchase): array
    {
        $purchase->loadMissing('customer.user');

        return $this->mergeNonNull([
            'entity_type' => 'online_pharmacy_purchase',
            'entity_id' => $purchase->id,
            'purchase_id' => $purchase->id,
            'purchase_type' => 'online_pharmacy_purchase',
            'customer_id' => $purchase->customer_id,
            'user_id' => $purchase->customer?->user_id,
        ], $this->fromCustomer($purchase->customer));
    }

    /**
     * @return array<string, mixed>
     */
    private function fromInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing('invoiceable');
        $invoiceable = $invoice->invoiceable;
        $customer = is_object($invoiceable) && method_exists($invoiceable, 'customer')
            ? $invoiceable->customer
            : null;

        return $this->mergeNonNull([
            'entity_type' => 'invoice',
            'entity_id' => $invoice->id,
            'purchase_id' => is_object($invoiceable) ? $invoiceable->getKey() : null,
            'purchase_type' => is_object($invoiceable) ? class_basename($invoiceable) : null,
        ], $this->fromCustomer($customer));
    }

    /**
     * @return array<string, mixed>
     */
    private function fromPatient(Contact $contact): array
    {
        $contact->loadMissing('customer.user');

        return $this->mergeNonNull([
            'entity_type' => 'contact',
            'entity_id' => $contact->id,
            'customer_id' => $contact->customer_id,
            'user_id' => $contact->customer?->user_id,
        ], $this->fromCustomer($contact->customer));
    }

    /**
     * @return array<string, mixed>
     */
    private function fromAppointment(LaboratoryAppointment $appointment): array
    {
        $appointment->loadMissing('customer.user');

        return $this->mergeNonNull([
            'entity_type' => 'laboratory_appointment',
            'entity_id' => $appointment->id,
            'customer_id' => $appointment->customer_id,
            'user_id' => $appointment->customer?->user_id,
            'purchase_id' => $appointment->laboratory_purchase_id ?? null,
            'purchase_type' => $appointment->laboratory_purchase_id ? 'laboratory_purchase' : null,
        ], $this->fromCustomer($appointment->customer));
    }

    /**
     * @return array<string, mixed>
     */
    private function fromNotification(LaboratoryNotification $notification): array
    {
        $user = $notification->user ?? ($notification->user_id ? User::query()->find($notification->user_id) : null);

        return $this->mergeNonNull([
            'entity_type' => 'laboratory_notification',
            'entity_id' => $notification->id,
            'user_id' => $user?->id,
            'customer_id' => $user?->customer?->id,
        ], $user?->email ? $this->fromEmail($user->email) : []);
    }

    private function uniqueOpenCartId(?int $userId): ?int
    {
        if (! $userId) {
            return null;
        }

        try {
            $query = Cart::query()->where('user_id', $userId);
            if (Schema::hasColumn('carts', 'completed_at')) {
                $query->whereNull('completed_at');
            }

            $ids = $query->limit(2)->pluck('id');

            return $ids->count() === 1 ? (int) $ids->first() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
