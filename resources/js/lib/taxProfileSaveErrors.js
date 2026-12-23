export const TAX_PROFILE_SAVE_PASSWORD_CONFIRM_MESSAGE =
	"Para guardar el perfil, confirma tu contraseña e inténtalo de nuevo. Tus datos no se perdieron.";

const TECHNICAL_MESSAGE =
	/openai|\bstack\b|exception|\bsql\b|\btrace\b|vendor\\/i;

function isPasswordConfirmationRequired(status, message) {
	if (status === 423) {
		return true;
	}

	return /password confirmation required/i.test(String(message || ""));
}

/**
 * @param {{ status?: number|null, message?: string|null }} input
 * @returns {string}
 */
export function mapTaxProfileSaveErrorMessage({ status = null, message = null } = {}) {
	if (isPasswordConfirmationRequired(status, message)) {
		return TAX_PROFILE_SAVE_PASSWORD_CONFIRM_MESSAGE;
	}

	const text = typeof message === "string" ? message.trim() : "";

	if (status === 419) {
		return (
			text ||
			"La sesión expiró. Actualiza la página e inténtalo nuevamente."
		);
	}

	if (text && !TECHNICAL_MESSAGE.test(text)) {
		return text;
	}

	return "Ocurrió un error en el servidor. Por favor intente nuevamente.";
}
