export function slugify(value) {
	return String(value || "")
		.normalize("NFD")
		.replace(/[\u0300-\u036f]/g, "")
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, "-")
		.replace(/^-+|-+$/g, "")
		.slice(0, 160)
		.replace(/-+$/g, "");
}

export function humanBytes(bytes) {
	if (!bytes && bytes !== 0) return "";
	const units = ["B", "KB", "MB", "GB"];
	let value = bytes;
	let unit = 0;
	while (value >= 1024 && unit < units.length - 1) {
		value /= 1024;
		unit += 1;
	}
	return `${value % 1 === 0 ? value : value.toFixed(1)} ${units[unit]}`;
}

export function uid() {
	if (typeof crypto !== "undefined" && crypto.randomUUID) {
		return `b_${crypto.randomUUID().replace(/-/g, "").slice(0, 16)}`;
	}
	return `b_${Math.random().toString(36).slice(2, 12)}${Date.now().toString(36)}`;
}

export function firstError(errors, keys) {
	for (const key of keys) {
		if (errors?.[key]) return errors[key];
	}
	return null;
}

/** Errores cuyo prefijo coincide (p. ej. "blocks.3."), para marcar el bloque. */
export function errorsWithPrefix(errors, prefix) {
	return Object.entries(errors || {})
		.filter(([key]) => key === prefix.replace(/\.$/, "") || key.startsWith(prefix))
		.map(([, message]) => message);
}
