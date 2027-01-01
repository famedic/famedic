import { useState } from "react";
import clsx from "clsx";

/*
 * Single source of truth for per-brand optical sizing.
 * Stacked marks (Swiss Lab, Jenner) receive extra vertical scale so their
 * wordmarks match the perceived visual weight of balanced/wide marks.
 * Wide marks (Liacsa) receive extra horizontal allowance.
 */
export const BRAND_LOGO_CONFIG = {
	swisslab: { aspectRatio: 1.43, heightScale: 1.22, widthScale: 1.18, orientation: "stacked" },
	jenner: { aspectRatio: 1.4, heightScale: 1.16, widthScale: 1.12, orientation: "stacked" },
	azteca: { aspectRatio: 1.74, heightScale: 1.04, widthScale: 1.08, orientation: "balanced" },
	olab: { aspectRatio: 2.01, heightScale: 1.0, widthScale: 1.05, orientation: "balanced" },
	liacsa: { aspectRatio: 3.14, heightScale: 0.92, widthScale: 1.38, orientation: "wide" },
};

const SIZE_SPECS = {
	xs: { boxH: 32, imgH: 24, maxW: 94, padY: 4, padX: 6 },
	sm: { boxH: 34, imgH: 26, maxW: 102, padY: 4, padX: 7 },
	home: { boxH: 48, imgH: 40, maxW: 140, padY: 4, padX: 8 },
	md: { boxH: 52, imgH: 44, maxW: 150, padY: 4, padX: 9 },
	cmp: { boxH: 56, imgH: 48, maxW: 164, padY: 4, padX: 10 },
	lg: { boxH: 64, imgH: 54, maxW: 186, padY: 5, padX: 11 },
};

function detectBrandKey(brand, logoUrl, label) {
	const raw = [brand, logoUrl, label].filter(Boolean).join(" ").toLowerCase();
	if (raw.includes("swiss")) return "swisslab";
	if (raw.includes("jenner")) return "jenner";
	if (raw.includes("azteca")) return "azteca";
	if (raw.includes("liacsa")) return "liacsa";
	if (raw.includes("olab")) return "olab";
	return null;
}

export default function LabBrandLogo({
	brand = null,
	logoUrl = null,
	label = "",
	color = "#2A9BD8",
	size = "md",
	showName = false,
	className = "",
}) {
	const [failed, setFailed] = useState(false);
	const hasLogo = Boolean(logoUrl) && !failed;

	if (!hasLogo) {
		return (
			<span className={clsx("fm-lab-badge", className)}>
				<span className="fm-lab-dot" style={{ background: color }} />
				<span>{label}</span>
			</span>
		);
	}

	const spec = SIZE_SPECS[size] || SIZE_SPECS.md;
	const brandKey = detectBrandKey(brand, logoUrl, label);
	const cfg = (brandKey && BRAND_LOGO_CONFIG[brandKey]) || {
		aspectRatio: 1.8,
		heightScale: 1,
		widthScale: 1,
		orientation: "balanced",
	};

	// For compact sizes (xs/sm) keep optical boost gentle so dropdowns & chips stay crisp
	const isCompact = size === "xs" || size === "sm";
	const effHScale = isCompact ? 1 + (cfg.heightScale - 1) * 0.65 : cfg.heightScale;
	const imgH = Math.round(spec.imgH * effHScale);
	const boxH = Math.max(spec.boxH, imgH + spec.padY * 2);
	const imgMaxW = Math.round(spec.maxW * cfg.widthScale);

	const boxStyle = {
		"--lab-box-h": boxH + "px",
		"--lab-img-h": imgH + "px",
		"--lab-img-mw": imgMaxW + "px",
		"--lab-pad-y": spec.padY + "px",
		"--lab-pad-x": spec.padX + "px",
	};

	return (
		<span
			className={clsx(
				"fm-lab-logo-wrap",
				"is-" + size,
				brandKey && "is-brand-" + brandKey,
				showName && "with-name",
				className
			)}
		>
			<span className={clsx("fm-lab-logo-box", "is-" + size)} style={boxStyle}>
				<img
					src={logoUrl}
					alt={label}
					title={label}
					className="fm-lab-logo-img"
					decoding="async"
					onError={() => setFailed(true)}
				/>
			</span>
			{showName && <span className="fm-lab-logo-name">{label}</span>}
		</span>
	);
}
