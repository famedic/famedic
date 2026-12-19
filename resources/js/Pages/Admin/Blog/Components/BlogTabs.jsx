import { Link, usePage } from "@inertiajs/react";
import clsx from "clsx";

export default function BlogTabs({ current, capabilities = {} }) {
	const { blogPendingCommentsCount = 0 } = usePage().props;

	const tabs = [
		{ key: "articles", label: "Artículos", href: route("admin.blog.articles.index") },
		{ key: "categories", label: "Temas / Categorías", href: route("admin.blog.categories.index") },
		capabilities.manageAll ? { key: "home", label: "Home / Banners", href: route("admin.blog.home.edit") } : null,
		capabilities.manageAll
			? {
					key: "comments",
					label: "Comentarios",
					href: route("admin.blog.comments.index"),
					badge: blogPendingCommentsCount > 0 ? blogPendingCommentsCount : null,
				}
			: null,
		capabilities.manageAll ? { key: "subscribers", label: "Suscriptores", href: route("admin.blog.subscribers.index") } : null,
		capabilities.manageAll ? { key: "newsletter-emails", label: "Correos / Temporadas", href: route("admin.blog.newsletter-emails.index") } : null,
		capabilities.manageAll ? { key: "analytics", label: "Analítica", href: route("admin.blog.analytics.index") } : null,
		capabilities.manageAll ? { key: "search-analytics", label: "Analítica de búsquedas", href: route("admin.blog.search-analytics.index") } : null,
		capabilities.manageAll
			? { key: "authors", label: "Escritores", href: route("admin.blog.authors.index") }
			: { key: "profile", label: "Mi perfil público", href: route("admin.blog.profile") },
	].filter(Boolean);

	return (
		<nav aria-label="Secciones de Educación en Salud" className="overflow-x-auto border-b border-zinc-200 dark:border-white/10">
			<ul className="-mb-px flex gap-6 whitespace-nowrap">
				{tabs.map((tab) => (
					<li key={tab.key}>
						<Link
							href={tab.href}
							aria-current={current === tab.key ? "page" : undefined}
							className={clsx(
								"inline-flex items-center gap-1.5 border-b-2 px-1 pb-3 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light",
								current === tab.key
									? "border-famedic-dark text-famedic-dark dark:border-white dark:text-white"
									: "border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-700",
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
		</nav>
	);
}
