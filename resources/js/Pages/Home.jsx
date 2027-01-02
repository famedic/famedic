import { useMemo, useState } from "react";
import { Link, router, usePage } from "@inertiajs/react";
import clsx from "clsx";
import PublicSiteShell from "@/Components/Home/PublicSiteShell";
import CityFirstVisitBanner from "@/Components/Home/CityFirstVisitBanner";
import LabBrandLogo from "@/Components/Home/LabBrandLogo";
import "../../css/member-home.css";

function formatMoney(amount) {
	const num = Number(amount || 0);
	return new Intl.NumberFormat("es-MX", {
		style: "currency",
		currency: "MXN",
		maximumFractionDigits: num % 1 === 0 ? 0 : 2,
	}).format(num);
}

function getTimeGreeting() {
	const hour = new Date().getHours();
	if (hour >= 5 && hour < 12) return "Buenos días";
	if (hour >= 12 && hour < 19) return "Buenas tardes";
	return "Buenas noches";
}

function ArrowIcon() {
	return (
		<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
			<path d="M5 12h14" />
			<path d="m13 5 7 7-7 7" />
		</svg>
	);
}

function DownloadIcon() {
	return (
		<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
			<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
			<polyline points="7 10 12 15 17 10" />
			<line x1="12" y1="15" x2="12" y2="3" />
		</svg>
	);
}

const STEP_LABELS = ["Pagado", "Confirmado", "En proceso", "Resultados"];

