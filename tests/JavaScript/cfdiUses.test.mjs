import test from "node:test";
import assert from "node:assert/strict";

import {
	allowedCfdiUses,
	buildCfdiOptions,
	buildUnavailableCfdiOptions,
	filterCfdiOptions,
	formatDaysLeft,
	isCfdiUseAllowed,
	pickDefaultCfdiUse,
} from "../../resources/js/lib/cfdiUses.js";

const catalog = {
	uses: {
		G01: "Adquisición de mercancías",
		G03: "Gastos en general",
		D01: "Honorarios médicos, dentales y gastos hospitalarios",
		D02: "Gastos médicos por incapacidad o discapacidad",
		S01: "Sin efectos fiscales",
	},
	regimeUses: {
		605: ["D01", "D02", "S01"],
		612: ["G01", "G03", "D01", "D02", "S01"],
	},
	suggested: ["D01", "G03"],
};

test("los sugeridos van primero y marcados", () => {
	const options = buildCfdiOptions(catalog, "612");
	assert.deepEqual(
		options.map((o) => o.value),
		["D01", "G03", "G01", "D02", "S01"],
	);
	assert.equal(options[0].suggested, true);
	assert.equal(options[1].suggested, true);
	assert.equal(options[2].suggested, false);
});

test("filtra por régimen y omite sugeridos no permitidos", () => {
	const options = buildCfdiOptions(catalog, 605);
	assert.deepEqual(
		options.map((o) => o.value),
		["D01", "D02", "S01"],
	);
	assert.equal(isCfdiUseAllowed(catalog, "605", "G03"), false);
	assert.equal(isCfdiUseAllowed(catalog, "605", "D01"), true);
});

test("régimen sin reglas permite todo el catálogo", () => {
	assert.equal(allowedCfdiUses(catalog, "999").length, 5);
	assert.equal(allowedCfdiUses(catalog, null).length, 5);
});

test("precarga el uso guardado si aplica; si no, el primer sugerido", () => {
	assert.equal(
		pickDefaultCfdiUse(catalog, { tax_regime: "612", cfdi_use: "G03" }),
		"G03",
	);
	assert.equal(
		pickDefaultCfdiUse(catalog, { tax_regime: "605", cfdi_use: "G03" }),
		"D01",
	);
	assert.equal(pickDefaultCfdiUse(catalog, null), "");
});

test("texto de días restantes", () => {
	assert.equal(formatDaysLeft(1), "Queda 1 día");
	assert.equal(formatDaysLeft(12), "Quedan 12 días");
});

test("nunca ofrece CP01 (pagos) ni CN01 (nómina)", () => {
	const withPay = {
		...catalog,
		uses: { ...catalog.uses, CP01: "Pagos", CN01: "Nómina" },
		regimeUses: { 605: ["D01", "S01", "CP01", "CN01"] },
	};
	assert.deepEqual(allowedCfdiUses(withPay, "605"), ["D01", "S01"]);
	assert.deepEqual(allowedCfdiUses(withPay, "999"), [
		"G01",
		"G03",
		"D01",
		"D02",
		"S01",
	]);
	assert.equal(isCfdiUseAllowed(withPay, "605", "CP01"), false);
});

test("el buscador filtra por clave o descripción sin acentos ni mayúsculas", () => {
	const options = buildCfdiOptions(
		{
			...catalog,
			uses: { ...catalog.uses, I04: "Equipo de cómputo y accesorios" },
		},
		null,
	);
	assert.deepEqual(
		filterCfdiOptions(options, "COMPUTO").map((o) => o.value),
		["I04"],
	);
	assert.deepEqual(
		filterCfdiOptions(options, "d0").map((o) => o.value),
		["D01", "D02"],
	);
	assert.deepEqual(
		filterCfdiOptions(options, "gastos medicos").map((o) => o.value),
		["D01", "D02"],
	);
	assert.equal(filterCfdiOptions(options, "   ").length, options.length);
	assert.equal(filterCfdiOptions(options, "zzz").length, 0);
});

test("los otros usos del catálogo se listan aparte, sin CP01/CN01", () => {
	const full = {
		...catalog,
		uses: {
			...catalog.uses,
			I04: "Equipo de cómputo y accesorios",
			CP01: "Pagos",
			CN01: "Nómina",
		},
	};
	const unavailable = buildUnavailableCfdiOptions(full, "605");
	assert.deepEqual(
		unavailable.map((o) => o.value),
		["G01", "G03", "I04"],
	);
	assert.ok(unavailable.every((o) => o.unusual === true && !o.disabled));

	// Junto con los compatibles forman el catálogo completo de 22 usos.
	const compatible = buildCfdiOptions(full, "605");
	assert.equal(compatible.length + unavailable.length, 6);
});

test("la búsqueda también filtra los otros usos", () => {
	const full = {
		...catalog,
		uses: { ...catalog.uses, I04: "Equipo de cómputo y accesorios" },
	};
	const unavailable = buildUnavailableCfdiOptions(full, 605);
	assert.deepEqual(
		filterCfdiOptions(unavailable, "COMPUTO").map((o) => o.value),
		["I04"],
	);
});

test("régimen sin reglas: no hay otros usos", () => {
	assert.deepEqual(buildUnavailableCfdiOptions(catalog, "999"), []);
	assert.deepEqual(buildUnavailableCfdiOptions(catalog, null), []);
});
