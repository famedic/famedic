import clsx from "clsx";
import HealthIcon, { topicColor } from "@/Components/HealthEducation/HealthIcon";
import { Leaf } from "@/Components/HealthEducation/Parts";

/**
 * Vistas previas del home de Educación en Salud para el admin.
 * Reproducen el diseño público (resources/js/Pages/Blog/Index.jsx y
 * Components/HealthEducation/Parts.jsx) pero sin navegación ni formularios
 * activos, y con layout según el dispositivo elegido (Escritorio / Móvil)
 * en lugar de los breakpoints de la ventana.
 */

const stop = (e) => e.preventDefault();

function PreviewSearchBar({ placeholder, mobile }) {
	return (
		<div className="relative w-full max-w-xl">
			<div className="flex w-full items-center gap-1.5 rounded-full border border-blue-100 bg-white p-1.5 shadow-[0_8px_30px_rgba(15,60,130,0.10)]">
				<HealthIcon name="search" className="ml-3 size-5 shrink-0 text-[#1D6FE0]" strokeWidth={2} />
				<span className="min-w-0 flex-1 truncate px-1 py-2 text-sm text-slate-400">{placeholder}</span>
				{!mobile && (
					<span className="inline-flex shrink-0 items-center gap-0.5 rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-500">
						Ctrl K
					</span>
				)}
				<span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#1D6FE0] px-3.5 py-2 text-xs font-semibold text-white shadow-xs sm:px-4 sm:text-sm">
					<span className={mobile ? "sr-only" : ""}>Buscar</span>
					<HealthIcon name="arrow-right" className="size-3.5" strokeWidth={2} />
				</span>
			</div>
		</div>
	);
}

export function HeroPreview({ home, imageUrl, device = "desktop" }) {
	const mobile = device === "mobile";
	const tablet = device === "tablet";

	return (
		<section
			className={clsx(
				"relative overflow-hidden bg-gradient-to-br from-[#F4F8FF] via-[#EEF4FF] to-[#E6F0FF]",
				mobile ? "px-4" : "rounded-3xl px-10",
			)}
		>
			<div className={clsx("grid items-center gap-8", !mobile && !tablet && "grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]")}>
				<div className={clsx("relative z-10 space-y-5", mobile ? "py-10" : "py-14")}>
					<span className="inline-flex items-center gap-2 rounded-full bg-blue-100/80 px-4 py-1.5 text-sm font-semibold text-[#1D6FE0]">
						<HealthIcon name="graduation-cap" className="size-5" />
						{home.hero_badge}
					</span>
					<p
						className={clsx(
							"font-poppins font-extrabold leading-[1.08] tracking-tight text-[#0B1F4B]",
							mobile ? "text-4xl" : tablet ? "text-5xl" : "text-[3.4rem]",
						)}
					>
						{home.hero_title} <span className="text-[#1D6FE0]">{home.hero_highlight}</span>
					</p>
					<p className={clsx("max-w-lg text-slate-600", mobile ? "text-base" : "text-lg")}>{home.hero_subtitle}</p>
					<PreviewSearchBar placeholder={home.search_placeholder} mobile={mobile} />
				</div>
				{!mobile && !tablet && (
					<div className="relative h-full min-h-[22rem]">
						<Leaf className="left-[6%] top-[22%] h-40 w-36 -rotate-12" />
						<Leaf className="right-[2%] top-[38%] h-36 w-28 rotate-12 from-sky-300 to-sky-400 opacity-80" />
						{imageUrl ? (
							<img
								src={imageUrl}
								alt={home.hero_image_alt || ""}
								className="absolute bottom-0 left-1/2 h-[95%] w-auto max-w-none -translate-x-1/2 rounded-t-[2rem] object-cover [mask-image:linear-gradient(to_bottom,black_85%,transparent)]"
							/>
						) : (
							<div className="absolute inset-8 flex items-center justify-center rounded-3xl bg-white/60" aria-hidden="true">
								<HealthIcon name="stethoscope" className="size-24 text-blue-200" />
							</div>
						)}
					</div>
				)}
			</div>
		</section>
	);
}

function PreviewSectionHeader({ title, linkLabel, mobile }) {
	return (
		<div className="flex flex-wrap items-end justify-between gap-3">
			<p className={clsx("font-poppins font-bold text-[#0B1F4B]", mobile ? "text-2xl" : "text-[1.7rem]")}>{title}</p>
			<span className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#1D6FE0]">
				{linkLabel}
				<HealthIcon name="arrow-right" className="size-4" strokeWidth={2} />
			</span>
		</div>
	);
}

