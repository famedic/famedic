import { Link } from "@inertiajs/react";
import clsx from "clsx";

export default function CategoryNav({ categories = [], currentSlug = null }) {
	if (!categories.length) return null;

	const pill = (active) =>
		clsx(
			"inline-flex items-center rounded-full border px-4 py-1.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light",
			active
				? "border-famedic-dark bg-famedic-dark text-white dark:border-white dark:bg-white dark:text-famedic-dark"
				: "border-zinc-300 bg-white text-zinc-700 hover:border-famedic-dark hover:text-famedic-dark dark:border-white/20 dark:bg-transparent dark:text-zinc-200",
		);

	return (
		<nav aria-label="Categorías del blog">
			<ul className="flex flex-wrap gap-2">
				<li>
					<Link
						href={route("blog.index")}
						className={pill(!currentSlug)}
						aria-current={!currentSlug ? "page" : undefined}
					>
						Todos
					</Link>
				</li>
				{categories.map((category) => (
					<li key={category.id}>
						<Link
							href={category.url}
							className={pill(category.slug === currentSlug)}
							aria-current={
								category.slug === currentSlug ? "page" : undefined
							}
						>
							{category.name}
						</Link>
					</li>
				))}
			</ul>
		</nav>
	);
}
