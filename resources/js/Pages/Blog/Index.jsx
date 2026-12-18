import { Link } from "@inertiajs/react";
import FamedicLayout from "@/Layouts/FamedicLayout";
import Pagination from "@/Components/Pagination";
import HealthIcon from "@/Components/HealthEducation/HealthIcon";
import {
	HealthArticleCard,
	Leaf,
	NavyCtaCard,
	NewsletterBlock,
	QuickSearchModal,
	SearchBar,
	SectionHeader,
	TopicGrid,
	Breadcrumbs,
} from "@/Components/HealthEducation/Parts";

/**
 * Educación en Salud: home editable (mode=index), listado de artículos con
 * búsqueda/tema (articles), tema (category), todos los temas (topics) y autor.
 */
export default function HealthEducationIndex(props) {
	const { mode, meta_title, topics = [], home } = props;

	return (
		<FamedicLayout title={meta_title}>
			<div className="mx-auto w-full max-w-7xl space-y-12 pb-12 sm:space-y-14">
				{mode === "index" ? <Home {...props} /> : <Listing {...props} />}
			</div>
			<QuickSearchModal topics={topics} placeholder={home?.search_placeholder} />
		</FamedicLayout>
	);
}

function Hero({ home, topics = [], search = "" }) {
	return (
		<section className="relative -mx-4 overflow-hidden rounded-none bg-gradient-to-br from-[#F4F8FF] via-[#EEF4FF] to-[#E6F0FF] px-4 sm:-mx-6 sm:rounded-3xl sm:px-10 lg:mx-0">
			<div className="grid items-center gap-8 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
				<div className="relative z-10 space-y-5 py-10 sm:py-14">
					<span className="inline-flex items-center gap-2 rounded-full bg-blue-100/80 px-4 py-1.5 text-sm font-semibold text-[#1D6FE0]">
						<HealthIcon name="graduation-cap" className="size-5" />
						{home.hero_badge}
					</span>
					<h1 className="font-poppins text-4xl font-extrabold leading-[1.08] tracking-tight text-[#0B1F4B] sm:text-5xl lg:text-[3.4rem]">
						{home.hero_title} <span className="text-[#1D6FE0]">{home.hero_highlight}</span>
					</h1>
					<p className="max-w-lg text-base text-slate-600 sm:text-lg">{home.hero_subtitle}</p>
					<SearchBar
						placeholder={home.search_placeholder}
						defaultValue={search}
						action={route("blog.articles")}
						topics={topics}
					/>
				</div>
				<div className="relative hidden h-full min-h-[22rem] lg:block">
					<Leaf className="left-[6%] top-[22%] h-40 w-36 -rotate-12" />
					<Leaf className="right-[2%] top-[38%] h-36 w-28 rotate-12 from-sky-300 to-sky-400 opacity-80" />
					{home.hero_image ? (
						<img
							src={home.hero_image.url}
							alt={home.hero_image.alt || ""}
							className="absolute bottom-0 left-1/2 h-[95%] w-auto max-w-none -translate-x-1/2 rounded-t-[2rem] object-cover [mask-image:linear-gradient(to_bottom,black_85%,transparent)]"
							fetchpriority="high"
						/>
					) : (
						<div className="absolute inset-8 flex items-center justify-center rounded-3xl bg-white/60" aria-hidden="true">
							<HealthIcon name="stethoscope" className="size-24 text-blue-200" />
						</div>
					)}
				</div>
			</div>
		</section>
	);
}

function Home({ home, topics, recommended, articles }) {
	const latest = (articles?.data || []).filter((a) => !recommended.some((r) => r.id === a.id)).slice(0, 3);

	return (
		<>
			<Hero home={home} topics={topics} />

			<section id="temas" aria-labelledby="topics-title" className="space-y-5">
				<SectionHeader id="topics-title" title={home.topics_title} linkHref={route("blog.topics")} linkLabel="Ver todos los temas" />
				<TopicGrid topics={topics} />
			</section>

			<section aria-labelledby="recommended-title" className="space-y-5">
				<SectionHeader id="recommended-title" title={home.articles_title} linkHref={route("blog.articles")} linkLabel="Ver todos los artículos" />
				{recommended.length === 0 ? (
					<EmptyState topics={topics} />
				) : (
					<div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
						{recommended.map((article) => (
							<HealthArticleCard key={article.id} article={article} />
						))}
						<NavyCtaCard title={home.cta_title} text={home.cta_text} button={home.cta_button} href={route("blog.topics")} illustration="heart-pulse" className="min-h-[18rem]" />
					</div>
				)}
			</section>

			{latest.length > 0 && (
				<section aria-labelledby="latest-title" className="space-y-5">
					<SectionHeader id="latest-title" title="Artículos más recientes" linkHref={route("blog.articles")} linkLabel="Ver todos los artículos" />
					<div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
						{latest.map((article) => (
							<HealthArticleCard key={article.id} article={article} />
						))}
					</div>
				</section>
			)}

			<NewsletterBlock home={home} source="health_education_home" />
		</>
	);
}

