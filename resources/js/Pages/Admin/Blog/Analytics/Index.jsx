import { useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import {
	ArrowDownTrayIcon,
	ArrowTopRightOnSquareIcon,
	ChartBarIcon,
	CheckCircleIcon,
	ClockIcon,
	CursorArrowRaysIcon,
	DevicePhoneMobileIcon,
	EyeIcon,
	GlobeAltIcon,
	HeartIcon,
	ChatBubbleLeftRightIcon,
	EnvelopeIcon,
	PencilSquareIcon,
	UsersIcon,
} from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading, Subheading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import EmptyListCard from "@/Components/EmptyListCard";
import BlogTabs from "../Components/BlogTabs";

function formatDuration(seconds) {
	const total = Math.max(0, Number(seconds) || 0);
	if (total < 60) return total + " s";
	const mins = Math.floor(total / 60);
	const secs = total % 60;
	return secs > 0 ? mins + "m " + String(secs).padStart(2, "0") + "s" : mins + " min";
}

function formatNumber(value) {
	return new Intl.NumberFormat("es-MX").format(Number(value) || 0);
}

function DeltaBadge({ value }) {
	if (value === null || value === undefined) return null;
	const num = Number(value);
	const positive = num > 0;
	const negative = num < 0;

	return (
		<span
			className={
				positive
					? "inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
					: negative
						? "inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700 dark:bg-rose-500/15 dark:text-rose-300"
						: "inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-semibold text-zinc-600 dark:bg-white/10 dark:text-zinc-300"
			}
		>
			{(positive ? "+" + num : String(num)) + "% vs periodo anterior"}
		</span>
	);
}

function DailyTrendChart({ daily = [] }) {
	const [activeIndex, setActiveIndex] = useState(null);

	const { maxViews, maxClicks } = useMemo(() => {
		let mv = 1;
		let mc = 1;
		for (const point of daily) {
			if (point.views > mv) mv = point.views;
			if (point.cta_clicks > mc) mc = point.cta_clicks;
		}
		return { maxViews: mv, maxClicks: mc };
	}, [daily]);

	const hasData = daily.some((d) => d.views > 0 || d.cta_clicks > 0);
	const activePoint = activeIndex !== null && daily[activeIndex] ? daily[activeIndex] : null;

	const width = 760;
	const height = 220;
	const padX = 28;
	const padTop = 18;
	const padBottom = 30;
	const plotW = width - padX * 2;
	const plotH = height - padTop - padBottom;
	const stepX = daily.length > 1 ? plotW / (daily.length - 1) : 0;

	const scaleMax = Math.max(maxViews, maxClicks, 1);

	const viewsPath = daily
		.map((d, i) => {
			const x = daily.length === 1 ? padX + plotW / 2 : padX + i * stepX;
			const y = padTop + plotH - (d.views / scaleMax) * plotH;
			return (i === 0 ? "M" : "L") + x.toFixed(1) + "," + y.toFixed(1);
		})
		.join(" ");

	const viewsAreaPath =
		daily.length > 1
			? viewsPath +
				" L" +
				(padX + (daily.length - 1) * stepX).toFixed(1) +
				"," +
				(padTop + plotH).toFixed(1) +
				" L" +
				padX.toFixed(1) +
				"," +
				(padTop + plotH).toFixed(1) +
				" Z"
			: "";

	const clicksPath = daily
		.map((d, i) => {
			const x = daily.length === 1 ? padX + plotW / 2 : padX + i * stepX;
			const y = padTop + plotH - (d.cta_clicks / scaleMax) * plotH;
			return (i === 0 ? "M" : "L") + x.toFixed(1) + "," + y.toFixed(1);
		})
		.join(" ");

	const labelStep = Math.max(1, Math.ceil(daily.length / 7));

	return (
		<section className="rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 dark:border-white/10 dark:bg-zinc-900">
			<div className="flex flex-wrap items-start justify-between gap-3">
				<div>
					<Subheading>Tendencia diaria</Subheading>
					<Text className="mt-0.5">Comparativa de vistas y clics en CTA por día.</Text>
				</div>
				<div className="flex flex-wrap items-center gap-4 text-xs text-zinc-600 dark:text-zinc-300">
					<span className="inline-flex items-center gap-1.5">
						<span className="size-2.5 rounded-full bg-[#1D6FE0]" aria-hidden="true" />
						Vistas
					</span>
					<span className="inline-flex items-center gap-1.5">
						<span className="size-2.5 rounded-full bg-emerald-500" aria-hidden="true" />
						Clics en CTA
					</span>
				</div>
			</div>

			{!hasData ? (
				<div className="mt-4 rounded-lg border border-dashed border-zinc-200 py-10 text-center text-sm text-zinc-500 dark:border-white/10 dark:text-zinc-400">
					Aún no hay actividad registrada en este periodo.
				</div>
			) : (
				<div className="mt-4 space-y-2">
					<div className="min-h-[2.25rem] rounded-lg bg-zinc-50 px-3 py-1.5 text-xs text-zinc-700 dark:bg-white/5 dark:text-zinc-200">
						{activePoint ? (
							<div className="flex flex-wrap items-center gap-x-4 gap-y-1">
								<span className="font-semibold text-zinc-900 dark:text-white">{activePoint.label}</span>
								<span>
									Vistas: <strong>{formatNumber(activePoint.views)}</strong>
								</span>
								<span>
									Lectores únicos: <strong>{formatNumber(activePoint.unique_readers)}</strong>
								</span>
								<span>
									Lecturas completas: <strong>{formatNumber(activePoint.read_completes)}</strong>
								</span>
								<span>
									Clics CTA: <strong>{formatNumber(activePoint.cta_clicks)}</strong>
								</span>
							</div>
						) : (
							<span className="text-zinc-500 dark:text-zinc-400">
								Pasa el cursor o enfoca un día en la gráfica para ver el detalle diario.
							</span>
						)}
					</div>

					<div className="w-full overflow-hidden">
						<svg
							viewBox={"0 0 " + width + " " + height}
							className="h-52 w-full sm:h-60"
							role="img"
							aria-label="Gráfica diaria de vistas y clics en CTA"
							onMouseLeave={() => setActiveIndex(null)}
						>
							<defs>
								<linearGradient id="blogViewsFill" x1="0" y1="0" x2="0" y2="1">
									<stop offset="0%" stopColor="#1D6FE0" stopOpacity="0.22" />
									<stop offset="100%" stopColor="#1D6FE0" stopOpacity="0.01" />
								</linearGradient>
							</defs>

							{[0, 0.25, 0.5, 0.75, 1].map((ratio) => {
								const y = padTop + plotH - ratio * plotH;
								return (
									<g key={ratio}>
										<line
											x1={padX}
											y1={y}
											x2={width - padX}
											y2={y}
											stroke="currentColor"
											className="text-zinc-200 dark:text-white/10"
											strokeDasharray={ratio === 0 ? undefined : "3 3"}
										/>
										<text x={padX - 6} y={y + 3} textAnchor="end" className="fill-zinc-400 text-[10px]">
											{Math.round(scaleMax * ratio)}
										</text>
									</g>
								);
							})}

							{viewsAreaPath && <path d={viewsAreaPath} fill="url(#blogViewsFill)" />}
							{viewsPath && (
								<path
									d={viewsPath}
									fill="none"
									stroke="#1D6FE0"
									strokeWidth="2.5"
									strokeLinecap="round"
									strokeLinejoin="round"
								/>
							)}
							{clicksPath && (
								<path
									d={clicksPath}
									fill="none"
									stroke="#10B981"
									strokeWidth="2"
									strokeLinecap="round"
									strokeLinejoin="round"
								/>
							)}

							{daily.map((d, i) => {
								const x = daily.length === 1 ? padX + plotW / 2 : padX + i * stepX;
								const yViews = padTop + plotH - (d.views / scaleMax) * plotH;
								const yClicks = padTop + plotH - (d.cta_clicks / scaleMax) * plotH;
								const isActive = activeIndex === i;
								const hitW = daily.length > 1 ? Math.max(10, stepX) : plotW;

								return (
									<g key={d.date}>
										{isActive && (
											<line
												x1={x}
												y1={padTop}
												x2={x}
												y2={padTop + plotH}
												stroke="#1D6FE0"
												strokeOpacity="0.35"
												strokeWidth="1.5"
											/>
										)}
										<circle cx={x} cy={yViews} r={isActive ? 4.5 : daily.length <= 15 ? 3 : 2} fill="#1D6FE0" />
										<circle cx={x} cy={yClicks} r={isActive ? 4 : daily.length <= 15 ? 2.5 : 1.5} fill="#10B981" />
										{(i % labelStep === 0 || i === daily.length - 1) && (
											<text
												x={x}
												y={height - 8}
												textAnchor="middle"
												className="fill-zinc-500 text-[10px] dark:fill-zinc-400"
											>
												{d.label}
											</text>
										)}
										<rect
											x={x - hitW / 2}
											y={padTop}
											width={hitW}
											height={plotH}
											fill="transparent"
											tabIndex={0}
											aria-label={d.label + ": " + d.views + " vistas, " + d.cta_clicks + " clics en CTA"}
											onMouseEnter={() => setActiveIndex(i)}
											onFocus={() => setActiveIndex(i)}
											onBlur={() => setActiveIndex(null)}
										/>
									</g>
								);
							})}
						</svg>
					</div>
				</div>
			)}
		</section>
	);
}

export default function Index({
	filters,
	rangeOptions = [],
	categories = [],
	kpis,
	daily = [],
	topArticles = [],
	sources = [],
	devices = [],
	topCtas = [],
	capabilities,
}) {
	const applyFilters = (next) => {
		const merged = {
			range: next.range ?? filters.range,
			category_id: next.category_id !== undefined ? next.category_id : filters.category_id,
		};
		const params = { range: merged.range };
		if (merged.category_id) params.category_id = merged.category_id;

		router.get(route("admin.blog.analytics.index"), params, {
			preserveState: true,
			preserveScroll: true,
			replace: true,
		});
	};

	const exportHref = useMemo(() => {
		const params = new URLSearchParams();
		if (filters.range) params.set("range", filters.range);
		if (filters.category_id) params.set("category_id", filters.category_id);
		if (filters.article_id) params.set("article_id", filters.article_id);
		return route("admin.blog.analytics.export") + "?" + params.toString();
	}, [filters]);

	const hasAnyEvents =
		(kpis?.views || 0) > 0 ||
		(kpis?.cta_clicks || 0) > 0 ||
		(kpis?.read_completes || 0) > 0 ||
		topArticles.length > 0;

	const mainCards = [
		{
			label: "Vistas totales",
			value: formatNumber(kpis.views),
			delta: kpis.views_delta_pct,
			hint: "Deduplicadas por 30 min",
			icon: EyeIcon,
		},
		{
			label: "Lectores únicos",
			value: formatNumber(kpis.unique_readers),
			delta: kpis.unique_readers_delta_pct,
			hint: "Usuarios y visitantes únicos",
			icon: UsersIcon,
		},
		{
			label: "Lectura completada",
			value: kpis.completion_rate + "%",
			delta: null,
			hint: formatNumber(kpis.read_completes) + " completas · Prom. " + formatDuration(kpis.avg_read_seconds),
			icon: CheckCircleIcon,
		},
		{
			label: "Clics en CTA y CTR",
			value: formatNumber(kpis.cta_clicks) + " (" + kpis.ctr + "%)",
			delta: kpis.cta_clicks_delta_pct,
			hint: "Conversiones dentro del artículo",
			icon: CursorArrowRaysIcon,
		},
	];

	const engagementCards = [
		{
			label: "Reacciones nuevas",
			value: formatNumber(kpis.reactions_count),
			icon: HeartIcon,
		},
		{
			label: "Comentarios nuevos",
			value: formatNumber(kpis.comments_count),
			icon: ChatBubbleLeftRightIcon,
		},
		{
			label: "Nuevos suscriptores",
			value: formatNumber(kpis.newsletter_subscribers_count),
			icon: EnvelopeIcon,
		},
	];

	return (
		<AdminLayout title="Educación en Salud · Analítica interna">
			<div className="min-w-0 space-y-6">
				<div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
					<div className="min-w-0">
						<Heading>Analítica del blog</Heading>
						<Text>
							Mide vistas, lectores únicos, profundidad de lectura, clics en CTA y fuentes de tráfico sin scripts externos.
						</Text>
					</div>

					<div className="flex flex-wrap items-center gap-2">
						<div
							className="inline-flex flex-wrap rounded-lg border border-zinc-200 bg-white p-1 dark:border-white/10 dark:bg-zinc-900"
							role="group"
							aria-label="Rango de fechas"
						>
							{rangeOptions.map((option) => (
								<button
									key={option.value}
									type="button"
									onClick={() => applyFilters({ range: option.value })}
									aria-pressed={filters.range === option.value}
									className={
										filters.range === option.value
											? "rounded-md bg-famedic-dark px-2.5 py-1.5 text-xs font-semibold text-white shadow-xs"
											: "rounded-md px-2.5 py-1.5 text-xs font-medium text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white"
									}
								>
									{option.label}
								</button>
							))}
						</div>

						<select
							aria-label="Filtrar por categoría"
							value={filters.category_id || ""}
							onChange={(e) => applyFilters({ category_id: e.target.value })}
							className="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-medium text-zinc-700 shadow-xs focus:border-famedic-light focus:outline-none dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-200"
						>
							<option value="">Todas las categorías</option>
							{categories.map((cat) => (
								<option key={cat.id} value={String(cat.id)}>
									{cat.name}
								</option>
							))}
						</select>

						<Button href={exportHref} outline className="!text-xs">
							<ArrowDownTrayIcon data-slot="icon" />
							Exportar CSV
						</Button>
					</div>
				</div>

				<BlogTabs current="analytics" capabilities={capabilities} />

				<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
					{mainCards.map((card) => {
						const Icon = card.icon;
						return (
							<div
								key={card.label}
								className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-white/10 dark:bg-zinc-900"
							>
								<div className="flex items-center justify-between gap-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
									<span className="truncate">{card.label}</span>
									<Icon className="size-4 shrink-0 text-famedic-light" aria-hidden="true" />
								</div>
								<div className="mt-2 text-2xl font-bold tracking-tight text-zinc-950 tabular-nums dark:text-white">
									{card.value}
								</div>
								<div className="mt-2 flex flex-wrap items-center gap-2">
									<DeltaBadge value={card.delta} />
									<span className="text-xs text-zinc-500 dark:text-zinc-400">{card.hint}</span>
								</div>
							</div>
						);
					})}
				</div>

				<div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
					{engagementCards.map((item) => {
						const Icon = item.icon;
						return (
							<div
								key={item.label}
								className="flex items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-zinc-50/70 px-4 py-3 dark:border-white/10 dark:bg-white/5"
							>
								<div className="flex min-w-0 items-center gap-2.5">
									<span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white text-famedic-dark shadow-xs dark:bg-zinc-800 dark:text-white">
										<Icon className="size-4" aria-hidden="true" />
									</span>
									<span className="truncate text-xs font-medium text-zinc-600 dark:text-zinc-300">
										{item.label}
									</span>
								</div>
								<span className="text-lg font-bold text-zinc-950 tabular-nums dark:text-white">
									{item.value}
								</span>
							</div>
						);
					})}
				</div>

				{!hasAnyEvents ? (
					<EmptyListCard
						icon={ChartBarIcon}
						title="Aún no hay eventos de lectura registrados"
						description="En cuanto los visitantes abran artículos publicados, avancen en la lectura o hagan clic en los CTAs, verás aquí las métricas de rendimiento."
					/>
				) : (
					<>
						<DailyTrendChart daily={daily} />

						<div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
							<section className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 dark:border-white/10 dark:bg-zinc-900">
								<div className="flex items-center gap-2">
									<GlobeAltIcon className="size-4 text-famedic-light" aria-hidden="true" />
									<Subheading>Fuentes de tráfico</Subheading>
								</div>
								<Text className="mt-0.5">Origen de las vistas registradas en el periodo.</Text>

								{sources.length === 0 ? (
									<p className="mt-4 text-sm text-zinc-500">Sin vistas registradas en este rango.</p>
								) : (
									<ul className="mt-4 space-y-3">
										{sources.map((src) => (
											<li key={src.source} className="space-y-1">
												<div className="flex items-center justify-between gap-2 text-xs">
													<span className="truncate font-medium text-zinc-800 dark:text-zinc-200">
														{src.label}
													</span>
													<span className="shrink-0 text-zinc-600 tabular-nums dark:text-zinc-400">
														{formatNumber(src.views)} ({src.percentage}%)
													</span>
												</div>
												<div className="h-2 w-full overflow-hidden rounded-full bg-zinc-100 dark:bg-white/10">
													<div
														className="h-full rounded-full bg-[#1D6FE0]"
														style={{ width: Math.min(100, Math.max(2, src.percentage)) + "%" }}
													/>
												</div>
											</li>
										))}
									</ul>
								)}
							</section>

							<section className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 dark:border-white/10 dark:bg-zinc-900">
								<div className="flex items-center gap-2">
									<DevicePhoneMobileIcon className="size-4 text-famedic-light" aria-hidden="true" />
									<Subheading>Dispositivos</Subheading>
								</div>
								<Text className="mt-0.5">Distribución por tipo de dispositivo de lectura.</Text>

								{devices.length === 0 ? (
									<p className="mt-4 text-sm text-zinc-500">Sin datos de dispositivos en este rango.</p>
								) : (
									<ul className="mt-4 space-y-3">
										{devices.map((dev) => (
											<li key={dev.device} className="space-y-1">
												<div className="flex items-center justify-between gap-2 text-xs">
													<span className="truncate font-medium text-zinc-800 dark:text-zinc-200">
														{dev.label}
													</span>
													<span className="shrink-0 text-zinc-600 tabular-nums dark:text-zinc-400">
														{formatNumber(dev.views)} ({dev.percentage}%)
													</span>
												</div>
												<div className="h-2 w-full overflow-hidden rounded-full bg-zinc-100 dark:bg-white/10">
													<div
														className="h-full rounded-full bg-emerald-500"
														style={{ width: Math.min(100, Math.max(2, dev.percentage)) + "%" }}
													/>
												</div>
											</li>
										))}
									</ul>
								)}
							</section>
						</div>

						<section className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 dark:border-white/10 dark:bg-zinc-900">
							<div className="flex flex-wrap items-center justify-between gap-2">
								<div>
									<Subheading>Artículos con mejor rendimiento</Subheading>
									<Text className="mt-0.5">Ordenados por vistas totales y clics en CTA.</Text>
								</div>
								<Badge color="zinc">{topArticles.length} artículos</Badge>
							</div>

							{topArticles.length === 0 ? (
								<p className="mt-4 text-sm text-zinc-500">No hay artículos con actividad en este rango.</p>
							) : (
								<div className="mt-4 divide-y divide-zinc-100 dark:divide-white/10">
									{topArticles.map((art) => (
										<article
											key={art.id}
											className="flex flex-col gap-3 py-3.5 first:pt-0 last:pb-0 lg:flex-row lg:items-center lg:justify-between"
										>
											<div className="min-w-0 flex-1 space-y-1">
												<div className="flex flex-wrap items-center gap-2">
													<h3 className="break-words text-sm font-semibold text-zinc-950 dark:text-white">
														{art.title}
													</h3>
													{art.category_name && <Badge color="blue">{art.category_name}</Badge>}
												</div>
												<div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
													<span className="inline-flex items-center gap-1">
														<ClockIcon className="size-3.5" aria-hidden="true" />
														Prom. {formatDuration(art.avg_read_seconds)}
													</span>
													<span>{formatNumber(art.reactions_count)} reacciones</span>
													<span>{formatNumber(art.comments_count)} comentarios</span>
													{art.edit_url && (
														<a
															href={art.edit_url}
															className="inline-flex items-center gap-1 font-medium text-famedic-dark hover:underline dark:text-sky-300"
														>
															<PencilSquareIcon className="size-3.5" aria-hidden="true" />
															Editar
														</a>
													)}
													{art.public_url && (
														<a
															href={art.public_url}
															target="_blank"
															rel="noopener noreferrer"
															className="inline-flex items-center gap-1 font-medium text-zinc-600 hover:text-zinc-900 hover:underline dark:text-zinc-300"
														>
															<ArrowTopRightOnSquareIcon className="size-3.5" aria-hidden="true" />
															Ver público
														</a>
													)}
												</div>
											</div>

											<div className="grid shrink-0 grid-cols-2 gap-2 sm:grid-cols-4 lg:w-[24rem]">
												<div className="rounded-lg bg-zinc-50 px-2.5 py-1.5 text-center dark:bg-white/5">
													<div className="text-[11px] text-zinc-500 dark:text-zinc-400">Vistas</div>
													<div className="text-sm font-bold text-zinc-950 tabular-nums dark:text-white">
														{formatNumber(art.views)}
													</div>
												</div>
												<div className="rounded-lg bg-zinc-50 px-2.5 py-1.5 text-center dark:bg-white/5">
													<div className="text-[11px] text-zinc-500 dark:text-zinc-400">Únicos</div>
													<div className="text-sm font-bold text-zinc-950 tabular-nums dark:text-white">
														{formatNumber(art.unique_readers)}
													</div>
												</div>
												<div className="rounded-lg bg-zinc-50 px-2.5 py-1.5 text-center dark:bg-white/5">
													<div className="text-[11px] text-zinc-500 dark:text-zinc-400">Lectura</div>
													<div className="text-sm font-bold text-zinc-950 tabular-nums dark:text-white">
														{art.completion_rate}%
													</div>
												</div>
												<div className="rounded-lg bg-zinc-50 px-2.5 py-1.5 text-center dark:bg-white/5">
													<div className="text-[11px] text-zinc-500 dark:text-zinc-400">CTA / CTR</div>
													<div className="text-sm font-bold text-emerald-700 tabular-nums dark:text-emerald-400">
														{formatNumber(art.cta_clicks)} ({art.ctr}%)
													</div>
												</div>
											</div>
										</article>
									))}
								</div>
							)}
						</section>

						<section className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 dark:border-white/10 dark:bg-zinc-900">
							<div className="flex items-center gap-2">
								<CursorArrowRaysIcon className="size-4 text-emerald-600" aria-hidden="true" />
								<Subheading>CTAs con más clics</Subheading>
							</div>
							<Text className="mt-0.5">
								Botones y enlaces de conversión con mayor interacción dentro de los artículos.
							</Text>

							{topCtas.length === 0 ? (
								<p className="mt-4 text-sm text-zinc-500">
									Aún no se registran clics en CTAs durante este periodo.
								</p>
							) : (
								<ul className="mt-4 divide-y divide-zinc-100 dark:divide-white/10">
									{topCtas.map((cta, idx) => (
										<li
											key={cta.cta_label + "-" + cta.cta_position + "-" + idx}
											className="py-3 first:pt-0 last:pb-0"
										>
											<div className="flex flex-wrap items-center justify-between gap-2">
												<div className="min-w-0 flex-1 space-y-0.5">
													<div className="flex flex-wrap items-center gap-2">
														<span className="break-words text-sm font-semibold text-zinc-900 dark:text-white">
															{cta.cta_label}
														</span>
														<Badge color="zinc">{cta.cta_position_label}</Badge>
													</div>
													{cta.cta_destination && (
														<p className="truncate text-xs text-zinc-500 dark:text-zinc-400">
															{cta.cta_destination}
														</p>
													)}
												</div>
												<div className="shrink-0 text-right text-xs tabular-nums">
													<span className="text-sm font-bold text-zinc-950 dark:text-white">
														{formatNumber(cta.clicks)}
													</span>{" "}
													<span className="text-zinc-500">({cta.percentage}%)</span>
												</div>
											</div>
											<div className="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100 dark:bg-white/10">
												<div
													className="h-full rounded-full bg-emerald-500"
													style={{ width: Math.min(100, Math.max(3, cta.percentage)) + "%" }}
												/>
											</div>
										</li>
									))}
								</ul>
							)}
						</section>
					</>
				)}
			</div>
		</AdminLayout>
	);
}
