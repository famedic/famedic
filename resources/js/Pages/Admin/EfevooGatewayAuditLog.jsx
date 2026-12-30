import AdminLayout from "@/Layouts/AdminLayout";
import { Heading, Subheading } from "@/Components/Catalyst/heading";
import { Text, Strong } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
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

export default function EfevooGatewayAuditLogPage({ log }) {
	return (
		<AdminLayout title={`Auditoría Efevoo ${log.id}`}>
			<div className="space-y-6">
				<div className="flex flex-wrap items-center justify-between gap-3">
					<div>
						<Heading>Auditoría #{log.id}</Heading>
						<Text className="mt-1">
							Registro creado antes de enviar la operación al
							procesador.
						</Text>
					</div>
					<Button href={route("admin.efevoo-audit.index")} outline>
						Volver al listado
					</Button>
				</div>

				{log.customer && (
					<div className="rounded-lg border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
						<Subheading>Cliente</Subheading>
						<CustomerInfo customer={log.customer} />
					</div>
				)}

				<div className="grid gap-4 md:grid-cols-2">
					<DetailCard title="Operación">
						<DetailRow label="Tipo" value={operationLabels[log.operation] || log.operation} />
						<DetailRow label="Propósito" value={log.purpose || "N/D"} />
						<DetailRow label="Estatus" value={log.status} />
						<DetailRow label="Monto enviado" value={formatAmount(log.amount_cents)} />
						<DetailRow
							label="Monto esperado"
							value={formatAmount(log.expected_amount_cents)}
						/>
						<DetailRow
							label="Tarjeta"
							value={log.card_last_four ? `**** ${log.card_last_four}` : "N/D"}
						/>
						<DetailRow label="Referencia" value={log.reference || "N/D"} />
						<DetailRow
							label="Transacción procesador"
							value={log.processor_transaction_id || "N/D"}
						/>
					</DetailCard>

					<DetailCard title="Origen en Famedic">
						<DetailRow label="Canal" value={log.source_channel || "N/D"} />
						<DetailRow label="Ruta / job / comando" value={log.source_name || "N/D"} />
						<DetailRow label="Ambiente" value={log.app_env || "N/D"} />
						<DetailRow label="Mock" value={log.is_mock ? "Sí" : "No"} />
						<DetailRow
							label="Enviado al procesador"
							value={log.sent_to_processor ? "Sí" : "No"}
						/>
						<DetailRow label="IP" value={log.request_ip || "N/D"} />
						<DetailRow
							label="HTTP"
							value={
								log.http_method
									? `${log.http_method} ${log.http_path || ""}`
									: "N/D"
							}
						/>
						<DetailRow label="Correlation ID" value={log.correlation_id} />
					</DetailCard>
				</div>

				<div className="grid gap-4 md:grid-cols-2">
					<DetailCard title="Tiempos">
						<DetailRow label="Registrado antes del envío" value={log.initiated_at || "N/D"} />
						<DetailRow label="Enviado" value={log.sent_at || "N/D"} />
						<DetailRow label="Cerrado" value={log.completed_at || "N/D"} />
						<DetailRow label="Código procesador" value={log.processor_code || "N/D"} />
						<DetailRow label="Mensaje procesador" value={log.processor_message || "N/D"} />
					</DetailCard>

					<DetailCard title="Alertas">
						{log.amount_anomaly ? (
							<div className="flex flex-wrap gap-2">
								{(log.anomaly_flags || []).map((flag) => (
									<Badge key={flag} color="red">
										{flag}
									</Badge>
								))}
							</div>
						) : (
							<Text>Sin anomalías detectadas.</Text>
						)}
					</DetailCard>
				</div>

				<DetailCard title="Respuesta sanitizada del procesador">
					<pre className="overflow-x-auto rounded-lg bg-zinc-50 p-3 text-xs dark:bg-zinc-800">
						{JSON.stringify(log.processor_response || {}, null, 2)}
					</pre>
				</DetailCard>
			</div>
		</AdminLayout>
	);
}

function DetailCard({ title, children }) {
	return (
		<div className="space-y-3 rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
			<Subheading>{title}</Subheading>
			<div className="space-y-1 text-sm">{children}</div>
		</div>
	);
}

function DetailRow({ label, value }) {
	return (
		<Text>
			<Strong>{label}:</Strong> {value}
		</Text>
	);
}
