import { useEffect, useRef, useState } from "react";
import { PlayIcon, ArrowTopRightOnSquareIcon } from "@heroicons/react/20/solid";
import HealthIcon from "@/Components/HealthEducation/HealthIcon";

/**
 * Renderiza los bloques ya procesados por el servidor (BlogContentRenderer).
 * El HTML de párrafos/listas/citas llega sanitizado desde el servidor.
 * Se usa tanto en la página pública como en la vista previa.
 */
export default function BlockRenderer({ blocks = [] }) {
	return (
		<div className="fm-blog-prose prose prose-slate max-w-none prose-headings:font-poppins prose-headings:font-bold prose-headings:text-[#1F1B4D] prose-a:text-[#2A9BD8] prose-strong:text-[#1F1B4D] prose-img:rounded-2xl prose-li:marker:text-[#2A9BD8] dark:prose-invert">
			{blocks.map((block) => (
				<Block key={block.id} block={block} />
			))}
		</div>
	);
}

function Block({ block }) {
	switch (block.type) {
		case "paragraph":
			return <div dangerouslySetInnerHTML={{ __html: block.html }} />;
		case "heading": {
			const Tag = `h${block.level}`;
			return <Tag id={block.anchor}>{block.text}</Tag>;
		}
		case "list": {
			const Tag = block.style === "ordered" ? "ol" : "ul";
			return (
				<Tag>
					{block.items.map((item, index) => (
						<li key={index} dangerouslySetInnerHTML={{ __html: item }} />
					))}
				</Tag>
			);
		}
		case "quote":
			return (
				<blockquote>
					<p dangerouslySetInnerHTML={{ __html: block.html }} />
					{block.cite && (
						<footer className="not-italic">
							— <cite>{block.cite}</cite>
						</footer>
					)}
				</blockquote>
			);
		case "image":
			return (
				<figure>
					<img
						src={block.media.url}
						alt={block.alt || ""}
						width={block.media.width || undefined}
						height={block.media.height || undefined}
						loading="lazy"
						decoding="async"
						className="h-auto w-full"
					/>
					{block.caption && <figcaption>{block.caption}</figcaption>}
				</figure>
			);
		case "video":
			return (
				<figure className="not-prose my-8">
					<video
						controls
						preload="none"
						playsInline
						poster={block.media.poster_url || undefined}
						className="aspect-video w-full rounded-2xl bg-black"
						aria-label={block.title || "Video"}
					>
						<source src={block.media.url} type={block.media.mime || undefined} />
						Tu navegador no puede reproducir este video.{" "}
						<a href={block.media.url}>Descargar video</a>
					</video>
					<Caption title={block.title} caption={block.caption} />
				</figure>
			);
		case "audio":
			return (
				<figure className="not-prose my-8 rounded-2xl border border-zinc-200 bg-zinc-50 p-4 dark:border-white/10 dark:bg-white/5">
					{block.title && (
						<p className="mb-2 font-semibold text-famedic-dark dark:text-white">
							{block.title}
						</p>
					)}
					<audio
						controls
						preload="none"
						className="w-full"
						aria-label={block.title || "Audio"}
					>
						<source src={block.media.url} type={block.media.mime || undefined} />
						<a href={block.media.url}>Descargar audio</a>
					</audio>
					{block.caption && (
						<figcaption className="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
							{block.caption}
						</figcaption>
					)}
				</figure>
			);
		case "embed":
			return block.provider === "youtube" ? (
				<YouTubeEmbed block={block} />
			) : (
				<SpotifyEmbed block={block} />
			);
		case "social":
			return <SocialEmbed block={block} />;
		case "cta":
			return <CtaBlock block={block} />;
		case "steps":
			return <StepsBlock block={block} />;
		case "highlights":
			return <HighlightsBlock block={block} />;
		default:
			return null;
	}
}

function Caption({ title, caption }) {
	if (!title && !caption) return null;

	return (
		<figcaption className="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
			{title && <span className="font-semibold">{title}</span>}
			{title && caption ? " — " : ""}
			{caption}
		</figcaption>
	);
}

