import { useState } from "react";
import { router, useForm } from "@inertiajs/react";
import {
	ArrowLeftIcon,
	ArrowTopRightOnSquareIcon,
	EyeIcon,
	TrashIcon,
} from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading, Subheading } from "@/Components/Catalyst/heading";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import { Textarea } from "@/Components/Catalyst/textarea";
import { Text } from "@/Components/Catalyst/text";
import DeleteConfirmationModal from "@/Components/DeleteConfirmationModal";
import BlockEditor, { serializeBlocks } from "../Components/BlockEditor";
import MediaField from "../Components/MediaField";
import { slugify } from "../Components/utils";

export default function Edit(props) {
	const { article } = props;

	return (
		<AdminLayout title={article ? `Editar: ${article.title || "Sin título"}` : "Nuevo artículo"}>
			<ArticleForm key={article ? `${article.id}:${article.updated_at}` : "new"} {...props} />
		</AdminLayout>
	);
}

function ArticleForm({ article, categories, authors, ownAuthor, ctaOptions, mediaConfig, capabilities }) {
	const isNew = !article;
	const isPublished = article?.status === "published";
	const [slugTouched, setSlugTouched] = useState(!isNew);
	const [confirmUnpublish, setConfirmUnpublish] = useState(false);
	const [confirmDelete, setConfirmDelete] = useState(false);
	const [openPreviewAfterSave, setOpenPreviewAfterSave] = useState(false);

	const form = useForm({
		title: article?.title ?? "",
		slug: article?.slug ?? "",
		excerpt: article?.excerpt ?? "",
		cover_media_id: article?.cover_media_id ?? null,
		cover_media: article?.cover_media ?? null,
		cover_alt: article?.cover_alt ?? "",
		blog_author_profile_id: article?.blog_author_profile_id ?? "",
		blog_category_id: article?.blog_category_id ?? "",
		seo_title: article?.seo_title ?? "",
		seo_description: article?.seo_description ?? "",
		blocks: article?.blocks ?? [],
		action: "save",
	});
	const { data, setData, errors, processing, isDirty } = form;

	const submit = (action, options = {}) => {
		form.transform((current) => {
			const payload = {
				title: current.title,
				slug: current.slug,
				excerpt: current.excerpt,
				cover_media_id: current.cover_media_id,
				cover_alt: current.cover_alt,
				blog_category_id: current.blog_category_id || null,
				seo_title: current.seo_title,
				seo_description: current.seo_description,
				blocks: serializeBlocks(current.blocks),
				action,
			};
			if (capabilities.manageAll) {
				payload.blog_author_profile_id = current.blog_author_profile_id || null;
			}
			return payload;
		});

		const visitOptions = { preserveScroll: true, ...options };
		if (isNew) {
			form.post(route("admin.blog.articles.store"), visitOptions);
		} else {
			form.put(route("admin.blog.articles.update", article.id), visitOptions);
		}
	};

	const onTitle = (value) => {
		setData((current) => ({
			...current,
			title: value,
			slug: slugTouched ? current.slug : slugify(value),
		}));
	};

	const saveAndPreview = () => {
		setOpenPreviewAfterSave(true);
		submit("save", {
			onSuccess: (page) => {
				const url = page.props.article?.preview_url;
				if (url) window.open(url, "_blank", "noopener");
			},
			onFinish: () => setOpenPreviewAfterSave(false),
		});
	};

	const anyErrors = Object.keys(errors).length > 0;

	return (
		<form
			onSubmit={(e) => {
				e.preventDefault();
				if (!processing) submit("save");
			}}
			className="space-y-6"
		>
			<div className="flex flex-wrap items-center justify-between gap-4">
				<div className="space-y-1">
					<Button plain href={route("admin.blog.articles.index")}>
						<ArrowLeftIcon />
						Artículos
					</Button>
					<div className="flex flex-wrap items-center gap-2">
						<Heading>{isNew ? "Nuevo artículo" : "Editar artículo"}</Heading>
						{article && <Badge color={isPublished ? "lime" : "zinc"}>{article.status_label}</Badge>}
					</div>
				</div>
				<div className="flex flex-wrap items-center gap-2">
					{article && !isDirty ? (
						<a
							href={article.preview_url}
							target="_blank"
							rel="noopener"
							className="inline-flex items-center gap-2 rounded-lg border border-zinc-950/10 px-3 py-1.5 text-sm font-semibold text-zinc-950 hover:bg-zinc-950/[2.5%] focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:border-white/15 dark:text-white [&>svg]:size-4 [&>svg]:text-zinc-500"
						>
							<EyeIcon />
							Vista previa
						</a>
					) : (
						<Button outline type="button" onClick={saveAndPreview} disabled={processing}>
							<EyeIcon />
							Guardar y previsualizar
						</Button>
					)}
					<Button type="submit" outline={!isPublished} color="famedic" disabled={processing}>
						{isPublished ? "Guardar y publicar cambios" : "Guardar borrador"}
					</Button>
					{!isPublished && (
						<Button type="button" color="famedic" disabled={processing} onClick={() => submit("publish")}>
							Publicar
						</Button>
					)}
				</div>
			</div>

			{anyErrors && (
				<div role="alert" className="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800">
					Revisa los campos marcados. {errors.blocks ? errors.blocks : ""}
				</div>
			)}
			{openPreviewAfterSave && processing && (
				<p role="status" className="text-sm text-zinc-500">
					Guardando para abrir la vista previa…
				</p>
			)}

			<div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
				{/* Columna principal: título y contenido */}
				<div className="space-y-6">
					<div className="space-y-1">
						<label htmlFor="article-title" className="sr-only">
							Título
						</label>
						<input
							id="article-title"
							value={data.title}
							onChange={(e) => onTitle(e.target.value)}
							placeholder="Título del artículo"
							maxLength={180}
							aria-invalid={Boolean(errors.title)}
							className="w-full rounded-lg border-0 bg-transparent px-0 font-poppins text-3xl font-semibold text-famedic-dark placeholder:text-zinc-300 focus:ring-0 dark:text-white"
						/>
						{errors.title && <p className="text-sm text-red-600">{errors.title}</p>}
					</div>

					<div className="space-y-1">
						<label htmlFor="article-slug" className="block text-sm font-medium">
							URL
						</label>
						<div className="flex items-center gap-1 text-sm text-zinc-500">
							<span className="shrink-0">/blog/</span>
							<Input
								id="article-slug"
								value={data.slug}
								invalid={Boolean(errors.slug)}
								onChange={(e) => {
									setSlugTouched(true);
									setData("slug", e.target.value);
								}}
							/>
						</div>
						{article?.has_been_published && (
							<p className="text-xs text-zinc-500">
								Cambiar el título no cambia la URL. Si editas la URL, la anterior redirigirá (301) a la nueva.
							</p>
						)}
						{errors.slug && <p className="text-sm text-red-600">{errors.slug}</p>}
					</div>

					<div className="space-y-1">
						<label htmlFor="article-excerpt" className="block text-sm font-medium">
							Resumen
						</label>
						<Textarea
							id="article-excerpt"
							rows={2}
							maxLength={300}
							value={data.excerpt}
							invalid={Boolean(errors.excerpt)}
							onChange={(e) => setData("excerpt", e.target.value)}
						/>
						<p className="text-xs text-zinc-500">Aparece en el listado del blog. {data.excerpt.length}/300</p>
						{errors.excerpt && <p className="text-sm text-red-600">{errors.excerpt}</p>}
					</div>

					<div className="space-y-2">
						<Subheading>Contenido</Subheading>
						<BlockEditor
							blocks={data.blocks}
							onChange={(blocks) => setData("blocks", blocks)}
							errors={errors}
							ctaOptions={ctaOptions}
							mediaConfig={mediaConfig}
						/>
					</div>
				</div>

				{/* Panel lateral: publicación, portada, clasificación y SEO */}
				<aside className="space-y-5">
					<Panel title="Publicación">
						{article ? (
							<div className="space-y-2 text-sm">
								<p>
									Estado: <strong>{article.status_label}</strong>
								</p>
								{article.published_label && <p>Publicado el {article.published_label}</p>}
								{article.public_url && (
									<a href={article.public_url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-famedic-light underline">
										Ver en el sitio <ArrowTopRightOnSquareIcon className="size-3.5" />
									</a>
								)}
							</div>
						) : (
							<Text>Se guardará como borrador hasta que lo publiques.</Text>
						)}
						<div className="flex flex-wrap gap-2 pt-2">
							{isPublished && (
								<Button outline type="button" onClick={() => setConfirmUnpublish(true)}>
									Retirar del sitio
								</Button>
							)}
							{capabilities.delete && (
								<Button plain type="button" onClick={() => setConfirmDelete(true)}>
									<TrashIcon className="!text-red-600" />
									Eliminar borrador
								</Button>
							)}
						</div>
					</Panel>

					<Panel title="Portada">
						<MediaField
							kind="image"
							label="Imagen de portada"
							media={data.cover_media}
							config={mediaConfig}
							error={errors.cover_media_id}
							onChange={(media) =>
								setData((current) => ({ ...current, cover_media: media, cover_media_id: media?.id ?? null }))
							}
						/>
						<div className="space-y-1">
							<label htmlFor="cover-alt" className="block text-sm font-medium">
								Texto alternativo de la portada
							</label>
							<Input id="cover-alt" value={data.cover_alt} invalid={Boolean(errors.cover_alt)} onChange={(e) => setData("cover_alt", e.target.value)} />
							{errors.cover_alt && <p className="text-sm text-red-600">{errors.cover_alt}</p>}
						</div>
					</Panel>

					<Panel title="Clasificación">
						<div className="space-y-1">
							<label htmlFor="article-category" className="block text-sm font-medium">
								Categoría
							</label>
							<Select id="article-category" value={data.blog_category_id ?? ""} invalid={Boolean(errors.blog_category_id)} onChange={(e) => setData("blog_category_id", e.target.value ? Number(e.target.value) : "")}>
								<option value="">Sin categoría</option>
								{categories.map((category) => (
									<option key={category.value} value={category.value}>
										{category.label}
									</option>
								))}
							</Select>
							{errors.blog_category_id && <p className="text-sm text-red-600">{errors.blog_category_id}</p>}
							{categories.length === 0 && (
								<p className="text-xs text-zinc-500">No hay categorías activas. Créalas en Blog → Categorías.</p>
							)}
						</div>
						<div className="space-y-1">
							<label htmlFor="article-author" className="block text-sm font-medium">
								Autor público
							</label>
							{capabilities.manageAll ? (
								<>
									<Select id="article-author" value={data.blog_author_profile_id ?? ""} invalid={Boolean(errors.blog_author_profile_id)} onChange={(e) => setData("blog_author_profile_id", e.target.value ? Number(e.target.value) : "")}>
										<option value="">Mi perfil de autor</option>
										{authors.map((author) => (
											<option key={author.value} value={author.value}>
												{author.label}
											</option>
										))}
									</Select>
									{errors.blog_author_profile_id && <p className="text-sm text-red-600">{errors.blog_author_profile_id}</p>}
								</>
							) : (
								<p id="article-author" className="text-sm text-zinc-700 dark:text-zinc-200">
									{article?.author_name || ownAuthor?.name}
									<span className="block text-xs text-zinc-500">Tus artículos se publican con tu perfil de escritor.</span>
								</p>
							)}
						</div>
					</Panel>

					<Panel title="SEO">
						<div className="space-y-1">
							<label htmlFor="seo-title" className="block text-sm font-medium">
								Título SEO
							</label>
							<Input id="seo-title" maxLength={70} value={data.seo_title} invalid={Boolean(errors.seo_title)} onChange={(e) => setData("seo_title", e.target.value)} />
							<p className="text-xs text-zinc-500">{data.seo_title.length}/70 · Si lo dejas vacío se usa el título.</p>
							{errors.seo_title && <p className="text-sm text-red-600">{errors.seo_title}</p>}
						</div>
						<div className="space-y-1">
							<label htmlFor="seo-description" className="block text-sm font-medium">
								Meta descripción
							</label>
							<Textarea id="seo-description" rows={3} maxLength={170} value={data.seo_description} invalid={Boolean(errors.seo_description)} onChange={(e) => setData("seo_description", e.target.value)} />
							<p className="text-xs text-zinc-500">{data.seo_description.length}/170 · Si la dejas vacía se usa el resumen.</p>
							{errors.seo_description && <p className="text-sm text-red-600">{errors.seo_description}</p>}
						</div>
						<div className="rounded-lg bg-zinc-50 p-3 text-sm dark:bg-white/5" aria-label="Vista previa en buscadores">
							<p className="truncate text-blue-800 dark:text-blue-300">{data.seo_title || data.title || "Título del artículo"} | Blog Famedic</p>
							<p className="truncate text-xs text-emerald-700">famedic.com.mx/blog/{data.slug || "…"}</p>
							<p className="line-clamp-2 text-xs text-zinc-600 dark:text-zinc-300">{data.seo_description || data.excerpt || "Resumen del artículo."}</p>
						</div>
					</Panel>
				</aside>
			</div>

			<DeleteConfirmationModal
				isOpen={confirmUnpublish}
				close={() => setConfirmUnpublish(false)}
				title="Retirar del sitio"
				description="El artículo dejará de ser público, volverá a borrador y su URL responderá 404 hasta que lo publiques de nuevo."
				confirmLabel="Retirar"
				processing={processing}
				destroy={() =>
					router.post(route("admin.blog.articles.unpublish", article.id), {}, { preserveScroll: true, onFinish: () => setConfirmUnpublish(false) })
				}
			/>
			<DeleteConfirmationModal
				isOpen={confirmDelete}
				close={() => setConfirmDelete(false)}
				title="Eliminar borrador"
				description="El borrador se eliminará de forma permanente."
				processing={processing}
				destroy={() => router.delete(route("admin.blog.articles.destroy", article.id))}
			/>
		</form>
	);
}

function Panel({ title, children }) {
	return (
		<section className="space-y-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
			<Subheading level={2}>{title}</Subheading>
			{children}
		</section>
	);
}
