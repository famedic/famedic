import { useEffect, useLayoutEffect, useMemo, useRef, useState } from "react";

/*
 * Sección "Descuentos reales en tus estudios de laboratorio." + categorías +
 * buscador + "Los más buscados". Réplica del componente Framer
 * "Catálogo de estudios" (fuchsia-guidance-216056.framer.app).
 */

const CART_SVG = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="135 185 800 690" width="24" height="21" aria-hidden="true"><path fill="#1e174e" d="M923.48,290.89c-4.05-5.12-10.21-8.11-16.72-8.11h-326.22c-11.77,0-21.290,9.52-21.29,21.29s9.52,21.29,21.29,21.29h299.27l-53.84,226.16-378.42,8.98-78.5-235.14h41.98c11.77,0,21.29-9.52,21.29-21.29s-9.52-21.29-21.29-21.29h-55.42l-18.52-66.29c-6.67-25.41-29.86-43.13-56.37-43.13h-95.38c-11.77,0-21.29,9.52-21.29,21.29s9.52,21.29,21.29,21.29h95.38c7.17,0,13.43,4.66,15.22,11.48l19.61,72.57,3.22,9.63c.11.4-.03.82.11,1.220l89.27,266.17c-15.51,18.34-23.08,36.72-23.08,55.85,0,51.94,45,86.88,112,86.88h340.28c11.77,0,21.29-9.52,21.29-21.29s-9.52-21.29-21.29-21.29h-340.28c-11.58,0-69.41-2.12-69.41-44.29,0-9.02,4.89-18.82,14.32-29.62l401.4-9.56c9.67-.25,17.97-6.95,20.21-16.34l63.88-268.33c1.52-6.36.04-13.02-3.99-18.13Z"/><path fill="#1e174e" d="M474.95,738.88c-34.52,10.27-54.29,46.7-44.08,81.22,8.42,28.41,34.52,46.830,62.72,46.83,6.13,0,12.35-.87,18.51-2.7,34.54-10.19,54.34-46.66,44.1-81.22-10.21-34.56-46.64-54.4-81.24-44.13ZM503.02,833.62c-17.53,5.16-36.31-4.91-41.55-22.58-5.22-17.630,4.91-36.31,22.56-41.55,3.14-.91,6.32-1.37,9.46-1.37,14.41,0,27.76,9.44,32.09,23.96,5.22,17.68-4.89,36.31-22.56,41.55Z"/><path fill="#1e174e" d="M783.14,736.22c-36.04,0-65.36,29.32-65.36,65.34s29.32,65.38,65.36,65.38,65.36-29.32,65.36-65.38-29.32-65.34-65.36-65.34ZM783.14,834.99c-18.42,0-33.42-15.01-33.42-33.44s14.99-33.4,33.42-33.4,33.42,14.97,33.42,33.4-14.99,33.44-33.42,33.44Z"/><path fill="#1e174e" d="M560.85,460.36h55.71v55.69c0,7.65,6.2,13.85,13.85,13.85s13.85-6.2,13.85-13.85v-55.69h55.69c7.65,0,13.85-6.2,13.85-13.85s-6.2-13.85-13.85-13.85h-55.69v-55.69c0-7.65-6.2-13.85-13.85-13.85s-13.85,6.2-13.85,13.85v55.69h-55.710c-7.65,0-13.85,6.2-13.85,13.85s6.2,13.85,13.85,13.85Z"/><circle fill="#1e174e" cx="493.53" cy="304.09" r="42.59"/></svg>`;

const LONG_ARROW_SVG = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="330 350 432 340" width="28" height="22" aria-hidden="true"><path fill="currentColor" d="M755.15,524.25c1.09-2.63,1.09-5.59,0-8.22-.55-1.32-1.34-2.52-2.34-3.51l-151.33-151.33c-4.21-4.21-11.02-4.21-15.22,0-4.21,4.21-4.21,11.02,0,15.22l132.97,132.97h-300.71c-5.95,0-10.77,4.81-10.77,10.770,0,5.95,4.81,10.77,10.77,10.77h300.71l-132.97,132.97c-4.21,4.21-4.21,11.02,0,15.22,2.1,2.1,4.86,3.15,7.61,3.15s5.51-1.05,7.61-3.15l151.33-151.33c1-1,1.79-2.19,2.34-3.51Z"/><path fill="currentColor" d="M357.67,545.17c-13.8,0-25.02-11.23-25.02-25.02s11.23-25.04,25.02-25.04,25.02,11.23,25.02,25.04c0,13.79-11.23,25.02-25.02,25.02Z"/></svg>`;

