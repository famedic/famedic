import { usePage } from "@inertiajs/react";
import Card from "@/Components/Card";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Anchor, Strong, Text } from "@/Components/Catalyst/text";
import {
	ArrowDownTrayIcon,
	ClockIcon,
	DocumentTextIcon,
} from "@heroicons/react/24/outline";
import InvoiceRequestForm, {
	InvoiceDeadline,
} from "@/Components/Invoicing/InvoiceRequestForm";
import TaxProfileUpdateNotice from "@/Components/Invoicing/TaxProfileUpdateNotice";
import InvoiceRequestWorkflowTimeline from "@/Components/LaboratoryOrderDetail/InvoiceRequestWorkflowTimeline";
import { WorkflowStatusBadge } from "@/Components/Admin/LaboratoryBilling/BillingStatusBadge";

export default function InvoiceSection({ purchase, inlineForm = false }) {
	const {
		daysLeftToRequestInvoice,
		invoiceDeadlineLabel,
		cfdiCatalog,
		taxProfiles = [],
	} = usePage().props;

	const hasInvoice = Boolean(purchase?.invoice);
	const hasInvoiceRequest = Boolean(purchase?.invoice_request);
	const canRequestInvoice =
		!hasInvoice && !hasInvoiceRequest && daysLeftToRequestInvoice > 0;
	const invoiceRecord = purchase?.invoice;
	const invoiceRequest = purchase?.invoice_request;
	const invoiceUploadedAt = invoiceRecord?.formatted_created_at || null;
	const invoiceRequestedAt = invoiceRequest?.formatted_created_at || null;
	const workflowStatus = invoiceRequest?.workflow_status;
	const invoiceRequestTaxProfile = taxProfiles.find(
		(profile) =>
			String(profile.id) === String(invoiceRequest?.tax_profile_id),
	);
	const invoiceRequestTaxProfileNeedsUpdate =
		invoiceRequestTaxProfile?.needs_update === true;
	const isAwaitingSample = workflowStatus === "awaiting_sample_collection";
	const isInBilling =
		Boolean(invoiceRequest) &&
		!isAwaitingSample &&
		(workflowStatus === "submitted_to_billing" || !workflowStatus);

	const sectionBadge = hasInvoice
		? { label: "Disponible", color: "green" }
		: isAwaitingSample
			? { label: "Solicitud registrada", color: "sky" }
			: hasInvoiceRequest
				? { label: "En facturación", color: "blue" }
				: { label: "Sin solicitar", color: "slate" };

	return (
		<Card className="min-w-0 max-w-full rounded-2xl p-4 shadow-sm sm:p-5">
			<div className="mb-4 flex min-w-0 flex-wrap items-start justify-between gap-2">
				<h3 className="min-w-0 flex-1 break-words text-base font-semibold text-zinc-900 dark:text-white">
					Facturas
				</h3>
				<Badge color={sectionBadge.color} className="shrink-0">
					{sectionBadge.label}
				</Badge>
			</div>

			{hasInvoice && (
				<div className="space-y-3">
					<div className="flex flex-col gap-2 sm:flex-row">
						<Anchor
							href={
								invoiceRecord?.invoice_url ||
								route("invoice", {
									invoice: invoiceRecord?.id ?? invoiceRecord,
								})
							}
							target="_blank"
							className="flex-1"
						>
							<Button outline className="w-full" type="button">
								<ArrowDownTrayIcon className="size-4" />
								Descargar PDF
							</Button>
						</Anchor>
						{(invoiceRecord?.has_invoice_xml ||
							invoiceRecord?.invoice_xml_url) && (
							<Anchor
								href={
									invoiceRecord?.invoice_xml_url ||
									route("invoice.xml", {
										invoice:
											invoiceRecord?.id ?? invoiceRecord,
									})
								}
								target="_blank"
								className="flex-1"
							>
								<Button
									outline
									className="w-full"
									type="button"
								>
									<ArrowDownTrayIcon className="size-4" />
									Descargar XML
								</Button>
							</Anchor>
						)}
					</div>

					<div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-900/60 dark:bg-emerald-950/20">
						<div className="flex items-center gap-2">
							<DocumentTextIcon className="size-5 text-emerald-700 dark:text-emerald-300" />
							<Text className="font-medium text-emerald-700 dark:text-emerald-300">
								Factura disponible
							</Text>
						</div>
						{invoiceUploadedAt && (
							<Text className="mt-1 text-sm text-emerald-700/90 dark:text-emerald-300/90">
								Subida el <Strong>{invoiceUploadedAt}</Strong>.
							</Text>
						)}
					</div>

					{invoiceRequest && (
						<div className="rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 dark:border-slate-700 dark:bg-slate-900/50">
							<Text className="text-sm font-medium text-zinc-800 dark:text-slate-200">
								Datos usados para solicitar la factura
							</Text>
							<div className="mt-2 space-y-3">
								<InvoiceRequestWorkflowTimeline
									invoiceRequest={invoiceRequest}
									hasInvoice={hasInvoice}
								/>
								<div className="space-y-1 text-sm text-zinc-600 dark:text-slate-300">
									<Text>
										<Strong>Perfil fiscal:</Strong>{" "}
										{invoiceRequest.name} (
										{invoiceRequest.rfc})
									</Text>
									<Text>
										<Strong>Uso de CFDI:</Strong>{" "}
										{invoiceRequest.formatted_cfdi_use ||
											invoiceRequest.cfdi_use}
									</Text>
									{invoiceRequestedAt && (
										<Text>
											<Strong>Solicitud enviada:</Strong>{" "}
											{invoiceRequestedAt}
										</Text>
									)}
								</div>
							</div>
						</div>
					)}
				</div>
			)}

			{!hasInvoice && hasInvoiceRequest && isAwaitingSample && (
				<div className="space-y-3 rounded-xl bg-sky-50/70 p-4 dark:bg-sky-950/20">
					<div className="flex items-center gap-2">
						<ClockIcon className="size-5 text-sky-700 dark:text-sky-300" />
						<Text className="font-medium text-sky-700 dark:text-sky-300">
							Solicitud registrada
						</Text>
					</div>
					<Text className="break-words text-sm text-sky-800/90 dark:text-sky-200/90">
						Tu solicitud de factura fue registrada correctamente.
					</Text>
					<Text className="break-words text-sm text-sky-800/90 dark:text-sky-200/90">
						La factura se procesará automáticamente cuando se
						complete tu estudio.
					</Text>
					<Text className="break-words text-sm text-sky-800/90 dark:text-sky-200/90">
						No necesitas volver a enviar tu solicitud.
					</Text>
					{invoiceRequestTaxProfileNeedsUpdate && (
						<TaxProfileUpdateNotice
							taxProfile={invoiceRequestTaxProfile}
							compact
							message="Tu solicitud ya está registrada; no necesitas enviarla de nuevo. Ayúdanos actualizando tu constancia fiscal para que facturación no tenga inconvenientes."
						/>
					)}
					<InvoiceRequestWorkflowTimeline
						invoiceRequest={invoiceRequest}
						hasInvoice={hasInvoice}
					/>
					<div className="rounded-lg border border-sky-200/80 bg-white/70 p-3 dark:border-sky-900/70 dark:bg-sky-950/30">
						<div className="space-y-1 text-sm text-sky-800 dark:text-sky-200">
							<Text>
								<Strong>Perfil fiscal usado:</Strong>{" "}
								{invoiceRequest?.name} ({invoiceRequest?.rfc})
							</Text>
							<Text>
								<Strong>Uso de CFDI:</Strong>{" "}
								{invoiceRequest?.formatted_cfdi_use ||
									invoiceRequest?.cfdi_use ||
									"No disponible"}
							</Text>
							{invoiceRequestedAt && (
								<Text>
									<Strong>Solicitada el:</Strong>{" "}
									{invoiceRequestedAt}
								</Text>
							)}
							{invoiceRequest?.formatted_sample_completed_at && (
								<Text>
									<Strong>Toma completada:</Strong>{" "}
									{
										invoiceRequest.formatted_sample_completed_at
									}
								</Text>
							)}
						</div>
					</div>
				</div>
			)}

			{!hasInvoice && hasInvoiceRequest && isInBilling && (
				<div className="space-y-3 rounded-xl bg-blue-50/70 p-4 dark:bg-blue-950/20">
					<div className="flex items-center gap-2">
						<ClockIcon className="size-5 text-blue-700 dark:text-blue-300" />
						<WorkflowStatusBadge status="submitted_to_billing" />
					</div>
					<Text className="break-words text-sm text-blue-700/90 dark:text-blue-300/90">
						Tu solicitud ya fue enviada al área de facturación.
					</Text>
					<Text className="break-words text-sm text-blue-700/90 dark:text-blue-300/90">
						La factura estará disponible una vez que termine el
						proceso.
					</Text>
					<Text className="break-words text-sm text-blue-700/90 dark:text-blue-300/90">
						Recibirás la factura por correo en 3 a 5 días hábiles.
					</Text>
					{invoiceRequestTaxProfileNeedsUpdate && (
						<TaxProfileUpdateNotice
							taxProfile={invoiceRequestTaxProfile}
							compact
							message="Tu solicitud ya está registrada; no necesitas enviarla de nuevo. Ayúdanos actualizando tu constancia fiscal para que facturación no tenga inconvenientes."
						/>
					)}
					<InvoiceRequestWorkflowTimeline
						invoiceRequest={invoiceRequest}
						hasInvoice={hasInvoice}
					/>
					<div className="rounded-lg border border-blue-200/80 bg-white/70 p-3 dark:border-blue-900/70 dark:bg-blue-950/30">
						<div className="space-y-1 text-sm text-blue-800 dark:text-blue-200">
							<Text>
								<Strong>Perfil fiscal usado:</Strong>{" "}
								{invoiceRequest?.name} ({invoiceRequest?.rfc})
							</Text>
							<Text>
								<Strong>Uso de CFDI:</Strong>{" "}
								{invoiceRequest?.formatted_cfdi_use ||
									invoiceRequest?.cfdi_use ||
									"No disponible"}
							</Text>
							{invoiceRequestedAt && (
								<Text>
									<Strong>Solicitada el:</Strong>{" "}
									{invoiceRequestedAt}
								</Text>
							)}
							{invoiceRequest?.formatted_submitted_to_billing_at && (
								<Text>
									<Strong>Enviada a facturación:</Strong>{" "}
									{
										invoiceRequest.formatted_submitted_to_billing_at
									}
								</Text>
							)}
						</div>
					</div>
				</div>
			)}

			{!hasInvoice &&
				hasInvoiceRequest &&
				!isAwaitingSample &&
				!isInBilling && (
					<div className="space-y-3 rounded-xl bg-blue-50/70 p-4 dark:bg-blue-950/20">
						<div className="flex items-center gap-2">
							<ClockIcon className="size-5 text-blue-700 dark:text-blue-300" />
							<Text className="font-medium text-blue-700 dark:text-blue-300">
								Factura solicitada
							</Text>
						</div>
						<Text className="break-words text-sm text-blue-700/90 dark:text-blue-300/90">
							Tu solicitud está en proceso. Recibirás la factura
							por correo en 3 a 5 días hábiles.
						</Text>
						{invoiceRequestTaxProfileNeedsUpdate && (
							<TaxProfileUpdateNotice
							taxProfile={invoiceRequestTaxProfile}
							compact
							message="Tu solicitud ya está registrada; no necesitas enviarla de nuevo. Ayúdanos actualizando tu constancia fiscal para que facturación no tenga inconvenientes."
						/>
						)}
						<div className="rounded-lg border border-blue-200/80 bg-white/70 p-3 dark:border-blue-900/70 dark:bg-blue-950/30">
							<div className="space-y-1 text-sm text-blue-800 dark:text-blue-200">
								<Text>
									<Strong>Perfil fiscal usado:</Strong>{" "}
									{invoiceRequest?.name} (
									{invoiceRequest?.rfc})
								</Text>
								<Text>
									<Strong>Uso de CFDI:</Strong>{" "}
									{invoiceRequest?.formatted_cfdi_use ||
										invoiceRequest?.cfdi_use ||
										"No disponible"}
								</Text>
								{invoiceRequestedAt && (
									<Text>
										<Strong>Solicitada el:</Strong>{" "}
										{invoiceRequestedAt}
									</Text>
								)}
							</div>
						</div>
					</div>
				)}

			{canRequestInvoice && !inlineForm && (
				<div className="space-y-2">
					<Anchor
						href={route("laboratory-purchases.show", {
							laboratory_purchase: purchase,
							tab: "facturas",
						})}
						className="no-underline"
					>
						<Button className="w-full" type="button">
							Solicitar factura
						</Button>
					</Anchor>
					<InvoiceDeadline
						deadlineLabel={invoiceDeadlineLabel}
						daysLeft={daysLeftToRequestInvoice}
						className="text-xs"
					/>
				</div>
			)}

			{inlineForm && canRequestInvoice && (
				<InvoiceRequestForm
					storeUrl={route("laboratory-purchases.invoice-request", {
						laboratory_purchase: purchase,
					})}
					taxProfiles={taxProfiles}
					cfdiCatalog={cfdiCatalog}
					deadlineLabel={invoiceDeadlineLabel}
					daysLeft={daysLeftToRequestInvoice}
					stickyMobile
				/>
			)}

			{!hasInvoice && !hasInvoiceRequest && !canRequestInvoice && (
				<div className="rounded-xl bg-zinc-50 p-4 text-sm text-zinc-600 dark:bg-slate-900/60 dark:text-slate-300">
					<p className="font-medium text-zinc-800 dark:text-slate-200">
						El plazo para solicitar factura terminó
					</p>
					<p className="mt-1">
						Las facturas se solicitan dentro del mismo mes de la
						compra. Si necesitas ayuda, contáctanos por el chat de
						soporte.
					</p>
				</div>
			)}
		</Card>
	);
}
