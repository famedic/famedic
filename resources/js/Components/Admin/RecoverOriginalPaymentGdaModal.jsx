import { useEffect, useMemo, useRef, useState } from "react";
import { useForm, usePage } from "@inertiajs/react";
import { Dialog, DialogPanel, DialogTitle } from "@headlessui/react";
import {
	BanknotesIcon,
	BellAlertIcon,
	CalendarDaysIcon,
	CheckCircleIcon,
	ClockIcon,
	CreditCardIcon,
	ExclamationTriangleIcon,
	ReceiptPercentIcon,
	TicketIcon,
	XMarkIcon,
} from "@heroicons/react/24/outline";

import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Textarea } from "@/Components/Catalyst/textarea";
import { Text, Strong } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Tab, TabGroup, TabList, TabPanel, TabPanels } from "@/Components/Catalyst/tabs";
import { useSupportWidgetModalVisibility } from "@/Hooks/useSupportWidgetModalVisibility";

const TABS = [
	{ id: "summary", label: "Resumen" },
	{ id: "reconciliation", label: "Conciliación" },
	{ id: "recovery", label: "Recuperación" },
];

function statusLabel(status) {
	if (status === "completed") return "Completado";
	if (status === "attention") return "Requiere atención";
	return "Pendiente";
}

function statusColor(status) {
	if (status === "completed") return "green";
	if (status === "attention") return "amber";
	return "zinc";
}

function notificationBadge(status) {
	if (status === "send" || status === "execute") {
		return { color: "green", label: status === "send" ? "Se enviará" : "Se ejecutará" };
	}
	if (status === "conditional") {
		return { color: "amber", label: "Sujeto a configuración" };
	}
	return {
		color: "zinc",
		label: status === "no_send" ? "No se enviará" : "No se ejecutará",
	};
}

function SummaryCard({ label, value }) {
	return (
		<div className="rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 dark:border-zinc-700 dark:bg-zinc-800/60">
			<p className="text-[11px] uppercase tracking-wide text-zinc-500">{label}</p>
			<p className="mt-0.5 truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">
				{value}
			</p>
		</div>
	);
}

function ChecklistItem({ item }) {
	return (
		<li className="flex items-start gap-2 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
			{item.done ? (
				<CheckCircleIcon className="mt-0.5 size-4 shrink-0 text-emerald-600" />
			) : (
				<ClockIcon className="mt-0.5 size-4 shrink-0 text-amber-600" />
			)}
			<div className="min-w-0">
				<p className="text-sm font-medium text-zinc-900 dark:text-zinc-100">
					{item.label}
				</p>
				<p className="text-xs text-zinc-500">{item.detail}</p>
			</div>
		</li>
	);
}

