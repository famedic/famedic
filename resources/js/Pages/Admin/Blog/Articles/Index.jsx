import { useState } from "react";
import { router } from "@inertiajs/react";
import { PlusIcon, MagnifyingGlassIcon, EyeIcon, PencilSquareIcon, ArrowTopRightOnSquareIcon, DocumentDuplicateIcon, TrashIcon, PhotoIcon } from "@heroicons/react/16/solid";
import DeleteConfirmationModal from "@/Components/DeleteConfirmationModal";
import { topicColor } from "@/Components/HealthEducation/HealthIcon";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Input, InputGroup } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/Components/Catalyst/table";
import EmptyListCard from "@/Components/EmptyListCard";
import PaginatedTable from "@/Components/Admin/PaginatedTable";
import BlogTabs from "../Components/BlogTabs";

export default function Index({ articles, filters, categories, statusOptions, capabilities }) {
	const [search, setSearch] = useState(filters.search || "");
	const [deleting, setDeleting] = useState(null);
	const [processing, setProcessing] = useState(false);

	const applyFilters = (patch) => {
		router.get(
			route("admin.blog.articles.index"),
			{ ...filters, search, ...patch },
			{ preserveState: true, preserveScroll: true, replace: true },
		);
	};

	return (
		<AdminLayout title="Educación en Salud · Artículos">
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div>
					<Heading>Artículos de Educación en Salud</Heading>
					<Text>{capabilities.manageAll ? "Administra los artículos que se muestran en la sección pública." : "Tus artículos."}</Text>
				</div>
				{capabilities.create && (
					<Button color="famedic" href={route("admin.blog.articles.create")}>
						<PlusIcon />
						Nuevo artículo
					</Button>
				)}
			</div>

			<BlogTabs current="articles" capabilities={capabilities} />

			<form
				role="search"
				className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_14rem_auto]"
				onSubmit={(e) => {
					e.preventDefault();
					applyFilters({});
				}}
			>
				<InputGroup>
					<MagnifyingGlassIcon />
					<Input type="search" aria-label="Buscar por título" placeholder="Buscar por título" value={search} onChange={(e) => setSearch(e.target.value)} />
				</InputGroup>
				<Select aria-label="Filtrar por estado" value={filters.status} onChange={(e) => applyFilters({ status: e.target.value })}>
					<option value="">Todos los estados</option>
					{statusOptions.map((option) => (
						<option key={option.value} value={option.value}>
							{option.label}
						</option>
					))}
				</Select>
				<Select aria-label="Filtrar por categoría" value={filters.category} onChange={(e) => applyFilters({ category: e.target.value })}>
					<option value="">Todas las categorías</option>
					{categories.map((option) => (
						<option key={option.value} value={option.value}>
							{option.label}
						</option>
					))}
				</Select>
				<Button type="submit" outline>
					Buscar
				</Button>
			</form>

			{articles.data.length === 0 ? (
				<EmptyListCard
					heading={filters.search || filters.status || filters.category ? "Sin resultados" : "Aún no hay artículos"}
					message={filters.search || filters.status || filters.category ? "Prueba con otros filtros." : "Crea el primer artículo del blog."}
				/>
			) : (
				<PaginatedTable paginatedData={articles}>
					<Table striped>
						<TableHead>
							<TableRow>
								<TableHeader>Título</TableHeader>
								<TableHeader>Estado</TableHeader>
								<TableHeader>Categoría</TableHeader>
								<TableHeader>Autor</TableHeader>
								<TableHeader>Actualizado</TableHeader>
								<TableHeader className="text-right">Acciones</TableHeader>
							</TableRow>
						</TableHead>
						<TableBody>
							{articles.data.map((article) => (
								<TableRow key={article.id}>
									<TableCell className="max-w-sm">
										<div className="flex items-center gap-3">
											{article.thumbnail ? (
												<img src={article.thumbnail} alt="" className="h-10 w-14 shrink-0 rounded-md object-cover" />
											) : (
												<span className="flex h-10 w-14 shrink-0 items-center justify-center rounded-md bg-zinc-100 dark:bg-white/5" aria-hidden="true">
													<PhotoIcon className="size-4 text-zinc-400" />
												</span>
											)}
											<div className="min-w-0">
												<span className="block truncate font-medium">{article.title}</span>
												<span className="block truncate text-xs text-zinc-500">/educacion-en-salud/{article.slug}</span>
											</div>
										</div>
									</TableCell>
									<TableCell>
										<Badge color={article.status === "published" ? "lime" : "zinc"}>{article.status_label}</Badge>
										{article.published_label && <span className="block text-xs text-zinc-500">{article.published_label}</span>}
									</TableCell>
									<TableCell>
										{article.category ? (
											<span className={"inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold " + topicColor(article.category_color).pill}>{article.category}</span>
										) : (
											"—"
										)}
									</TableCell>
									<TableCell>{article.author || "—"}</TableCell>
									<TableCell className="text-zinc-500">{article.updated_label}</TableCell>
									<TableCell>
										<div className="flex justify-end gap-1">
											<Button plain href={article.edit_url} aria-label={`Editar ${article.title}`}>
												<PencilSquareIcon />
												Editar
											</Button>
											{capabilities.create && (
												<Button plain type="button" aria-label={`Duplicar ${article.title}`} title="Duplicar" onClick={() => router.post(article.duplicate_url)}>
													<DocumentDuplicateIcon />
												</Button>
											)}
											{article.can_delete && (
												<Button plain type="button" aria-label={`Eliminar ${article.title}`} title="Eliminar" onClick={() => setDeleting(article)}>
													<TrashIcon className="!text-red-600" />
												</Button>
											)}
											<a className="inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm font-semibold text-zinc-700 hover:bg-zinc-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:text-zinc-200 dark:hover:bg-white/5 [&>svg]:size-4 [&>svg]:text-zinc-500" href={article.preview_url} target="_blank" rel="noopener" aria-label={`Vista previa de ${article.title}`}>
												<EyeIcon />
											</a>
											{article.public_url && (
												<a className="inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm font-semibold text-zinc-700 hover:bg-zinc-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:text-zinc-200 dark:hover:bg-white/5 [&>svg]:size-4 [&>svg]:text-zinc-500" href={article.public_url} target="_blank" rel="noopener" aria-label={`Ver ${article.title} en el sitio`}>
													<ArrowTopRightOnSquareIcon />
												</a>
											)}
										</div>
									</TableCell>
								</TableRow>
							))}
						</TableBody>
					</Table>
				</PaginatedTable>
			)}

			<DeleteConfirmationModal
				isOpen={Boolean(deleting)}
				close={() => setDeleting(null)}
				title="Eliminar artículo"
				description={deleting ? `“${deleting.title}” se eliminará de forma permanente.` : ""}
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
