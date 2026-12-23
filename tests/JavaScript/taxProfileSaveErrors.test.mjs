import test from "node:test";
import assert from "node:assert/strict";

import { mapTaxProfileExtractionError } from "../../resources/js/lib/taxProfileExtractionErrors.js";
import {
	TAX_PROFILE_SAVE_PASSWORD_CONFIRM_MESSAGE,
	mapTaxProfileSaveErrorMessage,
} from "../../resources/js/lib/taxProfileSaveErrors.js";

test("traduce el 423 de password.confirm al guardar", () => {
	assert.equal(
		mapTaxProfileSaveErrorMessage({
			status: 423,
			message: "Password confirmation required.",
		}),
		TAX_PROFILE_SAVE_PASSWORD_CONFIRM_MESSAGE,
	);
	assert.equal(
		mapTaxProfileSaveErrorMessage({
			message: "Password confirmation required.",
		}),
		TAX_PROFILE_SAVE_PASSWORD_CONFIRM_MESSAGE,
	);
	assert.doesNotMatch(
		mapTaxProfileSaveErrorMessage({
			status: 423,
			message: "Password confirmation required.",
		}),
		/Password confirmation required/i,
	);
});

test("conserva mensajes de validación y sesión", () => {
	assert.equal(
		mapTaxProfileSaveErrorMessage({
			status: 422,
			message: "Ya tienes un perfil fiscal registrado con este RFC.",
		}),
		"Ya tienes un perfil fiscal registrado con este RFC.",
	);
	assert.equal(
		mapTaxProfileSaveErrorMessage({ status: 419 }),
		"La sesión expiró. Actualiza la página e inténtalo nuevamente.",
	);
	assert.equal(
		mapTaxProfileSaveErrorMessage({ status: 500 }),
		"Ocurrió un error en el servidor. Por favor intente nuevamente.",
	);
});

test("traduce el 423 también al extraer la constancia", () => {
	const mapped = mapTaxProfileExtractionError(
		null,
		"Password confirmation required.",
		423,
	);

	assert.equal(mapped.code, "TAX_PROFILE_PASSWORD_CONFIRMATION_REQUIRED");
	assert.match(mapped.message, /confirma tu contraseña/i);
	assert.doesNotMatch(mapped.message, /Password confirmation required/i);
	assert.equal(mapped.clearExtractedData, false);
});