function PreviewTopicCard({ topic }) {
	const color = topicColor(topic.color);
	return (
		<div className="flex flex-col items-center justify-center gap-2 rounded-2xl border border-blue-100/70 bg-[#F3F7FE] p-4 sm:p-5 text-center">
			<HealthIcon name={topic.icon} className={clsx("size-9", color.icon)} strokeWidth={1.6} />
			<span className="text-sm font-medium leading-tight text-[#0B1F4B]">{topic.name}</span>
		</div>
	);
}

const SAMPLE_TOPICS = [
	{ id: "s1", name: "Prevención", icon: "shield-check", color: "blue" },
	{ id: "s2", name: "Nutrición", icon: "apple", color: "green" },
	{ id: "s3", name: "Bienestar", icon: "lotus", color: "rose" },
	{ id: "s4", name: "Salud mental", icon: "brain", color: "purple" },
];

export function TopicsPreview({ home, topics = [], device = "desktop" }) {
	const mobile = device === "mobile";
	const list = (topics.length ? topics : SAMPLE_TOPICS).slice(0, mobile ? 4 : device === "tablet" ? 4 : 7);

	return (
		<section className="space-y-5">
			<PreviewSectionHeader title={home.topics_title} linkLabel="Ver todos los temas" mobile={mobile} />
			<div className={clsx("grid gap-3", mobile ? "grid-cols-2" : device === "tablet" ? "grid-cols-4" : "grid-cols-7")}>
				{list.map((topic) => (
					<PreviewTopicCard key={topic.id} topic={topic} />
				))}
			</div>
		</section>
	);
}

function PreviewArticleCard({ article }) {
	const category = article.category;
	return (
		<article className="flex h-full flex-col overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-[0_8px_30px_rgba(15,60,130,0.08)]">
			{article.cover ? (
				<img src={article.cover.url} alt="" className="aspect-[16/9] w-full bg-slate-100 object-cover" loading="lazy" />
			) : (
				<div className="flex aspect-[16/9] w-full items-center justify-center bg-gradient-to-br from-blue-50 to-sky-100" aria-hidden="true">
					<HealthIcon name="heart-pulse" className="size-10 text-blue-300" />
				</div>
			)}
			<div className="flex flex-1 flex-col gap-3 p-5">
				<div>
					{category && (
						<span className={clsx("inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold", topicColor(category.color).pill)}>
							{category.name}
						</span>
					)}
				</div>
				<p className="font-poppins text-lg font-semibold leading-snug text-[#0B1F4B]">{article.title}</p>
				<p className="mt-auto flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-slate-500">
					{article.published_short && (
						<span className="inline-flex items-center gap-1.5">
							<HealthIcon name="calendar" className="size-4" />
							{article.published_short}
						</span>
					)}
					{article.reading_minutes ? (
						<span className="inline-flex items-center gap-1.5">
							<HealthIcon name="clock" className="size-4" />
							{article.reading_minutes} min de lectura
						</span>
					) : null}
				</p>
			</div>
		</article>
	);
}

export function NavyCardPreview({ title, text, button, illustration = "heart-pulse", className = "" }) {
	return (
		<div className={clsx("relative flex flex-col justify-between gap-5 overflow-hidden rounded-2xl bg-gradient-to-br from-[#0B3B8C] to-[#0A2A66] p-6 text-white shadow-lg", className)}>
			<div className="relative z-10 space-y-2">
				<p className="font-poppins text-xl font-bold leading-snug sm:text-2xl">{title}</p>
				{text && <p className="max-w-[16rem] text-sm text-blue-100">{text}</p>}
			</div>
			<span className="relative z-10 inline-flex w-fit items-center gap-2 rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-[#0B1F4B] shadow">
				{button}
				<HealthIcon name="arrow-right" className="size-4" strokeWidth={2} />
			</span>
			<div className="pointer-events-none absolute -bottom-10 -right-10 size-40 rounded-full bg-sky-400/30 blur-sm" aria-hidden="true" />
			<div className="pointer-events-none absolute bottom-4 right-4 flex size-24 rotate-6 items-center justify-center rounded-2xl bg-white/95 shadow-xl" aria-hidden="true">
				<HealthIcon name={illustration} className="size-12 text-[#1D6FE0]" strokeWidth={1.5} />
			</div>
		</div>
	);
}

