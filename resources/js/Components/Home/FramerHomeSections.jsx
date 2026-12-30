import { Link } from "@inertiajs/react";
import { useLayoutEffect, useRef } from "react";

const ICON = "/images/home-redesign/icons/";

function isExternalUrl(url) {
	if (!url) return false;
	return /^https?:\/\/|^mailto:|^tel:/i.test(url);
}

export function SmartLink({ href = "#", className = "", children, ...props }) {
	if (isExternalUrl(href) || String(href).startsWith("#")) {
		return (
			<a
				href={href}
				className={className}
				target={String(href).startsWith("http") ? "_blank" : undefined}
				rel={String(href).startsWith("http") ? "noopener noreferrer" : undefined}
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

/* Framer publica un solo breakpoint (viewport width=1200): por debajo de
   1200px el bloque se escala proporcionalmente, igual que el hero. */
export function FramerScale({ children, className = "" }) {
	const shellRef = useRef(null);
	const canvasRef = useRef(null);

	useLayoutEffect(() => {
		const shell = shellRef.current;
		const canvas = canvasRef.current;
		if (!shell || !canvas) return undefined;
		const update = () => {
			const w = shell.clientWidth;
			if (w > 0 && w < 1200) {
				const scale = w / 1200;
				canvas.style.width = "1200px";
				canvas.style.transform = "";
				// zoom (en vez de transform) también reduce el tamaño real del lienzo,
				// así el contenedor no queda con desplazamiento horizontal oculto.
				canvas.style.zoom = String(scale);
				shell.style.height = "";
			} else {
				canvas.style.width = "";
				canvas.style.transform = "";
				canvas.style.zoom = "";
				shell.style.height = "";
			}
		};
		update();
		const ro = typeof ResizeObserver !== "undefined" ? new ResizeObserver(update) : null;
		ro?.observe(canvas);
		ro?.observe(shell);
		window.addEventListener("resize", update);
		return () => {
			ro?.disconnect();
			window.removeEventListener("resize", update);
		};
	}, []);

	return (
		<div ref={shellRef} className={"fm2-scale-shell " + className}>
			<div ref={canvasRef} className="fm2-scale-canvas">
				{children}
			</div>
		</div>
	);
}

function LongArrow({ color = "blue", className = "" }) {
	return <img src={ICON + "arrow-" + color + ".svg"} alt="" aria-hidden="true" className={"fm2-arrow " + className} />;
}

const PACKAGE_THEMES = [
	{ pillBg: "rgb(221, 243, 138)", pillColor: "rgb(31, 27, 77)", badgeBg: "rgb(42, 155, 216)", badgeColor: "#fff", iconBgs: ["rgb(229, 217, 255)", "rgb(247, 185, 165)", "rgb(214, 236, 248)"] },
	{ pillBg: "rgb(42, 155, 216)", pillColor: "#fff", badgeBg: "rgb(42, 155, 216)", badgeColor: "#fff", iconBgs: ["rgb(214, 236, 248)", "rgb(229, 217, 255)", "rgb(221, 243, 138)"] },
	{ pillBg: "rgb(226, 213, 255)", pillColor: "rgb(31, 27, 77)", badgeBg: "rgb(226, 213, 255)", badgeColor: "rgb(31, 27, 77)", iconBgs: ["rgb(214, 236, 248)", "rgb(229, 217, 255)", "rgb(247, 185, 165)"] },
];
const ITEM_ICONS = ["pkg-tube", "pkg-drop", "pkg-sparkle"];

function splitPackageTitle(title) {
	const lines = String(title || "").split("\n").map((l) => l.trim()).filter(Boolean);
	if (lines.length >= 2) return { top: lines.slice(0, -1).join(" "), pill: lines[lines.length - 1] };
	return { top: "", pill: lines[0] || "" };
}

export function PackagesSection({ header = {}, packages = [] }) {
	return (
		<section id="paquetes" className="fm2-section fm2-packages">
			<div className="fm2-container fm2-packages-inner">
				<div className="fm2-head-row">
					<h2 className="fm2-h2-28">{header.heading || "Conoce nuestros paquetes"}</h2>
					{header.view_all_label && (
						<SmartLink href={header.view_all_url || "/laboratory-brand-selection"} className="fm2-link-arrow">
							<span>{header.view_all_label}</span>
							<LongArrow />
						</SmartLink>
					)}
				</div>
				<div className="fm2-packages-grid">
					{packages.map((pkg, idx) => {
						const theme = PACKAGE_THEMES[idx % PACKAGE_THEMES.length];
						const t = splitPackageTitle(pkg.title);
						const discountWords = String(pkg.discount_label || "DESCUENTO ADICIONAL").split(/\s+/);
						return (
							<article key={pkg.id ?? idx} className="fm2-pkg-card">
								<div className="fm2-pkg-media">
									<img src={pkg.image_path || "/images/home-redesign/stack-7.jpg"} alt="" decoding="sync" className="fm2-pkg-bg" />
									{pkg.secondary_image_path && (
										<img src={pkg.secondary_image_path} alt="" decoding="sync" className="fm2-pkg-overlay" />
									)}
									<div className="fm2-pkg-heading">
										{t.top && <h3 className="fm2-pkg-top">{t.top}</h3>}
										<div className="fm2-pkg-pill" style={{ background: theme.pillBg, color: theme.pillColor }}>
											{t.pill}
										</div>
										{pkg.subtitle && <p className="fm2-pkg-sub">{pkg.subtitle}</p>}
									</div>
								</div>
								<div className="fm2-pkg-items">
									{(pkg.items || []).map((item, iIdx) => (
										<div key={iIdx} className="fm2-pkg-item">
											<span className="fm2-pkg-item-icon" style={{ background: theme.iconBgs[iIdx % theme.iconBgs.length] }}>
												<img src={ICON + ITEM_ICONS[iIdx % ITEM_ICONS.length] + ".svg"} alt="" aria-hidden="true" />
											</span>
											<span className="fm2-pkg-item-name">{item.name}</span>
											{item.price && <span className="fm2-pkg-item-price">{item.price}</span>}
										</div>
									))}
								</div>
								<div className="fm2-pkg-bottom">
									<div className="fm2-pkg-price">
										<p className="fm2-pkg-price-label">PRECIO TOTAL:</p>
										<div className="fm2-pkg-price-row">
											{pkg.original_price && (
												<>
													<span className="fm2-pkg-old">{pkg.original_price}</span>
													<LongArrow color="white" className="fm2-pkg-price-arrow" />
												</>
											)}
											<span className="fm2-pkg-new">{pkg.price}</span>
										</div>
										{pkg.discount_percent && (
											<div className="fm2-pkg-badge" style={{ background: theme.badgeBg, color: theme.badgeColor }}>
												<span className="fm2-pkg-badge-pct">{pkg.discount_percent}</span>
												<span className="fm2-pkg-badge-label">
													{discountWords.map((w, wi) => (
														<span key={wi}>{w}</span>
													))}
												</span>
											</div>
										)}
									</div>
									<SmartLink href={pkg.cta_url || "/laboratory-brand-selection"} className="fm2-pkg-cta">
										<img src={ICON + "cart.svg"} alt="" aria-hidden="true" />
										<span>{pkg.cta_label || "Agregar Paquete"}</span>
									</SmartLink>
								</div>
							</article>
						);
					})}
				</div>
			</div>
		</section>
	);
}

const LEFT_ICONS = ["salud-1", "salud-5", "salud-6"];
const RIGHT_ICONS = ["salud-2", "salud-3", "salud-4"];

function SaludItem({ text, icon, side }) {
	return (
		<div className={"fm2-salud-item fm2-salud-" + side}>
			{side === "right" && (
				<span className="fm2-salud-icon">
					<img src={ICON + icon + "-glyph.svg"} alt="" aria-hidden="true" />
					<img src={ICON + "check-lime-glyph.svg"} alt="" aria-hidden="true" className="fm2-salud-check" />
				</span>
			)}
			<p className="fm2-salud-text">{text}</p>
			{side === "left" && (
				<span className="fm2-salud-icon">
					<img src={ICON + icon + "-glyph.svg"} alt="" aria-hidden="true" />
					<img src={ICON + "check-lime-glyph.svg"} alt="" aria-hidden="true" className="fm2-salud-check" />
				</span>
			)}
		</div>
	);
}

export function SaludSection({ content = {} }) {
	const features = Array.isArray(content.features) ? content.features : [];
	const half = Math.ceil(features.length / 2);
	const left = features.slice(0, half);
	const right = features.slice(half);
	const headingLines = String(content.heading || "Salud a tu\nAlcance.").split("\n");
	return (
		<section id="salud" className="fm2-section fm2-salud">
			<h2 className="fm2-salud-title">
				{headingLines.map((line, i) => (
					<span key={i} className={i === headingLines.length - 1 && headingLines.length > 1 ? "fm2-blue" : ""}>
						{i > 0 ? " " : ""}
						{line}
					</span>
				))}
			</h2>
			{content.subtitle && <p className="fm2-salud-sub">{content.subtitle}</p>}
			<div className="fm2-salud-row">
				<div className="fm2-salud-col">
					{left.map((f, i) => (
						<SaludItem key={i} text={f} icon={LEFT_ICONS[i % LEFT_ICONS.length]} side="left" />
					))}
				</div>
				<div className="fm2-salud-circle">
					<img src={content.image_path || "/images/home-redesign/celular-famedic.webp"} alt={headingLines.join(" ")} decoding="sync" />
				</div>
				<div className="fm2-salud-col">
					{right.map((f, i) => (
						<SaludItem key={i} text={f} icon={RIGHT_ICONS[i % RIGHT_ICONS.length]} side="right" />
					))}
				</div>
			</div>
		</section>
	);
}

const ORIENTA_POS = ["fm2-ori-svc-0", "fm2-ori-svc-1", "fm2-ori-svc-2"];
const ORIENTA_BADGES = ["orienta-psico", "orienta-nutri", "orienta-consultas"];

export function OrientaSection({ content = {} }) {
	const headingLines = String(content.heading || "Famedic\nOrienta").split("\n");
	const services = Array.isArray(content.services) ? content.services : [];
	return (
		<section id="orienta" className="fm2-section fm2-orienta">
			<div className="fm2-ori-card">
				<div className="fm2-ori-copy">
					{content.eyebrow && <span className="fm2-ori-eyebrow">{content.eyebrow}</span>}
					<h2 className="fm2-ori-title">
						{headingLines.map((line, i) => (
							<span key={i} className={i > 0 ? "fm2-blue" : ""}>
								{line}
							</span>
						))}
					</h2>
					{content.description && <p className="fm2-ori-desc">{content.description}</p>}
					{content.cta_label && (
						<SmartLink href={content.cta_url || "/medical-attention"} className="fm2-ori-cta">
							<span>{content.cta_label}</span>
							<LongArrow color="navy" />
						</SmartLink>
					)}
				</div>
				<div className="fm2-ori-visual">
					<div className="fm2-ori-main">
						{content.main_image_path && <img src={content.main_image_path} alt="Famedic Orienta" decoding="sync" />}
					</div>
					{services.map((srv, i) => (
						<div key={i} className={"fm2-ori-svc " + (ORIENTA_POS[i] || "")}>
							{srv.label && <span className="fm2-ori-svc-label">{srv.label}</span>}
							<span className="fm2-ori-svc-photo">
								<img src={srv.image_path} alt={srv.label || ""} decoding="sync" />
							</span>
							<img src={ICON + ORIENTA_BADGES[i % 3] + "-glyph.svg"} alt="" aria-hidden="true" className="fm2-ori-svc-badge" />
						</div>
					))}
					{(content.price || content.price_note) && (
						<div className="fm2-ori-price">
							<img src={ICON + "orienta-heart-glyph.svg"} alt="" aria-hidden="true" className="fm2-ori-heart" />
							<div className="fm2-ori-price-copy">
								<p className="fm2-ori-price-line">
									<span className="fm2-ori-price-main">{content.price}</span>
									{content.price_period && <span className="fm2-ori-price-period">{content.price_period}</span>}
								</p>
								{content.price_note && <p className="fm2-ori-price-note">{content.price_note}</p>}
							</div>
						</div>
					)}
				</div>
			</div>
		</section>
	);
}

const FAMILY_POS = ["fm2-fam-0", "fm2-fam-1", "fm2-fam-2", "fm2-fam-3"];

export function FamilySection({ content = {} }) {
	const cards = Array.isArray(content.cards) ? content.cards : [];
	const benefits = Array.isArray(content.benefits) ? content.benefits : [];
	return (
		<section id="familia" className="fm2-section fm2-family">
			<div className="fm2-fam-row">
				<div className="fm2-fam-collage">
					{cards.map((card, i) => (
						<div key={i} className={"fm2-fam-node " + (FAMILY_POS[i] || "fm2-fam-extra")}>
							<img src={card.image_path} alt={card.label || ""} decoding="sync" className="fm2-fam-photo" />
							{card.label && <span className="fm2-fam-label">{card.label}</span>}
						</div>
					))}
				</div>
				<div className="fm2-fam-copy">
					<h2 className="fm2-fam-title">{content.heading || "Toda tu familia, desde una sola cuenta."}</h2>
					{benefits.map((b, i) => (
						<div key={i} className="fm2-fam-benefit">
							<img src={ICON + "family-check.svg"} alt="" aria-hidden="true" />
							<p>{b}</p>
						</div>
					))}
				</div>
			</div>
		</section>
	);
}

export function CommunitySection({ content = {}, nextEvent = null }) {
	const sideHref = nextEvent?.url || content.events_url || "/comunidad/eventos";
	const sideImg = nextEvent?.image || content.secondary_image_path;
	const sideAlt = nextEvent?.title || content.events_badge || "Eventos Famedic";

	return (
		<section id="comunidad" className="fm2-section fm2-community">
			<h2 className="fm2-com-title">{content.heading || "Únete a la Comunidad"}</h2>
			<div className="fm2-com-row">
				<div className="fm2-com-card">
					<div className="fm2-com-text">
						{content.description && <p>{content.description}</p>}
						{content.cta_label && (
							<SmartLink href={content.cta_url || "/comunidad"} className="fm2-com-cta">
								<span>{content.cta_label}</span>
								<LongArrow color="white" className="fm2-com-cta-arrow" />
							</SmartLink>
						)}
					</div>
					<div className="fm2-com-image">
						{content.primary_image_path && <img src={content.primary_image_path} alt="Comunidad Famedic" decoding="sync" />}
					</div>
				</div>
				<div className="fm2-com-side">
					<div className="fm2-com-side-head">
						{content.events_badge && <p>{content.events_badge}</p>}
						<SmartLink href={sideHref} className="fm2-com-side-arrow" aria-label={nextEvent?.title || content.events_badge || "Próximos eventos"}>
							<img src={ICON + "diag-navy-glyph.svg"} alt="" aria-hidden="true" />
						</SmartLink>
					</div>
					{sideImg && (
						<SmartLink href={sideHref} className="fm2-com-side-image" style={{ display: "block", position: "relative" }}>
							<img src={sideImg} alt={sideAlt} decoding="sync" />
							{nextEvent && (
								<div
									style={{
										position: "absolute",
										inset: "auto 0 0 0",
										padding: "28px 14px 12px",
										background: "linear-gradient(to top, rgba(31,27,77,0.92), rgba(31,27,77,0))",
										color: "#fff",
									}}
								>
									{nextEvent.short_date && (
										<span
											style={{
												display: "inline-block",
												fontSize: "10px",
												fontWeight: 700,
												background: "#C4EC12",
												color: "#1F1B4D",
												borderRadius: "999px",
												padding: "2px 8px",
												marginBottom: "4px",
											}}
										>
											{nextEvent.short_date}
										</span>
									)}
									<div
										style={{
											fontSize: "13px",
											fontWeight: 600,
											lineHeight: 1.25,
											display: "-webkit-box",
											WebkitLineClamp: 2,
											WebkitBoxOrient: "vertical",
											overflow: "hidden",
										}}
									>
										{nextEvent.title}
									</div>
								</div>
							)}
						</SmartLink>
					)}
				</div>
			</div>
		</section>
	);
}

const REVIEW_COLORS = ["rgb(79, 127, 232)", "rgb(91, 169, 104)", "rgb(92, 107, 192)", "rgb(219, 68, 55)", "rgb(244, 180, 0)"];

function Star() {
	return (
		<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
			<path fill="#FBBC04" d="M12 17.27 18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z" />
		</svg>
	);
}

export function ReviewsSection({ header = {}, reviews = [] }) {
	return (
		<section id="resenas" className="fm2-section fm2-reviews">
			<div className="fm2-container fm2-rev-inner">
				<div className="fm2-rev-head">
					<div className="fm2-rev-head-left">
						<h2 className="fm2-rev-title">{header.heading || "Lo que dice nuestra comunidad"}</h2>
						{header.rating_badge && (
							<span className="fm2-rev-rating">
								<Star />
								<span>{header.rating_badge}</span>
							</span>
						)}
					</div>
					{header.view_reviews_label && (
						<SmartLink href={header.view_reviews_url || "#"} className="fm2-rev-link">
							{header.view_reviews_label}
						</SmartLink>
					)}
				</div>
				<div className="fm2-rev-grid">
					{reviews.map((rev, idx) => (
						<article key={rev.id ?? idx} className="fm2-rev-card">
							<div className="fm2-rev-author">
								<span className="fm2-rev-avatar" style={{ background: REVIEW_COLORS[idx % REVIEW_COLORS.length] }}>
									{rev.author_initial || (rev.author_name || "U").slice(0, 1).toUpperCase()}
								</span>
								<span className="fm2-rev-name">{rev.author_name}</span>
							</div>
							<span className="fm2-rev-stars">
								{Array.from({ length: rev.rating || 5 }).map((_, s) => (
									<Star key={s} />
								))}
							</span>
							<p className="fm2-rev-quote">{rev.quote}</p>
							<span className="fm2-rev-source">{rev.source_label || "Reseña de Google"}</span>
						</article>
					))}
				</div>
			</div>
		</section>
	);
}

export function ArticlesSection({ header = {}, articles = [] }) {
	return (
		<section id="articulos" className="fm2-section fm2-articles">
			<div className="fm2-container fm2-art-inner">
				<div className="fm2-head-row">
					<h2 className="fm2-h2-28">{header.heading || "Artículos recientes"}</h2>
					{header.view_more_label && (
						<SmartLink href={header.view_more_url || "/educacion-en-salud/articulos"} className="fm2-link-arrow">
							<span>{header.view_more_label}</span>
							<LongArrow />
						</SmartLink>
					)}
				</div>
				<div className={articles.length === 1 ? "fm2-art-grid fm2-art-grid-single" : "fm2-art-grid"}>
					{articles.map((art, idx) => (
						<SmartLink key={art.id ?? idx} href={art.url || "/educacion-en-salud/articulos"} className="fm2-art-card">
							<span className="fm2-art-media">
								<img src={art.image_path || "/images/home-redesign/stack-3.webp"} alt={art.image_alt || art.title} decoding="sync" className="fm2-art-img" />
								{art.badge && <span className="fm2-art-badge">{art.badge}</span>}
								<span className="fm2-art-arrow">
									<img src={ICON + "diag-blue.svg"} alt="" aria-hidden="true" />
								</span>
							</span>
							<span className="fm2-art-body">
								<span className="fm2-art-title">{art.title}</span>
							</span>
						</SmartLink>
					))}
				</div>
			</div>
		</section>
	);
}

export function RegistroSection({ content = {}, email, setEmail, onSubmit }) {
	return (
		<section id="registro" className="fm2-section fm2-registro">
			<h2 className="fm2-reg-title">{content.heading || "Accede hoy a descuentos en salud"}</h2>
			<form onSubmit={onSubmit} className="fm2-reg-form">
				<input
					type="email"
					value={email}
					onChange={(e) => setEmail(e.target.value)}
					placeholder={content.email_placeholder || "tucorreo@gmail.com"}
					aria-label={content.email_placeholder || "Correo electrónico"}
				/>
				<button type="submit">{content.button_label || "Regístrate"}</button>
			</form>
			<p className="fm2-reg-login">
				<span>{content.login_prompt || "¿Ya tienes una cuenta?"}</span>{" "}
				<SmartLink href={content.login_url || "/login"}>{content.login_label || "Inicia Sesión."}</SmartLink>
			</p>
		</section>
	);
}

export function FooterSection({ footer = {}, email, setEmail, onSubmit, sent }) {
	return (
		<footer id="pie" className="fm2-footer">
			<div className="fm2-footer-row">
				<div className="fm2-footer-brand">
					<SmartLink href="/" className="fm2-footer-logo" aria-label="Famedic">
						<img src={footer.logo_path || ICON + "logo-footer.svg"} alt="Famedic" decoding="sync" />
					</SmartLink>
					<p className="fm2-footer-news-title">{footer.newsletter_heading || "Únete a Famedic"}</p>
					{footer.newsletter_description && <p className="fm2-footer-news-desc">{footer.newsletter_description}</p>}
					<form onSubmit={onSubmit} className="fm2-footer-form">
						<input
							type="email"
							required
							value={email}
							onChange={(e) => setEmail(e.target.value)}
							placeholder={footer.newsletter_placeholder || "tucorreo@gmail.com"}
							aria-label={footer.newsletter_placeholder || "Correo electrónico"}
						/>
						<button type="submit">{footer.newsletter_button || "Suscribirme"}</button>
					</form>
					{sent && <p className="fm2-footer-sent">¡Gracias por suscribirte a la comunidad Famedic!</p>}
				</div>
				<div className="fm2-footer-menu">
					<p className="fm2-footer-heading">{footer.menu_heading || "Menú"}</p>
					{(footer.menu_links || []).map((link, idx) => (
						<SmartLink key={idx} href={link.url} className="fm2-footer-link">
							{link.label}
						</SmartLink>
					))}
				</div>
				<div className="fm2-footer-social">
					<p className="fm2-footer-heading">{footer.social_heading || "Redes Sociales"}</p>
					{(footer.social_links || []).map((link, idx) => (
						<SmartLink key={idx} href={link.url} className="fm2-footer-link">
							{link.label}
						</SmartLink>
					))}
					<SmartLink href={footer.contact_url || "mailto:contacto@famedic.com.mx"} className="fm2-footer-contact">
						<img src={ICON + "headset.svg"} alt="" aria-hidden="true" />
						<span>{footer.contact_label || "Contáctanos"}</span>
					</SmartLink>
				</div>
			</div>
		</footer>
	);
}
