import { useMemo, useState } from "react";
import { router, useForm } from "@inertiajs/react";
import {
	ArrowLeftIcon,
	ArrowTopRightOnSquareIcon,
	ComputerDesktopIcon,
	DevicePhoneMobileIcon,
	EyeIcon,
	SparklesIcon,
	TrashIcon,
	XMarkIcon,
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
import HealthIcon from "@/Components/HealthEducation/HealthIcon";
import BlockEditor, { countBlockWords, newBlock, serializeBlocks } from "../Components/BlockEditor";
import BlockLivePreview from "../Components/BlockLivePreview";
import ArticleAiAssistant from "../Components/ArticleAiAssistant";
import MediaField from "../Components/MediaField";
import SeoSocialPreview from "./SeoSocialPreview";
import FullArticleAiModal from "./FullArticleAiModal";
import { slugify, uid } from "../Components/utils";

export default function Edit(props) {
	const { article } = props;

	return (
		<AdminLayout title={article ? "Editar: " + (article.title || "Sin título") : "Nuevo artículo"}>
			<ArticleForm key={article ? article.id + ":" + article.updated_at : "new"} {...props} />
		</AdminLayout>
	);
}

function ArticleForm({ article, initialTitle = "", categories, authors, ownAuthor, ctaOptions, mediaConfig, iconOptions, capabilities, aiAvailable }) {
	const [tab, setTab] = useState("content");
	const [previewKey, setPreviewKey] = useState(0);
	const [previewViewport, setPreviewViewport] = useState("desktop");
	const [previewSource, setPreviewSource] = useState("live");
	const [fullAiOpen, setFullAiOpen] = useState(false);
	const [aiDraftBanner, setAiDraftBanner] = useState(false);
	const isNew = !article;
	const isPublished = article?.status === "published";
	const [slugTouched, setSlugTouched] = useState(!isNew);
	const [confirmUnpublish, setConfirmUnpublish] = useState(false);
	const [confirmDelete, setConfirmDelete] = useState(false);
	const [openPreviewAfterSave, setOpenPreviewAfterSave] = useState(false);

	const form = useForm({
		title: article?.title ?? initialTitle ?? "",
		slug: article?.slug ?? "",
		excerpt: article?.excerpt ?? "",
		cover_media_id: article?.cover_media_id ?? null,
		cover_media: article?.cover_media ?? null,
		cover_alt: article?.cover_alt ?? "",
		blog_author_profile_id: article?.blog_author_profile_id ?? "",
		blog_category_id: article?.blog_category_id ?? "",
		seo_title: article?.seo_title ?? "",
		seo_description: article?.seo_description ?? "",
		comments_mode: article?.comments_mode ?? "inherit",
		reactions_mode: article?.reactions_mode ?? "inherit",
		blocks: article?.blocks ?? [],
		published_at: article?.published_at ?? "",
		action: "save",
	});
	const { data, setData, errors, processing, isDirty } = form;
	const readingMinutes = useMemo(() => Math.max(1, Math.ceil(countBlockWords(data.blocks) / 200)), [data.blocks]);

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
				published_at: current.published_at || null,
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
	const categoryName = categories.find((c) => String(c.value) === String(data.blog_category_id))?.label ?? "";
	const selectedAuthorName =
		(capabilities.manageAll
			? authors.find((a) => String(a.value) === String(data.blog_author_profile_id))?.label
			: null) ||
		article?.author_name ||
		ownAuthor?.name ||
		"Equipo editorial Famedic";

	const applyAiSuggestion = (field, value) => {
		if (field === "append_paragraph") {
			const block = newBlock("paragraph");
			block.data.text = value;
			setData("blocks", [...data.blocks, block]);
		} else if (field === "append_outline") {
			const blocks = value.map((title) => {
				const block = newBlock("heading");
				block.data.text = title;
				return block;
			});
			setData("blocks", [...data.blocks, ...blocks]);
		} else {
			setData(field, value);
		}
	};

	const applyFullAiDraft = (suggestion, mode = "replace") => {
		const incomingBlocks = (suggestion.blocks || []).map((b) => ({
			...b,
			id: b.id || uid(),
			media: null,
		}));

		setData((current) => {
			const replace = mode === "replace";
			const nextTitle = replace || !current.title.trim() ? suggestion.title || current.title : current.title;
			const nextSlug = !current.slug.trim() || (!slugTouched && replace) ? slugify(nextTitle) : current.slug;
			const nextExcerpt = replace || !current.excerpt.trim() ? suggestion.excerpt || current.excerpt : current.excerpt;
			const nextSeoTitle = suggestion.seo_title && (replace || !current.seo_title.trim()) ? suggestion.seo_title : current.seo_title;
			const nextSeoDescription =
				suggestion.seo_description && (replace || !current.seo_description.trim())
					? suggestion.seo_description
					: current.seo_description;

			return {
				...current,
				title: nextTitle,
				slug: nextSlug,
				excerpt: nextExcerpt,
				seo_title: nextSeoTitle,
				seo_description: nextSeoDescription,
				blocks: replace ? incomingBlocks : [...current.blocks, ...incomingBlocks],
			};
		});

		setAiDraftBanner(true);
		setTab("content");
	};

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
					<button
						type="button"
						onClick={() => setFullAiOpen(true)}
						disabled={processing}
						className="inline-flex items-center gap-1.5 rounded-lg border border-[#1D6FE0]/30 bg-gradient-to-r from-[#EEF4FF] to-blue-50 px-3 py-1.5 text-sm font-semibold text-[#0B1F4B] shadow-2xs transition hover:border-[#1D6FE0] hover:from-[#E3EEFF] hover:to-blue-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light disabled:opacity-50 dark:border-blue-400/30 dark:from-blue-950/60 dark:to-blue-900/40 dark:text-white"
					>
						<SparklesIcon className="size-4 text-[#1D6FE0]" />
						Generar artículo completo con IA
					</button>
					<Button
						outline
						type="button"
						onClick={() => {
							setPreviewSource("live");
							setTab("preview");
						}}
					>
						<EyeIcon />
						Vista previa en vivo
					</Button>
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

			{aiDraftBanner && (
				<div role="status" className="flex items-center justify-between gap-3 rounded-xl border border-blue-200 bg-[#EEF4FF] px-4 py-3 text-sm text-[#0B1F4B]">
					<span className="inline-flex items-center gap-2 font-medium">
						<SparklesIcon className="size-4 shrink-0 text-[#1D6FE0]" />
						Borrador generado con IA — edita libremente cualquier bloque antes de guardar.
					</span>
					<button
						type="button"
						onClick={() => setAiDraftBanner(false)}
						aria-label="Cerrar aviso"
						className="rounded-md p-1 text-slate-500 hover:bg-blue-100 hover:text-[#0B1F4B]"
					>
						<XMarkIcon className="size-4" />
					</button>
				</div>
			)}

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
				{/* Columna principal: pestañas Contenido / SEO / Vista previa */}
				<div className="space-y-6">
					<nav aria-label="Secciones del editor" className="border-b border-zinc-200 dark:border-white/10">
						<ul className="-mb-px flex gap-6">
							{[
								{ key: "content", label: "Contenido" },
								{ key: "seo", label: "SEO" },
								{ key: "preview", label: "Vista previa" },
							].map((item) => (
								<li key={item.key}>
									<button
										type="button"
										onClick={() => setTab(item.key)}
										aria-current={tab === item.key ? "page" : undefined}
										className={"inline-block border-b-2 px-1 pb-3 text-sm font-medium " + (tab === item.key ? "border-famedic-dark text-famedic-dark dark:border-white dark:text-white" : "border-transparent text-zinc-500 hover:text-zinc-700")}
									>
										{item.label}
										{item.key === "seo" && (errors.slug || errors.seo_title || errors.seo_description) ? " •" : ""}
									</button>
								</li>
							))}
						</ul>
					</nav>

					<div className={tab === "content" ? "space-y-6" : "hidden"}>
						<div className="space-y-1">
							<label htmlFor="article-title" className="block text-sm font-medium">
								Título <span className="text-red-600">*</span>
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
							<label htmlFor="article-excerpt" className="block text-sm font-medium">
								Resumen (se muestra en listados) <span className="text-red-600">*</span>
							</label>
							<Textarea
								id="article-excerpt"
								rows={3}
								maxLength={300}
								value={data.excerpt}
								invalid={Boolean(errors.excerpt)}
								onChange={(e) => setData("excerpt", e.target.value)}
							/>
							<p className="text-xs text-zinc-500">Aparece en las tarjetas y bajo el título del artículo. {data.excerpt.length}/300</p>
							{errors.excerpt && <p className="text-sm text-red-600">{errors.excerpt}</p>}
						</div>

						<div className="space-y-2">
							<div className="flex flex-wrap items-center justify-between gap-2">
								<Subheading>Contenido del artículo</Subheading>
								<span className="text-xs text-zinc-500">Tiempo de lectura estimado: {readingMinutes} min</span>
							</div>
							<BlockEditor
								blocks={data.blocks}
								onChange={(blocks) => setData("blocks", blocks)}
								errors={errors}
								ctaOptions={ctaOptions}
								mediaConfig={mediaConfig}
								iconOptions={iconOptions}
							/>
						</div>
					</div>

					<div className={tab === "seo" ? "space-y-5" : "hidden"}>
						<div className="space-y-1">
							<label htmlFor="article-slug" className="block text-sm font-medium">
								Slug (URL)
							</label>
							<div className="flex items-center gap-1 text-sm text-zinc-500">
								<span className="shrink-0">/educacion-en-salud/</span>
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
						<SeoSocialPreview data={data} />
					</div>

					<div className={tab === "preview" ? "space-y-4" : "hidden"}>
						<div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 dark:border-white/10 dark:bg-zinc-900">
							<div className="flex flex-wrap items-center gap-2">
								<div className="inline-flex rounded-lg border border-zinc-200 bg-white p-0.5 dark:border-white/10 dark:bg-zinc-800">
									<button
										type="button"
										onClick={() => setPreviewSource("live")}
										className={"rounded-md px-2.5 py-1 text-xs font-semibold transition " + (previewSource === "live" ? "bg-[#0B1F4B] text-white" : "text-zinc-600 hover:text-zinc-900 dark:text-zinc-300")}
									>
										Vista previa en vivo (sin guardar)
									</button>
									{article && (
										<button
											type="button"
											onClick={() => setPreviewSource("server")}
											className={"rounded-md px-2.5 py-1 text-xs font-semibold transition " + (previewSource === "server" ? "bg-[#0B1F4B] text-white" : "text-zinc-600 hover:text-zinc-900 dark:text-zinc-300")}
										>
											Vista guardada del servidor
										</button>
									)}
								</div>
								{previewSource === "live" && (
									<div className="inline-flex rounded-lg border border-zinc-200 bg-white p-0.5 dark:border-white/10 dark:bg-zinc-800">
										<button
											type="button"
											onClick={() => setPreviewViewport("desktop")}
											className={"inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium transition " + (previewViewport === "desktop" ? "bg-[#EEF4FF] text-[#0B1F4B]" : "text-zinc-500 hover:text-zinc-800")}
										>
											<ComputerDesktopIcon className="size-3.5" />
											Escritorio
										</button>
										<button
											type="button"
											onClick={() => setPreviewViewport("mobile")}
											className={"inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium transition " + (previewViewport === "mobile" ? "bg-[#EEF4FF] text-[#0B1F4B]" : "text-zinc-500 hover:text-zinc-800")}
										>
											<DevicePhoneMobileIcon className="size-3.5" />
											Móvil
										</button>
									</div>
								)}
							</div>
							<div className="flex flex-wrap items-center gap-2">
								{article && !isDirty ? (
									<a
										href={article.preview_url}
										target="_blank"
										rel="noopener"
										className="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
									>
										Abrir vista previa guardada
										<ArrowTopRightOnSquareIcon className="size-3.5" />
									</a>
								) : (
									<Button outline type="button" onClick={saveAndPreview} disabled={processing}>
										Guardar y abrir en pestaña nueva
									</Button>
								)}
							</div>
						</div>

						{previewSource === "live" ? (
							<div className="flex justify-center rounded-2xl border border-zinc-200 bg-slate-100/70 p-4 sm:p-6 dark:border-white/10 dark:bg-zinc-950/60">
								<div
									className={
										"w-full rounded-2xl border border-slate-200 bg-white shadow-sm transition-all " +
										(previewViewport === "mobile" ? "max-w-[390px] px-4 py-6" : "max-w-3xl px-6 py-8 sm:px-10")
									}
								>
									<article className="space-y-6">
										<p className="text-xs font-medium text-slate-400">
											Educación en Salud {categoryName ? "› " + categoryName : ""}
										</p>
										<header className="space-y-3">
											{categoryName && (
												<span className="inline-flex items-center rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#1D6FE0]">
													{categoryName}
												</span>
											)}
											<h1
												className={
													"font-poppins font-extrabold leading-tight text-[#0B1F4B] " +
													(previewViewport === "mobile" ? "text-2xl" : "text-3xl sm:text-4xl")
												}
											>
												{data.title.trim() || "Título de tu artículo"}
											</h1>
											{data.excerpt.trim() && <p className="text-base leading-relaxed text-slate-600 sm:text-lg">{data.excerpt}</p>}
											<div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 sm:text-sm">
												<span className="inline-flex items-center gap-1">
													<HealthIcon name="clock" className="size-4 text-[#1D6FE0]" />
													{readingMinutes} min de lectura
												</span>
												<span>
													Por <strong className="font-semibold text-[#0B1F4B]">{selectedAuthorName}</strong>
												</span>
											</div>
										</header>

										{data.cover_media?.url && (
											<img
												src={data.cover_media.url}
												alt={data.cover_alt || ""}
												className="aspect-[16/8] w-full rounded-2xl bg-slate-100 object-cover shadow-[0_14px_40px_rgba(15,60,130,0.10)]"
											/>
										)}

										<BlockLivePreview blocks={data.blocks} />
									</article>
								</div>
							</div>
						) : article ? (
							<div className="space-y-3">
								<div className="flex flex-wrap items-center justify-between gap-2">
									<Text>{isDirty ? "Tienes cambios sin guardar: la vista previa del servidor muestra la última versión guardada." : "Así se verá el artículo en el sitio."}</Text>
									<Button outline type="button" onClick={() => submit("save", { onSuccess: () => setPreviewKey((k) => k + 1) })} disabled={processing}>
										Guardar y actualizar vista previa
									</Button>
								</div>
								{tab === "preview" && (
									<iframe key={previewKey} title="Vista previa del artículo" src={article.preview_url} className="h-[80vh] w-full rounded-xl border border-zinc-200 bg-white dark:border-white/10" />
								)}
							</div>
						) : null}
					</div>
				</div>

				{/* Panel lateral: publicación, portada, clasificación y SEO */}
				<aside className="space-y-5">
					<ArticleAiAssistant
						articleId={article?.id ?? null}
						data={data}
						categoryName={categoryName}
						aiAvailable={aiAvailable}
						onApply={applyAiSuggestion}
					/>

					<Panel title="Publicación">
						{article ? (
							<div className="space-y-2 text-sm">
								<p>
									Estado: <strong>{article.status_label}</strong>
								</p>
								{article.published_label && <p>Publicado el {article.published_label}</p>}
								<p>Tiempo de lectura: {readingMinutes} min</p>
								{article.public_url && (
									<a href={article.public_url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-famedic-light underline">
										Ver en el sitio <ArrowTopRightOnSquareIcon className="size-3.5" />
									</a>
								)}
							</div>
						) : (
							<Text>Se guardará como borrador hasta que lo publiques.</Text>
						)}
						<div className="space-y-1">
							<label htmlFor="published-at" className="block text-sm font-medium">
								Fecha de publicación
							</label>
							<Input id="published-at" type="datetime-local" value={data.published_at || ""} invalid={Boolean(errors.published_at)} onChange={(e) => setData("published_at", e.target.value)} />
							<p className="text-xs text-zinc-500">Vacío = al momento de publicar. Una fecha futura programa la publicación.</p>
							{errors.published_at && <p className="text-sm text-red-600">{errors.published_at}</p>}
						</div>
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
							crop={{ aspect: "16:9", maxSize: 1600 }}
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
								<p className="text-xs text-zinc-500">No hay temas activos. Créalos en Educación en Salud → Temas / Categorías.</p>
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

					<Panel title="Comunidad">
						<div className="space-y-1">
							<label htmlFor="article-comments-mode" className="block text-sm font-medium">
								Comentarios en este artículo
							</label>
							<Select
								id="article-comments-mode"
								value={data.comments_mode || "inherit"}
								invalid={Boolean(errors.comments_mode)}
								onChange={(e) => setData("comments_mode", e.target.value)}
							>
								<option value="inherit">Usar configuración global</option>
								<option value="enabled">Activos</option>
								<option value="disabled">Desactivados (solo lectura)</option>
								<option value="hidden">Ocultos</option>
							</Select>
							{errors.comments_mode && <p className="text-sm text-red-600">{errors.comments_mode}</p>}
						</div>
						<div className="space-y-1">
							<label htmlFor="article-reactions-mode" className="block text-sm font-medium">
								Reacciones en este artículo
							</label>
							<Select
								id="article-reactions-mode"
								value={data.reactions_mode || "inherit"}
								invalid={Boolean(errors.reactions_mode)}
								onChange={(e) => setData("reactions_mode", e.target.value)}
							>
								<option value="inherit">Usar configuración global</option>
								<option value="enabled">Activas</option>
								<option value="disabled">Desactivadas</option>
							</Select>
							{errors.reactions_mode && <p className="text-sm text-red-600">{errors.reactions_mode}</p>}
						</div>
					</Panel>
				</aside>
			</div>

			<FullArticleAiModal
				open={fullAiOpen}
				onClose={() => setFullAiOpen(false)}
				articleId={article?.id ?? null}
				currentTitle={data.title}
				categoryName={categoryName}
				ctaOptions={ctaOptions}
				hasExistingBlocks={data.blocks.length > 0}
				aiAvailable={aiAvailable}
				onApply={applyFullAiDraft}
			/>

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
