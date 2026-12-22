<?php

namespace App\Exports;

use App\Enums\Gender;
use App\Enums\LaboratoryBrand;
use App\Models\Customer;
use App\Models\FamilyAccount;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryPurchaseItem;
use App\Models\LaboratoryTest;
use App\Models\OdessaAfiliateAccount;
use App\Models\User;
use App\Support\PersonNameTitle;
use Carbon\Carbon;
use Generator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class CustomersWithPatientsExport implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithHeadings, WithTitle
{
    public function __construct(public array $filters = []) {}

    /** @var array{0: ?Carbon, 1: ?Carbon}|null */
    private ?array $resolvedRange = null;

    public function title(): string
    {
        return 'Clientes y pacientes';
    }

    public function generator(): Generator
    {
        $plan = $this->resolveAnchors();

        foreach (array_chunk($plan['ids'], 40) as $titularIds) {
            $titulars = $this->loadTitulars($titularIds);
            $purchases = $this->loadPurchases($titulars);
            $testsByGdaId = $this->loadTests($purchases);

            foreach ($titularIds as $titularId) {
                $titular = $titulars->get($titularId);

                if (! $titular) {
                    continue;
                }

                $relevantCustomerIds = $this->relevantCustomerIds($titular);
                $ownPurchases = $purchases
                    ->filter(fn (LaboratoryPurchase $purchase) => in_array((int) $purchase->customer_id, $relevantCustomerIds, true))
                    ->values();

                foreach ($this->rowsFor($titular, $ownPurchases, $testsByGdaId, $plan['only'][$titularId] ?? null) as $row) {
                    yield $row;
                }
            }
        }
    }

    public function headings(): array
    {
        return [
            'Nombre',
            'Apellido paterno',
            'Apellido materno',
            'Género',
            'Fecha de nacimiento',
            'Edad',
            'Correo electrónico',
            'Teléfono',
            'Tipo de cliente',
            'Membresía médica',
            'Membresía médica titular',
            'Expiración de membresía médica',
            'Compras de laboratorio',
            'Acumulado compras de laboratorio',
            'Compras de farmacia',
            'Acumulado compras de farmacia',
            'Fecha de creación',
            'Fecha de primera compra',
            'Odessa ID',
            'Socio ID',
            'Empresa ID',
            'Tipo de persona',
            'Parentesco',
            'Nombre del paciente',
            'Apellido paterno del paciente',
            'Apellido materno del paciente',
            'Sexo del paciente',
            'Fecha de nacimiento del paciente',
            'Edad del paciente',
            'Origen de la compra',
            'Tiene compras de laboratorio',
            'ID de compra',
            'Folio GDA',
            'Fecha de compra',
            'Marca',
            'Estudio',
            'Categoría',
            'Precio del estudio',
            'Total de la compra',
        ];
    }

    /**
     * @param  Collection<int, LaboratoryPurchase>  $purchases
     * @param  Collection<string, LaboratoryTest>  $testsByGdaId
     * @param  array<int>|null  $onlyFamilyAccountIds
     * @return array<int, array<int, mixed>>
     */
    public function rowsFor(Customer $titular, Collection $purchases, Collection $testsByGdaId, ?array $onlyFamilyAccountIds = null): array
    {
        $people = $this->peopleFor($titular, $onlyFamilyAccountIds);
        $nameIndex = [];

        foreach ($people as $index => $person) {
            if ($person['name_key'] !== '') {
                $nameIndex[$person['name_key']] ??= $index;
            }
        }

        $orderedPurchases = $purchases
            ->sortByDesc(fn (LaboratoryPurchase $purchase) => $purchase->created_at?->getTimestamp() ?? 0)
            ->filter(fn (LaboratoryPurchase $purchase) => $this->purchaseInRange($purchase))
            ->values();

        foreach ($orderedPurchases as $purchase) {
            $matchedIndex = $this->matchPurchaseToPerson($people, $purchase, $nameIndex);

            if ($matchedIndex === null && ($onlyFamilyAccountIds !== null || $this->customersOnly())) {
                continue;
            }

            if ($matchedIndex === null) {
                $person = $this->personFromPurchase($purchase);
                $people[] = $person;
                $matchedIndex = array_key_last($people);

                if ($person['name_key'] !== '') {
                    $nameIndex[$person['name_key']] ??= $matchedIndex;
                }
            }

            $people[$matchedIndex]['purchases'][] = $purchase;
            $people[$matchedIndex]['gender'] ??= $purchase->gender;
            $people[$matchedIndex]['birth_date'] ??= $purchase->birth_date;
        }

        $titularColumns = $this->titularColumns($titular);
        $rows = [];

        foreach ($people as $person) {
            $rows = array_merge($rows, $this->rowsForPerson($titular, $titularColumns, $person, $testsByGdaId));
        }

        return array_values(array_filter($rows, fn (array $row) => $this->rowMatches($row)));
    }

    public function columnFormats(): array
    {
        return [
            'E' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'L' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'N' => NumberFormat::FORMAT_CURRENCY_USD,
            'P' => NumberFormat::FORMAT_CURRENCY_USD,
            'Q' => NumberFormat::FORMAT_DATE_XLSX15,
            'R' => NumberFormat::FORMAT_DATE_XLSX15,
            'AB' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'AH' => NumberFormat::FORMAT_DATE_XLSX15,
            'AL' => NumberFormat::FORMAT_CURRENCY_USD,
            'AM' => NumberFormat::FORMAT_CURRENCY_USD,
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 22,
            'B' => 20,
            'C' => 20,
            'G' => 32,
            'H' => 18,
            'X' => 22,
            'Y' => 20,
            'Z' => 20,
            'AD' => 42,
            'AJ' => 36,
            'AK' => 28,
        ];
    }

    /**
     * @return array{ids: array<int>, only: array<int, array<int>>}
     */
    private function resolveAnchors(): array
    {
        $filtered = Customer::query()
            ->select(['id', 'customerable_type', 'customerable_id', 'created_at'])
            ->filter($this->customerQueryFilters())
            ->orderByDesc('created_at')
            ->get();

        $familyMorphIds = $filtered
            ->where('customerable_type', FamilyAccount::class)
            ->pluck('customerable_id')
            ->filter()
            ->all();

        $familyParents = $familyMorphIds === []
            ? collect()
            : FamilyAccount::query()->whereIn('id', $familyMorphIds)->pluck('customer_id', 'id');

        $expandAll = [];
        $only = [];
        $sortAt = [];

        foreach ($filtered as $customer) {
            if ($customer->customerable_type === FamilyAccount::class) {
                $parentId = (int) ($familyParents[$customer->customerable_id] ?? 0);

                if ($parentId === 0) {
                    continue;
                }

                $only[$parentId][] = (int) $customer->customerable_id;
                $sortAt[$parentId] ??= $customer->created_at;

                continue;
            }

            $expandAll[(int) $customer->id] = true;
            $sortAt[(int) $customer->id] = $customer->created_at;
        }

        foreach (array_keys($expandAll) as $titularId) {
            unset($only[$titularId]);
        }

        foreach ($only as $parentId => $familyIds) {
            $only[$parentId] = array_values(array_unique($familyIds));
        }

        $only = $this->onlyParentsCreatedInRange($only);

        $titularIds = array_keys($expandAll + $only);

        usort($titularIds, function (int $left, int $right) use ($sortAt) {
            $leftTime = isset($sortAt[$left]) ? Carbon::parse($sortAt[$left])->getTimestamp() : 0;
            $rightTime = isset($sortAt[$right]) ? Carbon::parse($sortAt[$right])->getTimestamp() : 0;

            return $rightTime <=> $leftTime;
        });

        return $this->limitAnchorsByPurchases([
            'ids' => $titularIds,
            'only' => $only,
        ]);
    }

    /**
     * @param  array<int>  $ids
     * @return Collection<int, Customer>
     */
    private function loadTitulars(array $ids): Collection
    {
        return Customer::query()
            ->select('customers.*')
            ->with([
                'user',
                'customerable',
                'familyAccounts.customer',
            ])
            ->selectSub(function ($query) {
                $query->from('laboratory_purchases')
                    ->whereColumn('laboratory_purchases.customer_id', 'customers.id')
                    ->whereNull('laboratory_purchases.deleted_at')
                    ->selectRaw('MIN(laboratory_purchases.created_at)');
            }, 'first_laboratory_purchase_at')
            ->selectSub(function ($query) {
                $query->from('online_pharmacy_purchases')
                    ->whereColumn('online_pharmacy_purchases.customer_id', 'customers.id')
                    ->whereNull('online_pharmacy_purchases.deleted_at')
                    ->selectRaw('MIN(online_pharmacy_purchases.created_at)');
            }, 'first_online_pharmacy_purchase_at')
            ->withCount(['laboratoryPurchases', 'onlinePharmacyPurchases'])
            ->withSum('laboratoryPurchases', 'total_cents')
            ->withSum('onlinePharmacyPurchases', 'total_cents')
            ->whereIn('customers.id', $ids)
            ->get()
            ->keyBy(fn (Customer $customer) => (int) $customer->id);
    }

    /**
     * @param  Collection<int, Customer>  $titulars
     * @return Collection<int, LaboratoryPurchase>
     */
    private function loadPurchases(Collection $titulars): Collection
    {
        $customerIds = [];

        foreach ($titulars as $titular) {
            $customerIds = array_merge($customerIds, $this->relevantCustomerIds($titular));
        }

        $customerIds = array_values(array_unique($customerIds));

        if ($customerIds === []) {
            return collect();
        }

        return LaboratoryPurchase::query()
            ->select([
                'id',
                'customer_id',
                'brand',
                'gda_order_id',
                'name',
                'paternal_lastname',
                'maternal_lastname',
                'birth_date',
                'gender',
                'total_cents',
                'created_at',
                'deleted_at',
            ])
            ->with([
                'laboratoryPurchaseItems' => function ($query) {
                    $query->whereNull('deleted_at')->select([
                        'id',
                        'laboratory_purchase_id',
                        'name',
                        'gda_id',
                        'price_cents',
                        'deleted_at',
                    ]);
                },
            ])
            ->whereIn('customer_id', $customerIds)
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @param  Collection<int, LaboratoryPurchase>  $purchases
     * @return Collection<string, LaboratoryTest>
     */
    private function loadTests(Collection $purchases): Collection
    {
        $gdaIds = $purchases
            ->flatMap(fn (LaboratoryPurchase $purchase) => $purchase->laboratoryPurchaseItems->pluck('gda_id'))
            ->filter(fn ($gdaId) => $gdaId !== null && $gdaId !== '')
            ->map(fn ($gdaId) => (string) $gdaId)
            ->unique()
            ->values();

        if ($gdaIds->isEmpty()) {
            return collect();
        }

        return LaboratoryTest::withTrashed()
            ->with([
                'laboratoryTestCategory' => fn ($query) => $query->withTrashed(),
            ])
            ->whereIn('gda_id', $gdaIds->all())
            ->get(['id', 'gda_id', 'laboratory_test_category_id', 'deleted_at'])
            ->keyBy(fn (LaboratoryTest $test) => (string) $test->gda_id);
    }

    /**
     * @return array<int>
     */
    private function relevantCustomerIds(Customer $titular): array
    {
        $ids = [(int) $titular->id];

        foreach ($titular->familyAccounts as $familyAccount) {
            if ($familyAccount->customer?->id) {
                $ids[] = (int) $familyAccount->customer->id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<int>|null  $onlyFamilyAccountIds
     * @return array<int, array<string, mixed>>
     */
    private function peopleFor(Customer $titular, ?array $onlyFamilyAccountIds): array
    {
        $people = [];

        if ($onlyFamilyAccountIds === null || $this->customersOnly()) {
            $user = $titular->user;
            $people[] = $this->blankPerson(
                type: 'Titular',
                kinship: 'Titular',
                name: $user?->name,
                paternalLastname: $user?->paternal_lastname,
                maternalLastname: $user?->maternal_lastname,
                gender: $user?->gender,
                birthDate: $user?->birth_date,
                customerId: (int) $titular->id,
            );
        }

        if ($this->customersOnly()) {
            return $people;
        }

        $families = $titular->familyAccounts->sortBy('id')->values();

        if ($onlyFamilyAccountIds !== null) {
            $allowed = array_flip($onlyFamilyAccountIds);
            $families = $families->filter(fn (FamilyAccount $familyAccount) => isset($allowed[(int) $familyAccount->id]))->values();
        }

        foreach ($families as $familyAccount) {
            $people[] = $this->blankPerson(
                type: 'Familiar',
                kinship: $familyAccount->kinship?->label(),
                name: $familyAccount->name,
                paternalLastname: $familyAccount->paternal_lastname,
                maternalLastname: $familyAccount->maternal_lastname,
                gender: $familyAccount->gender,
                birthDate: $familyAccount->birth_date,
                customerId: $familyAccount->customer?->id ? (int) $familyAccount->customer->id : null,
            );
        }

        return $people;
    }

    /**
     * @param  array<int, array<string, mixed>>  $people
     * @param  array<string, int>  $nameIndex
     */
    private function matchPurchaseToPerson(array $people, LaboratoryPurchase $purchase, array $nameIndex): ?int
    {
        foreach ($people as $index => $person) {
            if ($person['type'] === 'Titular') {
                continue;
            }

            if ($person['customer_id'] && (int) $purchase->customer_id === (int) $person['customer_id']) {
                return $index;
            }
        }

        $nameKey = $this->nameKey($purchase->name, $purchase->paternal_lastname, $purchase->maternal_lastname);

        if ($nameKey !== '' && isset($nameIndex[$nameKey])) {
            return $nameIndex[$nameKey];
        }

        $flexible = [];

        foreach ($people as $index => $person) {
            if ($this->samePerson(
                $purchase->name,
                $purchase->paternal_lastname,
                $purchase->maternal_lastname,
                $person['name'],
                $person['paternal_lastname'],
                $person['maternal_lastname'],
            )) {
                $flexible[] = $index;
            }
        }

        if ($flexible !== []) {
            foreach ($flexible as $index) {
                if ($people[$index]['type'] === 'Titular') {
                    return $index;
                }
            }

            return $flexible[0];
        }

        $byFirstAndPaternal = [];

        foreach ($people as $index => $person) {
            if ($person['type'] === 'Titular') {
                continue;
            }

            if ($this->firstAndPaternalMatch(
                $purchase->name,
                $purchase->paternal_lastname,
                $person['name'],
                $person['paternal_lastname'],
            )) {
                $byFirstAndPaternal[] = $index;
            }
        }

        if (count($byFirstAndPaternal) === 1) {
            return $byFirstAndPaternal[0];
        }

        return null;
    }

    private function samePerson(
        ?string $nameA,
        ?string $paternalA,
        ?string $maternalA,
        ?string $nameB,
        ?string $paternalB,
        ?string $maternalB,
    ): bool {
        $fullA = $this->nameKey($nameA, $paternalA, $maternalA);
        $fullB = $this->nameKey($nameB, $paternalB, $maternalB);

        if ($fullA !== '' && $fullA === $fullB) {
            return true;
        }

        if (! $this->firstAndPaternalMatch($nameA, $paternalA, $nameB, $paternalB)) {
            return false;
        }

        $maternalA = $this->normalizeName($maternalA);
        $maternalB = $this->normalizeName($maternalB);

        return $maternalA === '' || $maternalB === '' || $maternalA === $maternalB;
    }

    private function firstAndPaternalMatch(?string $nameA, ?string $paternalA, ?string $nameB, ?string $paternalB): bool
    {
        $firstA = $this->firstToken($nameA);
        $firstB = $this->firstToken($nameB);
        $paternalA = $this->normalizeName($paternalA);
        $paternalB = $this->normalizeName($paternalB);

        return $firstA !== ''
            && $firstB !== ''
            && $paternalA !== ''
            && $paternalB !== ''
            && $firstA === $firstB
            && $paternalA === $paternalB;
    }

    /**
     * @return array<string, mixed>
     */
    private function personFromPurchase(LaboratoryPurchase $purchase): array
    {
        return $this->blankPerson(
            type: 'Paciente',
            kinship: null,
            name: $purchase->name,
            paternalLastname: $purchase->paternal_lastname,
            maternalLastname: $purchase->maternal_lastname,
            gender: $purchase->gender,
            birthDate: $purchase->birth_date,
            customerId: null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function blankPerson(
        string $type,
        ?string $kinship,
        ?string $name,
        ?string $paternalLastname,
        ?string $maternalLastname,
        mixed $gender,
        mixed $birthDate,
        ?int $customerId,
    ): array {
        return [
            'type' => $type,
            'kinship' => $kinship,
            'name' => $name,
            'paternal_lastname' => $paternalLastname,
            'maternal_lastname' => $maternalLastname,
            'gender' => $gender,
            'birth_date' => $birthDate,
            'customer_id' => $customerId,
            'name_key' => $this->nameKey($name, $paternalLastname, $maternalLastname),
            'purchases' => [],
        ];
    }

    /**
     * @param  array<int, mixed>  $titularColumns
     * @param  array<string, mixed>  $person
     * @param  Collection<string, LaboratoryTest>  $testsByGdaId
     * @return array<int, array<int, mixed>>
     */
    private function rowsForPerson(Customer $titular, array $titularColumns, array $person, Collection $testsByGdaId): array
    {
        $identity = [
            $person['type'],
            $person['kinship'],
            PersonNameTitle::format($person['name']),
            PersonNameTitle::format($person['paternal_lastname']),
            PersonNameTitle::format($person['maternal_lastname']),
            $this->genderLabel($person['gender']),
            $this->excelDateOnly($person['birth_date']),
            $this->age($person['birth_date']),
        ];

        if ($person['purchases'] === []) {
            return [array_merge($titularColumns, $identity, [
                'Sin compras de laboratorio',
                'No',
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
            ])];
        }

        $rows = [];

        foreach ($person['purchases'] as $purchase) {
            $items = $purchase->laboratoryPurchaseItems
                ->filter(fn (LaboratoryPurchaseItem $item) => $item->deleted_at === null)
                ->sortBy('id')
                ->values();

            $purchaseColumns = [
                $this->purchaseOrigin($titular, $person, $purchase),
                'Sí',
                $purchase->id,
                $purchase->gda_order_id,
                $this->excelDateTime($purchase->created_at),
                $this->brandLabel($purchase->brand),
            ];

            if ($items->isEmpty()) {
                $rows[] = array_merge($titularColumns, $identity, $purchaseColumns, [null, null, null, numberCents($purchase->total_cents)]);

                continue;
            }

            foreach ($items as $item) {
                $test = $testsByGdaId->get((string) $item->gda_id);

                $rows[] = array_merge($titularColumns, $identity, $purchaseColumns, [
                    $item->name,
                    $test?->laboratoryTestCategory?->name,
                    numberCents($item->price_cents),
                    numberCents($purchase->total_cents),
                ]);
            }
        }

        return $rows;
    }

    /**
     * @return array<int, mixed>
     */
    private function titularColumns(Customer $customer): array
    {
        $user = $customer->user;
        $birthDate = $customer->customerable_type === FamilyAccount::class
            ? $customer->customerable?->birth_date
            : $user?->birth_date;
        $gender = $customer->customerable_type === FamilyAccount::class
            ? $customer->customerable?->gender
            : $user?->gender;

        return [
            PersonNameTitle::format($customer->customerable_type === FamilyAccount::class ? $customer->customerable?->name : $user?->name),
            PersonNameTitle::format($customer->customerable_type === FamilyAccount::class ? $customer->customerable?->paternal_lastname : $user?->paternal_lastname),
            PersonNameTitle::format($customer->customerable_type === FamilyAccount::class ? $customer->customerable?->maternal_lastname : $user?->maternal_lastname),
            $this->genderLabel($gender),
            $this->excelDateOnly($birthDate),
            $this->age($birthDate),
            $user?->email,
            $this->exportPhone($user),
            $customer->formatted_account_type,
            $customer->medical_attention_identifier,
            $customer->customerable_type === FamilyAccount::class ? $customer->customerable?->parentCustomer?->medical_attention_identifier : null,
            $this->excelDateOnly($customer->medical_attention_subscription_expires_at),
            $customer->laboratory_purchases_count ?? 0,
            numberCents($customer->laboratory_purchases_sum_total_cents ?? 0),
            $customer->online_pharmacy_purchases_count ?? 0,
            numberCents($customer->online_pharmacy_purchases_sum_total_cents ?? 0),
            $this->excelDateTime($customer->created_at),
            ($firstPurchase = $this->resolveFirstPurchaseAt($customer))
                ? $this->excelDateTime($firstPurchase)
                : null,
            $customer->customerable_type === OdessaAfiliateAccount::class ? $customer->customerable?->odessa_identifier : null,
            $customer->customerable_type === OdessaAfiliateAccount::class ? $customer->customerable?->partner_identifier : null,
            $customer->customerable_type === OdessaAfiliateAccount::class ? $customer->customerable?->odessa_afiliated_company_id : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $person
     */
    private function purchaseOrigin(Customer $titular, array $person, LaboratoryPurchase $purchase): string
    {
        if ((int) $purchase->customer_id === (int) $titular->id) {
            return $person['type'] === 'Titular'
                ? 'El titular se compró a sí mismo'
                : 'El titular compró para su paciente';
        }

        return 'El paciente compró por su cuenta';
    }

    private function exportPhone(?User $user): ?string
    {
        $raw = $user?->getRawOriginal('phone');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            return $user->phone?->formatNational();
        } catch (\Throwable) {
            return $raw;
        }
    }

    private function resolveFirstPurchaseAt(Customer $customer): ?Carbon
    {
        $candidates = [];

        if ($customer->first_laboratory_purchase_at) {
            $candidates[] = Carbon::parse($customer->first_laboratory_purchase_at);
        }

        if ($customer->first_online_pharmacy_purchase_at) {
            $candidates[] = Carbon::parse($customer->first_online_pharmacy_purchase_at);
        }

        if ($candidates === []) {
            return null;
        }

        return collect($candidates)->sortBy(fn (Carbon $date) => $date->getTimestamp())->first();
    }

    private function age(mixed $birthDate): ?int
    {
        if (! $birthDate) {
            return null;
        }

        try {
            return Carbon::parse($birthDate)->age;
        } catch (\Throwable) {
            return null;
        }
    }

    private function genderLabel(mixed $gender): ?string
    {
        if ($gender instanceof Gender) {
            return $gender->label();
        }

        if ($gender === null || $gender === '') {
            return null;
        }

        return is_numeric($gender) ? Gender::tryFrom((int) $gender)?->label() : null;
    }

    private function brandLabel(mixed $brand): ?string
    {
        if ($brand instanceof LaboratoryBrand) {
            return $brand->label();
        }

        if ($brand === null || $brand === '') {
            return null;
        }

        return LaboratoryBrand::tryFrom((string) $brand)?->label() ?? (string) $brand;
    }

    private function excelDateOnly(mixed $date): ?float
    {
        if (! $date) {
            return null;
        }

        $carbon = Carbon::parse($date);

        return Date::dateTimeToExcel(Carbon::create(
            (int) $carbon->year,
            (int) $carbon->month,
            (int) $carbon->day,
            0,
            0,
            0
        ));
    }

    private function excelDateTime(mixed $date): ?float
    {
        if (! $date) {
            return null;
        }

        $carbon = Carbon::parse($date)->copy();

        return Date::dateTimeToExcel(localizedDate($carbon) ?? $carbon);
    }

    private function nameKey(?string $name, ?string $paternalLastname, ?string $maternalLastname): string
    {
        $key = $this->normalizeName($name).'|'.$this->normalizeName($paternalLastname).'|'.$this->normalizeName($maternalLastname);

        return $key === '||' ? '' : $key;
    }

    private function firstToken(?string $value): string
    {
        $normalized = $this->normalizeName($value);

        if ($normalized === '') {
            return '';
        }

        return explode(' ', $normalized)[0];
    }

    private function customersOnly(): bool
    {
        return ($this->filters['scope'] ?? '') === 'customers';
    }

    /**
     * @return array<string, mixed>
     */
    private function customerQueryFilters(): array
    {
        $filters = array_intersect_key($this->filters, array_flip([
            'search',
            'type',
            'medical_attention_status',
            'referral_status',
            'verification_status',
        ]));

        if ($this->dateBasis() === 'registered') {
            [$start, $end] = $this->resolvedDateRange();

            if ($start) {
                $filters['start_date'] = $start->toDateString();
            }

            if ($end) {
                $filters['end_date'] = $end->toDateString();
            }
        }

        return $filters;
    }

    /**
     * @param  array{ids: array<int>, only: array<int, array<int>>}  $plan
     * @return array{ids: array<int>, only: array<int, array<int>>}
     */
    private function limitAnchorsByPurchases(array $plan): array
    {
        $status = $this->filters['purchase_status'] ?? 'all';
        $limitToPurchaseDates = $this->dateBasis() === 'purchased' && $this->hasDateRange() && $status !== 'without_purchases';

        if ($status === 'all' && ! $limitToPurchaseDates) {
            return $plan;
        }

        if ($status === 'without_purchases') {
            $withPurchases = $this->titularIdsWithPurchases($plan['ids'], false);
            $plan['ids'] = array_values(array_diff($plan['ids'], $withPurchases));

            return $plan;
        }

        $plan['ids'] = array_values(array_intersect(
            $plan['ids'],
            $this->titularIdsWithPurchases($plan['ids'], $limitToPurchaseDates)
        ));

        return $plan;
    }

    /**
     * @param  array<int>  $titularIds
     * @return array<int>
     */
    private function titularIdsWithPurchases(array $titularIds, bool $limitToRange): array
    {
        if ($titularIds === []) {
            return [];
        }

        [$start, $end] = $this->resolvedDateRange();

        return LaboratoryPurchase::query()
            ->whereIn('customer_id', $titularIds)
            ->when($limitToRange && $start, fn ($query) => $query->where('created_at', '>=', $start->copy()->utc()))
            ->when($limitToRange && $end, fn ($query) => $query->where('created_at', '<=', $end->copy()->utc()))
            ->distinct()
            ->pluck('customer_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function dateBasis(): string
    {
        return 'registered';
    }

    /**
     * @param  array<int, array<int>>  $only
     * @return array<int, array<int>>
     */
    private function onlyParentsCreatedInRange(array $only): array
    {
        if ($only === [] || ! $this->hasDateRange()) {
            return $only;
        }

        [$start, $end] = $this->resolvedDateRange();

        $allowed = Customer::query()
            ->whereIn('id', array_keys($only))
            ->when($start, fn ($query) => $query->where('created_at', '>=', $start->copy()->utc()))
            ->when($end, fn ($query) => $query->where('created_at', '<=', $end->copy()->utc()))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_intersect_key($only, array_flip($allowed));
    }

    private function hasDateRange(): bool
    {
        [$start, $end] = $this->resolvedDateRange();

        return $start !== null || $end !== null;
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function resolvedDateRange(): array
    {
        if ($this->resolvedRange !== null) {
            return $this->resolvedRange;
        }

        $period = $this->filters['period'] ?? 'all';
        $timezone = 'America/Monterrey';
        $now = Carbon::now($timezone);
        $year = (int) ($this->filters['period_year'] ?? $now->year);

        if ($year < 2018 || $year > $now->year + 1) {
            $year = (int) $now->year;
        }

        [$start, $end] = match ($period) {
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_3_months' => [$now->copy()->subMonthsNoOverflow(3)->startOfDay(), $now->copy()->endOfDay()],
            'last_6_months' => [$now->copy()->subMonthsNoOverflow(6)->startOfDay(), $now->copy()->endOfDay()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'last_year' => [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear()],
            'q1' => [Carbon::create($year, 1, 1, 0, 0, 0, $timezone), Carbon::create($year, 3, 31, 23, 59, 59, $timezone)],
            'q2' => [Carbon::create($year, 4, 1, 0, 0, 0, $timezone), Carbon::create($year, 6, 30, 23, 59, 59, $timezone)],
            'q3' => [Carbon::create($year, 7, 1, 0, 0, 0, $timezone), Carbon::create($year, 9, 30, 23, 59, 59, $timezone)],
            'q4' => [Carbon::create($year, 10, 1, 0, 0, 0, $timezone), Carbon::create($year, 12, 31, 23, 59, 59, $timezone)],
            'year_end' => [Carbon::create($year, 11, 1, 0, 0, 0, $timezone), Carbon::create($year, 12, 31, 23, 59, 59, $timezone)],
            'back_to_school' => [Carbon::create($year, 8, 1, 0, 0, 0, $timezone), Carbon::create($year, 9, 30, 23, 59, 59, $timezone)],
            'custom' => [
                filled($this->filters['start_date'] ?? null) ? Carbon::parse($this->filters['start_date'], $timezone)->startOfDay() : null,
                filled($this->filters['end_date'] ?? null) ? Carbon::parse($this->filters['end_date'], $timezone)->endOfDay() : null,
            ],
            default => [null, null],
        };

        return $this->resolvedRange = [$start, $end];
    }

    private function purchaseInRange(LaboratoryPurchase $purchase): bool
    {
        if ($this->dateBasis() !== 'purchased' || ! $this->hasDateRange()) {
            return true;
        }

        [$start, $end] = $this->resolvedDateRange();
        $created = Carbon::parse($purchase->created_at)->timezone('America/Monterrey');

        if ($start && $created->lt($start)) {
            return false;
        }

        if ($end && $created->gt($end)) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function rowMatches(array $row): bool
    {
        if ($this->dateBasis() === 'purchased' && $this->hasDateRange() && ($row[30] ?? null) === 'No') {
            return false;
        }

        $gender = $this->filters['gender'] ?? '';

        if ($gender === 'male' && ($row[26] ?? null) !== 'Masculino') {
            return false;
        }

        if ($gender === 'female' && ($row[26] ?? null) !== 'Femenino') {
            return false;
        }

        $ageBand = $this->filters['age_band'] ?? '';

        if ($ageBand !== '') {
            $age = $row[28] ?? null;

            if (! is_numeric($age)) {
                return false;
            }

            $age = (int) $age;
            $matchesAge = match ($ageBand) {
                'minor' => $age <= 17,
                'adult_young' => $age >= 18 && $age <= 39,
                'adult' => $age >= 40 && $age <= 59,
                'senior' => $age >= 60,
                default => true,
            };

            if (! $matchesAge) {
                return false;
            }
        }

        $origin = $this->filters['purchase_origin'] ?? '';

        if ($origin !== '') {
            $expected = match ($origin) {
                'self' => 'El titular se compró a sí mismo',
                'for_patient' => 'El titular compró para su paciente',
                'patient_own' => 'El paciente compró por su cuenta',
                default => null,
            };

            if ($expected !== null && ($row[29] ?? null) !== $expected) {
                return false;
            }
        }

        $brand = $this->filters['brand'] ?? '';

        if ($brand !== '') {
            $label = LaboratoryBrand::tryFrom($brand)?->label();

            if ($label !== null && ($row[34] ?? null) !== $label) {
                return false;
            }
        }

        return true;
    }

    private function normalizeName(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));
        $value = strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
            'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o', 'ü' => 'u',
            'ñ' => 'n',
        ]);

        return preg_replace('/\s+/', ' ', $value) ?? '';
    }
}
