import { Link } from "@inertiajs/react";
import FamedicLayout from "@/Layouts/FamedicLayout";
import ArticleCard from "@/Components/Blog/ArticleCard";
import BlockRenderer from "@/Components/Blog/BlockRenderer";
import ShareButtons from "@/Components/Blog/ShareButtons";
import { ArrowLeftIcon, EyeIcon } from "@heroicons/react/20/solid";

export default function BlogShow({ article, related = [], preview, meta_title }) {
	return (
		<FamedicLayout title={meta_title}>
			<div className="mx-auto w-full max-w-3xl">
				{preview && (
					<div
						role="status"
						className="mb-6 flex flex-col gap-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between"
					>
						<span className="inline-flex items-center gap-2 font-semibold">
							<EyeIcon className="size-4" aria-hidden="true" />
							Vista previa · {preview.status_label}. Esta página no es
							pública ni se indexa.
						</span>
						<a href={preview.edit_url} className="font-semibold underline">
							Volver al editor
						</a>
					</div>
				)}

				<Link
					href={route("blog.index")}
					className="mb-6 inline-flex items-center gap-1 text-sm font-medium text-famedic-light hover:underline"
				>
					<ArrowLeftIcon className="size-4" aria-hidden="true" />
					Blog
				</Link>

				<article className="space-y-8">
					<header className="space-y-4">
						{article.category &&
							(article.category.url ? (
								<Link
									href={article.category.url}
									className="text-sm font-semibold uppercase tracking-wide text-famedic-light hover:underline"
								>
									{article.category.name}
								</Link>
							) : (
								<p className="text-sm font-semibold uppercase tracking-wide text-famedic-light">
									{article.category.name}
								</p>
							))}
						<h1 className="font-poppins text-3xl font-semibold leading-tight text-famedic-dark sm:text-4xl dark:text-white">
							{article.title}
						</h1>
						{article.excerpt && (
							<p className="text-lg text-zinc-600 dark:text-zinc-300">
								{article.excerpt}
							</p>
						)}
						<Byline article={article} />
					</header>

					{article.cover && (
						<img
							src={article.cover.url}
							alt={article.cover.alt || ""}
							width={article.cover.width || undefined}
							height={article.cover.height || undefined}
							className="h-auto w-full rounded-2xl bg-zinc-100 object-cover"
							fetchpriority="high"
						/>
					)}

					<BlockRenderer blocks={article.blocks} />

					<div className="border-t border-zinc-200 pt-6 dark:border-white/10">
						<ShareButtons share={article.share} />
					</div>

					{article.author && <AuthorBox author={article.author} />}
				</article>

				{related.length > 0 && (
					<section
						className="mt-14 space-y-5"
						aria-labelledby="related-heading"
					>
						<h2
							id="related-heading"
							className="font-poppins text-2xl font-semibold text-famedic-dark dark:text-white"
						>
							Artículos relacionados
						</h2>
						<div className="grid gap-6 sm:grid-cols-2">
							{related.map((item) => (
								<ArticleCard key={item.id} article={item} headingLevel={3} />
							))}
						</div>
					</section>
				)}
			</div>
		</FamedicLayout>
	);
}

function Byline({ article }) {
	return (
		<p className="flex flex-wrap items-center gap-x-2 text-sm text-zinc-500 dark:text-zinc-400">
			{article.author && (
				<span>
					Por{" "}
					{article.author.url ? (
						<Link
							href={article.author.url}
							rel="author"
							className="font-semibold text-famedic-dark hover:underline dark:text-white"
						>
							{article.author.name}
						</Link>
					) : (
						<span className="font-semibold text-famedic-dark dark:text-white">
							{article.author.name}
						</span>
					)}
				</span>
			)}
			{article.published_at && (
				<>
					<span aria-hidden="true">·</span>
					<time dateTime={article.published_at}>
						{article.published_label}
					</time>
				</>
			)}
			{article.reading_minutes ? (
				<>
					<span aria-hidden="true">·</span>
					<span>{article.reading_minutes} min de lectura</span>
				</>
			) : null}
		</p>
	);
}

function AuthorBox({ author }) {
	const name = author.url ? (
		<Link href={author.url} className="hover:underline">
			{author.name}
		</Link>
	) : (
		author.name
	);

	return (
		<aside className="flex gap-4 rounded-2xl bg-zinc-50 p-5 dark:bg-white/5">
			{author.photo ? (
				<img
					src={author.photo.url}
					alt={author.photo.alt}
					width={64}
					height={64}
					className="size-16 shrink-0 rounded-full object-cover"
				/>
			) : (
				<div
					className="flex size-16 shrink-0 items-center justify-center rounded-full bg-famedic-light/15 font-poppins text-xl font-semibold text-famedic-dark"
					aria-hidden="true"
				>
					{author.name?.charAt(0)}
				</div>
			)}
			<div className="space-y-1">
				<p className="font-poppins font-semibold text-famedic-dark dark:text-white">
					{name}
				</p>
				{author.headline && (
					<p className="text-sm text-zinc-600 dark:text-zinc-300">
						{author.headline}
					</p>
				)}
				{author.bio && (
					<p className="text-sm text-zinc-600 dark:text-zinc-300">{author.bio}</p>
				)}
			</div>
		</aside>
	);
}
