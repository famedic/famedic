import { useState } from "react";
import { Link, router, useForm } from "@inertiajs/react";
import clsx from "clsx";
import {
	ArrowTopRightOnSquareIcon,
	CheckCircleIcon,
	ChevronDownIcon,
	ChevronUpIcon,
	Cog6ToothIcon,
	EyeSlashIcon,
	MagnifyingGlassIcon,
	NoSymbolIcon,
	TrashIcon,
	XMarkIcon,
} from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Input, InputGroup } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import EmptyListCard from "@/Components/EmptyListCard";
import DeleteConfirmationModal from "@/Components/DeleteConfirmationModal";
import BlogTabs from "../Components/BlogTabs";

const STATUS_TABS = [
	{ key: "pending", label: "Pendientes" },
	{ key: "approved", label: "Aprobados" },
	{ key: "hidden", label: "Ocultos" },
	{ key: "spam", label: "Spam" },
	{ key: "all", label: "Todos" },
];

const STATUS_META = {
	pending: { label: "Pendiente", color: "amber" },
	approved: { label: "Aprobado", color: "emerald" },
	hidden: { label: "Oculto", color: "zinc" },
	spam: { label: "Spam", color: "red" },
};

const SETTING_ITEMS = [
	{
		key: "comments_enabled",
		title: "Activar comentarios",
		description: "Permite que los lectores envíen nuevos comentarios en los artículos.",
	},
	{
		key: "comments_visible",
		title: "Mostrar comentarios en los artículos",
		description: "Si lo desactivas, se ocultan todos los comentarios (incluso los aprobados) sin borrarlos.",
	},
	{
		key: "comments_allow_visitors",
		title: "Permitir comentarios de visitantes",
		description: "Si lo desactivas, solo usuarios con sesión iniciada en Famedic podrán comentar.",
	},
	{
		key: "comments_require_moderation",
		title: "Moderación previa obligatoria",
		description: "Los comentarios nuevos quedan en Pendientes hasta que un administrador los apruebe.",
	},
	{
		key: "reactions_enabled",
		title: "Activar reacciones en los artículos",
		description: "Muestra los botones rápidos de reacción (Útil, Me sirvió, Aprendí algo, Quiero agendar).",
	},
];

