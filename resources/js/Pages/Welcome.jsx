import { Head, Link, router, usePage } from "@inertiajs/react";
import { useEffect, useMemo, useRef, useState } from "react";
import clsx from "clsx";
import useTrackingEvents from "@/Hooks/useTrackingEvents";
import Notification from "@/Components/Notification";
import "../../css/home-redesign.css";
import CoverageMap from "@/Components/Home/CoverageMap";
import StudiesCatalog from "@/Components/Home/StudiesCatalog";
import {
	FramerScale,
	PackagesSection,
	SaludSection,
	OrientaSection,
	FamilySection,
	CommunitySection,
	ReviewsSection,
	ArticlesSection,
	RegistroSection,
	FooterSection,
} from "@/Components/Home/FramerHomeSections";

function isExternalUrl(url) {
	if (!url) return false;
	return /^https?:\/\/|^mailto:|^tel:/i.test(url);
}

function SmartLink({ href = "#", className = "", children, ...props }) {
	if (isExternalUrl(href) || href.startsWith("#")) {
		return (
			<a
				href={href}
				className={className}
				target={href.startsWith("http") ? "_blank" : undefined}
				rel={href.startsWith("http") ? "noopener noreferrer" : undefined}
				{...props}
			>
				{children}
			</a>
		);
	}
	return (
		<Link href={href} className={className} {...props}>
			{children}
		</Link>
	);
}

function MultilineText({ text }) {
	if (!text) return null;
	const parts = String(text).split("\n");
	return parts.map((line, i) => (
		<span key={i}>
			{line}
			{i < parts.length - 1 && <br />}
		</span>
	));
}

function FamedicWordmark({ light = false }) {
	return (
		<span className="inline-flex items-center gap-2.5">
			<span
				className={clsx(
					"inline-flex h-9 w-9 items-center justify-center rounded-xl font-bold text-lg shadow-sm",
					light ? "bg-white text-[#1F1B4D]" : "bg-[#1F1B4D] text-[#C4EC12]"
				)}
			>
				F
			</span>
			<span
				className={clsx(
					"text-xl font-bold tracking-tight",
					light ? "text-white" : "text-[#1F1B4D]"
				)}
			>
				famedic
			</span>
		</span>
	);
}

function ArrowRightIcon({ className = "w-4 h-4" }) {
	return (
		<svg className={className} fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
			<path strokeLinecap="round" strokeLinejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
		</svg>
	);
}

function CheckCircleIcon({ className = "w-5 h-5" }) {
	return (
		<svg className={className} viewBox="0 0 20 20" fill="currentColor">
			<path
				fillRule="evenodd"
				d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z"
				clipRule="evenodd"
			/>
		</svg>
	);
}

function StarIcon({ className = "w-4 h-4" }) {
	return (
		<svg className={className} viewBox="0 0 20 20" fill="currentColor">
			<path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 0 0 .95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 0 0-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 0 0-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 0 0-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 0 0 .951-.69l1.07-3.292Z" />
		</svg>
	);
}

function FramerArrowIcon() {
	return (
		<svg xmlns="http://www.w3.org/2000/svg" viewBox="330 350 432 340" width="24" height="19" aria-hidden="true">
			<path
				fill="currentColor"
				d="M755.15,524.25c1.09-2.63,1.09-5.59,0-8.22-.55-1.32-1.34-2.52-2.34-3.51l-151.33-151.33c-4.21-4.21-11.02-4.21-15.22,0-4.21,4.21-4.21,11.02,0,15.22l132.97,132.97h-300.71c-5.95,0-10.77,4.81-10.77,10.77,0,5.95,4.81,10.77,10.77,10.77h300.71l-132.97,132.97c-4.21,4.21-4.21,11.02,0,15.22,2.1,2.1,4.86,3.15,7.61,3.15s5.51-1.05,7.61-3.15l151.33-151.33c1-1,1.79-2.19,2.34-3.51Z"
			/>
			<path
				fill="currentColor"
				d="M357.67,545.17c-13.8,0-25.02-11.23-25.02-25.02s11.23-25.04,25.02-25.04,25.02,11.23,25.02,25.04c0,13.79-11.23,25.02-25.02,25.02Z"
			/>
		</svg>
	);
}

