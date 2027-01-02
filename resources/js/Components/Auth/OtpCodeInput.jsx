import { useRef } from "react";

/**
 * Código de verificación en casillas separadas.
 * Mantiene un único valor (string) igual al del campo original,
 * con soporte para pegar el código completo y autocompletado de SMS.
 */
export default function OtpCodeInput({
	value = "",
	onChange,
	length = 6,
	invalid = false,
	dusk,
	autoFocus = true,
}) {
	const refs = useRef([]);
	const digits = Array.from({ length }, (_, i) => value[i] || "");

	const focusBox = (index) => {
		const el = refs.current[Math.max(0, Math.min(length - 1, index))];
		if (el) el.focus();
	};

	const commit = (next) => {
		onChange(next.replace(/\D/g, "").slice(0, length));
	};

	const handleChange = (index, raw) => {
		const cleaned = raw.replace(/\D/g, "");
		if (!cleaned) {
			const next = digits.map((d, i) => (i === index ? "" : d)).join("");
			commit(next);
			return;
		}
		const chars = cleaned.split("");
		const nextDigits = [...digits];
		let cursor = index;
		for (const ch of chars) {
			if (cursor >= length) break;
			nextDigits[cursor] = ch;
			cursor += 1;
		}
		commit(nextDigits.join(""));
		focusBox(cursor);
	};

	const handleKeyDown = (index, e) => {
		if (e.key === "Backspace") {
			e.preventDefault();
			if (digits[index]) {
				commit(digits.map((d, i) => (i === index ? "" : d)).join(""));
			} else if (index > 0) {
				commit(digits.map((d, i) => (i === index - 1 ? "" : d)).join(""));
				focusBox(index - 1);
			}
		} else if (e.key === "ArrowLeft") {
			e.preventDefault();
			focusBox(index - 1);
		} else if (e.key === "ArrowRight") {
			e.preventDefault();
			focusBox(index + 1);
		}
	};

	const handlePaste = (index, e) => {
		const text = e.clipboardData?.getData("text") || "";
		const cleaned = text.replace(/\D/g, "");
		if (!cleaned) return;
		e.preventDefault();
		const start = cleaned.length >= length ? 0 : index;
		const nextDigits = start === 0 ? Array(length).fill("") : [...digits];
		let cursor = start;
		for (const ch of cleaned.split("")) {
			if (cursor >= length) break;
			nextDigits[cursor] = ch;
			cursor += 1;
		}
		commit(nextDigits.join(""));
		focusBox(cursor);
	};

	return (
		<div className={"fm-otp" + (invalid ? " is-invalid" : "")} role="group" aria-label="Código de verificación">
			{digits.map((digit, index) => (
				<input
					key={index}
					ref={(el) => (refs.current[index] = el)}
					dusk={index === 0 ? dusk : undefined}
					type="text"
					inputMode="numeric"
					pattern="[0-9]*"
					autoComplete={index === 0 ? "one-time-code" : "off"}
					aria-label={"Dígito " + (index + 1)}
					maxLength={length}
					required={index === 0}
					autoFocus={autoFocus && index === 0}
					value={digit}
					onChange={(e) => handleChange(index, e.target.value)}
					onKeyDown={(e) => handleKeyDown(index, e)}
					onPaste={(e) => handlePaste(index, e)}
					onFocus={(e) => e.target.select()}
				/>
			))}
		</div>
	);
}
