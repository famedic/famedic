import {
	Area,
	AreaChart,
	Bar,
	BarChart,
	CartesianGrid,
	Cell,
	Legend,
	Line,
	LineChart,
	Pie,
	PieChart,
	ResponsiveContainer,
	Tooltip,
	XAxis,
	YAxis,
} from "recharts";
import { Button } from "@/Components/Catalyst/button";
import {
	ChartCard,
	CHART_UI,
	DASHBOARD_COLORS,
} from "@/Components/Admin/CartsDashboard/chartTheme.jsx";

const PERIODS = [
	{ days: 7, label: "7 días" },
	{ days: 30, label: "30 días" },
	{ days: 90, label: "90 días" },
	{ days: 365, label: "12 meses" },
];

const RESULT_COLORS = {
	approved: DASHBOARD_COLORS.green,
	declined: DASHBOARD_COLORS.orange,
	error: DASHBOARD_COLORS.red,
	completed: DASHBOARD_COLORS.green,
	failed: DASHBOARD_COLORS.red,
	pending: DASHBOARD_COLORS.slate,
	started: DASHBOARD_COLORS.blue,
	active: DASHBOARD_COLORS.green,
	inactive: DASHBOARD_COLORS.slate,
	production: DASHBOARD_COLORS.blue,
	test: DASHBOARD_COLORS.purple,
	used: DASHBOARD_COLORS.green,
	unused: DASHBOARD_COLORS.orange,
};

function money(value) {
	return `$${Number(value || 0).toLocaleString("es-MX", {
		minimumFractionDigits: 2,
		maximumFractionDigits: 2,
	})}`;
}

function Kpi({ label, value, hint }) {
	return (
		<div className="rounded-xl border border-zinc-200 bg-white px-4 py-3 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
			<p className="text-xs text-zinc-500">{label}</p>
			<p className="mt-1 text-xl font-semibold text-zinc-950 dark:text-white">
				{value}
			</p>
			{hint ? <p className="mt-1 text-[11px] text-zinc-400">{hint}</p> : null}
		</div>
	);
}

function EmptyChart() {
	return (
		<p className="flex h-56 items-center justify-center text-sm text-zinc-400">
			Sin datos en el periodo.
		</p>
	);
}

function hasSeries(data, keys) {
	return data?.some((row) => keys.some((key) => Number(row[key]) > 0));
}

const SECTIONS = [
	{ id: "summary", label: "Resumen" },
	{ id: "tokenizations", label: "Tokenizaciones" },
	{ id: "charges", label: "Cobros" },
];

