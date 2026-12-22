import { Badge } from "@/Components/Catalyst/badge";
import { formatDaysLeft } from "@/lib/cfdiUses";
import { Button } from "@/Components/Catalyst/button";
import {
	BeakerIcon,
	CalendarDaysIcon,
	ArrowsRightLeftIcon,
	QrCodeIcon,
	ShareIcon,
	EnvelopeIcon,
	ExclamationTriangleIcon,
} from "@heroicons/react/24/outline";

function PdfFileIcon(props) {
	return (
		<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
			<path
				d="M7 3.75h6.4L18.25 8.6v11.65A1.5 1.5 0 0 1 16.75 21.75h-9.5A1.5 1.5 0 0 1 5.75 20.25V5.25A1.5 1.5 0 0 1 7.25 3.75H7Z"
				stroke="currentColor"
				strokeWidth="1.5"
				strokeLinejoin="round"
			/>
			<path
				d="M13.35 3.75v4.85h4.9"
				stroke="currentColor"
				strokeWidth="1.5"
				strokeLinejoin="round"
			/>
			<rect x="7.15" y="13.15" width="9.7" height="5.2" rx="1" fill="currentColor" />
			<text
				x="12"
				y="16.95"
				textAnchor="middle"
				fill="white"
				fontSize="4.4"
				fontWeight="700"
				fontFamily="ui-sans-serif, system-ui, sans-serif"
			>
				PDF
			</text>
		</svg>
	);
}

const typeConfig = {
	without_appointment: { label: "Sin cita", icon: BeakerIcon, color: "blue" },
	with_appointment: {
		label: "Cita confirmada",
		icon: CalendarDaysIcon,
		color: "amber",
	},
	mixed: { label: "Mixta", icon: ArrowsRightLeftIcon, color: "purple" },
};

export default function Header({
	breadcrumb,
	title,
	dateLabel,
	orderType,
	brand,
	canRequestInvoice,
	invoiceDaysLeft,
	invoiceDeadlineLabel = null,
	gdaOrderId,
	gdaConsecutivo,
	onRequestInvoice,
	onDownload,
	onShare,
	onSendEmail,
	isCancelled = false,
	cancelledAtLabel = null,
}) {
	const config = typeConfig[orderType] || typeConfig.without_appointment;
	const TypeIcon = config.icon;
	const showTypeBadge = orderType !== "without_appointment";

	return (
		<div className="min-w-0 max-w-full overflow-hidden rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
			{isCancelled && (
				<div
					className="mb-4 flex gap-3 rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900/60 dark:bg-red-950/40"
					role="status"
				>
					<ExclamationTriangleIcon className="size-5 shrink-0 text-red-600 dark:text-red-400" aria-hidden />
					<div className="min-w-0 space-y-1">
						<p className="text-sm font-semibold text-red-900 dark:text-red-100">Pedido cancelado</p>
						<p className="text-sm text-red-800/90 dark:text-red-200/90">
							Este pedido fue cancelado
							{cancelledAtLabel ? ` el ${cancelledAtLabel}` : ""}. Puedes consultar el detalle del pedido, pero
							las acciones de seguimiento ya no están disponibles.
						</p>
					</div>
				</div>
			)}
			<p className="mb-3 break-words text-sm text-zinc-500 dark:text-slate-400">{breadcrumb}</p>
			<div className="flex min-w-0 flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
				<div className="min-w-0 max-w-full space-y-3">
					<div className="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center sm:gap-4">
						{brand && (
							<div className="shrink-0 rounded-xl border border-zinc-200 bg-white p-2 dark:border-slate-700 dark:bg-slate-950">
								<img
									src={`/images/gda/GDA-${String(brand).toUpperCase()}.png`}
									alt=""
									className="h-12 w-auto max-w-[min(140px,100%)] object-contain sm:h-14"
									onError={(e) => {
										e.currentTarget.src = "/images/gda/GDA.png";
									}}
								/>
							</div>
						)}
						<h1 className="min-w-0 break-words text-xl font-semibold tracking-tight text-zinc-900 dark:text-white sm:text-2xl lg:text-3xl">
							{title}
						</h1>
					</div>
					<div className="flex max-w-full flex-wrap gap-2">
						{gdaOrderId && (
							<Badge color="famedic" className="max-w-full break-all">
								<QrCodeIcon className="size-4 shrink-0" />
								<span className="min-w-0">Folio: {gdaOrderId}</span>
							</Badge>
						)}
						{gdaConsecutivo && (
							<Badge color="sky" className="max-w-full break-all">
								<QrCodeIcon className="size-4 shrink-0" />
								<span className="min-w-0">Identificador: {gdaConsecutivo}</span>
							</Badge>
						)}
					</div>
					<div className="flex flex-wrap items-center gap-2">
						<Badge color="slate" className="max-w-full break-words">
							{dateLabel}
						</Badge>
						{showTypeBadge && (
							<Badge color={config.color} className="max-w-full">
								<TypeIcon className="size-4 shrink-0" />
								<span className="min-w-0">{config.label}</span>
							</Badge>
						)}
						{isCancelled ? (
							<Badge color="red" className="max-w-full">
								Cancelado
							</Badge>
						) : (
							<Badge color="green" className="max-w-full break-words text-xs sm:text-sm">
								Sincronización automática
							</Badge>
						)}
					</div>
				</div>
				<div className="flex min-w-0 w-full max-w-full flex-col items-stretch gap-2 sm:flex-row sm:flex-wrap sm:items-start lg:w-auto lg:max-w-md lg:justify-end">
					<Button
						outline
						type="button"
						className="w-full shrink-0 justify-center self-start sm:w-auto"
						onClick={onDownload}
						title="Descargar orden de compra en PDF"
						aria-label="Descargar orden de compra en PDF"
					>
						<PdfFileIcon data-slot="icon" className="size-4" />
						Descargar orden
					</Button>
					{!isCancelled && onSendEmail && (
						<Button
							outline
							type="button"
							className="w-full shrink-0 justify-center self-start sm:w-auto"
							onClick={onSendEmail}
							title="Enviar correo de orden de compra"
							aria-label="Enviar correo de orden de compra"
						>
							<EnvelopeIcon data-slot="icon" className="size-4" aria-hidden />
							Enviar correo
						</Button>
					)}
					{!isCancelled && onShare && (
						<Button
							outline
							type="button"
							className="w-full shrink-0 justify-center self-start sm:w-auto"
							onClick={onShare}
							title="Compartir orden de compra"
							aria-label="Compartir orden de compra"
						>
							<ShareIcon data-slot="icon" className="size-4" aria-hidden />
							Compartir
						</Button>
					)}
					{canRequestInvoice && !isCancelled && (
						<div className="flex w-full min-w-0 flex-col gap-1 sm:w-auto">
							<Button type="button" className="w-full justify-center sm:w-auto" onClick={onRequestInvoice}>
								Solicitar factura
							</Button>
							<p className="text-center text-xs text-zinc-500 dark:text-slate-400 sm:text-left">
								{invoiceDeadlineLabel
									? `Hasta el ${invoiceDeadlineLabel} · ${formatDaysLeft(invoiceDaysLeft).toLowerCase()}`
									: `${formatDaysLeft(invoiceDaysLeft)} para solicitar factura`}
							</p>
						</div>
					)}
				</div>
			</div>
		</div>
	);
}
