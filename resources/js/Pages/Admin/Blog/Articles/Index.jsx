import { useEffect, useMemo, useRef, useState } from "react";
import { Link, router } from "@inertiajs/react";
import clsx from "clsx";
import {
	PlusIcon,
	MagnifyingGlassIcon,
	EyeIcon,
	PencilSquareIcon,
	ArrowTopRightOnSquareIcon,
	DocumentDuplicateIcon,
	TrashIcon,
	PhotoIcon,
	XMarkIcon,
	Squares2X2Icon,
	ListBulletIcon,
	StarIcon,
	ClockIcon,
	ExclamationTriangleIcon,
	CheckCircleIcon,
	PencilIcon,
	SparklesIcon,
} from "@heroicons/react/16/solid";
import DeleteConfirmationModal from "@/Components/DeleteConfirmationModal";
import { topicColor } from "@/Components/HealthEducation/HealthIcon";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";
import { Input, InputGroup } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import PaginatedTable from "@/Components/Admin/PaginatedTable";
import BlogTabs from "../Components/BlogTabs";

const VIEW_KEY = "famedic.admin.blog.articles.view";

const STATUS_TABS = [
	{ value: "", label: "Todos", countKey: "all" },
	{ value: "published", label: "Publicados", countKey: "published" },
	{ value: "scheduled", label: "Programados", countKey: "scheduled" },
	{ value: "draft", label: "Borradores", countKey: "draft" },
];

const FEATURE_OPTIONS = [
	{ value: "", label: "Todos los artículos" },
	{ value: "recommended", label: "Recomendados en el Home" },
	{ value: "with_cover", label: "Con portada" },
	{ value: "no_cover", label: "Sin imagen de portada" },
	{ value: "no_excerpt", label: "Sin extracto" },
	{ value: "no_category", label: "Sin tema asignado" },
	{ value: "incomplete", label: "Incompletos (portada, tema o extracto)" },
];

const SORT_OPTIONS = [
	{ value: "updated", label: "Actualizados recientemente" },
	{ value: "oldest", label: "Actualizados hace más tiempo" },
	{ value: "created", label: "Creados recientemente" },
	{ value: "published", label: "Publicación más reciente" },
	{ value: "title_asc", label: "Título A–Z" },
	{ value: "title_desc", label: "Título Z–A" },
];

const STATUS_STYLES = {
	published: "bg-lime-100 text-lime-800 ring-lime-600/20 dark:bg-lime-400/10 dark:text-lime-300",
	scheduled: "bg-sky-100 text-sky-800 ring-sky-600/20 dark:bg-sky-400/10 dark:text-sky-300",
	draft: "bg-amber-100 text-amber-800 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-300",
};

const STATUS_LABELS = { published: "Publicado", scheduled: "Programado", draft: "Borrador", live: "Visibles en el sitio" };

const initials = (name) =>
	(name || "")
		.split(/\s+/)
		.filter(Boolean)
		.slice(0, 2)
		.map((part) => part[0]?.toUpperCase())
		.join("") || "?";

function StatusPill({ article }) {
	const key = article.display_status || article.status;
	return (
		<span className={clsx("inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset", STATUS_STYLES[key] || STATUS_STYLES.draft)}>
			<span className="size-1.5 rounded-full bg-current opacity-70" aria-hidden="true" />
			{article.display_status_label || article.status_label}
		</span>
	);
}

function Cover({ article, className }) {
	if (article.thumbnail) {
		return <img src={article.thumbnail} alt="" loading="lazy" className={clsx("shrink-0 rounded-lg object-cover ring-1 ring-black/5 dark:ring-white/10", className)} />;
	}
	return (
		<span
			className={clsx(
				"flex shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-zinc-100 to-zinc-200/70 text-zinc-400 ring-1 ring-inset ring-zinc-200 dark:from-white/5 dark:to-white/10 dark:ring-white/10",
				className,
			)}
			title="Sin imagen de portada"
			aria-hidden="true"
		>
			<PhotoIcon className="size-4" />
		</span>
	);
}