export default function Home() {
	const {
		auth,
		homeShell = {},
		activeCity = null,
		recommendedPackages = [],
		totalCityPackagesCount = 0,
		invitationUrl = null,
		userStats = null,
		recentOrders = [],
		latestReadyResult = null,
		familyMembers = [],
		savingsSummary = null,
		medicalSubscription = { active: false, expiresAt: null },
		editorialHighlights = { article: null, event: null },
		pendingPurchasesSummary = { total: 0, items: 0 },
		famedicConcierge = null,
	} = usePage().props;

	const [copiedInvite, setCopiedInvite] = useState(false);

	const user = auth?.user || null;
	const firstName = useMemo(() => {
		const raw = String(user?.name || user?.full_name || "Paciente").trim();
		return raw.split(/\s+/)[0] || "Paciente";
	}, [user]);

	const greeting = getTimeGreeting();
	const purchasesCount = Number(userStats?.purchasesCount || 0);
	const isNewUser = purchasesCount === 0 && recentOrders.length === 0;
	const cityName = activeCity?.name || "tu ciudad";
	const packagesUrl = activeCity?.slug ? `/paquetes?ciudad=${activeCity.slug}` : "/paquetes";

	const whatsappHref = useMemo(() => {
		const raw = famedicConcierge?.whatsapp_url || famedicConcierge?.whatsappUrl;
		if (raw) return raw;
		return "https://wa.me/528128601893";
	}, [famedicConcierge]);

	const handleCityChanged = () => {
		router.reload({
			only: ["activeCity", "recommendedPackages", "totalCityPackagesCount"],
			preserveScroll: true,
		});
	};

	const handleCopyInvite = () => {
		if (!invitationUrl || typeof navigator === "undefined" || !navigator.clipboard) return;
		navigator.clipboard.writeText(invitationUrl).then(() => {
			setCopiedInvite(true);
			setTimeout(() => setCopiedInvite(false), 2400);
		}).catch(() => {});
	};

	// Checklist steps for empty state (100% backed by real HomeController flags)
	const onboardingSteps = [
		{
			done: Boolean(activeCity),
			title: activeCity ? `Ciudad confirmada: ${activeCity.name}` : "Confirma tu ciudad arriba",
			sub: activeCity
				? `${activeCity.branchCount || activeCity.branches_count || ""} sucursales disponibles para ti`.trim()
				: "Verás precios y laboratorios disponibles cerca de ti",
			href: packagesUrl,
			cta: activeCity ? null : "Elegir ciudad",
		},
		{
			done: Boolean(userStats?.profileIsComplete),
			title: "Completa tu perfil personal",
			sub: "Agiliza tu pase de laboratorio y datos de paciente",
			href: "/user",
			cta: "Completar",
		},
		{
			done: Boolean(userStats?.hasPaymentMethods || userStats?.hasTaxProfiles),
			title: "Agrega método de pago o perfil fiscal (RFC)",
			sub: "Para pagar rápido y solicitar tus facturas CFDI",
			href: userStats?.hasPaymentMethods ? "/tax-profiles" : "/payment-methods",
			cta: "Configurar",
		},
	];
	const completedOnboardingCount = onboardingSteps.filter((s) => s.done).length;

	return (
		<PublicSiteShell
			title="Mi Inicio · Famedic"
			homeShell={homeShell}
			activeMatch="/home"
			rootClassName="fm-portal-page"
			onHeaderCityChanged={handleCityChanged}
		>
			<div className="fm-portal-wrap">
				<CityFirstVisitBanner variant="inline" />
				{isNewUser ? (
					<>
						{/* ESTADO VACÍO PARA USUARIOS NUEVOS (0 PEDIDOS) */}
						<section className="fm-empty-hero">
							<div>
								<div className="fm-portal-badges">
									<span className="fm-tag fm-tag--blue">¡Bienvenido a Famedic!</span>
									{medicalSubscription?.active && (
										<span className="fm-tag fm-tag--ok">● Orientación Médica 24/7 Activa</span>
									)}
								</div>
								<h1 className="fm-portal-h1">
									{greeting}, {firstName}. Tu espacio de salud está listo
								</h1>
								<p className="fm-portal-sub">
									Aún no tienes pedidos ni resultados registrados. Completa estos pasos opcionales o explora los paquetes con precio preferencial disponibles hoy en {cityName}.
								</p>
								<div className="fm-portal-hero-cta" style={{ marginTop: 18 }}>
									<Link href={packagesUrl} className="fm-btn-lime">
										Explorar paquetes en {cityName} <ArrowIcon />
									</Link>
									<Link href="/medical-attention" className="fm-btn-outline">
										Conocer Orientación Médica 24/7
									</Link>
								</div>
							</div>

							<div className="fm-card" style={{ padding: "20px 22px" }}>
								<div className="fm-sec-head" style={{ marginBottom: 12 }}>
									<h2 className="fm-sec-title" style={{ fontSize: 15 }}>
										Primeros pasos ({completedOnboardingCount} de {onboardingSteps.length})
									</h2>
									<span className="fm-tag fm-tag--blue">Opcional</span>
								</div>
								<div className="fm-ob-list">
									{onboardingSteps.map((step, idx) => (
										<div key={idx} className={clsx("fm-ob-step", step.done && "is-done")}>
											<span className="fm-ob-ico" aria-hidden="true">
												{step.done ? "✓" : idx + 1}
											</span>
											<div style={{ flex: 1, minWidth: 0 }}>
												<div style={{ fontSize: 13, fontWeight: 600, color: "#1f1b4d" }}>{step.title}</div>
												<div style={{ fontSize: 11.5, color: "#64748b" }}>{step.sub}</div>
											</div>
											{!step.done && step.cta && (
												<Link href={step.href} className="fm-sec-link" style={{ fontSize: 12 }}>
													{step.cta}
												</Link>
											)}
										</div>
									))}
								</div>
							</div>
						</section>

						{/* Paquetes recomendados de entrada */}
						{recommendedPackages.length > 0 && (
							<section className="fm-card" style={{ marginBottom: 20 }}>
								<div className="fm-sec-head">
									<div>
										<h2 className="fm-sec-title">Empieza con un chequeo preventivo en {cityName}</h2>
										<p style={{ fontSize: 12.5, color: "#64748b", margin: "2px 0 0" }}>
											Precios preferenciales Famedic · Sin filas ni trámites en sucursal
										</p>
									</div>
									<Link href={packagesUrl} className="fm-sec-link">
										Ver {totalCityPackagesCount > 0 ? `los ${totalCityPackagesCount} paquetes` : "todos"} →
									</Link>
								</div>
								<div className="fm-pkg-grid">
									{recommendedPackages.map((pkg) => (
										<div key={pkg.id} className="fm-pkg-card">
											<div>
												<div className="fm-pkg-top">
													<LabBrandLogo
														brand={pkg.brand}
														logoUrl={pkg.brandLogoUrl}
														label={pkg.brandLabel}
														size="sm"
													/>
													{pkg.discountPercent > 0 && (
														<span className="fm-tag fm-tag--ok">-{pkg.discountPercent}%</span>
													)}
												</div>
												<div className="fm-pkg-name">{pkg.name}</div>
												{pkg.description && <div className="fm-pkg-desc">{pkg.description}</div>}
											</div>
											<div>
												<div className="fm-pkg-price-row">
													<span className="fm-pkg-price">{formatMoney(pkg.famedicPrice)}</span>
													{pkg.publicPrice > pkg.famedicPrice && (
														<span className="fm-pkg-public">{formatMoney(pkg.publicPrice)}</span>
													)}
												</div>
												<div className="fm-pkg-actions">
													<Link
														href={pkg.buyUrl || packagesUrl}
														className="fm-btn-navy"
														style={{ flex: 1, fontSize: 12, padding: "8px 12px" }}
													>
														Ver detalles
													</Link>
													<Link
														href={packagesUrl}
														className="fm-btn-outline"
														style={{ fontSize: 12, padding: "8px 12px" }}
													>
														Comparar
													</Link>
												</div>
											</div>
										</div>
									))}
								</div>
							</section>
						)}
					</>
				) : (
					<>
						{/* ESTADO ACTIVO — PORTAL UNIFICADO */}
						<section className="fm-portal-hero">
							<div className="fm-portal-hero-top">
								<div>
									<div className="fm-portal-badges">
										{medicalSubscription?.active ? (
											<span className="fm-tag fm-tag--ok">
												● Orientación Médica 24/7 Activa
												{medicalSubscription.expiresAt ? ` · hasta ${medicalSubscription.expiresAt}` : ""}
											</span>
										) : (
											<Link href="/medical-attention" className="fm-tag fm-tag--blue" style={{ textDecoration: "none" }}>
												Conoce Orientación Médica 24/7 →
											</Link>
										)}
										{activeCity && (
											<span className="fm-tag fm-tag--blue">
												{activeCity.name}
												{activeCity.brands?.length ? ` · ${activeCity.brands.map((b) => b.name || b.label || b).slice(0, 3).join(", ")}` : ""}
											</span>
										)}
									</div>
									<h1 className="fm-portal-h1">
										{greeting}, {firstName}
									</h1>
									<p className="fm-portal-sub">
										Aquí tienes tus resultados, pedidos recientes y paquetes con precio preferencial en {cityName}.
									</p>
								</div>

								<div className="fm-portal-hero-cta">
									<Link href={packagesUrl} className="fm-btn-lime">
										Explorar paquetes <ArrowIcon />
									</Link>
									<Link href="/laboratory-brand-selection" className="fm-btn-outline">
										Comprar estudios
									</Link>
								</div>
							</div>

							{/* Alerta contextual de resultado listo o carrito pendiente */}
							{(latestReadyResult || pendingPurchasesSummary?.total > 0) && (
								<div className="fm-portal-alert">
									<div className="fm-portal-alert-left">
										<span className="fm-portal-alert-ico" aria-hidden="true">
											<DownloadIcon />
										</span>
										<div style={{ minWidth: 0 }}>
											<div className="fm-portal-alert-title">
												{latestReadyResult
													? `Resultado listo para descargar · ${latestReadyResult.title}`
													: `Tienes ${pendingPurchasesSummary.total} compra(s) pendiente(s) por finalizar`}
											</div>
											<div className="fm-portal-alert-sub">
												{latestReadyResult
													? `Folio #${latestReadyResult.folio}${latestReadyResult.brand?.name ? ` · ${latestReadyResult.brand.name}` : ""}${latestReadyResult.dateLabel ? ` · ${latestReadyResult.dateLabel}` : ""}${pendingPurchasesSummary?.total > 0 ? ` · También tienes ${pendingPurchasesSummary.total} compra pendiente` : ""}`
													: "Retoma tu carrito donde lo dejaste para confirmar tu estudio."}
											</div>
										</div>
									</div>
									<div className="fm-portal-alert-actions">
										{latestReadyResult?.resultsUrl && (
											<a href={latestReadyResult.resultsUrl} className="fm-btn-navy">
												<DownloadIcon /> Descargar PDF
											</a>
										)}
										{pendingPurchasesSummary?.total > 0 && (
											<Link href="/user/purchases" className="fm-btn-outline">
												Retomar carrito ({pendingPurchasesSummary.items || pendingPurchasesSummary.total})
											</Link>
										)}
									</div>
								</div>
							)}
						</section>

						{/* 4 Accesos rápidos */}
						<section className="fm-quick-grid" aria-label="Accesos rápidos">
							<Link href="/laboratory-brand-selection" className="fm-quick-card">
								<span className="fm-quick-ico" style={{ background: "#dceef9", color: "#1f1b4d" }} aria-hidden="true">
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M9 3h6" /><path d="M10 3v6.5L5.2 18a2 2 0 0 0 1.7 3h10.2a2 2 0 0 0 1.7-3L14 9.5V3" /><path d="M8.5 14h7" /></svg>
								</span>
								<div>
									<div className="fm-quick-title">Comprar estudios</div>
									<div className="fm-quick-sub">Descuentos preferenciales en lab</div>
								</div>
							</Link>

							<Link href="/laboratory-purchases" className="fm-quick-card">
								<span className="fm-quick-ico" style={{ background: "#dcfce7", color: "#15803d" }} aria-hidden="true">
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><polyline points="14 2 14 8 20 8" /><line x1="9" y1="13" x2="15" y2="13" /><line x1="9" y1="17" x2="13" y2="17" /></svg>
								</span>
								<div>
									<div className="fm-quick-title">
										Mis pedidos{userStats?.readyResultsCount > 0 ? ` · ${userStats.readyResultsCount} listo(s)` : ""}
									</div>
									<div className="fm-quick-sub">Consulta estatus y descarga PDF</div>
								</div>
							</Link>

							<Link href="/medical-attention" className="fm-quick-card">
								<span className="fm-quick-ico" style={{ background: "#ede9fe", color: "#5b21b6" }} aria-hidden="true">
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" /></svg>
								</span>
								<div>
									<div className="fm-quick-title">Orientación Médica 24/7</div>
									<div className="fm-quick-sub">
										{medicalSubscription?.active ? "Activa para ti y tu familia" : "Consulta médica a tu alcance"}
									</div>
								</div>
							</Link>

							<Link href={packagesUrl} className="fm-quick-card">
								<span className="fm-quick-ico" style={{ background: "#fef3c7", color: "#b45309" }} aria-hidden="true">
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M16.5 9.4 7.5 4.2" /><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" /></svg>
								</span>
								<div>
									<div className="fm-quick-title">Comparar paquetes</div>
									<div className="fm-quick-sub">
										{totalCityPackagesCount > 0 ? `${totalCityPackagesCount} paquetes en ${cityName}` : "Chequeos por laboratorio"}
									</div>
								</div>
							</Link>
						</section>

						{/* Grid principal 2 columnas */}
						<section className="fm-portal-grid">
							<div className="fm-portal-col">
								{/* Pedidos y resultados recientes */}
								<div className="fm-card">
									<div className="fm-sec-head">
										<h2 className="fm-sec-title">Pedidos y resultados recientes</h2>
										<Link href="/laboratory-purchases" className="fm-sec-link">
											Ver todos ({purchasesCount}) →
										</Link>
									</div>

									<div className="fm-orders-list">
										{recentOrders.map((order) => (
											<div key={order.id} className="fm-order-card">
												<div className="fm-order-top">
													<div className="fm-order-left">
														{order.brand && (
															<LabBrandLogo
																brand={order.brand.value}
																logoUrl={order.brand.logoUrl}
																label={order.brand.name}
																size="sm"
															/>
														)}
														<div className="fm-order-info">
															<div className="fm-order-title-row">
																<span className="fm-order-title">{order.title}</span>
																<span className={clsx("fm-tag", `fm-tag--${order.statusTone || "blue"}`)}>
																	{order.statusLabel}
																</span>
															</div>
															<div className="fm-order-meta">
																Folio #{order.folio}
																{order.patientName ? ` · Paciente: ${order.patientName}` : ""}
																{order.dateLabel ? ` · ${order.dateLabel}` : ""}
															</div>
														</div>
													</div>

													{order.hasResults && order.resultsUrl ? (
														<a href={order.resultsUrl} className="fm-btn-lime" style={{ padding: "8px 14px", fontSize: 12.5 }}>
															<DownloadIcon /> Descargar PDF
														</a>
													) : (
														<Link href={order.detailUrl} className="fm-btn-soft">
															Ver detalle
														</Link>
													)}
												</div>

												{order.step > 0 && (
													<div className="fm-stepper" aria-label="Progreso del pedido">
														{STEP_LABELS.map((lbl, idx) => {
															const n = idx + 1;
															const isDone = n < order.step || (order.step === 4 && n === 4);
															const isActive = n === order.step && order.step < 4;
															return (
																<div
																	key={lbl}
																	className={clsx("fm-step", isDone && "is-done", isActive && "is-active")}
																>
																	<div className="fm-step-bar" />
																	<span className="fm-step-lbl">{lbl}</span>
																</div>
															);
														})}
													</div>
												)}
											</div>
										))}
									</div>
								</div>

								{/* Paquetes recomendados para su ciudad */}
								{recommendedPackages.length > 0 && (
									<div className="fm-card">
										<div className="fm-sec-head">
											<div>
												<h2 className="fm-sec-title">Paquetes recomendados en {cityName}</h2>
												<p style={{ fontSize: 12.5, color: "#64748b", margin: "2px 0 0" }}>
													Cambia tu ciudad en el encabezado para ver otros laboratorios disponibles
												</p>
											</div>
											<Link href={packagesUrl} className="fm-btn-lime" style={{ padding: "8px 15px", fontSize: 12.5 }}>
												Ver todos <ArrowIcon />
											</Link>
										</div>

										<div className="fm-pkg-grid">
											{recommendedPackages.map((pkg) => (
												<div key={pkg.id} className="fm-pkg-card">
													<div>
														<div className="fm-pkg-top">
															<LabBrandLogo
																brand={pkg.brand}
																logoUrl={pkg.brandLogoUrl}
																label={pkg.brandLabel}
																size="sm"
															/>
															{pkg.discountPercent > 0 && (
																<span className="fm-tag fm-tag--ok">-{pkg.discountPercent}%</span>
															)}
														</div>
														<div className="fm-pkg-name">{pkg.name}</div>
														{pkg.description && <div className="fm-pkg-desc">{pkg.description}</div>}
													</div>
													<div>
														<div className="fm-pkg-price-row">
															<span className="fm-pkg-price">{formatMoney(pkg.famedicPrice)}</span>
															{pkg.publicPrice > pkg.famedicPrice && (
																<span className="fm-pkg-public">{formatMoney(pkg.publicPrice)}</span>
															)}
														</div>
														<div className="fm-pkg-actions">
															<Link
																href={pkg.buyUrl || packagesUrl}
																className="fm-btn-navy"
																style={{ flex: 1, fontSize: 12, padding: "8px 10px" }}
															>
																Ver paquete
															</Link>
															<Link
																href={packagesUrl}
																className="fm-btn-outline"
																style={{ fontSize: 12, padding: "8px 10px" }}
															>
																Comparar
															</Link>
														</div>
													</div>
												</div>
											))}
										</div>
									</div>
								)}
							</div>

							{/* Columna derecha */}
							<div className="fm-portal-col">
								{/* Tarjeta de ahorro real (solo si savingsSummary > 0) o resumen real de compras */}
								<div className="fm-card fm-card--navy">
									{savingsSummary && savingsSummary.amount > 0 ? (
										<>
											<div style={{ fontSize: 12.5, fontWeight: 600, color: "#dceef9" }}>
												Tu ahorro acumulado en Famedic
											</div>
											<div className="fm-navy-val">{formatMoney(savingsSummary.amount)}</div>
											<div className="fm-navy-sub">Ahorrado {savingsSummary.periodLabel}</div>
										</>
									) : (
										<>
											<div style={{ fontSize: 12.5, fontWeight: 600, color: "#dceef9" }}>
												Resumen de tus compras (12 meses)
											</div>
											<div className="fm-navy-val">
												{formatMoney(userStats?.financialSummary?.totalLast12Months || 0)}
											</div>
											<div className="fm-navy-sub">Total registrado en estudios de laboratorio</div>
										</>
									)}
									<div className="fm-navy-stats">
										<div>
											<div className="fm-navy-stat-lbl">Compras (12 meses)</div>
											<div className="fm-navy-stat-val">
												{formatMoney(userStats?.financialSummary?.totalLast12Months || 0)}
											</div>
										</div>
										<div>
											<div className="fm-navy-stat-lbl">Facturas CFDI</div>
											<div className="fm-navy-stat-val">{userStats?.invoicesCount || 0}</div>
										</div>
									</div>
								</div>

								{/* Mi familia y pacientes frecuentes */}
								<div className="fm-card">
									<div className="fm-sec-head" style={{ marginBottom: 10 }}>
										<h2 className="fm-sec-title" style={{ fontSize: 15.5 }}>Mi familia y pacientes</h2>
										<Link
											href={medicalSubscription?.active ? "/family" : "/contacts"}
											className="fm-sec-link"
										>
											Gestionar
										</Link>
									</div>
									{familyMembers.length > 0 ? (
										<div className="fm-fam-list">
											{familyMembers.map((person) => (
												<Link key={person.id} href={person.href} className="fm-fam-row">
													<span className="fm-fam-av">{person.initials}</span>
													<div style={{ flex: 1, minWidth: 0 }}>
														<div className="fm-fam-name">{person.name}</div>
														<div className="fm-fam-role">{person.role}</div>
													</div>
													<span className="fm-sec-link" style={{ fontSize: 12 }}>Ver →</span>
												</Link>
											))}
										</div>
									) : (
										<div style={{ fontSize: 13, color: "#64748b" }}>
											Registra a tus pacientes frecuentes para agilizar tus próximas órdenes de laboratorio.
											<div style={{ marginTop: 10 }}>
												<Link href="/contacts" className="fm-btn-soft">Agregar paciente</Link>
											</div>
										</div>
									)}
								</div>

								{/* Invita a tus amigos (solo si existe invitationUrl real) + Soporte */}
								<div className="fm-card fm-card--soft">
									{invitationUrl && (
										<>
											<div style={{ fontSize: 14.5, fontWeight: 700, color: "#1f1b4d" }}>
												Invita a tus amigos y familia
											</div>
											<p style={{ fontSize: 12, color: "#64748b", margin: "4px 0 12px" }}>
												Comparte tu enlace personal para que también accedan a precios preferenciales.
											</p>
											<div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
												<button
													type="button"
													onClick={handleCopyInvite}
													className="fm-btn-navy"
													style={{ flex: 1, fontSize: 12, padding: "8px 12px" }}
												>
													{copiedInvite ? "¡Enlace copiado!" : "Copiar enlace"}
												</button>
												<a
													href={whatsappHref}
													target="_blank"
													rel="noopener noreferrer"
													className="fm-btn-outline"
													style={{ fontSize: 12, padding: "8px 12px" }}
												>
													WhatsApp
												</a>
											</div>
										</>
									)}
									<div
										style={{
											marginTop: invitationUrl ? 14 : 0,
											paddingTop: invitationUrl ? 12 : 0,
											borderTop: invitationUrl ? "1px solid #e3eaf2" : "none",
											display: "flex",
											alignItems: "center",
											justifyContent: "space-between",
											gap: 8,
											fontSize: 12,
										}}
									>
										<span style={{ color: "#64748b" }}>¿Necesitas ayuda?</span>
										<Link href="/user/support" style={{ fontWeight: 700, color: "#1f1b4d", textDecoration: "none" }}>
											81 2860 1893 · Soporte
										</Link>
									</div>
								</div>
							</div>
						</section>
					</>
				)}

				{/* Franja inferior: Educación en Salud + Comunidad y Configuración de cuenta */}
				<section className="fm-bottom-grid">
					<div className="fm-card">
						<div className="fm-sec-head" style={{ marginBottom: 12 }}>
							<h2 className="fm-sec-title" style={{ fontSize: 15.5 }}>
								Para ti hoy · Educación en Salud y Comunidad
							</h2>
							<Link href="/educacion-en-salud" className="fm-sec-link">Explorar →</Link>
						</div>
						<div className="fm-editorial-grid">
							{editorialHighlights?.article ? (
								<Link href={editorialHighlights.article.url} className="fm-editorial-card">
									<span className="fm-tag fm-tag--blue" style={{ width: "fit-content", fontSize: 10.5 }}>
										Educación en Salud
									</span>
									<div className="fm-editorial-title">{editorialHighlights.article.title}</div>
									<div className="fm-editorial-meta">
										{editorialHighlights.article.publishedAt || "Artículo reciente"}
									</div>
								</Link>
							) : (
								<Link href="/educacion-en-salud" className="fm-editorial-card">
									<span className="fm-tag fm-tag--blue" style={{ width: "fit-content", fontSize: 10.5 }}>
										Educación en Salud
									</span>
									<div className="fm-editorial-title">Artículos y guías médicas para tu bienestar</div>
									<div className="fm-editorial-meta">Ver publicaciones →</div>
								</Link>
							)}

							{editorialHighlights?.event ? (
								<Link href={editorialHighlights.event.url} className="fm-editorial-card">
									<span className="fm-tag fm-tag--ok" style={{ width: "fit-content", fontSize: 10.5 }}>
										Comunidad{editorialHighlights.event.city ? ` · ${editorialHighlights.event.city}` : ""}
									</span>
									<div className="fm-editorial-title">{editorialHighlights.event.title}</div>
									<div className="fm-editorial-meta">
										{editorialHighlights.event.dateLabel || "Evento de la comunidad"}
										{editorialHighlights.event.isFree ? " · Entrada libre" : ""}
									</div>
								</Link>
							) : (
								<Link href="/comunidad" className="fm-editorial-card">
									<span className="fm-tag fm-tag--ok" style={{ width: "fit-content", fontSize: 10.5 }}>
										Comunidad Famedic
									</span>
									<div className="fm-editorial-title">Eventos, talleres y videos de salud preventiva</div>
									<div className="fm-editorial-meta">Explorar comunidad →</div>
								</Link>
							)}
						</div>
					</div>

					<div className="fm-card">
						<div className="fm-sec-head" style={{ marginBottom: 12 }}>
							<h2 className="fm-sec-title" style={{ fontSize: 15.5 }}>Configuración de tu cuenta</h2>
							<Link href="/user" className="fm-sec-link">Mi cuenta →</Link>
						</div>
						<div className="fm-acct-grid">
							<Link href="/tax-profiles" className="fm-acct-pill">
								<strong>Perfiles fiscales</strong>
								<span>{userStats?.taxProfilesCount || 0} RFC guardado(s)</span>
							</Link>
							<Link href="/payment-methods" className="fm-acct-pill">
								<strong>Métodos de pago</strong>
								<span>{userStats?.paymentMethodsCount || 0} tarjeta(s) activa(s)</span>
							</Link>
							<Link href="/addresses" className="fm-acct-pill">
								<strong>Direcciones</strong>
								<span>{userStats?.addressesCount || 0} registrada(s)</span>
							</Link>
							<Link href="/laboratory-purchases" className="fm-acct-pill">
								<strong>Pedidos y CFDI</strong>
								<span>{userStats?.invoicesCount || 0} factura(s) emitida(s)</span>
							</Link>
						</div>
					</div>
				</section>
			</div>

			{/* Barra inferior móvil con rutas reales */}
			<nav className="fm-mob-bottom-nav" aria-label="Navegación móvil">
				<Link href="/home" className="fm-mob-tab is-active" aria-current="page">
					<span className="fm-mob-tab-ico" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" /><polyline points="9 22 9 12 15 12 15 22" /></svg>
					</span>
					<span>Inicio</span>
				</Link>
				<Link href={packagesUrl} className="fm-mob-tab">
					<span className="fm-mob-tab-ico" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M16.5 9.4 7.5 4.2" /><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" /></svg>
					</span>
					<span>Paquetes</span>
				</Link>
				<Link href="/laboratory-purchases" className="fm-mob-tab">
					<span className="fm-mob-tab-ico" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><polyline points="14 2 14 8 20 8" /><line x1="9" y1="13" x2="15" y2="13" /></svg>
					</span>
					<span>Pedidos</span>
				</Link>
				<Link href={medicalSubscription?.active ? "/family" : "/contacts"} className="fm-mob-tab">
					<span className="fm-mob-tab-ico" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M23 21v-2a4 4 0 0 0-3-3.87" /></svg>
					</span>
					<span>Familia</span>
				</Link>
				<Link href="/user" className="fm-mob-tab">
					<span className="fm-mob-tab-ico" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><circle cx="12" cy="8" r="4" /><path d="M5 20c1.5-3.5 4.2-5 7-5s5.5 1.5 7 5" /></svg>
					</span>
					<span>Cuenta</span>
				</Link>
			</nav>
		</PublicSiteShell>
	);
}