/** Fachada: el reproductor de YouTube sólo se carga al interactuar. */
function YouTubeEmbed({ block }) {
	const [active, setActive] = useState(false);

	return (
		<figure className="not-prose my-8">
			<div className="relative aspect-video w-full overflow-hidden rounded-2xl bg-black">
				{active ? (
					<iframe
						src={block.embed_url}
						title={block.caption || "Video de YouTube"}
						className="absolute inset-0 h-full w-full"
						allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
						allowFullScreen
						referrerPolicy="strict-origin-when-cross-origin"
					/>
				) : (
					<button
						type="button"
						onClick={() => setActive(true)}
						className="group absolute inset-0 flex h-full w-full items-center justify-center focus:outline-none focus-visible:ring-4 focus-visible:ring-famedic-light"
						aria-label={`Reproducir video${block.caption ? `: ${block.caption}` : ""}`}
					>
						{block.thumbnail_url && (
							<img
								src={block.thumbnail_url}
								alt=""
								loading="lazy"
								className="absolute inset-0 h-full w-full object-cover opacity-90"
							/>
						)}
						<span className="relative flex size-16 items-center justify-center rounded-full bg-red-600 text-white shadow-lg transition group-hover:scale-105">
							<PlayIcon className="size-8" aria-hidden="true" />
						</span>
					</button>
				)}
			</div>
			<figcaption className="mt-2 flex flex-wrap items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
				{block.caption}
				<a
					href={block.url}
					target="_blank"
					rel="noopener noreferrer"
					className="inline-flex items-center gap-1 text-famedic-light underline"
				>
					Ver en YouTube
					<ArrowTopRightOnSquareIcon className="size-3.5" aria-hidden="true" />
				</a>
			</figcaption>
		</figure>
	);
}

function useNearViewport(rootMargin = "300px") {
	const ref = useRef(null);
	const [near, setNear] = useState(false);

	useEffect(() => {
		if (near || !ref.current) return;
		if (typeof IntersectionObserver === "undefined") {
			setNear(true);
			return;
		}
		const observer = new IntersectionObserver(
			(entries) => {
				if (entries.some((entry) => entry.isIntersecting)) {
					setNear(true);
					observer.disconnect();
				}
			},
			{ rootMargin },
		);
		observer.observe(ref.current);
		return () => observer.disconnect();
	}, [near, rootMargin]);

	return [ref, near];
}

/** Spotify se carga al acercarse a la vista (sin reproducción automática). */
function SpotifyEmbed({ block }) {
	const [ref, near] = useNearViewport();
	const height = block.height || 152;

	return (
		<figure className="not-prose my-8" ref={ref}>
			<div
				className="w-full overflow-hidden rounded-xl bg-zinc-100 dark:bg-white/5"
				style={{ height }}
			>
				{near ? (
					<iframe
						src={block.embed_url}
						title={block.caption || "Reproductor de Spotify"}
						width="100%"
						height={height}
						loading="lazy"
						allow="clipboard-write; encrypted-media; fullscreen; picture-in-picture"
						className="border-0"
					/>
				) : (
					<a
						href={block.url}
						target="_blank"
						rel="noopener noreferrer"
						className="flex h-full items-center justify-center text-sm text-zinc-600"
					>
						Escuchar en Spotify
					</a>
				)}
			</div>
			{block.caption && (
				<figcaption className="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
					{block.caption}
				</figcaption>
			)}
		</figure>
	);
}

/**
 * Publicaciones de redes: tarjeta con enlace siempre visible. Si el proveedor
 * admite embed, se carga sólo cuando el lector lo pide; si la publicación es
 * privada o el proveedor bloquea el embed, la tarjeta sigue funcionando.
 */
function SocialEmbed({ block }) {
	const [active, setActive] = useState(false);
	const tall = block.provider !== "facebook";

	return (
		<figure className="not-prose my-8 max-w-xl">
			<div className="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-zinc-900">
				<p className="text-sm font-semibold text-famedic-dark dark:text-white">
					Publicación en {block.provider_label}
				</p>
				{block.caption && (
					<p className="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
						{block.caption}
					</p>
				)}
				{active && block.embed_url ? (
					<iframe
						src={block.embed_url}
						title={`Publicación de ${block.provider_label}`}
						className={`mt-3 w-full rounded-xl border-0 ${tall ? "h-[640px]" : "h-[520px]"}`}
						loading="lazy"
						allow="encrypted-media; picture-in-picture; web-share"
						referrerPolicy="strict-origin-when-cross-origin"
					/>
				) : null}
				<div className="mt-3 flex flex-wrap gap-2">
					{block.embed_url && !active && (
						<button
							type="button"
							onClick={() => setActive(true)}
							className="rounded-full bg-famedic-dark px-4 py-2 text-sm font-semibold text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light"
						>
							Mostrar publicación
						</button>
					)}
					<a
						href={block.url}
						target="_blank"
						rel="noopener noreferrer"
						className="inline-flex items-center gap-1 rounded-full border border-zinc-300 px-4 py-2 text-sm font-medium text-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:border-white/20 dark:text-zinc-200"
					>
						Ver en {block.provider_label}
						<ArrowTopRightOnSquareIcon className="size-3.5" aria-hidden="true" />
					</a>
				</div>
			</div>
		</figure>
	);
}

