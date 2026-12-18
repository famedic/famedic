import { useEffect, useMemo, useRef, useState } from "react";
import { useForm } from "@inertiajs/react";
import clsx from "clsx";
import {
	ArrowDownIcon,
	ArrowUpIcon,
	ArrowTopRightOnSquareIcon,
	TrashIcon,
	ChevronDownIcon,
	EyeIcon,
	EyeSlashIcon,
	ComputerDesktopIcon,
	DevicePhoneMobileIcon,
	CheckCircleIcon,
	SparklesIcon,
	Squares2X2Icon,
	StarIcon,
	EnvelopeIcon,
	RectangleGroupIcon,
	PhotoIcon,
	ViewColumnsIcon,
	ArrowUturnLeftIcon,
} from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import { Textarea } from "@/Components/Catalyst/textarea";
import { Dialog, DialogTitle, DialogBody } from "@/Components/Catalyst/dialog";
import BlogTabs from "../Components/BlogTabs";
import MediaField from "../Components/MediaField";
import CtaTargetPicker from "../Components/CtaTargetPicker";
import {
	BottomCtaPreview,
	FullHomePreview,
	HeroPreview,
	NavyCardPreview,
	NewsletterPreview,
	RecommendedPreview,
	TopicsPreview,
} from "./HomePreviews";

/**
 * Editor del Home / Banners de Educación en Salud.
 * Secciones en el mismo orden que el home público, con vista previa en vivo
 * (sin guardar) por sección y del home completo.
 */
const SECTIONS = [
	{
		id: "hero",
		title: "Hero principal",
		where: "Lo primero que ven tus visitantes al entrar a Educación en Salud.",
		icon: SparklesIcon,
		groups: [
			{
				title: "Textos",
				fields: [
					{ key: "hero_badge", label: "Etiqueta superior", max: 60, recommended: 30, help: "Pequeña etiqueta azul arriba del título." },
					{ key: "hero_title", label: "Título principal", max: 120, recommended: 45 },
					{ key: "hero_highlight", label: "Palabras resaltadas en azul", max: 80, recommended: 20, help: "Aparecen al final del título, en color azul." },
					{ key: "hero_subtitle", label: "Subtítulo", max: 300, recommended: 120, type: "textarea" },
				],
			},
			{
				title: "Buscador",
				fields: [{ key: "search_placeholder", label: "Texto de ejemplo dentro del buscador", max: 120, recommended: 55 }],
			},
			{
				title: "Imagen y estilo",
				image: true,
				fields: [
					{ key: "hero_image_alt", label: "Descripción de la imagen (para accesibilidad y buscadores)", max: 255, recommended: 80, help: "Describe brevemente la foto. No se ve en pantalla, pero ayuda a personas con lector de pantalla." },
				],
			},
		],
	},
	{
		id: "topics",
		title: "Explora por temas",
		where: "La cuadrícula de temas justo debajo del hero.",
		icon: Squares2X2Icon,
		groups: [{ title: "Textos", fields: [{ key: "topics_title", label: "Título de la sección", max: 80, recommended: 30 }] }],
	},
	{
		id: "recommended",
		title: "Artículos recomendados y tarjeta azul",
		where: "Los artículos destacados del home y la tarjeta azul al final de esa fila.",
		icon: StarIcon,
		recommended: true,
		groups: [
			{ title: "Textos", fields: [{ key: "articles_title", label: "Título de la sección", max: 80, recommended: 40 }] },
			{
				title: "Tarjeta azul (banner del home)",
				fields: [
					{ key: "cta_title", label: "Título de la tarjeta", max: 120, recommended: 45 },
					{ key: "cta_text", label: "Texto", max: 255, recommended: 90, type: "textarea" },
					{ key: "cta_button", label: "Texto del botón", max: 40, recommended: 20, help: "El botón lleva a la página de todos los temas." },
				],
			},
		],
	},
	{
		id: "newsletter",
		title: "Boletín",
		where: "El bloque para suscribirse al correo, al final del home y de cada artículo.",
		icon: EnvelopeIcon,
		groups: [
			{
				title: "Textos",
				fields: [
					{ key: "newsletter_title", label: "Título", max: 120, recommended: 45 },
					{ key: "newsletter_text", label: "Texto", max: 255, recommended: 80 },
				],
			},
			{
				title: "Formulario",
				fields: [
					{ key: "newsletter_placeholder", label: "Texto de ejemplo del campo de correo", max: 80, recommended: 25 },
					{ key: "newsletter_button", label: "Texto del botón", max: 40, recommended: 15 },
				],
			},
		],
	},
	{
		id: "article",
		title: "Banners dentro de los artículos",
		where: "No aparecen en el home: se ven en la barra lateral y al final de cada artículo.",
		icon: RectangleGroupIcon,
		groups: [
			{
				title: "Tarjeta azul de la barra lateral",
				fields: [
					{ key: "sidebar_cta_title", label: "Título", max: 120, recommended: 45 },
					{ key: "sidebar_cta_text", label: "Texto", max: 255, recommended: 90, type: "textarea" },
					{ key: "sidebar_cta_button", label: "Texto del botón", max: 40, recommended: 20 },
				],
			},
			{
				title: "Llamado al final del artículo",
				help: "Se muestra al final de los artículos que no tienen su propio bloque de llamado a la acción.",
				cta: true,
				fields: [
					{ key: "article_cta_title", label: "Título", max: 120, recommended: 40 },
					{ key: "article_cta_text", label: "Texto", max: 255, recommended: 80 },
					{ key: "article_cta_button", label: "Texto del botón", max: 40, recommended: 18 },
				],
			},
		],
	},
];

