<?php

use App\Enums\Gender;
use App\Enums\Kinship;
use App\Enums\LaboratoryBrand;
use App\Exports\CustomersWithPatientsExport;
use App\Models\Customer;
use App\Models\FamilyAccount;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryPurchaseItem;
use App\Models\LaboratoryTest;
use App\Models\LaboratoryTestCategory;
use App\Models\RegularAccount;
use App\Models\User;
use Carbon\Carbon;

function patientsExportCustomer(): Customer
{
    $user = new User;
    $user->forceFill([
        'name' => 'Juan',
        'paternal_lastname' => 'Perez',
        'maternal_lastname' => 'Gomez',
        'email' => 'juan@example.com',
        'birth_date' => '1980-06-15',
        'gender' => Gender::MALE,
    ]);

    $customer = new Customer;
    $customer->forceFill([
        'id' => 1,
        'customerable_type' => RegularAccount::class,
        'medical_attention_identifier' => 'MED-1',
        'created_at' => Carbon::parse('2024-02-01 15:00:00'),
    ]);
    $customer->setRelation('user', $user);
    $customer->setRelation('customerable', new RegularAccount);
    $customer->laboratory_purchases_count = 3;
    $customer->online_pharmacy_purchases_count = 0;
    $customer->laboratory_purchases_sum_total_cents = 18000;
    $customer->online_pharmacy_purchases_sum_total_cents = 0;

    $anaCustomer = new Customer;
    $anaCustomer->forceFill(['id' => 50]);

    $ana = new FamilyAccount;
    $ana->forceFill([
        'id' => 10,
        'name' => 'Ana',
        'paternal_lastname' => 'Lopez',
        'maternal_lastname' => 'Ruiz',
        'birth_date' => '2016-03-10',
        'gender' => Gender::FEMALE,
        'kinship' => Kinship::CHILD,
        'customer_id' => 1,
    ]);
    $ana->setRelation('customer', $anaCustomer);

    $sofia = new FamilyAccount;
    $sofia->forceFill([
        'id' => 11,
        'name' => 'Sofia',
        'paternal_lastname' => 'Perez',
        'maternal_lastname' => 'Gomez',
        'birth_date' => '1990-01-20',
        'gender' => Gender::FEMALE,
        'kinship' => Kinship::SPOUSE,
        'customer_id' => 1,
    ]);
    $sofia->setRelation('customer', new Customer);

    $customer->setRelation('familyAccounts', collect([$sofia, $ana]));

    return $customer;
}

function patientsExportPurchase(array $attributes, array $items): LaboratoryPurchase
{
    $purchase = new LaboratoryPurchase;
    $purchase->forceFill(array_merge([
        'customer_id' => 1,
        'brand' => LaboratoryBrand::OLAB->value,
        'phone' => '8111111111',
        'phone_country' => 'MX',
        'street' => 'Calle',
        'number' => '1',
        'neighborhood' => 'Centro',
        'state' => 'Nuevo Leon',
        'city' => 'Monterrey',
        'zipcode' => '64000',
        'created_at' => Carbon::parse('2026-01-10 18:00:00'),
    ], $attributes));

    $purchase->setRelation('laboratoryPurchaseItems', collect($items)->map(function (array $item) {
        $model = new LaboratoryPurchaseItem;
        $model->forceFill($item);

        return $model;
    }));

    return $purchase;
}

function patientsExportTests(): \Illuminate\Support\Collection
{
    $hematologia = new LaboratoryTestCategory;
    $hematologia->forceFill(['name' => 'Hematologia']);
    $biometria = new LaboratoryTest;
    $biometria->forceFill(['gda_id' => 'BH']);
    $biometria->setRelation('laboratoryTestCategory', $hematologia);

    $quimica = new LaboratoryTestCategory;
    $quimica->forceFill(['name' => 'Quimica clinica']);
    $glucosa = new LaboratoryTest;
    $glucosa->forceFill(['gda_id' => 'GL']);
    $glucosa->setRelation('laboratoryTestCategory', $quimica);

    return collect([
        'BH' => $biometria,
        'GL' => $glucosa,
    ]);
}

