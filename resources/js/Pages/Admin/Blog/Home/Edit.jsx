import { useForm } from "@inertiajs/react";
import { ArrowDownIcon, ArrowUpIcon, ArrowTopRightOnSquareIcon, TrashIcon } from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading, Subheading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import { Textarea } from "@/Components/Catalyst/textarea";
import BlogTabs from "../Components/BlogTabs";
import MediaField from "../Components/MediaField";
import CtaTargetPicker from "../Components/CtaTargetPicker";

const SECTIONS = [
	{
		title: "Hero principal",
		description: "Encabezado del home de Educación en Salud.",
		fields: [
			["hero_badge", "Etiqueta (badge)", 60],
			["hero_title", "Título", 120],
			["hero_highlight", "Palabras resaltadas en azul (al final del título)", 80],
			["hero_subtitle", "Subtítulo", 300, "textarea"],
			["search_placeholder", "Texto del buscador", 120],
			["hero_image_alt", "Texto alternativo de la imagen", 255],
		],
	},
	{
		title: "Secciones",
		fields: [
			["topics_title", "Título de “Explora por temas”", 80],
			["articles_title", "Título de artículos recomendados", 80],
		],
	},
	{
		title: "Tarjeta azul del home",
		fields: [
			["cta_title", "Título", 120],
			["cta_text", "Texto", 255, "textarea"],
			["cta_button", "Texto del botón", 40],
		],
	},
	{
		title: "Tarjeta azul en artículos (barra lateral)",
		fields: [
			["sidebar_cta_title", "Título", 120],
			["sidebar_cta_text", "Texto", 255, "textarea"],
			["sidebar_cta_button", "Texto del botón", 40],
		],
	},
	{
		title: "Llamado inferior en artículos",
		description: "Se muestra al final de los artículos que no tienen su propio bloque de llamado a la acción.",
		fields: [
			["article_cta_title", "Título", 120],
			["article_cta_text", "Texto", 255],
			["article_cta_button", "Texto del botón", 40],
		],
		cta: true,
	},
	{
		title: "Boletín",
		fields: [
			["newsletter_title", "Título", 120],
			["newsletter_text", "Texto", 255],
			["newsletter_placeholder", "Texto del campo de correo", 80],
			["newsletter_button", "Texto del botón", 40],
		],
	},
];

