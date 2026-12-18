import { useState } from "react";
import { Link, router } from "@inertiajs/react";
import { CheckCircleIcon, EnvelopeIcon, ArrowLeftIcon, ArrowPathIcon } from "@heroicons/react/24/outline";
import FamedicLayout from "@/Layouts/FamedicLayout";

export default function NewsletterUnsubscribe({ subscriber, confirmUrl, resubscribeUrl, blogUrl }) {
	const [processing, setProcessing] = useState(false);

	const handleConfirm = () => {
		setProcessing(true);
		router.post(confirmUrl, {}, {
			preserveScroll: true,
			onFinish: () => setProcessing(false),
		});
	};

	const handleResubscribe = () => {
		setProcessing(true);
		router.post(resubscribeUrl, {}, {
			preserveScroll: true,
			onFinish: () => setProcessing(false),
		});
	};

	return (
		<FamedicLayout title="Baja del boletín · Educación en Salud">
			<div className="mx-auto w-full max-w-xl py-10 sm:py-16">
				<div className="rounded-2xl border border-blue-100 bg-white p-6 shadow-sm sm:p-10">
					<div className="flex items-center gap-3">
						<span
							className={
								subscriber.is_active
									? "flex size-12 shrink-0 items-center justify-center rounded-2xl bg-[#EEF4FF] text-[#1D6FE0]"
									: "flex size-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600"
							}
						>
							{subscriber.is_active ? <EnvelopeIcon className="size-6" /> : <CheckCircleIcon className="size-6" />}
						</span>
						<div>
							<p className="text-xs font-semibold uppercase tracking-wider text-[#1D6FE0]">
								Educación en Salud · Boletín
							</p>
							<h1 className="font-poppins text-xl font-bold text-[#0B1F4B] sm:text-2xl">
								{subscriber.is_active ? "¿Deseas darte de baja del boletín?" : "Ya estás dado de baja"}
							</h1>
						</div>
					</div>

					<div className="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-700">
						<p>
							<span className="font-semibold text-slate-900">Correo:</span> {subscriber.email}
						</p>
						<p className="mt-1">
							<span className="font-semibold text-slate-900">Estado actual:</span>{" "}
							<span
								className={
									subscriber.is_active
										? "inline-flex items-center rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-800"
										: "inline-flex items-center rounded-full bg-zinc-200 px-2.5 py-0.5 text-xs font-semibold text-zinc-700"
								}
							>
								{subscriber.is_active ? "Suscripción activa" : "Dado de baja"}
							</span>
						</p>
						{subscriber.article_title ? (
							<p className="mt-1">
								<span className="font-semibold text-slate-900">Alta desde artículo:</span>{" "}
								{subscriber.article_url ? (
									<Link href={subscriber.article_url} className="text-[#1D6FE0] underline hover:opacity-80">
										{subscriber.article_title}
									</Link>
								) : (
									subscriber.article_title
								)}
							</p>
						) : (
							<p className="mt-1">
								<span className="font-semibold text-slate-900">Origen:</span> {subscriber.source_label}
							</p>
						)}
					</div>

					{subscriber.is_active ? (
						<div className="mt-6 space-y-4">
							<p className="text-sm leading-relaxed text-slate-600">
								Al confirmar, dejaremos de enviarte correos del boletín de Educación en Salud. Si cambias de
								opinión, podrás volver a suscribirte en cualquier momento.
							</p>
							<div className="flex flex-wrap items-center gap-3">
								<button
									type="button"
									disabled={processing}
									onClick={handleConfirm}
									className="inline-flex items-center justify-center rounded-full bg-[#0B1F4B] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#133273] disabled:opacity-60"
								>
									{processing ? "Confirmando…" : "Confirmar baja del boletín"}
								</button>
								<Link
									href={blogUrl}
									className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
								>
									<ArrowLeftIcon className="size-4" />
									Mantener suscripción
								</Link>
							</div>
						</div>
					) : (
						<div className="mt-6 space-y-4">
							<p className="text-sm leading-relaxed text-slate-600">
								No recibirás más correos del boletín de Educación en Salud en esta dirección. Si fue un error o
								deseas volver a recibir nuestros consejos, puedes reactivar tu suscripción con un clic.
							</p>
							<div className="flex flex-wrap items-center gap-3">
								<button
									type="button"
									disabled={processing}
									onClick={handleResubscribe}
									className="inline-flex items-center gap-1.5 rounded-full bg-[#1D6FE0] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#155BBF] disabled:opacity-60"
								>
									<ArrowPathIcon className="size-4" />
									{processing ? "Reactivando…" : "Volver a suscribirme"}
								</button>
								<Link
									href={blogUrl}
									className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
								>
									<ArrowLeftIcon className="size-4" />
									Ir a Educación en Salud
								</Link>
							</div>
						</div>
					)}
				</div>
			</div>
		</FamedicLayout>
	);
}