it('lists the holder, relatives and the laboratory studies bought for each person', function () {
    $customer = patientsExportCustomer();
    $purchases = collect([
        patientsExportPurchase([
            'id' => 5,
            'gda_order_id' => 'GDA-TITULAR',
            'name' => 'Juan',
            'paternal_lastname' => 'Perez',
            'maternal_lastname' => 'Gomez',
            'birth_date' => '1980-06-15',
            'gender' => Gender::MALE->value,
            'total_cents' => 10000,
        ], [
            ['id' => 1, 'name' => 'Biometria hematica', 'gda_id' => 'BH', 'price_cents' => 10000, 'deleted_at' => null],
            ['id' => 2, 'name' => 'Estudio cancelado', 'gda_id' => 'XX', 'price_cents' => 500, 'deleted_at' => now()],
        ]),
        patientsExportPurchase([
            'id' => 6,
            'gda_order_id' => 'GDA-HIJA',
            'name' => 'ANA',
            'paternal_lastname' => 'López',
            'maternal_lastname' => 'Ruiz',
            'birth_date' => '2016-03-10',
            'gender' => Gender::FEMALE->value,
            'total_cents' => 8000,
            'created_at' => Carbon::parse('2026-02-02 18:00:00'),
        ], [
            ['id' => 3, 'name' => 'Glucosa', 'gda_id' => 'GL', 'price_cents' => 8000, 'deleted_at' => null],
        ]),
        patientsExportPurchase([
            'id' => 7,
            'gda_order_id' => 'GDA-PACIENTE',
            'name' => 'Luis',
            'paternal_lastname' => 'Diaz',
            'maternal_lastname' => 'Solis',
            'birth_date' => '2001-04-04',
            'gender' => Gender::MALE->value,
            'total_cents' => 12000,
        ], [
            ['id' => 4, 'name' => 'Perfil tiroideo', 'gda_id' => 'PT', 'price_cents' => 12000, 'deleted_at' => null],
        ]),
    ]);

    $rows = (new CustomersWithPatientsExport)->rowsFor($customer, $purchases, patientsExportTests());

    expect($rows)->toHaveCount(4)
        ->and($rows[0])->toHaveCount(count((new CustomersWithPatientsExport)->headings()))
        ->and($rows[0][0])->toBe('Juan')
        ->and($rows[0][3])->toBe('Masculino')
        ->and($rows[0][5])->toBe(Carbon::parse('1980-06-15')->age)
        ->and($rows[0][21])->toBe('Titular')
        ->and($rows[0][26])->toBe('Masculino')
        ->and($rows[0][28])->toBe(Carbon::parse('1980-06-15')->age)
        ->and($rows[0][29])->toBe('El titular se compró a sí mismo')
        ->and($rows[0][30])->toBe('Sí')
        ->and($rows[0][35])->toBe('Biometria hematica')
        ->and($rows[0][36])->toBe('Hematologia')
        ->and($rows[1][21])->toBe('Familiar')
        ->and($rows[1][22])->toBe('Hijo/Hija')
        ->and($rows[1][23])->toBe('Ana')
        ->and($rows[1][26])->toBe('Femenino')
        ->and($rows[1][28])->toBe(Carbon::parse('2016-03-10')->age)
        ->and($rows[1][29])->toBe('El titular compró para su paciente')
        ->and($rows[1][35])->toBe('Glucosa')
        ->and($rows[1][36])->toBe('Quimica clinica')
        ->and($rows[2][23])->toBe('Sofia')
        ->and($rows[2][22])->toBe('Cónyuge')
        ->and($rows[2][26])->toBe('Femenino')
        ->and($rows[2][29])->toBe('Sin compras de laboratorio')
        ->and($rows[2][30])->toBe('No')
        ->and($rows[2][35])->toBeNull()
        ->and($rows[3][21])->toBe('Paciente')
        ->and($rows[3][23])->toBe('Luis')
        ->and($rows[3][26])->toBe('Masculino')
        ->and($rows[3][28])->toBe(Carbon::parse('2001-04-04')->age)
        ->and($rows[3][29])->toBe('El titular compró para su paciente')
        ->and($rows[3][35])->toBe('Perfil tiroideo')
        ->and($rows[3][36])->toBeNull();
});

it('keeps only the requested relative when the customer list is filtered to that family account', function () {
    $customer = patientsExportCustomer();

    $rows = (new CustomersWithPatientsExport)->rowsFor($customer, collect(), patientsExportTests(), [11]);

    expect($rows)->toHaveCount(1)
        ->and($rows[0][0])->toBe('Juan')
        ->and($rows[0][5])->toBe(Carbon::parse('1980-06-15')->age)
        ->and($rows[0][21])->toBe('Familiar')
        ->and($rows[0][23])->toBe('Sofia')
        ->and($rows[0][30])->toBe('No');
});

