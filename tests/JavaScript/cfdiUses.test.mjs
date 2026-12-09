import test from "node:test";
import assert from "node:assert/strict";

import {
	allowedCfdiUses,
	buildCfdiOptions,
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
