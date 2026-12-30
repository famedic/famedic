import AdminLayout from "@/Layouts/AdminLayout";
import { router } from "@inertiajs/react";
import { useEffect, useMemo, useRef, useState } from "react";
import axios from "axios";
import clsx from "clsx";
import { MEXICO_STATE_OPTIONS, MEXICO_BASE_PATH, MEXICO_MAP_VIEWBOX } from "@/Components/Home/mexicoMapPaths";

/* ------------------------------------------------------------------ */
/* Secciones en el mismo orden en que aparecen en la página de inicio   */
/* ------------------------------------------------------------------ */
const SECTIONS = [
	{ id: "header", label: "Encabezado y menú", desc: "Logo, menú y botones de la parte superior.", anchor: "inicio", keys: ["header"], icon: "header" },
	{ id: "slides", label: "Banner principal", desc: "Las imágenes grandes que rotan al inicio.", anchor: "inicio", collection: "slides", icon: "hero" },
	{ id: "promo", label: "Buscador y categorías", desc: "Barra azul de promociones, título, buscador y pestañas.", anchor: "estudios", keys: ["promo_search"], icon: "search" },
	{ id: "studies", label: "Más buscados", desc: "Las tarjetas de estudios del carrusel.", anchor: "estudios", keys: ["most_searched_header"], collection: "studies", icon: "cards" },
	{ id: "coverage", label: "Cobertura", desc: "El mapa de México con las ciudades.", anchor: "cobertura", keys: ["coverage"], icon: "map" },
	{ id: "packages", label: "Paquetes", desc: "Las tres tarjetas de paquetes de estudios.", anchor: "paquetes", keys: ["packages_header"], collection: "packages", icon: "packages" },
	{ id: "health", label: "Salud a tu Alcance", desc: "El celular al centro con seis beneficios.", anchor: "salud", keys: ["health_reach"], icon: "phone" },
	{ id: "orienta", label: "Famedic Orienta", desc: "La tarjeta de orientación médica y su precio.", anchor: "orienta", keys: ["orienta"], icon: "orienta" },
	{ id: "family", label: "Toda tu familia", desc: "La franja azul con fotos de la familia.", anchor: "familia", keys: ["family"], icon: "family" },
	{ id: "community", label: "Comunidad", desc: "“Únete a la Comunidad” y próximos eventos.", anchor: "comunidad", keys: ["community"], icon: "community" },
	{ id: "reviews", label: "Reseñas", desc: "Lo que dice nuestra comunidad.", anchor: "resenas", keys: ["reviews_header"], collection: "reviews", icon: "reviews" },
	{ id: "articles", label: "Artículos", desc: "Los artículos recientes de salud.", anchor: "articulos", keys: ["articles_header"], collection: "articles", icon: "articles" },
	{ id: "cta", label: "Registro", desc: "“Accede hoy a descuentos en salud” con el correo.", anchor: "registro", keys: ["cta_banner"], icon: "cta" },
	{ id: "footer", label: "Pie de página", desc: "Logo, boletín, menú, redes y contacto.", anchor: "pie", keys: ["footer"], icon: "footer" },
];

const COLLECTION_ROUTES = {
	slides: { store: "admin.home-content.slides.store", update: "admin.home-content.slides.update", destroy: "admin.home-content.slides.destroy", noun: "banner" },
	studies: { store: "admin.home-content.studies.store", update: "admin.home-content.studies.update", destroy: "admin.home-content.studies.destroy", noun: "estudio" },
	packages: { store: "admin.home-content.packages.store", update: "admin.home-content.packages.update", destroy: "admin.home-content.packages.destroy", noun: "paquete" },
	reviews: { store: "admin.home-content.reviews.store", update: "admin.home-content.reviews.update", destroy: "admin.home-content.reviews.destroy", noun: "reseña" },
	articles: { store: "admin.home-content.articles.store", update: "admin.home-content.articles.update", destroy: "admin.home-content.articles.destroy", noun: "artículo" },
};

const clone = (v) => JSON.parse(JSON.stringify(v ?? null));
const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null);

