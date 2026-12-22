import { Link } from "@inertiajs/react";
import { PhotoIcon } from "@heroicons/react/24/outline";

export default function ArticleCard({ article, headingLevel = 2 }) {
	const Heading = `h${headingLevel}`;

	return (
		<article className="group relative flex h-full flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm transition hover:shadow-md dark:border-white/10 dark:bg-zinc-900">
			{article.cover ? (
				<img
					src={article.cover.url}
					alt={article.cover.alt || ""}
					width={article.cover.width || 800}
					height={article.cover.height || 450}
					loading="lazy"
					decoding="async"
					className="aspect-video w-full bg-zinc-100 object-cover"
				/>
			) : (
				<div
					className="flex aspect-video w-full items-center justify-center bg-gradient-to-br from-famedic-light/20 to-famedic-lime/30"
					aria-hidden="true"
				>
					<PhotoIcon className="size-10 text-famedic-dark/40" />
				</div>
			)}
			<div className="flex flex-1 flex-col gap-2 p-5">
				{article.category && (
					<p className="text-xs font-semibold uppercase tracking-wide text-famedic-light">
						{article.category.name}
					</p>
				)}
				<Heading className="font-poppins text-lg font-semibold leading-snug text-famedic-dark dark:text-white">
					<Link
						href={article.url}
						className="rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light"
					>
						<span className="absolute inset-0" aria-hidden="true" />
						{article.title}
					</Link>
				</Heading>
				{article.excerpt && (
					<p className="line-clamp-3 text-sm text-zinc-600 dark:text-zinc-300">
						{article.excerpt}
					</p>
				)}
				<p className="mt-auto pt-2 text-xs text-zinc-500 dark:text-zinc-400">
					{article.published_at && (
						<time dateTime={article.published_at}>
							{article.published_label}
						</time>
					)}
					{article.reading_minutes ? (
						<span> · {article.reading_minutes} min de lectura</span>
					) : null}
				</p>
			</div>
		</article>
	);
}