const sectionKeys = (section) => [
	...section.groups.flatMap((g) => g.fields.map((f) => f.key)),
	...(section.groups.some((g) => g.image) ? ["hero_media_id"] : []),
	...(section.groups.some((g) => g.cta) ? ["article_cta_target"] : []),
	...(section.recommended ? ["recommended_article_ids"] : []),
];

const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null);

function DeviceToggle({ device, onChange, small = false }) {
	const options = [
		["desktop", "Escritorio", ComputerDesktopIcon],
		["mobile", "Móvil", DevicePhoneMobileIcon],
	];
	return (
		<div className="inline-flex rounded-lg border border-zinc-200 bg-zinc-50 p-0.5 dark:border-white/10 dark:bg-white/5" role="group" aria-label="Tamaño de la vista previa">
			{options.map(([key, label, Icon]) => (
				<button
					key={key}
					type="button"
					onClick={() => onChange(key)}
					aria-pressed={device === key}
					className={clsx(
						"inline-flex items-center gap-1.5 rounded-md px-2.5 font-semibold transition",
						small ? "py-1 text-xs" : "py-1.5 text-sm",
						device === key ? "bg-white text-[#1D6FE0] shadow-sm dark:bg-zinc-800" : "text-zinc-500 hover:text-zinc-800 dark:hover:text-white",
					)}
				>
					<Icon className="size-4" />
					{label}
				</button>
			))}
		</div>
	);
}

/** Contenedor de vista previa: fondo suave y ancho según dispositivo. */
function PreviewFrame({ device, children, label }) {
	return (
		<div className="overflow-hidden rounded-xl border border-dashed border-blue-200 bg-slate-50 dark:border-white/10 dark:bg-zinc-950/40">
			<div className="flex items-center justify-between border-b border-blue-100 bg-white/70 px-3 py-1.5 text-xs text-zinc-500 dark:border-white/10 dark:bg-white/5">
				<span className="inline-flex items-center gap-1.5 font-medium">
					<EyeIcon className="size-3.5 text-[#1D6FE0]" />
					{label || "Vista previa en vivo"} · así se verá en la página pública
				</span>
				<span>{device === "mobile" ? "Móvil" : "Escritorio"}</span>
			</div>
			<div className="overflow-x-auto p-3 sm:p-4">
				<div className={clsx("mx-auto bg-white shadow-sm ring-1 ring-slate-200/70", device === "mobile" ? "max-w-[390px] rounded-[1.5rem] p-0" : "rounded-xl p-4")}>
					{children}
				</div>
			</div>
		</div>
	);
}

