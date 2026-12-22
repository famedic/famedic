/** Mensaje en español para errores de los endpoints de IA del blog. */
export function aiErrorMessage(error) {
	const status = error?.response?.status;
	const data = error?.response?.data;
	if (status === 422 && data?.errors) {
		const first = Object.values(data.errors)[0];
		return Array.isArray(first) ? first[0] : String(first);
	}
	if (status === 429) return "Hiciste demasiadas solicitudes a la IA. Espera un minuto e intenta de nuevo.";
	if (status === 403) return "No tienes permiso para usar el asistente de IA.";
	if (status === 419) return "Tu sesión expiró. Recarga la página e intenta de nuevo.";
	if (data?.message) return data.message;
	if (!error?.response) return "No hay conexión con el servidor. Revisa tu red e intenta de nuevo.";
	return "No se pudo generar la sugerencia con IA. Intenta de nuevo.";
}