function norm(value) {
	return String(value ?? "")
		.normalize("NFD")
		.replace(/[\u0300-\u036f]/g, "")
		.trim()
		.toLowerCase();
}

function isOn(value) {
	return !(value === false || value === 0 || value === "0");
}

function HighlightedHeading({ text, highlight }) {
	const value = String(text || "").replace(/\s*\n\s*/g, " ").replace(/tus estudios/g, "tus\u00a0estudios");
	const hi = String(highlight || "").trim();
	const idx = hi ? norm(value).indexOf(norm(hi)) : -1;
	if (idx < 0) return value;
	return (
		<>
			{value.slice(0, idx)}
			<span className="fm-st-highlight">{value.slice(idx, idx + hi.length)}</span>
			{value.slice(idx + hi.length)}
		</>
	);
}

export default function StudiesCatalog({ promo = {}, header = {}, studies = [], showTop = true, showList = true }) {
	const categories = useMemo(() => {
		const list = Array.isArray(promo.categories) ? promo.categories : [];
		return list
			.map((c, i) => ({ ...c, _i: i }))
			.filter((c) => c && String(c.label || "").trim() !== "" && isOn(c.is_active))
			.sort((a, b) => (Number(a.sort_order ?? a._i) - Number(b.sort_order ?? b._i)) || a._i - b._i);
	}, [promo.categories]);

	const defaultCategory = useMemo(() => {
		const marked = categories.find((c) => c.is_default === true || c.is_default === 1 || c.is_default === "1");
		return (marked || categories[0])?.label || "";
	}, [categories]);

	const [active, setActive] = useState(defaultCategory);
	const [query, setQuery] = useState("");
	const trackRef = useRef(null);
	const shellRef = useRef(null);
	const canvasRef = useRef(null);

	useEffect(() => {
		if (!categories.some((c) => c.label === active)) setActive(defaultCategory);
	}, [defaultCategory, categories, active]);

	const q = query.trim().toLowerCase();
	const visible = useMemo(() => {
		const list = (studies || []).filter((s) => isOn(s.is_active));
		if (q) {
			return list.filter((s) => `${s.title || ""} ${s.description || ""}`.toLowerCase().includes(q));
		}
		if (!active) return list;
		const inCategory = list.filter((s) => norm(s.category || categories[0]?.label) === norm(active));
		return inCategory;
	}, [studies, q, active, categories]);

	// Al cambiar de categoría o búsqueda, volver al inicio del carrusel.
	useEffect(() => {
		if (trackRef.current) trackRef.current.scrollLeft = 0;
	}, [active, q]);

	// Framer publica un solo breakpoint (viewport width=1200): por debajo de
	// 1200px se escala proporcionalmente, igual que el hero.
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
	}, [showTop, showList]);

	const scrollByPage = (dir) => {
		const el = trackRef.current;
		if (!el) return;
		el.scrollBy({ left: dir * el.clientWidth * 0.8, behavior: "smooth" });
	};

	const handleSubmit = (e) => {
		e.preventDefault();
		const base = String(promo.search_action_url || "").trim();
		const term = query.trim();
		if (base && term) {
			window.location.href = base + encodeURIComponent(term);
		}
	};

	const catalogUrl = header.catalog_cta_url || "/laboratory-brand-selection";
	const viewAllUrl = header.view_all_url || catalogUrl;

	const arrow = (dir) => (
		<button
			type="button"
			className="fm-st-arrow"
			aria-label={dir < 0 ? "Anterior" : "Siguiente"}
			onClick={() => scrollByPage(dir)}
		>
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
				<path d={dir < 0 ? "M15 18l-6-6 6-6" : "M9 18l6-6-6-6"} />
			</svg>
		</button>
	);

	return (
		<div ref={shellRef} id="estudios" className="fm-st-shell">
			<div ref={canvasRef} className="fm-st-canvas">
				<section className="fm-st-section">
					{showTop && (
						<div className="fm-st-title-wrap">
							<h2 className="fm-st-title">
								<HighlightedHeading
									text={promo.heading || "Descuentos reales en tus\u00a0estudios de laboratorio."}
									highlight={promo.heading_highlight ?? "Descuentos reales"}
								/>
							</h2>
						</div>
					)}

					<div className="fm-st-catalog">
						{showTop && categories.length > 0 && (
							<div className="fm-st-tabs" role="tablist" aria-label="Categorías de estudios">
								{categories.map((cat) => (
									<button
										key={cat.label}
										type="button"
										role="tab"
										className="fm-st-tab"
										aria-selected={active === cat.label}
										onClick={() => {
											setQuery("");
											setActive(cat.label);
										}}
									>
										{cat.label}
									</button>
								))}
							</div>
						)}

						{showTop && (
							<form className="fm-st-search" role="search" onSubmit={handleSubmit}>
								<label htmlFor="fm-st-buscar" className="fm-st-sr">Encuentra tu estudio</label>
								<input
									id="fm-st-buscar"
									type="text"
									value={query}
									onChange={(e) => setQuery(e.target.value)}
									placeholder={promo.search_placeholder || "Encuentra tu estudio…"}
								/>
								<button type="submit" className="fm-st-btn fm-st-blue">
									{promo.search_button || "Buscar"}
								</button>
							</form>
						)}

						{showList && (
							<>
								{header.heading && (
									<div className="fm-st-head">
										<h3>{header.heading}</h3>
										{header.view_all_label && (
											<a href={viewAllUrl} className="fm-st-link">
												{header.view_all_label}{" "}
												<span dangerouslySetInnerHTML={{ __html: LONG_ARROW_SVG }} />
											</a>
										)}
									</div>
								)}

								<div className="fm-st-carousel">
									{arrow(-1)}
									<div ref={trackRef} className="fm-st-track">
										{visible.length === 0 && (
											<p className="fm-st-empty">
												No encontramos ese estudio aquí.{" "}
												<a href={catalogUrl}>Ver catálogo completo</a>
											</p>
										)}
										{visible.map((study, idx) => {
											const buyUrl = study.cta_url || catalogUrl;
											const cartUrl = study.cart_url || buyUrl;
											const badge = String(study.badge || "").trim();
											const plainBadge = badge !== "" && !/^ahorra/i.test(badge);
											return (
												<article key={study.id ?? `${study.title}-${idx}`} className="fm-st-card">
													{badge && (
														<span className={plainBadge ? "fm-st-badge fm-st-badge-plain" : "fm-st-badge"}>{badge}</span>
													)}
													<h3 className="fm-st-card-title">{study.title}</h3>
													<p className="fm-st-card-sub">{study.description}</p>
													<div className="fm-st-prices">
														{study.original_price && <div className="fm-st-old">{study.original_price}</div>}
														<div className="fm-st-price">{study.price}</div>
													</div>
													<div className="fm-st-actions">
														<a
															href={cartUrl}
															className="fm-st-btn fm-st-lime fm-st-cart"
															aria-label={`Agregar ${study.title} al carrito`}
															title="Agregar al carrito"
															dangerouslySetInnerHTML={{ __html: CART_SVG }}
														/>
														<a href={buyUrl} className="fm-st-btn fm-st-navy fm-st-buy">
															{study.cta_label || "Comprar ahora"}
														</a>
													</div>
												</article>
											);
										})}
									</div>
									{arrow(1)}
								</div>

								{header.catalog_cta_label && (
									<a href={catalogUrl} className="fm-st-btn fm-st-blue fm-st-catalog-btn">
										{header.catalog_cta_label}
									</a>
								)}
							</>
						)}
					</div>
				</section>
			</div>
		</div>
	);
}