function Field({ field, value, defaultValue, error, onChange }) {
	const id = "home-" + field.key;
	const length = (value ?? "").length;
	const overRecommended = field.recommended && length > field.recommended;
	const Control = field.type === "textarea" ? Textarea : Input;
	return (
		<div className={clsx("space-y-1", field.type === "textarea" || field.max > 150 ? "sm:col-span-2" : "")}>
			<div className="flex items-baseline justify-between gap-2">
				<label htmlFor={id} className="block text-sm font-medium text-zinc-900 dark:text-white">
					{field.label}
				</label>
				<span className={clsx("shrink-0 text-xs tabular-nums", overRecommended ? "text-amber-600" : "text-zinc-400")} title="Caracteres usados / máximo permitido">
					{length}/{field.max}
				</span>
			</div>
			<Control
				id={id}
				{...(field.type === "textarea" ? { rows: 2 } : {})}
				maxLength={field.max}
				value={value ?? ""}
				placeholder={defaultValue}
				invalid={Boolean(error)}
				aria-describedby={id + "-help"}
				onChange={(e) => onChange(e.target.value)}
			/>
			<p id={id + "-help"} className="text-xs text-zinc-500">
				{field.help ? field.help + " " : ""}
				{field.recommended ? "Largo recomendado: hasta " + field.recommended + " caracteres. " : ""}
				Si lo dejas vacío se usa: “{defaultValue}”.
			</p>
			{overRecommended && !error && <p className="text-xs text-amber-600">Es un poco largo; en pantallas pequeñas podría ocupar varias líneas.</p>}
			{error && <p className="text-sm text-red-600">{error}</p>}
		</div>
	);
}

