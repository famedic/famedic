import { Fragment, useEffect, useMemo, useState } from "react";
import { router, useForm } from "@inertiajs/react";
import AdminLayout from "@/Layouts/AdminLayout";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Heading } from "@/Components/Catalyst/heading";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import {
	Pagination,
	PaginationNext,
	PaginationPrevious,
} from "@/Components/Catalyst/pagination";
import {
	Table,
	TableBody,
	TableCell,
	TableHead,
	TableHeader,
	TableRow,
} from "@/Components/Catalyst/table";
import {
	Bar,
	BarChart,
	CartesianGrid,
	Line,
	LineChart,
	ResponsiveContainer,
	Tooltip,
	XAxis,
	YAxis,
} from "recharts";

const TABS = [
	{ id: "dashboard", label: "Dashboard" },
	{ id: "logs", label: "Bitácora" },
	{ id: "catalog", label: "Eventos y triggers" },
	{ id: "errors", label: "Errores" },
	{ id: "configuration", label: "Configuración" },
];

const STATUS_COLOR = {
	pending: "amber",
	processing: "sky",
	successful: "green",
	failed: "red",
	skipped: "zinc",
	retrying: "orange",
	uncertain: "yellow",
	implemented_active: "green",
	implemented_conditioned: "amber",
	not_implemented: "zinc",
};

const PARTY_COLOR = {
	cliente_identificado: "green",
	contacto_externo: "sky",
	identificacion_pendiente: "amber",
	evento_sin_cliente: "zinc",
	historico_sin_contexto: "zinc",
};

function statusLabel(status) {
	return (
		{
			pending: "Pendiente",
			processing: "Procesando",
			successful: "Exitoso",
			failed: "Fallido",
			skipped: "Omitido",
			retrying: "Reintentando",
			uncertain: "Incierto",
			implemented_active: "Implementado y activo",
			implemented_conditioned: "Implementado y condicionado",
			not_implemented: "No implementado",
		}[status] || status
	);
}

function entityLabel(entity) {
	if (!entity) {
		return "Sin entidad relacionada";
	}
	if (typeof entity === "string") {
		return entity === "— #—" ? "Sin entidad relacionada" : entity;
	}
	return entity.label || "Sin entidad relacionada";
}

function visit(filters, extra = {}) {
	router.get(
		route("admin.active-campaign-monitor.index"),
		{ ...filters, ...extra },
		{ preserveState: true, preserveScroll: true },
	);
}

function Kpi({ label, value, hint }) {
	return (
		<div className="rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
			<p className="text-xs text-zinc-500">{label}</p>
			<p className="truncate text-lg font-semibold text-zinc-950 dark:text-white">{value ?? "—"}</p>
			{hint ? <p className="text-[11px] leading-tight text-zinc-400">{hint}</p> : null}
		</div>
	);
}

function ChartCard({ title, data, dataKey = "value" }) {
	const empty = !data?.length || data.every((row) => !Number(row[dataKey]));
	return (
		<div className="rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900">
			<p className="mb-2 text-sm font-medium text-zinc-700 dark:text-zinc-200">{title}</p>
			{empty ? (
				<p className="flex h-36 items-center justify-center text-sm text-zinc-400">Sin datos en el periodo.</p>
			) : (
				<div className="h-36">
					<ResponsiveContainer width="100%" height="100%">
						<BarChart data={data}>
							<CartesianGrid strokeDasharray="3 3" vertical={false} />
							<XAxis dataKey="label" tick={{ fontSize: 10 }} interval={0} />
							<YAxis allowDecimals={false} tick={{ fontSize: 10 }} width={32} />
							<Tooltip />
							<Bar dataKey={dataKey} fill="#0f766e" radius={[4, 4, 0, 0]} />
						</BarChart>
					</ResponsiveContainer>
				</div>
			)}
		</div>
	);
}

function PartyCell({ party, filters }) {
	if (!party) {
		return <span className="text-xs text-zinc-400">Identificación pendiente</span>;
	}

	return (
		<div className="min-w-[11rem] max-w-[16rem]">
			<button
				type="button"
				className="block truncate text-left text-sm font-medium text-zinc-900 hover:underline dark:text-white"
				disabled={!party.customer_id}
				onClick={() =>
					party.customer_id
						? visit({ ...filters, tab: "logs", customer_id: party.customer_id, period: filters.period || "30d" })
						: null
				}
			>
				{party.name || party.label}
			</button>
			<p className="truncate text-[11px] text-zinc-500">{party.email_masked || "Sin correo interno"}</p>
			<p className="truncate text-[11px] text-zinc-400">
				{party.customer_id ? `Cliente #${party.customer_id}` : party.user_id ? `Usuario #${party.user_id}` : party.ac_contact_id ? `AC ${party.ac_contact_id}` : party.label}
			</p>
			<Badge color={PARTY_COLOR[party.status] || "zinc"}>{party.label}</Badge>
		</div>
	);
}

