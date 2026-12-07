import { Link } from "@inertiajs/react";
import clsx from "clsx";

export default function BlogTabs({ current, capabilities = {} }) {
	const tabs = [
		{ key: "articles", label: "Artículos", href: route("admin.blog.articles.index") },
		{ key: "categories", label: "Categorías", href: route("admin.blog.categories.index") },
		capabilities.manageAll
			? { key: "authors", label: "Escritores", href: route("admin.blog.authors.index") }
			: { key: "profile", label: "Mi perfil público", href: route("admin.blog.profile") },
	];

	return (
		<nav aria-label="Secciones del blog" className="border-b border-zinc-200 dark:border-white/10">
			<ul className="-mb-px flex gap-6">
				{tabs.map((tab) => (
					<li key={tab.key}>
						<Link
							href={tab.href}
							aria-current={current === tab.key ? "page" : undefined}
							className={clsx(
								"inline-block border-b-2 px-1 pb-3 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light",
								current === tab.key
									? "border-famedic-dark text-famedic-dark dark:border-white dark:text-white"
									: "border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-700",
							)}
						>
							{tab.label}
						</Link>
					</li>
				))}
			</ul>
		</nav>
	);
}
