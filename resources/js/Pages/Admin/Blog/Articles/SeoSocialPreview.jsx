import { useMemo, useState } from "react";

/**
 * Vista previa en vivo de SEO y redes sociales del artículo.
 *
 * Replica exactamente cómo BlogSeo::forArticle arma los metadatos públicos:
 * - <title> y og:title / twitter:title = (seo_title || title || "Sin título") + " | Educación en Salud Famedic"
 * - description / og:description / twitter:description = seo_description || resumen || texto plano del contenido (máx. 160)
 * - og:image / twitter:image = portada en variante "og" (1200×630, recorte centrado) || /images/og/famedic-og.png
 * - og:url / canonical = /educacion-en-salud/{slug}
 * El artículo no tiene un campo de imagen SEO propio: siempre se comparte la portada.
 */

const TITLE_SUFFIX = " | Educación en Salud Famedic";
const DEFAULT_OG_IMAGE = "/images/og/famedic-og.png";

const PLATFORMS = [
	{ key: "whatsapp", label: "WhatsApp" },
	{ key: "facebook", label: "Facebook / LinkedIn" },
	{ key: "x", label: "X (Twitter)" },
	{ key: "google", label: "Google" },
];

function stripInline(text) {
	return String(text ?? "")
		.replace(/\[([^\]]*)\]\([^)]*\)/g, "$1")
		.replace(/[*_#>\x60~]/g, "")
		.replace(/<[^>]+>/g, " ");
}

/** Aproximación en el navegador del texto plano del contenido (igual que el servidor). */
function blocksPlainText(blocks = []) {
	return blocks
		.map(({ type, data = {} }) => {
			if (type === "paragraph" || type === "list") {
				const parts = type === "list" ? data.items || [] : [data.text || ""];
				return parts.map(stripInline).join(" ");
			}
			if (type === "heading" || type === "quote") return String(data.text || "").trim();
			if (type === "steps") return [data.title, ...(data.items || []).map((i) => ((i.title || "") + " " + (i.text || "")).trim())].join(" ");
			if (type === "highlights") return [data.title, ...(data.items || []).map((i) => i.text || "")].join(" ");
			return "";
		})
		.filter((part) => String(part).trim() !== "")
		.join(" ")
		.trim();
}

/** Equivalente a Str::limit($text, $limit, '…'). */
function limitText(text, limit) {
	const value = String(text ?? "").trim().replace(/\s+/gu, " ");
	const chars = Array.from(value);
	return chars.length > limit ? chars.slice(0, limit).join("").trimEnd() + "…" : value;
}

const length = (text) => Array.from(String(text ?? "")).length;

function truncateVisual(text, max) {
	const chars = Array.from(String(text ?? ""));
	return chars.length > max ? chars.slice(0, max - 1).join("").trimEnd() + "…" : text;
}

export function resolveSeoPreview({ title, slug, excerpt, seo_title, seo_description, cover_media, blocks }) {
	const cleanTitle = String(title ?? "").trim();
	const baseTitle = String(seo_title ?? "").trim() || cleanTitle || "Sin título";
	const fullTitle = baseTitle + TITLE_SUFFIX;

	const cleanSeoDescription = String(seo_description ?? "").trim();
	const cleanExcerpt = String(excerpt ?? "").trim();
	let description = cleanSeoDescription;
	let descriptionSource = "seo";
	if (!description) {
		const fallback = cleanExcerpt || blocksPlainText(blocks);
		description = limitText(fallback, 160);
		descriptionSource = cleanExcerpt ? "excerpt" : fallback ? "content" : "empty";
	}

	const coverReady = cover_media && cover_media.url && (cover_media.status ?? "ready") === "ready";
	const image = coverReady ? cover_media.url : DEFAULT_OG_IMAGE;
	const imageSource = coverReady ? "cover" : "default";

	const cleanSlug = String(slug ?? "").trim();

	return {
		baseTitle,
		titleSource: String(seo_title ?? "").trim() ? "seo" : cleanTitle ? "title" : "empty",
		fullTitle,
		description,
		descriptionSource,
		image,
		imageSource,
		slug: cleanSlug,
	};
}

function StatusPill({ tone, children }) {
	const tones = {
		ok: "bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300",
		warn: "bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300",
		bad: "bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-300",
		info: "bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-500/10 dark:text-sky-300",
	};
	return <span className={"inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset " + tones[tone]}>{children}</span>;
}

function HealthItem({ label, value, hint, tone, status }) {
	return (
		<div className="rounded-lg border border-zinc-200 bg-white p-3 dark:border-white/10 dark:bg-zinc-900">
			<p className="text-xs font-medium text-zinc-500">{label}</p>
			<p className="mt-0.5 text-lg font-semibold text-zinc-900 dark:text-white">{value}</p>
			<div className="mt-1">
				<StatusPill tone={tone}>{status}</StatusPill>
			</div>
			{hint && <p className="mt-1 text-xs text-zinc-500">{hint}</p>}
		</div>
	);
}

function SharedImage({ src, alt, rounded = "", className = "" }) {
	return (
		<div className={"relative aspect-[1.91/1] w-full overflow-hidden bg-zinc-100 dark:bg-zinc-800 " + rounded + " " + className}>
			<img src={src} alt={alt} className="h-full w-full object-cover" loading="lazy" />
		</div>
	);
}

export default function SeoSocialPreview({ data }) {
	const [platform, setPlatform] = useState("whatsapp");
	const seo = useMemo(() => resolveSeoPreview(data), [data]);
	const origin = typeof window !== "undefined" ? window.location.origin : "";
	const host = origin.replace(/^https?:\/\//, "");
	const slugPart = seo.slug || "mi-articulo";
	const url = origin + "/educacion-en-salud/" + slugPart;
	const displayDescription = seo.description || "Sin descripción: agrega un resumen o una meta descripción.";
	const imageAlt = data.cover_alt || seo.baseTitle;

	const titleLen = length(seo.fullTitle);
	const baseLen = length(seo.baseTitle);
	const descLen = length(seo.description);

	const titleHealth =
		seo.titleSource === "empty"
			? { tone: "bad", status: "Sin título" }
			: titleLen <= 60
				? { tone: "ok", status: "Óptimo" }
				: titleLen <= 70
					? { tone: "warn", status: "Google puede recortarlo" }
					: { tone: "bad", status: "Se truncará" };

	const descHealth =
		descLen === 0
			? { tone: "bad", status: "Sin descripción" }
			: descLen < 70
				? { tone: "warn", status: "Muy corta" }
				: descLen <= 160
					? { tone: "ok", status: "Óptimo" }
					: { tone: "warn", status: "Se truncará" };

	return (
		<section className="space-y-4 rounded-xl border border-zinc-200 bg-zinc-50/60 p-4 dark:border-white/10 dark:bg-white/5" aria-label="Vista previa de SEO y redes sociales">
			<div className="space-y-1">
				<h3 className="text-sm font-semibold text-zinc-900 dark:text-white">Vista previa al compartir y en buscadores</h3>
				<p className="text-xs text-zinc-500">
					Se actualiza mientras escribes, sin necesidad de guardar. Usa los mismos valores que publica la página del artículo.
				</p>
			</div>

			{/* Salud SEO */}
			<div className="grid gap-3 sm:grid-cols-3">
				<HealthItem
					label="Título compartido"
					value={titleLen + " car."}
					tone={titleHealth.tone}
					status={titleHealth.status}
					hint={"Título " + baseLen + " + “| Educación en Salud Famedic”. Ideal: hasta 60 en total."}
				/>
				<HealthItem
					label="Descripción"
					value={descLen + " car."}
					tone={descHealth.tone}
					status={descHealth.status}
					hint="Ideal: entre 120 y 160 caracteres."
				/>
				<HealthItem
					label="Imagen para compartir"
					value={seo.imageSource === "cover" ? "Portada" : "Predeterminada"}
					tone={seo.imageSource === "cover" ? "ok" : "warn"}
					status={seo.imageSource === "cover" ? "Usa la portada" : "Sin portada"}
					hint={seo.imageSource === "cover" ? "Se recorta a 1200×630 px." : "Se usará la imagen general de Famedic."}
				/>
			</div>

			{/* Origen de los valores */}
			<dl className="grid gap-x-4 gap-y-1 text-xs text-zinc-600 sm:grid-cols-3 dark:text-zinc-300">
				<div>
					<dt className="inline font-medium">Título: </dt>
					<dd className="inline">{seo.titleSource === "seo" ? "Título SEO" : seo.titleSource === "title" ? "Título del artículo" : "Sin título"}</dd>
				</div>
				<div>
					<dt className="inline font-medium">Descripción: </dt>
					<dd className="inline">
						{{ seo: "Meta descripción", excerpt: "Resumen del artículo", content: "Inicio del contenido", empty: "Sin descripción" }[seo.descriptionSource]}
					</dd>
				</div>
				<div>
					<dt className="inline font-medium">Imagen: </dt>
					<dd className="inline">{seo.imageSource === "cover" ? "Portada del artículo (1200×630)" : "Imagen predeterminada de Famedic"}</dd>
				</div>
			</dl>

			{/* Imagen compartida */}
			<div className="space-y-2">
				<div className="flex flex-wrap items-center justify-between gap-2">
					<p className="text-xs font-medium text-zinc-700 dark:text-zinc-200">Imagen que se mostrará (recorte 1.91:1)</p>
					<StatusPill tone={seo.imageSource === "cover" ? "info" : "warn"}>
						{seo.imageSource === "cover" ? "Portada del artículo (1200×630 recomendado)" : "Imagen predeterminada de Famedic"}
					</StatusPill>
				</div>
				<div className="max-w-sm overflow-hidden rounded-lg border border-zinc-200 dark:border-white/10">
					<SharedImage src={seo.image} alt={imageAlt} />
				</div>
				{seo.imageSource === "default" && (
					<p className="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
						Sin imagen de portada: al compartir en redes aparecerá la imagen general de Famedic. Agrega una portada en el panel lateral
						(recomendado 1200×630 px) para que el artículo se comparta con su propia imagen.
					</p>
				)}
			</div>

			{/* Selector de plataforma */}
			<div role="tablist" aria-label="Plataforma" className="flex flex-wrap gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-white/10">
				{PLATFORMS.map((item) => (
					<button
						key={item.key}
						type="button"
						role="tab"
						aria-selected={platform === item.key}
						onClick={() => setPlatform(item.key)}
						className={
							"rounded-md px-3 py-1.5 text-xs font-medium transition " +
							(platform === item.key
								? "bg-white text-famedic-dark shadow-sm dark:bg-zinc-800 dark:text-white"
								: "text-zinc-600 hover:text-zinc-900 dark:text-zinc-300")
						}
					>
						{item.label}
					</button>
				))}
			</div>

			{platform === "whatsapp" && (
				<div className="rounded-xl bg-[#efeae2] p-4 dark:bg-[#0b141a]" aria-label="Vista previa en WhatsApp">
					<div className="ml-auto max-w-sm rounded-lg rounded-tr-none bg-[#d9fdd3] p-1 shadow-sm dark:bg-[#005c4b]">
						<div className="overflow-hidden rounded-md bg-black/5 dark:bg-black/20">
							<SharedImage src={seo.image} alt={imageAlt} />
							<div className="space-y-0.5 px-2.5 py-2">
								<p className="line-clamp-2 text-sm font-medium text-zinc-900 dark:text-white">{seo.fullTitle}</p>
								<p className="line-clamp-2 text-xs text-zinc-600 dark:text-zinc-300">{displayDescription}</p>
								<p className="truncate text-xs text-zinc-500 dark:text-zinc-400">{host}</p>
							</div>
						</div>
						<p className="break-all px-2 pt-1 text-sm text-[#027eb5] dark:text-[#53bdeb]">{url}</p>
						<p className="px-2 pb-0.5 text-right text-[10px] text-zinc-500 dark:text-zinc-300">
							12:00 <span aria-hidden="true" className="text-[#53bdeb]">✓✓</span>
						</p>
					</div>
				</div>
			)}

			{platform === "facebook" && (
				<div className="rounded-xl bg-[#f0f2f5] p-4 dark:bg-zinc-950" aria-label="Vista previa en Facebook y LinkedIn">
					<div className="mx-auto max-w-lg overflow-hidden rounded-lg border border-[#dadde1] bg-white dark:border-white/10">
						<SharedImage src={seo.image} alt={imageAlt} />
						<div className="space-y-0.5 bg-[#f0f2f5] px-3 py-2 dark:bg-zinc-800">
							<p className="truncate text-xs uppercase text-[#65676b] dark:text-zinc-400">{host}</p>
							<p className="line-clamp-2 text-base font-semibold leading-snug text-[#1d2129] dark:text-white">{seo.fullTitle}</p>
							<p className="line-clamp-1 text-sm text-[#65676b] dark:text-zinc-300">{displayDescription}</p>
						</div>
					</div>
				</div>
			)}

			{platform === "x" && (
				<div className="rounded-xl bg-white p-4 dark:bg-black" aria-label="Vista previa en X">
					<div className="relative mx-auto max-w-lg overflow-hidden rounded-2xl border border-[#cfd9de] dark:border-[#2f3336]">
						<SharedImage src={seo.image} alt={imageAlt} />
						<span className="absolute bottom-3 left-3 max-w-[85%] truncate rounded bg-black/75 px-1.5 py-0.5 text-xs text-white">{seo.fullTitle}</span>
					</div>
					<p className="mx-auto mt-1 max-w-lg truncate text-xs text-[#536471]">De {host}</p>
				</div>
			)}

			{platform === "google" && (
				<div className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-white/10 dark:bg-zinc-900" aria-label="Vista previa en Google">
					<div className="max-w-xl space-y-0.5 font-[arial,sans-serif]">
						<div className="flex items-center gap-2">
							<img src="/favicon.ico" alt="" className="size-6 rounded-full border border-zinc-200 bg-white p-0.5" />
							<div className="min-w-0 leading-tight">
								<p className="text-sm text-[#202124] dark:text-zinc-100">Famedic</p>
								<p className="truncate text-xs text-[#4d5156] dark:text-zinc-400">
									{host} › educacion-en-salud › {slugPart}
								</p>
							</div>
						</div>
						<p className="text-xl leading-snug text-[#1a0dab] dark:text-blue-300">{truncateVisual(seo.fullTitle, 60)}</p>
						<p className="text-sm leading-snug text-[#4d5156] dark:text-zinc-300">{truncateVisual(displayDescription, 160)}</p>
					</div>
				</div>
			)}

			<p className="text-xs text-zinc-500">
				Cada red puede mostrar el título y la descripción con ligeros recortes según el dispositivo.
			</p>
		</section>
	);
}