function Filters({ filters, filterOptions, extra = false }) {
	const advancedOpenDefault = Boolean(
		filters.correlation_id ||
			filters.user_id ||
			filters.purchase_id ||
			filters.cart_id ||
			filters.tag ||
			filters.job ||
			filters.http_status ||
			filters.operation ||
			filters.ac_contact_id,
	);
	const [open, setOpen] = useState(advancedOpenDefault);
	const form = useForm({
		tab: filters.tab,
		view: filters.view || "events",
		period: filters.period || "today",
		from: filters.from || "",
		to: filters.to || "",
		status: filters.status || "",
		event: filters.event || "",
		operation: filters.operation || "",
		environment: filters.environment || "",
		q: filters.q || "",
		customer_id: filters.customer_id || "",
		purchase_id: filters.purchase_id || "",
		cart_id: filters.cart_id || "",
		correlation_id: filters.correlation_id || "",
		user_id: filters.user_id || "",
		tag: filters.tag || "",
		job: filters.job || "",
		http_status: filters.http_status || "",
		ac_contact_id: filters.ac_contact_id || "",
	});

	return (
		<form
			className="space-y-2"
			onSubmit={(e) => {
				e.preventDefault();
				form.get(route("admin.active-campaign-monitor.index"), { preserveState: true });
			}}
		>
			{extra ? (
				<div className="flex flex-wrap items-end gap-2">
					<div className="min-w-[16rem] flex-1">
						<Input
							placeholder="Buscar cliente, correo, teléfono, IDs, correlation o etiqueta"
							value={form.data.q}
							onChange={(e) => form.setData("q", e.target.value)}
						/>
					</div>
					<Button type="submit">Buscar</Button>
					<Button type="button" outline onClick={() => visit({ tab: filters.tab, view: form.data.view, period: "today" })}>
						Limpiar
					</Button>
				</div>
			) : null}
			<div className="flex flex-wrap items-end gap-2">
				<Select value={form.data.period} onChange={(e) => form.setData("period", e.target.value)}>
					{(filterOptions?.periods || []).map((period) => (
						<option key={period.value} value={period.value}>
							{period.label}
						</option>
					))}
				</Select>
				{form.data.period === "custom" ? (
					<>
						<Input type="date" value={form.data.from} onChange={(e) => form.setData("from", e.target.value)} />
						<Input type="date" value={form.data.to} onChange={(e) => form.setData("to", e.target.value)} />
					</>
				) : null}
				<Select value={form.data.status} onChange={(e) => form.setData("status", e.target.value)}>
					<option value="">Estado</option>
					{(filterOptions?.statuses || []).map((status) => (
						<option key={status} value={status}>
							{statusLabel(status)}
						</option>
					))}
				</Select>
				{extra ? (
					<Select value={form.data.view} onChange={(e) => form.setData("view", e.target.value)}>
						<option value="events">Vista por eventos</option>
						<option value="requests">Vista por solicitudes</option>
					</Select>
				) : (
					<Input placeholder="Evento" value={form.data.event} onChange={(e) => form.setData("event", e.target.value)} />
				)}
				{!extra ? <Button type="submit">Filtrar</Button> : null}
				{extra ? (
					<Button type="button" plain onClick={() => setOpen((value) => !value)}>
						{open ? "Ocultar filtros avanzados" : "Filtros avanzados"}
					</Button>
				) : null}
			</div>
			{extra && open ? (
				<div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
					<Input placeholder="Evento técnico" value={form.data.event} onChange={(e) => form.setData("event", e.target.value)} />
					<Input placeholder="Correlation ID" value={form.data.correlation_id} onChange={(e) => form.setData("correlation_id", e.target.value)} />
					<Input placeholder="ID cliente" value={form.data.customer_id} onChange={(e) => form.setData("customer_id", e.target.value)} />
					<Input placeholder="ID usuario" value={form.data.user_id} onChange={(e) => form.setData("user_id", e.target.value)} />
					<Input placeholder="ID compra" value={form.data.purchase_id} onChange={(e) => form.setData("purchase_id", e.target.value)} />
					<Input placeholder="ID carrito" value={form.data.cart_id} onChange={(e) => form.setData("cart_id", e.target.value)} />
					<Input placeholder="ID contacto AC" value={form.data.ac_contact_id} onChange={(e) => form.setData("ac_contact_id", e.target.value)} />
					<Input placeholder="Etiqueta" value={form.data.tag} onChange={(e) => form.setData("tag", e.target.value)} />
					<Input placeholder="Job" value={form.data.job} onChange={(e) => form.setData("job", e.target.value)} />
					<Input placeholder="HTTP" value={form.data.http_status} onChange={(e) => form.setData("http_status", e.target.value)} />
					<Input placeholder="Operación" value={form.data.operation} onChange={(e) => form.setData("operation", e.target.value)} />
				</div>
			) : null}
		</form>
	);
}