function AuthorAvatar({ article, size = "size-6" }) {
	if (article.author_photo) {
		return <img src={article.author_photo} alt="" loading="lazy" className={clsx(size, "shrink-0 rounded-full object-cover")} />;
	}
	return (
		<span className={clsx(size, "inline-flex shrink-0 items-center justify-center rounded-full bg-famedic-dark/10 text-[10px] font-semibold text-famedic-dark dark:bg-white/10 dark:text-white")} aria-hidden="true">
			{initials(article.author)}
		</span>
	);
}

function ArticleMeta({ article }) {
	return (
		<div className="mt-1.5 flex flex-wrap items-center gap-1.5">
			{article.category ? (
				<span className={"inline-flex max-w-full truncate rounded-full px-2 py-0.5 text-[11px] font-semibold " + topicColor(article.category_color).pill}>{article.category}</span>
			) : (
				<span className="inline-flex rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-medium text-zinc-500 dark:bg-white/5">Sin tema</span>
			)}
			{article.is_recommended && (
				<span className="inline-flex items-center gap-0.5 rounded-full bg-violet-100 px-2 py-0.5 text-[11px] font-semibold text-violet-800 dark:bg-violet-400/10 dark:text-violet-300" title="Elegido como recomendado en el Home">
					<StarIcon className="size-3" />
					Recomendado
				</span>
			)}
			{article.reading_minutes ? (
				<span className="inline-flex items-center gap-0.5 text-[11px] text-zinc-500">
					<ClockIcon className="size-3" />
					{article.reading_minutes} min
				</span>
			) : null}
			{(article.missing || []).map((label) => (
				<span key={label} className="inline-flex items-center gap-0.5 rounded-full border border-dashed border-amber-400/70 px-1.5 py-0.5 text-[11px] font-medium text-amber-700 dark:text-amber-300">
					<ExclamationTriangleIcon className="size-3" />
					{label}
				</span>
			))}
		</div>
	);
}

function ArticleTitle({ article }) {
	return (
		<div className="min-w-0">
			<Link
				href={article.edit_url}
				className="line-clamp-2 break-words text-sm font-semibold text-zinc-900 hover:text-famedic-dark hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:text-white"
				title={article.title}
			>
				{article.title}
			</Link>
			<span className="block truncate text-xs text-zinc-500">/educacion-en-salud/{article.slug}</span>
		</div>
	);
}

function DateInfo({ article }) {
	const scheduled = article.display_status === "scheduled";
	return (
		<div className="flex min-w-0 flex-wrap gap-x-2 text-xs text-zinc-500 lg:block">
			{article.published_short && (
				<span className="block truncate">
					{scheduled ? "Prog." : "Pub."} {article.published_short}
				</span>
			)}
			{article.updated_label && <span className="block truncate">Act. {article.updated_label}</span>}
		</div>
	);
}

const iconActionClass =
	"inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:text-zinc-300 dark:hover:bg-white/10 dark:hover:text-white [&>svg]:size-4";

function Actions({ article, capabilities, onDelete }) {
	return (
		<div className="flex items-center justify-start gap-0.5 lg:justify-end">
			<Link href={article.edit_url} className={clsx(iconActionClass, "w-auto gap-1 px-2 text-sm font-semibold")} aria-label={"Editar " + article.title} title="Editar">
				<PencilSquareIcon />
				<span className="lg:hidden xl:inline">Editar</span>
			</Link>
			<a href={article.preview_url} target="_blank" rel="noopener" className={iconActionClass} aria-label={"Vista previa de " + article.title} title="Vista previa">
				<EyeIcon />
			</a>
			{article.public_url && (
				<a href={article.public_url} target="_blank" rel="noopener" className={iconActionClass} aria-label={"Ver " + article.title + " en el sitio"} title="Ver en el sitio público">
					<ArrowTopRightOnSquareIcon />
				</a>
			)}
			{capabilities.create && (
				<button type="button" className={iconActionClass} aria-label={"Duplicar " + article.title} title="Duplicar como borrador" onClick={() => router.post(article.duplicate_url)}>
					<DocumentDuplicateIcon />
				</button>
			)}
			{article.can_delete && (
				<button type="button" className={clsx(iconActionClass, "hover:bg-red-50 dark:hover:bg-red-500/10")} aria-label={"Eliminar " + article.title} title="Eliminar" onClick={() => onDelete(article)}>
					<TrashIcon className="!text-red-600" />
				</button>
			)}
		</div>
	);
}

