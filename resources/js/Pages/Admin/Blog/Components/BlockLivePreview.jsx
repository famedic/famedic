import HealthIcon from "@/Components/HealthEducation/HealthIcon";
import { ArrowTopRightOnSquareIcon, PhotoIcon, PlayCircleIcon, MusicalNoteIcon } from "@heroicons/react/20/solid";

function escapeHtml(text) {
	return String(text ?? "")
		.replace(/&/g, "&amp;")
		.replace(/</g, "&lt;")
		.replace(/>/g, "&gt;")
		.replace(/"/g, "&quot;")
		.replace(/'/g, "&#39;");
}

function safeHref(url) {
	const value = String(url ?? "").trim();
	if (!value) return null;
	if (value.startsWith("/") && !value.startsWith("//")) return value;
	if (value.startsWith("#")) return value;
	if (/^(https?:|mailto:|tel:)/i.test(value)) return value;
	return null;
}

/** Convierte Markdown básico (negritas, cursivas, código, enlaces) a HTML seguro para preview en vivo. */
export function renderInlineMarkdown(text) {
	let html = escapeHtml(text);
	html = html.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (_, label, url) => {
		const href = safeHref(url);
		if (!href) return label;
		const external = /^https?:/i.test(href);
		return '<a href="' + escapeHtml(href) + '"' + (external ? ' target="_blank" rel="noopener noreferrer"' : "") + ' class="text-[#1D6FE0] underline">' + label + "</a>";
	});
	html = html.replace(/\*\*([^*\n]+)\*\*/g, "<strong>$1</strong>");
	html = html.replace(/__([^_\n]+)__/g, "<strong>$1</strong>");
	html = html.replace(/(^|[^*])\*([^*\n]+)\*(?!\*)/g, "$1<em>$2</em>");
	html = html.replace(/\x60([^\x60\n]+)\x60/g, '<code class="rounded bg-slate-100 px-1 py-0.5 text-[0.9em]">$1</code>');
	return html;
}

function renderParagraphHtml(text) {
	const trimmed = String(text ?? "").trim();
	if (!trimmed) return "";
	return trimmed
		.split(/\n{2,}/)
		.map((part) => "<p>" + renderInlineMarkdown(part).replace(/\n/g, "<br />") + "</p>")
		.join("");
}

function extractYouTubeId(url) {
	const value = String(url ?? "");
	const match = value.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
	return match ? match[1] : null;
}

function detectProvider(url) {
	const value = String(url ?? "").toLowerCase();
	if (value.includes("youtu")) return { id: "youtube", label: "YouTube" };
	if (value.includes("spotify")) return { id: "spotify", label: "Spotify" };
	if (value.includes("instagram")) return { id: "instagram", label: "Instagram" };
	if (value.includes("facebook") || value.includes("fb.watch")) return { id: "facebook", label: "Facebook" };
	if (value.includes("tiktok")) return { id: "tiktok", label: "TikTok" };
	return { id: "external", label: "Enlace embebido" };
}

const TARGET_TYPE_LABELS = {
	laboratory_test: "Estudio de laboratorio",
	laboratory_category: "Categoría de laboratorio",
	laboratory_brand: "Catálogo de laboratorio",
	membership: "Membresía médica Famedic",
	landing: "Landing de campaña",
	path: "Página interna de Famedic",
};

/**
 * Vista previa en vivo de un solo bloque o de una lista de bloques,
 * replicando la estética editorial de la página pública (BlockRenderer / Show.jsx)
 * sin necesidad de guardar borrador ni pasar por el servidor.
 */
export default function BlockLivePreview({ block, blocks, compact = false }) {
	const list = blocks ?? (block ? [block] : []);

	if (list.length === 0) {
		return (
			<p className="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-4 text-center text-sm text-slate-500">
				Agrega bloques para ver aquí la vista previa en vivo.
			</p>
		);
	}

	return (
		<div
			className={
				"prose prose-slate max-w-none prose-headings:font-poppins prose-headings:font-bold prose-headings:text-[#0B1F4B] prose-a:text-[#1D6FE0] prose-strong:text-[#0B1F4B] prose-img:rounded-2xl prose-li:marker:text-[#1D6FE0]" +
				(compact ? " [&>*:first-child]:mt-0 [&>*:last-child]:mb-0" : "")
			}
		>
			{list.map((item, idx) => (
				<LiveBlock key={item.id ?? idx} block={item} compact={compact} />
			))}
		</div>
	);
}

function EmptyHint({ label }) {
	return (
		<div className="not-prose rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-3 text-xs text-slate-500">
			{label}
		</div>
	);
}

function LiveBlock({ block, compact }) {
	const data = block?.data || {};
	const margin = compact ? "my-2" : "my-7";

	switch (block?.type) {
		case "paragraph": {
			const html = renderParagraphHtml(data.text);
			if (!html) return <EmptyHint label="Párrafo vacío — escribe texto para previsualizarlo." />;
			return <div dangerouslySetInnerHTML={{ __html: html }} />;
		}

		case "heading": {
			const text = String(data.text ?? "").trim();
			if (!text) return <EmptyHint label="Encabezado vacío — escribe un título." />;
			const level = [2, 3, 4].includes(Number(data.level)) ? Number(data.level) : 2;
			const Tag = "h" + level;
			return <Tag>{text}</Tag>;
		}

		case "list": {
			const items = (data.items || []).map((i) => String(i ?? "").trim()).filter(Boolean);
			if (items.length === 0) return <EmptyHint label="Lista vacía — agrega al menos un elemento." />;
			const Tag = data.style === "ordered" ? "ol" : "ul";
			return (
				<Tag>
					{items.map((item, index) => (
						<li key={index} dangerouslySetInnerHTML={{ __html: renderInlineMarkdown(item) }} />
					))}
				</Tag>
			);
		}

		case "quote": {
			const text = String(data.text ?? "").trim();
			if (!text) return <EmptyHint label="Cita vacía — escribe el texto de la cita." />;
			return (
				<blockquote className="border-l-4 border-[#1D6FE0] bg-blue-50/40 py-2 pl-4 pr-3 italic text-slate-700">
					<p className="m-0" dangerouslySetInnerHTML={{ __html: renderInlineMarkdown(text) }} />
					{data.cite && (
						<footer className="mt-2 text-sm not-italic font-medium text-[#0B1F4B]">
							— <cite>{data.cite}</cite>
						</footer>
					)}
				</blockquote>
			);
		}

		case "steps": {
			const items = (data.items || []).filter((i) => (i?.title || "").trim() || (i?.text || "").trim());
			if (items.length === 0 && !data.title) {
				return <EmptyHint label="Bloque de pasos vacío — agrega un título y pasos." />;
			}
			return (
				<section className={"not-prose " + margin + " space-y-3"}>
					{data.title && <h3 className="font-poppins text-xl font-bold text-[#0B1F4B]">{data.title}</h3>}
					<ol className="space-y-3">
						{items.map((item, index) => {
							const stepImg = item?.media?.url;
							return (
								<li
									key={index}
									className="flex items-stretch gap-4 overflow-hidden rounded-2xl border border-slate-100 bg-gradient-to-r from-[#F3F7FE] to-white p-3 shadow-sm sm:p-4"
								>
									<span className="flex size-12 shrink-0 items-center justify-center self-center rounded-2xl bg-white text-[#1D6FE0] shadow-sm sm:size-14">
										<HealthIcon name={item.icon || "heart-pulse"} className="size-7" strokeWidth={1.5} />
									</span>
									<div className="min-w-0 flex-1 self-center">
										<p className="font-poppins text-base font-bold text-[#0B1F4B]">
											{data.numbered !== false ? index + 1 + ". " : ""}
											{item.title || "Paso " + (index + 1)}
										</p>
										{item.text && <p className="mt-1 text-sm leading-relaxed text-slate-600">{item.text}</p>}
									</div>
									{stepImg && (
										<img
											src={stepImg}
											alt={item.alt || ""}
											className="hidden h-20 w-32 shrink-0 rounded-xl object-cover sm:block"
										/>
									)}
								</li>
							);
						})}
					</ol>
				</section>
			);
		}

		case "highlights": {
			const items = (data.items || []).filter((i) => (i?.text || "").trim());
			if (items.length === 0 && !data.title) {
				return <EmptyHint label="Recuadro destacado vacío — agrega puntos clave." />;
			}
			return (
				<section className={"not-prose " + margin + " space-y-3"}>
					{data.title && <h2 className="font-poppins text-2xl font-bold text-[#0B1F4B]">{data.title}</h2>}
					<div className="grid divide-y divide-blue-100 rounded-2xl border border-blue-100 bg-[#F3F7FE] sm:grid-cols-3 sm:divide-x sm:divide-y-0">
						{items.map((item, index) => (
							<div key={index} className="flex items-center gap-3 p-4">
								<HealthIcon name={item.icon || "heart-pulse"} className="size-8 shrink-0 text-[#1D6FE0]" strokeWidth={1.5} />
								<p className="text-sm text-slate-700">{item.text}</p>
							</div>
						))}
					</div>
				</section>
			);
		}

		case "cta": {
			const text = String(data.text || "").trim();
			const split = text.indexOf(": ");
			const title = split > 0 && split < 60 ? text.slice(0, split) : null;
			const body = title ? text.slice(split + 2) : text;
			const label = String(data.label || "").trim() || "Etiqueta del botón";
			const targetType = data.target?.type ? TARGET_TYPE_LABELS[data.target.type] || data.target.type : null;

			return (
				<aside className={"not-prose " + margin + " flex flex-col gap-4 rounded-2xl border border-blue-100 bg-gradient-to-r from-[#EEF4FF] to-[#F5F9FF] p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6"}>
					<div className="flex items-center gap-4">
						<span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white text-[#1D6FE0] shadow-sm">
							<HealthIcon name={title ? "heart-pulse" : "calendar"} className="size-6" />
						</span>
						<div className="space-y-0.5">
							{title && <p className="font-poppins text-lg font-bold text-[#0B1F4B]">{title}</p>}
							{body ? (
								<p className="text-sm text-slate-600 sm:max-w-md">{body}</p>
							) : (
								<p className="text-xs italic text-slate-400">Agrega un texto descriptivo (ej. "Título: descripción").</p>
							)}
							{targetType ? (
								<p className="text-[11px] font-medium text-[#1D6FE0]">Destino vinculado: {targetType}</p>
							) : (
								<p className="text-[11px] text-amber-700">Falta seleccionar el destino de Famedic</p>
							)}
						</div>
					</div>
					<span className="inline-flex w-fit shrink-0 items-center justify-center gap-2 rounded-full bg-[#1D6FE0] px-5 py-2.5 text-sm font-semibold text-white shadow">
						{label}
						<HealthIcon name="arrow-right" className="size-4" strokeWidth={2} />
					</span>
				</aside>
			);
		}

		case "image": {
			const url = block?.media?.url;
			if (!url) {
				return (
					<div className={"not-prose " + margin + " flex items-center gap-3 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-500"}>
						<PhotoIcon className="size-6 shrink-0 text-slate-400" />
						<span>Bloque de imagen — sube o selecciona una imagen para verla aquí.</span>
					</div>
				);
			}
			return (
				<figure className={"not-prose " + margin}>
					<img src={url} alt={data.alt || ""} className="h-auto w-full rounded-2xl object-cover shadow-sm" />
					{data.caption && <figcaption className="mt-2 text-sm text-slate-500">{data.caption}</figcaption>}
				</figure>
			);
		}

		case "video": {
			const url = block?.media?.url;
			if (!url) {
				return (
					<div className={"not-prose " + margin + " flex items-center gap-3 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-500"}>
						<PlayCircleIcon className="size-6 shrink-0 text-slate-400" />
						<span>Bloque de video — sube un archivo de video para previsualizarlo.</span>
					</div>
				);
			}
			return (
				<figure className={"not-prose " + margin}>
					<video controls preload="metadata" playsInline poster={block.media.poster_url || undefined} className="aspect-video w-full rounded-2xl bg-black">
						<source src={url} type={block.media.mime || undefined} />
					</video>
					{(data.title || data.caption) && (
						<figcaption className="mt-2 text-sm text-slate-600">
							{data.title && <span className="font-semibold">{data.title}</span>}
							{data.title && data.caption ? " — " : ""}
							{data.caption}
						</figcaption>
					)}
				</figure>
			);
		}

		case "audio": {
			const url = block?.media?.url;
			if (!url) {
				return (
					<div className={"not-prose " + margin + " flex items-center gap-3 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-500"}>
						<MusicalNoteIcon className="size-6 shrink-0 text-slate-400" />
						<span>Bloque de audio — sube un archivo de audio para previsualizarlo.</span>
					</div>
				);
			}
			return (
				<figure className={"not-prose " + margin + " rounded-2xl border border-slate-200 bg-slate-50 p-4"}>
					{data.title && <p className="mb-2 font-semibold text-[#0B1F4B]">{data.title}</p>}
					<audio controls preload="metadata" className="w-full">
						<source src={url} type={block.media.mime || undefined} />
					</audio>
					{data.caption && <figcaption className="mt-2 text-sm text-slate-600">{data.caption}</figcaption>}
				</figure>
			);
		}

		case "embed": {
			const url = String(data.url || "").trim();
			if (!url) return <EmptyHint label="Embed vacío — pega un enlace de YouTube o Spotify." />;
			const ytId = extractYouTubeId(url);
			const provider = detectProvider(url);
			return (
				<figure className={"not-prose " + margin + " overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"}>
					{ytId ? (
						<div className="relative aspect-video w-full bg-slate-900">
							<img
								src={"https://img.youtube.com/vi/" + ytId + "/hqdefault.jpg"}
								alt={data.caption || "Miniatura de YouTube"}
								className="h-full w-full object-cover opacity-90"
							/>
							<span className="absolute inset-0 flex items-center justify-center">
								<span className="flex size-14 items-center justify-center rounded-full bg-red-600 text-white shadow-lg">
									<PlayCircleIcon className="size-9" />
								</span>
							</span>
						</div>
					) : (
						<div className="flex items-center justify-between gap-3 bg-slate-50 px-4 py-4">
							<div>
								<p className="text-sm font-semibold text-[#0B1F4B]">Reproductor de {provider.label}</p>
								<p className="truncate text-xs text-slate-500">{url}</p>
							</div>
							<ArrowTopRightOnSquareIcon className="size-4 shrink-0 text-slate-400" />
						</div>
					)}
					{data.caption && <figcaption className="px-4 py-2.5 text-sm text-slate-600">{data.caption}</figcaption>}
				</figure>
			);
		}

		case "social": {
			const url = String(data.url || "").trim();
			if (!url) return <EmptyHint label="Publicación social vacía — pega un enlace de Instagram, Facebook o TikTok." />;
			const provider = detectProvider(url);
			return (
				<figure className={"not-prose " + margin + " max-w-xl rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"}>
					<p className="text-sm font-semibold text-[#0B1F4B]">Publicación en {provider.label}</p>
					{data.caption && <p className="mt-1 text-sm text-slate-600">{data.caption}</p>}
					<p className="mt-2 truncate text-xs text-[#1D6FE0]">{url}</p>
				</figure>
			);
		}

		default:
			return null;
	}
}