it('attributes a purchase owned by the relative customer to that relative', function () {
    $customer = patientsExportCustomer();
    $purchase = patientsExportPurchase([
        'id' => 8,
        'customer_id' => 50,
        'gda_order_id' => 'GDA-PROPIA',
        'name' => 'Otra',
        'paternal_lastname' => 'Persona',
        'maternal_lastname' => 'Ajena',
        'birth_date' => '2016-03-10',
        'gender' => Gender::FEMALE->value,
        'total_cents' => 5000,
    ], [
        ['id' => 9, 'name' => 'Examen general de orina', 'gda_id' => 'EGO', 'price_cents' => 5000, 'deleted_at' => null],
    ]);

    $rows = (new CustomersWithPatientsExport)->rowsFor($customer, collect([$purchase]), collect());
    $ana = collect($rows)->first(fn (array $row) => $row[23] === 'Ana');

    expect($ana)->not->toBeNull()
        ->and($ana[29])->toBe('El paciente compró por su cuenta')
        ->and($ana[35])->toBe('Examen general de orina')
        ->and(collect($rows)->first(fn (array $row) => $row[23] === 'Otra'))->toBeNull();
});

it('writes holder and patient names with each word capitalized', function () {
    $customer = patientsExportCustomer();
    $customer->user->forceFill([
        'name' => 'GRISSEL CAROLINA',
        'paternal_lastname' => 'SANCHEZ',
        'maternal_lastname' => 'martinez',
    ]);

    $family = $customer->familyAccounts->first(fn ($account) => $account->name === 'Ana');
    $family->forceFill([
        'name' => 'ana maría',
        'paternal_lastname' => 'lópez',
        'maternal_lastname' => 'ruiz',
    ]);

    $purchase = patientsExportPurchase([
        'id' => 21,
        'gda_order_id' => 'GDA-MAYUS',
        'name' => 'LUIS',
        'paternal_lastname' => 'diaz',
        'maternal_lastname' => 'SOLIS',
        'birth_date' => '2001-04-04',
        'gender' => Gender::MALE->value,
        'total_cents' => 1000,
    ], [
        ['id' => 22, 'name' => 'Glucosa', 'gda_id' => 'GL', 'price_cents' => 1000, 'deleted_at' => null],
    ]);

    $rows = (new CustomersWithPatientsExport)->rowsFor($customer, collect([$purchase]), collect());
    $holder = collect($rows)->first(fn (array $row) => $row[21] === 'Titular');
    $relative = collect($rows)->first(fn (array $row) => $row[21] === 'Familiar' && str_starts_with((string) $row[23], 'Ana'));
    $patient = collect($rows)->first(fn (array $row) => $row[21] === 'Paciente');

    expect($holder[0])->toBe('Grissel Carolina')
        ->and($holder[1])->toBe('Sanchez')
        ->and($holder[2])->toBe('Martinez')
        ->and($holder[23])->toBe('Grissel Carolina')
        ->and($relative[23])->toBe('Ana María')
        ->and($relative[24])->toBe('López')
        ->and($relative[25])->toBe('Ruiz')
        ->and($patient[23])->toBe('Luis')
        ->and($patient[24])->toBe('Diaz')
        ->and($patient[25])->toBe('Solis');
});