export default function Edit({ home, defaults, articles, maxRecommended, ctaOptions, mediaConfig, publicUrl, capabilities }) {
	const form = useForm({
		...home.settings,
		hero_media_id: home.hero_media_id,
		hero_media: home.hero_media,
	});
	const { data, setData, errors, processing, isDirty } = form;
	const selected = data.recommended_article_ids || [];
	const articleLabel = (id) => articles.find((a) => a.value === id)?.label || "Artículo #" + id;

	const submit = (e) => {
		e.preventDefault();
		form.transform(({ hero_media, ...rest }) => rest);
		form.put(route("admin.blog.home.update"), { preserveScroll: true });
	};

	const moveSelected = (index, delta) => {
		const target = index + delta;
		if (target < 0 || target >= selected.length) return;
		const next = [...selected];
		[next[index], next[target]] = [next[target], next[index]];
		setData("recommended_article_ids", next);
	};

	return (
		<AdminLayout title="Educación en Salud · Home / Banners">
			<form onSubmit={submit} className="space-y-6">
				<div className="flex flex-wrap items-end justify-between gap-4">
					<div>
						<Heading>Home / Banners</Heading>
						<Text>Edita el home público de Educación en Salud. Los campos vacíos usan el texto por defecto.</Text>
					</div>
					<div className="flex gap-2">
						<a href={publicUrl} target="_blank" rel="noopener" className="inline-flex items-center gap-2 rounded-lg border border-zinc-950/10 px-3 py-1.5 text-sm font-semibold hover:bg-zinc-950/[2.5%] dark:border-white/15 dark:text-white">
							<ArrowTopRightOnSquareIcon className="size-4 text-zinc-500" />
							Ver home
						</a>
						<Button type="submit" color="famedic" disabled={processing}>
							{processing ? "Guardando…" : "Guardar cambios"}
						</Button>
					</div>
				</div>

				<BlogTabs current="home" capabilities={capabilities} />

				{isDirty && <p className="text-sm text-amber-700">Tienes cambios sin guardar.</p>}

				<div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
					<div className="space-y-6">
						{SECTIONS.map((section) => (
							<Panel key={section.title} title={section.title} description={section.description}>
								<div className="grid gap-4 sm:grid-cols-2">
									{section.fields.map(([key, label, max, type]) => (
										<div key={key} className={type === "textarea" || max > 150 ? "space-y-1 sm:col-span-2" : "space-y-1"}>
											<label htmlFor={"home-" + key} className="block text-sm font-medium">
												{label}
											</label>
											{type === "textarea" ? (
												<Textarea id={"home-" + key} rows={2} maxLength={max} value={data[key] ?? ""} placeholder={defaults[key]} invalid={Boolean(errors[key])} onChange={(e) => setData(key, e.target.value)} />
											) : (
												<Input id={"home-" + key} maxLength={max} value={data[key] ?? ""} placeholder={defaults[key]} invalid={Boolean(errors[key])} onChange={(e) => setData(key, e.target.value)} />
											)}
											{errors[key] && <p className="text-sm text-red-600">{errors[key]}</p>}
										</div>
									))}
								</div>
								{section.cta && (
									<CtaTargetPicker value={data.article_cta_target} onChange={(target) => setData("article_cta_target", target)} options={ctaOptions} error={errors.article_cta_target} />
								)}
							</Panel>
						))}
					</div>

					<aside className="space-y-6">
						<Panel title="Imagen del hero">
							<MediaField
								kind="image"
								label="Imagen principal (doctora / especialista)" crop={{ aspect: "free", maxSize: 1600 }}
								media={data.hero_media}
								config={mediaConfig}
								error={errors.hero_media_id}
								onChange={(media) => setData((current) => ({ ...current, hero_media: media, hero_media_id: media?.id ?? null }))}
							/>
							<Text className="!text-xs">Recomendado: foto vertical u horizontal con fondo claro, mínimo 1200 px.</Text>
						</Panel>

						<Panel title="Artículos recomendados" description={"Elige hasta " + maxRecommended + " artículos publicados. Si dejas espacios, se completan con los más recientes."}>
							<ol className="space-y-2">
								{selected.map((id, index) => (
									<li key={id} className="flex items-center gap-2 rounded-lg border border-zinc-200 p-2 text-sm dark:border-white/10">
										<span className="w-5 text-xs text-zinc-500">{index + 1}.</span>
										<span className="min-w-0 flex-1 truncate">{articleLabel(id)}</span>
										<Button plain type="button" onClick={() => moveSelected(index, -1)} disabled={index === 0} aria-label="Subir">
											<ArrowUpIcon />
										</Button>
										<Button plain type="button" onClick={() => moveSelected(index, 1)} disabled={index === selected.length - 1} aria-label="Bajar">
											<ArrowDownIcon />
										</Button>
										<Button plain type="button" onClick={() => setData("recommended_article_ids", selected.filter((v) => v !== id))} aria-label="Quitar">
											<TrashIcon className="!text-red-600" />
										</Button>
									</li>
								))}
							</ol>
							{selected.length < maxRecommended && (
								<Select
									aria-label="Agregar artículo recomendado"
									value=""
									onChange={(e) => {
										const id = Number(e.target.value);
										if (id) setData("recommended_article_ids", [...selected, id]);
									}}
								>
									<option value="">Agregar artículo…</option>
									{articles
										.filter((a) => !selected.includes(a.value))
										.map((a) => (
											<option key={a.value} value={a.value}>
												{a.label}
												{a.category ? " · " + a.category : ""}
											</option>
										))}
								</Select>
							)}
							{errors.recommended_article_ids && <p className="text-sm text-red-600">{errors.recommended_article_ids}</p>}
						</Panel>

						<Panel title="Vista previa del hero">
							<div className="rounded-xl bg-gradient-to-br from-[#F4F8FF] to-[#E6F0FF] p-4">
								<span className="inline-flex rounded-full bg-blue-100 px-3 py-1 text-xs font-semibold text-[#1D6FE0]">{data.hero_badge || defaults.hero_badge}</span>
								<p className="mt-2 font-poppins text-xl font-extrabold leading-tight text-[#0B1F4B]">
									{data.hero_title || defaults.hero_title} <span className="text-[#1D6FE0]">{data.hero_highlight || defaults.hero_highlight}</span>
								</p>
								<p className="mt-1 text-xs text-slate-600">{data.hero_subtitle || defaults.hero_subtitle}</p>
								{data.hero_media?.url && <img src={data.hero_media.url} alt="" className="mt-3 h-28 w-full rounded-lg object-cover" />}
							</div>
						</Panel>
					</aside>
				</div>
			</form>
		</AdminLayout>
	);
}

function Panel({ title, description, children }) {
	return (
		<section className="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-white/10 dark:bg-zinc-900">
			<div>
				<Subheading level={2}>{title}</Subheading>
				{description && <p className="mt-1 text-sm text-zinc-500">{description}</p>}
			</div>
			{children}
		</section>
	);
}