/* ------------------------------ Iconos ------------------------------ */
function Icon({ name, className = "h-4 w-4" }) {
	const paths = {
		up: "M4.5 15.75l7.5-7.5 7.5 7.5",
		down: "M19.5 8.25l-7.5 7.5-7.5-7.5",
		trash: "M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0",
		copy: "M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 01-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 011.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 00-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 01-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 00-3.375-3.375h-1.5a1.125 1.125 0 01-1.125-1.125v-1.5a3.375 3.375 0 00-3.375-3.375H9.75",
		plus: "M12 4.5v15m7.5-7.5h-15",
		external: "M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25",
		check: "M4.5 12.75l6 6 9-13.5",
		warn: "M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z",
		eye: "M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z M15 12a3 3 0 11-6 0 3 3 0 016 0z",
		eyeoff: "M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88",
		undo: "M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3",
		grip: "M8 6h.01M8 12h.01M8 18h.01M16 6h.01M16 12h.01M16 18h.01",
		image: "M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5A1.5 1.5 0 0021.75 19.5V4.5A1.5 1.5 0 0020.25 3H3.75A1.5 1.5 0 002.25 4.5v15A1.5 1.5 0 003.75 21z",
	};
	return (
		<svg className={className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
			<path d={paths[name] || paths.check} />
		</svg>
	);
}

function SectionThumb({ kind }) {
	const navy = "#1F1B4D";
	const blue = "#2A9BD8";
	const lime = "#D3F73C";
	const base = "h-9 w-14 shrink-0 rounded-md border border-zinc-200 bg-white dark:border-zinc-700";
	const content = {
		header: (<><rect x="3" y="4" width="10" height="4" rx="2" fill={navy} /><rect x="22" y="4.5" width="8" height="3" rx="1.5" fill="#cbd5e1" /><rect x="32" y="4.5" width="8" height="3" rx="1.5" fill="#cbd5e1" /><rect x="44" y="4" width="9" height="4" rx="2" fill={blue} /><rect x="0" y="11" width="56" height="25" fill="#eef2f7" /></>),
		hero: (<><rect x="0" y="0" width="56" height="36" fill="#dbe7f1" /><rect x="4" y="10" width="22" height="3.5" rx="1.5" fill={navy} /><rect x="4" y="16" width="16" height="3.5" rx="1.5" fill={navy} /><rect x="4" y="23" width="12" height="4" rx="2" fill={lime} /><circle cx="42" cy="20" r="9" fill="#b9cfe0" /></>),
		search: (<><rect x="6" y="4" width="44" height="4" rx="2" fill={blue} /><rect x="14" y="12" width="28" height="3" rx="1.5" fill={blue} /><rect x="6" y="19" width="6" height="3" rx="1.5" fill={navy} /><rect x="14" y="19" width="6" height="3" rx="1.5" fill="#cbd5e1" /><rect x="22" y="19" width="6" height="3" rx="1.5" fill="#cbd5e1" /><rect x="8" y="26" width="40" height="5" rx="2.5" fill="#f1f5f9" stroke="#cbd5e1" /></>),
		cards: (<><rect x="3" y="6" width="15" height="24" rx="2" fill="#f1f5f9" stroke="#cbd5e1" /><rect x="20.5" y="6" width="15" height="24" rx="2" fill="#f1f5f9" stroke="#cbd5e1" /><rect x="38" y="6" width="15" height="24" rx="2" fill="#f1f5f9" stroke="#cbd5e1" /><rect x="5" y="23" width="11" height="4" rx="2" fill={navy} /><rect x="22.5" y="23" width="11" height="4" rx="2" fill={navy} /><rect x="40" y="23" width="11" height="4" rx="2" fill={navy} /></>),
		map: (<><rect x="0" y="0" width="56" height="36" rx="3" fill="#f4f6f9" /><path d="M8 12 L22 14 L30 22 L40 20 L48 27" stroke="#c7d2e0" strokeWidth="5" fill="none" strokeLinecap="round" /><circle cx="24" cy="15" r="2.5" fill={blue} /><circle cx="38" cy="21" r="2.5" fill={blue} /><rect x="4" y="4" width="12" height="3" rx="1.5" fill={navy} /></>),
		packages: (<><rect x="3" y="4" width="15" height="28" rx="2" fill="#fff" stroke="#cbd5e1" /><rect x="20.5" y="4" width="15" height="28" rx="2" fill="#fff" stroke="#cbd5e1" /><rect x="38" y="4" width="15" height="28" rx="2" fill="#fff" stroke="#cbd5e1" /><rect x="5" y="6" width="11" height="9" rx="1" fill="#dbe7f1" /><rect x="22.5" y="6" width="11" height="9" rx="1" fill="#dbe7f1" /><rect x="40" y="6" width="11" height="9" rx="1" fill="#dbe7f1" /><rect x="5" y="26" width="11" height="4" rx="2" fill={lime} /><rect x="22.5" y="26" width="11" height="4" rx="2" fill={lime} /><rect x="40" y="26" width="11" height="4" rx="2" fill={lime} /></>),
		phone: (<><circle cx="28" cy="19" r="12" fill="#d9edfb" /><rect x="24" y="6" width="8" height="25" rx="2" fill={navy} /><circle cx="9" cy="12" r="3" fill={navy} /><circle cx="9" cy="24" r="3" fill={navy} /><circle cx="47" cy="12" r="3" fill={navy} /><circle cx="47" cy="24" r="3" fill={navy} /></>),
		orienta: (<><rect x="3" y="3" width="50" height="30" rx="4" fill="#f3f8fc" stroke="#dbe7f1" /><rect x="7" y="9" width="16" height="3" rx="1.5" fill={navy} /><rect x="7" y="14" width="12" height="3" rx="1.5" fill={blue} /><rect x="7" y="22" width="14" height="5" rx="2.5" fill={lime} /><rect x="30" y="6" width="19" height="24" rx="3" fill="#b9cfe0" /></>),
		family: (<><rect x="0" y="0" width="56" height="36" fill={navy} /><circle cx="14" cy="12" r="5" fill="#cbd5e1" /><circle cx="24" cy="22" r="6" fill="#e2e8f0" /><circle cx="10" cy="26" r="4" fill="#cbd5e1" /><rect x="34" y="10" width="18" height="3" rx="1.5" fill="#fff" /><rect x="34" y="17" width="16" height="2.5" rx="1" fill="#cbd5e1" /><rect x="34" y="22" width="16" height="2.5" rx="1" fill="#cbd5e1" /></>),
		community: (<><rect x="14" y="4" width="28" height="3" rx="1.5" fill={navy} /><rect x="3" y="11" width="36" height="21" rx="3" fill={navy} /><rect x="6" y="24" width="10" height="4" rx="2" fill={blue} /><rect x="22" y="11" width="17" height="21" fill="#b9cfe0" /><rect x="42" y="15" width="11" height="17" rx="2" fill="#b9cfe0" /></>),
		reviews: (<><rect x="2" y="8" width="16" height="20" rx="2" fill="#fff" stroke="#cfd4e6" /><rect x="20" y="8" width="16" height="20" rx="2" fill="#fff" stroke="#cfd4e6" /><rect x="38" y="8" width="16" height="20" rx="2" fill="#fff" stroke="#cfd4e6" /><circle cx="6" cy="13" r="2" fill="#4f7fe8" /><circle cx="24" cy="13" r="2" fill="#5ba968" /><circle cx="42" cy="13" r="2" fill="#5c6bc0" /><rect x="2" y="3" width="20" height="2.5" rx="1" fill={navy} /></>),
		articles: (<><rect x="3" y="5" width="24" height="26" rx="3" fill={navy} /><rect x="29" y="5" width="24" height="26" rx="3" fill={navy} /><rect x="3" y="5" width="24" height="17" rx="3" fill="#b9cfe0" /><rect x="29" y="5" width="24" height="17" rx="3" fill="#b9cfe0" /></>),
		cta: (<><rect x="12" y="6" width="32" height="3.5" rx="1.5" fill={navy} /><rect x="8" y="14" width="40" height="9" rx="4.5" fill="#f4f7fa" stroke="#e2e8f0" /><rect x="34" y="15.5" width="13" height="6" rx="3" fill={lime} /><rect x="18" y="27" width="20" height="2.5" rx="1" fill="#94a3b8" /></>),
		footer: (<><rect x="0" y="0" width="56" height="36" fill={navy} /><circle cx="8" cy="9" r="4" fill="#fff" /><rect x="5" y="17" width="18" height="2.5" rx="1" fill="#cbd5e1" /><rect x="5" y="23" width="20" height="5" rx="2.5" fill="#ffffff55" /><rect x="32" y="7" width="8" height="2.5" rx="1" fill="#fff" /><rect x="32" y="13" width="10" height="2" rx="1" fill="#cbd5e1" /><rect x="32" y="18" width="10" height="2" rx="1" fill="#cbd5e1" /><rect x="45" y="7" width="8" height="2.5" rx="1" fill="#fff" /><rect x="45" y="22" width="9" height="4" rx="2" fill={blue} /></>),
	};
	return (
		<svg className={base} viewBox="0 0 56 36" aria-hidden="true">
			{content[kind] || content.hero}
		</svg>
	);
}

/* ------------------------------ Campos ------------------------------ */
const inputCls =
	"w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs placeholder:text-zinc-400 focus:border-[#2A9BD8] focus:outline-none focus:ring-2 focus:ring-[#2A9BD8]/20 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white";

function Field({ label, help, value, onChange, placeholder = "", type = "text", multiline = false, rows = 3, maxHint, className = "", id }) {
	const len = typeof value === "string" ? value.length : 0;
	return (
		<div className={className}>
			{label && (
				<label htmlFor={id} className="mb-1 block text-sm font-medium text-zinc-800 dark:text-zinc-200">
					{label}
				</label>
			)}
			{multiline ? (
				<textarea id={id} rows={rows} value={value ?? ""} placeholder={placeholder} onChange={(e) => onChange(e.target.value)} className={inputCls} />
			) : (
				<input id={id} type={type} value={value ?? ""} placeholder={placeholder} onChange={(e) => onChange(type === "number" ? e.target.value : e.target.value)} className={inputCls} />
			)}
			{(help || maxHint) && (
				<div className="mt-1 flex items-start justify-between gap-3">
					{help ? <p className="text-xs text-zinc-500 dark:text-zinc-400">{help}</p> : <span />}
					{maxHint ? (
						<span className={clsx("shrink-0 text-xs", len > maxHint ? "font-semibold text-amber-600" : "text-zinc-400")}>
							{len}/{maxHint}
						</span>
					) : null}
				</div>
			)}
		</div>
	);
}

function LinkField(props) {
	return <Field placeholder="/pagina o https://..." help={props.help ?? "Escribe una página del sitio (empieza con /) o un enlace completo (https://...)."} {...props} />;
}

function ImageField({ label, value, onChange, help, recommended, onError }) {
	const [uploading, setUploading] = useState(false);
	const inputRef = useRef(null);

	const handleFile = async (e) => {
		const file = e.target.files?.[0];
		if (!file) return;
		setUploading(true);
		try {
			const form = new FormData();
			form.append("image", file);
			const res = await axios.post(route("admin.home-content.upload-image"), form, { headers: { "Content-Type": "multipart/form-data" } });
			if (res.data?.url) onChange(res.data.url);
		} catch (err) {
			onError?.("No se pudo subir la imagen. Usa JPG, PNG, WEBP o SVG de menos de 5 MB.");
		} finally {
			setUploading(false);
			e.target.value = "";
		}
	};

	return (
		<div>
			{label && <p className="mb-1 block text-sm font-medium text-zinc-800 dark:text-zinc-200">{label}</p>}
			<div className="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-3 sm:flex-row sm:items-center dark:border-zinc-700 dark:bg-zinc-800/40">
				<div className="flex h-28 w-full shrink-0 items-center justify-center overflow-hidden rounded-lg border border-zinc-200 bg-white sm:w-44 dark:border-zinc-700 dark:bg-zinc-900">
					{value ? (
						<img src={value} alt={label ? "Vista previa: " + label : "Vista previa"} className="h-full w-full object-contain" />
					) : (
						<span className="flex flex-col items-center gap-1 text-xs text-zinc-400">
							<Icon name="image" className="h-6 w-6" />
							Sin imagen
						</span>
					)}
				</div>
				<div className="min-w-0 flex-1 space-y-2">
					<div className="flex flex-wrap gap-2">
						<button
							type="button"
							onClick={() => inputRef.current?.click()}
							disabled={uploading}
							className="inline-flex items-center gap-1.5 rounded-lg bg-[#1F1B4D] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#2A9BD8] disabled:opacity-60"
						>
							<Icon name="image" className="h-3.5 w-3.5" />
							{uploading ? "Subiendo..." : value ? "Cambiar imagen" : "Subir imagen"}
						</button>
						{value && (
							<button
								type="button"
								onClick={() => onChange("")}
								className="rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-100 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-200"
							>
								Quitar
							</button>
						)}
						<input ref={inputRef} type="file" accept="image/*" onChange={handleFile} disabled={uploading} className="hidden" />
					</div>
					{recommended && <p className="text-xs text-zinc-500 dark:text-zinc-400">Tamaño recomendado: {recommended}</p>}
					{help && <p className="text-xs text-zinc-500 dark:text-zinc-400">{help}</p>}
					<details className="text-xs text-zinc-500 dark:text-zinc-400">
						<summary className="cursor-pointer select-none hover:text-zinc-700 dark:hover:text-zinc-200">Usar una imagen por dirección (avanzado)</summary>
						<input type="text" value={value ?? ""} onChange={(e) => onChange(e.target.value)} placeholder="/images/..." className={clsx(inputCls, "mt-2")} aria-label="Dirección de la imagen" />
					</details>
				</div>
			</div>
		</div>
	);
}

function Toggle({ checked, onChange, label, small = false }) {
	return (
		<button
			type="button"
			role="switch"
			aria-checked={checked}
			aria-label={label}
			title={label}
			onClick={(e) => {
				e.stopPropagation();
				onChange(!checked);
			}}
			className={clsx(
				"relative inline-flex shrink-0 items-center rounded-full transition focus:outline-none focus:ring-2 focus:ring-[#2A9BD8]/40",
				small ? "h-5 w-9" : "h-6 w-11",
				checked ? "bg-[#2A9BD8]" : "bg-zinc-300 dark:bg-zinc-600"
			)}
		>
			<span
				className={clsx(
					"inline-block transform rounded-full bg-white shadow transition",
					small ? "h-4 w-4" : "h-5 w-5",
					checked ? (small ? "translate-x-4" : "translate-x-5") : "translate-x-0.5"
				)}
			/>
		</button>
	);
}

function Group({ title, description, children, className = "" }) {
	return (
		<section className={clsx("rounded-2xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900", className)}>
			{(title || description) && (
				<div className="mb-4">
					{title && <h3 className="text-sm font-semibold text-zinc-900 dark:text-white">{title}</h3>}
					{description && <p className="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{description}</p>}
				</div>
			)}
			<div className="space-y-4">{children}</div>
		</section>
	);
}

function Advanced({ children, label = "Opciones avanzadas" }) {
	return (
		<details className="rounded-xl border border-dashed border-zinc-300 p-3 dark:border-zinc-700">
			<summary className="cursor-pointer select-none text-xs font-semibold text-zinc-600 hover:text-zinc-900 dark:text-zinc-300">{label}</summary>
			<div className="mt-3 space-y-3">{children}</div>
		</details>
	);
}

function IconButton({ icon, label, onClick, disabled, danger = false }) {
	return (
		<button
			type="button"
			onClick={(e) => {
				e.stopPropagation();
				onClick?.();
			}}
			disabled={disabled}
			title={label}
			aria-label={label}
			className={clsx(
				"inline-flex h-8 w-8 items-center justify-center rounded-lg border transition disabled:cursor-not-allowed disabled:opacity-30",
				danger
					? "border-rose-200 bg-rose-50 text-rose-600 hover:bg-rose-100 dark:border-rose-900/50 dark:bg-rose-950/40 dark:text-rose-300"
					: "border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800"
			)}
		>
			<Icon name={icon} className="h-4 w-4" />
		</button>
	);
}

/* Lista de tarjetas plegables con reordenar, duplicar y eliminar */
function ItemList({ items, getTitle, getSubtitle, getThumb, isActive, onToggleActive, onMove, onDuplicate, onDelete, onAdd, addLabel, emptyText, renderBody, isOpen, setOpen, keyOf, dirtyOf, dragState }) {
	return (
		<div className="space-y-3">
			{items.length === 0 && (
				<p className="rounded-xl border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700">{emptyText || "Todavía no hay elementos."}</p>
			)}
			{items.map((item, idx) => {
				const k = keyOf(item, idx);
				const open = isOpen(k);
				const active = isActive ? isActive(item) : true;
				return (
					<div
						key={k}
						draggable
						onDragStart={(e) => {
							dragState.current = idx;
							e.dataTransfer.effectAllowed = "move";
						}}
						onDragOver={(e) => e.preventDefault()}
						onDrop={(e) => {
							e.preventDefault();
							const from = dragState.current;
							dragState.current = null;
							if (from === null || from === undefined || from === idx) return;
							onMove(from, idx);
						}}
						className={clsx(
							"rounded-2xl border bg-white shadow-xs transition dark:bg-zinc-900",
							open ? "border-[#2A9BD8]/50" : "border-zinc-200 dark:border-zinc-800",
							!active && "opacity-75"
						)}
					>
						<div className="flex items-center gap-2 p-3 sm:gap-3">
							<span className="hidden cursor-grab text-zinc-300 sm:block dark:text-zinc-600" title="Arrastra para cambiar el orden">
								<Icon name="grip" className="h-5 w-5" />
							</span>
							<button
								type="button"
								onClick={() => setOpen(k, !open)}
								aria-expanded={open}
								className="flex min-w-0 flex-1 items-center gap-3 text-left"
							>
								<span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{idx + 1}</span>
								{getThumb && getThumb(item)}
								<span className="min-w-0">
									<span className="block truncate text-sm font-semibold text-zinc-900 dark:text-white">
										{getTitle(item, idx) || "Sin título"}
										{!item.id && <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Nuevo</span>}
										{dirtyOf && dirtyOf(item) && item.id && <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Sin guardar</span>}
									</span>
									{getSubtitle && <span className="block truncate text-xs text-zinc-500 dark:text-zinc-400">{getSubtitle(item, idx)}</span>}
								</span>
								<Icon name={open ? "up" : "down"} className="ml-auto h-4 w-4 shrink-0 text-zinc-400" />
							</button>
							<div className="flex shrink-0 items-center gap-1.5">
								{onToggleActive && (
									<span className="mr-1 hidden items-center gap-1.5 sm:flex">
										<Toggle small checked={active} onChange={(v) => onToggleActive(idx, v)} label={active ? "Visible en la página" : "Oculto en la página"} />
									</span>
								)}
								<IconButton icon="up" label="Subir" disabled={idx === 0} onClick={() => onMove(idx, idx - 1)} />
								<IconButton icon="down" label="Bajar" disabled={idx === items.length - 1} onClick={() => onMove(idx, idx + 1)} />
								{onDuplicate && <IconButton icon="copy" label="Duplicar" onClick={() => onDuplicate(idx)} />}
								<IconButton icon="trash" label="Eliminar" danger onClick={() => onDelete(idx)} />
							</div>
						</div>
						{onToggleActive && (
							<div className="flex items-center gap-2 px-3 pb-2 text-xs text-zinc-500 sm:hidden">
								<Toggle small checked={active} onChange={(v) => onToggleActive(idx, v)} label="Visible" />
								{active ? "Visible en la página" : "Oculto en la página"}
							</div>
						)}
						{open && <div className="space-y-4 border-t border-zinc-100 p-4 dark:border-zinc-800">{renderBody(item, idx)}</div>}
					</div>
				);
			})}
			{onAdd && (
				<button
					type="button"
					onClick={onAdd}
					className="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-zinc-300 px-4 py-3 text-sm font-semibold text-zinc-600 transition hover:border-[#2A9BD8] hover:text-[#2A9BD8] dark:border-zinc-700 dark:text-zinc-300"
				>
					<Icon name="plus" className="h-4 w-4" />
					{addLabel}
				</button>
			)}
		</div>
	);
}

/* Lista sencilla de textos (beneficios) */
function LinesEditor({ label, help, values, onChange, placeholder = "Escribe aquí...", addLabel = "Agregar" }) {
	const list = Array.isArray(values) ? values : [];
	const set = (i, v) => onChange(list.map((x, j) => (j === i ? v : x)));
	const move = (i, j) => {
		if (j < 0 || j >= list.length) return;
		const next = [...list];
		[next[i], next[j]] = [next[j], next[i]];
		onChange(next);
	};
	return (
		<div>
			{label && <p className="mb-1 text-sm font-medium text-zinc-800 dark:text-zinc-200">{label}</p>}
			{help && <p className="mb-2 text-xs text-zinc-500 dark:text-zinc-400">{help}</p>}
			<div className="space-y-2">
				{list.map((v, i) => (
					<div key={i} className="flex items-center gap-2">
						<span className="w-5 text-right text-xs text-zinc-400">{i + 1}.</span>
						<input type="text" value={v ?? ""} placeholder={placeholder} onChange={(e) => set(i, e.target.value)} className={inputCls} aria-label={(label || "Elemento") + " " + (i + 1)} />
						<IconButton icon="up" label="Subir" disabled={i === 0} onClick={() => move(i, i - 1)} />
						<IconButton icon="down" label="Bajar" disabled={i === list.length - 1} onClick={() => move(i, i + 1)} />
						<IconButton icon="trash" label="Quitar" danger onClick={() => onChange(list.filter((_, j) => j !== i))} />
					</div>
				))}
			</div>
			<button type="button" onClick={() => onChange([...list, ""])} className="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-[#2A9BD8] hover:underline">
				<Icon name="plus" className="h-3.5 w-3.5" /> {addLabel}
			</button>
		</div>
	);
}

/* Enlaces (menú, redes) */
function LinksEditor({ items, onChange, titleLabel = "Texto del enlace" }) {
	const list = Array.isArray(items) ? items : [];
	const set = (i, patch) => onChange(list.map((x, j) => (j === i ? { ...x, ...patch } : x)));
	const move = (i, j) => {
		if (j < 0 || j >= list.length) return;
		const next = [...list];
		[next[i], next[j]] = [next[j], next[i]];
		onChange(next);
	};
	return (
		<div className="space-y-2">
			{list.length > 0 && (
				<div className="hidden gap-2 text-xs font-medium text-zinc-500 sm:grid sm:grid-cols-[1fr_1fr_auto]">
					<span>{titleLabel}</span>
					<span>A dónde lleva</span>
					<span className="w-[136px]" />
				</div>
			)}
			{list.map((link, i) => (
				<div key={i} className="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-center">
					<input type="text" value={link.label ?? ""} placeholder="Ej. Laboratorios" onChange={(e) => set(i, { label: e.target.value })} className={inputCls} aria-label={titleLabel + " " + (i + 1)} />
					<input type="text" value={link.url ?? ""} placeholder="/pagina o https://..." onChange={(e) => set(i, { url: e.target.value })} className={inputCls} aria-label={"Destino del enlace " + (i + 1)} />
					<div className="flex gap-1.5">
						<IconButton icon="up" label="Subir" disabled={i === 0} onClick={() => move(i, i - 1)} />
						<IconButton icon="down" label="Bajar" disabled={i === list.length - 1} onClick={() => move(i, i + 1)} />
						<IconButton icon="copy" label="Duplicar" onClick={() => onChange([...list.slice(0, i + 1), { ...link }, ...list.slice(i + 1)])} />
						<IconButton icon="trash" label="Quitar enlace" danger onClick={() => onChange(list.filter((_, j) => j !== i))} />
					</div>
				</div>
			))}
			<button type="button" onClick={() => onChange([...list, { label: "", url: "/" }])} className="inline-flex items-center gap-1 text-xs font-semibold text-[#2A9BD8] hover:underline">
				<Icon name="plus" className="h-3.5 w-3.5" /> Agregar enlace
			</button>
		</div>
	);
}

/* Mapa pequeño para colocar el marcador de una ciudad */
function MarkerPicker({ city, onPick }) {
	const ref = useRef(null);
	const w = MEXICO_MAP_VIEWBOX?.width || 793;
	const h = MEXICO_MAP_VIEWBOX?.height || 498;
	const mx = Number(city.marker_x ?? 50);
	const my = Number(city.marker_y ?? 55);
	const handle = (e) => {
		const rect = ref.current.getBoundingClientRect();
		const x = Math.max(0, Math.min(100, ((e.clientX - rect.left) / rect.width) * 100));
		const y = Math.max(0, Math.min(100, ((e.clientY - rect.top) / rect.height) * 100));
		onPick(Math.round(x * 100) / 100, Math.round(y * 100) / 100);
	};
	return (
		<div>
			<p className="mb-1 text-xs text-zinc-500 dark:text-zinc-400">Haz clic en el mapa donde está la ciudad para mover su marcador.</p>
			<svg
				ref={ref}
				viewBox={"0 0 " + w + " " + h}
				onClick={handle}
				className="w-full max-w-md cursor-crosshair rounded-lg border border-zinc-200 bg-[#f4f6f9] dark:border-zinc-700"
				role="img"
				aria-label="Mapa para ubicar el marcador"
			>
				<path d={MEXICO_BASE_PATH} fill="#d6e0ea" stroke="#b8c6d6" strokeWidth="1" />
				<circle cx={(mx / 100) * w} cy={(my / 100) * h} r="11" fill="#2A9BD8" stroke="#fff" strokeWidth="4" />
			</svg>
		</div>
	);
}

function ConfirmDialog({ open, title, message, confirmLabel = "Eliminar", danger = true, onConfirm, onCancel }) {
	if (!open) return null;
	return (
		<div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="hc-confirm-title" onClick={onCancel}>
			<div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl dark:bg-zinc-900" onClick={(e) => e.stopPropagation()}>
				<h2 id="hc-confirm-title" className="text-base font-semibold text-zinc-900 dark:text-white">{title}</h2>
				<p className="mt-2 text-sm text-zinc-600 dark:text-zinc-300">{message}</p>
				<div className="mt-5 flex justify-end gap-2">
					<button type="button" onClick={onCancel} className="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200">
						Cancelar
					</button>
					<button
						type="button"
						autoFocus
						onClick={onConfirm}
						className={clsx("rounded-lg px-4 py-2 text-sm font-semibold text-white", danger ? "bg-rose-600 hover:bg-rose-700" : "bg-[#1F1B4D] hover:bg-[#2A9BD8]")}
					>
						{confirmLabel}
					</button>
				</div>
			</div>
		</div>
	);
}

function Toast({ toast, onClose }) {
	if (!toast) return null;
	const ok = toast.type !== "error";
	return (
		<div className="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4" role="status" aria-live="polite">
			<div className={clsx("pointer-events-auto flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium text-white shadow-lg", ok ? "bg-emerald-600" : "bg-rose-600")}>
				<Icon name={ok ? "check" : "warn"} className="h-5 w-5" />
				<span>{toast.message}</span>
				<button type="button" onClick={onClose} className="ml-2 text-white/80 hover:text-white" aria-label="Cerrar aviso">✕</button>
			</div>
		</div>
	);
}

/* ------------------------------------------------------------------ */
/* Página                                                              */
/* ------------------------------------------------------------------ */
const NEW_ITEMS = {
	slides: (n, s) => ({ title: "Nuevo título del banner", subtitle: "Descripción del slide", cta_label: "Comienza Ahora", cta_url: "/register", image_path: "/images/home-redesign/sombra.jpg", sort_order: n + 1, is_active: true }),
	studies: (n, s) => ({ badge: "Ahorra 50%", title: "Nuevo Estudio", description: "Descripción del estudio", original_price: "$1,000 MXN", price: "$499 MXN", cta_label: "Comprar ahora", cta_url: "/laboratory-brand-selection", cart_url: "", category: s.promo_search?.content?.categories?.[0]?.label || "Check ups", sort_order: n + 1, is_active: true }),
	packages: (n) => ({ title: "Nuevo\nPaquete", subtitle: "Descripción corta", image_path: "/images/home-redesign/stack-7.jpg", items: [{ name: "Estudio incluido", price: "$200 MXN" }], original_price: "$800 MXN", price: "$599 MXN", discount_percent: "25%", discount_label: "DESCUENTO ADICIONAL", cta_label: "Agregar Paquete", cta_url: "/laboratory-brand-selection", sort_order: n + 1, is_active: true }),
	reviews: (n) => ({ author_name: "Nuevo paciente", author_initial: "N", rating: 5, quote: "Excelente servicio.", source_label: "Reseña de Google", sort_order: n + 1, is_active: true }),
	articles: (n) => ({ badge: "ARTÍCULO DE SALUD", title: "Nuevo Artículo", excerpt: "Resumen del artículo", image_path: "/images/home-redesign/stack-3.webp", url: "/educacion-en-salud/articulos", sort_order: n + 1, is_active: true }),
};

const oneLine = (t) => String(t ?? "").replace(/\s*\n\s*/g, " ").trim();
let tempCounter = 0;

export default function Index({ homeContent, publicUrl, blogCatalog }) {
	const [active, setActive] = useState(() => {
		if (typeof window === "undefined") return "header";
		const h = window.location.hash.replace("#", "");
		return SECTIONS.some((s) => s.id === h) ? h : "header";
	});
	const [sections, setSections] = useState(homeContent.sections || {});
	const [cols, setCols] = useState({
		slides: homeContent.slides || [],
		studies: homeContent.studies || [],
		packages: homeContent.packages || [],
		reviews: homeContent.reviews || [],
		articles: homeContent.articles || [],
	});
	const [baseline, setBaseline] = useState(() => ({
		sections: clone(homeContent.sections || {}),
		cols: clone({ slides: homeContent.slides || [], studies: homeContent.studies || [], packages: homeContent.packages || [], reviews: homeContent.reviews || [], articles: homeContent.articles || [] }),
	}));
	const [saving, setSaving] = useState(false);
	const [toast, setToast] = useState(null);
	const [openCards, setOpenCards] = useState({});
	const [confirm, setConfirm] = useState(null);
	const dragState = useRef(null);
	const allowLeave = useRef(false);

	const showToast = (type, message) => {
		setToast({ type, message });
		window.clearTimeout(showToast._t);
		showToast._t = window.setTimeout(() => setToast(null), 4500);
	};

	/* ---------- cambios sin guardar ---------- */
	const sectionDirty = (key) => !same(sections[key], baseline.sections[key]);
	const colDirty = (name) => !same(cols[name], baseline.cols[name]);
	const sectionState = (sec) => {
		const d = (sec.keys || []).some(sectionDirty) || (sec.collection && colDirty(sec.collection));
		return d;
	};
	const dirty = useMemo(() => SECTIONS.some(sectionState), [sections, cols, baseline]);
	const dirtyRef = useRef(false);
	dirtyRef.current = dirty;

	useEffect(() => {
		const unload = (e) => {
			if (!dirtyRef.current || allowLeave.current) return;
			e.preventDefault();
			e.returnValue = "";
		};
		window.addEventListener("beforeunload", unload);
		const off = router.on("before", (event) => {
			if (!dirtyRef.current || allowLeave.current) return;
			const visit = event.detail?.visit;
			if (visit && visit.method && String(visit.method).toLowerCase() !== "get") return;
			if (!window.confirm("Tienes cambios sin guardar. Si sales de esta página se perderán. ¿Quieres salir?")) {
				event.preventDefault();
			}
		});
		return () => {
			window.removeEventListener("beforeunload", unload);
			off();
		};
	}, []);

	/* ---------- helpers de edición ---------- */
	const content = (key) => sections[key]?.content || {};
	const setField = (key, field, value) =>
		setSections((prev) => ({ ...prev, [key]: { ...prev[key], content: { ...(prev[key]?.content || {}), [field]: value } } }));
	const setActiveFlag = (key, val) => setSections((prev) => ({ ...prev, [key]: { ...prev[key], is_active: val } }));
	const setCol = (name, updater) => setCols((prev) => ({ ...prev, [name]: typeof updater === "function" ? updater(prev[name]) : updater }));
	const updateItem = (name, idx, patch) => setCol(name, (list) => list.map((x, i) => (i === idx ? { ...x, ...patch } : x)));

	const keyOf = (item, idx) => (item.id ? "id-" + item.id : item._tmp || "idx-" + idx);
	const isOpen = (k) => !!openCards[k];
	const setOpen = (k, v) => setOpenCards((p) => ({ ...p, [k]: v }));

	const moveInList = (list, from, to) => {
		if (to < 0 || to >= list.length) return list;
		const next = [...list];
		const [m] = next.splice(from, 1);
		next.splice(to, 0, m);
		return next.map((x, i) => ("sort_order" in x || x.sort_order !== undefined ? { ...x, sort_order: i + 1 } : x));
	};

	const moveCol = (name, from, to) => setCol(name, (list) => moveInList(list, from, to));
	const duplicateCol = (name, idx) =>
		setCol(name, (list) => {
			const src = { ...clone(list[idx]) };
			delete src.id;
			src._tmp = "tmp-" + ++tempCounter;
			const titleKey = name === "reviews" ? "author_name" : "title";
			if (src[titleKey]) src[titleKey] = src[titleKey] + " (copia)";
			const next = [...list.slice(0, idx + 1), src, ...list.slice(idx + 1)];
			setOpen(src._tmp, true);
			return next.map((x, i) => ({ ...x, sort_order: i + 1 }));
		});
	const addCol = (name) =>
		setCol(name, (list) => {
			const item = { ...NEW_ITEMS[name](list.length, sections), _tmp: "tmp-" + ++tempCounter };
			setOpen(item._tmp, true);
			return [...list, item];
		});

	const askDeleteCol = (name, idx) => {
		const item = cols[name][idx];
		const noun = COLLECTION_ROUTES[name].noun;
		setConfirm({
			title: "¿Eliminar " + noun + "?",
			message: item.id
				? "Se quitará de la página de inicio. Esta acción no se puede deshacer."
				: "Este " + noun + " todavía no se ha guardado; se quitará de la lista.",
			confirmLabel: "Sí, eliminar",
			onConfirm: () => {
				setConfirm(null);
				if (!item.id) {
					setCol(name, (list) => list.filter((_, i) => i !== idx));
					return;
				}
				router.delete(route(COLLECTION_ROUTES[name].destroy, item.id), {
					preserveScroll: true,
					preserveState: true,
					onSuccess: (page) => {
						const next = page.props.homeContent;
						if (next && next[name]) {
							setCol(name, (list) => {
								// conserva cambios locales de otros elementos
								const serverIds = new Set(next[name].map((x) => x.id));
								return list.filter((x) => x.id !== item.id && (!x.id || serverIds.has(x.id)));
							});
							setBaseline((b) => ({ ...b, cols: { ...b.cols, [name]: clone(next[name]) } }));
						}
						showToast("ok", "Se eliminó el " + noun + ".");
					},
					onError: () => showToast("error", "No se pudo eliminar. Intenta de nuevo."),
				});
			},
		});
	};

	/* ---------- guardar ---------- */
	const post = (url, data) =>
		new Promise((resolve, reject) => {
			router.post(url, data, {
				preserveScroll: true,
				preserveState: true,
				onSuccess: (page) => resolve(page),
				onError: (errors) => reject(errors),
			});
		});

	const errorText = (errors) => {
		if (!errors || typeof errors !== "object") return "";
		const first = Object.values(errors)[0];
		return Array.isArray(first) ? first[0] : String(first || "");
	};

	const saveCurrent = async () => {
		const sec = SECTIONS.find((s) => s.id === active);
		if (!sec || saving) return;
		setSaving(true);
		let lastPage = null;
		try {
			for (const key of sec.keys || []) {
				if (!sectionDirty(key)) continue;
				lastPage = await post(route("admin.home-content.sections.update", key), {
					is_active: sections[key]?.is_active ?? true,
					content: sections[key]?.content || {},
				});
			}
			if (sec.collection) {
				const name = sec.collection;
				const list = cols[name];
				const base = baseline.cols[name] || [];
				for (let i = 0; i < list.length; i++) {
					const item = list[i];
					const payload = { ...item, sort_order: i + 1 };
					delete payload._tmp;
					const original = item.id ? base.find((b) => b.id === item.id) : null;
					if (item.id && original && same({ ...original, sort_order: i + 1 }, { ...item, sort_order: i + 1 }) && Number(original.sort_order) === i + 1) continue;
					const r = COLLECTION_ROUTES[name];
					lastPage = await post(item.id ? route(r.update, item.id) : route(r.store), payload);
				}
			}
			if (lastPage?.props?.homeContent) {
				const hc = lastPage.props.homeContent;
				setSections(hc.sections || {});
				const nextCols = { slides: hc.slides || [], studies: hc.studies || [], packages: hc.packages || [], reviews: hc.reviews || [], articles: hc.articles || [] };
				setCols(nextCols);
				setBaseline({ sections: clone(hc.sections || {}), cols: clone(nextCols) });
			}
			showToast("ok", "Cambios guardados. Ya se ven en la página de inicio.");
		} catch (errors) {
			const detail = errorText(errors);
			showToast("error", "No se pudieron guardar los cambios." + (detail ? " " + detail : " Revisa los campos obligatorios."));
		} finally {
			setSaving(false);
		}
	};

	const discardCurrent = () => {
		const sec = SECTIONS.find((s) => s.id === active);
		setConfirm({
			title: "¿Descartar los cambios?",
			message: "Se regresará esta sección a como estaba la última vez que se guardó.",
			confirmLabel: "Sí, descartar",
			onConfirm: () => {
				setConfirm(null);
				setSections((prev) => {
					const next = { ...prev };
					(sec.keys || []).forEach((k) => (next[k] = clone(baseline.sections[k])));
					return next;
				});
				if (sec.collection) setCol(sec.collection, clone(baseline.cols[sec.collection] || []));
			},
		});
	};

	const resetDefaults = () => {
		setConfirm({
			title: "¿Restaurar el contenido original?",
			message: "Toda la página de inicio volverá a los textos e imágenes originales. Se perderán los cambios que hayas hecho en todas las secciones.",
			confirmLabel: "Sí, restaurar todo",
			onConfirm: () => {
				setConfirm(null);
				allowLeave.current = true;
				router.post(route("admin.home-content.reset-defaults"), {}, { onSuccess: () => window.location.reload(), onFinish: () => (allowLeave.current = false) });
			},
		});
	};

	const goTo = (id) => {
		setActive(id);
		if (typeof window !== "undefined") window.history.replaceState(null, "", "#" + id);
		window.scrollTo({ top: 0, behavior: "smooth" });
	};

	const sec = SECTIONS.find((s) => s.id === active) || SECTIONS[0];
	const currentDirty = sectionState(sec);
	const viewUrl = (publicUrl || "/") + (sec.anchor && sec.anchor !== "inicio" ? "#" + sec.anchor : "");
	const secIndex = SECTIONS.findIndex((s) => s.id === sec.id);

	/* ---------- listas embebidas (dentro de secciones) ---------- */
	const listProps = (prefix) => ({
		isOpen: (k) => isOpen(prefix + k),
		setOpen: (k, v) => setOpen(prefix + k, v),
		dragState,
	});

	const imgErr = (m) => showToast("error", m);

	/* ============================ CONTENIDO ============================ */
	const renderHeader = () => {
		const h = content("header");
		return (
			<>
				<Group title="Logo" description="El logo que aparece arriba a la izquierda.">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Nombre de la marca" help="Lo leen los lectores de pantalla y aparece si el logo no carga." value={h.brand_name} onChange={(v) => setField("header", "brand_name", v)} placeholder="Famedic" />
						<LinkField label="A dónde lleva el logo al hacer clic" value={h.logo_url} onChange={(v) => setField("header", "logo_url", v)} help="Normalmente la página de inicio: /" />
					</div>
					<ImageField label="Imagen del logo" value={h.logo_image} onChange={(v) => setField("header", "logo_image", v)} recommended="146 × 50 px (SVG o PNG con fondo transparente)" onError={imgErr} />
				</Group>
				<Group title="Botones de acceso" description="Los botones de la esquina superior derecha.">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Texto del botón “Iniciar sesión”" help="Se muestra cuando la persona no ha iniciado sesión." value={h.login_label} onChange={(v) => setField("header", "login_label", v)} />
						<LinkField label="A dónde lleva “Iniciar sesión”" value={h.login_url} onChange={(v) => setField("header", "login_url", v)} />
						<Field label="Texto del botón “Mi cuenta”" help="Se muestra cuando la persona ya inició sesión." value={h.account_label} onChange={(v) => setField("header", "account_label", v)} />
						<LinkField label="A dónde lleva “Mi cuenta”" value={h.account_url} onChange={(v) => setField("header", "account_url", v)} />
					</div>
				</Group>
				<Group title="Menú" description="Los enlaces del menú superior. El primero se muestra resaltado.">
					<LinksEditor items={h.nav_links} onChange={(v) => setField("header", "nav_links", v)} titleLabel="Texto del menú" />
				</Group>
			</>
		);
	};

	const renderSlides = () => {
		const list = cols.slides;
		return (
			<Group title="Banners" description="Si hay más de uno, se van mostrando uno tras otro. Usa las flechas o arrastra para cambiar el orden.">
				<ItemList
					{...listProps("slides-")}
					items={list}
					keyOf={keyOf}
					getTitle={(s) => oneLine(s.title)}
					getSubtitle={(s) => oneLine(s.subtitle)}
					getThumb={(s) => s.image_path ? <img src={s.image_path} alt="" className="hidden h-9 w-14 shrink-0 rounded-md border border-zinc-200 object-cover sm:block" /> : null}
					isActive={(s) => s.is_active !== false}
					onToggleActive={(i, v) => updateItem("slides", i, { is_active: v })}
					onMove={(a, b) => moveCol("slides", a, b)}
					onDuplicate={(i) => duplicateCol("slides", i)}
					onDelete={(i) => askDeleteCol("slides", i)}
					onAdd={() => addCol("slides")}
					addLabel="Agregar banner"
					emptyText="No hay banners. Agrega uno para que se vea el inicio."
					dirtyOf={(s) => !s.id || !same(s, (baseline.cols.slides || []).find((b) => b.id === s.id))}
					renderBody={(s, i) => (
						<>
							<div className="grid gap-4 md:grid-cols-2">
								<Field label="Título" help="Puedes usar Enter para partir el título en dos líneas." multiline rows={2} value={s.title} onChange={(v) => updateItem("slides", i, { title: v })} maxHint={60} />
								<Field label="Subtítulo" multiline rows={2} value={s.subtitle} onChange={(v) => updateItem("slides", i, { subtitle: v })} maxHint={140} />
								<Field label="Texto del botón" value={s.cta_label} onChange={(v) => updateItem("slides", i, { cta_label: v })} placeholder="Comienza Ahora" maxHint={25} />
								<LinkField label="A dónde lleva el botón" value={s.cta_url} onChange={(v) => updateItem("slides", i, { cta_url: v })} />
							</div>
							<ImageField label="Imagen de fondo" value={s.image_path} onChange={(v) => updateItem("slides", i, { image_path: v })} recommended="1920 × 800 px, horizontal" onError={imgErr} />
						</>
					)}
				/>
			</Group>
		);
	};

	const renderPromo = () => {
		const p = content("promo_search");
		const cats = p.categories || [];
		const setCats = (v) => setField("promo_search", "categories", v);
		const updateCat = (i, patch) => setCats(cats.map((c, j) => (j === i ? { ...c, ...patch } : c)));
		return (
			<>
				<Group title="Barra azul de promociones" description="La franja azul que está justo debajo del menú.">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Texto de la izquierda" value={p.promo_left} onChange={(v) => setField("promo_search", "promo_left", v)} maxHint={45} />
						<LinkField label="A dónde lleva el texto de la izquierda (opcional)" value={p.promo_left_url} onChange={(v) => setField("promo_search", "promo_left_url", v)} help="Déjalo vacío si no debe ser un enlace." />
						<Field label="Texto de la derecha" value={p.promo_right} onChange={(v) => setField("promo_search", "promo_right", v)} maxHint={30} />
						<LinkField label="A dónde lleva el texto de la derecha" value={p.promo_right_url} onChange={(v) => setField("promo_search", "promo_right_url", v)} />
					</div>
				</Group>
				<Group title="Título y buscador" description="El título grande y la caja para buscar estudios.">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Título principal" value={p.heading} onChange={(v) => setField("promo_search", "heading", v)} maxHint={70} />
						<Field label="Parte del título que se pinta de azul" help="Escribe exactamente las palabras del título que quieres resaltar." value={p.heading_highlight} onChange={(v) => setField("promo_search", "heading_highlight", v)} />
						<Field label="Texto de ejemplo dentro del buscador" value={p.search_placeholder} onChange={(v) => setField("promo_search", "search_placeholder", v)} placeholder="Encuentra tu estudio…" />
						<Field label="Texto del botón de buscar" value={p.search_button} onChange={(v) => setField("promo_search", "search_button", v)} placeholder="Buscar" />
					</div>
					<Advanced>
						<LinkField label="Página de resultados del buscador (opcional)" value={p.search_action_url} onChange={(v) => setField("promo_search", "search_action_url", v)} help="Déjalo vacío para usar la búsqueda normal del sitio." />
					</Advanced>
				</Group>
				<Group title="Pestañas de categorías" description="Cada pestaña muestra los estudios de “Más buscados” que tengan esa misma categoría.">
					<ItemList
						{...listProps("cat-")}
						items={cats}
						keyOf={(c, i) => "cat-" + i}
						getTitle={(c) => c.label}
						getSubtitle={(c) => (c.is_default ? "Se muestra al abrir la página" : "")}
						isActive={(c) => c.is_active !== false}
						onToggleActive={(i, v) => updateCat(i, { is_active: v })}
						onMove={(a, b) => setCats(moveInList(cats, a, b))}
						onDuplicate={(i) => setCats([...cats.slice(0, i + 1), { ...clone(cats[i]), label: (cats[i].label || "") + " (copia)", is_default: false }, ...cats.slice(i + 1)])}
						onDelete={(i) =>
							setConfirm({
								title: "¿Quitar esta pestaña?",
								message: "La pestaña “" + (cats[i].label || "") + "” dejará de verse al guardar.",
								confirmLabel: "Sí, quitar",
								onConfirm: () => {
									setConfirm(null);
									setCats(cats.filter((_, j) => j !== i));
								},
							})
						}
						onAdd={() => setCats([...cats, { label: "Nueva categoría", url: "", sort_order: cats.length + 1, is_active: true, is_default: false }])}
						addLabel="Agregar pestaña"
						renderBody={(c, i) => (
							<>
								<div className="grid gap-4 md:grid-cols-2">
									<Field label="Nombre de la pestaña" help="Debe coincidir con la categoría de los estudios." value={c.label} onChange={(v) => updateCat(i, { label: v })} />
									<div className="flex items-end">
										<label className="flex items-center gap-2 pb-2 text-sm text-zinc-700 dark:text-zinc-200">
											<input
												type="radio"
												name="default-category"
												checked={!!c.is_default}
												onChange={() => setCats(cats.map((x, j) => ({ ...x, is_default: j === i })))}
												className="h-4 w-4 text-[#2A9BD8]"
											/>
											Mostrar esta pestaña al abrir la página
										</label>
									</div>
								</div>
								<Advanced>
									<LinkField label="Enlace de la pestaña (opcional)" value={c.url} onChange={(v) => updateCat(i, { url: v })} />
								</Advanced>
							</>
						)}
					/>
				</Group>
			</>
		);
	};

	const renderStudies = () => {
		const m = content("most_searched_header");
		const cats = content("promo_search").categories || [];
		const list = cols.studies;
		return (
			<>
				<Group title="Título de la sección">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Título" value={m.heading} onChange={(v) => setField("most_searched_header", "heading", v)} className="md:col-span-2" />
						<Field label="Texto del enlace “Ver todos”" value={m.view_all_label} onChange={(v) => setField("most_searched_header", "view_all_label", v)} />
						<LinkField label="A dónde lleva “Ver todos”" value={m.view_all_url} onChange={(v) => setField("most_searched_header", "view_all_url", v)} />
						<Field label="Texto del botón de abajo" value={m.catalog_cta_label} onChange={(v) => setField("most_searched_header", "catalog_cta_label", v)} />
						<LinkField label="A dónde lleva el botón de abajo" value={m.catalog_cta_url} onChange={(v) => setField("most_searched_header", "catalog_cta_url", v)} />
					</div>
				</Group>
				<Group title="Estudios" description="Cada tarjeta es un estudio. Toca una para editarla; usa las flechas o arrastra para ordenarlas.">
					<ItemList
						{...listProps("studies-")}
						items={list}
						keyOf={keyOf}
						getTitle={(s) => oneLine(s.title)}
						getSubtitle={(s) => [s.category, s.price].filter(Boolean).join(" · ")}
						isActive={(s) => s.is_active !== false}
						onToggleActive={(i, v) => updateItem("studies", i, { is_active: v })}
						onMove={(a, b) => moveCol("studies", a, b)}
						onDuplicate={(i) => duplicateCol("studies", i)}
						onDelete={(i) => askDeleteCol("studies", i)}
						onAdd={() => addCol("studies")}
						addLabel="Agregar estudio"
						dirtyOf={(s) => !same(s, (baseline.cols.studies || []).find((b) => b.id === s.id))}
						renderBody={(s, i) => (
							<>
								<div className="grid gap-4 md:grid-cols-2">
									<Field label="Nombre del estudio" value={s.title} onChange={(v) => updateItem("studies", i, { title: v })} className="md:col-span-2" />
									<Field label="Etiqueta de ahorro" help="La etiqueta pequeña de la tarjeta, por ejemplo “Ahorra 50%”." value={s.badge} onChange={(v) => updateItem("studies", i, { badge: v })} />
									<div>
										<label className="mb-1 block text-sm font-medium text-zinc-800 dark:text-zinc-200">Pestaña donde aparece</label>
										<select value={s.category ?? ""} onChange={(e) => updateItem("studies", i, { category: e.target.value })} className={inputCls}>
											<option value="">Sin pestaña</option>
											{cats.map((c, ci) => (
												<option key={ci} value={c.label}>{c.label}</option>
											))}
											{s.category && !cats.some((c) => c.label === s.category) && <option value={s.category}>{s.category}</option>}
										</select>
									</div>
									<Field label="Descripción" multiline rows={2} value={s.description} onChange={(v) => updateItem("studies", i, { description: v })} className="md:col-span-2" maxHint={160} />
									<Field label="Precio anterior (tachado, opcional)" value={s.original_price} onChange={(v) => updateItem("studies", i, { original_price: v })} placeholder="$1,000 MXN" />
									<Field label="Precio Famedic" value={s.price} onChange={(v) => updateItem("studies", i, { price: v })} placeholder="$499 MXN" />
									<Field label="Texto del botón" value={s.cta_label} onChange={(v) => updateItem("studies", i, { cta_label: v })} />
									<LinkField label="A dónde lleva el botón" value={s.cta_url} onChange={(v) => updateItem("studies", i, { cta_url: v })} />
								</div>
								<Advanced>
									<LinkField label="A dónde lleva el ícono del carrito" help="Si lo dejas vacío, lleva al mismo lugar que el botón." value={s.cart_url} onChange={(v) => updateItem("studies", i, { cart_url: v })} />
									{"image_path" in s && <ImageField label="Imagen del estudio" value={s.image_path} onChange={(v) => updateItem("studies", i, { image_path: v })} onError={imgErr} />}
								</Advanced>
							</>
						)}
					/>
				</Group>
			</>
		);
	};

	const renderCoverage = () => {
		const c = content("coverage");
		const cities = c.cities || [];
		const setCities = (v) => setField("coverage", "cities", v);
		const updateCity = (i, patch) => setCities(cities.map((x, j) => (j === i ? { ...x, ...patch } : x)));
		return (
			<>
				<Group title="Textos de la sección">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Etiqueta superior" value={c.badge} onChange={(v) => setField("coverage", "badge", v)} />
						<div className="grid grid-cols-2 gap-3">
							<Field label="Número destacado" value={c.stat_number} onChange={(v) => setField("coverage", "stat_number", v)} placeholder="+250" />
							<Field label="Texto junto al número" value={c.stat_label} onChange={(v) => setField("coverage", "stat_label", v)} placeholder="sucursales" />
						</div>
						<Field label="Título" help="Usa Enter para separar el título en varias líneas." multiline rows={3} value={c.heading} onChange={(v) => setField("coverage", "heading", v)} />
						<div className="space-y-4">
							<Field label="Texto de la pestaña “Todas”" value={c.all_tab_label} onChange={(v) => setField("coverage", "all_tab_label", v)} />
							<Field label="Texto antes de los laboratorios aliados" value={c.allied_labs_label} onChange={(v) => setField("coverage", "allied_labs_label", v)} />
						</div>
					</div>
				</Group>
				<Group title="Ciudades" description="Cada ciudad es una pestaña y un punto en el mapa.">
					<ItemList
						{...listProps("city-")}
						items={cities}
						keyOf={(city, i) => city.id || "city-" + i}
						getTitle={(city) => city.name}
						getSubtitle={(city) => (city.labs || []).join(", ")}
						isActive={(city) => city.is_active !== false}
						onToggleActive={(i, v) => updateCity(i, { is_active: v })}
						onMove={(a, b) => setCities(moveInList(cities, a, b).map((x, i) => ({ ...x, sort_order: i })))}
						onDuplicate={(i) => setCities([...cities.slice(0, i + 1), { ...clone(cities[i]), id: "ciudad_" + Date.now(), name: (cities[i].name || "") + " (copia)" }, ...cities.slice(i + 1)])}
						onDelete={(i) =>
							setConfirm({
								title: "¿Quitar esta ciudad?",
								message: "“" + (cities[i].name || "") + "” dejará de verse en el mapa al guardar.",
								confirmLabel: "Sí, quitar",
								onConfirm: () => {
									setConfirm(null);
									setCities(cities.filter((_, j) => j !== i));
								},
							})
						}
						onAdd={() =>
							setCities([
								...cities,
								{ id: "ciudad_" + Date.now(), name: "Nueva Ciudad", labs: ["Laboratorio"], branches_count: "[XX]", state_key: "", marker_x: 50, marker_y: 55, card_x: 55, card_y: 45, zoom_scale: 2.2, zoom_tx: null, zoom_ty: null, is_active: true, sort_order: cities.length, url: "/laboratory-stores" },
							])
						}
						addLabel="Agregar ciudad"
						renderBody={(city, i) => (
							<>
								<div className="grid gap-4 md:grid-cols-2">
									<Field label="Nombre de la ciudad" value={city.name} onChange={(v) => updateCity(i, { name: v })} />
									<Field label="Número de sucursales" help="Puedes escribir un número o dejar [XX]." value={city.branches_count} onChange={(v) => updateCity(i, { branches_count: v })} />
									<Field label="Laboratorios aliados" help="Sepáralos con comas. Ejemplo: Olab, Azteca, Jenner" value={(city.labs || []).join(", ")} onChange={(v) => updateCity(i, { labs: v.split(",").map((s) => s.trim()).filter(Boolean) })} />
									<div>
										<label className="mb-1 block text-sm font-medium text-zinc-800 dark:text-zinc-200">Estado que se ilumina en el mapa</label>
										<select value={city.state_key || ""} onChange={(e) => updateCity(i, { state_key: e.target.value })} className={inputCls}>
											{MEXICO_STATE_OPTIONS.map((opt) => (
												<option key={opt.value} value={opt.value}>{opt.label}</option>
											))}
										</select>
									</div>
								</div>
								<MarkerPicker city={city} onPick={(x, y) => updateCity(i, { marker_x: x, marker_y: y })} />
								<Advanced label="Opciones avanzadas del mapa">
									<div className="grid grid-cols-2 gap-3 md:grid-cols-4">
										<Field label="Marcador horizontal (%)" type="number" value={city.marker_x} onChange={(v) => updateCity(i, { marker_x: v === "" ? "" : Number(v) })} />
										<Field label="Marcador vertical (%)" type="number" value={city.marker_y} onChange={(v) => updateCity(i, { marker_y: v === "" ? "" : Number(v) })} />
										<Field label="Tarjeta horizontal (%)" type="number" value={city.card_x} onChange={(v) => updateCity(i, { card_x: v === "" ? "" : Number(v) })} />
										<Field label="Tarjeta vertical (%)" type="number" value={city.card_y} onChange={(v) => updateCity(i, { card_y: v === "" ? "" : Number(v) })} />
									</div>
									<div>
										<label className="mb-1 block text-sm font-medium text-zinc-800 dark:text-zinc-200">Acercamiento del mapa: {Number(city.zoom_scale ?? 2.2).toFixed(1)}×</label>
										<input type="range" min="1" max="5" step="0.1" value={Number(city.zoom_scale ?? 2.2)} onChange={(e) => updateCity(i, { zoom_scale: Number(e.target.value) })} className="w-full accent-[#2A9BD8]" />
									</div>
									<div className="grid grid-cols-2 gap-3">
										<Field label="Desplazamiento horizontal del acercamiento" type="number" help="Vacío = automático." value={city.zoom_tx ?? ""} onChange={(v) => updateCity(i, { zoom_tx: v === "" ? null : Number(v) })} />
										<Field label="Desplazamiento vertical del acercamiento" type="number" help="Vacío = automático." value={city.zoom_ty ?? ""} onChange={(v) => updateCity(i, { zoom_ty: v === "" ? null : Number(v) })} />
									</div>
									<LinkField label="A dónde lleva la tarjeta de la ciudad" value={city.url} onChange={(v) => updateCity(i, { url: v })} />
								</Advanced>
							</>
						)}
					/>
				</Group>
			</>
		);
	};

	const renderPackages = () => {
		const h = content("packages_header");
		const list = cols.packages;
		return (
			<>
				<Group title="Título de la sección">
					<div className="grid gap-4 md:grid-cols-3">
						<Field label="Título" value={h.heading} onChange={(v) => setField("packages_header", "heading", v)} />
						<Field label="Texto del enlace “Ver todos”" value={h.view_all_label} onChange={(v) => setField("packages_header", "view_all_label", v)} />
						<LinkField label="A dónde lleva “Ver todos”" value={h.view_all_url} onChange={(v) => setField("packages_header", "view_all_url", v)} />
					</div>
				</Group>
				<Group title="Paquetes" description="Las tarjetas de paquetes, en el orden en que se ven.">
					<ItemList
						{...listProps("packages-")}
						items={list}
						keyOf={keyOf}
						getTitle={(p) => oneLine(p.title)}
						getSubtitle={(p) => [oneLine(p.subtitle), p.price].filter(Boolean).join(" · ")}
						getThumb={(p) => (p.image_path ? <img src={p.image_path} alt="" className="hidden h-9 w-14 shrink-0 rounded-md border border-zinc-200 object-cover sm:block" /> : null)}
						isActive={(p) => p.is_active !== false}
						onToggleActive={(i, v) => updateItem("packages", i, { is_active: v })}
						onMove={(a, b) => moveCol("packages", a, b)}
						onDuplicate={(i) => duplicateCol("packages", i)}
						onDelete={(i) => askDeleteCol("packages", i)}
						onAdd={() => addCol("packages")}
						addLabel="Agregar paquete"
						dirtyOf={(p) => !same(p, (baseline.cols.packages || []).find((b) => b.id === p.id))}
						renderBody={(p, i) => {
							const items = p.items || [];
							const setItems = (v) => updateItem("packages", i, { items: v });
							return (
								<>
									<div className="grid gap-4 md:grid-cols-2">
										<Field label="Nombre del paquete" help="Usa Enter para partirlo en dos líneas." multiline rows={2} value={p.title} onChange={(v) => updateItem("packages", i, { title: v })} />
										<Field label="Descripción corta" multiline rows={2} value={p.subtitle} onChange={(v) => updateItem("packages", i, { subtitle: v })} />
									</div>
									<div className="grid gap-4 md:grid-cols-2">
										<ImageField label="Imagen de cabecera" value={p.image_path} onChange={(v) => updateItem("packages", i, { image_path: v })} recommended="600 × 400 px" onError={imgErr} />
										<ImageField label="Imagen decorativa encima (opcional)" value={p.secondary_image_path} onChange={(v) => updateItem("packages", i, { secondary_image_path: v })} onError={imgErr} />
									</div>
									<div className="grid gap-4 md:grid-cols-4">
										<Field label="Precio anterior (tachado)" value={p.original_price} onChange={(v) => updateItem("packages", i, { original_price: v })} />
										<Field label="Precio del paquete" value={p.price} onChange={(v) => updateItem("packages", i, { price: v })} />
										<Field label="Descuento" value={p.discount_percent} onChange={(v) => updateItem("packages", i, { discount_percent: v })} placeholder="25%" />
										<Field label="Texto junto al descuento" value={p.discount_label} onChange={(v) => updateItem("packages", i, { discount_label: v })} placeholder="DESCUENTO ADICIONAL" />
										<Field label="Texto del botón" value={p.cta_label} onChange={(v) => updateItem("packages", i, { cta_label: v })} className="md:col-span-2" />
										<LinkField label="A dónde lleva el botón" value={p.cta_url} onChange={(v) => updateItem("packages", i, { cta_url: v })} className="md:col-span-2" />
									</div>
									<div>
										<p className="mb-2 text-sm font-medium text-zinc-800 dark:text-zinc-200">Estudios incluidos</p>
										<div className="space-y-2">
											{items.map((it, j) => (
												<div key={j} className="flex items-center gap-2">
													<input type="text" value={it.name ?? ""} placeholder="Nombre del estudio" onChange={(e) => setItems(items.map((x, k) => (k === j ? { ...x, name: e.target.value } : x)))} className={inputCls} aria-label={"Estudio incluido " + (j + 1)} />
													<input type="text" value={it.price ?? ""} placeholder="$200 MXN" onChange={(e) => setItems(items.map((x, k) => (k === j ? { ...x, price: e.target.value } : x)))} className={clsx(inputCls, "max-w-[140px]")} aria-label={"Precio del estudio incluido " + (j + 1)} />
													<IconButton icon="up" label="Subir" disabled={j === 0} onClick={() => { const n = [...items]; [n[j - 1], n[j]] = [n[j], n[j - 1]]; setItems(n); }} />
													<IconButton icon="down" label="Bajar" disabled={j === items.length - 1} onClick={() => { const n = [...items]; [n[j + 1], n[j]] = [n[j], n[j + 1]]; setItems(n); }} />
													<IconButton icon="trash" label="Quitar estudio" danger onClick={() => setItems(items.filter((_, k) => k !== j))} />
												</div>
											))}
										</div>
										<button type="button" onClick={() => setItems([...items, { name: "", price: "" }])} className="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-[#2A9BD8] hover:underline">
											<Icon name="plus" className="h-3.5 w-3.5" /> Agregar estudio incluido
										</button>
									</div>
								</>
							);
						}}
					/>
				</Group>
			</>
		);
	};

	const renderHealth = () => {
		const h = content("health_reach");
		return (
			<>
				<Group title="Textos">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Título" help="Usa Enter para partirlo en dos líneas." multiline rows={2} value={h.heading} onChange={(v) => setField("health_reach", "heading", v)} />
						<Field label="Subtítulo" multiline rows={2} value={h.subtitle} onChange={(v) => setField("health_reach", "subtitle", v)} />
					</div>
					<ImageField label="Imagen del celular" value={h.image_path} onChange={(v) => setField("health_reach", "image_path", v)} recommended="Imagen vertical con fondo transparente" onError={imgErr} />
				</Group>
				<Group title="Beneficios" description="Los seis beneficios alrededor del celular: los tres primeros van a la izquierda y los demás a la derecha.">
					<LinesEditor values={h.features} onChange={(v) => setField("health_reach", "features", v)} addLabel="Agregar beneficio" placeholder="Ej. Consulta sin salir de casa" />
				</Group>
			</>
		);
	};

	const renderOrienta = () => {
		const o = content("orienta");
		const services = o.services || [];
		const setServices = (v) => setField("orienta", "services", v);
		const upd = (i, patch) => setServices(services.map((x, j) => (j === i ? { ...x, ...patch } : x)));
		return (
			<>
				<Group title="Textos">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Texto pequeño arriba del título" value={o.eyebrow} onChange={(v) => setField("orienta", "eyebrow", v)} placeholder="AÑADE MÁS A TU SALUD" />
						<Field label="Título" help="Usa Enter para partirlo en dos líneas." multiline rows={2} value={o.heading} onChange={(v) => setField("orienta", "heading", v)} />
						<Field label="Descripción" multiline rows={3} value={o.description} onChange={(v) => setField("orienta", "description", v)} className="md:col-span-2" maxHint={180} />
					</div>
				</Group>
				<Group title="Precio y botón">
					<div className="grid gap-4 md:grid-cols-3">
						<Field label="Precio" value={o.price} onChange={(v) => setField("orienta", "price", v)} placeholder="$300MXN" />
						<Field label="Periodo" value={o.price_period} onChange={(v) => setField("orienta", "price_period", v)} placeholder="/al año" />
						<Field label="Nota debajo del precio" value={o.price_note} onChange={(v) => setField("orienta", "price_note", v)} placeholder="para ti y tu familia." />
						<Field label="Texto del botón" value={o.cta_label} onChange={(v) => setField("orienta", "cta_label", v)} />
						<LinkField label="A dónde lleva el botón" value={o.cta_url} onChange={(v) => setField("orienta", "cta_url", v)} className="md:col-span-2" />
					</div>
				</Group>
				<Group title="Imágenes">
					<ImageField label="Imagen principal" value={o.main_image_path} onChange={(v) => setField("orienta", "main_image_path", v)} onError={imgErr} />
					<p className="text-sm font-medium text-zinc-800 dark:text-zinc-200">Tarjetas de especialidades</p>
					<div className="grid gap-4 lg:grid-cols-3">
						{services.map((sv, i) => (
							<div key={i} className="space-y-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
								<Field label={"Nombre de la tarjeta " + (i + 1)} value={sv.label} onChange={(v) => upd(i, { label: v })} />
								<ImageField label="Imagen" value={sv.image_path} onChange={(v) => upd(i, { image_path: v })} onError={imgErr} />
							</div>
						))}
					</div>
				</Group>
			</>
		);
	};

	const renderFamily = () => {
		const f = content("family");
		const cards = f.cards || [];
		const upd = (i, patch) => setField("family", "cards", cards.map((x, j) => (j === i ? { ...x, ...patch } : x)));
		return (
			<>
				<Group title="Textos">
					<Field label="Título" value={f.heading} onChange={(v) => setField("family", "heading", v)} />
					<LinesEditor label="Beneficios" values={f.benefits} onChange={(v) => setField("family", "benefits", v)} addLabel="Agregar beneficio" />
				</Group>
				<Group title="Fotos" description="Las fotos con su etiqueta.">
					<div className="grid gap-4 md:grid-cols-2">
						{cards.map((cd, i) => (
							<div key={i} className="space-y-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
								<Field label={"Etiqueta de la foto " + (i + 1)} value={cd.label} onChange={(v) => upd(i, { label: v })} />
								<ImageField label="Foto" value={cd.image_path} onChange={(v) => upd(i, { image_path: v })} onError={imgErr} />
							</div>
						))}
					</div>
				</Group>
			</>
		);
	};

	const renderCommunity = () => {
		const c = content("community");
		const eventsSource = c.events_source === "manual" ? "manual" : "auto";
		const preview = homeContent?.communityPreview || { upcoming_count: 0, next_event: null };
		return (
			<>
				<Group title="Origen de “Próximos eventos”" description="Elige si el bloque lateral muestra en automático el siguiente evento de Comunidad o una imagen fija.">
					<div className="flex flex-wrap items-center gap-2">
						<button
							type="button"
							onClick={() => setField("community", "events_source", "auto")}
							className={clsx(
								"px-4 py-2 rounded-xl text-xs font-semibold border transition",
								eventsSource === "auto"
									? "bg-[#1F1B4D] text-white border-[#1F1B4D]"
									: "bg-white text-zinc-700 border-zinc-300"
							)}
						>
							Automático (desde Comunidad)
						</button>
						<button
							type="button"
							onClick={() => setField("community", "events_source", "manual")}
							className={clsx(
								"px-4 py-2 rounded-xl text-xs font-semibold border transition",
								eventsSource === "manual"
									? "bg-[#1F1B4D] text-white border-[#1F1B4D]"
									: "bg-white text-zinc-700 border-zinc-300"
							)}
						>
							Manual (imagen y enlace fijos)
						</button>
						<a
							href="/admin/comunidad"
							className="ml-auto text-xs font-semibold text-[#2A9BD8] hover:underline"
						>
							Administrar eventos en Comunidad ↗
						</a>
					</div>
					{eventsSource === "auto" && (
						<div className="mt-3 rounded-xl bg-zinc-50 border border-zinc-200 p-3 text-xs text-zinc-700">
							{preview.next_event ? (
								<p>
									<strong>Siguiente evento detectado:</strong> {preview.next_event.title} ({preview.next_event.short_date}). Hay {preview.upcoming_count} evento(s) próximo(s) publicado(s).
								</p>
							) : (
								<p>
									Aún no hay próximos eventos publicados en Comunidad; mientras tanto se mostrará la imagen secundaria de respaldo.
								</p>
							)}
						</div>
					)}
				</Group>
				<Group title="Textos y botón">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Título" value={c.heading} onChange={(v) => setField("community", "heading", v)} />
						<Field label="Etiqueta de eventos" value={c.events_badge} onChange={(v) => setField("community", "events_badge", v)} placeholder="Próximos eventos" />
						<Field label="Descripción" multiline rows={3} value={c.description} onChange={(v) => setField("community", "description", v)} className="md:col-span-2" />
						<Field label="Texto del botón" value={c.cta_label} onChange={(v) => setField("community", "cta_label", v)} />
						<LinkField label="A dónde lleva el botón" value={c.cta_url} onChange={(v) => setField("community", "cta_url", v)} />
					</div>
				</Group>
				<Group title="Imágenes">
					<div className="grid gap-4 md:grid-cols-2">
						<ImageField label="Imagen principal" value={c.primary_image_path} onChange={(v) => setField("community", "primary_image_path", v)} onError={imgErr} />
						<ImageField label="Imagen secundaria (respaldo / manual)" value={c.secondary_image_path} onChange={(v) => setField("community", "secondary_image_path", v)} onError={imgErr} />
					</div>
				</Group>
			</>
		);
	};

	const renderReviews = () => {
		const h = content("reviews_header");
		const list = cols.reviews;
		return (
			<>
				<Group title="Título de la sección">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Título" value={h.heading} onChange={(v) => setField("reviews_header", "heading", v)} />
						<Field label="Calificación destacada" value={h.rating_badge} onChange={(v) => setField("reviews_header", "rating_badge", v)} placeholder="5.0 en Google" />
						<Field label="Texto del enlace de reseñas" value={h.view_reviews_label} onChange={(v) => setField("reviews_header", "view_reviews_label", v)} />
						<LinkField label="A dónde lleva el enlace de reseñas" value={h.view_reviews_url} onChange={(v) => setField("reviews_header", "view_reviews_url", v)} />
					</div>
				</Group>
				<Group title="Reseñas">
					<ItemList
						{...listProps("reviews-")}
						items={list}
						keyOf={keyOf}
						getTitle={(r) => r.author_name}
						getSubtitle={(r) => "★".repeat(Math.max(0, Math.min(5, Number(r.rating) || 0))) + "  " + oneLine(r.quote)}
						isActive={(r) => r.is_active !== false}
						onToggleActive={(i, v) => updateItem("reviews", i, { is_active: v })}
						onMove={(a, b) => moveCol("reviews", a, b)}
						onDuplicate={(i) => duplicateCol("reviews", i)}
						onDelete={(i) => askDeleteCol("reviews", i)}
						onAdd={() => addCol("reviews")}
						addLabel="Agregar reseña"
						dirtyOf={(r) => !same(r, (baseline.cols.reviews || []).find((b) => b.id === r.id))}
						renderBody={(r, i) => (
							<div className="grid gap-4 md:grid-cols-2">
								<Field label="Nombre de quien opina" value={r.author_name} onChange={(v) => updateItem("reviews", i, { author_name: v })} />
								<Field label="Inicial (en el círculo)" help="Si lo dejas vacío se usa la primera letra del nombre." value={r.author_initial} onChange={(v) => updateItem("reviews", i, { author_initial: v })} />
								<div>
									<p className="mb-1 text-sm font-medium text-zinc-800 dark:text-zinc-200">Calificación</p>
									<div className="flex gap-1" role="radiogroup" aria-label="Calificación">
										{[1, 2, 3, 4, 5].map((n) => (
											<button key={n} type="button" role="radio" aria-checked={Number(r.rating) === n} aria-label={n + (n === 1 ? " estrella" : " estrellas")} onClick={() => updateItem("reviews", i, { rating: n })} className={clsx("text-2xl leading-none", n <= Number(r.rating) ? "text-amber-400" : "text-zinc-300 dark:text-zinc-600")}>★</button>
										))}
									</div>
								</div>
								<Field label="De dónde viene la reseña" value={r.source_label} onChange={(v) => updateItem("reviews", i, { source_label: v })} placeholder="Reseña de Google" />
								<Field label="Comentario" multiline rows={3} value={r.quote} onChange={(v) => updateItem("reviews", i, { quote: v })} className="md:col-span-2" maxHint={280} />
							</div>
						)}
					/>
				</Group>
			</>
		);
	};


function ArticlesSourceSettings({ h, catalog, onChange }) {
	const [query, setQuery] = useState("");
	const source = h.source === "manual" ? "manual" : "auto";
	const limit = Math.max(1, Math.min(6, Number(h.limit) || 2));
	const pinned = Array.isArray(h.pinned_ids) ? h.pinned_ids.map(Number) : [];
	const articles = catalog?.articles || [];
	const categories = catalog?.categories || [];
	const byId = new Map(articles.map((a) => [Number(a.id), a]));
	const norm = (s) => String(s || "").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "");
	const q = norm(query.trim());
	const results = q ? articles.filter((a) => norm(a.title).includes(q) || norm(a.category).includes(q)) : articles;
	const togglePin = (id) => {
		id = Number(id);
		onChange("pinned_ids", pinned.includes(id) ? pinned.filter((x) => x !== id) : [...pinned, id]);
	};
	const movePin = (i, dir) => {
		const j = i + dir;
		if (j < 0 || j >= pinned.length) return;
		const next = [...pinned];
		[next[i], next[j]] = [next[j], next[i]];
		onChange("pinned_ids", next);
	};
	const optionCls = (selected) =>
		clsx(
			"flex w-full cursor-pointer items-start gap-3 rounded-xl border p-4 text-left transition",
			selected ? "border-[#2A9BD8] bg-[#EAF5FC] ring-1 ring-[#2A9BD8]" : "border-zinc-200 bg-white hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900"
		);
	return (
		<Group title="¿De dónde salen los artículos?" description="Elige si la sección se llena sola con los artículos de Educación en Salud o si prefieres escribirlos a mano.">
			<div className="grid gap-3 md:grid-cols-2" role="radiogroup" aria-label="Origen de los artículos">
				<button type="button" role="radio" aria-checked={source === "auto"} className={optionCls(source === "auto")} onClick={() => onChange("source", "auto")}>
					<span className={clsx("mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border-2", source === "auto" ? "border-[#2A9BD8]" : "border-zinc-400")}>
						{source === "auto" && <span className="h-2 w-2 rounded-full bg-[#2A9BD8]" />}
					</span>
					<span>
						<span className="block text-sm font-semibold text-zinc-900 dark:text-white">Automático: últimos artículos publicados</span>
						<span className="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">Muestra los artículos más recientes que publiques en Educación en Salud. Se actualiza solo.</span>
					</span>
				</button>
				<button type="button" role="radio" aria-checked={source === "manual"} className={optionCls(source === "manual")} onClick={() => onChange("source", "manual")}>
					<span className={clsx("mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border-2", source === "manual" ? "border-[#2A9BD8]" : "border-zinc-400")}>
						{source === "manual" && <span className="h-2 w-2 rounded-full bg-[#2A9BD8]" />}
					</span>
					<span>
						<span className="block text-sm font-semibold text-zinc-900 dark:text-white">Manual: elegir o escribir artículos</span>
						<span className="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">Usa la lista de artículos escritos a mano que está más abajo.</span>
					</span>
				</button>
			</div>

			{source === "auto" && (
				<div className="space-y-4">
					<div className="grid gap-4 md:grid-cols-2">
						<div>
							<label htmlFor="art-limit" className="mb-1 block text-sm font-medium text-zinc-800 dark:text-zinc-200">Cuántos artículos mostrar</label>
							<select id="art-limit" value={limit} onChange={(e) => onChange("limit", Number(e.target.value))} className={inputCls}>
								{[1, 2, 3, 4, 5, 6].map((n) => (
									<option key={n} value={n}>{n} {n === 1 ? "artículo" : "artículos"}{n === 2 ? " (como el diseño)" : ""}</option>
								))}
							</select>
							<p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Se acomodan de dos en dos, igual que las tarjetas actuales.</p>
						</div>
						<div>
							<label htmlFor="art-category" className="mb-1 block text-sm font-medium text-zinc-800 dark:text-zinc-200">Mostrar solo una categoría</label>
							<select id="art-category" value={h.category_id ?? ""} onChange={(e) => onChange("category_id", e.target.value ? Number(e.target.value) : null)} className={inputCls}>
								<option value="">Todas las categorías</option>
								{categories.map((c) => (
									<option key={c.id} value={c.id}>{c.name}{c.is_active === false ? " (inactiva)" : ""}</option>
								))}
							</select>
							<p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Déjalo en “Todas” para mostrar los más recientes sin importar el tema.</p>
						</div>
					</div>

					<div className="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
						<p className="text-sm font-medium text-zinc-800 dark:text-zinc-200">Artículos fijos (opcional)</p>
						<p className="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Si eliges artículos aquí, aparecen primero y en este orden. Los lugares que sobren se llenan con los más recientes.</p>
						{pinned.length > 0 && (
							<ol className="mt-3 space-y-2">
								{pinned.map((id, i) => {
									const a = byId.get(id);
									return (
										<li key={id} className="flex items-center gap-2 rounded-lg bg-[#EAF5FC] px-3 py-2 text-sm text-zinc-800">
											<span className="w-5 shrink-0 text-xs font-semibold text-[#1F1B4D]">{i + 1}.</span>
											<span className="min-w-0 flex-1 truncate">{a ? a.title : "Artículo ya no publicado"}</span>
											<button type="button" className="rounded px-2 py-0.5 text-xs text-zinc-600 hover:bg-white disabled:opacity-30" disabled={i === 0} onClick={() => movePin(i, -1)} aria-label="Subir">↑</button>
											<button type="button" className="rounded px-2 py-0.5 text-xs text-zinc-600 hover:bg-white disabled:opacity-30" disabled={i === pinned.length - 1} onClick={() => movePin(i, 1)} aria-label="Bajar">↓</button>
											<button type="button" className="rounded px-2 py-0.5 text-xs font-medium text-red-600 hover:bg-white" onClick={() => togglePin(id)}>Quitar</button>
										</li>
									);
								})}
							</ol>
						)}
						{articles.length === 0 ? (
							<p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Todavía no hay artículos publicados en Educación en Salud. Mientras tanto se mostrarán los artículos manuales.</p>
						) : (
							<>
								<input type="search" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Buscar artículo por título o categoría..." className={clsx(inputCls, "mt-3")} aria-label="Buscar artículo" />
								<ul className="mt-2 max-h-64 divide-y divide-zinc-100 overflow-y-auto rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
									{results.length === 0 && <li className="px-3 py-2 text-xs text-zinc-500">No se encontraron artículos.</li>}
									{results.map((a) => {
										const checked = pinned.includes(Number(a.id));
										return (
											<li key={a.id}>
												<label className="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-zinc-50 dark:hover:bg-zinc-800">
													<input type="checkbox" checked={checked} onChange={() => togglePin(a.id)} className="h-4 w-4 rounded border-zinc-300 text-[#2A9BD8]" />
													{a.image ? <img src={a.image} alt="" className="h-8 w-12 shrink-0 rounded object-cover" /> : <span className="h-8 w-12 shrink-0 rounded bg-zinc-100" />}
													<span className="min-w-0 flex-1">
														<span className="block truncate text-sm text-zinc-800 dark:text-zinc-100">{a.title}</span>
														<span className="block truncate text-xs text-zinc-500">{[a.category, a.published_label].filter(Boolean).join(" · ")}</span>
													</span>
												</label>
											</li>
										);
									})}
								</ul>
							</>
						)}
					</div>
					{articles.length > 0 && (
						<p className="text-xs text-zinc-500 dark:text-zinc-400">Hay {catalog?.published_count ?? articles.length} artículo(s) publicado(s) en Educación en Salud.</p>
					)}
				</div>
			)}
		</Group>
	);
}

	const renderArticles = () => {
		const h = content("articles_header");
		const list = cols.articles;
		return (
			<>
				<Group title="Título de la sección">
					<div className="grid gap-4 md:grid-cols-3">
						<Field label="Título" value={h.heading} onChange={(v) => setField("articles_header", "heading", v)} />
						<Field label="Texto del enlace “Ver más”" value={h.view_more_label} onChange={(v) => setField("articles_header", "view_more_label", v)} />
						<LinkField label="A dónde lleva “Ver más”" value={h.view_more_url} onChange={(v) => setField("articles_header", "view_more_url", v)} />
					</div>
				</Group>
				<ArticlesSourceSettings h={h} catalog={blogCatalog} onChange={(field, value) => setField("articles_header", field, value)} />
				<Group title={h.source === "manual" ? "Artículos manuales" : "Artículos manuales (respaldo)"} description={h.source === "manual" ? "Estos son los artículos que se muestran en la página." : "Solo se muestran si todavía no hay artículos publicados en Educación en Salud."}>
					<ItemList
						{...listProps("articles-")}
						items={list}
						keyOf={keyOf}
						getTitle={(a) => oneLine(a.title)}
						getSubtitle={(a) => a.badge}
						getThumb={(a) => (a.image_path ? <img src={a.image_path} alt="" className="hidden h-9 w-14 shrink-0 rounded-md border border-zinc-200 object-cover sm:block" /> : null)}
						isActive={(a) => a.is_active !== false}
						onToggleActive={(i, v) => updateItem("articles", i, { is_active: v })}
						onMove={(a, b) => moveCol("articles", a, b)}
						onDuplicate={(i) => duplicateCol("articles", i)}
						onDelete={(i) => askDeleteCol("articles", i)}
						onAdd={() => addCol("articles")}
						addLabel="Agregar artículo"
						dirtyOf={(a) => !same(a, (baseline.cols.articles || []).find((b) => b.id === a.id))}
						renderBody={(a, i) => (
							<>
								<div className="grid gap-4 md:grid-cols-2">
									<Field label="Etiqueta" value={a.badge} onChange={(v) => updateItem("articles", i, { badge: v })} placeholder="ARTÍCULO DE SALUD" />
									<Field label="Título" value={a.title} onChange={(v) => updateItem("articles", i, { title: v })} />
									<Field label="Resumen" multiline rows={3} value={a.excerpt} onChange={(v) => updateItem("articles", i, { excerpt: v })} className="md:col-span-2" maxHint={200} />
									<LinkField label="A dónde lleva el artículo" value={a.url} onChange={(v) => updateItem("articles", i, { url: v })} className="md:col-span-2" />
								</div>
								<ImageField label="Imagen" value={a.image_path} onChange={(v) => updateItem("articles", i, { image_path: v })} recommended="800 × 500 px" onError={imgErr} />
							</>
						)}
					/>
				</Group>
			</>
		);
	};

	const renderCta = () => {
		const c = content("cta_banner");
		return (
			<>
				<Group title="Textos">
					<Field label="Título" value={c.heading} onChange={(v) => setField("cta_banner", "heading", v)} />
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Texto de ejemplo dentro del campo de correo" value={c.email_placeholder} onChange={(v) => setField("cta_banner", "email_placeholder", v)} placeholder="tucorreo@gmail.com" />
						<Field label="Texto del botón" value={c.button_label} onChange={(v) => setField("cta_banner", "button_label", v)} placeholder="Regístrate" />
					</div>
					<Advanced>
						<LinkField label="Página de registro" value={c.register_url} onChange={(v) => setField("cta_banner", "register_url", v)} />
					</Advanced>
				</Group>
				<Group title="Enlace para quien ya tiene cuenta">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Pregunta" value={c.login_prompt} onChange={(v) => setField("cta_banner", "login_prompt", v)} placeholder="¿Ya tienes una cuenta?" />
						<Field label="Texto del enlace" value={c.login_label} onChange={(v) => setField("cta_banner", "login_label", v)} placeholder="Inicia Sesión." />
					</div>
					<Advanced>
						<LinkField label="Página de inicio de sesión" value={c.login_url} onChange={(v) => setField("cta_banner", "login_url", v)} />
					</Advanced>
				</Group>
			</>
		);
	};

	const renderFooter = () => {
		const f = content("footer");
		return (
			<>
				<Group title="Logo">
					<ImageField label="Logo del pie de página" value={f.logo_path} onChange={(v) => setField("footer", "logo_path", v)} recommended="SVG o PNG con fondo transparente" onError={imgErr} />
				</Group>
				<Group title="Boletín y contacto">
					<div className="grid gap-4 md:grid-cols-2">
						<Field label="Título del boletín" value={f.newsletter_heading} onChange={(v) => setField("footer", "newsletter_heading", v)} />
						<Field label="Texto del botón del boletín" value={f.newsletter_button} onChange={(v) => setField("footer", "newsletter_button", v)} placeholder="Suscribirme" />
						<Field label="Texto de ejemplo del correo" value={f.newsletter_placeholder} onChange={(v) => setField("footer", "newsletter_placeholder", v)} />
						<Field label="Descripción del boletín" multiline rows={2} value={f.newsletter_description} onChange={(v) => setField("footer", "newsletter_description", v)} className="md:col-span-2" />
						<Field label="Texto del botón “Contáctanos”" value={f.contact_label} onChange={(v) => setField("footer", "contact_label", v)} />
						<LinkField label="A dónde lleva “Contáctanos”" value={f.contact_url} onChange={(v) => setField("footer", "contact_url", v)} />
					</div>
				</Group>
				<Group title="Columna de menú">
					<Field label="Título de la columna" value={f.menu_heading} onChange={(v) => setField("footer", "menu_heading", v)} className="md:max-w-sm" />
					<LinksEditor items={f.menu_links} onChange={(v) => setField("footer", "menu_links", v)} />
				</Group>
				<Group title="Redes sociales">
					<Field label="Título de la columna" value={f.social_heading} onChange={(v) => setField("footer", "social_heading", v)} className="md:max-w-sm" />
					<LinksEditor items={f.social_links} onChange={(v) => setField("footer", "social_links", v)} titleLabel="Nombre de la red" />
				</Group>
				<Group title="Aviso de derechos">
					<Field label="Texto de derechos (copyright)" help="Si no se muestra en la página, se conserva guardado." value={f.copyright} onChange={(v) => setField("footer", "copyright", v)} />
				</Group>
			</>
		);
	};

	const renderers = {
		header: renderHeader,
		slides: renderSlides,
		promo: renderPromo,
		studies: renderStudies,
		coverage: renderCoverage,
		packages: renderPackages,
		health: renderHealth,
		orienta: renderOrienta,
		family: renderFamily,
		community: renderCommunity,
		reviews: renderReviews,
		articles: renderArticles,
		cta: renderCta,
		footer: renderFooter,
	};

	const toggleKey = (sec.keys || [])[0];
	const toggleSupported = !!toggleKey;

	return (
		<AdminLayout title="Contenido de la página de inicio">
			<div className="space-y-5">
				<div className="flex flex-wrap items-end justify-between gap-3">
					<div>
						<h1 className="text-xl font-bold text-zinc-900 dark:text-white">Contenido de la página de inicio</h1>
						<p className="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Elige una parte de la página en la lista, edítala y presiona “Guardar cambios”.</p>
					</div>
					<button type="button" onClick={resetDefaults} className="text-xs font-medium text-zinc-500 underline-offset-2 hover:text-rose-600 hover:underline">
						Restaurar contenido original
					</button>
				</div>

				<div className="grid gap-5 lg:grid-cols-[290px_minmax(0,1fr)]">
					{/* Navegación de secciones */}
					<nav aria-label="Partes de la página de inicio" className="lg:sticky lg:top-4 lg:self-start">
						<div className="lg:hidden">
							<label htmlFor="hc-section-select" className="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-200">Parte de la página</label>
							<select id="hc-section-select" value={active} onChange={(e) => goTo(e.target.value)} className={inputCls}>
								{SECTIONS.map((s, i) => (
									<option key={s.id} value={s.id}>{i + 1}. {s.label}{sectionState(s) ? " •" : ""}</option>
								))}
							</select>
						</div>
						<ol className="hidden max-h-[calc(100vh-2rem)] space-y-1 overflow-y-auto rounded-2xl border border-zinc-200 bg-white p-2 shadow-xs lg:block dark:border-zinc-800 dark:bg-zinc-900">
							{SECTIONS.map((s, i) => {
								const isActive = s.id === active;
								const k = (s.keys || [])[0];
								const hidden = k && s.id !== "header" && sections[k]?.is_active === false;
								return (
									<li key={s.id}>
										<button
											type="button"
											data-section-nav={s.id}
											onClick={() => goTo(s.id)}
											aria-current={isActive ? "page" : undefined}
											className={clsx(
												"flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left transition",
												isActive ? "bg-[#1F1B4D] text-white" : "hover:bg-zinc-100 dark:hover:bg-zinc-800"
											)}
										>
											<SectionThumb kind={s.icon} />
											<span className="min-w-0 flex-1">
												<span className={clsx("flex items-center gap-1.5 text-sm font-semibold", isActive ? "text-white" : "text-zinc-800 dark:text-zinc-100")}>
													<span className={clsx("text-xs", isActive ? "text-white/60" : "text-zinc-400")}>{i + 1}.</span>
													<span className="truncate">{s.label}</span>
													{sectionState(s) && <span className="h-2 w-2 shrink-0 rounded-full bg-amber-400" title="Cambios sin guardar" aria-label="Cambios sin guardar" />}
												</span>
												<span className={clsx("block truncate text-xs", isActive ? "text-white/70" : "text-zinc-500 dark:text-zinc-400")}>
													{hidden ? "Oculta en la página" : s.desc}
												</span>
											</span>
											{hidden && <Icon name="eyeoff" className={clsx("h-4 w-4 shrink-0", isActive ? "text-white/70" : "text-zinc-400")} />}
										</button>
									</li>
								);
							})}
						</ol>
					</nav>

					{/* Editor */}
					<div className="min-w-0 space-y-4">
						<div className="sticky top-0 z-20 -mx-1 rounded-2xl border border-zinc-200 bg-white/95 px-4 py-3 shadow-sm backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/95">
							<div className="flex flex-wrap items-center justify-between gap-3">
								<div className="flex min-w-0 items-center gap-3">
									<SectionThumb kind={sec.icon} />
									<div className="min-w-0">
										<p className="text-xs text-zinc-500 dark:text-zinc-400">Parte {secIndex + 1} de {SECTIONS.length}</p>
										<h2 className="truncate text-base font-bold text-zinc-900 dark:text-white">{sec.label}</h2>
									</div>
								</div>
								<div className="flex flex-wrap items-center gap-2">
									{dirty ? (
										<span className="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
											<span className="h-2 w-2 rounded-full bg-amber-500" /> Cambios sin guardar
										</span>
									) : (
										<span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
											<Icon name="check" className="h-3.5 w-3.5" /> Todo guardado
										</span>
									)}
									<a href={viewUrl} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200">
										<Icon name="external" className="h-4 w-4" /> Ver página
									</a>
									{currentDirty && (
										<button type="button" onClick={discardCurrent} className="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800">
											<Icon name="undo" className="h-4 w-4" /> Descartar
										</button>
									)}
									<button
										type="button"
										onClick={saveCurrent}
										disabled={saving || !currentDirty}
										className="inline-flex items-center gap-1.5 rounded-lg bg-[#1F1B4D] px-4 py-2 text-sm font-semibold text-white shadow-xs transition hover:bg-[#2A9BD8] disabled:cursor-not-allowed disabled:opacity-50"
									>
										{saving ? "Guardando..." : "Guardar cambios"}
									</button>
								</div>
							</div>
						</div>

						<div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-[#eef6fb] px-4 py-3 dark:bg-zinc-800/60">
							<p className="text-sm text-zinc-700 dark:text-zinc-200">{sec.desc}</p>
							{toggleSupported && (
								<div className="flex items-center gap-2 text-sm font-medium text-zinc-700 dark:text-zinc-200">
									<Toggle checked={sections[toggleKey]?.is_active !== false} onChange={(v) => setActiveFlag(toggleKey, v)} label="Mostrar esta sección en la página" />
									<span>{sections[toggleKey]?.is_active !== false ? "Se muestra en la página" : "Oculta en la página"}</span>
								</div>
							)}
						</div>

						{renderers[sec.id]()}

						<div className="flex items-center justify-between pt-2">
							<button type="button" disabled={secIndex === 0} onClick={() => goTo(SECTIONS[secIndex - 1].id)} className="inline-flex items-center gap-1 text-sm font-semibold text-zinc-600 hover:text-[#2A9BD8] disabled:opacity-30 dark:text-zinc-300">
								← {secIndex > 0 ? SECTIONS[secIndex - 1].label : ""}
							</button>
							<button type="button" disabled={secIndex === SECTIONS.length - 1} onClick={() => goTo(SECTIONS[secIndex + 1].id)} className="inline-flex items-center gap-1 text-sm font-semibold text-zinc-600 hover:text-[#2A9BD8] disabled:opacity-30 dark:text-zinc-300">
								{secIndex < SECTIONS.length - 1 ? SECTIONS[secIndex + 1].label : ""} →
							</button>
						</div>
					</div>
				</div>
			</div>

			<ConfirmDialog open={!!confirm} title={confirm?.title} message={confirm?.message} confirmLabel={confirm?.confirmLabel} onConfirm={confirm?.onConfirm} onCancel={() => setConfirm(null)} />
			<Toast toast={toast} onClose={() => setToast(null)} />
		</AdminLayout>
	);
}
