<?php

namespace App\Notifications;

use App\Actions\Laboratories\LaboratoryPurchaseConfirmationViewData;
use App\Actions\Laboratories\ResolveLaboratoryPurchasePdfPath;
use App\Models\LaboratoryPurchase;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class LaboratoryPurchaseSharedOrderEmail extends Notification
{
    use Queueable;

    public function __construct(
        protected LaboratoryPurchase $laboratoryPurchase,
        protected string $senderName,
        protected string $shareUrl,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $purchase = $this->laboratoryPurchase->loadMissing([
            'laboratoryPurchaseItems',
            'laboratoryAppointment.laboratoryStore',
            'transactions',
            'customer.user',
        ]);

        $recipient = $purchase->customer?->user ?? (object) [
            'name' => 'Cliente',
            'full_name' => $this->senderName,
        ];

        $data = LaboratoryPurchaseConfirmationViewData::build($purchase, $recipient, false);
        $data['sender_name'] = $this->senderName;
        $data['share_url'] = $this->shareUrl;
        $data['withAppointment'] = LaboratoryPurchaseConfirmationViewData::hasAppointmentForConfirmation($purchase);

        $message = (new MailMessage)
            ->subject('Orden de compra de laboratorio - '.$data['folio_orden'])
            ->markdown('emails.laboratory.purchase-order-shared', $data);

        try {
            $resolver = app(ResolveLaboratoryPurchasePdfPath::class);

            return $message->attachData(
                $resolver->binary($purchase),
                $resolver->filename($purchase),
                ['mime' => 'application/pdf'],
            );
        } catch (\Throwable $exception) {
            Log::warning('laboratory_purchase_share_pdf_attach_failed', [
                'laboratory_purchase_id' => $purchase->id,
                'exception' => $exception::class,
            ]);

            return $message;
        }
    }

    public function toArray(object $notifiable): array
    {
        return [
            'laboratory_purchase_id' => $this->laboratoryPurchase->id,
            'sender_name' => $this->senderName,
        ];
    }
}
