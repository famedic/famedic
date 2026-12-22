<?php

return [
    'regimes' => [
        '601' => ['name' => 'General de Ley Personas Morales', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'S01', 'CP01']],
        '603' => ['name' => 'Personas Morales con Fines no Lucrativos', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'S01', 'CP01']],
        '605' => ['name' => 'Sueldos y Salarios e Ingresos Asimilados a Salarios', 'uses' => ['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01', 'CN01']],
        '606' => ['name' => 'Arrendamiento', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01']],
        '607' => ['name' => 'Régimen de Enajenación o Adquisición de Bienes', 'uses' => ['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01']],
        '608' => ['name' => 'Demás ingresos', 'uses' => ['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01']],
        '610' => ['name' => 'Residentes en el Extranjero sin Establecimiento Permanente en México', 'uses' => ['S01', 'CP01']],
        '611' => ['name' => 'Ingresos por Dividendos (socios y accionistas)', 'uses' => ['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01']],
        '612' => ['name' => 'Personas Físicas con Actividades Empresariales y Profesionales', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01']],
        '614' => ['name' => 'Ingresos por intereses', 'uses' => ['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01']],
        '615' => ['name' => 'Régimen de los ingresos por obtención de premios', 'uses' => ['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01']],
        '616' => ['name' => 'Sin obligaciones fiscales', 'uses' => ['G02', 'S01', 'CP01']],
        '620' => ['name' => 'Sociedades Cooperativas de Producción que optan por diferir sus ingresos', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'S01', 'CP01']],
        '621' => ['name' => 'Incorporación Fiscal', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'S01', 'CP01']],
        '622' => ['name' => 'Actividades Agrícolas, Ganaderas, Silvícolas y Pesqueras', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'S01', 'CP01']],
        '623' => ['name' => 'Opcional para Grupos de Sociedades', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'S01', 'CP01']],
        '624' => ['name' => 'Coordinados', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'S01', 'CP01']],
        '625' => ['name' => 'Régimen de las Actividades Empresariales con ingresos a través de Plataformas Tecnológicas', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10', 'S01', 'CP01']],
        '626' => ['name' => 'Régimen Simplificado de Confianza', 'uses' => ['G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08', 'S01', 'CP01']],
    ],
    // Regímenes que Famedic acepta en perfiles de pacientes (solo personas físicas).
    'individual_regimes' => ['605', '606', '607', '608', '610', '611', '612', '614', '615', '616', '621', '625', '626'],

    // Usos del catálogo SAT que no aplican a una factura de ingreso (tipo I):
    // CP01 es exclusivo del complemento de pago y CN01 del recibo de nómina.
    // Se conservan en 'uses' para mostrar etiquetas, pero no se ofrecen ni se aceptan
    // al solicitar factura.
    'non_invoice_uses' => ['CP01', 'CN01'],

    // Usos de CFDI que se sugieren primero al solicitar factura.
    'suggested_uses' => ['D01', 'G03'],

    'uses' => [
        'G01' => 'Adquisición de mercancías.',
        'G02' => 'Devoluciones, descuentos o bonificaciones.',
        'G03' => 'Gastos en general.',
        'I01' => 'Construcciones.',
        'I02' => 'Mobiliario y equipo de oficina por inversiones.',
        'I03' => 'Equipo de transporte.',
        'I04' => 'Equipo de computo y accesorios.',
        'I05' => 'Dados, troqueles, moldes, matrices y herramental.',
        'I06' => 'Comunicaciones telefónicas.',
        'I07' => 'Comunicaciones satelitales.',
        'I08' => 'Otra maquinaria y equipo.',
        'D01' => 'Honorarios médicos, dentales y gastos hospitalarios.',
        'D02' => 'Gastos médicos por incapacidad o discapacidad.',
        'D03' => 'Gastos funerales.',
        'D04' => 'Donativos.',
        'D05' => 'Intereses reales efectivamente pagados por créditos hipotecarios (casa habitación).',
        'D06' => 'Aportaciones voluntarias al SAR.',
        'D07' => 'Primas por seguros de gastos médicos.',
        'D08' => 'Gastos de transportación escolar obligatoria.',
        'D09' => 'Depósitos en cuentas para el ahorro, primas que tengan como base planes de pensiones.',
        'D10' => 'Pagos por servicios educativos (colegiaturas).',
        'S01' => 'Sin efectos fiscales.',
        'CP01' => 'Pagos',
        'CN01' => 'Nómina',
    ]
];