function Listing({ mode, home, topics, articles, category, author, search, searchMeta = {} }) {
	const items = articles?.data || [];
	const synonymTerms = searchMeta?.synonym_terms || [];
	const popularQueries = searchMeta?.popular_queries || [];
	const activeTopic = mode === "category" ? category?.slug : searchMeta?.active_topic || "";

	const title =
		mode === "category" && category
			? category.name
			: mode === "author" && author
				? author.name
				: mode === "topics"
					? "Todos los temas"
					: search
						? "Resultados para “" + search + "”"
						: "Todos los artículos";
	const subtitle =
		mode === "category" && category
			? category.description || "Artículos y guías de " + category.name + "."
			: mode === "author" && author
				? author.bio || author.headline
				: mode === "topics"
					? "Elige un tema para ver artículos, guías y consejos de especialistas."
					: home.hero_subtitle;
	const crumbs =
		mode === "category" && category
			? [{ label: category.name }]
			: [{ label: mode === "topics" ? "Temas" : mode === "author" ? "Autor" : "Artículos" }];

	return (
		<>
			<section className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#F4F8FF] to-[#E6F0FF] px-5 py-8 sm:px-10 sm:py-10">
				<Leaf className="-right-6 -top-6 h-32 w-28 rotate-12 opacity-80" />
				<div className="relative z-10 space-y-4">
					<Breadcrumbs items={[{ label: "Educación en Salud", href: route("blog.index") }, ...crumbs]} />
					<h1 className="font-poppins text-3xl font-extrabold text-[#0B1F4B] sm:text-4xl">{title}</h1>
					{subtitle && <p className="max-w-2xl text-slate-600">{subtitle}</p>}
					{mode !== "topics" && mode !== "author" && (
						<SearchBar
							placeholder={home.search_placeholder}
							defaultValue={search}
							action={mode === "category" && category ? category.url : route("blog.articles")}
							topics={topics}
							initialTopic={activeTopic}
						/>
					)}
					{search && synonymTerms.length > 0 && (
						<p className="inline-flex flex-wrap items-center gap-1.5 rounded-full bg-white/85 px-3.5 py-1.5 text-xs text-[#0B1F4B] shadow-xs ring-1 ring-blue-100">
							<HealthIcon name="sparkles" className="size-3.5 text-[#1D6FE0]" />
							<span>
								También incluimos resultados de:{" "}
								<strong className="font-semibold">{synonymTerms.slice(0, 5).join(", ")}</strong>
							</span>
						</p>
					)}
				</div>
			</section>

			<section aria-labelledby="topics-title" className="space-y-4">
				<SectionHeader id="topics-title" title={home.topics_title} linkHref={mode === "topics" ? null : route("blog.topics")} linkLabel="Ver todos los temas" />
				<TopicGrid topics={topics} currentSlug={mode === "category" ? category?.slug : activeTopic || null} />
			</section>

			{mode === "topics" ? (
				<section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
					{topics.map((topic) => (
						<Link key={topic.id} href={topic.url} className="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm transition hover:shadow-md">
							<p className="font-poppins text-lg font-semibold text-[#0B1F4B]">{topic.name}</p>
							{topic.description && <p className="mt-1 text-sm text-slate-600">{topic.description}</p>}
							<p className="mt-3 text-xs font-semibold text-[#1D6FE0]">
								{topic.articles_count} {topic.articles_count === 1 ? "artículo" : "artículos"}
							</p>
						</Link>
					))}
				</section>
			) : (
				<section aria-label="Artículos" className="space-y-6">
					{items.length === 0 ? (
						<EmptyState search={search} popularQueries={popularQueries} topics={topics} />
					) : (
						<div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
							{items.map((article) => (
								<HealthArticleCard key={article.id} article={article} headingLevel={2} />
							))}
						</div>
					)}
					{articles?.last_page > 1 && <Pagination paginatedModels={articles} />}
				</section>
			)}

			<NewsletterBlock home={home} source="health_education_home" />
		</>
	);
}

function EmptyState({ search, popularQueries = [], topics = [] }) {
	return (
		<div className="flex flex-col items-center gap-4 rounded-2xl border border-dashed border-blue-200 bg-blue-50/40 p-8 text-center sm:p-12">
			<HealthIcon name="search" className="size-10 text-blue-300" />
			<div className="space-y-1">
				<p className="font-poppins text-lg font-semibold text-[#0B1F4B]">
					{search ? "No encontramos artículos para “" + search + "”." : "Aún no hay artículos publicados."}
				</p>
				<p className="text-sm text-slate-500">
					{search ? "Prueba con otro término popular o explora por temas de salud." : "Vuelve pronto: estamos preparando contenido para ti."}
				</p>
			</div>

			{search && popularQueries.length > 0 && (
				<div className="space-y-2">
					<p className="text-xs font-semibold uppercase tracking-wider text-slate-400">Prueba buscando</p>
					<div className="flex flex-wrap justify-center gap-2">
						{popularQueries.map((term) => (
							<Link
								key={term}
								href={route("blog.articles", { q: term })}
								className="rounded-full border border-blue-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-[#0B1F4B] shadow-xs transition hover:border-[#1D6FE0] hover:bg-blue-50 hover:text-[#1D6FE0]"
							>
								{term}
							</Link>
						))}
					</div>
				</div>
			)}

			{search && topics.length > 0 && (
				<div className="flex flex-wrap justify-center gap-1.5 pt-1">
					{topics.slice(0, 5).map((topic) => (
						<Link
							key={topic.slug}
							href={topic.url}
							className="rounded-full bg-blue-100/70 px-3 py-1 text-xs font-medium text-[#1D6FE0] hover:bg-blue-100"
						>
							{topic.name}
						</Link>
					))}
				</div>
			)}

			{search && (
				<Link
					href={route("blog.articles")}
					className="mt-1 inline-flex items-center gap-2 rounded-full bg-[#1D6FE0] px-5 py-2.5 text-sm font-semibold text-white shadow hover:bg-[#165cc0]"
				>
					Ver todos los artículos
					<HealthIcon name="arrow-right" className="size-4" />
				</Link>
			)}
		</div>
	);
}
