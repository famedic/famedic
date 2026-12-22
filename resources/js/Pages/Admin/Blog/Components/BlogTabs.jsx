import { Link, usePage } from "@inertiajs/react";
import clsx from "clsx";
import { ArrowLeftIcon } from "@heroicons/react/16/solid";

/**
 * Sub-pestañas contextuales de Educación en Salud (Opción A).
 *
 * En lugar de una barra con todas las secciones, muestra "← Resumen" y sólo
 * las sub-pestañas del grupo actual. Usa flex-wrap: nunca hay scroll horizontal.
 */
const GROUP_BY_KEY = {
	dashboard: "dashboard",
	articles: "content",
	categories: "content",
	authors: "content",
	profile: "content",
	home: "home",
	comments: "community",
	subscribers: "community",
	"newsletter-emails": "community",
	newsletter: "community",
	analytics: "analytics",
	"search-analytics": "analytics",
};

const GROUP_TITLES = {
	content: "Contenido",
	home: "Home / Banners",
	community: "Comunidad y Boletín",
	analytics: "Analítica",
};

export default function BlogTabs({ current, active, capabilities = {} }) {
	const { blogPendingCommentsCount = 0 } = usePage().props;
	const key = current ?? active ?? "articles";
	const group = GROUP_BY_KEY[key] ?? "content";

	if (group === "dashboard") {
		return null;
	}

	const manageAll = Boolean(capabilities.manageAll);

	const groupTabs = {
		content: [
			{ key: "articles", label: "Artículos", href: route("admin.blog.articles.index") },
			capabilities.manageCategories === false
				? null
				: { key: "categories", label: "Temas / Categorías", href: route("admin.blog.categories.index") },
			manageAll
				? { key: "authors", label: "Escritores", href: route("admin.blog.authors.index") }
				: { key: "profile", label: "Mi perfil público", href: route("admin.blog.profile") },
		],
		community: manageAll
			? [
					{
						key: "comments",
						label: "Comentarios",
						href: route("admin.blog.comments.index"),
						badge: blogPendingCommentsCount > 0 ? blogPendingCommentsCount : null,
					},
					{ key: "subscribers", label: "Suscriptores", href: route("admin.blog.subscribers.index") },
					{ key: "newsletter-emails", label: "Correos / Temporadas", href: route("admin.blog.newsletter-emails.index") },
				]
			: [],
		analytics: manageAll
			? [
					{ key: "analytics", label: "Rendimiento", href: route("admin.blog.analytics.index") },
					{ key: "search-analytics", label: "Analítica de búsquedas", href: route("admin.blog.search-analytics.index") },
				]
			: [],
		home: [],
	};

	const tabs = (groupTabs[group] ?? []).filter(Boolean);

	return (
		<nav
			aria-label="Secciones de Educación en Salud"
			className="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2 border-b border-zinc-200 pb-0 dark:border-white/10"
		>
			<Link
				href={route("admin.blog.dashboard")}
				className="mb-2 inline-flex shrink-0 items-center gap-1 rounded-md px-1.5 py-1 text-xs font-medium text-zinc-500 hover:bg-zinc-100 hover:text-famedic-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:text-zinc-400 dark:hover:bg-white/10 dark:hover:text-white"
			>
				<ArrowLeftIcon className="size-3.5" aria-hidden="true" />
				Resumen
			</Link>

			{tabs.length > 0 ? (
				<>
					<span className="mb-2 hidden h-4 w-px bg-zinc-200 sm:block dark:bg-white/10" aria-hidden="true" />
					<ul className="-mb-px flex min-w-0 flex-wrap gap-x-5 gap-y-1">
						{tabs.map((tab) => (
							<li key={tab.key}>
								<Link
									href={tab.href}
									aria-current={key === tab.key ? "page" : undefined}
									className={clsx(
										"inline-flex items-center gap-1.5 border-b-2 px-1 pb-3 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light",
										key === tab.key
											? "border-famedic-dark text-famedic-dark dark:border-white dark:text-white"
											: "border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-700 dark:hover:text-zinc-200",
									)}
								>
									<span>{tab.label}</span>
									{tab.badge ? (
										<span className="inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold text-amber-800 tabular-nums">
											{tab.badge}
										</span>
									) : null}
								</Link>
							</li>
						))}
					</ul>
				</>
			) : (
				<span className="mb-2 text-sm font-medium text-zinc-700 dark:text-zinc-200">{GROUP_TITLES[group]}</span>
			)}
		</nav>
	);
}
