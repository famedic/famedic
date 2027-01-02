import { useEffect, useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import clsx from "clsx";
import PublicSiteShell from "@/Components/Home/PublicSiteShell";
import CityFirstVisitBanner from "@/Components/Home/CityFirstVisitBanner";
import { useCity } from "@/Contexts/CityContext";
import { PinIcon } from "@/Components/Home/CityHeaderPill";
import LabBrandLogo from "@/Components/Home/LabBrandLogo";


function formatListEs(items) {
	const arr = (items || []).filter(Boolean);
	if (arr.length <= 1) return arr[0] || "";
	if (arr.length === 2) return arr[0] + " y " + arr[1];
	return arr.slice(0, -1).join(", ") + " y " + arr[arr.length - 1];
}

const UPPER_ACRONYMS = new Set(["EGO", "PSA", "TSH", "T3", "T4", "VDRL", "VIH", "HDL", "LDL", "VLDL", "PCR", "RH", "CDMX", "MXN", "LIACSA", "DNA", "ADN"]);
const LOWER_WORDS = new Set(["de", "del", "la", "las", "el", "los", "y", "e", "o", "en", "con", "para", "por", "a", "al", "sin", "mas", "más"]);
const ACCENT_FIXES = {
	diabetico: "diabético",
	quimica: "química",
	sanguinea: "sanguínea",
	biometria: "biometría",
	hematica: "hemática",
	lipidos: "lípidos",
	basico: "básico",
	basica: "básica",
	estandar: "estándar",
	prostatico: "prostático",
	especifico: "específico",
	hepatico: "hepático",
	acido: "ácido",
	urico: "úrico",
	medico: "médico",
	clinico: "clínico",
	tiroideo: "tiroideo",
	glicosilada: "glicosilada",
	cardiaco: "cardíaco",
	fosforo: "fósforo",
	calcio: "calcio",
};

function formatDisplayTitle(text) {
	const raw = String(text || "").trim();
	if (!raw) return "";
	const letters = raw.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ]/g, "");
	if (!letters) return raw;
	const upperCount = (letters.match(/[A-ZÁÉÍÓÚÜÑ]/g) || []).length;
	// Only normalize strings that are predominantly ALL CAPS
	if (upperCount / letters.length < 0.72) return raw;

	return raw
		.toLowerCase()
		.split(" ")
		.map((part, idx) => {
			if (!part.trim()) return part;
			const clean = part.replace(/^[(]+|[),.:]+$/g, "");
			const upperClean = clean.toUpperCase();
			if (UPPER_ACRONYMS.has(upperClean)) {
				return part.replace(clean, upperClean);
			}
			if (upperClean === "HBA1C") {
				return part.replace(clean, "HbA1c");
			}
			const fixed = ACCENT_FIXES[clean] || clean;
			if (idx > 0 && LOWER_WORDS.has(fixed)) {
				return part.replace(clean, fixed);
			}
			const cap = fixed.charAt(0).toUpperCase() + fixed.slice(1);
			return part.replace(clean, cap);
		})
		.join(" ");
}

function formatMoney(n) {
	return "$" + Number(n || 0).toLocaleString("es-MX");
}

function readCsrfToken() {
	const meta = document.querySelector('meta[name="csrf-token"]');
	if (meta?.content) return meta.content;
	const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
	return match ? decodeURIComponent(match[1]) : "";
}

function inferStudyTag(studyName) {
	const s = String(studyName || "").toLowerCase();
	if (s.includes("orina") || s.includes("urocultivo") || s.includes("microalbumin")) return "Orina";
	if (s.includes("copro")) return "Copro";
	return "Sangre";
}

