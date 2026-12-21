<x-mail::message>
@include('emails.laboratory.components.header-logos', [
    'famedic_logo_url' => $famedic_logo_url,
    'laboratorio_logo_url' => $laboratorio_logo_url,
    'laboratorio_marca' => $laboratorio_marca,
])

<p style="margin:0 0 12px;color:#3d4852;font-size:16px;line-height:1.5;">
Hola,
</p>

<p style="margin:0 0 20px;color:#3d4852;font-size:16px;line-height:1.5;">
<b>{{ $sender_name }}</b> te compartió una orden de compra de laboratorio en FAMEDIC. Adjuntamos el PDF de la orden y una liga para consultarla.
</p>

@include('emails.laboratory.components.identification', [
    'consecutivo' => $consecutivo,
    'folio_orden' => $folio_orden,
    'nombre_paciente' => $nombre_paciente,
    'fecha_nacimiento' => $fecha_nacimiento,
    'genero_paciente' => $genero_paciente ?? null,
    'telefono_paciente' => $telefono_paciente ?? null,
])

<p style="margin:16px 0;color:#a0aec0;letter-spacing:1px;font-size:12px;line-height:1;">────────────────────────────────</p>

@include('emails.laboratory.components.purchased-studies', [
    'purchased_studies' => $purchased_studies ?? [],
])

<p style="margin:16px 0;color:#a0aec0;letter-spacing:1px;font-size:12px;line-height:1;">────────────────────────────────</p>

<p style="margin:0 0 12px;color:#3d4852;font-size:16px;line-height:1.5;">
<strong>RESUMEN DE TU COMPRA</strong>
</p>

<p style="margin:0 0 4px;color:#3d4852;font-size:16px;line-height:1.5;">
    🏥 Laboratorio / Marca: {{ $laboratorio_marca }}
</p>
<p style="margin:0 0 4px;color:#3d4852;font-size:16px;line-height:1.5;">
    💳 Estatus de pago: {{ $estatus_pago }}
</p>
<p style="margin:0 0 4px;color:#3d4852;font-size:16px;line-height:1.5;">
    💳 Método de pago: {{ $metodo_pago }}
</p>
@include('emails.laboratory.components.order-totals')
<p style="margin:0 0 16px;color:#3d4852;font-size:16px;line-height:1.5;">
    🛒 Fecha de compra: {{ $fecha_compra }}
</p>

@if (!empty($share_url))
<x-mail::button :url="$share_url" color="primary">
Ver orden de compra
</x-mail::button>

<p style="margin:0 0 20px;color:#3d4852;font-size:14px;line-height:1.5;">
Si el botón no funciona, copia y pega esta liga en tu navegador:<br>
{{ $share_url }}
</p>
@endif

<p style="margin:0 0 12px;color:#3d4852;font-size:16px;line-height:1.5;">
El PDF de la orden de compra va adjunto a este correo.
</p>

<p style="margin:0;color:#3d4852;font-size:16px;line-height:1.5;">
Equipo FAMEDIC
</p>
</x-mail::message>