it('keeps every purchase when the period filters the customer creation date', function () {
    $customer = patientsExportCustomer();
    $purchases = collect([
        patientsExportPurchase([
            'id' => 5,
            'gda_order_id' => 'GDA-TITULAR',
            'name' => 'Juan',
            'paternal_lastname' => 'Perez',
            'maternal_lastname' => 'Gomez',
            'birth_date' => '1980-06-15',
            'gender' => Gender::MALE->value,
            'total_cents' => 10000,
            'created_at' => Carbon::parse('2026-01-10 18:00:00'),
        ], [
            ['id' => 1, 'name' => 'Biometria hematica', 'gda_id' => 'BH', 'price_cents' => 10000, 'deleted_at' => null],
        ]),
        patientsExportPurchase([
            'id' => 6,
            'gda_order_id' => 'GDA-HIJA',
            'name' => 'Ana',
            'paternal_lastname' => 'Lopez',
            'maternal_lastname' => 'Ruiz',
            'birth_date' => '2016-03-10',
            'gender' => Gender::FEMALE->value,
            'total_cents' => 8000,
            'created_at' => Carbon::parse('2026-02-02 18:00:00'),
            'brand' => 'swisslab',
        ], [
            ['id' => 3, 'name' => 'Glucosa', 'gda_id' => 'GL', 'price_cents' => 8000, 'deleted_at' => null],
        ]),
    ]);

    $holders = (new CustomersWithPatientsExport(['scope' => 'customers']))
        ->rowsFor($customer, $purchases, collect());
    $february = (new CustomersWithPatientsExport([
        'period' => 'custom',
        'date_basis' => 'purchased',
        'start_date' => '2026-02-01',
        'end_date' => '2026-02-28',
    ]))->rowsFor($customer, $purchases, collect());
    $women = (new CustomersWithPatientsExport(['gender' => 'female']))
        ->rowsFor($customer, $purchases, collect());

    expect($holders)->toHaveCount(1)
        ->and($holders[0][21])->toBe('Titular')
        ->and($holders[0][35])->toBe('Biometria hematica')
        ->and(collect($february)->pluck(35)->filter()->sort()->values()->all())->toBe(['Biometria hematica', 'Glucosa'])
        ->and(collect($women)->pluck(23)->unique()->sort()->values()->all())->toBe(['Ana', 'Sofia']);
});

it('treats a middle name as the same holder when the surnames match', function () {
    $customer = patientsExportCustomer();
    $purchase = patientsExportPurchase([
        'id' => 15,
        'gda_order_id' => 'GDA-SEGUNDO-NOMBRE',
        'name' => 'Juan Carlos',
        'paternal_lastname' => 'Perez',
        'maternal_lastname' => 'Gomez',
        'birth_date' => '1980-06-15',
        'gender' => Gender::MALE->value,
        'total_cents' => 9000,
    ], [
        ['id' => 16, 'name' => 'Quimica sanguinea', 'gda_id' => 'QS', 'price_cents' => 9000, 'deleted_at' => null],
    ]);

    $rows = (new CustomersWithPatientsExport)->rowsFor($customer, collect([$purchase]), collect());
    $holder = collect($rows)->first(fn (array $row) => $row[21] === 'Titular' && $row[35] === 'Quimica sanguinea');

    expect($holder)->not->toBeNull()
        ->and($holder[29])->toBe('El titular se compró a sí mismo')
        ->and(collect($rows)->contains(fn (array $row) => $row[23] === 'Juan Carlos'))->toBeFalse();
});

it('attributes a purchase to the only relative who shares the first name and paternal surname', function () {
    $customer = patientsExportCustomer();
    $family = $customer->familyAccounts->first(fn ($account) => $account->name === 'Ana');
    $family->forceFill([
        'gender' => null,
        'birth_date' => null,
    ]);

    $purchase = patientsExportPurchase([
        'id' => 17,
        'gda_order_id' => 'GDA-MATERNO',
        'name' => 'Ana',
        'paternal_lastname' => 'Lopez',
        'maternal_lastname' => 'Otro',
        'birth_date' => '2016-03-10',
        'gender' => Gender::FEMALE->value,
        'total_cents' => 4000,
    ], [
        ['id' => 18, 'name' => 'General de orina', 'gda_id' => 'GO', 'price_cents' => 4000, 'deleted_at' => null],
    ]);

    $rows = (new CustomersWithPatientsExport)->rowsFor($customer, collect([$purchase]), collect());
    $ana = collect($rows)->first(fn (array $row) => $row[23] === 'Ana' && $row[35] === 'General de orina');

    expect($ana)->not->toBeNull()
        ->and($ana[26])->toBe('Femenino')
        ->and($ana[28])->toBe(Carbon::parse('2016-03-10')->age)
        ->and($ana[29])->toBe('El titular compró para su paciente');
});

it('applies the period to the customer creation date even if a purchase basis is sent', function () {
    $export = new CustomersWithPatientsExport([
        'period' => 'custom',
        'date_basis' => 'purchased',
        'start_date' => '2025-01-01',
        'end_date' => '2026-11-30',
    ]);

    $filters = (new ReflectionMethod($export, 'customerQueryFilters'))->invoke($export);

    expect($filters['start_date'])->toBe('2025-01-01')
        ->and($filters['end_date'])->toBe('2026-11-30');
});
