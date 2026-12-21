@php
    $purchasedStudies = array_values($purchased_studies ?? []);
@endphp

<p style="margin:0 0 12px;color:#3d4852;font-size:16px;line-height:1.5;">
<strong>🧪 ESTUDIOS DE LABORATORIO</strong>
</p>

@if (count($purchasedStudies) > 0)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
    <tr>
        <td style="padding:0 8px 8px 0;color:#718096;font-size:13px;line-height:1.4;text-transform:uppercase;letter-spacing:0.02em;">Estudio</td>
        <td style="padding:0 0 8px;color:#718096;font-size:13px;line-height:1.4;text-align:right;text-transform:uppercase;letter-spacing:0.02em;">Precio</td>
    </tr>
    @foreach ($purchasedStudies as $purchasedStudy)
    <tr>
        <td style="padding:8px 8px 8px 0;border-top:1px solid #e2e8f0;color:#2d3748;font-size:16px;line-height:1.5;font-weight:600;">
            {{ $purchasedStudy['name'] ?? '—' }}
            @if (!empty($purchasedStudy['feature_list']) && is_array($purchasedStudy['feature_list']))
                <div style="margin-top:4px;color:#4b5563;font-size:14px;line-height:1.5;font-weight:400;">
                    Incluye: {{ implode(', ', $purchasedStudy['feature_list']) }}
                </div>
            @endif
        </td>
        <td style="padding:8px 0;border-top:1px solid #e2e8f0;color:#2d3748;font-size:16px;line-height:1.5;text-align:right;white-space:nowrap;vertical-align:top;">
            {{ $purchasedStudy['price'] ?? '—' }}
        </td>
    </tr>
    @endforeach
</table>
@else
<p style="margin:0 0 16px;color:#718096;font-size:15px;line-height:1.5;">
Sin estudios registrados en esta orden.
</p>
@endif