const defaultHeroSlides = [
	{
		title: "La salud de tu familia,\nen un solo lugar.",
		subtitle:
			"Compra estudios con descuento, consulta resultados y gestiona la salud de tu familia desde una sola cuenta.",
		cta_label: "Comienza Ahora",
		cta_url: "/register",
		image_path: "/images/home-redesign/sombra.jpg",
	},
];

export default function Welcome({ homeContent }) {
	useTrackingEvents();

	const { auth } = usePage().props;
	const user = auth?.user || null;

	const sections = homeContent?.sections || {};
	const slides = homeContent?.slides || [];
	const heroSlides = slides.length > 0 ? slides : defaultHeroSlides;
	const studies = homeContent?.studies || [];
	const packages = homeContent?.packages || [];
	const reviews = homeContent?.reviews || [];
	const articles = homeContent?.articles || [];

	const header = sections.header?.content || {};
	const promoSearch = sections.promo_search?.content || {};
	const mostSearchedHeader = sections.most_searched_header?.content || {};
	const coverage = sections.coverage?.content || {};
	const packagesHeader = sections.packages_header?.content || {};
	const healthReach = sections.health_reach?.content || {};
	const orienta = sections.orienta?.content || {};
	const family = sections.family?.content || {};
	const community = sections.community?.content || {};
	const reviewsHeader = sections.reviews_header?.content || {};
	const articlesHeader = sections.articles_header?.content || {};
	const ctaBanner = sections.cta_banner?.content || {};
	const footer = sections.footer?.content || {};

	const [currentSlide, setCurrentSlide] = useState(0);
	const [heroPaused, setHeroPaused] = useState(false);
	const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
	const heroTouchStartX = useRef(null);
	const [searchQuery, setSearchQuery] = useState("");
	const [ctaEmail, setCtaEmail] = useState("");
	const [newsletterEmail, setNewsletterEmail] = useState("");
	const [newsletterSent, setNewsletterSent] = useState(false);

	// Si se abre la página con un ancla (#paquetes, #cobertura...), baja hasta esa sección
	// cuando ya está dibujada. Lo usa el botón "Ver página" del editor.
	useEffect(() => {
		const id = decodeURIComponent(window.location.hash.replace("#", ""));
		if (!id) return;
		const t = window.setTimeout(() => {
			const el = document.getElementById(id);
			if (el) el.scrollIntoView({ block: "start" });
		}, 400);
		return () => window.clearTimeout(t);
	}, []);

	useEffect(() => {
		if (heroSlides.length <= 1 || heroPaused) return undefined;
		const timer = setInterval(() => {
			setCurrentSlide((prev) => (prev + 1) % heroSlides.length);
		}, 6000);
		return () => clearInterval(timer);
	}, [heroSlides.length, heroPaused]);

	// El botón flotante de WhatsApp (esquina inferior derecha) puede tapar la
	// flecha derecha del carrusel "Los más buscados" al hacer scroll. Si se
	// cruzan, se sube el botón justo por encima de la flecha.
	useEffect(() => {
		let frame = 0;
		const adjust = () => {
			frame = 0;
			const wa = document.getElementById("ac-whatsapp-widget-wrapper");
			const arrow = document.querySelector('.fm-st-arrow[aria-label="Siguiente"]');
			if (!wa) return;
			wa.style.transform = "";
			if (!arrow) return;
			const visible = document.getElementById("ac-whatsapp-widget-button") || wa;
			const a = visible.getBoundingClientRect();
			const b = arrow.getBoundingClientRect();
			const gap = 12;
			const hit =
				a.left < b.right + gap &&
				a.right > b.left - gap &&
				a.top < b.bottom + gap &&
				a.bottom > b.top - gap;
			if (hit) {
				const shift = a.bottom - (b.top - gap);
				wa.style.transform = "translateY(-" + Math.ceil(shift) + "px)";
			}
		};
		const schedule = () => {
			if (!frame) frame = window.requestAnimationFrame(adjust);
		};
		const wa = document.getElementById("ac-whatsapp-widget-wrapper");
		if (wa) wa.style.transition = "transform .2s ease";
		window.addEventListener("scroll", schedule, { passive: true });
		window.addEventListener("resize", schedule);
		const poll = window.setInterval(schedule, 800);
		schedule();
		return () => {
			window.removeEventListener("scroll", schedule);
			window.removeEventListener("resize", schedule);
			window.clearInterval(poll);
			if (frame) window.cancelAnimationFrame(frame);
			const w = document.getElementById("ac-whatsapp-widget-wrapper");
			if (w) w.style.transform = "";
		};
	}, []);

	useEffect(() => {
		if (!mobileMenuOpen) return undefined;
		const onKey = (e) => {
			if (e.key === "Escape") setMobileMenuOpen(false);
		};
		window.addEventListener("keydown", onKey);
		return () => window.removeEventListener("keydown", onKey);
	}, [mobileMenuOpen]);

	const handleHeroTouchStart = (e) => {
		if (e.touches && e.touches.length === 1) {
			heroTouchStartX.current = e.touches[0].clientX;
		}
	};

	const handleHeroTouchEnd = (e) => {
		if (heroTouchStartX.current === null || heroSlides.length <= 1) return;
		const endX = e.changedTouches?.[0]?.clientX;
		if (typeof endX === "number") {
			const dx = endX - heroTouchStartX.current;
			if (Math.abs(dx) > 45) {
				setCurrentSlide((prev) => (dx < 0 ? (prev + 1) % heroSlides.length : (prev - 1 + heroSlides.length) % heroSlides.length));
			}
		}
		heroTouchStartX.current = null;
	};

	const navLinks = Array.isArray(header.nav_links) ? header.nav_links : [];

	const activeSlide = heroSlides[currentSlide] || heroSlides[0] || {
		title: "La salud de tu familia,\nen un solo lugar.",
		subtitle:
			"Compra estudios con descuento, consulta resultados y gestiona la salud de tu familia desde una sola cuenta.",
		cta_label: "Comienza Ahora",
		cta_url: "/register",
		image_path: "/images/home-redesign/sombra.jpg",
	};

	const handleSearchSubmit = (e) => {
		e.preventDefault();
		const base = promoSearch.search_action_url || "/laboratory-brand-selection";
		const q = searchQuery.trim();
		const target = q ? base + "?search=" + encodeURIComponent(q) : base;
		router.visit(target);
	};

	const handleCtaRegister = (e) => {
		e.preventDefault();
		const base = ctaBanner.register_url || "/register";
		const q = ctaEmail.trim();
		router.visit(q ? base + "?email=" + encodeURIComponent(q) : base);
	};

	const handleNewsletterSubmit = (e) => {
		e.preventDefault();
		if (!newsletterEmail.trim()) return;
		setNewsletterSent(true);
		setNewsletterEmail("");
	};

	const sectionOn = (key) => sections[key]?.is_active !== false;

	return (
		<div className="fm-home-root min-h-screen overflow-x-hidden">
			<Head title="Famedic — La salud de tu familia, en un solo lugar" />
			<Notification />

			{/* HERO (full-bleed) + HEADER flotante + BARRA PROMO azul — réplica del diseño Framer */}
			<div className="fm-hero-shell">
				<div
					className="fm-hero-canvas"
					onMouseEnter={() => setHeroPaused(true)}
					onMouseLeave={() => setHeroPaused(false)}
				>
					<section className="fm-hero" aria-roledescription="carrusel" aria-label="Banner principal" onTouchStart={handleHeroTouchStart} onTouchEnd={handleHeroTouchEnd}>
						{heroSlides.map((slide, idx) => {
							const active = idx === currentSlide;
							const bgUrl = slide.image_path || "/images/home-redesign/sombra.jpg";
							return (
								<div
									key={slide.id ?? idx}
									aria-hidden={!active}
									className="fm-hero-layer"
									style={{ opacity: active ? 1 : 0 }}
								>
									<div
										key={active ? "zoom-" + idx + "-" + currentSlide : "idle-" + idx}
										className={clsx("fm-hero-layer-img", active && "fm-hero-zoom")}
										style={{ backgroundImage: 'url("' + bgUrl + '")' }}
									/>
								</div>
							);
						})}
						<div className="fm-hero-overlay" aria-hidden="true" />

						<div className="fm-hero-content">
							<div key={currentSlide} className="fm-hero-copy fm-hero-in" aria-live="polite">
								<h1 className="fm-hero-title">
									<MultilineText text={activeSlide.title} />
								</h1>
								{activeSlide.subtitle && <p className="fm-hero-subtitle">{activeSlide.subtitle}</p>}
								{activeSlide.cta_label && (
									<SmartLink href={activeSlide.cta_url || "/register"} className="fm-hero-cta">
										{activeSlide.cta_label}
										<span className="fm-hero-cta-arrow">
											<FramerArrowIcon />
										</span>
									</SmartLink>
								)}
							</div>
							{heroSlides.length > 1 && (
								<div className="fm-hero-dots">
									{heroSlides.map((s, idx) => {
										const on = idx === currentSlide;
										return (
											<button
												key={s.id ?? idx}
												type="button"
												aria-label={"Ver banner " + (idx + 1)}
												aria-current={on ? "true" : "false"}
												onClick={() => setCurrentSlide(idx)}
												className={clsx("fm-hero-dot", on && "is-active")}
											/>
										);
									})}
								</div>
							)}
						</div>
					</section>

					{/* HEADER / NAVBAR */}
					{sectionOn("header") && (
						<nav id="inicio" className="fm-nav" data-framer-name="Navegación" aria-label="Navegación principal">
							<Link href={header.logo_url || "/"} className="fm-nav-logo">
								<img
									src={header.logo_image || "/images/home-redesign/logo-famedic.svg"}
									alt={header.brand_name || "Famedic"}
									width={146}
									height={50}
								/>
							</Link>

							<div className="fm-nav-links">
								{navLinks.map((item, idx) => (
									<SmartLink
										key={idx}
										href={item.url || "#"}
										className={clsx("fm-nav-link", idx === 0 && "is-active")}
									>
										{item.label}
									</SmartLink>
								))}
							</div>

							<div className="fm-nav-actions">
							<SmartLink
								href={user ? header.account_url || "/home" : header.login_url || "/login"}
								className="fm-nav-login"
								aria-label={user ? header.account_label || "Mi Cuenta" : header.login_label || "Inicia Sesión"}
							>
								<span className="fm-nav-login-label">{user ? header.account_label || "Mi Cuenta" : header.login_label || "Inicia Sesión"}</span>
								<span className="fm-nav-login-icon" aria-hidden="true">
									<svg viewBox="119.8 93.9 852.5 852.5" preserveAspectRatio="none" width="100%" height="100%">
										<circle fill="#221754" cx="546.05" cy="520.15" r="426.17" />
										<path
											fill="#fff"
											d="M550.57,511.59c45.03,0,81.67-36.63,81.67-81.67s-36.64-81.67-81.67-81.67-81.67,36.63-81.67,81.67,36.64,81.67,81.67,81.67ZM550.57,368.67c33.78,0,61.25,27.48,61.25,61.25s-27.48,61.25-61.25,61.25-61.25-27.48-61.25-61.25,27.48-61.25,61.25-61.25Z"
										/>
										<path
											fill="#fff"
											d="M632.29,671.48l-214.07.34c5.14-68.89,63.27-122.84,132.33-122.84,54.74,0,104.57,34.43,123.98,85.68,2.01,5.28,7.89,7.88,13.17,5.94,5.27-1.99,7.93-7.9,5.93-13.16-22.41-59.14-79.91-98.88-143.08-98.88-79.7,0-146.76,62.27-152.69,141.79-.39,5.44,1.57,10.89,5.35,14.97,3.9,4.19,9.38,6.58,15.03,6.58h214.04c5.64,0,10.21-4.57,10.21-10.21s-4.57-10.21-10.21-10.21Z"
										/>
										<circle fill="#fff" cx="673.09" cy="671.62" r="20.42" />
									</svg>
								</span>
							</SmartLink>
							<button
								type="button"
								className="fm-nav-toggle"
								aria-label={mobileMenuOpen ? "Cerrar menú" : "Abrir menú"}
								aria-expanded={mobileMenuOpen}
								aria-controls="fm-mobile-menu"
								onClick={() => setMobileMenuOpen((v) => !v)}
							>
								<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
									{mobileMenuOpen ? (
										<path d="M6 18L18 6M6 6l12 12" />
									) : (
										<path d="M4 6h16M4 12h16M4 18h16" />
									)}
								</svg>
							</button>
							</div>
						</nav>
					)}

					{sectionOn("header") && mobileMenuOpen && (
						<>
							<div
								className="fm-mobile-backdrop"
								onClick={() => setMobileMenuOpen(false)}
								aria-hidden="true"
							/>
							<div id="fm-mobile-menu" className="fm-mobile-menu" role="dialog" aria-label="Menú de navegación">
								{navLinks.map((item, idx) => (
									<SmartLink
										key={idx}
										href={item.url || "#"}
										className={clsx("fm-mobile-link", idx === 0 && "is-active")}
										onClick={() => setMobileMenuOpen(false)}
									>
										{item.label}
									</SmartLink>
								))}
								<div className="fm-mobile-menu-footer">
									<SmartLink
										href={user ? header.account_url || "/home" : header.login_url || "/login"}
										className="fm-mobile-login"
										onClick={() => setMobileMenuOpen(false)}
									>
										{user ? header.account_label || "Mi Cuenta" : header.login_label || "Inicia Sesión"}
									</SmartLink>
								</div>
							</div>
						</>
					)}

					{/* BARRA PROMOCIONAL AZUL */}
					{sectionOn("promo_search") && (promoSearch.promo_left || promoSearch.promo_right) && (
						<div className="fm-promo-bar-wrap">
							<div className="fm-promo-bar">
								{promoSearch.promo_left &&
									(promoSearch.promo_left_url ? (
										<SmartLink href={promoSearch.promo_left_url} className="fm-promo-bar-text">
											{promoSearch.promo_left}
										</SmartLink>
									) : (
										<span className="fm-promo-bar-text">{promoSearch.promo_left}</span>
									))}
								{promoSearch.promo_left && promoSearch.promo_right && (
									<span className="fm-promo-bar-divider" aria-hidden="true" />
								)}
								{promoSearch.promo_right && (
									<SmartLink
										href={promoSearch.promo_right_url || "/register"}
										className="fm-promo-bar-text fm-promo-bar-link"
									>
										{promoSearch.promo_right}
									</SmartLink>
								)}
							</div>
						</div>
					)}
				</div>

				{user?.administrator && (
					<Link href={route("admin.home-content.index")} className="fm-admin-edit">
						Editar Home
					</Link>
				)}
			</div>

			{/* DESCUENTOS REALES / CATEGORÍAS / BUSCADOR / LOS MÁS BUSCADOS */}
			{(sectionOn("promo_search") || (sectionOn("most_searched_header") && studies.length > 0)) && (
				<StudiesCatalog
					promo={promoSearch}
					header={mostSearchedHeader}
					studies={studies}
					showTop={sectionOn("promo_search")}
					showList={sectionOn("most_searched_header") && studies.length > 0}
				/>
			)}

			{/* COBERTURA DE LABORATORIOS */}
			{sectionOn("coverage") && <CoverageMap coverage={coverage} />}

			{/* PAQUETES → FOOTER (réplica Framer, lienzo 1200px) */}
			<FramerScale className="fm2-lower">
				{/* CONOCE NUESTROS PAQUETES */}
				{sectionOn("packages_header") && packages.length > 0 && (
					<PackagesSection header={packagesHeader} packages={packages} />
				)}

				{/* SALUD A TU ALCANCE */}
				{sectionOn("health_reach") && <SaludSection content={healthReach} />}

				{/* FAMEDIC ORIENTA */}
				{sectionOn("orienta") && <OrientaSection content={orienta} />}

				{/* TODA TU FAMILIA */}
				{sectionOn("family") && <FamilySection content={family} />}

				{/* ÚNETE A LA COMUNIDAD */}
				{sectionOn("community") && <CommunitySection content={community} nextEvent={homeContent?.nextCommunityEvent || null} />}

				{/* LO QUE DICE NUESTRA COMUNIDAD */}
				{sectionOn("reviews_header") && reviews.length > 0 && (
					<ReviewsSection header={reviewsHeader} reviews={reviews} />
				)}

				{/* ARTÍCULOS RECIENTES */}
				{sectionOn("articles_header") && articles.length > 0 && (
					<ArticlesSection header={articlesHeader} articles={articles} />
				)}

				{/* PRE-FOOTER CTA BANNER (REGISTRO) */}
				{sectionOn("cta_banner") && (
					<RegistroSection
						content={ctaBanner}
						email={ctaEmail}
						setEmail={setCtaEmail}
						onSubmit={handleCtaRegister}
					/>
				)}

				{/* FOOTER */}
				{sectionOn("footer") && (
					<FooterSection
						footer={footer}
						email={newsletterEmail}
						setEmail={setNewsletterEmail}
						onSubmit={handleNewsletterSubmit}
						sent={newsletterSent}
					/>
				)}
			</FramerScale>

		</div>
	);
}
