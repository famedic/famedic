import { router, Link } from "@inertiajs/react";
import {
	MagnifyingGlassIcon,
	SparklesIcon,
	ExclamationTriangleIcon,
	CursorArrowRaysIcon,
	PlusIcon,
} from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading, Subheading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/Components/Catalyst/table";
import EmptyListCard from "@/Components/EmptyListCard";
import BlogTabs from "../Components/BlogTabs";

export default function Index({ days, dayOptions, kpis, topQueries, zeroResultQueries, capabilities }) {
	const selectDays = (nextDays) => {
		router.get(
			route("admin.blog.search-analytics.index"),
			{ days: nextDays },
			{ preserveState: true, preserveScroll: true, replace: true },
		);
	};

	const cards = [
		{
			label: "Total de búsquedas",
			value: kpis.total_searches,
			hint: `Últimos ${days} días`,
			icon: MagnifyingGlassIcon,
		},
		{
			label: "Términos únicos",
			value: kpis.unique_terms,
			hint: "Consultas normalizadas",
			icon: SparklesIcon,
		},
		{
			label: "Sin resultados",
			value: `${kpis.zero_result_count} (${kpis.zero_result_rate}%)`,
			hint: "Oportunidades de contenido",
			icon: ExclamationTriangleIcon,
			highlight: kpis.zero_result_count > 0,
		},
		{
			label: "Clics en sugerencias",
			value: kpis.direct_clicks,
			hint: "Autocompletado y Ctrl+K",
			icon: CursorArrowRaysIcon,
		},
	];

	return (
		<AdminLayout title="Educación en Salud · Analítica de búsquedas">
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div>
					<Heading>Analítica de búsquedas</Heading>
					<Text>Descubre qué buscan tus pacientes y detecta temas sin cobertura para crear nuevos artículos.</Text>
				</div>
				<div className="inline-flex rounded-lg border border-zinc-200 bg-white p-1 dark:border-white/10 dark:bg-zinc-900" role="group" aria-label="Periodo">
					{dayOptions.map((option) => (
						<button
							key={option.value}
							type="button"
							onClick={() => selectDays(option.value)}
							aria-pressed={days === option.value}
							className={
								days === option.value
									? "rounded-md bg-famedic-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm"
									: "rounded-md px-3 py-1.5 text-xs font-medium text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-white/5"
							}
						>
							{option.label}
						</button>
					))}
				</div>
			</div>

			<BlogTabs current="search-analytics" capabilities={capabilities} />

			<dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
				{cards.map((card) => {
					const Icon = card.icon;
					return (
						<div key={card.label} className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
							<div className="flex items-center justify-between gap-2">
								<dt className="text-xs font-medium uppercase tracking-wide text-zinc-500">{card.label}</dt>
								<Icon className={card.highlight ? "size-4 text-amber-500" : "size-4 text-zinc-400"} />
							</div>
							<dd className="mt-1 font-poppins text-2xl font-semibold text-famedic-dark dark:text-white">{card.value}</dd>
							<p className="mt-1 text-xs text-zinc-500">{card.hint}</p>
						</div>
					);
				})}
			</dl>

			<div className="grid gap-8 lg:grid-cols-2">
				<section className="space-y-3">
					<div className="flex items-center justify-between gap-2">
						<div>
							<Subheading>Búsquedas más frecuentes</Subheading>
							<Text>Términos más consultados en el periodo seleccionado.</Text>
						</div>
						<Badge color="blue">{topQueries.length}</Badge>
					</div>

					{topQueries.length === 0 ? (
						<EmptyListCard
							title="Sin búsquedas registradas"
							description="Aún no hay búsquedas en este periodo. Cuando los usuarios busquen en Educación en Salud, aparecerán aquí."
						/>
					) : (
						<div className="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900">
							<Table dense>
								<TableHead>
									<TableRow>
										<TableHeader>Término</TableHeader>
										<TableHeader className="text-right">Búsquedas</TableHeader>
										<TableHeader className="text-right">Prom. resultados</TableHeader>
										<TableHeader className="text-right">Clics</TableHeader>
										<TableHeader>Última vez</TableHeader>
									</TableRow>
								</TableHead>
								<TableBody>
									{topQueries.map((row) => (
										<TableRow key={row.normalized_query}>
											<TableCell className="font-medium text-famedic-dark dark:text-white">
												{row.query}
											</TableCell>
											<TableCell className="text-right tabular-nums">{row.searches_count}</TableCell>
											<TableCell className="text-right tabular-nums">
												<Badge color={row.avg_results === 0 ? "amber" : "emerald"}>{row.avg_results}</Badge>
											</TableCell>
											<TableCell className="text-right tabular-nums">{row.clicks_count}</TableCell>
											<TableCell className="text-xs text-zinc-500">{row.last_searched_label || "—"}</TableCell>
										</TableRow>
									))}
								</TableBody>
							</Table>
						</div>
					)}
				</section>

				<section className="space-y-3">
					<div className="flex items-center justify-between gap-2">
						<div>
							<Subheading>Oportunidades de contenido (sin resultados)</Subheading>
							<Text>Temas que buscaron tus usuarios y aún no tienen artículos publicados.</Text>
						</div>
						<Badge color={zeroResultQueries.length > 0 ? "amber" : "zinc"}>{zeroResultQueries.length}</Badge>
					</div>

					{zeroResultQueries.length === 0 ? (
						<EmptyListCard
							title="Sin brechas detectadas"
							description="Todas las búsquedas en este periodo devolvieron al menos un artículo."
						/>
					) : (
						<div className="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900">
							<Table dense>
								<TableHead>
									<TableRow>
										<TableHeader>Término buscado</TableHeader>
										<TableHeader className="text-right">Veces</TableHeader>
										<TableHeader>Última vez</TableHeader>
										<TableHeader className="text-right">Acción</TableHeader>
									</TableRow>
								</TableHead>
								<TableBody>
									{zeroResultQueries.map((row) => (
										<TableRow key={row.normalized_query}>
											<TableCell className="font-medium text-famedic-dark dark:text-white">
												{row.query}
											</TableCell>
											<TableCell className="text-right tabular-nums">
												<Badge color="amber">{row.searches_count}</Badge>
											</TableCell>
											<TableCell className="text-xs text-zinc-500">{row.last_searched_label || "—"}</TableCell>
											<TableCell className="text-right">
												<Button outline href={row.create_article_url}>
													<PlusIcon className="size-4" />
													Crear artículo
												</Button>
											</TableCell>
										</TableRow>
									))}
								</TableBody>
							</Table>
						</div>
					)}
				</section>
			</div>
		</AdminLayout>
	);
}