export default function EfevooTokensAnalytics({
	analytics,
	section = "summary",
	onPeriodChange,
	onSectionChange,
}) {
	const daily = analytics?.daily || [];
	const kpis = analytics?.kpis || {};
	const periodDays = analytics?.period_days || 30;
	const currentSection = SECTIONS.some((item) => item.id === section)
		? section
		: "summary";

	return (
		<section className="space-y-4">
			<div className="flex flex-wrap items-end justify-between gap-3">
				<div>
					<h2 className="text-base font-semibold text-zinc-900 dark:text-white">
						Analítica de tokens y cobros
					</h2>
					<p className="text-sm text-zinc-500">
						Del {analytics?.from} al {analytics?.to}.
					</p>
				</div>
				<div className="flex flex-wrap gap-2">
					{PERIODS.map((period) => (
						<Button
							key={period.days}
							type="button"
							outline={periodDays !== period.days}
							onClick={() => onPeriodChange(period.days)}
						>
							{period.label}
						</Button>
					))}
				</div>
			</div>

			<div className="flex flex-wrap gap-2">
				{SECTIONS.map((item) => (
					<Button
						key={item.id}
						type="button"
						outline={currentSection !== item.id}
						onClick={() => onSectionChange(item.id)}
					>
						{item.label}
					</Button>
				))}
			</div>

			<div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
				<Kpi
					label="Altas de tokens"
					value={kpis.tokens_created ?? 0}
					hint={`${kpis.tokens_active ?? 0} activos de ${kpis.tokens_total ?? 0}`}
				/>
				<Kpi
					label="Éxito 3DS"
					value={`${kpis.three_ds_success_rate ?? 0}%`}
					hint={`${kpis.three_ds_completed ?? 0} de ${kpis.three_ds_started ?? 0} sesiones`}
				/>
				<Kpi
					label="Cobros con token"
					value={kpis.charges ?? 0}
					hint={`${kpis.charge_success_rate ?? 0}% aprobados`}
				/>
				<Kpi
					label="Monto aprobado"
					value={money(kpis.approved_amount)}
					hint={`${kpis.tokens_used ?? 0} tokens usados · ${kpis.customers_with_tokens ?? 0} clientes`}
				/>
			</div>

			{currentSection === "summary" && (
				<div className="grid gap-4 xl:grid-cols-3">
					<ChartCard
						title="Embudo 3DS"
						description="Resultado de las altas de tarjeta en el periodo."
					>
						<div className={`h-64 ${CHART_UI}`}>
							<ResponsiveContainer width="100%" height="100%">
								<BarChart
									data={analytics?.three_ds_funnel || []}
									layout="vertical"
									margin={{ left: 16, right: 8 }}
								>
									<CartesianGrid strokeDasharray="3 3" horizontal={false} />
									<XAxis type="number" allowDecimals={false} tick={{ fontSize: 11 }} />
									<YAxis type="category" dataKey="label" width={120} tick={{ fontSize: 11 }} />
									<Tooltip />
									<Bar dataKey="value" name="Sesiones" radius={[0, 6, 6, 0]}>
										{(analytics?.three_ds_funnel || []).map((row) => (
											<Cell
												key={row.key}
												fill={RESULT_COLORS[row.key] || DASHBOARD_COLORS.blue}
											/>
										))}
									</Bar>
								</BarChart>
							</ResponsiveContainer>
						</div>
					</ChartCard>

					<DonutCard
						title="Resultado de cobros"
						description="Aprobados, declinados y errores del periodo."
						data={analytics?.charge_results || []}
					/>

					<DonutCard
						title="Inventario de tokens"
						description="Estado actual de las tarjetas guardadas."
						data={(analytics?.inventory || []).filter((row) =>
							["active", "inactive"].includes(row.key),
						)}
					/>
				</div>
			)}

			{currentSection === "tokenizations" && (
				<div className="grid gap-4 xl:grid-cols-2">
					<ChartCard
						title="Altas de tokenización"
						description="Tarjetas guardadas por día."
					>
						{hasSeries(daily, ["tokens"]) ? (
							<div className={`h-72 ${CHART_UI}`}>
								<ResponsiveContainer width="100%" height="100%">
									<AreaChart data={daily}>
										<CartesianGrid strokeDasharray="3 3" vertical={false} />
										<XAxis dataKey="label" tick={{ fontSize: 11 }} />
										<YAxis allowDecimals={false} tick={{ fontSize: 11 }} width={32} />
										<Tooltip />
										<Area
											type="monotone"
											dataKey="tokens"
											name="Tokens"
											stroke={DASHBOARD_COLORS.blue}
											fill={DASHBOARD_COLORS.blue}
											fillOpacity={0.15}
										/>
									</AreaChart>
								</ResponsiveContainer>
							</div>
						) : (
							<EmptyChart />
						)}
					</ChartCard>

					<ChartCard
						title="Verificaciones 3DS"
						description="Sesiones iniciadas, completadas, rechazadas y fallidas."
					>
						{hasSeries(daily, ["three_ds"]) ? (
							<div className={`h-72 ${CHART_UI}`}>
								<ResponsiveContainer width="100%" height="100%">
									<LineChart data={daily}>
										<CartesianGrid strokeDasharray="3 3" vertical={false} />
										<XAxis dataKey="label" tick={{ fontSize: 11 }} />
										<YAxis allowDecimals={false} tick={{ fontSize: 11 }} width={32} />
										<Tooltip />
										<Legend />
										<Line type="monotone" dataKey="three_ds" name="Iniciadas" stroke={DASHBOARD_COLORS.blue} dot={false} />
										<Line type="monotone" dataKey="three_ds_completed" name="Completadas" stroke={DASHBOARD_COLORS.green} dot={false} />
										<Line type="monotone" dataKey="three_ds_declined" name="Rechazadas" stroke={DASHBOARD_COLORS.orange} dot={false} />
										<Line type="monotone" dataKey="three_ds_failed" name="Fallidas" stroke={DASHBOARD_COLORS.red} dot={false} />
									</LineChart>
								</ResponsiveContainer>
							</div>
						) : (
							<EmptyChart />
						)}
					</ChartCard>
				</div>
			)}

			{currentSection === "charges" && (
				<div className="grid gap-4 xl:grid-cols-2">
					<ChartCard
						title="Uso de tokens en cobros"
						description="Intentos de cobro con tarjeta tokenizada."
					>
						{hasSeries(daily, ["charges"]) ? (
							<div className={`h-72 ${CHART_UI}`}>
								<ResponsiveContainer width="100%" height="100%">
									<BarChart data={daily}>
										<CartesianGrid strokeDasharray="3 3" vertical={false} />
										<XAxis dataKey="label" tick={{ fontSize: 11 }} />
										<YAxis allowDecimals={false} tick={{ fontSize: 11 }} width={32} />
										<Tooltip />
										<Legend />
										<Bar dataKey="charges_approved" name="Aprobados" stackId="charges" fill={DASHBOARD_COLORS.green} />
										<Bar dataKey="charges_declined" name="Declinados" stackId="charges" fill={DASHBOARD_COLORS.orange} />
										<Bar dataKey="charges_error" name="Error" stackId="charges" fill={DASHBOARD_COLORS.red} />
									</BarChart>
								</ResponsiveContainer>
							</div>
						) : (
							<EmptyChart />
						)}
					</ChartCard>

					<ChartCard
						title="Monto aprobado"
						description="Suma diaria de cobros aprobados con token."
					>
						{hasSeries(daily, ["approved_amount"]) ? (
							<div className={`h-72 ${CHART_UI}`}>
								<ResponsiveContainer width="100%" height="100%">
									<AreaChart data={daily}>
										<CartesianGrid strokeDasharray="3 3" vertical={false} />
										<XAxis dataKey="label" tick={{ fontSize: 11 }} />
										<YAxis tick={{ fontSize: 11 }} width={56} />
										<Tooltip formatter={(value) => money(value)} />
										<Area
											type="monotone"
											dataKey="approved_amount"
											name="Monto"
											stroke={DASHBOARD_COLORS.green}
											fill={DASHBOARD_COLORS.green}
											fillOpacity={0.15}
										/>
									</AreaChart>
								</ResponsiveContainer>
							</div>
						) : (
							<EmptyChart />
						)}
					</ChartCard>
				</div>
			)}
		</section>
	);
}