export default function Index({ settings, comments, counts, articles = [], filters, capabilities }) {
	const [settingsOpen, setSettingsOpen] = useState(true);
	const [search, setSearch] = useState(filters.search || "");
	const [deleting, setDeleting] = useState(null);
	const [deletingBusy, setDeletingBusy] = useState(false);

	const settingsForm = useForm({
		comments_enabled: Boolean(settings.comments_enabled),
		comments_visible: Boolean(settings.comments_visible),
		comments_allow_visitors: Boolean(settings.comments_allow_visitors),
		comments_require_moderation: Boolean(settings.comments_require_moderation),
		reactions_enabled: Boolean(settings.reactions_enabled),
	});

	const saveSettings = (event) => {
		event.preventDefault();
		settingsForm.put(route("admin.blog.comments.settings.update"), {
			preserveScroll: true,
		});
	};

	const applyFilters = (patch) => {
		const next = {
			status: filters.status || "all",
			search,
			article_id: filters.article_id || "",
			...patch,
		};
		if (next.status === "all") delete next.status;
		if (!next.search) delete next.search;
		if (!next.article_id) delete next.article_id;

		router.get(route("admin.blog.comments.index"), next, {
			preserveState: true,
			preserveScroll: true,
			replace: true,
		});
	};

	const updateStatus = (comment, status) => {
		router.patch(
			route("admin.blog.comments.update", comment.id),
			{ status },
			{ preserveScroll: true },
		);
	};

	const destroyComment = () => {
		if (!deleting) return;
		setDeletingBusy(true);
		router.delete(route("admin.blog.comments.destroy", deleting.id), {
			preserveScroll: true,
			onFinish: () => {
				setDeletingBusy(false);
				setDeleting(null);
			},
		});
	};

	const hasFilters = Boolean(filters.search || filters.article_id || (filters.status && filters.status !== "all"));

	return (
		<AdminLayout title="Comentarios y reacciones · Educación en Salud">
			<div className="space-y-6">
				<div className="flex flex-wrap items-start justify-between gap-4">
					<div>
						<Heading>Comentarios y reacciones</Heading>
						<Text className="mt-1">
							Configura cómo participan los lectores y modera los comentarios de Educación en Salud.
						</Text>
					</div>
				</div>

				<BlogTabs current="comments" capabilities={capabilities} />

				<section className="rounded-2xl border border-zinc-200 bg-white shadow-xs dark:border-white/10 dark:bg-zinc-900">
					<button
						type="button"
						onClick={() => setSettingsOpen((prev) => !prev)}
						className="flex w-full items-center justify-between gap-4 px-5 py-4 text-left"
					>
						<div className="flex items-center gap-2.5">
							<span className="flex size-8 items-center justify-center rounded-lg bg-blue-50 text-famedic-dark dark:bg-white/10 dark:text-white">
								<Cog6ToothIcon className="size-4" />
							</span>
							<div>
								<h2 className="text-sm font-semibold text-zinc-900 dark:text-white">
									Configuración de comentarios y reacciones
								</h2>
								<p className="text-xs text-zinc-500">
									Aplica por defecto a todos los artículos que usen la configuración global.
								</p>
							</div>
						</div>
						<span className="inline-flex items-center gap-1 text-xs font-medium text-zinc-500">
							{settingsOpen ? "Ocultar" : "Mostrar"}
							{settingsOpen ? <ChevronUpIcon className="size-4" /> : <ChevronDownIcon className="size-4" />}
						</span>
					</button>

					{settingsOpen && (
						<form onSubmit={saveSettings} className="border-t border-zinc-200 px-5 py-5 dark:border-white/10">
							<div className="grid gap-4 md:grid-cols-2">
								{SETTING_ITEMS.map((item) => {
									const checked = Boolean(settingsForm.data[item.key]);
									return (
										<div
											key={item.key}
											className="flex items-start justify-between gap-4 rounded-xl border border-zinc-200/80 bg-zinc-50/60 p-3.5 dark:border-white/10 dark:bg-white/5"
										>
											<div className="min-w-0">
												<p className="text-sm font-medium text-zinc-900 dark:text-white">{item.title}</p>
												<p className="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{item.description}</p>
											</div>
											<button
												type="button"
												role="switch"
												aria-checked={checked}
												aria-label={item.title}
												onClick={() => settingsForm.setData(item.key, !checked)}
												className={clsx(
													"relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light",
													checked ? "bg-famedic-dark" : "bg-zinc-300 dark:bg-zinc-700",
												)}
											>
												<span
													className={clsx(
														"pointer-events-none inline-block size-5 transform rounded-full bg-white shadow transition",
														checked ? "translate-x-5" : "translate-x-0",
													)}
												/>
											</button>
										</div>
									);
								})}
							</div>

							<div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4 dark:border-white/10">
								<p className="text-xs text-zinc-500">
									Cada artículo también puede sobrescribir estos ajustes desde su editor (panel Comunidad).
								</p>
								<Button type="submit" disabled={settingsForm.processing}>
									{settingsForm.processing ? "Guardando..." : "Guardar configuración"}
								</Button>
							</div>
						</form>
					)}
				</section>

				<section className="space-y-4">
					<div className="flex flex-wrap items-center gap-2">
						{STATUS_TABS.map((tab) => {
							const active = (filters.status || "all") === tab.key;
							const count = counts[tab.key] ?? 0;
							return (
								<button
									key={tab.key}
									type="button"
									onClick={() => applyFilters({ status: tab.key })}
									className={clsx(
										"inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-medium transition",
										active
											? "border-famedic-dark bg-famedic-dark text-white"
											: "border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-200",
									)}
								>
									<span>{tab.label}</span>
									<span
										className={clsx(
											"rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums",
											active
												? "bg-white/20 text-white"
												: tab.key === "pending" && count > 0
													? "bg-amber-100 text-amber-800"
													: "bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300",
										)}
									>
										{count}
									</span>
								</button>
							);
						})}
					</div>

					<div className="flex flex-col gap-3 rounded-2xl border border-zinc-200 bg-white p-4 shadow-xs sm:flex-row sm:items-center dark:border-white/10 dark:bg-zinc-900">
						<form
							className="flex-1"
							onSubmit={(e) => {
								e.preventDefault();
								applyFilters({ search });
							}}
						>
							<InputGroup>
								<MagnifyingGlassIcon />
								<Input
									type="search"
									value={search}
									onChange={(e) => setSearch(e.target.value)}
									placeholder="Buscar por autor, correo, texto o artículo..."
								/>
							</InputGroup>
						</form>

						<div className="w-full sm:w-64">
							<Select
								aria-label="Filtrar por artículo"
								value={filters.article_id || ""}
								onChange={(e) => applyFilters({ article_id: e.target.value })}
							>
								<option value="">Todos los artículos</option>
								{articles.map((article) => (
									<option key={article.value} value={article.value}>
										{article.label}
									</option>
								))}
							</Select>
						</div>

						{hasFilters && (
							<Button
								outline
								type="button"
								onClick={() => {
									setSearch("");
									applyFilters({ status: "all", search: "", article_id: "" });
								}}
							>
								<XMarkIcon />
								Limpiar
							</Button>
						)}
					</div>

					{comments.data.length === 0 ? (
						<EmptyListCard
							title="Sin comentarios en esta vista"
							description={
								hasFilters
									? "No hay comentarios que coincidan con los filtros actuales."
									: "Cuando los lectores comenten en tus artículos aparecerán aquí para moderarlos."
							}
						/>
					) : (
						<div className="space-y-3">
							{comments.data.map((comment) => {
								const meta = STATUS_META[comment.status] || { label: comment.status, color: "zinc" };
								return (
									<article
										key={comment.id}
										className="rounded-2xl border border-zinc-200 bg-white p-4 shadow-xs transition hover:border-zinc-300 sm:p-5 dark:border-white/10 dark:bg-zinc-900"
									>
										<div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
											<div className="min-w-0 space-y-1">
												<div className="flex flex-wrap items-center gap-2">
													<span className="font-semibold text-zinc-900 dark:text-white">{comment.author_name}</span>
													<Badge color={comment.is_verified_user ? "sky" : "zinc"}>
														{comment.is_verified_user ? "Usuario Famedic" : "Visitante"}
													</Badge>
													<Badge color={meta.color}>{meta.label}</Badge>
													{comment.created_at && <span className="text-xs text-zinc-400">{comment.created_at}</span>}
												</div>

												{comment.author_email && (
													<p className="text-xs text-zinc-500">{comment.author_email}</p>
												)}

												{comment.article && (
													<div className="flex flex-wrap items-center gap-2 text-xs text-zinc-500">
														<span>En:</span>
														<Link
															href={comment.article.edit_url}
															className="font-medium text-famedic-dark hover:underline dark:text-blue-300"
														>
															{comment.article.title}
														</Link>
														<a
															href={comment.article.public_url}
															target="_blank"
															rel="noopener noreferrer"
															className="inline-flex items-center gap-1 text-zinc-400 hover:text-zinc-700"
														>
															Ver artículo
															<ArrowTopRightOnSquareIcon className="size-3.5" />
														</a>
													</div>
												)}
											</div>

											<div className="flex flex-wrap items-center gap-1.5 shrink-0">
												{comment.status !== "approved" && (
													<Button
														type="button"
														color="emerald"
														onClick={() => updateStatus(comment, "approved")}
													>
														<CheckCircleIcon />
														Aprobar
													</Button>
												)}
												{comment.status !== "hidden" && (
													<Button
														type="button"
														outline
														onClick={() => updateStatus(comment, "hidden")}
													>
														<EyeSlashIcon />
														Ocultar
													</Button>
												)}
												{comment.status !== "spam" && (
													<Button
														type="button"
														outline
														onClick={() => updateStatus(comment, "spam")}
													>
														<NoSymbolIcon />
														Spam
													</Button>
												)}
												<Button
													type="button"
													plain
													className="text-red-600 hover:text-red-700"
													onClick={() => setDeleting(comment)}
												>
													<TrashIcon />
													Eliminar
												</Button>
											</div>
										</div>

										<p className="mt-3 whitespace-pre-line break-words rounded-xl bg-zinc-50 px-3.5 py-3 text-sm leading-relaxed text-zinc-700 dark:bg-white/5 dark:text-zinc-200">
											{comment.body}
										</p>

										{comment.moderated_at && (
											<p className="mt-2 text-xs text-zinc-400">
												Última moderación: {comment.moderated_at}
												{comment.moderator_name ? " por " + comment.moderator_name : ""}
											</p>
										)}
									</article>
								);
							})}
						</div>
					)}

					{comments.last_page > 1 && (
						<nav aria-label="Paginación de comentarios" className="flex flex-wrap items-center justify-between gap-3 pt-2">
							<p className="text-xs text-zinc-500">
								Mostrando {comments.from}–{comments.to} de {comments.total} comentarios
							</p>
							<div className="flex flex-wrap gap-1">
								{comments.links.map((link, idx) =>
									link.url ? (
										<Link
											key={idx}
											href={link.url}
											preserveScroll
											className={clsx(
												"rounded-lg border px-3 py-1.5 text-xs font-medium",
												link.active
													? "border-famedic-dark bg-famedic-dark text-white"
													: "border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50",
											)}
											dangerouslySetInnerHTML={{ __html: link.label }}
										/>
									) : (
										<span
											key={idx}
											className="rounded-lg border border-zinc-100 px-3 py-1.5 text-xs text-zinc-400"
											dangerouslySetInnerHTML={{ __html: link.label }}
										/>
									),
								)}
							</div>
						</nav>
					)}
				</section>
			</div>

			<DeleteConfirmationModal
				isOpen={Boolean(deleting)}
				close={() => setDeleting(null)}
				title="Eliminar comentario"
				description={
					deleting
						? '¿Seguro que deseas eliminar definitivamente el comentario de "' + deleting.author_name + '"? Esta acción no se puede deshacer.'
						: ""
				}
				processing={deletingBusy}
				destroy={destroyComment}
			/>
		</AdminLayout>
	);
}
