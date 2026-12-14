import {
	Dialog,
	DialogTitle,
	DialogDescription,
	DialogBody,
	DialogActions,
} from "@/Components/Catalyst/dialog";
import { Button } from "@/Components/Catalyst/button";
import { usePage } from "@inertiajs/react";
import { Strong, Text } from "@/Components/Catalyst/text";
import InvoiceRequestForm from "@/Components/Invoicing/InvoiceRequestForm";
import { useSupportWidgetModalVisibility } from "@/Hooks/useSupportWidgetModalVisibility";

/**
 * Solicitud de factura para compras de farmacia en línea.
 * Usa el mismo formulario que la pestaña Facturas de laboratorio.
 */
export default function RequestInvoiceModal({
	isOpen,
	storeRoute,
	close,
	purchase,
}) {
	const {
		taxProfiles = [],
		cfdiCatalog,
		invoiceDeadlineLabel,
		daysLeftToRequestInvoice,
	} = usePage().props;
	const invoiceRequest = purchase?.invoice_request;

	useSupportWidgetModalVisibility(isOpen);

	return (
		<Dialog
			open={isOpen}
			onClose={close}
			className="max-sm:[--gutter:theme(spacing.5)]"
		>
			<DialogTitle>
				{invoiceRequest ? "Factura solicitada" : "Solicitar factura"}
			</DialogTitle>
			<DialogDescription>
				{invoiceRequest
					? "Si lo necesitas, puedes cambiar el perfil fiscal o el uso de CFDI de tu solicitud."
					: "Elige tu perfil fiscal y el uso de CFDI. Te enviaremos la factura por correo en 3 a 5 días hábiles."}
			</DialogDescription>
			<DialogBody className="space-y-4">
				{invoiceRequest && (
					<div className="rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 text-sm dark:border-slate-700 dark:bg-slate-900/50">
						<Text>
							<Strong>Datos actuales:</Strong> {invoiceRequest.name} (
							{invoiceRequest.rfc})
						</Text>
						<Text>
							<Strong>Uso de CFDI:</Strong>{" "}
							{invoiceRequest.formatted_cfdi_use ||
								invoiceRequest.cfdi_use}
						</Text>
					</div>
				)}
				<InvoiceRequestForm
					storeUrl={storeRoute}
					taxProfiles={taxProfiles}
					cfdiCatalog={cfdiCatalog}
					initialProfileId={invoiceRequest?.tax_profile_id ?? null}
					initialCfdiUse={invoiceRequest?.cfdi_use ?? null}
					deadlineLabel={invoiceDeadlineLabel}
					daysLeft={daysLeftToRequestInvoice}
					submitLabel={
						invoiceRequest ? "Actualizar solicitud" : "Solicitar factura"
					}
					onSuccess={close}
				/>
			</DialogBody>
			<DialogActions>
				<Button plain onClick={close} type="button">
					Cerrar
				</Button>
			</DialogActions>
		</Dialog>
	);
}