function DonutCard({ title, description, data }) {
	const total = data.reduce((sum, row) => sum + Number(row.value || 0), 0);

	return (
		<ChartCard title={title} description={description}>
			{total === 0 ? (
				<EmptyChart />
			) : (
				<div className="grid gap-3 sm:grid-cols-2 sm:items-center">
					<div className="h-52">
						<ResponsiveContainer width="100%" height="100%">
							<PieChart>
								<Pie
									data={data}
									dataKey="value"
									nameKey="label"
									innerRadius={48}
									outerRadius={74}
									paddingAngle={2}
								>
									{data.map((row) => (
										<Cell
											key={row.key}
											fill={RESULT_COLORS[row.key] || DASHBOARD_COLORS.slate}
										/>
									))}
								</Pie>
								<Tooltip />
							</PieChart>
						</ResponsiveContainer>
					</div>
					<ul className="space-y-2 text-sm">
						{data.map((row) => (
							<li key={row.key} className="flex items-center justify-between gap-3">
								<span className="flex items-center gap-2 text-zinc-600 dark:text-zinc-300">
									<span
										className="size-2.5 rounded-full"
										style={{
											background:
												RESULT_COLORS[row.key] || DASHBOARD_COLORS.slate,
										}}
									/>
									{row.label}
								</span>
								<span className="tabular-nums text-zinc-900 dark:text-white">
									{row.value}
								</span>
							</li>
						))}
					</ul>
				</div>
			)}
		</ChartCard>
	);
}