function DetailPanel({ log, onClose }) {
	const [tab, setTab] = useState("summary");
	if (!log) return null;

	const copyJson = async (value) => {
		await navigator.clipboard.writeText(JSON.stringify(value ?? {}, null, 2));
	};

	return (
		<div className="fixed inset-0 z-40 flex justify-end">
			<button type="button" className="h-full flex-1 bg-zinc-950/30" onClick={onClose} aria-label="Cerrar detalle" />
			<div className="flex h-full w-full max-w-2xl flex-col border-l border-zinc-200 bg-white shadow-xl dark:border-zinc-700 dark:bg-zinc-950">
				<div className="flex items-start justify-between gap-3 border-b border-zinc-200 p-4 dark:border-zinc-700">
					<div className="min-w-0">
						<p className="text-sm text-zinc-500">Operación #{log.id}</p>
						<h2 className="truncate text-lg font-semibold">{log.functional_name || log.business_event}</h2>
						<p className="text-xs text-zinc-500">{log.business_event}</p>
						<Badge color={STATUS_COLOR[log.status] || "zinc"}>{statusLabel(log.status)}</Badge>
					</div>
					<Button outline onClick={onClose}>
						Cerrar
					</Button>
				</div>
				<div className="flex gap-1 overflow-x-auto border-b border-zinc-200 px-4 py-2 text-sm dark:border-zinc-700">
					{[
						["summary", "Resumen"],
						["request", "Información enviada"],
						["response", "Respuesta"],
						["trace", "Trazabilidad"],
					].map(([id, label]) => (
						<button
							key={id}
							type="button"
							className={`whitespace-nowrap rounded px-2 py-1 ${tab === id ? "bg-zinc-900 text-white dark:bg-white dark:text-zinc-900" : "text-zinc-600"}`}
							onClick={() => setTab(id)}
						>
							{label}
						</button>
					))}
				</div>
				<div className="flex-1 overflow-y-auto p-4 text-sm">
					{tab === "summary" ? (
						<dl className="grid grid-cols-[9rem_1fr] gap-y-2">
							<dt className="text-zinc-500">Cliente</dt>
							<dd>
								<div>{log.party?.name || log.party?.label || "—"}</div>
								<div className="text-xs text-zinc-500">{log.email_masked || log.party?.email_masked}</div>
							</dd>
							<dt className="text-zinc-500">ID cliente</dt>
							<dd>{log.customer_id || "—"}</dd>
							<dt className="text-zinc-500">ID usuario</dt>
							<dd>{log.user_id || "—"}</dd>
							<dt className="text-zinc-500">Contacto AC</dt>
							<dd>{log.ac_contact_id || "—"}</dd>
							<dt className="text-zinc-500">Teléfono</dt>
							<dd>{log.phone_masked || "—"}</dd>
							<dt className="text-zinc-500">Trigger</dt>
							<dd className="break-all">{log.trigger_name || "—"}</dd>
							<dt className="text-zinc-500">Fecha</dt>
							<dd>{log.requested_at}</dd>
							<dt className="text-zinc-500">Entidad</dt>
							<dd>{entityLabel(log.entity)}</dd>
							<dt className="text-zinc-500">Carrito</dt>
							<dd>{log.cart_id || "—"}</dd>
							<dt className="text-zinc-500">Compra</dt>
							<dd>{log.purchase_id ? `${log.purchase_type || "compra"} #${log.purchase_id}` : "—"}</dd>
							<dt className="text-zinc-500">Etiqueta</dt>
							<dd>{(log.tags || []).join(", ") || "—"}</dd>
							<dt className="text-zinc-500">Job</dt>
							<dd className="break-all">{log.job_class || "—"}</dd>
							<dt className="text-zinc-500">Duración</dt>
							<dd>{log.duration_ms != null ? `${log.duration_ms} ms` : "—"}</dd>
							<dt className="text-zinc-500">Correlation</dt>
							<dd className="break-all">{log.correlation_id}</dd>
							<dt className="text-zinc-500">Origen</dt>
							<dd>{log.origin || "—"}</dd>
							{log.skip_reason ? (
								<>
									<dt className="text-zinc-500">Omisión</dt>
									<dd>{log.skip_reason}</dd>
								</>
							) : null}
							<dt className="text-zinc-500">Nota tags</dt>
							<dd className="text-xs text-zinc-500">{log.tags_notice}</dd>
						</dl>
					) : null}
					{tab === "summary" ? (
						<div className="mt-4 flex flex-wrap gap-2">
							{log.links?.customer ? (
								<Button href={log.links.customer} outline>
									Cliente
								</Button>
							) : null}
							{log.links?.user ? (
								<Button href={log.links.user} outline>
									Usuario
								</Button>
							) : null}
							{log.links?.purchase ? (
								<Button href={log.links.purchase} outline>
									Compra
								</Button>
							) : null}
							{log.links?.cart ? (
								<Button href={log.links.cart} outline>
									Carrito
								</Button>
							) : null}
							{log.links?.job ? (
								<Button href={log.links.job} outline>
									Jobs
								</Button>
							) : null}
							{log.links?.monitor_history ? (
								<Button href={log.links.monitor_history} outline>
									Historial AC
								</Button>
							) : null}
						</div>
					) : null}
					{tab === "request" ? (
						<div className="space-y-3">
							<p className="rounded bg-amber-50 p-2 text-amber-800 dark:bg-amber-950 dark:text-amber-200">{log.payload_notice}</p>
							<p>
								{log.http_method} {log.endpoint}
							</p>
							<p>Operación: {log.operation_type}</p>
							<p>Campos: {(log.fields_sent || []).join(", ") || "—"}</p>
							<p>Tags: {(log.tags || []).join(", ") || "—"}</p>
							<p>Listas: {(log.lists || []).join(", ") || "—"}</p>
							<p>Custom fields: {(log.custom_fields || []).join(", ") || "—"}</p>
							<Button outline onClick={() => copyJson(log.request_payload)}>
								Copiar JSON
							</Button>
							<pre className="overflow-x-auto whitespace-pre-wrap break-all rounded bg-zinc-50 p-3 text-xs dark:bg-zinc-900">
								{JSON.stringify(log.request_payload ?? {}, null, 2)}
							</pre>
						</div>
					) : null}
					{tab === "response" ? (
						<div className="space-y-3">
							<p>HTTP: {log.http_status ?? "—"}</p>
							<p>Clasificación: {log.result_classification || "—"}</p>
							<p>Error: {log.error_message || "—"}</p>
							<p>Duración: {log.duration_ms != null ? `${log.duration_ms} ms` : "—"}</p>
							<Button outline onClick={() => copyJson(log.response_payload)}>
								Copiar JSON
							</Button>
							<pre className="overflow-x-auto whitespace-pre-wrap break-all rounded bg-zinc-50 p-3 text-xs dark:bg-zinc-900">
								{JSON.stringify(log.response_payload ?? {}, null, 2)}
							</pre>
						</div>
					) : null}
					{tab === "trace" ? (
						<div className="space-y-2">
							<p>Evento: {log.related?.event?.business_event || log.business_event}</p>
							<p>Intentos del evento: {log.related?.event?.attempts ?? log.attempt}</p>
							{(log.related?.timeline || []).map((item) => (
								<div key={item.id} className="rounded border border-zinc-200 p-2 dark:border-zinc-700">
									#{item.id} · {item.kind} · {item.operation} · {statusLabel(item.status)} · intento {item.attempt} · HTTP {item.http_status ?? "—"}
								</div>
							))}
						</div>
					) : null}
				</div>
			</div>
		</div>
	);
}