export function RecommendedPreview({ home, articles = [], device = "desktop" }) {
	const mobile = device === "mobile";
	const cols = mobile ? "grid-cols-1" : device === "tablet" ? "grid-cols-2" : "grid-cols-4";

	return (
		<section className="space-y-5">
			<PreviewSectionHeader title={home.articles_title} linkLabel="Ver todos los artículos" mobile={mobile} />
			{articles.length === 0 ? (
				<div className="grid gap-6">
					<div className="flex flex-col items-center gap-3 rounded-2xl border border-dashed border-blue-200 bg-blue-50/40 p-8 text-center">
						<HealthIcon name="search" className="size-10 text-blue-300" />
						<p className="font-poppins text-lg font-semibold text-[#0B1F4B]">Aún no hay artículos publicados.</p>
					</div>
				</div>
			) : (
				<div className={clsx("grid gap-6", cols)}>
					{articles.map((article) => (
						<PreviewArticleCard key={article.id} article={article} />
					))}
					<NavyCardPreview title={home.cta_title} text={home.cta_text} button={home.cta_button} illustration="heart-pulse" className="min-h-[18rem]" />
				</div>
			)}
		</section>
	);
}

export function NewsletterPreview({ home, device = "desktop" }) {
	const wide = device === "desktop";
	return (
		<section
			className={clsx(
				"rounded-2xl border border-blue-100 bg-gradient-to-r from-[#EEF4FF] to-[#F5F9FF] p-6 sm:p-8",
				wide ? "flex flex-row items-center justify-between gap-6" : "space-y-4",
			)}
		>
			<div className="flex items-start gap-4">
				<span className="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-white text-[#1D6FE0] shadow-sm">
					<HealthIcon name="mail" className="size-7" />
				</span>
				<div className="space-y-1">
					<p className="font-poppins text-xl font-bold text-[#0B1F4B] sm:text-2xl">{home.newsletter_title}</p>
					<p className="text-sm text-slate-600">{home.newsletter_text}</p>
				</div>
			</div>
			<div className={clsx("w-full", wide ? "max-w-md" : "")}>
				<div className={clsx("flex gap-2 bg-white p-1.5 shadow-sm ring-1 ring-blue-100", mobile_col(device))}>
					<span className="min-w-0 flex-1 truncate px-4 py-2.5 text-sm text-slate-400">{home.newsletter_placeholder}</span>
					<span className="rounded-full bg-[#1D6FE0] px-6 py-2.5 text-center text-sm font-semibold text-white shadow">{home.newsletter_button}</span>
				</div>
			</div>
		</section>
	);
}

function mobile_col(device) {
	return device === "mobile" ? "flex-col rounded-2xl" : "flex-row rounded-full";
}

export function BottomCtaPreview({ home, device = "desktop" }) {
	const mobile = device === "mobile";
	return (
		<div className={clsx("flex gap-4 rounded-2xl border border-blue-100 bg-gradient-to-r from-[#EEF4FF] to-[#F5F9FF] p-5 sm:p-6", mobile ? "flex-col" : "flex-row items-center justify-between")}>
			<div className="flex items-center gap-4">
				<span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white text-[#1D6FE0] shadow-sm">
					<HealthIcon name="calendar" className="size-6" />
				</span>
				<div>
					<p className="font-poppins text-lg font-bold text-[#0B1F4B]">{home.article_cta_title}</p>
					{home.article_cta_text && <p className="text-sm text-slate-600">{home.article_cta_text}</p>}
				</div>
			</div>
			<span className="inline-flex w-fit shrink-0 items-center gap-2 rounded-full bg-[#1D6FE0] px-5 py-2.5 text-sm font-semibold text-white shadow">
				{home.article_cta_button}
				<HealthIcon name="arrow-right" className="size-4" strokeWidth={2} />
			</span>
		</div>
	);
}

/** Home completo en el orden real del sitio público. */
export function FullHomePreview({ home, imageUrl, topics, recommended, device = "desktop" }) {
	return (
		<div
			className={clsx("mx-auto w-full bg-white text-left", device === "mobile" ? "max-w-[390px] space-y-10 px-4 pb-10" : "max-w-7xl space-y-14 px-6 pb-12")}
			onClickCapture={stop}
			aria-label="Vista previa del home"
		>
			<HeroPreview home={home} imageUrl={imageUrl} device={device} />
			<TopicsPreview home={home} topics={topics} device={device} />
			<RecommendedPreview home={home} articles={recommended} device={device} />
			<NewsletterPreview home={home} device={device} />
		</div>
	);
}
