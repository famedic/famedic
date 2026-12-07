import { useState } from "react";
import { router } from "@inertiajs/react";
import { PlusIcon, MagnifyingGlassIcon, EyeIcon, PencilSquareIcon, ArrowTopRightOnSquareIcon } from "@heroicons/react/16/solid";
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

	const applyFilters = (patch) => {
		router.get(
			route("admin.blog.articles.index"),
			{ ...filters, search, ...patch },
			{ preserveState: true, preserveScroll: true, replace: true },
		);
	};

	return (
		<AdminLayout title="Blog · Artículos">
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div>
					<Heading>Blog</Heading>
					<Text>{capabilities.manageAll ? "Todos los artículos del blog." : "Tus artículos."}</Text>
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
									<TableCell className="max-w-xs">
										<span className="block truncate font-medium">{article.title}</span>
										<span className="block truncate text-xs text-zinc-500">/blog/{article.slug}</span>
									</TableCell>
									<TableCell>
										<Badge color={article.status === "published" ? "lime" : "zinc"}>{article.status_label}</Badge>
										{article.published_label && <span className="block text-xs text-zinc-500">{article.published_label}</span>}
									</TableCell>
									<TableCell>{article.category || "—"}</TableCell>
									<TableCell>{article.author || "—"}</TableCell>
									<TableCell className="text-zinc-500">{article.updated_label}</TableCell>
									<TableCell>
										<div className="flex justify-end gap-1">
											<Button plain href={article.edit_url} aria-label={`Editar ${article.title}`}>
												<PencilSquareIcon />
												Editar
											</Button>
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
		</AdminLayout>
	);
}