export default function Edit({ home, defaults, articles, maxRecommended, ctaOptions, mediaConfig, publicUrl, capabilities, previewTopics = [], previewArticles = [] }) {
	const form = useForm({
		...home.settings,
		hero_media_id: home.hero_media_id,
		hero_media: home.hero_media,
	});
	const { data, setData, errors, processing, isDirty } = form;
	const selected = data.recommended_article_ids || [];
	const articleLabel = (id) => articles.find((a) => a.value === id)?.label || "Artículo #" + id;

	const [collapsed, setCollapsed] = useState({});
	const [sectionPreview, setSectionPreview] = useState({});
	const [sectionDevice, setSectionDevice] = useState({});
	const [splitView, setSplitView] = useState(false);
	const [splitDevice, setSplitDevice] = useState("desktop");
	const [fullOpen, setFullOpen] = useState(false);
	const [fullDevice, setFullDevice] = useState("desktop");
	const [savedNotice, setSavedNotice] = useState(false);
	const [activeId, setActiveId] = useState(SECTIONS[0].id);
	const noticeTimer = useRef(null);

	useEffect(() => () => clearTimeout(noticeTimer.current), []);

	// Valores que verá el público: los vacíos usan el texto por defecto.
	const effective = useMemo(() => {
		const out = { ...defaults };
		Object.keys(defaults).forEach((key) => {
			const v = data[key];
			if (typeof v === "string" ? v.trim() !== "" : v !== undefined && v !== null) out[key] = v;
		});
		return out;
	}, [data, defaults]);

	const imageUrl = data.hero_media?.url || null;

	// Artículos recomendados como en el sitio: los elegidos en orden y, si faltan, los más recientes.
	const recommended = useMemo(() => {
		const byId = new Map(previewArticles.map((a) => [a.id, a]));
		const picked = selected.map((id) => byId.get(id)).filter(Boolean);
		const fill = previewArticles.filter((a) => !picked.some((p) => p.id === a.id));
		return [...picked, ...fill].slice(0, 3);
	}, [selected, previewArticles]);

	const isSectionDirty = (section) =>
		sectionKeys(section).some((key) => {
			const original = key === "hero_media_id" ? home.hero_media_id : (home.settings || {})[key];
			return !same(data[key], original);
		});
	const dirtySections = SECTIONS.filter(isSectionDirty);

	const errorSections = SECTIONS.filter((section) => sectionKeys(section).some((key) => errors[key]));

	const submit = (e) => {
		e?.preventDefault?.();
		form.transform(({ hero_media, ...rest }) => rest);
		form.put(route("admin.blog.home.update"), {
			preserveScroll: true,
			onSuccess: () => {
					form.setDefaults();
				setSavedNotice(true);
				clearTimeout(noticeTimer.current);
				noticeTimer.current = setTimeout(() => setSavedNotice(false), 5000);
			},
		});
	};

	const discard = () => {
		if (window.confirm("¿Descartar los cambios que aún no has guardado?")) form.reset();
	};

	const moveSelected = (index, delta) => {
		const target = index + delta;
		if (target < 0 || target >= selected.length) return;
		const next = [...selected];
		[next[index], next[target]] = [next[target], next[index]];
		setData("recommended_article_ids", next);
	};

	const goTo = (id) => {
		setActiveId(id);
		setCollapsed((c) => ({ ...c, [id]: false }));
		document.getElementById("seccion-" + id)?.scrollIntoView({ behavior: "smooth", block: "start" });
	};

	const renderPreview = (id, device) => {
		switch (id) {
			case "hero":
				return (
					<div>
						<HeroPreview home={effective} imageUrl={imageUrl} device={device} />
						{device !== "desktop" && (
							<p className="px-4 py-2 text-center text-xs text-slate-500">En celular y tableta la imagen del hero no se muestra; solo aparece en pantallas grandes.</p>
						)}
					</div>
				);
			case "topics":
				return <div className={device === "mobile" ? "p-4" : ""}><TopicsPreview home={effective} topics={previewTopics} device={device} /></div>;
			case "recommended":
				return <div className={device === "mobile" ? "p-4" : ""}><RecommendedPreview home={effective} articles={recommended} device={device} /></div>;
			case "newsletter":
				return <div className={device === "mobile" ? "p-4" : ""}><NewsletterPreview home={effective} device={device} /></div>;
			case "article":
				return (
					<div className={clsx("space-y-6", device === "mobile" ? "p-4" : "")}>
						<div className="space-y-2">
							<p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Barra lateral del artículo</p>
							<div className={device === "mobile" ? "" : "max-w-sm"}>
								<NavyCardPreview title={effective.sidebar_cta_title} text={effective.sidebar_cta_text} button={effective.sidebar_cta_button} illustration="clipboard" className="min-h-[13rem]" />
							</div>
						</div>
						<div className="space-y-2">
							<p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Final del artículo</p>
							<BottomCtaPreview home={effective} device={device} />
						</div>
					</div>
				);
			default:
				return null;
		}
	};

	const allExpanded = SECTIONS.every((s) => !collapsed[s.id]);

	return (
		<AdminLayout title="Educación en Salud · Home / Banners">
			<form onSubmit={submit} className="space-y-6 pb-24">
				<div className="flex flex-wrap items-end justify-between gap-4">
					<div>
						<Heading>Home / Banners</Heading>
						<Text>Edita el home de Educación en Salud por secciones, en el mismo orden en que aparece en la página pública. Usa “Previsualizar” para ver los cambios antes de guardar.</Text>
					</div>
					<div className="flex flex-wrap gap-2">
						<Button type="button" outline onClick={() => setSplitView((v) => !v)} aria-pressed={splitView}>
							<ViewColumnsIcon />
							{splitView ? "Ocultar vista previa lateral" : "Editor + vista previa"}
						</Button>
						<Button type="button" color="famedic" onClick={() => setFullOpen(true)}>
							<EyeIcon />
							Previsualizar Home completo
						</Button>
						<a href={publicUrl} target="_blank" rel="noopener" className="inline-flex items-center gap-2 rounded-lg border border-zinc-950/10 px-3 py-2 text-sm font-semibold hover:bg-zinc-950/[2.5%] dark:border-white/15 dark:text-white">
							<ArrowTopRightOnSquareIcon className="size-4 text-zinc-500" />
							Abrir página pública ↗
						</a>
					</div>
				</div>

				<BlogTabs current="home" capabilities={capabilities} />

				{savedNotice && !isDirty && (
					<p role="status" className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-medium text-emerald-800">
						<CheckCircleIcon className="size-5" />
						Cambios guardados. Ya se ven en la página pública.
					</p>
				)}
				{Object.keys(errors).length > 0 && (
					<p role="alert" className="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm font-medium text-red-700">
						Revisa los campos marcados en rojo{errorSections.length ? " en: " + errorSections.map((s) => s.title).join(", ") : ""}.
					</p>
				)}

				<div className={clsx("grid gap-6", splitView ? "xl:grid-cols-[13rem_minmax(0,1fr)_minmax(0,1fr)]" : "lg:grid-cols-[14rem_minmax(0,1fr)]")}>
					{/* Índice de secciones */}
					<nav aria-label="Secciones del home" className={clsx("lg:sticky lg:top-6 lg:self-start", splitView ? "hidden xl:block" : "")}>
						<div className="rounded-xl border border-zinc-200 bg-white p-3 dark:border-white/10 dark:bg-zinc-900">
							<p className="px-2 pb-2 text-xs font-semibold uppercase tracking-wide text-zinc-400">Secciones</p>
							<ol className="space-y-1">
								{SECTIONS.map((section, index) => {
									const Icon = section.icon;
									const dirty = isSectionDirty(section);
									const hasError = errorSections.includes(section);
									return (
										<li key={section.id}>
											<button
												type="button"
												onClick={() => goTo(section.id)}
												className={clsx(
													"flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left text-sm transition",
													activeId === section.id ? "bg-blue-50 font-semibold text-[#1D6FE0] dark:bg-white/10" : "text-zinc-600 hover:bg-zinc-50 dark:text-zinc-300 dark:hover:bg-white/5",
												)}
											>
												<span className="flex size-6 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-xs font-semibold text-zinc-500 dark:bg-white/10">{index + 1}</span>
												<Icon className="size-4 shrink-0" />
												<span className="min-w-0 flex-1 truncate">{section.title}</span>
												{hasError ? <span className="size-2 rounded-full bg-red-500" title="Tiene errores" /> : dirty ? <span className="size-2 rounded-full bg-amber-400" title="Cambios sin guardar" /> : null}
											</button>
										</li>
									);
								})}
							</ol>
							<button
								type="button"
								onClick={() => setCollapsed(allExpanded ? Object.fromEntries(SECTIONS.map((s) => [s.id, true])) : {})}
								className="mt-2 w-full rounded-lg px-2 py-1.5 text-left text-xs font-medium text-zinc-500 hover:bg-zinc-50 dark:hover:bg-white/5"
							>
								{allExpanded ? "Contraer todas" : "Expandir todas"}
							</button>
						</div>
					</nav>

					{/* Secciones */}
					<div className="min-w-0 space-y-5">
						{SECTIONS.map((section, index) => {
							const Icon = section.icon;
							const isCollapsed = Boolean(collapsed[section.id]);
							const dirty = isSectionDirty(section);
							const showPreview = Boolean(sectionPreview[section.id]) && !splitView;
							const device = sectionDevice[section.id] || "desktop";
							return (
								<section
									key={section.id}
									id={"seccion-" + section.id}
									className={clsx(
										"scroll-mt-6 overflow-hidden rounded-xl border bg-white shadow-sm dark:bg-zinc-900",
										dirty ? "border-amber-300 dark:border-amber-500/40" : "border-zinc-200 dark:border-white/10",
									)}
								>
									<header className="flex flex-wrap items-center gap-3 border-b border-zinc-100 px-4 py-3 sm:px-5 dark:border-white/10">
										<span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#1D6FE0] dark:bg-white/10">
											<Icon className="size-5" />
										</span>
										<div className="min-w-0 flex-1">
											<div className="flex flex-wrap items-center gap-2">
												<h2 className="text-base font-semibold text-zinc-950 dark:text-white">
													{index + 1}. {section.title}
												</h2>
												{dirty ? (
													<span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Sin guardar</span>
												) : (
													<span className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">Guardado</span>
												)}
											</div>
											<p className="text-sm text-zinc-500">{section.where}</p>
										</div>
										<div className="flex items-center gap-1.5">
											{!splitView && (
												<Button
													type="button"
													outline
													onClick={() => {
														setSectionPreview((p) => ({ ...p, [section.id]: !p[section.id] }));
														setCollapsed((c) => ({ ...c, [section.id]: false }));
													}}
													aria-expanded={showPreview}
												>
													{showPreview ? <EyeSlashIcon /> : <EyeIcon />}
													{showPreview ? "Ocultar vista previa" : "Previsualizar sección"}
												</Button>
											)}
											<button
												type="button"
												onClick={() => setCollapsed((c) => ({ ...c, [section.id]: !isCollapsed }))}
												aria-expanded={!isCollapsed}
												aria-label={(isCollapsed ? "Expandir " : "Contraer ") + section.title}
												className="rounded-lg p-2 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-white/10"
											>
												<ChevronDownIcon className={clsx("size-5 transition-transform", isCollapsed ? "-rotate-90" : "")} />
											</button>
										</div>
									</header>

									{!isCollapsed && (
										<div className="space-y-6 px-4 py-5 sm:px-5">
											{section.groups.map((group) => (
												<div key={group.title} className="space-y-3">
													<div>
														<h3 className="text-sm font-semibold uppercase tracking-wide text-zinc-500">{group.title}</h3>
														{group.help && <p className="text-xs text-zinc-500">{group.help}</p>}
													</div>
													{group.image && (
														<div className="rounded-lg border border-zinc-100 bg-zinc-50/60 p-3 dark:border-white/10 dark:bg-white/5">
															<div className="mb-2 flex items-center gap-1.5 text-sm font-medium text-zinc-900 dark:text-white">
																<PhotoIcon className="size-4 text-zinc-400" />
																Imagen principal (doctora / especialista)
															</div>
															<MediaField
																kind="image"
																label="Imagen del hero"
																crop={{ aspect: "free", maxSize: 1600 }}
																media={data.hero_media}
																config={mediaConfig}
																error={errors.hero_media_id}
																onChange={(media) => setData((current) => ({ ...current, hero_media: media, hero_media_id: media?.id ?? null }))}
															/>
															<Text className="mt-1 !text-xs">Recomendado: foto vertical u horizontal con fondo claro, mínimo 1200 px. Se refleja al instante en la vista previa.</Text>
														</div>
													)}
													<div className="grid gap-4 sm:grid-cols-2">
														{group.fields.map((field) => (
															<Field
																key={field.key}
																field={field}
																value={data[field.key]}
																defaultValue={defaults[field.key]}
																error={errors[field.key]}
																onChange={(v) => setData(field.key, v)}
															/>
														))}
													</div>
													{group.cta && (
														<CtaTargetPicker value={data.article_cta_target} onChange={(target) => setData("article_cta_target", target)} options={ctaOptions} error={errors.article_cta_target} />
													)}
												</div>
											))}

											{section.recommended && (
												<div className="space-y-3">
													<div>
														<h3 className="text-sm font-semibold uppercase tracking-wide text-zinc-500">Artículos que quieres destacar</h3>
														<p className="text-xs text-zinc-500">Elige hasta {maxRecommended} artículos publicados y ordénalos. En el home se muestran los 3 primeros; si dejas espacios, se completan con los más recientes.</p>
													</div>
													<ol className="space-y-2">
														{selected.map((id, i) => (
															<li key={id} className="flex items-center gap-2 rounded-lg border border-zinc-200 p-2 text-sm dark:border-white/10">
																<span className="w-5 text-xs text-zinc-500">{i + 1}.</span>
																<span className="min-w-0 flex-1 truncate">{articleLabel(id)}</span>
																{i < 3 && <span className="rounded-full bg-blue-50 px-2 py-0.5 text-xs text-[#1D6FE0]">Visible</span>}
																<Button plain type="button" onClick={() => moveSelected(i, -1)} disabled={i === 0} aria-label="Subir">
																	<ArrowUpIcon />
																</Button>
																<Button plain type="button" onClick={() => moveSelected(i, 1)} disabled={i === selected.length - 1} aria-label="Bajar">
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
												</div>
											)}

											{showPreview && (
												<div className="space-y-2">
													<div className="flex justify-end">
														<DeviceToggle small device={device} onChange={(d) => setSectionDevice((s) => ({ ...s, [section.id]: d }))} />
													</div>
													<PreviewFrame device={device}>{renderPreview(section.id, device)}</PreviewFrame>
												</div>
											)}
										</div>
									)}
								</section>
							);
						})}
					</div>

					{/* Vista previa lateral */}
					{splitView && (
						<aside className="min-w-0 xl:sticky xl:top-6 xl:self-start">
							<div className="space-y-3 rounded-xl border border-zinc-200 bg-white p-3 dark:border-white/10 dark:bg-zinc-900">
								<div className="flex flex-wrap items-center justify-between gap-2">
									<p className="inline-flex items-center gap-1.5 text-sm font-semibold text-zinc-900 dark:text-white">
										<EyeIcon className="size-4 text-[#1D6FE0]" />
										Vista previa en vivo del home
									</p>
									<DeviceToggle small device={splitDevice} onChange={setSplitDevice} />
								</div>
								<div className="max-h-[calc(100vh-9rem)] overflow-auto rounded-lg bg-slate-50 p-2">
									<ScaledPreview device={splitDevice}>
										<FullHomePreview home={effective} imageUrl={imageUrl} topics={previewTopics} recommended={recommended} device={splitDevice} />
									</ScaledPreview>
								</div>
								<p className="text-xs text-zinc-500">Incluye cambios sin guardar. Los banners de artículos se previsualizan en su sección.</p>
							</div>
						</aside>
					)}
				</div>

				{/* Barra fija de guardado */}
				<div className="sticky bottom-4 z-20">
					<div
						className={clsx(
							"flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 shadow-lg backdrop-blur",
							isDirty ? "border-amber-300 bg-amber-50/95 dark:bg-amber-950/80" : "border-zinc-200 bg-white/95 dark:border-white/10 dark:bg-zinc-900/95",
						)}
					>
						<p className="text-sm font-medium text-zinc-700 dark:text-zinc-200" aria-live="polite">
							{isDirty
								? "Tienes cambios sin guardar en " + dirtySections.length + (dirtySections.length === 1 ? " sección" : " secciones") + (dirtySections.length ? ": " + dirtySections.map((s) => s.title).join(", ") : "") + "."
								: "Todo está guardado."}
						</p>
						<div className="flex gap-2">
							<Button type="button" outline onClick={discard} disabled={!isDirty || processing}>
								<ArrowUturnLeftIcon />
								Descartar cambios
							</Button>
							<Button type="submit" color="famedic" disabled={processing || !isDirty}>
								{processing ? "Guardando…" : "Guardar cambios"}
							</Button>
						</div>
					</div>
				</div>
			</form>

			<Dialog open={fullOpen} onClose={() => setFullOpen(false)} size="5xl">
				<div className="flex flex-wrap items-center justify-between gap-3">
					<div>
						<DialogTitle>Vista previa del Home completo</DialogTitle>
						<p className="text-sm text-zinc-500">Muestra tus cambios actuales, aunque no los hayas guardado. Así lo verán tus visitantes en /educacion-en-salud.</p>
					</div>
					<div className="flex flex-wrap items-center gap-2">
						<DeviceToggle device={fullDevice} onChange={setFullDevice} />
						<a href={publicUrl} target="_blank" rel="noopener" className="inline-flex items-center gap-1.5 rounded-lg border border-zinc-950/10 px-3 py-1.5 text-sm font-semibold hover:bg-zinc-50 dark:border-white/15 dark:text-white">
							Abrir página pública ↗
						</a>
						<Button type="button" plain onClick={() => setFullOpen(false)}>
							Cerrar
						</Button>
					</div>
				</div>
				<DialogBody>
					<div className="max-h-[72vh] overflow-auto rounded-xl bg-slate-100 p-3 dark:bg-zinc-950">
						<div className={clsx("mx-auto bg-white shadow", fullDevice === "mobile" ? "max-w-[390px] rounded-[2rem] border-4 border-zinc-800" : "rounded-lg")}>
							<FullHomePreview home={effective} imageUrl={imageUrl} topics={previewTopics} recommended={recommended} device={fullDevice} />
							<div className={clsx("space-y-3 border-t border-dashed border-slate-200", fullDevice === "mobile" ? "px-4 py-6" : "px-6 py-8")}>
								<p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Además, dentro de cada artículo</p>
								{renderPreview("article", fullDevice)}
							</div>
						</div>
					</div>
				</DialogBody>
			</Dialog>
		</AdminLayout>
	);
}

/** Escala el preview de escritorio para que quepa en la columna lateral. */
function ScaledPreview({ device, children }) {
	const ref = useRef(null);
	const inner = useRef(null);
	const [scale, setScale] = useState(1);
	const [height, setHeight] = useState(null);
	const base = device === "mobile" ? 390 : 1180;

	useEffect(() => {
		const update = () => {
			const width = ref.current?.clientWidth || base;
			const s = Math.min(1, width / base);
			setScale(s);
			setHeight(inner.current ? inner.current.offsetHeight * s : null);
		};
		update();
		const observer = new ResizeObserver(update);
		if (ref.current) observer.observe(ref.current);
		if (inner.current) observer.observe(inner.current);
		return () => observer.disconnect();
	}, [base]);

	return (
		<div ref={ref} className="w-full overflow-hidden" style={{ height: height ?? undefined }}>
			<div ref={inner} style={{ width: base, transform: "scale(" + scale + ")", transformOrigin: "top left" }}>
				{children}
			</div>
		</div>
	);
}