function ListRow({ article, capabilities, onDelete, showAuthor }) {
	return (
		<li
			className={clsx(
				"grid grid-cols-1 gap-3 px-4 py-3 transition hover:bg-zinc-50/80 md:grid-cols-[minmax(0,1fr)_auto] md:items-center dark:hover:bg-white/[0.03]",
				showAuthor ? "lg:grid-cols-[minmax(0,1fr)_10.5rem_9.5rem_auto]" : "lg:grid-cols-[minmax(0,1fr)_9.5rem_auto]",
			)}
		>
			<div className="flex min-w-0 items-start gap-3">
				<Cover article={article} className="h-12 w-16" />
				<div className="min-w-0 flex-1">
					<ArticleTitle article={article} />
					<ArticleMeta article={article} />
					<div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 lg:hidden">
						<StatusPill article={article} />
						{showAuthor && article.author && (
							<span className="inline-flex min-w-0 items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-300">
								<AuthorAvatar article={article} size="size-5" />
								<span className="truncate">{article.author}</span>
							</span>
						)}
						<DateInfo article={article} />
					</div>
				</div>
			</div>

			{showAuthor && (
				<div className="hidden min-w-0 items-center gap-2 lg:flex">
					<AuthorAvatar article={article} />
					<span className="truncate text-sm text-zinc-700 dark:text-zinc-200" title={article.author || ""}>
						{article.author || "Sin autor"}
					</span>
				</div>
			)}

			<div className="hidden min-w-0 flex-col items-start gap-1 lg:flex">
				<StatusPill article={article} />
				<DateInfo article={article} />
			</div>

			<Actions article={article} capabilities={capabilities} onDelete={onDelete} />
		</li>
	);
}

function GridCard({ article, capabilities, onDelete, showAuthor }) {
	return (
		<li className="flex min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm transition hover:shadow-md dark:border-white/10 dark:bg-zinc-900">
			<Link href={article.edit_url} className="relative block aspect-[16/9] w-full overflow-hidden bg-zinc-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:bg-white/5" aria-label={"Editar " + article.title}>
				{article.thumbnail ? (
					<img src={article.thumbnail} alt="" loading="lazy" className="size-full object-cover transition duration-300 hover:scale-[1.02]" />
				) : (
					<span className="flex size-full flex-col items-center justify-center gap-1 text-zinc-400">
						<PhotoIcon className="size-7" />
						<span className="text-xs">Sin portada</span>
					</span>
				)}
				<span className="absolute left-2 top-2">
					<StatusPill article={article} />
				</span>
			</Link>
			<div className="flex flex-1 flex-col gap-2 p-3">
				<ArticleTitle article={article} />
				<ArticleMeta article={article} />
				<div className="mt-auto flex flex-wrap items-center justify-between gap-2 pt-2">
					{showAuthor ? (
						<span className="inline-flex min-w-0 items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-300">
							<AuthorAvatar article={article} size="size-5" />
							<span className="truncate">{article.author || "Sin autor"}</span>
						</span>
					) : (
						<span />
					)}
					<DateInfo article={article} />
				</div>
				<div className="flex justify-end border-t border-zinc-100 pt-2 dark:border-white/5">
					<Actions article={article} capabilities={capabilities} onDelete={onDelete} />
				</div>
			</div>
		</li>
	);
}

const SUMMARY_TONES = {
	zinc: "bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300",
	lime: "bg-lime-100 text-lime-700 dark:bg-lime-400/10 dark:text-lime-300",
	amber: "bg-amber-100 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300",
	violet: "bg-violet-100 text-violet-700 dark:bg-violet-400/10 dark:text-violet-300",
	orange: "bg-orange-100 text-orange-700 dark:bg-orange-400/10 dark:text-orange-300",
};

