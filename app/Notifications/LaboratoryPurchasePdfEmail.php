<?php

namespace App\Notifications;

use App\Actions\Laboratories\ResolveLaboratoryPurchasePdfPath;
use App\Models\LaboratoryPurchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LaboratoryPurchasePdfEmail extends Notification implements ShouldQueue
{
    use Queueable;

    private LaboratoryPurchase $laboratoryPurchase;

    private string $senderName;

    private ResolveLaboratoryPurchasePdfPath $resolvePdfPath;

    public function __construct(LaboratoryPurchase $laboratoryPurchase, string $senderName, ResolveLaboratoryPurchasePdfPath $resolvePdfPath)
    {
        $this->laboratoryPurchase = $laboratoryPurchase;
        $this->senderName = $senderName;
        $this->resolvePdfPath = $resolvePdfPath;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->laboratoryPurchase->loadMissing('laboratoryPurchaseItems');

        $binary = $this->resolvePdfPath->binary($this->laboratoryPurchase);
        $filename = $this->resolvePdfPath->filename($this->laboratoryPurchase);

        $displayOrderId = ! empty($this->laboratoryPurchase->gda_order_id)
            ? $this->laboratoryPurchase->gda_order_id
            : "#{$this->laboratoryPurchase->id}";

        $message = (new MailMessage)
            ->subject('Orden de Laboratorio - '.$displayOrderId)
            ->greeting('¡Hola!')
            ->line($this->senderName.' te ha compartido una orden de laboratorio de Famedic.')
            ->line('**Detalles de la orden:**')
            ->line('Folio: **'.$displayOrderId.'**')
            ->line('Paciente: **'.$this->laboratoryPurchase->full_name.'**')
            ->line('**Estudios comprados:**');

        foreach ($this->laboratoryPurchase->laboratoryPurchaseItems as $item) {
            $message->line('• '.$item->name.' — '.$item->formatted_price);
        }

        return $message
            ->line('Total pagado: **'.$this->laboratoryPurchase->formatted_net_total.'**')
            ->line('Puedes encontrar el PDF de la orden adjunto a este correo.')
            ->line('Para más información sobre Famedic, visita nuestra página web.')
            ->attachData($binary, $filename, [
                'mime' => 'application/pdf',
            ]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'laboratory_purchase_id' => $this->laboratoryPurchase->id,
            'sender_name' => $this->senderName,
        ];
    }
}
