import { useState } from "react";
import { Link } from "@inertiajs/react";
import clsx from "clsx";
import {
	ArrowTopRightOnSquareIcon,
	ArrowTrendingDownIcon,
	ArrowTrendingUpIcon,
	ChartBarIcon,
	ChatBubbleLeftRightIcon,
	CheckCircleIcon,
	ChevronRightIcon,
	DocumentTextIcon,
	EnvelopeIcon,
	ExclamationTriangleIcon,
	EyeIcon,
	HomeIcon,
	InformationCircleIcon,
	MagnifyingGlassIcon,
	NewspaperIcon,
	PencilSquareIcon,
	PlusIcon,
	RectangleGroupIcon,
	TagIcon,
	UserGroupIcon,
	UsersIcon,
} from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading, Subheading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";

const ITEM_ICONS = {
	articles: DocumentTextIcon,
	home: HomeIcon,
	categories: TagIcon,
	authors: UsersIcon,
	profile: UsersIcon,
	comments: ChatBubbleLeftRightIcon,
	subscribers: EnvelopeIcon,
	"newsletter-emails": NewspaperIcon,
	analytics: ChartBarIcon,
	"search-analytics": MagnifyingGlassIcon,
};

function formatNumber(value) {
	return new Intl.NumberFormat("es-MX").format(Number(value) || 0);
}

function DeltaBadge({ value }) {
	if (value === null || value === undefined) {
		return null;
	}
	const numeric = Number(value) || 0;
	const up = numeric > 0;
	const down = numeric < 0;
	const Icon = up ? ArrowTrendingUpIcon : down ? ArrowTrendingDownIcon : null;

	return (
		<span
			className={clsx(
				"inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums",
				up && "bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300",
				down && "bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300",
				!up && !down && "bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300",
			)}
		>
			{Icon ? <Icon className="size-3.5" aria-hidden="true" /> : null}
			{numeric > 0 ? "+" : ""}
			{numeric}%
		</span>
	);
}

function KpiCard({ label, value, icon: Icon, href, highlight = false, children }) {
	const content = (
		<>
			<div className="flex items-start justify-between gap-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
				<span className="min-w-0">{label}</span>
				<Icon
					className={clsx("size-4 shrink-0", highlight ? "text-amber-600" : "text-famedic-light")}
					aria-hidden="true"
				/>
			</div>
			<div
				className={clsx(
					"mt-2 text-2xl font-bold tracking-tight tabular-nums",
					highlight ? "text-amber-700 dark:text-amber-300" : "text-zinc-950 dark:text-white",
				)}
			>
				{value}
			</div>
			<div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">{children}</div>
		</>
	);

	const className = clsx(
		"block min-w-0 rounded-xl border p-4 shadow-xs transition",
		highlight
			? "border-amber-300 bg-amber-50/70 dark:border-amber-400/40 dark:bg-amber-500/10"
			: "border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900",
		href && "hover:border-famedic-light hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light",
	);

	return href ? (
		<Link href={href} className={className}>
			{content}
		</Link>
	) : (
		<div className={className}>{content}</div>
	);
}

