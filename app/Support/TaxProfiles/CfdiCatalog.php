<?php

namespace App\Support\TaxProfiles;

/**
 * Fuente única de regímenes fiscales (personas físicas) y usos de CFDI permitidos.
 *
 * Lee config/taxregimes.php para que backend y frontend compartan las mismas reglas
 * (evita listas duplicadas en componentes de React).
 */
final class CfdiCatalog
{
    /**
     * Regímenes permitidos para perfiles de pacientes (solo personas físicas).
     *
     * @return array<string, array{name?: string, uses?: array<int, string>}>
     */
    public static function individualRegimes(): array
    {
        $all = config('taxregimes.regimes', []);
        $allowed = config('taxregimes.individual_regimes');

        if (! is_array($all)) {
            return [];
        }

        $normalized = [];
        foreach ($all as $code => $regime) {
            $normalized[(string) $code] = $regime;
        }

        if (! is_array($allowed) || $allowed === []) {
            return $normalized;
        }

        $allowed = array_map('strval', $allowed);

        return array_filter(
            $normalized,
            fn ($regime, $code) => in_array((string) $code, $allowed, true),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * @return array<int, string>
     */
    public static function individualRegimeCodes(): array
    {
        return array_map('strval', array_keys(self::individualRegimes()));
    }

    /**
     * Usos de CFDI válidos para un régimen. Si el régimen no tiene reglas configuradas
     * se permiten todos los usos del catálogo (compatibilidad con perfiles antiguos).
     *
     * @return array<int, string>
     */
    public static function usesForRegime(?string $regime): array
    {
        $uses = config('taxregimes.uses', []);
        $catalog = is_array($uses) ? array_map('strval', array_keys($uses)) : [];
        $regimes = config('taxregimes.regimes', []);
        $definition = ($regime !== null && is_array($regimes)) ? ($regimes[$regime] ?? null) : null;
        $regimeUses = is_array($definition) ? ($definition['uses'] ?? null) : null;

        if (! is_array($regimeUses) || $regimeUses === []) {
            return self::onlyInvoiceUses($catalog);
        }

        return self::onlyInvoiceUses(array_values(array_filter(
            array_map('strval', $regimeUses),
            fn (string $code) => in_array($code, $catalog, true)
        )));
    }

    /**
     * Quita los usos que no aplican a facturas de ingreso (CP01 pagos, CN01 nómina).
     *
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    private static function onlyInvoiceUses(array $codes): array
    {
        $excluded = config('taxregimes.non_invoice_uses', ['CP01', 'CN01']);
        $excluded = is_array($excluded) ? array_map('strval', $excluded) : ['CP01', 'CN01'];

        return array_values(array_filter(
            $codes,
            fn (string $code) => ! in_array($code, $excluded, true)
        ));
    }

    /**
     * Usos que se pueden elegir al solicitar factura: todo el catálogo excepto
     * CP01 (complemento de pago) y CN01 (nómina), sin restringir por régimen.
     * El régimen solo se usa en el front para ordenar y agrupar las opciones.
     *
     * @return array<int, string>
     */
    public static function selectableUses(): array
    {
        $uses = config('taxregimes.uses', []);
        $catalog = is_array($uses) ? array_map('strval', array_keys($uses)) : [];

        return self::onlyInvoiceUses($catalog);
    }

    public static function isSelectableUse(?string $use): bool
    {
        if (! is_string($use) || $use === '') {
            return false;
        }

        return in_array($use, self::selectableUses(), true);
    }

    public static function isUseAllowedForRegime(?string $use, ?string $regime): bool
    {
        if (! is_string($use) || $use === '') {
            return false;
        }

        return in_array($use, self::usesForRegime($regime), true);
    }

    /**
     * Usos sugeridos (se muestran primero y resaltados en el selector).
     *
     * @return array<int, string>
     */
    public static function suggestedUses(): array
    {
        $suggested = config('taxregimes.suggested_uses', ['D01', 'G03']);

        return is_array($suggested) ? array_values(array_map('strval', $suggested)) : ['D01', 'G03'];
    }

    /**
     * Payload para props de Inertia.
     *
     * @return array{uses: array<string, string>, regimeUses: array<string, array<int, string>>, suggested: array<int, string>}
     */
    public static function forFrontend(): array
    {
        $uses = [];
        foreach ((array) config('taxregimes.uses', []) as $code => $label) {
            $uses[(string) $code] = rtrim(trim((string) $label), '.');
        }

        $regimeUses = [];
        foreach (array_keys((array) config('taxregimes.regimes', [])) as $code) {
            $regimeUses[(string) $code] = self::usesForRegime((string) $code);
        }

        return [
            'uses' => $uses,
            'regimeUses' => $regimeUses,
            'suggested' => self::suggestedUses(),
        ];
    }
}
