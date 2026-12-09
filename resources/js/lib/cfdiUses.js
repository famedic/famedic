/**
 * Catálogo de Uso de CFDI en el front.
 *
 * Fuente única: el backend (App\Support\TaxProfiles\CfdiCatalog::forFrontend)
 * envía { uses: {código: etiqueta}, regimeUses: {régimen: [códigos]}, suggested: [códigos] }.
 * Este módulo solo ordena y filtra; el backend vuelve a validar al guardar.
 */
export const DEFAULT_SUGGESTED_CFDI_USES = ["D01", "G03"];

function suggestedCodes(catalog) {
	return Array.isArray(catalog?.suggested) && catalog.suggested.length > 0
		? catalog.suggested
		: DEFAULT_SUGGESTED_CFDI_USES;
}

/** Códigos de uso permitidos para un régimen (todos si no hay reglas). */
export function allowedCfdiUses(catalog, regime) {
	const uses = catalog?.uses || {};
	const all = Object.keys(uses);
	const key = regime === null || regime === undefined ? null : String(regime);
	const forRegime = key ? catalog?.regimeUses?.[key] : null;

	if (!Array.isArray(forRegime) || forRegime.length === 0) {
		return all;
	}

	return forRegime.filter((code) => Object.hasOwn(uses, code));
}

/** Opciones para el selector: sugeridos primero, luego el resto en orden del catálogo. */
export function buildCfdiOptions(catalog, regime) {
	const uses = catalog?.uses || {};
	const suggested = suggestedCodes(catalog);
	const allowed = allowedCfdiUses(catalog, regime);
	const toOption = (code, isSuggested) => ({
		value: code,
		label: code,
		description: uses[code] || code,
		suggested: isSuggested,
	});

	return [
		...suggested
			.filter((code) => allowed.includes(code))
			.map((code) => toOption(code, true)),
		...allowed
			.filter((code) => !suggested.includes(code))
			.map((code) => toOption(code, false)),
	];
}

export function isCfdiUseAllowed(catalog, regime, use) {
	return Boolean(use) && allowedCfdiUses(catalog, regime).includes(use);
}

/**
 * Valor inicial: el uso guardado en el perfil si aplica a su régimen;
 * si no, el primer sugerido permitido; si no, el primer permitido.
 */
export function pickDefaultCfdiUse(catalog, profile) {
	if (!profile) return "";

	const options = buildCfdiOptions(catalog, profile.tax_regime);

	if (
		profile.cfdi_use &&
		options.some((option) => option.value === profile.cfdi_use)
	) {
		return profile.cfdi_use;
	}

	return (
		options.find((option) => option.suggested)?.value ??
		options[0]?.value ??
		""
	);
}

/** "Queda 1 día" / "Quedan 5 días". */
export function formatDaysLeft(days) {
	const n = Number(days) || 0;
	return n === 1 ? "Queda 1 día" : `Quedan ${n} días`;
}