function TrendChart({ daily = [] }) {
	const [activeIndex, setActiveIndex] = useState(null);
	const hasData = daily.some((d) => (d.views || 0) > 0 || (d.cta_clicks || 0) > 0);

	const width = 640;
	const height = 220;
	const padX = 36;
	const padTop = 14;
	const padBottom = 28;
	const plotW = width - padX * 2;
	const plotH = height - padTop - padBottom;
	const maxValue = Math.max(1, ...daily.map((d) => Math.max(d.views || 0, d.cta_clicks || 0)));
	const scaleMax = Math.max(4, Math.ceil(maxValue / 4) * 4);
	const stepX = daily.length > 1 ? plotW / (daily.length - 1) : 0;
	const xAt = (i) => (daily.length === 1 ? padX + plotW / 2 : padX + i * stepX);
	const yAt = (v) => padTop + plotH - ((v || 0) / scaleMax) * plotH;
	const linePath = (key) =>
		daily.map((d, i) => (i === 0 ? "M" : "L") + xAt(i).toFixed(1) + " " + yAt(d[key]).toFixed(1)).join(" ");
	const viewsPath = daily.length ? linePath("views") : "";
	const clicksPath = daily.length ? linePath("cta_clicks") : "";
	const viewsAreaPath =
		daily.length > 1
			? viewsPath +
				" L" + xAt(daily.length - 1).toFixed(1) + " " + (padTop + plotH) +
				" L" + xAt(0).toFixed(1) + " " + (padTop + plotH) + " Z"
			: "";
	const activePoint = activeIndex !== null ? daily[activeIndex] : null;

	return (
		<section className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 dark:border-white/10 dark:bg-zinc-900">
			<div className="flex flex-wrap items-start justify-between gap-3">
				<div className="min-w-0">
					<Subheading>Tendencia últimos 7 días</Subheading>
					<Text className="mt-0.5">Vistas y clics en CTA por día.</Text>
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
				<div className="mt-4 flex flex-col items-center justify-center rounded-lg border border-dashed border-zinc-200 px-4 py-10 text-center dark:border-white/10">
					<ChartBarIcon className="size-6 text-zinc-400" aria-hidden="true" />
					<p className="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
						Aún no hay tráfico registrado en los últimos 7 días.
					</p>
					<p className="mt-1 text-xs text-zinc-400">Cuando los lectores visiten tus artículos, aquí verás la tendencia.</p>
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
									Clics CTA: <strong>{formatNumber(activePoint.cta_clicks)}</strong>
								</span>
							</div>
						) : (
							<span className="text-zinc-500 dark:text-zinc-400">
								Pasa el cursor o enfoca un día para ver el detalle.
							</span>
						)}
					</div>
					<div className="w-full overflow-hidden">
						<svg
							viewBox={"0 0 " + width + " " + height}
							className="h-48 w-full sm:h-56"
							role="img"
							aria-label="Gráfica de vistas y clics en CTA de los últimos 7 días"
							onMouseLeave={() => setActiveIndex(null)}
						>
							<defs>
								<linearGradient id="blogDashboardViewsFill" x1="0" y1="0" x2="0" y2="1">
									<stop offset="0%" stopColor="#1D6FE0" stopOpacity="0.22" />
									<stop offset="100%" stopColor="#1D6FE0" stopOpacity="0.01" />
								</linearGradient>
							</defs>
							{[0, 0.5, 1].map((ratio) => {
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
							{viewsAreaPath && <path d={viewsAreaPath} fill="url(#blogDashboardViewsFill)" />}
							{viewsPath && (
								<path d={viewsPath} fill="none" stroke="#1D6FE0" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
							)}
							{clicksPath && (
								<path d={clicksPath} fill="none" stroke="#10B981" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
							)}
							{daily.map((d, i) => {
								const x = xAt(i);
								const isActive = activeIndex === i;
								return (
									<g
										key={d.date}
										tabIndex={0}
										onMouseEnter={() => setActiveIndex(i)}
										onFocus={() => setActiveIndex(i)}
										onBlur={() => setActiveIndex(null)}
										className="outline-none"
									>
										{isActive && (
											<line x1={x} y1={padTop} x2={x} y2={padTop + plotH} stroke="#1D6FE0" strokeOpacity="0.35" />
										)}
										<circle cx={x} cy={yAt(d.views)} r={isActive ? 4.5 : 3} fill="#1D6FE0" />
										<circle cx={x} cy={yAt(d.cta_clicks)} r={isActive ? 4 : 2.5} fill="#10B981" />
										<rect
											x={x - (daily.length > 1 ? stepX / 2 : plotW / 2)}
											y={padTop}
											width={daily.length > 1 ? stepX : plotW}
											height={plotH}
											fill="transparent"
										/>
										<text x={x} y={height - 8} textAnchor="middle" className="fill-zinc-500 text-[10px]">
											{d.label}
										</text>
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

const TONES = {
	warning: {
		icon: ExclamationTriangleIcon,
		iconClass: "bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300",
	},
	info: {
		icon: InformationCircleIcon,
		iconClass: "bg-blue-50 text-famedic-dark dark:bg-white/10 dark:text-white",
	},
	neutral: {
		icon: CheckCircleIcon,
		iconClass: "bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300",
	},
};

function AttentionPanel({ items = [] }) {
	return (
		<section className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 dark:border-white/10 dark:bg-zinc-900">
			<Subheading>Atención editorial</Subheading>
			<Text className="mt-0.5">Pendientes y alertas rápidas de tu contenido.</Text>

			{items.length === 0 ? (
				<p className="mt-4 rounded-lg border border-dashed border-zinc-200 px-4 py-8 text-center text-sm text-zinc-500 dark:border-white/10">
					Todo en orden: no hay pendientes por ahora.
				</p>
			) : (
				<ul className="mt-4 divide-y divide-zinc-100 dark:divide-white/10">
					{items.map((item) => {
						const tone = TONES[item.tone] || TONES.neutral;
						const Icon = tone.icon;
						return (
							<li key={item.key}>
								<Link
									href={item.href}
									className="group flex items-start gap-3 rounded-lg py-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light"
								>
									<span className={clsx("mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg", tone.iconClass)}>
										<Icon className="size-4" aria-hidden="true" />
									</span>
									<span className="min-w-0 flex-1">
										<span className="block break-words text-sm font-medium text-zinc-900 group-hover:text-famedic-dark dark:text-white">
											{item.title}
										</span>
										{item.description ? (
											<span className="mt-0.5 block break-words text-xs text-zinc-500 dark:text-zinc-400">
												{item.description}
											</span>
										) : null}
									</span>
									<span className="mt-1 hidden shrink-0 items-center gap-0.5 text-xs font-medium text-famedic-dark sm:inline-flex dark:text-blue-300">
										{item.action}
										<ChevronRightIcon className="size-3.5" aria-hidden="true" />
									</span>
								</Link>
							</li>
						);
					})}
				</ul>
			)}
		</section>
	);
}

function NavCard({ item }) {
	const Icon = ITEM_ICONS[item.key] || RectangleGroupIcon;

	return (
		<Link
			href={item.href}
			className="group flex min-w-0 items-start gap-3 rounded-xl border border-zinc-200 bg-white p-4 shadow-xs transition hover:border-famedic-light hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:border-white/10 dark:bg-zinc-900"
		>
			<span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-famedic-dark dark:bg-white/10 dark:text-white">
				<Icon className="size-4.5" aria-hidden="true" />
			</span>
			<span className="min-w-0 flex-1">
				<span className="flex flex-wrap items-center gap-2">
					<span className="text-sm font-semibold text-zinc-900 group-hover:text-famedic-dark dark:text-white">{item.label}</span>
					{item.count !== null && item.count !== undefined ? (
						<span
							className={clsx(
								"inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums",
								item.badge
									? "bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300"
									: "bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300",
							)}
						>
							{formatNumber(item.count)} {item.count_label}
						</span>
					) : null}
				</span>
				<span className="mt-1 block break-words text-xs text-zinc-500 dark:text-zinc-400">{item.description}</span>
			</span>
			<ChevronRightIcon className="mt-2 size-4 shrink-0 text-zinc-400 group-hover:text-famedic-dark" aria-hidden="true" />
		</Link>
	);
}

export default function Dashboard({
	articles = {},
	views = {},
	pendingComments = null,
	subscribers = null,
	trend = [],
	attention = [],
	groups = [],
	publicUrl,
	capabilities = {},
}) {
	const manageAll = Boolean(capabilities.manageAll);
	const pending = Number(pendingComments) || 0;

	const articleDetails = [
		(articles.draft || 0) + " " + ((articles.draft || 0) === 1 ? "borrador" : "borradores"),
		(articles.scheduled || 0) + " " + ((articles.scheduled || 0) === 1 ? "programado" : "programados"),
	].join(" · ");

	return (
		<AdminLayout title="Educación en Salud · Resumen">
			<div className="min-w-0 space-y-6 overflow-x-clip">
				<div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
					<div className="min-w-0">
						<Heading>Educación en Salud</Heading>
						<Text className="mt-1">
							{manageAll
								? "Resumen general del blog: contenido, comunidad, boletín y analítica."
								: "Resumen de tus artículos en Educación en Salud."}
						</Text>
					</div>
					<div className="flex flex-wrap items-center gap-2">
						{capabilities.create ? (
							<Button href={route("admin.blog.articles.create")} color="dark">
								<PlusIcon data-slot="icon" />
								Nuevo artículo
							</Button>
						) : null}
						{manageAll && pending > 0 ? (
							<Button href={route("admin.blog.comments.index", { status: "pending" })} outline>
								<ChatBubbleLeftRightIcon data-slot="icon" />
								Moderar pendientes
							</Button>
						) : null}
						{publicUrl ? (
							<Button href={publicUrl} target="_blank" rel="noopener noreferrer" plain>
								<ArrowTopRightOnSquareIcon data-slot="icon" />
								Ver sitio público
							</Button>
						) : null}
					</div>
				</div>

				<div className={clsx("grid grid-cols-1 gap-4 sm:grid-cols-2", manageAll ? "xl:grid-cols-4" : "xl:grid-cols-2")}>
					<KpiCard
						label="Artículos publicados"
						value={formatNumber(articles.published)}
						icon={DocumentTextIcon}
						href={route("admin.blog.articles.index", { status: "live" })}
					>
						<span>{articleDetails}</span>
					</KpiCard>
					<KpiCard
						label={manageAll ? "Vistas últimos 30 días" : "Vistas de tus artículos (30 días)"}
						value={formatNumber(views.value)}
						icon={EyeIcon}
						href={manageAll ? route("admin.blog.analytics.index") : undefined}
					>
						<DeltaBadge value={views.delta_pct} />
						<span>vs. 30 días previos · {formatNumber(views.unique_readers)} lectores únicos</span>
					</KpiCard>
					{manageAll ? (
						<KpiCard
							label="Comentarios pendientes"
							value={formatNumber(pending)}
							icon={ChatBubbleLeftRightIcon}
							href={route("admin.blog.comments.index", { status: "pending" })}
							highlight={pending > 0}
						>
							<span>{pending > 0 ? "Requieren moderación" : "Sin comentarios por revisar"}</span>
						</KpiCard>
					) : null}
					{manageAll && subscribers ? (
						<KpiCard
							label="Suscriptores activos"
							value={formatNumber(subscribers.active)}
							icon={UserGroupIcon}
							href={route("admin.blog.subscribers.index")}
						>
							<span>
								{formatNumber(subscribers.registered)} usuarios Famedic · {formatNumber(subscribers.visitors)} visitantes
							</span>
						</KpiCard>
					) : null}
				</div>

				<div className="grid grid-cols-1 gap-4 lg:grid-cols-5">
					<div className="min-w-0 lg:col-span-3">
						<TrendChart daily={trend} />
					</div>
					<div className="min-w-0 lg:col-span-2">
						<AttentionPanel items={attention} />
					</div>
				</div>

				<div className="space-y-6">
					{groups.map((group) => (
						<section key={group.key} className="min-w-0">
							<h2 className="text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{group.label}</h2>
							<div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
								{group.items.map((item) => (
									<NavCard key={item.key} item={item} />
								))}
							</div>
						</section>
					))}
				</div>

				{!manageAll ? (
					<p className="flex items-center gap-2 text-xs text-zinc-500">
						<PencilSquareIcon className="size-4" aria-hidden="true" />
						Las métricas de comunidad, boletín y analítica global están disponibles para administradores.
					</p>
				) : null}
			</div>
		</AdminLayout>
	);
}
