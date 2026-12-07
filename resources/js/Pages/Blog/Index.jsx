import FamedicLayout from "@/Layouts/FamedicLayout";
import ArticleCard from "@/Components/Blog/ArticleCard";
import CategoryNav from "@/Components/Blog/CategoryNav";
import Pagination from "@/Components/Pagination";
import { NewspaperIcon } from "@heroicons/react/24/outline";

export default function BlogIndex({
	mode,
	articles,
	category,
	author,
	categories,
	meta_title,
}) {
	const items = articles?.data || [];

	return (
		<FamedicLayout title={meta_title}>
			<div className="mx-auto w-full max-w-6xl space-y-8">
				<header className="space-y-4">
					{mode === "author" && author ? (
						<AuthorHeader author={author} />
					) : (
						<>
							<p className="text-sm font-semibold uppercase tracking-wide text-famedic-light">
								{mode === "category" ? "Categoría" : "Blog Famedic"}
							</p>
							<h1 className="font-poppins text-3xl font-semibold text-famedic-dark sm:text-4xl dark:text-white">
								{mode === "category" && category
									? category.name
									: "Salud y bienestar para ti y tu familia"}
							</h1>
							<p className="max-w-3xl text-base text-zinc-600 dark:text-zinc-300">
								{mode === "category" && category
									? category.description ||
										`Artículos de ${category.name}.`
									: "Información confiable sobre prevención, estudios de laboratorio y cuidado de la salud, explicada por el equipo de Famedic."}
							</p>
						</>
					)}
				</header>

				<CategoryNav
					categories={categories}
					currentSlug={mode === "category" ? category?.slug : null}
				/>

				{items.length === 0 ? (
					<div className="flex flex-col items-center gap-3 rounded-2xl border border-dashed border-zinc-300 p-12 text-center dark:border-white/20">
						<NewspaperIcon
							className="size-10 text-zinc-400"
							aria-hidden="true"
						/>
						<p className="font-semibold text-zinc-700 dark:text-zinc-200">
							Aún no hay artículos publicados
							{mode === "category" ? " en esta categoría" : ""}.
						</p>
						<p className="text-sm text-zinc-500">
							Vuelve pronto: estamos preparando contenido para ti.
						</p>
					</div>
				) : (
					<div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
						{items.map((article) => (
							<ArticleCard key={article.id} article={article} />
						))}
					</div>
				)}

				{articles?.last_page > 1 && <Pagination paginatedModels={articles} />}
			</div>
		</FamedicLayout>
	);
}

function AuthorHeader({ author }) {
	return (
		<div className="flex flex-col gap-5 sm:flex-row sm:items-center">
			{author.photo ? (
				<img
					src={author.photo.url}
					alt={author.photo.alt}
					width={112}
					height={112}
					className="size-28 rounded-full object-cover"
				/>
			) : (
				<div
					className="flex size-28 items-center justify-center rounded-full bg-famedic-light/15 font-poppins text-3xl font-semibold text-famedic-dark"
					aria-hidden="true"
				>
					{author.name?.charAt(0)}
				</div>
			)}
			<div className="space-y-2">
				<p className="text-sm font-semibold uppercase tracking-wide text-famedic-light">
					Autor
				</p>
				<h1 className="font-poppins text-3xl font-semibold text-famedic-dark dark:text-white">
					{author.name}
				</h1>
				{author.headline && (
					<p className="font-medium text-zinc-700 dark:text-zinc-200">
						{author.headline}
					</p>
				)}
				{author.bio && (
					<p className="max-w-2xl text-zinc-600 dark:text-zinc-300">
						{author.bio}
					</p>
				)}
			</div>
		</div>
	);
}
