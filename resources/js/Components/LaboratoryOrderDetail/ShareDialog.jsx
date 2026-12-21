import { router, usePage } from "@inertiajs/react";
import { useEffect, useMemo, useState } from "react";
import { Button } from "@/Components/Catalyst/button";
import {
	Dialog,
	DialogActions,
	DialogBody,
	DialogDescription,
	DialogTitle,
} from "@/Components/Catalyst/dialog";
import { Input } from "@/Components/Catalyst/input";
import { Textarea } from "@/Components/Catalyst/textarea";
import { buildEmailShareUrl, buildLaboratoryOrderShareMessage, buildWhatsAppShareUrl } from "@/lib/laboratoryOrderShare";
import {
	ArrowPathIcon,
	ClipboardDocumentIcon,
	EnvelopeIcon,
	ShareIcon,
	XMarkIcon,
} from "@heroicons/react/24/outline";

function parseEmails(value) {
	return [...new Set(
		String(value || "")
			.split(/[\s,;]+/)
			.map((email) => email.trim().toLowerCase())
			.filter(Boolean),
	)];
}

export default function ShareDialog({ isOpen, onClose, purchaseId, focusEmail = false }) {
	const { auth } = usePage().props;
	const accountEmail = auth?.user?.email || "";
	const [share, setShare] = useState(null);
	const [shareUrl, setShareUrl] = useState("");
	const [ttlHours, setTtlHours] = useState(72);
	const [loading, setLoading] = useState(false);
	const [processing, setProcessing] = useState(false);
	const [sendingEmail, setSendingEmail] = useState(false);
	const [sendingOwnEmail, setSendingOwnEmail] = useState(false);
	const [error, setError] = useState("");
	const [success, setSuccess] = useState("");
	const [copied, setCopied] = useState(false);
	const [emailsValue, setEmailsValue] = useState("");

	useEffect(() => {
		if (!isOpen || !purchaseId) {
			return;
		}

		let cancelled = false;

		setShare(null);
		setShareUrl("");
		setTtlHours(72);
		setError("");
		setSuccess("");
		setCopied(false);
		setEmailsValue(focusEmail && accountEmail ? accountEmail : "");
		setLoading(true);

		window.axios
			.post(route("laboratory-purchases.shares.store", { laboratory_purchase: purchaseId }))
			.then(({ data }) => {
				if (cancelled) return;

				setShare(data.share);
				setShareUrl(data.url);
				setTtlHours(data.ttl_hours ?? 72);
			})
			.catch((err) => {
				if (cancelled) return;

				setShare(null);
				setShareUrl("");
				setError(err?.response?.data?.message || "No pudimos preparar el enlace. Intenta de nuevo.");
			})
			.finally(() => {
				if (!cancelled) {
					setLoading(false);
				}
			});

		return () => {
			cancelled = true;
		};
	}, [isOpen, purchaseId, focusEmail, accountEmail]);

	const whatsAppUrl = useMemo(() => (shareUrl ? buildWhatsAppShareUrl(shareUrl) : "#"), [shareUrl]);
	const emailUrl = useMemo(() => (shareUrl ? buildEmailShareUrl(shareUrl) : "#"), [shareUrl]);

	const revokeShare = async () => {
		if (!purchaseId || !share?.id || processing) return;

		setProcessing(true);
		setError("");
		setCopied(false);

		try {
			const { data } = await window.axios.delete(
				route("laboratory-purchases.shares.destroy", {
					laboratory_purchase: purchaseId,
					share: share.id,
				}),
			);
			setShare(data.share);
			setShareUrl("");
			router.reload({ only: ["activeLaboratoryPurchaseShare"] });
		} catch (err) {
			setError(err?.response?.data?.message || "No pudimos desactivar el enlace. Intenta de nuevo.");
		} finally {
			setProcessing(false);
		}
	};

	const copyShareUrl = async () => {
		if (!shareUrl) return;

		try {
			if (!window.navigator.clipboard?.writeText) {
				throw new Error("clipboard_unavailable");
			}

			await window.navigator.clipboard.writeText(shareUrl);
			setCopied(true);
		} catch {
			setCopied(false);
			setError("No pudimos copiar automaticamente. Selecciona el enlace y copialo manualmente.");
		}
	};

	const nativeShare = async () => {
		if (!shareUrl || !window.navigator.share) return;

		await window.navigator.share({
			title: "Cita de laboratorio FAMEDIC",
			text: buildLaboratoryOrderShareMessage(shareUrl),
			url: shareUrl,
		});
	};

	const sendOrderEmail = async () => {
		if (!purchaseId || sendingOwnEmail) return;

		setSendingOwnEmail(true);
		setError("");
		setSuccess("");

		try {
			const { data } = await window.axios.post(
				route("laboratory-purchases.send-confirmation-email", { laboratory_purchase: purchaseId }),
			);
			setSuccess(`Enviamos la orden de compra a ${data.email}.`);
		} catch (err) {
			setError(err?.response?.data?.message || "No pudimos enviar el correo de la orden. Intenta de nuevo.");
		} finally {
			setSendingOwnEmail(false);
		}
	};

	const shareByEmail = async () => {
		if (!purchaseId || sendingEmail) return;

		const emails = parseEmails(emailsValue);
		if (emails.length === 0) {
			setError("Agrega al menos un correo electrónico.");
			return;
		}

		setSendingEmail(true);
		setError("");
		setSuccess("");

		try {
			const { data } = await window.axios.post(
				route("laboratory-purchases.shares.email", { laboratory_purchase: purchaseId }),
				{ emails },
			);
			if (data.share) {
				setShare(data.share);
			}
			if (data.url) {
				setShareUrl(data.url);
			}
			setSuccess(
				data.sent === 1
					? `Enviamos la orden de compra, el PDF y la liga a ${data.emails[0]}.`
					: `Enviamos la orden de compra, el PDF y la liga a ${data.sent} correos.`,
			);
		} catch (err) {
			const emailError = err?.response?.data?.errors?.emails?.[0]
				|| err?.response?.data?.errors?.["emails.0"]?.[0];
			setError(emailError || err?.response?.data?.message || "No pudimos enviar la orden por correo. Intenta de nuevo.");
		} finally {
			setSendingEmail(false);
		}
	};

	const canUseNativeShare = Boolean(shareUrl && typeof window !== "undefined" && window.navigator.share);
	const hasShareReady = Boolean(shareUrl && !loading);
	const showActions = hasShareReady || loading || Boolean(error) || Boolean(success);

	return (
		<Dialog open={isOpen} onClose={onClose} size="lg">
			<DialogTitle>Compartir orden de laboratorio</DialogTitle>
			<DialogDescription>
				Envía la orden de compra por correo con el PDF y una liga, o comparte el enlace temporal.
			</DialogDescription>

			{showActions && (
				<DialogBody className="space-y-5">
					{loading && (
						<div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-200">
							<ArrowPathIcon className="size-4 shrink-0 animate-spin" aria-hidden />
							Preparando enlace para compartir...
						</div>
					)}

					<div className="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
						<div>
							<p className="text-sm font-medium text-zinc-900 dark:text-white">Enviar orden de compra</p>
							<p className="mt-1 text-sm text-zinc-600 dark:text-slate-300">
								Puedes reenviar el correo de tu compra o compartirlo con una o varias personas.
							</p>
						</div>
						{accountEmail && (
							<Button type="button" outline className="w-full justify-center" disabled={sendingOwnEmail} onClick={sendOrderEmail}>
								{sendingOwnEmail ? <ArrowPathIcon data-slot="icon" className="size-4 animate-spin" /> : <EnvelopeIcon data-slot="icon" className="size-4" />}
								Enviar correo de orden de compra a {accountEmail}
							</Button>
						)}
						<label className="block text-sm font-medium text-zinc-900 dark:text-white" htmlFor="share-order-emails">
							Correos para compartir
						</label>
						<Textarea
							id="share-order-emails"
							rows={3}
							value={emailsValue}
							onChange={(event) => setEmailsValue(event.target.value)}
							placeholder="familiar@correo.com, medico@correo.com"
							disabled={sendingEmail}
						/>
						<p className="text-sm text-zinc-500 dark:text-slate-400">
							Separa varios correos con coma, espacio o salto de línea. Cada persona recibirá el correo de compra, el PDF y la liga para ver la orden.
						</p>
						<Button type="button" color="famedic" className="w-full justify-center" disabled={sendingEmail} onClick={shareByEmail}>
							{sendingEmail ? <ArrowPathIcon data-slot="icon" className="size-4 animate-spin" /> : <EnvelopeIcon data-slot="icon" className="size-4" />}
							Enviar orden por correo
						</Button>
					</div>

					{hasShareReady && (
						<div className="space-y-3">
							<label className="block text-sm font-medium text-zinc-900 dark:text-white">
								Enlace para compartir
							</label>
							<Input readOnly value={shareUrl} onFocus={(event) => event.currentTarget.select()} />
							<div className="space-y-1">
								<p className="text-sm text-zinc-600 dark:text-slate-300">
									Este enlace estara disponible durante {ttlHours} horas.
								</p>
								{share?.formatted_expires_at && (
									<p className="text-sm text-zinc-500 dark:text-slate-400">
										Valido hasta: {share.formatted_expires_at}
									</p>
								)}
							</div>
						</div>
					)}

					{error && (
						<p className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-100">
							{error}
						</p>
					)}

					{success && (
						<p className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-100">
							{success}
						</p>
					)}

					{hasShareReady && (
						<div className="grid gap-2 sm:grid-cols-2">
							{canUseNativeShare && (
								<Button type="button" outline onClick={nativeShare}>
									<ShareIcon data-slot="icon" className="size-4" />
									Compartir
								</Button>
							)}
							<Button type="button" outline onClick={copyShareUrl}>
								<ClipboardDocumentIcon data-slot="icon" className="size-4" />
								{copied ? "Copiado" : "Copiar"}
							</Button>
							<a href={whatsAppUrl} target="_blank" rel="noreferrer noopener">
								<Button type="button" outline className="w-full">
									<ShareIcon data-slot="icon" className="size-4" />
									WhatsApp
								</Button>
							</a>
							<a href={emailUrl}>
								<Button type="button" outline className="w-full">
									<EnvelopeIcon data-slot="icon" className="size-4" />
									Correo
								</Button>
							</a>
						</div>
					)}
				</DialogBody>
			)}

			<DialogActions className={showActions ? "!mt-6" : "!mt-5"}>
				<Button plain type="button" onClick={onClose}>
					<XMarkIcon data-slot="icon" className="size-4" />
					Cerrar
				</Button>
				{hasShareReady && share?.id && !share?.revoked_at && (
					<Button outline type="button" disabled={processing} onClick={revokeShare}>
						Desactivar enlace
					</Button>
				)}
			</DialogActions>
		</Dialog>
	);
}
