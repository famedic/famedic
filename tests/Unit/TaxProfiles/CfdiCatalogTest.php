<?php

use App\Http\Requests\TaxProfiles\StoreTaxProfileRequest;
use App\Support\TaxProfiles\CfdiCatalog;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

beforeEach(function () {
    config([
        'taxregimes.regimes' => [
            '601' => ['name' => 'General de Ley Personas Morales', 'uses' => ['G01', 'G03']],
            '605' => ['name' => 'Sueldos y Salarios', 'uses' => ['D01', 'D02', 'S01']],
            '612' => ['name' => 'Actividades Empresariales y Profesionales', 'uses' => ['G01', 'G03', 'D01', 'S01']],
            '616' => ['name' => 'Sin obligaciones fiscales', 'uses' => ['S01']],
        ],
        'taxregimes.individual_regimes' => ['605', '612', '616'],
        'taxregimes.suggested_uses' => ['D01', 'G03'],
        'taxregimes.uses' => [
            'G01' => 'Adquisición de mercancías.',
            'G03' => 'Gastos en general.',
            'D01' => 'Honorarios médicos, dentales y gastos hospitalarios.',
            'D02' => 'Gastos médicos por incapacidad o discapacidad.',
            'S01' => 'Sin efectos fiscales.',
        ],
    ]);
});

it('solo expone regímenes de personas físicas', function () {
    expect(CfdiCatalog::individualRegimeCodes())->toBe(['605', '612', '616'])
        ->and(CfdiCatalog::individualRegimeCodes())->not->toContain('601');
});

it('filtra los usos de CFDI por régimen', function () {
    expect(CfdiCatalog::usesForRegime('605'))->toBe(['D01', 'D02', 'S01'])
        ->and(CfdiCatalog::isUseAllowedForRegime('G03', '605'))->toBeFalse()
        ->and(CfdiCatalog::isUseAllowedForRegime('D01', '605'))->toBeTrue()
        ->and(CfdiCatalog::isUseAllowedForRegime('G03', '612'))->toBeTrue();
});

it('permite todos los usos cuando el régimen no tiene reglas', function () {
    expect(CfdiCatalog::usesForRegime('999'))->toBe(['G01', 'G03', 'D01', 'D02', 'S01']);
});

it('entrega al frontend usos sin punto final, reglas por régimen y sugeridos', function () {
    $catalog = CfdiCatalog::forFrontend();

    expect($catalog['uses']['G03'])->toBe('Gastos en general')
        ->and($catalog['suggested'])->toBe(['D01', 'G03'])
        ->and($catalog['regimeUses']['605'])->toBe(['D01', 'D02', 'S01']);
});

it('rechaza regímenes de persona moral al guardar un perfil fiscal', function () {
    $messages = (new StoreTaxProfileRequest)->messages();
    $rules = ['tax_regime' => ['required', 'string', Rule::in(CfdiCatalog::individualRegimeCodes())]];

    $moral = Validator::make(['tax_regime' => '601'], $rules, $messages);
    $fisica = Validator::make(['tax_regime' => '612'], $rules, $messages);

    expect($moral->fails())->toBeTrue()
        ->and($moral->errors()->first('tax_regime'))->toBe('Selecciona un régimen fiscal válido para personas físicas.')
        ->and($fisica->fails())->toBeFalse();
});

it('permite elegir cualquier uso del catálogo salvo CP01 y CN01, sin importar el régimen', function () {
    config([
        'taxregimes.uses' => [
            'G01' => 'Adquisición de mercancías.',
            'G03' => 'Gastos en general.',
            'D01' => 'Honorarios médicos, dentales y gastos hospitalarios.',
            'S01' => 'Sin efectos fiscales.',
            'CP01' => 'Pagos',
            'CN01' => 'Nómina',
        ],
        'taxregimes.non_invoice_uses' => ['CP01', 'CN01'],
    ]);

    expect(CfdiCatalog::selectableUses())->toBe(['G01', 'G03', 'D01', 'S01'])
        ->and(CfdiCatalog::isSelectableUse('G03'))->toBeTrue()
        ->and(CfdiCatalog::isSelectableUse('CP01'))->toBeFalse()
        ->and(CfdiCatalog::isSelectableUse('CN01'))->toBeFalse()
        ->and(CfdiCatalog::isSelectableUse(''))->toBeFalse()
        ->and(CfdiCatalog::isSelectableUse(null))->toBeFalse()
        // El agrupamiento por régimen se conserva para ordenar en el front.
        ->and(CfdiCatalog::usesForRegime('605'))->toBe(['D01', 'S01']);
});
