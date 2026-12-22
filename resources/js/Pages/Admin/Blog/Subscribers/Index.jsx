import { useState } from "react";
import { router } from "@inertiajs/react";
import { ArrowDownTrayIcon, MagnifyingGlassIcon, NoSymbolIcon, ArrowPathIcon, TrashIcon } from "@heroicons/react/16/solid";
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
import DeleteConfirmationModal from "@/Components/DeleteConfirmationModal";
import BlogTabs from "../Components/BlogTabs";

export default function Index({ subscribers, filters, statusOptions, typeOptions = [], counts, exportUrl, capabilities }) {
	const [search, setSearch] = useState(filters.search || "");
	const [deleting, setDeleting] = useState(null);
	const [processing, setProcessing] = useState(false);

	const applyFilters = (patch) => {
		router.get(route("admin.blog.subscribers.index"), { ...filters, search, ...patch }, { preserveState: true, preserveScroll: true, replace: true });
	};

	const setStatus = (subscriber, status) => {
		router.patch(route("admin.blog.subscribers.update", subscriber.id), { status }, { preserveScroll: true });
	};

	const hasFilters = Boolean(filters.search || filters.status || filters.type || filters.from || filters.to);
	const activeType = filters.type || '';

	const typeTabs = [
		{ value: '', label: 'Todos', count: counts.total },
		{ value: 'registered', label: 'Usuarios Famedic', count: counts.registered },
		{ value: 'visitor', label: 'Visitantes', count: counts.visitors },
	];

	return (
		<AdminLayout title="Educación en Salud · Suscriptores del boletín">
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div>
					<Heading>Suscriptores del boletín</Heading>
					<Text>Registros del formulario “Recibe consejos de salud en tu correo”.</Text>
				</div>
				<div className="flex flex-wrap items-center gap-2">
					<Button outline href={route("admin.blog.newsletter-emails.index")}>Plantillas de correo</Button>
					<a href={exportUrl} className="inline-flex items-center gap-2 rounded-lg bg-famedic-dark px-3.5 py-2 text-sm font-semibold text-white hover:opacity-90">
					<ArrowDownTrayIcon className="size-4" />
					Exportar CSV{hasFilters ? " (filtrado)" : ""}
					</a>
				</div>
			</div>

			<BlogTabs current="subscribers" capabilities={capabilities} />

			<dl className="grid gap-3 sm:grid-cols-4">
				{[
					["Total", counts.total],
					["Activos", counts.active],
					["Dados de baja", counts.unsubscribed],
					["Resultado del filtro", counts.filtered],
				].map(([label, value]) => (
					<div key={label} className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
						<dt className="text-xs font-medium uppercase tracking-wide text-zinc-500">{label}</dt>
						<dd className="mt-1 font-poppins text-2xl font-semibold text-famedic-dark dark:text-white">{value}</dd>
					</div>
				))}
			</dl>

			<div className="flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar por tipo de suscriptor">
				<span className="text-sm font-medium text-zinc-600 dark:text-zinc-300">Tipo:</span>
				{typeTabs.map((tab) => {
					const active = activeType === tab.value;
					return (
						<button
							key={tab.value || "all"}
							type="button"
							aria-pressed={active}
							onClick={() => applyFilters({ type: tab.value })}
							className={
								"inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-medium transition " +
								(active
									? "border-famedic-dark bg-famedic-dark text-white"
									: "border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-200")
							}
						>
							{tab.label}
							{typeof tab.count === "number" && (
								<span className={"rounded-full px-1.5 text-xs " + (active ? "bg-white/20" : "bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300")}>{tab.count}</span>
							)}
						</button>
						);
				})}
			</div>

			<form
				role="search"
				className="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_12rem_10rem_10rem_auto]"
				onSubmit={(e) => {
					e.preventDefault();
					applyFilters({});
				}}
			>
				<InputGroup>
					<MagnifyingGlassIcon />
					<Input type="search" aria-label="Buscar por correo o nombre" placeholder="Buscar por correo o nombre" value={search} onChange={(e) => setSearch(e.target.value)} />
				</InputGroup>
				<Select aria-label="Filtrar por estado" value={filters.status} onChange={(e) => applyFilters({ status: e.target.value })}>
					<option value="">Todos los estados</option>
					{statusOptions.map((o) => (
						<option key={o.value} value={o.value}>
							{o.label}
						</option>
					))}
				</Select>
				<Input type="date" aria-label="Desde" title="Desde" value={filters.from} onChange={(e) => applyFilters({ from: e.target.value })} />
				<Input type="date" aria-label="Hasta" title="Hasta" value={filters.to} onChange={(e) => applyFilters({ to: e.target.value })} />
				<div className="flex gap-2">
					<Button type="submit" outline>
						Buscar
					</Button>
					{hasFilters && (
						<Button plain type="button" onClick={() => { setSearch(""); router.get(route("admin.blog.subscribers.index")); }}>
							Limpiar
						</Button>
					)}
				</div>
			</form>

			{subscribers.data.length === 0 ? (
				<EmptyListCard heading={hasFilters ? "Sin resultados" : "Aún no hay suscriptores"} message={hasFilters ? "Prueba con otros filtros." : "Los registros del formulario de boletín aparecerán aquí."} />
			) : (
				<PaginatedTable paginatedData={subscribers}>
					<Table striped>
						<TableHead>
							<TableRow>
								<TableHeader>Correo</TableHeader>
								<TableHeader>Tipo</TableHeader>
								<TableHeader>Estado</TableHeader>
								<TableHeader>Origen</TableHeader>
								<TableHeader>Fecha</TableHeader>
								<TableHeader className="text-right">Acciones</TableHeader>
							</TableRow>
						</TableHead>
						<TableBody>
							{subscribers.data.map((subscriber) => (
								<TableRow key={subscriber.id}>
									<TableCell>
										<span className="block font-medium">{subscriber.email}</span>
										{subscriber.name && <span className="block text-xs text-zinc-500">{subscriber.name}</span>}
									</TableCell>
									<TableCell>
										<Badge color={subscriber.type === "registered" ? "blue" : "amber"}>{subscriber.type_label}</Badge>
									</TableCell>
									<TableCell>
										<Badge color={subscriber.status === "active" ? "lime" : "zinc"}>{subscriber.status_label}</Badge>
										{subscriber.unsubscribed_label && <span className="block text-xs text-zinc-500">Baja: {subscriber.unsubscribed_label}</span>}
									</TableCell>
									<TableCell className="max-w-xs">
										<span className="block truncate">{subscriber.source_label}</span>
										{subscriber.article_title && <span className="block truncate text-xs text-zinc-500">{subscriber.article_title}</span>}
									</TableCell>
									<TableCell className="text-zinc-500">{subscriber.subscribed_label}</TableCell>
									<TableCell>
										<div className="flex justify-end gap-1">
											{subscriber.status === "active" ? (
												<Button plain type="button" onClick={() => setStatus(subscriber, "unsubscribed")} title="Dar de baja" aria-label={"Dar de baja a " + subscriber.email}>
													<NoSymbolIcon />
													Dar de baja
												</Button>
											) : (
												<Button plain type="button" onClick={() => setStatus(subscriber, "active")} title="Reactivar" aria-label={"Reactivar a " + subscriber.email}>
													<ArrowPathIcon />
													Reactivar
												</Button>
											)}
											<Button plain type="button" onClick={() => setDeleting(subscriber)} aria-label={"Eliminar " + subscriber.email}>
												<TrashIcon className="!text-red-600" />
											</Button>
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
				title="Eliminar suscriptor"
				description={deleting ? deleting.email + " se eliminará de forma permanente." : ""}
				processing={processing}
				destroy={() => {
					setProcessing(true);
					router.delete(route("admin.blog.subscribers.destroy", deleting.id), {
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