function SummaryCard({ icon: Icon, label, value, hint, active, onClick, tone }) {
	return (
		<button
			type="button"
			onClick={onClick}
			aria-pressed={active}
			className={clsx(
				"flex min-w-0 items-center gap-3 rounded-xl border bg-white px-3 py-2.5 text-left shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:bg-zinc-900",
				active ? "border-famedic-dark ring-1 ring-famedic-dark dark:border-white dark:ring-white" : "border-zinc-200 hover:border-zinc-300 hover:bg-zinc-50 dark:border-white/10 dark:hover:bg-white/5",
			)}
		>
			<span className={clsx("flex size-9 shrink-0 items-center justify-center rounded-lg", SUMMARY_TONES[tone] || SUMMARY_TONES.zinc)}>
				<Icon className="size-5" />
			</span>
			<span className="min-w-0">
				<span className="block text-lg font-semibold leading-tight text-zinc-900 dark:text-white">{value}</span>
				<span className="block truncate text-xs font-medium text-zinc-600 dark:text-zinc-300">{label}</span>
				{hint && <span className="block truncate text-[11px] text-zinc-400">{hint}</span>}
			</span>
		</button>
	);
}

export default function Index({ articles, filters, categories, authors = [], statusCounts = {}, summary = {}, totalInScope = 0, capabilities }) {
	const [search, setSearch] = useState(filters.search || "");
	const [deleting, setDeleting] = useState(null);
	const [processing, setProcessing] = useState(false);
	const [view, setView] = useState("list");
	const debounceRef = useRef(null);
	const lastSentSearch = useRef(filters.search || "");

	useEffect(() => {
		try {
			const saved = window.localStorage.getItem(VIEW_KEY);
			if (saved === "grid" || saved === "list") setView(saved);
		} catch {
			// localStorage no disponible: se usa la vista de lista.
		}
	}, []);

	useEffect(() => {
		if ((filters.search || "") !== lastSentSearch.current) {
			lastSentSearch.current = filters.search || "";
			setSearch(filters.search || "");
		}
	}, [filters.search]);

	useEffect(() => () => debounceRef.current && clearTimeout(debounceRef.current), []);

	const changeView = (next) => {
		setView(next);
		try {
			window.localStorage.setItem(VIEW_KEY, next);
		} catch {
			// Ignorar si no se puede guardar la preferencia.
		}
	};

	const cleanParams = (params) =>
		Object.fromEntries(
			Object.entries(params).filter(([key, value]) => value !== "" && value !== null && value !== undefined && !(key === "sort" && value === "updated")),
		);

	const applyFilters = (patch = {}, searchValue) => {
		const nextSearch = (searchValue !== undefined ? searchValue : search).trim();
		lastSentSearch.current = nextSearch;
		router.get(route("admin.blog.articles.index"), cleanParams({ ...filters, ...patch, search: nextSearch }), {
			preserveState: true,
			preserveScroll: true,
			replace: true,
		});
	};

	const onSearchChange = (value) => {
		setSearch(value);
		if (debounceRef.current) clearTimeout(debounceRef.current);
		debounceRef.current = setTimeout(() => applyFilters({}, value), 400);
	};

	const clearSearch = () => {
		if (debounceRef.current) clearTimeout(debounceRef.current);
		setSearch("");
		applyFilters({}, "");
	};

	const clearAll = () => {
		if (debounceRef.current) clearTimeout(debounceRef.current);
		setSearch("");
		lastSentSearch.current = "";
		router.get(route("admin.blog.articles.index"), {}, { preserveState: true, preserveScroll: true, replace: true });
	};

	const removeChip = (key) => {
		if (key === "search") return clearSearch();
		applyFilters({ [key]: key === "sort" ? "updated" : "" });
	};

	const categoryLabel = useMemo(() => categories.find((c) => c.value === String(filters.category))?.label, [categories, filters.category]);
	const authorLabel = useMemo(() => authors.find((a) => a.value === String(filters.author))?.label, [authors, filters.author]);

	const activeChips = [
		filters.search ? { key: "search", label: "Búsqueda: “" + filters.search + "”" } : null,
		filters.status ? { key: "status", label: "Estado: " + (STATUS_LABELS[filters.status] || filters.status) } : null,
		filters.category ? { key: "category", label: "Tema: " + (categoryLabel || filters.category) } : null,
		filters.author ? { key: "author", label: "Autor: " + (authorLabel || filters.author) } : null,
		filters.feature ? { key: "feature", label: FEATURE_OPTIONS.find((o) => o.value === filters.feature)?.label || filters.feature } : null,
		filters.sort && filters.sort !== "updated" ? { key: "sort", label: "Orden: " + (SORT_OPTIONS.find((o) => o.value === filters.sort)?.label || filters.sort) } : null,
	].filter(Boolean);

	const hasFilters = activeChips.some((chip) => chip.key !== "sort");
	const scopeTotal = summary.total ?? totalInScope ?? 0;
	const hasAnyArticles = scopeTotal > 0 || articles.total > 0;
	const showAuthor = Boolean(capabilities.manageAll) && authors.length > 0;
	const filteredTotal = articles.total ?? articles.data.length;
	const plural = (n, one, many) => n + " " + (n === 1 ? one : many);

	const summaryCards = [
		{ key: "total", icon: ListBulletIcon, label: "Total", value: scopeTotal, tone: "zinc", active: !filters.status && !filters.feature, onClick: () => applyFilters({ status: "", feature: "" }) },
		{
			key: "published",
			icon: CheckCircleIcon,
			label: "Publicados",
			value: summary.published ?? 0,
			hint: summary.scheduled ? plural(summary.scheduled, "programado", "programados") : null,
			tone: "lime",
			active: filters.status === "published",
			onClick: () => applyFilters({ status: filters.status === "published" ? "" : "published" }),
		},
		{ key: "draft", icon: PencilIcon, label: "Borradores", value: summary.draft ?? 0, tone: "amber", active: filters.status === "draft", onClick: () => applyFilters({ status: filters.status === "draft" ? "" : "draft" }) },
		{
			key: "recommended",
			icon: SparklesIcon,
			label: "Recomendados",
			value: summary.recommended ?? 0,
			hint: "En el Home",
			tone: "violet",
			active: filters.feature === "recommended",
			onClick: () => applyFilters({ feature: filters.feature === "recommended" ? "" : "recommended" }),
		},
		{
			key: "no_cover",
			icon: PhotoIcon,
			label: "Sin portada",
			value: summary.no_cover ?? 0,
			hint: summary.incomplete ? plural(summary.incomplete, "incompleto", "incompletos") : null,
			tone: "orange",
			active: filters.feature === "no_cover",
			onClick: () => applyFilters({ feature: filters.feature === "no_cover" ? "" : "no_cover" }),
		},
	];

	const headerCols = showAuthor ? "lg:grid-cols-[minmax(0,1fr)_10.5rem_9.5rem_auto]" : "lg:grid-cols-[minmax(0,1fr)_9.5rem_auto]";

	return (
		<AdminLayout title="Educación en Salud · Artículos">
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div className="min-w-0">
					<div className="flex flex-wrap items-center gap-2">
						<Heading>Artículos de Educación en Salud</Heading>
						<span className="inline-flex rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-semibold text-zinc-600 dark:bg-white/10 dark:text-zinc-300">{plural(scopeTotal, "artículo", "artículos")}</span>
					</div>
					<Text>{capabilities.manageAll ? "Administra, filtra y revisa los artículos que se muestran en la sección pública." : "Administra y revisa tus artículos."}</Text>
				</div>
				{capabilities.create && (
					<Button color="famedic" href={route("admin.blog.articles.create")}>
						<PlusIcon />
						Nuevo artículo
					</Button>
				)}
			</div>

			<BlogTabs current="articles" capabilities={capabilities} />

			{hasAnyArticles && (
				<div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5" aria-label="Resumen de artículos">
					{summaryCards.map(({ key, ...card }) => (
						<SummaryCard key={key} {...card} />
					))}
				</div>
			)}

			<section className="min-w-0 overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-white/10 dark:bg-zinc-900" aria-label="Listado de artículos">
				<div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 px-3 pt-2 dark:border-white/10">
					<div role="tablist" aria-label="Filtrar por estado" className="flex flex-wrap gap-1">
						{STATUS_TABS.map((tab) => {
							const active = (filters.status || "") === tab.value || (tab.value === "published" && filters.status === "live");
							const count = statusCounts[tab.countKey];
							return (
								<button
									key={tab.value || "all"}
									type="button"
									role="tab"
									aria-selected={active}
									onClick={() => applyFilters({ status: tab.value })}
									className={clsx(
										"-mb-px inline-flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light",
										active ? "border-famedic-dark text-famedic-dark dark:border-white dark:text-white" : "border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-700 dark:hover:text-zinc-200",
									)}
								>
									{tab.label}
									{typeof count === "number" && (
										<span
											className={clsx(
												"rounded-full px-1.5 py-0.5 text-[11px] font-semibold",
												active ? "bg-famedic-dark/10 text-famedic-dark dark:bg-white/15 dark:text-white" : "bg-zinc-100 text-zinc-500 dark:bg-white/10",
											)}
										>
											{count}
										</span>
									)}
								</button>
							);
						})}
					</div>

					<div className="mb-2 inline-flex rounded-lg border border-zinc-200 p-0.5 dark:border-white/10" role="group" aria-label="Cambiar vista">
						{[
							{ value: "list", label: "Vista de lista", icon: ListBulletIcon },
							{ value: "grid", label: "Vista de tarjetas", icon: Squares2X2Icon },
						].map((option) => (
							<button
								key={option.value}
								type="button"
								onClick={() => changeView(option.value)}
								aria-pressed={view === option.value}
								aria-label={option.label}
								title={option.label}
								className={clsx(
									"inline-flex size-7 items-center justify-center rounded-md transition focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light",
									view === option.value ? "bg-zinc-900 text-white dark:bg-white dark:text-zinc-900" : "text-zinc-500 hover:bg-zinc-100 dark:hover:bg-white/10",
								)}
							>
								<option.icon className="size-4" />
							</button>
						))}
					</div>
				</div>

				<form
					role="search"
					className={clsx(
						"grid grid-cols-1 gap-2 p-3 sm:grid-cols-2",
						showAuthor ? "lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)]" : "lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)]",
					)}
					onSubmit={(e) => {
						e.preventDefault();
						if (debounceRef.current) clearTimeout(debounceRef.current);
						applyFilters({});
					}}
				>
					<div className="relative min-w-0 sm:col-span-2 lg:col-span-1">
						<InputGroup>
							<MagnifyingGlassIcon />
							<Input
								type="search"
								aria-label="Buscar por título, slug o extracto"
								placeholder="Buscar por título, slug o extracto…"
								value={search}
								onChange={(e) => onSearchChange(e.target.value)}
							/>
						</InputGroup>
						{search && (
							<button
								type="button"
								onClick={clearSearch}
								aria-label="Limpiar búsqueda"
								title="Limpiar búsqueda"
								className="absolute right-2 top-1/2 z-10 inline-flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:hover:bg-white/10"
							>
								<XMarkIcon className="size-4" />
							</button>
						)}
					</div>
					<Select aria-label="Filtrar por tema" value={filters.category || ""} onChange={(e) => applyFilters({ category: e.target.value })} className="min-w-0">
						<option value="">Todos los temas</option>
						{categories.map((option) => (
							<option key={option.value} value={option.value}>
								{option.label}
							</option>
						))}
					</Select>
					{showAuthor && (
						<Select aria-label="Filtrar por autor" value={filters.author || ""} onChange={(e) => applyFilters({ author: e.target.value })} className="min-w-0">
							<option value="">Todos los autores</option>
							{authors.map((option) => (
								<option key={option.value} value={option.value}>
									{option.label}
								</option>
							))}
						</Select>
					)}
					<Select aria-label="Filtrar por tipo" value={filters.feature || ""} onChange={(e) => applyFilters({ feature: e.target.value })} className="min-w-0">
						{FEATURE_OPTIONS.map((option) => (
							<option key={option.value} value={option.value}>
								{option.label}
							</option>
						))}
					</Select>
					<Select aria-label="Ordenar por" value={filters.sort || "updated"} onChange={(e) => applyFilters({ sort: e.target.value })} className="min-w-0">
						{SORT_OPTIONS.map((option) => (
							<option key={option.value} value={option.value}>
								{option.label}
							</option>
						))}
					</Select>
				</form>

				<div className="flex flex-wrap items-center gap-2 border-t border-zinc-100 px-3 py-2 dark:border-white/5">
					<p className="text-xs text-zinc-500" aria-live="polite">
						Mostrando <span className="font-semibold text-zinc-700 dark:text-zinc-200">{filteredTotal}</span> de {scopeTotal} artículos
						{articles.total > 0 && articles.from ? " · " + articles.from + "–" + articles.to : ""}
					</p>
					{activeChips.length > 0 && (
						<span className="text-zinc-300" aria-hidden="true">
							|
						</span>
					)}
					{activeChips.map((chip) => (
						<span key={chip.key} className="inline-flex max-w-full items-center gap-1 rounded-full bg-zinc-100 py-0.5 pl-2.5 pr-1 text-xs font-medium text-zinc-700 dark:bg-white/10 dark:text-zinc-200">
							<span className="truncate">{chip.label}</span>
							<button
								type="button"
								onClick={() => removeChip(chip.key)}
								aria-label={"Quitar filtro " + chip.label}
								className="inline-flex size-4 shrink-0 items-center justify-center rounded-full text-zinc-500 hover:bg-zinc-200 hover:text-zinc-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:hover:bg-white/20"
							>
								<XMarkIcon className="size-3" />
							</button>
						</span>
					))}
					{activeChips.length > 0 && (
						<button type="button" onClick={clearAll} className="text-xs font-semibold text-famedic-dark hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:text-white">
							Limpiar filtros
						</button>
					)}
				</div>

				{articles.data.length === 0 ? (
					<div className="flex flex-col items-center justify-center gap-3 border-t border-zinc-100 px-6 py-14 text-center dark:border-white/5">
						<span className="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400 dark:bg-white/5">
							{hasFilters ? <MagnifyingGlassIcon className="size-6" /> : <PencilSquareIcon className="size-6" />}
						</span>
						<div>
							<h3 className="text-base font-semibold text-zinc-900 dark:text-white">{hasFilters ? "No hay artículos con estos filtros" : "Aún no hay artículos"}</h3>
							<p className="mt-1 text-sm text-zinc-500">{hasFilters ? "Prueba con otras palabras o quita algún filtro." : "Crea el primer artículo de Educación en Salud."}</p>
						</div>
						{hasFilters ? (
							<Button outline type="button" onClick={clearAll}>
								Limpiar filtros
							</Button>
						) : (
							capabilities.create && (
								<Button color="famedic" href={route("admin.blog.articles.create")}>
									<PlusIcon />
									Crear primer artículo
								</Button>
							)
						)}
					</div>
				) : view === "grid" ? (
					<div className="border-t border-zinc-100 p-3 dark:border-white/5">
						<PaginatedTable paginatedData={articles}>
							<ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
								{articles.data.map((article) => (
									<GridCard key={article.id} article={article} capabilities={capabilities} onDelete={setDeleting} showAuthor={showAuthor} />
								))}
							</ul>
						</PaginatedTable>
					</div>
				) : (
					<div className="border-t border-zinc-100 px-0 pb-3 dark:border-white/5">
						<div className={clsx("hidden gap-3 border-b border-zinc-100 bg-zinc-50/70 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-zinc-500 lg:grid dark:border-white/5 dark:bg-white/[0.02]", headerCols)}>
							<span>Artículo</span>
							{showAuthor && <span>Autor</span>}
							<span>Estado y fecha</span>
							<span className="min-w-[8rem] text-right">Acciones</span>
						</div>
						<div className="px-0">
							<PaginatedTable paginatedData={articles}>
								<ul className="divide-y divide-zinc-100 dark:divide-white/5">
									{articles.data.map((article) => (
										<ListRow key={article.id} article={article} capabilities={capabilities} onDelete={setDeleting} showAuthor={showAuthor} />
									))}
								</ul>
							</PaginatedTable>
						</div>
					</div>
				)}
			</section>

			<DeleteConfirmationModal
				isOpen={Boolean(deleting)}
				close={() => setDeleting(null)}
				title="Eliminar artículo"
				description={deleting ? "“" + deleting.title + "” se eliminará de forma permanente." : ""}
				processing={processing}
				destroy={() => {
					setProcessing(true);
					router.delete(route("admin.blog.articles.destroy", deleting.id), {
						preserveScroll: true,
						onFinish: () => {
							setProcessing(false);
							setDeleting(null);
						},
					});
				}}
			/>
		</AdminLayout>
	);
}