function PackagesWorkspace({
	activeCity,
	uncoveredCity,
	nearestCities = [],
	packages = [],
	packageGroups = [],
	subcategories = [],
	initialView = "catalogo",
	initialSubcategory = "todos",
	initialSearch = "",
}) {
	const { selectedCity, selectedCityObj, cities, selectCity, clearCity, getNearestBranch } = useCity();
	const resolveBranch = (p) => (activeCity && p ? getNearestBranch(activeCity, p.brand) || p.sampleBranch : p?.sampleBranch || "");

	const [view, setView] = useState(initialView);
	const [selectedBrands, setSelectedBrands] = useState([]);
	const [subcategory, setSubcategory] = useState(initialSubcategory || "todos");
	const [maxPrice, setMaxPrice] = useState(2000);
	const [fastingFilter, setFastingFilter] = useState("all"); // all | none | fasting
	const [deliveryFilter, setDeliveryFilter] = useState("all"); // all | same_day | 24h | 48h
	const [homeSamplingOnly, setHomeSamplingOnly] = useState(false);
	const [sortBy, setSortBy] = useState("discount");
	const [searchQuery, setSearchQuery] = useState(initialSearch || "");
	const [mobileFiltersOpen, setMobileFiltersOpen] = useState(false);

	// Comparison state (max 3 package IDs)
	const [compareIds, setCompareIds] = useState([]);
	const [highlightDiffs, setHighlightDiffs] = useState(true);
	const [selectedGroupKey, setSelectedGroupKey] = useState(packageGroups[0]?.key || "");

	// Detail drawer state
	const [drawerPkg, setDrawerPkg] = useState(null);

	// Waitlist state
	const [waitlistEmail, setWaitlistEmail] = useState("");
	const [waitlistStatus, setWaitlistStatus] = useState("idle");
	const [waitlistMsg, setWaitlistMsg] = useState("");

	// Keep city synced if user changes city via header pill while on /paquetes
	const handleCitySwitch = (slugOrNull) => {
		if (slugOrNull) {
			selectCity(slugOrNull);
			router.get("/paquetes", { ciudad: slugOrNull }, { preserveScroll: true });
		} else {
			clearCity();
			router.get("/paquetes", { ciudad: "todas" }, { preserveScroll: true });
		}
	};

	const availableBrands = useMemo(() => {
		const map = new Map();
		for (const p of packages) {
			const cur = map.get(p.brand) || { value: p.brand, label: p.brandFullName || p.brandLabel, shortLabel: p.brandLabel, color: p.brandColor, logoUrl: p.brandLogoUrl, count: 0 };
			cur.count += 1;
			map.set(p.brand, cur);
		}
		return Array.from(map.values());
	}, [packages]);

	const priceBounds = useMemo(() => {
		if (!packages.length) return { min: 200, max: 2000 };
		const prices = packages.map((p) => p.famedicPrice);
		return {
			min: Math.min(...prices),
			max: Math.max(...prices, 1800),
		};
	}, [packages]);

	useEffect(() => {
		setMaxPrice(priceBounds.max);
	}, [priceBounds.max]);

	useEffect(() => {
		if (packageGroups.length && !packageGroups.some((g) => g.key === selectedGroupKey)) {
			setSelectedGroupKey(packageGroups[0].key);
		}
	}, [packageGroups, selectedGroupKey]);

	const toggleBrand = (brandVal) => {
		setSelectedBrands((prev) =>
			prev.includes(brandVal) ? prev.filter((b) => b !== brandVal) : [...prev, brandVal]
		);
	};

	const toggleCompare = (pkgId) => {
		setCompareIds((prev) => {
			if (prev.includes(pkgId)) return prev.filter((id) => id !== pkgId);
			if (prev.length >= 3) return prev;
			return [...prev, pkgId];
		});
	};

	const resetFilters = () => {
		setSelectedBrands([]);
		setSubcategory("todos");
		setMaxPrice(priceBounds.max);
		setFastingFilter("all");
		setDeliveryFilter("all");
		setHomeSamplingOnly(false);
		setSearchQuery("");
	};

	const activeFilterCount =
		selectedBrands.length +
		(subcategory !== "todos" ? 1 : 0) +
		(maxPrice < priceBounds.max ? 1 : 0) +
		(fastingFilter !== "all" ? 1 : 0) +
		(deliveryFilter !== "all" ? 1 : 0) +
		(homeSamplingOnly ? 1 : 0);

	const filteredPackages = useMemo(() => {
		const q = searchQuery.trim().toLowerCase();
		const list = packages.filter((p) => {
			if (selectedBrands.length > 0 && !selectedBrands.includes(p.brand)) return false;
			if (subcategory !== "todos" && p.subcategory !== subcategory) return false;
			if (p.famedicPrice > maxPrice) return false;
			if (fastingFilter === "none" && (p.fastingHours || 0) > 0) return false;
			if (fastingFilter === "fasting" && !(p.fastingHours > 0)) return false;
			if (deliveryFilter === "same_day" && p.resultsDeliveryHours > 12) return false;
			if (deliveryFilter === "24h" && (p.resultsDeliveryHours <= 12 || p.resultsDeliveryHours > 24)) return false;
			if (deliveryFilter === "48h" && p.resultsDeliveryHours <= 24) return false;
			if (homeSamplingOnly && !p.homeSamplingAvailable) return false;
			if (q) {
				const hay = [p.name, p.brandLabel, p.brandFullName, p.description, ...(p.studies || [])].join(" ").toLowerCase();
				if (!hay.includes(q)) return false;
			}
			return true;
		});

		return [...list].sort((a, b) => {
			if (sortBy === "price_asc") return a.famedicPrice - b.famedicPrice;
			if (sortBy === "price_desc") return b.famedicPrice - a.famedicPrice;
			if (sortBy === "fastest") return a.resultsDeliveryHours - b.resultsDeliveryHours;
			return b.discountPercent - a.discountPercent || a.famedicPrice - b.famedicPrice;
		});
	}, [packages, selectedBrands, subcategory, maxPrice, fastingFilter, deliveryFilter, homeSamplingOnly, searchQuery, sortBy]);

	const comparedPackages = useMemo(() => {
		const picked = compareIds
			.map((id) => packages.find((p) => p.id === id))
			.filter(Boolean);
		if (picked.length > 0) return picked;
		const activeGroup = packageGroups.find((g) => g.key === selectedGroupKey) || packageGroups[0];
		return activeGroup ? activeGroup.items.slice(0, 3) : packages.slice(0, 3);
	}, [compareIds, packages, packageGroups, selectedGroupKey]);

	const activeGroup = useMemo(
		() => packageGroups.find((g) => g.key === selectedGroupKey) || packageGroups[0] || null,
		[packageGroups, selectedGroupKey]
	);

	const comparisonStudiesUnion = useMemo(() => {
		const set = new Set();
		for (const p of comparedPackages) {
			for (const s of p.studies || []) set.add(s);
		}
		return Array.from(set);
	}, [comparedPackages]);

	const handleWaitlistSubmit = async (e) => {
		e.preventDefault();
		if (!waitlistEmail.trim() || !uncoveredCity) return;
		setWaitlistStatus("loading");
		setWaitlistMsg("");
		try {
			const token = readCsrfToken();
			const res = await fetch("/ubicacion/lista-espera", {
				method: "POST",
				headers: {
					"Content-Type": "application/json",
					Accept: "application/json",
					...(token ? { "X-CSRF-TOKEN": token, "X-XSRF-TOKEN": token } : {}),
				},
				credentials: "same-origin",
				body: JSON.stringify({
					email: waitlistEmail.trim(),
					city_name: uncoveredCity,
				}),
			});
			const data = await res.json();
			if (res.ok) {
				setWaitlistStatus("done");
				setWaitlistMsg(data.message || "Listo, te avisaremos en cuanto lleguemos.");
				setWaitlistEmail("");
			} else {
				setWaitlistStatus("error");
				setWaitlistMsg(data.message || "Revisa tu correo e intenta de nuevo.");
			}
		} catch {
			setWaitlistStatus("error");
			setWaitlistMsg("No pudimos guardar tu correo. Intenta nuevamente.");
		}
	};

	const cityTitle = uncoveredCity
		? "en " + uncoveredCity
		: activeCity
			? "en " + activeCity.name
			: "en todo México";

	const citySub = uncoveredCity
		? "Estamos ampliando nuestra red de laboratorios aliados."
		: activeCity
			? (activeCity.brandLabels || []).length > 1 ? "Compara hasta 3 paquetes entre " + formatListEs(activeCity.brandLabels) + " en tu ciudad." : "Compara hasta 3 paquetes de " + formatListEs(activeCity.brandLabels) + " en tu ciudad."
			: "Precios desde en laboratorios aliados. Selecciona tu ciudad para ver sucursales y disponibilidad exacta.";

	const cheapestComparedPrice = comparedPackages.length
		? Math.min(...comparedPackages.map((p) => p.famedicPrice))
		: 0;

	return (
		<>
			{/* Top Hero Header */}
			<section className="fm-pkg-hero">
				<div className="fm-pkg-hero-inner">
					<div>
						<h1 className="fm-pkg-hero-title">
							<span>Paquetes y Check-ups</span> {cityTitle}
						</h1>
						<p className="fm-pkg-hero-sub">{citySub}</p>
					</div>

					{!uncoveredCity && (
						<div className="fm-pkg-tabs" role="tablist" aria-label="Vistas de paquetes">
							<button
								type="button"
								role="tab"
								aria-selected={view === "catalogo"}
								className={clsx("fm-pkg-tab", view === "catalogo" && "is-active")}
								onClick={() => setView("catalogo")}
							>
								Catálogo ({filteredPackages.length})
							</button>
							<button
								type="button"
								role="tab"
								aria-selected={view === "mismo"}
								className={clsx("fm-pkg-tab", view === "mismo" && "is-active")}
								onClick={() => setView("mismo")}
							>
								Mismo paquete por lab
							</button>
							<button
								type="button"
								role="tab"
								aria-selected={view === "comparar"}
								className={clsx("fm-pkg-tab", view === "comparar" && "is-active")}
								onClick={() => setView("comparar")}
							>
								Comparador ({compareIds.length || comparedPackages.length})
							</button>
						</div>
					)}
				</div>
			</section>

			<div className="fm-pkg-main">
				{/* UNCOVERED CITY EMPTY STATE (Mockup B4 vista 2) */}
				{uncoveredCity ? (
					<div className="fm-empty-card" data-testid="empty-uncovered-city">
						<div className="fm-empty-icon">
							<PinIcon size={26} />
						</div>
						<h2 className="fm-empty-title">Aún no tenemos laboratorios en {uncoveredCity}</h2>
						<p className="fm-empty-sub">
							Estamos ampliando nuestra red de convenios. Mientras llegamos a tu ciudad, puedes explorar paquetes en ciudades cercanas o dejarnos tu correo para avisarte primero.
						</p>

						<div className="fm-empty-nearby">
							{nearestCities.map((c) => (
								<div key={c.slug} className="fm-empty-nearby-row">
									<div>
										<strong style={{ display: "block", color: "#1F1B4D", fontSize: 15 }}>{c.displayName}</strong>
										<div className="fm-city-dd-logos" style={{ marginTop: 6 }}>{(c.brandDetails || []).map((b) => (<LabBrandLogo key={b.value} logoUrl={b.logoUrl} label={b.label} color={b.color} size="xs" />))}<span style={{ fontSize: 12, color: "#64748B", marginLeft: 4 }}>{c.storeCount} sucursales disponibles</span></div>
									</div>
									<button
										type="button"
										className="fm-btn-buy"
										onClick={() => handleCitySwitch(c.slug)}
									>
										Ver paquetes
									</button>
								</div>
							))}
						</div>

						<div className="fm-empty-waitlist">
							<label htmlFor="waitlist-email" className="fm-empty-waitlist-label">
								Avísame cuando lleguen a {uncoveredCity}:
							</label>
							<form className="fm-empty-waitlist-form" onSubmit={handleWaitlistSubmit}>
								<input
									id="waitlist-email"
									type="email"
									required
									value={waitlistEmail}
									onChange={(e) => setWaitlistEmail(e.target.value)}
									placeholder="tu@correo.com"
								/>
								<button type="submit" disabled={waitlistStatus === "loading"}>
									{waitlistStatus === "loading" ? "Enviando..." : "Avisarme"}
								</button>
							</form>
							{waitlistMsg && (
								<p style={{ marginTop: 10, fontSize: 13, fontWeight: 600, color: waitlistStatus === "done" ? "#15803D" : "#B91C1C" }}>
									{waitlistMsg}
								</p>
							)}
						</div>
					</div>
				) : view === "catalogo" ? (
					/* CATALOG VIEW (Mockups B1 & B3) */
					<div className="fm-pkg-layout">
						{/* Sidebar Filters */}
						<aside className={clsx("fm-pkg-sidebar", mobileFiltersOpen && "is-mobile-open")} aria-label="Filtros de paquetes">
							<div className="fm-pkg-sb-head">
								<span className="fm-pkg-sb-title">Filtros</span>
								<div style={{ display: "flex", gap: 10, alignItems: "center" }}>
									<button type="button" className="fm-pkg-sb-clear" onClick={resetFilters}>
										Limpiar todo
									</button>
									{mobileFiltersOpen && (
										<button
											type="button"
											className="fm-drawer-close"
											onClick={() => setMobileFiltersOpen(false)}
											aria-label="Cerrar filtros"
										>
											×
										</button>
									)}
								</div>
							</div>

							<div className="fm-pkg-sb-group">
								<label htmlFor="pkg-city-select" className="fm-pkg-sb-label">Ciudad</label>
								<select
									id="pkg-city-select"
									className="fm-pkg-select"
									value={activeCity?.slug || "todas"}
									onChange={(e) => handleCitySwitch(e.target.value === "todas" ? null : e.target.value)}
								>
									<option value="todas">Todo México (precios desde)</option>
									{cities.map((c) => (
										<option key={c.slug} value={c.slug}>
											{c.name} ({c.storeCount} suc.)
										</option>
									))}
								</select>
							</div>

							<div className="fm-pkg-sb-group">
								<span className="fm-pkg-sb-label">Laboratorio</span>
								{availableBrands.map((b) => (
									<label key={b.value} className="fm-pkg-check-row">
										<span className="fm-pkg-check-left">
											<input
												type="checkbox"
												checked={selectedBrands.length === 0 || selectedBrands.includes(b.value)}
												onChange={() => {
													if (selectedBrands.length === 0) {
														setSelectedBrands(availableBrands.map((x) => x.value).filter((v) => v !== b.value));
													} else {
														toggleBrand(b.value);
													}
												}}
											/>
											<LabBrandLogo brand={b.value} logoUrl={b.logoUrl} label={b.shortLabel} color={b.color} size="sm" showName={true} />
										</span>
										<span className="fm-pkg-check-cnt">{b.count}</span>
									</label>
								))}
							</div>

							<div className="fm-pkg-sb-group">
								<span className="fm-pkg-sb-label">Categoría</span>
								<div className="fm-pkg-pills">
									{subcategories.map((sc) => (
										<button
											key={sc.key}
											type="button"
											className={clsx("fm-pkg-pill", subcategory === sc.key && "is-active")}
											onClick={() => setSubcategory(sc.key)}
										>
											{sc.label}
										</button>
									))}
								</div>
							</div>

							<div className="fm-pkg-sb-group">
								<span className="fm-pkg-sb-label">Precio máximo (MXN)</span>
								<input
									type="range"
									min={priceBounds.min}
									max={priceBounds.max}
									step={20}
									value={maxPrice}
									onChange={(e) => setMaxPrice(Number(e.target.value))}
									className="fm-pkg-range"
									aria-label="Precio máximo"
								/>
								<div className="fm-pkg-range-labels">
									<span>{formatMoney(priceBounds.min)}</span>
									<span>Hasta {formatMoney(maxPrice)}</span>
								</div>
							</div>

							<div className="fm-pkg-sb-group">
								<span className="fm-pkg-sb-label">Ayuno requerido</span>
								<div className="fm-pkg-pills">
									{[
										{ k: "all", l: "Cualquiera" },
										{ k: "none", l: "Sin ayuno" },
										{ k: "fasting", l: "8–12 h" },
									].map((opt) => (
										<button
											key={opt.k}
											type="button"
											className={clsx("fm-pkg-pill", fastingFilter === opt.k && "is-active")}
											onClick={() => setFastingFilter(opt.k)}
										>
											{opt.l}
										</button>
									))}
								</div>
							</div>

							<div className="fm-pkg-sb-group">
								<span className="fm-pkg-sb-label">Entrega de resultados</span>
								<div className="fm-pkg-pills">
									{[
										{ k: "all", l: "Cualquiera" },
										{ k: "same_day", l: "Mismo día" },
										{ k: "24h", l: "24 horas" },
										{ k: "48h", l: "48 h+" },
									].map((opt) => (
										<button
											key={opt.k}
											type="button"
											className={clsx("fm-pkg-pill", deliveryFilter === opt.k && "is-active")}
											onClick={() => setDeliveryFilter(opt.k)}
										>
											{opt.l}
										</button>
									))}
								</div>
							</div>

							<div className="fm-pkg-sb-group">
								<div className="fm-pkg-toggle-row" onClick={() => setHomeSamplingOnly((v) => !v)}>
									<span>Toma a domicilio</span>
									<button
										type="button"
										role="switch"
										aria-checked={homeSamplingOnly}
										className={clsx("fm-switch", homeSamplingOnly && "is-on")}
									/>
								</div>
							</div>

							{mobileFiltersOpen && (
								<button
									type="button"
									className="fm-city-sheet-cta"
									style={{ marginTop: 20 }}
									onClick={() => setMobileFiltersOpen(false)}
								>
									Ver {filteredPackages.length} paquetes
								</button>
							)}
						</aside>

						{/* Main Catalog Column */}
						<div>
							{/* Mobile Horizontal Quick Filters (Mockup B3) */}
							<div className="fm-pkg-mobile-bar">
								<button
									type="button"
									className="fm-pkg-mchip is-primary"
									onClick={() => setMobileFiltersOpen(true)}
								>
									Filtros{activeFilterCount > 0 ? " (" + activeFilterCount + ")" : ""}
								</button>
								{availableBrands.map((b) => (
									<button
										key={b.value}
										type="button"
										className={clsx("fm-pkg-mchip has-logo", selectedBrands.includes(b.value) && "is-active")}
										onClick={() => toggleBrand(b.value)}
									>
										<LabBrandLogo brand={b.value} logoUrl={b.logoUrl} label={b.shortLabel} color={b.color} size="sm" />
									</button>
								))}
								<button
									type="button"
									className={clsx("fm-pkg-mchip", homeSamplingOnly && "is-active")}
									onClick={() => setHomeSamplingOnly((v) => !v)}
								>
									A domicilio
								</button>
								<button
									type="button"
									className={clsx("fm-pkg-mchip", fastingFilter === "none" && "is-active")}
									onClick={() => setFastingFilter((v) => (v === "none" ? "all" : "none"))}
								>
									Sin ayuno
								</button>
							</div>

							<div className="fm-pkg-toolbar">
								<div className="fm-pkg-count">
									Mostrando {filteredPackages.length} de {packages.length} paquetes{" "}
									{activeCity ? "en " + activeCity.name : "en México"}
								</div>
								<div className="fm-pkg-sort-wrap">
									<input
										type="search"
										className="fm-pkg-search-input"
										value={searchQuery}
										onChange={(e) => setSearchQuery(e.target.value)}
										placeholder="Buscar paquete o estudio..."
										aria-label="Buscar paquete o estudio"
									/>
									<select
										className="fm-pkg-sort"
										value={sortBy}
										onChange={(e) => setSortBy(e.target.value)}
										aria-label="Ordenar paquetes"
									>
										<option value="discount">Ordenar: Mejor ahorro</option>
										<option value="price_asc">Ordenar: Menor precio</option>
										<option value="price_desc">Ordenar: Mayor precio</option>
										<option value="fastest">Ordenar: Entrega más rápida</option>
									</select>
								</div>
							</div>

							{filteredPackages.length === 0 ? (
								<div className="fm-empty-card">
									<h2 className="fm-empty-title">Sin paquetes con estos filtros</h2>
									<p className="fm-empty-sub">
										Prueba quitando algún filtro o aumentando el rango de precio para ver más opciones.
									</p>
									<button type="button" className="fm-btn-buy" onClick={resetFilters}>
										Limpiar filtros
									</button>
								</div>
							) : (
								<div className="fm-pkg-grid" data-testid="packages-grid">
									{filteredPackages.map((pkg) => {
										const inCompare = compareIds.includes(pkg.id);
										const compareFull = !inCompare && compareIds.length >= 3;
										return (
											<article
												key={pkg.id}
												className={clsx("fm-pkg-card", inCompare && "is-compared")}
											>
												<div className="fm-pkg-card-top">
													<LabBrandLogo logoUrl={pkg.brandLogoUrl} label={pkg.brandFullName || pkg.brandLabel} color={pkg.brandColor} size="md" />
													{pkg.discountPercent > 0 && (
														<span className="fm-save-badge">Ahorra {pkg.discountPercent}%</span>
													)}
												</div>

												<button
													type="button"
													className="fm-pkg-card-title"
													onClick={() => setDrawerPkg(pkg)}
												>
													{formatDisplayTitle(pkg.name)}
												</button>

												<ul className="fm-pkg-studies">
													{(pkg.studies || []).slice(0, 3).map((st, idx) => (
														<li key={idx}>
															<span className="fm-pkg-studies-check">✓</span>
															<span>{formatDisplayTitle(st)}</span>
														</li>
													))}
													{(pkg.studies || []).length > 3 && (
														<li style={{ color: "#2A9BD8", fontWeight: 600 }}>
															<button
																type="button"
																onClick={() => setDrawerPkg(pkg)}
																style={{ border: "none", background: "transparent", color: "inherit", fontWeight: "inherit", padding: 0, cursor: "pointer", fontSize: "inherit" }}
															>
																+{pkg.studies.length - 3} estudios más · Ver detalle
															</button>
														</li>
													)}
												</ul>

												<div className="fm-pkg-attrs">
													<span className="fm-pkg-attr">
														{pkg.fastingHours > 0 ? "Ayuno " + pkg.fastingHours + " h" : "Sin ayuno"}
													</span>
													<span className="fm-pkg-attr">{pkg.resultsDeliveryLabel}</span>
													{pkg.homeSamplingAvailable && (
														<span className="fm-pkg-attr is-green">A domicilio</span>
													)}
												</div>

												<div className="fm-pkg-price-row">
													<div className="fm-pkg-branch">
														<strong>{pkg.storeCount} sucursales</strong>
														<span>{activeCity ? "en " + activeCity.shortName : "en México"}</span>
													</div>
													<div className="fm-pkg-price-box">
														{pkg.publicPrice > pkg.famedicPrice && (
															<span className="fm-pkg-old">{formatMoney(pkg.publicPrice)} MXN</span>
														)}
														<span className="fm-pkg-new">
															{!activeCity ? "Desde " : ""}
															{formatMoney(pkg.famedicPrice)} MXN
														</span>
													</div>
												</div>

												<div className="fm-pkg-card-actions">
													<button
														type="button"
														className={clsx("fm-btn-compare", inCompare && "is-active")}
														disabled={compareFull}
														onClick={() => toggleCompare(pkg.id)}
													>
														{inCompare ? "✓ En comparador" : "+ Comparar"}
													</button>
													<a href={pkg.detailUrl} className="fm-btn-buy">
														Comprar
													</a>
												</div>
											</article>
										);
									})}
								</div>
							)}
						</div>
					</div>
				) : (
					/* SAME PACKAGE BY LAB & SIDE-BY-SIDE COMPARISON VIEW (Mockup B2) */
					<div>
						{activeGroup && (
							<section className="fm-same-card" data-testid="same-package-section">
								<div className="fm-same-head">
									<div>
										<h2 className="fm-same-title">
											{activeGroup.items.length > 1 ? "Mismo paquete en distintos laboratorios" : "Paquete disponible" + (activeCity ? " en " + activeCity.shortName : "")} · <span>{activeGroup.label}</span>
										</h2>
										<p className="fm-same-sub">
											Precios y disponibilidad hoy{" "}
											{activeCity
												? "en " + activeCity.name + " (" + activeCity.storeCount + " sucursales totales)"
												: "en laboratorios aliados en México"}
										</p>
									</div>

									<select
										className="fm-pkg-sort"
										value={activeGroup.key}
										onChange={(e) => {
											setSelectedGroupKey(e.target.value);
											const grp = packageGroups.find((g) => g.key === e.target.value);
											if (grp) {
												setCompareIds(grp.items.slice(0, 3).map((x) => x.id));
											}
										}}
										aria-label="Cambiar paquete"
									>
										{packageGroups.map((g) => (
											<option key={g.key} value={g.key}>
												Cambiar paquete: {g.label}
											</option>
										))}
									</select>
								</div>

								{activeGroup.items.length === 1 && activeCity && (<div className="fm-same-single-note">En <strong>{activeCity.name}</strong> solo está disponible <strong>{activeGroup.items[0].brandLabel}</strong> ({activeCity.storeCount} sucursales). Puedes elegir otro perfil arriba o comparar distintos paquetes en el catálogo.</div>)}<div className={clsx("fm-same-grid", activeGroup.items.length === 1 && "is-single")}>
									{activeGroup.items.map((item, idx) => (
										<div key={item.id} className={clsx("fm-same-lab-card", idx === 0 && "is-best")}>
											<div>
												<div className="fm-same-lab-top">
													<div>
														<div style={{ marginBottom: 6 }}><LabBrandLogo brand={item.brand} logoUrl={item.brandLogoUrl} label={item.brandFullName} color={item.brandColor} size="cmp" /></div>
														<span style={{ fontSize: 12, color: "#64748B" }}>
															{item.storeCount} sucursales · {resolveBranch(item)}
														</span>
													</div>
													{idx === 0 && activeGroup.items.length > 1 ? (
														<span className="fm-best-pill">Mejor precio</span>
													) : item.resultsDeliveryHours <= 12 ? (
														<span className="fm-fast-pill">Mismo día</span>
													) : (
														<span className="fm-fast-pill">{item.resultsDeliveryLabel}</span>
													)}
												</div>
												<p style={{ fontSize: 12.5, color: "#475569", marginTop: 8 }}>
													{formatDisplayTitle(item.name)}
												</p>
											</div>

											<div className="fm-same-lab-bottom">
												<div>
													{item.publicPrice > item.famedicPrice && (
														<span className="fm-pkg-old">{formatMoney(item.publicPrice)}</span>
													)}
													<span className="fm-pkg-new">{formatMoney(item.famedicPrice)} MXN</span>
												</div>
												<button
													type="button"
													className={idx === 0 ? "fm-btn-buy" : "fm-btn-compare"}
													onClick={() => setDrawerPkg(item)}
												>
													Elegir {item.brandLabel}
												</button>
											</div>
										</div>
									))}
								</div>
							</section>
						)}

						{/* Side-by-side comparison table */}
						<section className="fm-cmp-box" data-testid="comparison-table">
							<div className="fm-cmp-box-head">
								<h2 className="fm-same-title">
									Comparación lado a lado ({comparedPackages.length} {comparedPackages.length === 1 ? "paquete" : "paquetes"})
								</h2>
								<label className="fm-pkg-toggle-row">
									<span>Resaltar diferencias</span>
									<button
										type="button"
										role="switch"
										aria-checked={highlightDiffs}
										className={clsx("fm-switch", highlightDiffs && "is-on")}
										onClick={() => setHighlightDiffs((v) => !v)}
									/>
								</label>
							</div>

							<div className="fm-cmp-table-scroll">
								<table className="fm-cmp-table">
									<thead>
										<tr>
											<th>Característica / Estudio</th>
											{comparedPackages.map((p) => {
												const isCheapest = p.famedicPrice === cheapestComparedPrice;
												return (
													<th key={p.id}>
														<div className="fm-cmp-col-top"><LabBrandLogo brand={p.brand} logoUrl={p.brandLogoUrl} label={p.brandFullName || p.brandLabel} color={p.brandColor} size="cmp" />{p.discountPercent > 0 && (<span className="fm-save-badge">Ahorra {p.discountPercent}%</span>)}</div>
														<div style={{ fontSize: 16, fontWeight: 700, color: "#1F1B4D" }}>{formatDisplayTitle(p.name)}</div>
														<div style={{ fontSize: 12, color: "#64748B", fontWeight: 500, marginTop: 2 }}>
															{p.brandLabel} · {p.storeCount} suc.{activeCity ? " en " + activeCity.shortName : ""}
														</div>
														<div className="fm-pkg-new" style={{ marginTop: 6 }}>
															{formatMoney(p.famedicPrice)} MXN
														</div>
														<a
															href={p.detailUrl}
															className={isCheapest ? "fm-cmp-cta-lime" : "fm-cmp-cta-navy"}
														>
															Comprar en {p.brandLabel} {isCheapest ? "→" : ""}
														</a>
													</th>
												);
											})}
										</tr>
									</thead>
									<tbody>
										{(() => {
											const deliveryVals = new Set(comparedPackages.map((p) => p.resultsDeliveryLabel));
											const homeVals = new Set(comparedPackages.map((p) => (p.homeSamplingAvailable ? (p.homeSamplingPriceCents === 0 ? "incluida" : "pago") : "no")));
											const fastingVals = new Set(comparedPackages.map((p) => p.fastingHours || 0));
											return (
												<>
													<tr className={clsx(highlightDiffs && deliveryVals.size > 1 && "is-diff")}>
														<th>Entrega de resultados</th>
														{comparedPackages.map((p) => (
															<td key={p.id} style={{ fontWeight: p.resultsDeliveryHours <= 12 ? 700 : 500 }}>
																{p.resultsDeliveryLabel}
															</td>
														))}
													</tr>
													<tr className={clsx(highlightDiffs && homeVals.size > 1 && "is-diff")}>
														<th>Toma a domicilio</th>
														{comparedPackages.map((p) => (
															<td key={p.id}>
																{p.homeSamplingAvailable ? (
																	<span className="fm-cmp-ok">
																		✓ {p.homeSamplingPriceCents === 0
																			? "Incluida"
																			: "Disponible (+" + formatMoney((p.homeSamplingPriceCents || 0) / 100) + ")"}
																	</span>
																) : (
																	<span className="fm-cmp-no">— Solo en sucursal</span>
																)}
															</td>
														))}
													</tr>
													<tr className={clsx(highlightDiffs && fastingVals.size > 1 && "is-diff")}>
														<th>Ayuno requerido</th>
														{comparedPackages.map((p) => (
															<td key={p.id}>
																{p.fastingHours > 0 ? p.fastingHours + " horas" : "Sin ayuno"}
															</td>
														))}
													</tr>
													<tr>
														<th>Sucursal más cercana</th>
														{comparedPackages.map((p) => (
															<td key={p.id}>{resolveBranch(p)}</td>
														))}
													</tr>
													<tr className="is-section-row">
														<td colSpan={comparedPackages.length + 1}>Estudios incluidos</td>
													</tr>
													{comparisonStudiesUnion.map((studyName) => {
														const flags = comparedPackages.map((p) => (p.studies || []).includes(studyName));
														const differs = new Set(flags).size > 1;
														return (
															<tr key={studyName} className={clsx(highlightDiffs && differs && "is-diff")}>
																<th>{formatDisplayTitle(studyName)}</th>
																{comparedPackages.map((p, idx) => (
																	<td key={p.id}>
																		{flags[idx] ? (
																			<span className="fm-cmp-ok">✓ Incluido</span>
																		) : (
																			<span className="fm-cmp-no">— No incluido</span>
																		)}
																	</td>
																))}
															</tr>
														);
													})}
												</>
											);
										})()}
									</tbody>
								</table>
							</div>
						</section>
					</div>
				)}
			</div>

			{/* Sticky Compare Tray (shown in Catálogo when >=1 package selected) */}
			{!uncoveredCity && view === "catalogo" && compareIds.length > 0 && (
				<div className="fm-cmp-tray-wrap" data-testid="compare-tray">
					<div className="fm-cmp-tray">
						<div className="fm-cmp-tray-meta">
							<strong>Comparador</strong>
							<span>{compareIds.length} de 3 paquetes</span>
						</div>

						<div className="fm-cmp-slots">
							{[0, 1, 2].map((slotIdx) => {
								const id = compareIds[slotIdx];
								const item = id ? packages.find((p) => p.id === id) : null;
								if (!item) {
									return (
										<div key={slotIdx} className="fm-cmp-slot is-empty">
											+ Agrega un {slotIdx + 1}° paquete
										</div>
									);
								}
								return (
									<div key={item.id} className="fm-cmp-slot">
										<div className="fm-cmp-slot-head"><LabBrandLogo logoUrl={item.brandLogoUrl} label={item.brandLabel} color={item.brandColor} size="xs" /><div className="fm-cmp-slot-text">
											<span className="fm-cmp-slot-name">{formatDisplayTitle(item.name)}</span>
											<span className="fm-cmp-slot-sub">
												{item.brandLabel} · {formatMoney(item.famedicPrice)} MXN
											</span>
										</div></div>
										<button
											type="button"
											className="fm-cmp-slot-rm"
											onClick={() => toggleCompare(item.id)}
											aria-label={"Quitar " + item.name}
										>
											×
										</button>
									</div>
								);
							})}
						</div>

						<div className="fm-cmp-tray-actions">
							<button type="button" className="fm-cmp-clear" onClick={() => setCompareIds([])}>
								Limpiar
							</button>
							<button
								type="button"
								className="fm-cmp-go"
								onClick={() => {
									setView("comparar");
									window.scrollTo({ top: 0, behavior: "smooth" });
								}}
							>
								Comparar ahora ({compareIds.length}) →
							</button>
						</div>
					</div>
				</div>
			)}

			{/* Slide-over Detail Drawer (Mockup B4 vista 1) */}
			{drawerPkg && (
				<div
					className="fm-drawer-backdrop"
					onClick={() => setDrawerPkg(null)}
					role="presentation"
					data-testid="package-detail-drawer"
				>
					<div
						className="fm-drawer"
						role="dialog"
						aria-modal="true"
						aria-label={formatDisplayTitle(drawerPkg.name)}
						onClick={(e) => e.stopPropagation()}
					>
						<div className="fm-drawer-body">
							<div className="fm-drawer-top">
								<div className="fm-drawer-lab-row"><LabBrandLogo logoUrl={drawerPkg.brandLogoUrl} label={drawerPkg.brandFullName || drawerPkg.brandLabel} color={drawerPkg.brandColor} size="lg" /><span className="fm-drawer-branch-pill"><PinIcon size={13} />{drawerPkg.storeCount} sucursales{activeCity ? " en " + activeCity.shortName : ""}{activeCity && resolveBranch(drawerPkg) ? " · " + resolveBranch(drawerPkg) : ""}</span></div>
								<button
									type="button"
									className="fm-drawer-close"
									onClick={() => setDrawerPkg(null)}
									aria-label="Cerrar detalle"
								>
									×
								</button>
							</div>

							<h2 className="fm-drawer-title">{formatDisplayTitle(drawerPkg.name)}</h2>
							{drawerPkg.description && (
								<p style={{ fontSize: 13.5, color: "#475569", marginBottom: 14, lineHeight: 1.5 }}>
									{drawerPkg.description}
								</p>
							)}

							<div className="fm-pkg-attrs" style={{ marginBottom: 18 }}>
								<span className="fm-pkg-attr">
									{drawerPkg.fastingHours > 0 ? "Ayuno de " + drawerPkg.fastingHours + " horas" : "Sin ayuno"}
								</span>
								<span className="fm-pkg-attr">Resultados en {drawerPkg.resultsDeliveryLabel}</span>
								{drawerPkg.homeSamplingAvailable && (
									<span className="fm-pkg-attr is-green">
										Toma a domicilio {drawerPkg.homeSamplingPriceCents === 0 ? "incluida" : "(+" + formatMoney((drawerPkg.homeSamplingPriceCents || 0) / 100) + ")"}
									</span>
								)}
							</div>

							<strong style={{ display: "block", fontSize: 14, color: "#1F1B4D" }}>
								{(drawerPkg.studies || []).length} estudios incluidos en este paquete:
							</strong>
							<div className="fm-drawer-study-list">
								{(drawerPkg.studies || []).map((st, idx) => (
									<div key={idx} className="fm-drawer-study-item">
										<span>{formatDisplayTitle(st)}</span>
										<span className="fm-drawer-study-tag">{inferStudyTag(st)}</span>
									</div>
								))}
							</div>

							{drawerPkg.indications && (
								<div className="fm-drawer-indications">
									<strong>Indicaciones previas:</strong> {drawerPkg.indications}
								</div>
							)}
						</div>

						<div className="fm-drawer-footer">
							<div className="fm-drawer-cta-card">
								<div>
									<div className="fm-drawer-cta-label">
										Precio Famedic{drawerPkg.discountPercent > 0 ? " · Ahorra " + drawerPkg.discountPercent + "%" : ""}
									</div>
									<div className="fm-drawer-cta-prices">
										{drawerPkg.publicPrice > drawerPkg.famedicPrice && (
											<span className="fm-drawer-cta-old">{formatMoney(drawerPkg.publicPrice)}</span>
										)}
										<span className="fm-drawer-cta-new">{formatMoney(drawerPkg.famedicPrice)} MXN</span>
									</div>
								</div>
								<a href={drawerPkg.detailUrl} className="fm-drawer-cta-btn">
									Agregar al carrito →
								</a>
							</div>
						</div>
					</div>
				</div>
			)}
		</>
	);
}

export default function PackagesIndex(props) {
	const { homeShell = {}, activeCity = null, uncoveredCity = null } = props;
	const seoTitle = activeCity
		? "Paquetes y Check-ups en " + activeCity.name + " | Famedic"
		: "Paquetes y Check-ups de Laboratorio | Famedic";

	return (
		<PublicSiteShell
			title={seoTitle}
			homeShell={homeShell}
			activeMatch="/laboratory-brand-selection"
			initialCityOverride={uncoveredCity ? null : activeCity?.slug ?? null}
			onHeaderCityChanged={(slugOrNull) => {
				if (slugOrNull) {
					router.get("/paquetes", { ciudad: slugOrNull }, { preserveScroll: true });
				} else {
					router.get("/paquetes", { ciudad: "todas" }, { preserveScroll: true });
				}
			}}
		>
			<div className="fm-city-ask-inline-wrap">
				<CityFirstVisitBanner variant="inline" />
			</div>
			<PackagesWorkspace {...props} />
		</PublicSiteShell>
	);
}