function HistoryPanel({ history, filters, onClose }) {
	if (!history) {
		return null;
	}

	return (
		<div className="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
			<div className="mb-3 flex items-start justify-between gap-3">
				<div>
					<p className="text-sm font-semibold">Historial ActiveCampaign</p>
					<p className="text-sm">{history.party?.name}</p>
					<p className="text-xs text-zinc-500">{history.party?.email_masked}</p>
					<p className="text-xs text-zinc-400">Contacto externo: {history.ac_contact_id || "no registrado"}</p>
				</div>
				<Button outline onClick={onClose}>
					Cerrar
				</Button>
			</div>
			<div className="mb-3 grid gap-2 sm:grid-cols-4">
				<Kpi label="Eventos" value={history.totals?.events} />
				<Kpi label="Solicitudes" value={history.totals?.requests} />
				<Kpi label="Exitosas" value={history.totals?.successful} />
				<Kpi label="Fallidas" value={history.totals?.failed} />
			</div>
			<p className="text-xs text-zinc-500">Última actividad: {history.last_activity_at || "—"}</p>
			<p className="mt-2 text-xs text-amber-800 dark:text-amber-200">{history.tags_notice}</p>
			<p className="mt-1 text-xs text-zinc-500">Etiquetas observadas: {(history.tags_observed || []).join(", ") || "ninguna"}</p>
			<div className="mt-3 space-y-2">
				{(history.entries || []).map((entry) => (
					<div key={entry.id} className="rounded border border-zinc-200 p-2 text-xs dark:border-zinc-700">
						<div className="flex flex-wrap items-center justify-between gap-2">
							<span className="font-medium">{entry.functional_name || entry.business_event}</span>
							<Badge color={STATUS_COLOR[entry.status] || "zinc"}>{statusLabel(entry.status)}</Badge>
						</div>
						<div className="text-zinc-500">
							{entry.requested_at} · {entry.operation_type} · {entityLabel(entry.entity)}
						</div>
						<Button outline onClick={() => visit({ ...filters, tab: "logs", log_id: entry.id })}>
							Ver operación
						</Button>
					</div>
				))}
			</div>
		</div>
	);
}

