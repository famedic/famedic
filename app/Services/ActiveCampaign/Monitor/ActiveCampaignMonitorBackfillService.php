<?php

namespace App\Services\ActiveCampaign\Monitor;

use App\Models\ActiveCampaignActivityEvent;
use App\Models\ActiveCampaignActivityLog;
use App\Models\ActiveCampaignDispatch;

class ActiveCampaignMonitorBackfillService
{
    /**
     * @return array{
     *     scanned: int,
     *     identifiable: int,
     *     unidentifiable: int,
     *     updated: int,
     *     associations: list<array<string, mixed>>
     * }
     */
    public function run(bool $write, int $limit = 5000): array
    {
        $resolver = app(ActiveCampaignMonitorContextResolver::class);
        $associations = [];
        $identifiable = 0;
        $unidentifiable = 0;
        $updated = 0;

        $logs = ActiveCampaignActivityLog::query()
            ->where(function ($query) {
                $query->whereNull('customer_id')
                    ->orWhereNull('user_id')
                    ->orWhereNull('ac_contact_id')
                    ->orWhereNull('entity_id')
                    ->orWhereNull('cart_id')
                    ->orWhereNull('purchase_id');
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($logs as $log) {
            $resolved = $this->resolve($log, $resolver);
            if ($resolved === []) {
                if ($this->missingParty($log)) {
                    $unidentifiable++;
                }
                continue;
            }

            $changes = [];
            foreach ($resolved as $field => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $current = $log->{$field};
                if ($current === null || $current === '') {
                    $changes[$field] = $value;
                }
            }

            if ($changes === []) {
                if ($this->missingParty($log)) {
                    $unidentifiable++;
                }
                continue;
            }

            $identifiable++;
            $associations[] = [
                'log_id' => $log->id,
                'correlation_id' => $log->correlation_id,
                'changes' => $changes,
            ];

            if ($write) {
                $log->fill($changes);
                $log->save();
                $this->fillEvent($log, $changes);
                $updated++;
            }
        }

        return [
            'scanned' => $logs->count(),
            'identifiable' => $identifiable,
            'unidentifiable' => $unidentifiable,
            'updated' => $updated,
            'associations' => $associations,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolve(ActiveCampaignActivityLog $log, ActiveCampaignMonitorContextResolver $resolver): array
    {
        $fromSiblings = $this->fromSiblings($log);
        $fromEvent = $this->fromEvent($log);
        $fromDispatch = $log->dispatch_id
            ? $resolver->fromDispatch(ActiveCampaignDispatch::query()->find($log->dispatch_id))
            : [];
        $fromContact = $resolver->fromAcContactId($log->ac_contact_id);
        $fromEntity = $this->fromStoredEntity($log, $resolver);

        return $resolver->mergeNonNull(
            $resolver->mergeNonNull($fromSiblings, $fromEvent),
            $resolver->mergeNonNull($fromDispatch, $resolver->mergeNonNull($fromContact, $fromEntity)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function fromSiblings(ActiveCampaignActivityLog $log): array
    {
        if (! $log->correlation_id) {
            return [];
        }

        $sibling = ActiveCampaignActivityLog::query()
            ->where('correlation_id', $log->correlation_id)
            ->where(function ($query) {
                $query->whereNotNull('customer_id')
                    ->orWhereNotNull('user_id')
                    ->orWhereNotNull('ac_contact_id')
                    ->orWhereNotNull('entity_id')
                    ->orWhereNotNull('cart_id')
                    ->orWhereNotNull('purchase_id');
            })
            ->orderBy('id')
            ->first();

        if (! $sibling) {
            return [];
        }

        return array_filter([
            'customer_id' => $sibling->customer_id,
            'user_id' => $sibling->user_id,
            'ac_contact_id' => $sibling->ac_contact_id,
            'entity_type' => $sibling->entity_type,
            'entity_id' => $sibling->entity_id,
            'cart_id' => $sibling->cart_id,
            'purchase_id' => $sibling->purchase_id,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @return array<string, mixed>
     */
    private function fromEvent(ActiveCampaignActivityLog $log): array
    {
        if (! $log->event_id) {
            return [];
        }

        $event = $log->event ?: ActiveCampaignActivityEvent::query()->find($log->event_id);
        if (! $event) {
            return [];
        }

        return array_filter([
            'customer_id' => $event->customer_id,
            'user_id' => $event->user_id,
            'entity_type' => $event->entity_type,
            'entity_id' => $event->entity_id,
            'cart_id' => $event->cart_id,
            'purchase_id' => $event->purchase_id,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @return array<string, mixed>
     */
    private function fromStoredEntity(ActiveCampaignActivityLog $log, ActiveCampaignMonitorContextResolver $resolver): array
    {
        if (! $log->entity_type || ! $log->entity_id) {
            return [];
        }

        $command = match ($log->entity_type) {
            'laboratory_cart_item' => (object) ['item' => \App\Models\LaboratoryCartItem::query()->find($log->entity_id)],
            'medical_attention_subscription' => (object) ['subscription' => \App\Models\MedicalAttentionSubscription::query()->find($log->entity_id)],
            'laboratory_purchase' => (object) ['purchase' => \App\Models\LaboratoryPurchase::query()->find($log->entity_id)],
            'online_pharmacy_purchase' => (object) ['purchase' => \App\Models\OnlinePharmacyPurchase::query()->find($log->entity_id)],
            'invoice' => (object) ['invoice' => \App\Models\Invoice::query()->find($log->entity_id)],
            'contact' => (object) ['contact' => \App\Models\Contact::query()->find($log->entity_id)],
            'laboratory_appointment' => (object) ['appointment' => \App\Models\LaboratoryAppointment::query()->find($log->entity_id)],
            'customer' => (object) ['email' => optional(\App\Models\Customer::query()->with('user')->find($log->entity_id))?->user?->email],
            default => null,
        };

        if (! is_object($command)) {
            return [];
        }

        return $resolver->fromCommand($command);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function fillEvent(ActiveCampaignActivityLog $log, array $changes): void
    {
        if (! $log->event_id) {
            return;
        }

        $event = ActiveCampaignActivityEvent::query()->find($log->event_id);
        if (! $event) {
            return;
        }

        foreach (['customer_id', 'user_id', 'entity_type', 'entity_id', 'cart_id', 'purchase_id'] as $field) {
            if (! empty($changes[$field]) && ($event->{$field} === null || $event->{$field} === '')) {
                $event->{$field} = $changes[$field];
            }
        }

        $event->save();
    }

    private function missingParty(ActiveCampaignActivityLog $log): bool
    {
        return $log->customer_id === null && $log->user_id === null && blank($log->ac_contact_id);
    }

}
