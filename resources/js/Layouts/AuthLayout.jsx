import { Head, Link } from "@inertiajs/react";
import Notification from "@/Components/Notification";
import OdessaLogo from "@/Components/OdessaLogo";
import { LinkIcon } from "@heroicons/react/20/solid";
import useTrackingEvents from "@/Hooks/useTrackingEvents";
import AppLayout from "@/Layouts/AppLayout";
import EnvironmentIndicator from "@/Components/EnvironmentBanner";
import "../../css/auth-redesign.css";

const BENEFITS = [
	"Consultas médicas 24/7 para toda tu familia",
	"Estudios de laboratorio e imagen con descuento de hasta 60%",
	"Accede a tus resultados clínicos",
	"Solicita la factura de tus servicios",
	"Recibe asesoría psicológica, nutricional y legal",
];

const LAB_LOGOS = [
	{ src: "/images/gda/trimmed/GDA-AZTECA.png", alt: "Laboratorio Azteca" },
	{ src: "/images/gda/trimmed/GDA-JENNER.png", alt: "Jenner" },
	{ src: "/images/gda/trimmed/GDA-LIACSA.png", alt: "Liacsa" },
	{ src: "/images/gda/trimmed/GDA-OLAB.png", alt: "Olab" },
	{ src: "/images/gda/trimmed/GDA-SWISSLAB.png", alt: "Swisslab" },
];

function CheckIcon() {
	return (
		<svg
			width="13"
			height="13"
			viewBox="0 0 24 24"
			fill="none"
			stroke="#D3F73C"
			strokeWidth="3.2"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
		>
			<path d="M20 6 9 17l-5-5" />
		</svg>
	);
}

function MexicoFlag() {
	return (
		<span className="fm-auth-flag" aria-hidden="true">
			<i />
			<i />
			<i />
		</span>
	);
}

function BrandLogo({ showOdessaLogo }) {
	return (
		<Link href={route("welcome")} className="fm-auth-logo">
			{showOdessaLogo && (
				<>
					<OdessaLogo className="h-9 w-auto" />
					<LinkIcon className="h-5 w-5 text-white/70" />
				</>
			)}
			<img
				src="/images/home-redesign/logo-famedic.svg"
				alt="Famedic"
				width={146}
				height={50}
				className="fm-auth-logo-img"
			/>
			<EnvironmentIndicator />
		</Link>
	);
}

function SupportFooter() {
	return (
		<div className="fm-auth-support">
			<p>
				¿Problemas técnicos? Contacta a{" "}
				<a href="mailto:contacto@famedic.com.mx">
					contacto@famedic.com.mx
				</a>
			</p>
			<p>© {new Date().getFullYear()} Famedic. Todos los derechos reservados.</p>
		</div>
	);
}

function AssistanceLine() {
	return (
		<div className="fm-auth-assist">
			<span>
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
					<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z" />
				</svg>
				Asistencia al: <a href="tel:8128601893">81 2860 1893</a>
			</span>
			<span>
				<MexicoFlag /> Cobertura en todo México
			</span>
		</div>
	);
}

export default function AuthLayout({
	title,
	header,
	children,
	showOdessaLogo = false,
	brandTitle = (
		<>
			La salud de tu familia, <em>en un solo lugar.</em>
		</>
	),
	wide = false,
}) {
	useTrackingEvents();

	return (
		<AppLayout>
			<Head title={title} />

			<div className="fm-auth-root">
				<div className="fm-auth-split">
					{/* Panel de marca (escritorio) */}
					<aside className="fm-auth-brand">
						<span className="fm-auth-blob fm-auth-blob-a" aria-hidden="true" />
						<span className="fm-auth-blob fm-auth-blob-b" aria-hidden="true" />

						<div className="fm-auth-brand-top">
							<BrandLogo showOdessaLogo={showOdessaLogo} />
							<span className="fm-auth-tagline">Salud y tecnología a bajo costo</span>
						</div>

						<h2 className="fm-auth-brand-title">{brandTitle}</h2>
						<p className="fm-auth-brand-sub">
							Compra estudios con descuento, consulta resultados y gestiona la salud de tu familia desde una sola cuenta.
						</p>

						<div className="fm-auth-benefits-title">Beneficios de tu cuenta</div>
						<ul className="fm-auth-benefits">
							{BENEFITS.map((benefit) => (
								<li key={benefit}>
									<span className="fm-auth-check">
										<CheckIcon />
									</span>
									<span>{benefit}</span>
								</li>
							))}
						</ul>

						<div className="fm-auth-photo">
							<img
								src="/images/home-redesign/hero-slide-3.webp"
								alt="Familia disfrutando en casa"
								loading="lazy"
							/>
							<span className="fm-auth-photo-cap">
								<span className="fm-auth-photo-pill">Hasta 60% menos</span> en estudios clínicos
							</span>
						</div>

						<div className="fm-auth-labs">
							<div className="fm-auth-labs-title">Laboratorios aliados</div>
							<div className="fm-auth-labs-row">
								{LAB_LOGOS.map((logo) => (
									<span key={logo.src}>
										<img src={logo.src} alt={logo.alt} loading="lazy" />
									</span>
								))}
							</div>
						</div>

						<div className="fm-auth-brand-foot">
							<AssistanceLine />
						</div>
					</aside>

					{/* Encabezado de marca (móvil) */}
					<div className="fm-auth-mobile-brand">
						<div className="fm-auth-brand-top">
							<BrandLogo showOdessaLogo={showOdessaLogo} />
							<Link href={route("welcome")} className="fm-auth-back fm-auth-back-mobile">
								Volver al inicio
							</Link>
						</div>
						<p className="fm-auth-mobile-title">{brandTitle}</p>
						<p className="fm-auth-mobile-sub">Salud y tecnología a bajo costo</p>
					</div>

					{/* Formulario */}
					<section className="fm-auth-formside">
						<div className="fm-auth-topbar">
							<Link href={route("welcome")} className="fm-auth-back">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
									<path d="M19 12H5M11 18l-6-6 6-6" />
								</svg>
								Volver al inicio
							</Link>
						</div>

						<div className={"fm-auth-card" + (wide ? " fm-auth-card-wide" : "")}>
							{header && <div className="fm-auth-card-head">{header}</div>}
							<div className="fm-auth-card-body">{children}</div>
						</div>

						<div className="fm-auth-mobile-extra">
							<details className="fm-auth-mobile-benefits">
								<summary>
									Beneficios de tu cuenta
									<span aria-hidden="true">▾</span>
								</summary>
								<ul className="fm-auth-benefits fm-auth-benefits-light">
									{BENEFITS.map((benefit) => (
										<li key={benefit}>
											<span className="fm-auth-check fm-auth-check-navy">
												<CheckIcon />
											</span>
											<span>{benefit}</span>
										</li>
									))}
								</ul>
							</details>
							<AssistanceLine />
						</div>

						<SupportFooter />
					</section>
				</div>
			</div>

			<Notification />
		</AppLayout>
	);
}