function EventsTable({ events, filters, expandedId, onToggle }) {
	if (!events?.data?.length) {
		return <p className="p-4 text-sm text-zinc-500">Sin registros para los filtros actuales.</p>;
	}

	return (
		<Table className="min-w-full">
			<TableHead>
				<TableRow>
					<TableHeader>Fecha</TableHeader>
					<TableHeader>Cliente</TableHeader>
					<TableHeader>Evento</TableHeader>
					<TableHeader>Entidad</TableHeader>
					<TableHeader>Solicitudes</TableHeader>
					<TableHeader>Estado</TableHeader>
					<TableHeader>Duración</TableHeader>
					<TableHeader></TableHeader>
				</TableRow>
			</TableHead>
			<TableBody>
				{events.data.map((row) => (
					<Fragment key={row.id}>
						<TableRow>
							<TableCell className="whitespace-nowrap text-xs">{row.started_at}</TableCell>
							<TableCell>
								<PartyCell party={row.party} filters={filters} />
							</TableCell>
							<TableCell className="min-w-[10rem] max-w-[14rem]">
								<div className="text-sm font-medium">{row.functional_name}</div>
								<div className="text-[11px] text-zinc-500">{row.business_event}</div>
							</TableCell>
							<TableCell className="max-w-[9rem] truncate text-xs">{entityLabel(row.entity)}</TableCell>
							<TableCell className="text-xs">{row.request_count}</TableCell>
							<TableCell>
								<Badge color={STATUS_COLOR[row.status] || "zinc"}>{statusLabel(row.status)}</Badge>
							</TableCell>
							<TableCell className="whitespace-nowrap text-xs" title={row.duration_definition}>
								{row.duration_ms != null ? `${row.duration_ms} ms` : "—"}
							</TableCell>
							<TableCell>
								<Button outline onClick={() => onToggle(row.id)}>
									{expandedId === row.id ? "Ocultar" : "Operaciones"}
								</Button>
							</TableCell>
						</TableRow>
						{expandedId === row.id
							? (row.logs || []).map((log) => (
									<TableRow key={`op-${log.id}`}>
										<TableCell className="text-xs text-zinc-500">{log.requested_at}</TableCell>
										<TableCell className="text-xs text-zinc-500">intento {log.attempt || 1}</TableCell>
										<TableCell className="text-xs">{log.operation_type}</TableCell>
										<TableCell className="text-xs">{(log.tags || []).join(", ") || "—"}</TableCell>
										<TableCell className="text-xs">{log.http_status ?? "—"}</TableCell>
										<TableCell>
											<Badge color={STATUS_COLOR[log.status] || "zinc"}>{statusLabel(log.status)}</Badge>
										</TableCell>
										<TableCell className="text-xs">{log.duration_ms != null ? `${log.duration_ms} ms` : "—"}</TableCell>
										<TableCell>
											<Button outline onClick={() => visit({ ...filters, tab: "logs", view: "events", log_id: log.id })}>
												Ver
											</Button>
										</TableCell>
									</TableRow>
								))
							: null}
					</Fragment>
				))}
			</TableBody>
		</Table>
	);
}

