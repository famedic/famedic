/**
 * Iconos de línea para Educación en Salud (claves en
 * app/Support/Blog/HealthEducationIcons.php). Trazo 24x24 estilo "outline".
 */
const ICONS = {
	"heart-pulse": [
		"M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z",
		"M3.22 12H9.5l.5-1 2 4.5 2-7 1.5 3.5h5.27",
	],
	flask: ["M9 3h6", "M10 3v6.5L4.5 19a1.5 1.5 0 0 0 1.3 2.2h12.4a1.5 1.5 0 0 0 1.3-2.2L14 9.5V3", "M7 15h10"],
	apple: [
		"M12 20.94c1.5 0 2.75 1.06 4 1.06 3 0 6-8 6-12.22A4.91 4.91 0 0 0 17 5c-2.22 0-4 1.44-5 2-1-.56-2.78-2-5-2a4.9 4.9 0 0 0-5 4.78C2 14 5 22 8 22c1.25 0 2.5-1.06 4-1.06Z",
		"M10 2c1 .5 2 2 2 5",
	],
	dumbbell: ["M6.5 6.5v11", "M17.5 6.5v11", "M3.5 9v6", "M20.5 9v6", "M6.5 12h11"],
	person: [{ circle: [12, 5, 2] }, "m9 21 3-7 3 7", "M5 9l7 2 7-2", "M12 11v3"],
	baby: [
		"M9 12h.01",
		"M15 12h.01",
		"M10 16c.5.3 1.2.5 2 .5s1.5-.2 2-.5",
		"M19 6.3a9 9 0 0 1 1.8 3.9 2 2 0 0 1 0 3.6 9 9 0 0 1-17.6 0 2 2 0 0 1 0-3.6A9 9 0 0 1 12 3c2 0 3.5 1.1 3.5 2.5s-.9 2.5-2 2.5c-.8 0-1.5-.4-1.5-1",
	],
	brain: [
		"M12 5a3 3 0 1 0-5.997.125 4 4 0 0 0-2.526 5.77 4 4 0 0 0 .556 6.588A4 4 0 1 0 12 18Z",
		"M12 5a3 3 0 1 1 5.997.125 4 4 0 0 1 2.526 5.77 4 4 0 0 1-.556 6.588A4 4 0 1 1 12 18Z",
		"M12 5v13",
		"M8.5 9.5a2.5 2.5 0 0 0 0 5",
		"M15.5 9.5a2.5 2.5 0 0 1 0 5",
	],
	"shield-check": [
		"M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z",
		"m9 12 2 2 4-4",
	],
	users: ["M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2", { circle: [9, 7, 4] }, "M22 21v-2a4 4 0 0 0-3-3.87", "M16 3.13a4 4 0 0 1 0 7.75"],
	lotus: ["M12 20c-4 0-8-2-9-6 3 0 6 1 9 4 3-3 6-4 9-4-1 4-5 6-9 6Z", "M12 18c-2.2-3-2.2-7.5 0-11 2.2 3.5 2.2 8 0 11Z"],
	run: [{ circle: [15, 4, 2] }, "m13 8-3 4 3 3-2 6", "M10 12 6 13", "m13 8 4 3 3-1", "M13 15l4 1 1 4"],
	bed: ["M2 4v16", "M2 8h18a2 2 0 0 1 2 2v10", "M2 17h20", "M6 8v9"],
	droplet: ["M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"],
	calendar: [{ rect: [3, 4, 18, 18, 2] }, "M16 2v4", "M8 2v4", "M3 10h18", "m9 16 2 2 4-4"],
	stethoscope: [
		"M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6 6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3",
		"M8 15v1a6 6 0 0 0 6 6 6 6 0 0 0 6-6v-4",
		{ circle: [20, 10, 2] },
	],
	clipboard: [{ rect: [8, 2, 8, 4, 1] }, "M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2", "M9 12h6", "M9 16h6"],
	sun: [{ circle: [12, 12, 4] }, "M12 2v2", "M12 20v2", "m4.93 4.93 1.41 1.41", "m17.66 17.66 1.41 1.41", "M2 12h2", "M20 12h2", "m6.34 17.66-1.41 1.41", "m19.07 4.93-1.41 1.41"],
	leaf: ["M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z", "M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"],
	search: [{ circle: [11, 11, 7] }, "m20 20-3.5-3.5"],
	clock: [{ circle: [12, 12, 9] }, "M12 7v5l3 2"],
	"arrow-right": ["M5 12h14", "m13 6 6 6-6 6"],
	mail: [{ rect: [2, 4, 20, 16, 2] }, "m22 7-10 6L2 7"],
	link: ["M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71", "M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"],
	home: ["m3 10 9-7 9 7v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z", "M9 22V12h6v10"],
	"graduation-cap": ["M22 10 12 5 2 10l10 5 10-5Z", "M6 12v5c3 3 9 3 12 0v-5", "M22 10v6"],
	sparkles: ["m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3L12 3Z"],
};

export const HEALTH_ICON_KEYS = Object.keys(ICONS);

export default function HealthIcon({ name, className = "size-6", strokeWidth = 1.75, ...props }) {
	const shapes = ICONS[name] || ICONS["heart-pulse"];

	return (
		<svg
			xmlns="http://www.w3.org/2000/svg"
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth={strokeWidth}
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			className={className}
			{...props}
		>
			{shapes.map((shape, index) => {
				if (typeof shape === "string") return <path key={index} d={shape} />;
				if (shape.circle) {
					const [cx, cy, r] = shape.circle;
					return <circle key={index} cx={cx} cy={cy} r={r} />;
				}
				const [x, y, width, height, rx] = shape.rect;
				return <rect key={index} x={x} y={y} width={width} height={height} rx={rx} />;
			})}
		</svg>
	);
}

/** Clases completas por color de tema (Tailwind necesita literales). */
export const TOPIC_COLORS = {
	blue: { pill: "bg-blue-100 text-blue-700", icon: "text-[#1D6FE0]", soft: "bg-blue-50" },
	green: { pill: "bg-emerald-100 text-emerald-700", icon: "text-emerald-600", soft: "bg-emerald-50" },
	purple: { pill: "bg-violet-100 text-violet-700", icon: "text-violet-600", soft: "bg-violet-50" },
	sky: { pill: "bg-sky-100 text-sky-700", icon: "text-sky-600", soft: "bg-sky-50" },
	amber: { pill: "bg-amber-100 text-amber-700", icon: "text-amber-600", soft: "bg-amber-50" },
	rose: { pill: "bg-rose-100 text-rose-700", icon: "text-rose-600", soft: "bg-rose-50" },
	teal: { pill: "bg-teal-100 text-teal-700", icon: "text-teal-600", soft: "bg-teal-50" },
	indigo: { pill: "bg-indigo-100 text-indigo-700", icon: "text-indigo-600", soft: "bg-indigo-50" },
};

export function topicColor(color) {
	return TOPIC_COLORS[color] || TOPIC_COLORS.blue;
}
