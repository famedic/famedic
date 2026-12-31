import { useState } from "react";
import { Link, router } from "@inertiajs/react";
import { CheckCircleIcon, EnvelopeIcon, ArrowLeftIcon, ArrowPathIcon } from "@heroicons/react/24/outline";
import PublicSiteShell from "@/Components/Home/PublicSiteShell";
import "../../../css/blog-redesign.css";

export default function NewsletterUnsubscribe({ subscriber, confirmUrl, resubscribeUrl, blogUrl, homeShell = {} }) {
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
		<PublicSiteShell
			title="Baja del boletín · Educación en Salud"
			homeShell={homeShell}
			activeMatch="/educacion-en-salud"
			rootClassName="fm-blog-root"
		>
			<div className="fm-blog-container py-6 sm:py-10">
				<div className="mx-auto w-full max-w-xl rounded-[24px] border border-[#E3EAF2] bg-white p-6 shadow-[0_10px_32px_rgba(31,27,77,0.06)] sm:p-10">
					<div className="flex items-center gap-3">
						<span
							className={
								subscriber.is_active
									? "flex size-12 shrink-0 items-center justify-center rounded-2xl bg-[#DCEEF9] text-[#1F1B4D]"
									: "flex size-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600"
							}
						>
							{subscriber.is_active ? <EnvelopeIcon className="size-6" /> : <CheckCircleIcon className="size-6" />}
						</span>
						<div>
							<p className="text-xs font-semibold uppercase tracking-wider text-[#2A9BD8]">
								Educación en Salud · Boletín
							</p>
							<h1 className="font-poppins text-xl font-bold text-[#1F1B4D] sm:text-2xl">
								{subscriber.is_active ? "¿Deseas darte de baja del boletín?" : "Ya estás dado de baja"}
							</h1>
						</div>
					</div>

					<div className="mt-6 rounded-2xl border border-[#E3EAF2] bg-[#F2F7FB] p-4 text-sm text-[#2F354C]">
						<p>
							<span className="font-semibold text-[#1F1B4D]">Correo:</span> {subscriber.email}
						</p>
						<p className="mt-1">
							<span className="font-semibold text-[#1F1B4D]">Estado actual:</span>{" "}
							<span
								className={
									subscriber.is_active
										? "inline-flex items-center rounded-full bg-[#DCEEF9] px-2.5 py-0.5 text-xs font-semibold text-[#1F1B4D]"
										: "inline-flex items-center rounded-full bg-zinc-200 px-2.5 py-0.5 text-xs font-semibold text-zinc-700"
								}
							>
								{subscriber.is_active ? "Suscripción activa" : "Dado de baja"}
							</span>
						</p>
						{subscriber.article_title ? (
							<p className="mt-1">
								<span className="font-semibold text-[#1F1B4D]">Alta desde artículo:</span>{" "}
								{subscriber.article_url ? (
									<Link href={subscriber.article_url} className="text-[#2A9BD8] underline hover:opacity-80">
										{subscriber.article_title}
									</Link>
								) : (
									subscriber.article_title
								)}
							</p>
						) : (
							<p className="mt-1">
								<span className="font-semibold text-[#1F1B4D]">Origen:</span> {subscriber.source_label}
							</p>
						)}
					</div>

					{subscriber.is_active ? (
						<div className="mt-6 space-y-4">
							<p className="text-sm leading-relaxed text-[#575C70]">
								Al confirmar, dejaremos de enviarte correos del boletín de Educación en Salud. Si cambias de
								opinión, podrás volver a suscribirte en cualquier momento.
							</p>
							<div className="flex flex-wrap items-center gap-3">
								<button
									type="button"
									disabled={processing}
									onClick={handleConfirm}
									className="fm-blog-btn-navy disabled:opacity-60"
								>
									{processing ? "Confirmando…" : "Confirmar baja del boletín"}
								</button>
								<Link href={blogUrl} className="fm-blog-btn-soft">
									<ArrowLeftIcon className="size-4" />
									Mantener suscripción
								</Link>
							</div>
						</div>
					) : (
						<div className="mt-6 space-y-4">
							<p className="text-sm leading-relaxed text-[#575C70]">
								No recibirás más correos del boletín de Educación en Salud en esta dirección. Si fue un error o
								deseas volver a recibir nuestros consejos, puedes reactivar tu suscripción con un clic.
							</p>
							<div className="flex flex-wrap items-center gap-3">
								<button
									type="button"
									disabled={processing}
									onClick={handleResubscribe}
									className="fm-blog-btn-lime disabled:opacity-60"
								>
									<ArrowPathIcon className="size-4" />
									{processing ? "Reactivando…" : "Volver a suscribirme"}
								</button>
								<Link href={blogUrl} className="fm-blog-btn-soft">
									<ArrowLeftIcon className="size-4" />
									Ir a Educación en Salud
								</Link>
							</div>
						</div>
					)}
				</div>
			</div>
		</PublicSiteShell>
	);
}