export default function RecoverOriginalPaymentGdaModal({
	open,
	onClose,
	laboratoryPurchase,
	preview,
	history = [],
}) {
	useSupportWidgetModalVisibility(open);

	const { flashMessage } = usePage().props;
	const [tabIndex, setTabIndex] = useState(0);
	const [showNewReconciliation, setShowNewReconciliation] = useState(false);
	const [result, setResult] = useState(null);
	const contentRef = useRef(null);

	const reconciliationForm = useForm({
		financial_status: preview?.reconciliation?.financial_status ?? "unverified",
		provider_verification_reference:
			preview?.reconciliation?.provider_verification_reference ?? "",
		reason: preview?.reconciliation?.reason ?? "",
		gda_absence_verified: Boolean(preview?.reconciliation?.gda_absence_verified),
		gda_verification_reference:
			preview?.reconciliation?.gda_verification_reference ?? "",
		gda_verification_reason: preview?.reconciliation?.gda_verification_reason ?? "",
	});
	const correctionForm = useForm({});
	const recoverForm = useForm({ reason: "" });

	useEffect(() => {
		if (!open) {
			setTabIndex(0);
			setShowNewReconciliation(false);
			setResult(null);
		}
	}, [open]);

	useEffect(() => {
		if (contentRef.current) {
			contentRef.current.scrollTop = 0;
		}
	}, [tabIndex, open]);

	const transaction = preview?.transaction;
	const reconciliation = preview?.reconciliation;
	const consequences = preview?.consequences ?? {};
	const checklist = preview?.checklist ?? [];
	const latestHistory = history?.[0] ?? preview?.history?.[0] ?? null;
	const chargeReference =
		transaction?.gateway_transaction_id || transaction?.reference_id || "Sin referencia";
	const originalAmount =
		transaction?.formatted_amount ?? preview?.purchase?.formatted_total ?? "—";

	const reconciliationComplete =
		reconciliation?.financial_status === "confirmed_applied" &&
		reconciliation?.gda_absence_verified;
	const recoveryBlockedReasons = [
		...(preview?.block_reasons ?? []),
		recoverForm.data.reason.trim().length < 10
			? "El motivo de recuperación debe tener al menos 10 caracteres."
			: null,
	].filter(Boolean);

	const tabStatuses = useMemo(() => {
		const summaryStatus = preview ? "completed" : "attention";
		let reconciliationStatus = "pending";
		if (preview?.schema_ready === false) reconciliationStatus = "attention";
		else if (reconciliationComplete) reconciliationStatus = "completed";
		else if (reconciliation) reconciliationStatus = "attention";

		let recoveryStatus = "pending";
		if (result?.ok === true) recoveryStatus = "completed";
		else if (result?.ok === false) recoveryStatus = "attention";
		else if (!preview?.eligible) recoveryStatus = "attention";

		return [summaryStatus, reconciliationStatus, recoveryStatus];
	}, [preview, reconciliation, reconciliationComplete, result]);

	const submitReconciliation = (event) => {
		event?.preventDefault?.();
		reconciliationForm.post(
			route("admin.laboratory-purchases.original-payment-reconciliation", {
				laboratory_purchase: laboratoryPurchase.id,
			}),
			{
				preserveScroll: true,
				preserveState: true,
				onSuccess: () => setShowNewReconciliation(false),
			},
		);
	};

	const submitCorrection = (event) => {
		event?.preventDefault?.();
		correctionForm.post(
			route("admin.laboratory-purchases.original-payment-correction", {
				laboratory_purchase: laboratoryPurchase.id,
			}),
			{ preserveScroll: true, preserveState: true },
		);
	};

	const submitRecovery = (event) => {
		event?.preventDefault?.();
		if (recoverForm.processing) return;

		recoverForm.post(
			route("admin.laboratory-purchases.recover-gda-original-payment", {
				laboratory_purchase: laboratoryPurchase.id,
			}),
			{
				preserveScroll: true,
				preserveState: true,
				onSuccess: (page) => {
					const purchase = page.props.laboratoryPurchase ?? laboratoryPurchase;
					const flash = page.props.flashMessage;
					const confirmed =
						purchase?.gda_status === "confirmed" ||
						flash?.type === "success";
					setResult({
						ok: confirmed && flash?.type !== "error",
						message: flash?.message,
						purchaseId: purchase?.id ?? laboratoryPurchase.id,
						gdaOrderId: purchase?.gda_order_id,
						gdaStatus: purchase?.gda_status,
					});
					setTabIndex(2);
				},
				onError: () => {
					setResult({
						ok: false,
						message: "No se pudo recuperar el pedido con el pago original.",
						purchaseId: laboratoryPurchase.id,
						gdaStatus: laboratoryPurchase.gda_status,
					});
					setTabIndex(2);
				},
			},
		);
	};

	const processing =
		reconciliationForm.processing ||
		correctionForm.processing ||
		recoverForm.processing;

	return (
		<Dialog open={open} onClose={processing ? () => {} : onClose} className="relative z-[100000]">
			<div className="fixed inset-0 bg-zinc-950/40" />
			<div className="fixed inset-0 flex items-end justify-center p-2 sm:items-center sm:p-4">
				<DialogPanel className="flex max-h-[90vh] w-full max-w-[920px] flex-col overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-zinc-950/10 dark:bg-zinc-900 dark:ring-white/10">
					<div className="shrink-0 border-b border-zinc-200 px-4 py-3 dark:border-zinc-700 sm:px-5">
						<div className="flex items-start justify-between gap-3">
							<div className="flex items-start gap-3">
								<BanknotesIcon className="mt-0.5 size-6 shrink-0 text-amber-600" />
								<div>
									<DialogTitle className="text-base font-semibold text-zinc-900 dark:text-zinc-100">
										Recuperar con pago original
									</DialogTitle>
									<Text className="text-sm">
										Se usará el cargo original. No habrá nuevo cobro ni saldo a favor.
									</Text>
								</div>
							</div>
							<button
								type="button"
								onClick={onClose}
								disabled={processing}
								className="rounded-lg p-1 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800"
							>
								<XMarkIcon className="size-5" />
							</button>
						</div>

						<div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
							<SummaryCard label="Pedido" value={`#${preview?.purchase?.id ?? laboratoryPurchase.id}`} />
							<SummaryCard label="Marca" value={preview?.purchase?.brand ?? laboratoryPurchase.brand ?? "—"} />
							<SummaryCard label="Estado GDA" value={preview?.purchase?.gda_status_label ?? preview?.purchase?.gda_status ?? laboratoryPurchase.gda_status ?? "—"} />
							<SummaryCard label="Pago original" value={originalAmount} />
							<SummaryCard label="Nuevo cobro" value={preview?.new_charge_formatted ?? "$0.00 MXN"} />
							<SummaryCard label="Saldo a favor" value={preview?.balance_used_formatted ?? "$0.00 MXN"} />
						</div>
					</div>

					<TabGroup selectedIndex={tabIndex} onChange={setTabIndex} className="flex min-h-0 flex-1 flex-col">
						<div className="shrink-0 border-b border-zinc-200 px-4 dark:border-zinc-700 sm:px-5">
							<TabList className="gap-1 overflow-x-auto py-2">
								{TABS.map((tab, index) => (
									<Tab key={tab.id}>
										{(selected) => (
											<span
												className={`inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm ${
													selected
														? "bg-zinc-900 text-white dark:bg-white dark:text-zinc-900"
														: "text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
												}`}
											>
												{tab.label}
												<Badge color={statusColor(tabStatuses[index])}>
													{statusLabel(tabStatuses[index])}
												</Badge>
											</span>
										)}
									</Tab>
								))}
							</TabList>
						</div>

						<div ref={contentRef} className="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-5">
							{flashMessage?.message && (
								<div
									className={`mb-3 rounded-lg px-3 py-2 text-sm ${
										flashMessage.type === "error"
											? "bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-200"
											: "bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200"
									}`}
								>
									{flashMessage.message}
								</div>
							)}

							<TabPanels>
								<TabPanel unmount={false} className="space-y-4">
									<div className="grid gap-3 sm:grid-cols-2">
										<div className="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
											<p className="text-sm font-medium">Pedido original</p>
											<dl className="mt-2 space-y-1 text-sm text-zinc-600 dark:text-zinc-300">
												<div className="flex justify-between gap-3"><dt>Método</dt><dd>{transaction?.payment_method ?? "No disponible"}</dd></div>
												<div className="flex justify-between gap-3"><dt>Transacción</dt><dd>{transaction?.id ?? "No disponible"}</dd></div>
												<div className="flex justify-between gap-3"><dt>Referencia</dt><dd>{chargeReference}</dd></div>
												<div className="flex justify-between gap-3"><dt>Importe</dt><dd>{originalAmount}</dd></div>
												<div className="flex justify-between gap-3"><dt>Estado financiero</dt><dd>{reconciliation?.financial_status_label ?? "Pago no verificado"}</dd></div>
												<div className="flex justify-between gap-3"><dt>Estado GDA</dt><dd>{preview?.purchase?.gda_status_label ?? preview?.purchase?.gda_status ?? "Sin estado"}</dd></div>
											</dl>
										</div>
										<div className="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
											<p className="text-sm font-medium">Sucursal, cita y estudios</p>
											<p className="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
												Sucursal: {preview?.appointment?.store_name ?? "Sin sucursal asociada"}
											</p>
											<p className="text-sm text-zinc-600 dark:text-zinc-300">
												Cita:{" "}
												{preview?.appointment
													? `#${preview.appointment.id}${
															preview.appointment.formatted_appointment_date
																? ` · ${preview.appointment.formatted_appointment_date}`
																: ""
														}`
													: "Sin cita"}
											</p>
											<ul className="mt-2 divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
												{(preview?.items ?? []).map((item) => (
													<li key={`${item.gda_id}-${item.name}`} className="flex justify-between gap-3 py-1">
														<span>{item.name}</span>
														<span>{item.formatted_price}</span>
													</li>
												))}
											</ul>
										</div>
									</div>

									<div>
										<p className="mb-2 text-sm font-medium">Checklist de requisitos</p>
										<ul className="grid gap-2 sm:grid-cols-2">
											{checklist.map((item) => (
												<ChecklistItem key={item.key} item={item} />
											))}
										</ul>
									</div>
								</TabPanel>

								<TabPanel unmount={false} className="space-y-4">
									{preview?.schema_ready === false && (
										<div className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100">
											La conciliación no puede guardarse todavía porque faltan las tablas de pago original en este entorno.
										</div>
									)}

									{reconciliation && !showNewReconciliation && (
										<div className="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
											<div className="flex flex-wrap items-center justify-between gap-2">
												<p className="text-sm font-medium">Conciliación registrada</p>
												<Badge color={reconciliation.financial_status === "confirmed_applied" ? "green" : "amber"}>
													{reconciliation.financial_status_label}
												</Badge>
											</div>
											<p className="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
												{reconciliation.reconciled_at ?? "Sin fecha"} · {reconciliation.administrator ?? "Administrador no disponible"}
											</p>
											<p className="text-sm text-zinc-600 dark:text-zinc-300">
												Proveedor: {reconciliation.provider_verification_reference} · GDA: {reconciliation.gda_verification_reference}
											</p>
											<p className="text-sm text-zinc-600 dark:text-zinc-300">{reconciliation.reason}</p>
											<div className="mt-3">
												<Button type="button" outline onClick={() => setShowNewReconciliation(true)}>
													Registrar nueva conciliación
												</Button>
											</div>
										</div>
									)}

									{(!reconciliation || showNewReconciliation) && (
										<form onSubmit={submitReconciliation} className="space-y-3">
											<div className="grid gap-3 lg:grid-cols-2">
												<div className="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
													<p className="text-sm font-medium">Verificación del pago original</p>
													<label className="block text-sm">
														Estado financiero verificado
														<select
															className="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900"
															value={reconciliationForm.data.financial_status}
															onChange={(event) =>
																reconciliationForm.setData("financial_status", event.target.value)
															}
														>
															{(preview?.financial_statuses ?? []).map((status) => (
																<option key={status.value} value={status.value}>
																	{status.label}
																</option>
															))}
														</select>
													</label>
													<label className="block text-sm">
														Referencia de verificación con el proveedor
														<Input
															className="mt-1"
															value={reconciliationForm.data.provider_verification_reference}
															onChange={(event) =>
																reconciliationForm.setData(
																	"provider_verification_reference",
																	event.target.value,
																)
															}
														/>
													</label>
													<label className="block text-sm">
														Motivo de conciliación
														<Textarea
															className="mt-1"
															rows={2}
															value={reconciliationForm.data.reason}
															onChange={(event) =>
																reconciliationForm.setData("reason", event.target.value)
															}
														/>
													</label>
												</div>
												<div className="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
													<p className="text-sm font-medium">Verificación del pedido GDA</p>
													<label className="flex items-start gap-2 text-sm">
														<input
															type="checkbox"
															className="mt-1"
															checked={reconciliationForm.data.gda_absence_verified}
															onChange={(event) =>
																reconciliationForm.setData(
																	"gda_absence_verified",
																	event.target.checked,
																)
															}
														/>
														<span>
															Confirmé con evidencia que GDA no tiene un pedido para la requisición{" "}
															<Strong>#{laboratoryPurchase.id}</Strong>.
														</span>
													</label>
													<label className="block text-sm">
														Referencia de verificación GDA
														<Input
															className="mt-1"
															value={reconciliationForm.data.gda_verification_reference}
															onChange={(event) =>
																reconciliationForm.setData(
																	"gda_verification_reference",
																	event.target.value,
																)
															}
														/>
													</label>
													<label className="block text-sm">
														Motivo de verificación
														<Textarea
															className="mt-1"
															rows={2}
															value={reconciliationForm.data.gda_verification_reason}
															onChange={(event) =>
																reconciliationForm.setData(
																	"gda_verification_reason",
																	event.target.value,
																)
															}
														/>
													</label>
												</div>
											</div>
											{Object.keys(reconciliationForm.errors).length > 0 && (
												<ul className="list-disc pl-5 text-sm text-red-600">
													{Object.values(reconciliationForm.errors).map((error) => (
														<li key={error}>{error}</li>
													))}
												</ul>
											)}
										</form>
									)}

									<div className="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
										<p className="text-sm font-medium">Corrección financiera auditada</p>
										<p className="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
											Si la transacción está eliminada o conserva `refunded_at`, la recuperación reactivará el pago original.
											También puedes aplicar la corrección ahora. No se sobrescribe `gateway_response`.
										</p>
										<p className="mt-2 text-sm">
											Estado:{" "}
											{reconciliation?.correction_applied_at
												? `Aplicada el ${reconciliation.correction_applied_at}${
														reconciliation.correction_applied_by
															? ` · ${reconciliation.correction_applied_by}`
															: ""
													}`
												: "Pendiente"}
											{transaction?.trashed ? " · La transacción sigue eliminada lógicamente." : ""}
											{transaction?.refunded_at ? " · Todavía conserva marca interna de devolución." : ""}
										</p>
									</div>
								</TabPanel>

								<TabPanel unmount={false} className="space-y-4">
									{result && (
										<div
											className={`rounded-lg border px-3 py-3 ${
												result.ok
													? "border-emerald-300 bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/30"
													: "border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30"
											}`}
										>
											<p className="text-sm font-medium">
												{result.ok ? "Recuperación confirmada" : "La recuperación no se completó"}
											</p>
											<p className="mt-1 text-sm">Compra #{result.purchaseId}</p>
											{result.ok ? (
												<>
													<p className="text-sm">Folio GDA: {result.gdaOrderId ?? "No disponible"}</p>
													<p className="text-sm">No hubo un nuevo cargo ni se utilizó saldo a favor.</p>
													<p className="text-sm">
														ActiveCampaign queda sujeto a la cola y a la configuración vigente; esta pantalla no confirma el envío final.
													</p>
												</>
											) : (
												<>
													<p className="text-sm">{result.message}</p>
													<p className="text-sm">
														Estado GDA actual: {result.gdaStatus ?? preview?.purchase?.gda_status ?? "desconocido"}.
													</p>
													<p className="text-sm">
														{result.gdaStatus === "uncertain"
															? "Hay que conciliar GDA antes de un nuevo intento."
															: "El pedido permanece disponible para revisión si el fallo ocurrió antes del envío."}
													</p>
													<p className="text-sm">Esta acción no generó nuevos movimientos financieros.</p>
												</>
											)}
										</div>
									)}

									<div>
										<p className="mb-2 text-sm font-medium">Estado de requisitos</p>
										<ul className="grid gap-2 sm:grid-cols-2">
											{checklist.map((item) => (
												<ChecklistItem key={`recovery-${item.key}`} item={item} />
											))}
										</ul>
									</div>

									<div>
										<p className="mb-2 text-sm font-medium">Qué sucederá al recuperar</p>
										<div className="grid gap-3 lg:grid-cols-2">
											<ConsequenceCard
												icon={CreditCardIcon}
												title="Cobros y pagos"
												items={[
													"No se realizará un nuevo cobro.",
													"Se utilizará el cargo original previamente conciliado.",
													"No se creará una nueva transacción financiera.",
													"No se ejecutará un reembolso automático.",
												]}
											/>
											<ConsequenceCard
												icon={TicketIcon}
												title="Saldo a favor"
												items={[
													"No se generará saldo a favor.",
													"No se consumirá saldo a favor.",
													"No se generarán cupones de compensación.",
												]}
											/>
											<ConsequenceCard
												icon={ReceiptPercentIcon}
												title="Pedido GDA"
												items={[
													consequences.gda_simulated
														? "En este entorno local, GDA se simula salvo que GDA_FORCE_REAL_API esté activo."
														: "Se intentará generar el pedido utilizando la requisición original.",
													"Se conservará el ID de compra.",
													"Se conservarán los estudios y precios originales.",
													"Se registrará el folio devuelto por GDA.",
													"Los estados se actualizarán cuando exista confirmación.",
												]}
											/>
											<ConsequenceCard
												icon={BanknotesIcon}
												title="Transacción original"
												items={[
													"La recuperación no crea un nuevo cobro ni otra transacción.",
													consequences.transaction_trashed
														? "Al recuperar se reactivará la transacción original eliminada lógicamente."
														: "La transacción original no está eliminada lógicamente.",
													consequences.transaction_has_refunded_at
														? "Al recuperar se limpiará refunded_at y se dejará el pago original vigente."
														: "La transacción no conserva refunded_at en este momento.",
												]}
											/>
											<ConsequenceCard
												icon={CalendarDaysIcon}
												title="Citas"
												items={[
													preview?.appointment
														? `Se conservará la cita #${preview.appointment.id}.`
														: "Esta compra no tiene cita vinculada.",
													"No se generarán citas duplicadas.",
													"No se requiere clonar la cita para esta recuperación.",
												]}
											/>
											<div className="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
												<div className="flex items-center gap-2">
													<BellAlertIcon className="size-4 text-zinc-500" />
													<p className="text-sm font-medium">Notificaciones e integraciones</p>
												</div>
												<ul className="mt-2 space-y-2">
													{(consequences.notifications ?? []).map((item) => {
														const badge = notificationBadge(item.status);
														return (
															<li key={item.key} className="text-sm">
																<div className="flex items-center justify-between gap-2">
																	<span>{item.label}</span>
																	<Badge color={badge.color}>{badge.label}</Badge>
																</div>
																<p className="text-xs text-zinc-500">{item.detail}</p>
															</li>
														);
													})}
												</ul>
											</div>
										</div>
									</div>

									<label className="block text-sm">
										Motivo obligatorio de recuperación
										<Textarea
											className="mt-1"
											rows={2}
											value={recoverForm.data.reason}
											onChange={(event) => recoverForm.setData("reason", event.target.value)}
										/>
									</label>

									{recoveryBlockedReasons.length > 0 && (
										<div className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 dark:border-amber-800 dark:bg-amber-950/30">
											<div className="flex items-start gap-2">
												<ExclamationTriangleIcon className="mt-0.5 size-4 shrink-0 text-amber-700" />
												<div>
													<p className="text-sm font-medium text-amber-900 dark:text-amber-100">
														La recuperación todavía no puede ejecutarse
													</p>
													<ul className="mt-1 list-disc pl-5 text-sm text-amber-800 dark:text-amber-200">
														{recoveryBlockedReasons.map((reason) => (
															<li key={reason}>{reason}</li>
														))}
													</ul>
												</div>
											</div>
										</div>
									)}

									{latestHistory && (
										<p className="text-xs text-zinc-500">
											Último intento: {latestHistory.status} · {latestHistory.created_at}
										</p>
									)}
								</TabPanel>
							</TabPanels>
						</div>
					</TabGroup>

					<div className="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-zinc-200 px-4 py-3 dark:border-zinc-700 sm:px-5">
						<div className="min-w-0">
							<Button type="button" outline onClick={onClose} disabled={processing}>
								Cerrar
							</Button>
							{tabIndex === 2 && recoveryBlockedReasons.length > 0 && (
								<p className="mt-1 max-w-sm truncate text-xs text-amber-700 dark:text-amber-300">
									{recoveryBlockedReasons[0]}
								</p>
							)}
							{tabIndex === 1 && preview?.schema_ready === false && (
								<p className="mt-1 max-w-sm text-xs text-amber-700 dark:text-amber-300">
									La conciliación no puede guardarse hasta aplicar la migración.
								</p>
							)}
						</div>
						<div className="flex flex-wrap justify-end gap-2">
							{tabIndex > 0 && (
								<Button type="button" outline onClick={() => setTabIndex(tabIndex - 1)} disabled={processing}>
									Atrás
								</Button>
							)}
							{tabIndex === 0 && (
								<Button type="button" color="amber" onClick={() => setTabIndex(1)}>
									Continuar a conciliación
								</Button>
							)}
							{tabIndex === 1 && (!reconciliation || showNewReconciliation) && (
								<Button
									type="button"
									outline
									disabled={reconciliationForm.processing || preview?.schema_ready === false}
									onClick={submitReconciliation}
								>
									{reconciliationForm.processing ? "Guardando…" : "Guardar conciliación"}
								</Button>
							)}
							{tabIndex === 1 &&
								reconciliation?.financial_status === "confirmed_applied" &&
								!reconciliation?.correction_applied_at && (
									<Button
										type="button"
										outline
										disabled={correctionForm.processing}
										onClick={submitCorrection}
									>
										{correctionForm.processing ? "Aplicando…" : "Aplicar corrección"}
									</Button>
								)}
							{tabIndex === 1 && (
								<Button type="button" color="amber" onClick={() => setTabIndex(2)}>
									Continuar a recuperación
								</Button>
							)}
							{tabIndex === 2 && (
								<Button
									type="button"
									color="amber"
									disabled={
										recoverForm.processing ||
										!preview?.eligible ||
										recoverForm.data.reason.trim().length < 10
									}
									onClick={submitRecovery}
								>
									{recoverForm.processing
										? "Recuperando…"
										: "Recuperar pedido con pago original"}
								</Button>
							)}
						</div>
					</div>
				</DialogPanel>
			</div>
		</Dialog>
	);
}

function ConsequenceCard({ icon: Icon, title, items }) {
	return (
		<div className="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
			<div className="flex items-center gap-2">
				{Icon ? <Icon className="size-4 text-zinc-500" /> : null}
				<p className="text-sm font-medium">{title}</p>
			</div>
			<ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-300">
				{items.map((item) => (
					<li key={item}>{item}</li>
				))}
			</ul>
		</div>
	);
}