/** CTA: sólo navega al destino interno; la compra sigue su flujo normal. */
function CtaBlock({ block }) {
	// "Título: texto" se muestra como título en negritas y texto de apoyo.
	const text = block.text || "";
	const split = text.indexOf(": ");
	const title = split > 0 && split < 60 ? text.slice(0, split) : null;
	const body = title ? text.slice(split + 2) : text;

	return (
		<aside className="not-prose my-8 flex flex-col gap-4 rounded-2xl border border-blue-100 bg-gradient-to-r from-[#EAF5FC] to-[#F2F7FB] p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
			<div className="flex items-center gap-4">
				<span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white text-[#2A9BD8] shadow-sm">
					<HealthIcon name={title ? "heart-pulse" : "calendar"} className="size-6" />
				</span>
				<div>
					{title && <p className="font-poppins text-lg font-bold text-[#1F1B4D]">{title}</p>}
					{body && <p className="text-sm text-slate-600 sm:max-w-md">{body}</p>}
				</div>
			</div>
			<a
				href={block.href}
				className="inline-flex w-fit shrink-0 items-center justify-center gap-2 rounded-full bg-[#C4EC12] px-5 py-2.5 text-sm font-semibold text-[#1F1B4D] shadow-sm transition hover:bg-[#D3F73C] focus:outline-none focus-visible:ring-4 focus-visible:ring-blue-200"
				data-blog-cta={block.target_type}
				data-blog-cta-position="block_cta"
				data-blog-cta-label={block.label}
			>
				{block.label}
				<HealthIcon name="arrow-right" className="size-4" strokeWidth={2} />
			</a>
		</aside>
	);
}

/** Lista de pasos con icono, texto e imagen (p. ej. "5 hábitos..."). */
function StepsBlock({ block }) {
	return (
		<section className="not-prose my-8 space-y-3">
			{block.title && <h3 className="font-poppins text-xl font-bold text-[#1F1B4D]">{block.title}</h3>}
			<ol className="space-y-3">
				{block.items.map((item, index) => (
					<li key={index} className="flex items-stretch gap-4 overflow-hidden rounded-2xl border border-slate-100 bg-gradient-to-r from-[#F2F7FB] to-white p-3 shadow-sm sm:p-4">
						<span className="flex size-14 shrink-0 items-center justify-center self-center rounded-2xl bg-white text-[#2A9BD8] shadow-sm sm:size-16">
							<HealthIcon name={item.icon} className="size-8" strokeWidth={1.5} />
						</span>
						<div className="min-w-0 flex-1 self-center">
							<p className="font-poppins text-base font-bold text-[#1F1B4D]">
								{block.numbered ? index + 1 + ". " : ""}
								{item.title}
							</p>
							{item.text && <p className="mt-1 text-sm leading-relaxed text-slate-600">{item.text}</p>}
						</div>
						{item.image && (
							<img src={item.image.url} alt={item.image.alt || ""} loading="lazy" className="hidden h-24 w-36 shrink-0 rounded-xl object-cover sm:block md:w-44" />
						)}
					</li>
				))}
			</ol>
		</section>
	);
}

/** Recuadro destacado con iconos (p. ej. "¿Por qué son importantes?"). */
function HighlightsBlock({ block }) {
	return (
		<section className="not-prose my-8 space-y-3">
			{block.title && <h2 className="font-poppins text-2xl font-bold text-[#1F1B4D]">{block.title}</h2>}
			<div className="grid divide-y divide-blue-100 rounded-2xl border border-blue-100 bg-[#F2F7FB] sm:grid-cols-3 sm:divide-x sm:divide-y-0">
				{block.items.map((item, index) => (
					<div key={index} className="flex items-center gap-3 p-4">
						<HealthIcon name={item.icon} className="size-9 shrink-0 text-[#2A9BD8]" strokeWidth={1.5} />
						<p className="text-sm text-slate-700">{item.text}</p>
					</div>
				))}
			</div>
		</section>
	);
}
