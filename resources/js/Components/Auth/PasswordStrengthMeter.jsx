/**
 * Medidor de fortaleza de contraseña (solo informativo, en el cliente).
 * No cambia las reglas de validación del servidor.
 */
export function scorePassword(password) {
	const value = String(password || "");
	const checks = [
		{ key: "length", label: "Mínimo 8 caracteres", ok: value.length >= 8 },
		{ key: "case", label: "Mayúsculas y minúsculas", ok: /[a-z]/.test(value) && /[A-Z]/.test(value) },
		{ key: "number", label: "Al menos un número", ok: /\d/.test(value) },
		{ key: "symbol", label: "Un símbolo (opcional)", ok: /[^A-Za-z0-9]/.test(value) },
	];

	if (!value) return { score: 0, label: "", checks };

	let score = checks.filter((c) => c.ok).length;
	if (value.length < 8) score = Math.min(score, 1);
	if (value.length >= 12 && score >= 3) score = 4;
	score = Math.max(1, Math.min(4, score));

	const labels = { 1: "Débil", 2: "Aceptable", 3: "Segura", 4: "Muy segura" };

	return { score, label: labels[score], checks };
}

export default function PasswordStrengthMeter({ password }) {
	const { score, label, checks } = scorePassword(password);

	if (!password) return null;

	return (
		<div className={"fm-pw-meter s" + score} aria-live="polite">
			<div className="fm-pw-meter-row">
				<div className="fm-pw-meter-bars" aria-hidden="true">
					<i />
					<i />
					<i />
					<i />
				</div>
				<span className="fm-pw-meter-label">{label}</span>
			</div>
			<ul className="fm-pw-reqs">
				{checks.map((check) => (
					<li key={check.key} className={check.ok ? "is-ok" : ""}>
						<span aria-hidden="true">{check.ok ? "✓" : "○"}</span>
						{check.label}
					</li>
				))}
			</ul>
		</div>
	);
}