function RequestsTable({ logs, filters }) {
	if (!logs?.data?.length) {
		return <p className="p-4 text-sm text-zinc-500">Sin registros para los filtros actuales.</p>;
	}

	return (
		<Table className="min-w-full">
			<TableHead>
				<TableRow>
					<TableHeader>Fecha</TableHeader>
					<TableHeader>Cliente</TableHeader>
					<TableHeader>Evento</TableHeader>
					<TableHeader>Operación</TableHeader>
					<TableHeader>Entidad</TableHeader>
					<TableHeader>Estado</TableHeader>
					<TableHeader>HTTP</TableHeader>
					<TableHeader></TableHeader>
				</TableRow>
			</TableHead>
			<TableBody>
				{logs.data.map((row) => (
					<TableRow key={row.id}>
						<TableCell className="whitespace-nowrap text-xs">{row.requested_at}</TableCell>
						<TableCell>
							<PartyCell party={row.party} filters={filters} />
						</TableCell>
						<TableCell className="min-w-[10rem] max-w-[14rem]">
							<div className="text-sm font-medium">{row.functional_name}</div>
							<div className="text-[11px] text-zinc-500">{row.business_event}</div>
						</TableCell>
						<TableCell className="max-w-[9rem] truncate text-xs">{row.operation_type}</TableCell>
						<TableCell className="max-w-[9rem] truncate text-xs">{entityLabel(row.entity)}</TableCell>
						<TableCell>
							<Badge color={STATUS_COLOR[row.status] || "zinc"}>{statusLabel(row.status)}</Badge>
						</TableCell>
						<TableCell>{row.http_status ?? "—"}</TableCell>
						<TableCell>
							<Button outline onClick={() => visit({ ...filters, tab: "logs", view: "requests", log_id: row.id })}>
								Ver
							</Button>
						</TableCell>
					</TableRow>
				))}
			</TableBody>
		</Table>
	);
}

