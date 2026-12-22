/**
 * Catálogo de Uso de CFDI en el front.
 *
 * Fuente única: el backend (App\Support\TaxProfiles\CfdiCatalog::forFrontend)
 * envía { uses: {código: etiqueta}, regimeUses: {régimen: [códigos]}, suggested: [códigos] }.
 * Este módulo solo ordena y filtra; el backend vuelve a validar al guardar.
 */
export const DEFAULT_SUGGESTED_CFDI_USES = ["D01", "G03"];

/**
 * Usos del catálogo SAT que no aplican a una factura de ingreso: CP01 (complemento
 * de pago) y CN01 (nómina). El backend ya los quita de regimeUses; esto es un
 * respaldo para cuando no hay reglas del régimen y se usa el catálogo completo.
 */
export const NON_INVOICE_CFDI_USES = ["CP01", "CN01"];

function suggestedCodes(catalog) {
	return Array.isArray(catalog?.suggested) && catalog.suggested.length > 0
		? catalog.suggested
		: DEFAULT_SUGGESTED_CFDI_USES;
}

/** Códigos de uso permitidos para un régimen (todos si no hay reglas). */
export function allowedCfdiUses(catalog, regime) {
	const uses = catalog?.uses || {};
	const all = Object.keys(uses).filter(
		(code) => !NON_INVOICE_CFDI_USES.includes(code),
	);
	const key = regime === null || regime === undefined ? null : String(regime);
	const forRegime = key ? catalog?.regimeUses?.[key] : null;

	if (!Array.isArray(forRegime) || forRegime.length === 0) {
		return all;
	}

	return forRegime.filter(
		(code) =>
			Object.hasOwn(uses, code) && !NON_INVOICE_CFDI_USES.includes(code),
	);
}

/** Normaliza para buscar: minúsculas y sin acentos ("Cómputo" -> "computo"). */
export function normalizeCfdiSearch(text) {
	return String(text ?? "")
		.normalize("NFD")
		.replace(/[\u0300-\u036f]/g, "")
		.toLowerCase()
		.trim();
}

/**
 * Filtra opciones por clave o descripción. Cada palabra de la búsqueda debe
 * aparecer en "CLAVE descripción" (sin importar mayúsculas ni acentos).
 */
export function filterCfdiOptions(options, query) {
	const terms = normalizeCfdiSearch(query).split(/\s+/).filter(Boolean);

	if (terms.length === 0) return options;

	return options.filter((option) => {
		const haystack = normalizeCfdiSearch(
			option.value + " " + (option.description || ""),
		);
		return terms.every((term) => haystack.includes(term));
	});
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

/**
 * Usos del catálogo que NO aplican al régimen del perfil (sin CP01/CN01).
 * Se muestran en un grupo aparte ("otros usos") pero se pueden seleccionar;
 * conviene verificar con el contador que el SAT los acepte para ese régimen.
 * Vacío si el régimen no tiene reglas (entonces todo el catálogo es válido).
 */
export function buildUnavailableCfdiOptions(catalog, regime) {
	const uses = catalog?.uses || {};
	const allowed = allowedCfdiUses(catalog, regime);

	return Object.keys(uses)
		.filter(
			(code) =>
				!NON_INVOICE_CFDI_USES.includes(code) && !allowed.includes(code),
		)
		.map((code) => ({
			value: code,
			label: code,
			description: uses[code] || code,
			suggested: false,
			unusual: true,
		}));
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
