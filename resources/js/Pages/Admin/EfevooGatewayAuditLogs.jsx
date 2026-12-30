import { useMemo, useState } from "react";
import { useForm } from "@inertiajs/react";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text, Strong } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import {
	Table,
	TableBody,
	TableCell,
	TableHead,
	TableHeader,
	TableRow,
} from "@/Components/Catalyst/table";
import SearchInput from "@/Components/Admin/SearchInput";
import FilterCountBadge from "@/Components/Admin/FilterCountBadge";
import PaginatedTable from "@/Components/Admin/PaginatedTable";
import CustomerInfo from "@/Components/CustomerInfo";

const operationLabels = {
	"3ds_init": "Alta 3DS",
	tokenize: "Tokenización",
	tokenize_reuse: "Tarjeta reutilizada",
	charge: "Cobro",
	refund: "Reembolso",
};

function formatAmount(cents) {
	if (cents === null || cents === undefined) {
		return "N/D";
	}

	return `$${(cents / 100).toFixed(2)}`;
}

export default function EfevooGatewayAuditLogs({
	logs,
	filters,
	operations,
	statuses,
	channels,
	summary,
}) {
	const { data, setData, get, processing } = useForm({
		search: filters.search || "",
		operation: filters.operation || "",
		status: filters.status || "",
		source_channel: filters.source_channel || "",
		amount_anomaly: filters.amount_anomaly || "",
		card_last_four: filters.card_last_four || "",
	});

	const [showFilters, setShowFilters] = useState(false);

	const updateResults = (e) => {
		e.preventDefault();
		if (!processing && showUpdateButton) {
			get(route("admin.efevoo-audit.index"), {
				preserveState: true,
			});
		}
	};

	const showUpdateButton = useMemo(
		() =>
			(data.search || "") !== (filters.search || "") ||
			(data.operation || "") !== (filters.operation || "") ||
			(data.status || "") !== (filters.status || "") ||
			(data.source_channel || "") !== (filters.source_channel || "") ||
			(data.amount_anomaly || "") !== (filters.amount_anomaly || "") ||
			(data.card_last_four || "") !== (filters.card_last_four || ""),
		[data, filters],
	);

	const filtersCount = useMemo(
		() =>
			[
				"search",
				"operation",
				"status",
				"source_channel",
				"amount_anomaly",
				"card_last_four",
			].filter((key) => filters[key]).length,
		[filters],
	);

	return (
		<AdminLayout title="Auditoría de cobros Efevoo">
			<div className="space-y-6">
				<div className="flex flex-wrap items-center gap-4 justify-between">
					<div>
						<Heading>Auditoría de cobros Efevoo</Heading>
						<Text className="mt-1">
							Cada intento se registra antes de enviarlo al
							procesador. Si un cargo aparece en el estado de
							cuenta y no está aquí, no salió de esta aplicación.
						</Text>
					</div>

					<div className="flex items-center gap-3">
						<SearchInput
							value={data.search}
							onChange={(value) => setData("search", value)}
							placeholder="Buscar por últimos 4, referencia o cliente..."
						/>
						<Button
							outline
							type="button"
							onClick={() => setShowFilters((v) => !v)}
						>
							Filtros
							<FilterCountBadge count={filtersCount} />
						</Button>
						<Button
							className="max-md:w-full"
							disabled={processing || !showUpdateButton}
							onClick={updateResults}
						>
							Actualizar resultados
						</Button>
					</div>
				</div>

				<div className="grid gap-3 md:grid-cols-4">
					<SummaryCard label="Registros" value={summary.total} />
					<SummaryCard label="Altas de tarjeta" value={summary.enrollment} />
					<SummaryCard label="Montos anómalos" value={summary.anomalies} />
					<SummaryCard label="Origen job/consola" value={summary.non_http} />
				</div>

				{showFilters && (
					<div className="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900 space-y-3">
						<div className="grid gap-4 md:grid-cols-3">
							<FilterSelect
								label="Operación"
								value={data.operation}
								onChange={(value) => setData("operation", value)}
								options={operations}
								labels={operationLabels}
							/>
							<FilterSelect
								label="Estatus"
								value={data.status}
								onChange={(value) => setData("status", value)}
								options={statuses}
							/>
							<FilterSelect
								label="Origen"
								value={data.source_channel}
								onChange={(value) => setData("source_channel", value)}
								options={channels}
							/>
							<div className="space-y-1">
								<Text className="text-sm font-medium">Últimos 4</Text>
								<input
									value={data.card_last_four}
									onChange={(e) =>
										setData("card_last_four", e.target.value)
									}
									maxLength={4}
									className="w-full rounded-md border border-zinc-300 bg-white px-2 py-1 text-sm dark:border-zinc-600 dark:bg-zinc-800"
								/>
							</div>
							<div className="space-y-1">
								<Text className="text-sm font-medium">Anomalías</Text>
								<select
									value={data.amount_anomaly}
									onChange={(e) =>
										setData("amount_anomaly", e.target.value)
									}
									className="w-full rounded-md border border-zinc-300 bg-white px-2 py-1 text-sm dark:border-zinc-600 dark:bg-zinc-800"
								>
									<option value="">Todas</option>
									<option value="1">Solo montos anómalos</option>
								</select>
							</div>
						</div>
					</div>
				)}

				<PaginatedTable paginatedData={logs}>
					<Table>
						<TableHead>
							<TableRow>
								<TableHeader>Inicio</TableHeader>
								<TableHeader>Cliente</TableHeader>
								<TableHeader>Operación</TableHeader>
								<TableHeader>Monto</TableHeader>
								<TableHeader>Tarjeta</TableHeader>
								<TableHeader>Origen</TableHeader>
								<TableHeader>Estatus</TableHeader>
								<TableHeader></TableHeader>
							</TableRow>
						</TableHead>
						<TableBody>
							{logs.data.map((log) => (
								<TableRow key={log.id}>
									<TableCell>
										<Text className="text-xs">
											{log.initiated_at || log.created_at}
										</Text>
									</TableCell>
									<TableCell>
										{log.customer ? (
											<CustomerInfo customer={log.customer} />
										) : (
											<Text className="text-xs">Sin cliente</Text>
										)}
									</TableCell>
									<TableCell>
										<Badge color="slate">
											{operationLabels[log.operation] ||
												log.operation}
										</Badge>
									</TableCell>
									<TableCell>
										<div className="flex items-center gap-2">
											<Strong>{formatAmount(log.amount_cents)}</Strong>
											{log.amount_anomaly && (
												<Badge color="red">Anómalo</Badge>
											)}
										</div>
									</TableCell>
									<TableCell>
										<Text className="text-xs">
											{log.card_last_four
												? `**** ${log.card_last_four}`
												: "N/D"}
										</Text>
									</TableCell>
									<TableCell>
										<Text className="text-xs">
											{log.source_channel || "N/D"}
											{log.source_name
												? ` · ${log.source_name}`
												: ""}
										</Text>
									</TableCell>
									<TableCell>
										<Badge
											color={
												log.status === "approved"
													? "famedic-lime"
													: log.status === "declined" ||
														  log.status === "error"
														? "red"
														: "slate"
											}
										>
											{log.status}
										</Badge>
									</TableCell>
									<TableCell>
										<Button
											href={route("admin.efevoo-audit.show", {
												efevoo_audit: log.id,
											})}
											outline
											size="sm"
										>
											Ver detalle
										</Button>
									</TableCell>
								</TableRow>
							))}
						</TableBody>
					</Table>
				</PaginatedTable>
			</div>
		</AdminLayout>
	);
}

function SummaryCard({ label, value }) {
	return (
		<div className="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
			<Text className="text-xs">{label}</Text>
			<Strong className="text-lg">{value}</Strong>
		</div>
	);
}

function FilterSelect({ label, value, onChange, options, labels = {} }) {
	return (
		<div className="space-y-1">
			<Text className="text-sm font-medium">{label}</Text>
			<select
				value={value}
				onChange={(e) => onChange(e.target.value)}
				className="w-full rounded-md border border-zinc-300 bg-white px-2 py-1 text-sm dark:border-zinc-600 dark:bg-zinc-800"
			>
				<option value="">Todos</option>
				{options.map((option) => (
					<option key={option} value={option}>
						{labels[option] || option}
					</option>
				))}
			</select>
		</div>
	);
}