export default function ActiveCampaignMonitor({
	tab,
	filters,
	tablesReady,
	timezone,
	dashboard,
	logs,
	events,
	catalog,
	errors,
	configuration,
	selectedLog,
	customerHistory,
	filterOptions,
	hasSyntheticPreview,
	view,
}) {
	const [loading, setLoading] = useState(false);
	const [expandedId, setExpandedId] = useState(null);
	const kpis = dashboard?.kpis || {};
	const currentView = view || filters?.view || "events";
	const applied = useMemo(
		() =>
			Object.entries(filters || {}).filter(
				([key, value]) => value && !["tab", "log_id", "event_id", "view"].includes(key) && value !== "today",
			),
		[filters],
	);

	useEffect(() => {
		const stopStart = router.on("start", () => setLoading(true));
		const stopFinish = router.on("finish", () => setLoading(false));
		return () => {
			stopStart();
			stopFinish();
		};
	}, []);

	return (
		<AdminLayout title="Monitor ActiveCampaign">
			<div className="space-y-4">
				<div className="flex flex-wrap items-start justify-between gap-3">
					<div>
						<Heading>Monitor ActiveCampaign</Heading>
						<p className="text-sm text-zinc-500">Horario {timezone}. La bitácora no altera los envíos.</p>
					</div>
					{tab === "logs" ? (
						<Button href={route("admin.active-campaign-monitor.export", filters)} outline>
							Exportar CSV
						</Button>
					) : null}
				</div>

				{loading ? <p className="text-sm text-zinc-500">Cargando…</p> : null}

				{!tablesReady ? (
					<div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
						Las tablas del monitor aún no existen. Ejecuta la migración en una base aislada.
					</div>
				) : null}

				{hasSyntheticPreview ? (
					<div className="rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">
						Hay registros sintéticos (origen synthetic_preview). No son envíos reales a ActiveCampaign.
					</div>
				) : null}

				<div className="flex flex-wrap gap-2">
					{TABS.map((item) => (
						<Button
							key={item.id}
							{...(tab === item.id ? {} : { outline: true })}
							onClick={() => visit({ ...filters, tab: item.id, log_id: undefined, event_id: undefined })}
						>
							{item.label}
						</Button>
					))}
				</div>

				{tab !== "catalog" && tab !== "configuration" ? <Filters filters={filters} filterOptions={filterOptions} extra={tab === "logs"} /> : null}

				{applied.length ? (
					<div className="flex flex-wrap gap-2 text-xs">
						{applied.map(([key, value]) => (
							<Badge key={key} color="zinc">
								{key}: {String(value)}
							</Badge>
						))}
					</div>
				) : null}

				{tab === "dashboard" && dashboard ? (
					<div className="space-y-4">
						<div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
							<Kpi label="Eventos de negocio" value={kpis.business_events} hint="Correlation IDs únicos" />
							<Kpi label="Solicitudes enviadas" value={kpis.http_requests} hint="HTTP reales" />
							<Kpi label="Exitosas" value={kpis.successful_requests} />
							<Kpi label="Fallidas" value={kpis.failed_requests} />
							<Kpi label="Omitidas" value={kpis.skipped_operations} hint="No cuentan como HTTP" />
							<Kpi label="Pendientes" value={kpis.pending_operations} />
							<Kpi label="Reintentos" value={kpis.retries} hint="Intentos > 1" />
							<Kpi label="Contactos únicos" value={kpis.unique_contacts} />
							<Kpi label="Tasa de éxito" value={kpis.success_rate != null ? `${kpis.success_rate}%` : "—"} />
							<Kpi label="Duración promedio" value={kpis.avg_duration_ms != null ? `${kpis.avg_duration_ms} ms` : "—"} />
							<Kpi label="P95 duración" value={kpis.p95_duration_ms != null ? `${kpis.p95_duration_ms} ms` : "—"} />
							<Kpi label="Último éxito" value={kpis.last_success_at} />
							<Kpi label="Último error" value={kpis.last_error_at} hint={kpis.last_error_message} />
						</div>
						<div className="grid gap-3 lg:grid-cols-2">
							<ChartCard title="Actividad por hora" data={dashboard.charts?.by_hour} />
							<ChartCard title="Actividad por día" data={dashboard.charts?.by_day} />
							<ChartCard title="Exitosas y fallidas" data={dashboard.charts?.success_vs_failed} />
							<ChartCard title="Por tipo de operación" data={dashboard.charts?.by_operation} />
							<ChartCard title="Eventos más frecuentes" data={dashboard.charts?.by_event} />
							<ChartCard title="Etiquetas más utilizadas" data={dashboard.charts?.top_tags} />
							<ChartCard title="Principales errores" data={dashboard.charts?.top_errors} />
							<div className="rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900">
								<p className="mb-2 text-sm font-medium">Tendencia de tiempos de respuesta</p>
								<div className="h-36">
									<ResponsiveContainer width="100%" height="100%">
										<LineChart data={dashboard.charts?.duration_trend || []}>
											<CartesianGrid strokeDasharray="3 3" vertical={false} />
											<XAxis dataKey="label" tick={{ fontSize: 10 }} />
											<YAxis tick={{ fontSize: 10 }} width={36} />
											<Tooltip />
											<Line type="monotone" dataKey="value" stroke="#0f766e" dot={false} />
										</LineChart>
									</ResponsiveContainer>
								</div>
							</div>
						</div>
					</div>
				) : null}

				{tab === "logs" ? (
					<div className="space-y-3">
						{customerHistory ? (
							<HistoryPanel
								history={customerHistory}
								filters={filters}
								onClose={() => visit({ ...filters, tab: "logs", customer_id: undefined })}
							/>
						) : null}
						<div className="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
							{currentView === "requests" ? (
								<RequestsTable logs={logs} filters={filters} />
							) : (
								<EventsTable
									events={events}
									filters={filters}
									expandedId={expandedId}
									onToggle={(id) => setExpandedId((current) => (current === id ? null : id))}
								/>
							)}
							{(currentView === "requests" ? logs?.links : events?.links) ? (
								<div className="flex justify-end gap-2 p-3">
									<Pagination>
										{(currentView === "requests" ? logs.prev_page_url : events?.prev_page_url) ? (
											<PaginationPrevious href={currentView === "requests" ? logs.prev_page_url : events.prev_page_url} />
										) : null}
										{(currentView === "requests" ? logs.next_page_url : events?.next_page_url) ? (
											<PaginationNext href={currentView === "requests" ? logs.next_page_url : events.next_page_url} />
										) : null}
									</Pagination>
								</div>
							) : null}
						</div>
					</div>
				) : null}

				{tab === "catalog" ? (
					<div className="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
						<Table>
							<TableHead>
								<TableRow>
									<TableHeader>Evento</TableHeader>
									<TableHeader>Trigger</TableHeader>
									<TableHeader>Operación y datos</TableHeader>
									<TableHeader>Estado</TableHeader>
									<TableHeader>Actividad</TableHeader>
								</TableRow>
							</TableHead>
							<TableBody>
								{(catalog || []).map((row) => (
									<TableRow key={row.key}>
										<TableCell className="min-w-[12rem] max-w-[16rem] whitespace-normal">
											<div className="font-medium">{row.functional_name}</div>
											<div className="text-xs text-zinc-500">
												{row.key} · {row.execution}
											</div>
											<div className="text-xs text-zinc-500">{row.condition}</div>
										</TableCell>
										<TableCell className="min-w-[12rem] max-w-[18rem] whitespace-normal text-xs">{row.trigger}</TableCell>
										<TableCell className="min-w-[14rem] max-w-[20rem] whitespace-normal text-xs">
											<div>{row.operation}</div>
											<div className="text-zinc-500">Tags: {row.tags || "—"}</div>
											<div className="text-zinc-500">Campos: {row.payload}</div>
											{row.config ? <div className="text-zinc-500">{row.config}</div> : null}
										</TableCell>
										<TableCell>
											<Badge color={STATUS_COLOR[row.status] || "zinc"}>{statusLabel(row.status)}</Badge>
										</TableCell>
										<TableCell className="whitespace-nowrap text-xs">
											<div>
												{row.observed_executions} ejec. · {row.observed_errors} err.
											</div>
											<div className="text-zinc-500">{row.last_observed_at || "Sin observación"}</div>
											{row.activity_note ? <div className="max-w-[12rem] whitespace-normal text-zinc-400">{row.activity_note}</div> : null}
										</TableCell>
									</TableRow>
								))}
							</TableBody>
						</Table>
					</div>
				) : null}

				{tab === "errors" ? (
					<div className="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
						<Table>
							<TableHead>
								<TableRow>
									<TableHeader>Categoría</TableHeader>
									<TableHeader>Operación</TableHeader>
									<TableHeader>Ocurrencias</TableHeader>
									<TableHeader>Primera</TableHeader>
									<TableHeader>Última</TableHeader>
									<TableHeader>Eventos</TableHeader>
									<TableHeader></TableHeader>
								</TableRow>
							</TableHead>
							<TableBody>
								{(errors || []).length === 0 ? (
									<TableRow>
										<TableCell colSpan={7}>Sin errores en el periodo.</TableCell>
									</TableRow>
								) : (
									errors.map((row, index) => (
										<TableRow key={`${row.error_category}-${index}`}>
											<TableCell>{row.error_category}</TableCell>
											<TableCell className="max-w-[10rem] truncate text-xs">{row.operation_type}</TableCell>
											<TableCell>{row.occurrences}</TableCell>
											<TableCell className="whitespace-nowrap text-xs">{row.first_seen}</TableCell>
											<TableCell className="whitespace-nowrap text-xs">{row.last_seen}</TableCell>
											<TableCell className="max-w-[12rem] truncate text-xs">{row.events}</TableCell>
											<TableCell>
												<Button outline onClick={() => visit({ ...filters, tab: "logs", view: "requests", log_id: row.sample_id })}>
													Detalle
												</Button>
											</TableCell>
										</TableRow>
									))
								)}
							</TableBody>
						</Table>
					</div>
				) : null}

				{tab === "configuration" && configuration ? (
					<div className="grid gap-2 md:grid-cols-2">
						<Kpi label="Integración" value={configuration.integration_enabled ? "Habilitada" : "Deshabilitada"} />
						<Kpi label="Ambiente" value={configuration.environment} />
						<Kpi label="Host" value={configuration.host || "No configurado"} />
						<Kpi label="Cola" value={configuration.queue} />
						<Kpi label="Monitoreo" value={configuration.monitor_enabled ? "Habilitado" : "Deshabilitado"} />
						<Kpi label="Retención detalle" value={`${configuration.retention_detail_days} días`} />
						<Kpi label="Retención métricas" value={`${configuration.retention_metrics_days} días`} />
						<Kpi label="Inicio de captura" value={configuration.capture_started_at || "Aún no hay registros"} />
						<div className="rounded-lg border border-zinc-200 p-3 text-sm md:col-span-2 dark:border-zinc-700">
							<p>Carritos abandonados legacy: {configuration.abandoned_carts?.legacy_enabled ? "activo" : "inactivo"} · {configuration.abandoned_carts?.legacy_minutes} min</p>
							<p>Detector interno: {configuration.abandoned_carts?.detector_minutes} min</p>
							<p>Outbox: {configuration.abandoned_carts?.outbox_enabled ? "activo" : "inactivo"}</p>
							<p>Quitar tag: {configuration.abandoned_carts?.tag_remove_enabled ? "activo" : "inactivo"}</p>
							<p>Site events: {configuration.abandoned_carts?.site_events_enabled ? "activo" : "inactivo"}</p>
							<p>Cupones: {configuration.coupons_enabled ? "activos" : "inactivos"}</p>
							<p>Cobertura: {configuration.coverage}</p>
							<p>Credenciales presentes: {configuration.credentials_present ? "sí" : "no"} (el valor nunca se muestra)</p>
							<p>Reintentos outbox: {configuration.retries?.tries} intentos / backoff {configuration.retries?.backoff_seconds}s</p>
							<p>{configuration.timeouts}</p>
							{configuration.coverage_gap ? <p className="text-amber-700">Hay pérdida de cobertura de auditoría.</p> : null}
						</div>
					</div>
				) : null}
			</div>
			<DetailPanel log={selectedLog} onClose={() => visit({ ...filters, tab: "logs", log_id: undefined })} />
		</AdminLayout>
	);
}
