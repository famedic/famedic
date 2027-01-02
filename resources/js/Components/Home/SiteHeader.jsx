import "../../../css/member-home.css";
import { Link, router, usePage } from "@inertiajs/react";
import { useEffect, useMemo, useRef, useState } from "react";
import clsx from "clsx";
import { SmartLink } from "@/Components/Home/FramerHomeSections";
import CityHeaderPill, { PinIcon, GpsIcon } from "@/Components/Home/CityHeaderPill";
import CityFirstVisitBanner from "@/Components/Home/CityFirstVisitBanner";
import { useCity } from "@/Contexts/CityContext";

export function FramerArrowIcon({ className = "" }) {
	return (
		<svg
			xmlns="http://www.w3.org/2000/svg"
			viewBox="330 350 432 340"
			width="24"
			height="19"
			className={className}
			aria-hidden="true"
		>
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

function getInitials(user) {
	if (!user) return "FM";
	const parts = String(user.full_name || user.name || "U").trim().split(/\s+/);
	const first = parts[0]?.[0] || "U";
	const second = parts[1]?.[0] || "";
	return (first + second).toUpperCase();
}

function getShortName(user) {
	if (!user) return "Mi Cuenta";
	const first = String(user.name || user.full_name || "Mi Cuenta").trim().split(/\s+/)[0];
	return first.length > 12 ? first.slice(0, 12) + "…" : first;
}

export default function SiteHeader({
	header = {},
	user = null,
	variant = "floating",
	activeMatch = null,
	onCityChanged = null,
}) {
	const pageProps = usePage().props || {};
	const userNavigation = Array.isArray(pageProps.userNavigation) ? pageProps.userNavigation : [];
	const laboratoryCarts = pageProps.laboratoryCarts || {};
	const onlinePharmacyCart = Array.isArray(pageProps.onlinePharmacyCart) ? pageProps.onlinePharmacyCart : [];
	const inAppNotificationFeed = pageProps.inAppNotificationFeed || null;
	const pendingPurchasesSummary = pageProps.pendingPurchasesSummary || { total: 0, items: 0 };

	const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
	const [accountMenuOpen, setAccountMenuOpen] = useState(false);
	const [mobileCityOpen, setMobileCityOpen] = useState(false);
	const {
		selectedCity,
		selectedCityObj,
		cities: cityOptions,
		selectCity,
		clearCity,
		detectLocation,
		geoStatus,
	} = useCity();

	const handleMobileCityPick = (slug) => {
		selectCity(slug);
		setMobileCityOpen(false);
		setMobileMenuOpen(false);
		if (typeof onCityChanged === "function") onCityChanged(slug);
	};
	const accountRef = useRef(null);

	useEffect(() => {
		const onKey = (e) => {
			if (e.key === "Escape") {
				setMobileMenuOpen(false);
				setAccountMenuOpen(false);
			}
		};
		const onClickOutside = (e) => {
			if (accountRef.current && !accountRef.current.contains(e.target)) {
				setAccountMenuOpen(false);
			}
		};
		window.addEventListener("keydown", onKey);
		document.addEventListener("mousedown", onClickOutside);
		return () => {
			window.removeEventListener("keydown", onKey);
			document.removeEventListener("mousedown", onClickOutside);
		};
	}, []);

	const cartCount = useMemo(() => {
		const labCount = Object.values(laboratoryCarts).reduce(
			(sum, items) => sum + (Array.isArray(items) ? items.length : 0),
			0
		);
		return labCount + onlinePharmacyCart.length;
	}, [laboratoryCarts, onlinePharmacyCart]);

	const unreadNotifications = useMemo(() => {
		if (typeof inAppNotificationFeed?.unread_count === "number") return inAppNotificationFeed.unread_count;
		if (typeof inAppNotificationFeed?.unreadCount === "number") return inAppNotificationFeed.unreadCount;
		return Number(user?.unread_lab_notifications_count || 0);
	}, [inAppNotificationFeed, user]);

	const navLinks = Array.isArray(header.nav_links) ? header.nav_links : [];
	const accountHref = user ? header.account_url || "/home" : header.login_url || "/login";
	const accountLabel = user ? header.account_label || "Mi Cuenta" : header.login_label || "Inicia Sesión";

	const isLinkActive = (item, idx) => {
		if (activeMatch) {
			const url = String(item?.url || "");
			return url === activeMatch || url.startsWith(activeMatch + "/");
		}
		return idx === 0;
	};

	const isBar = variant === "bar";
	const cartHref = pendingPurchasesSummary?.total > 0 ? "/user/purchases" : "/user/purchases";

	const navContent = (
		<>
			<nav
				id="inicio"
				className={clsx("fm-nav", isBar && "fm-nav--bar")}
				data-framer-name="Navegación"
				aria-label="Navegación principal"
			>
				<Link href={user ? "/home" : header.logo_url || "/"} className="fm-nav-logo">
					<img
						src={header.logo_image || "/images/home-redesign/logo-famedic.svg"}
						alt={header.brand_name || "Famedic"}
						width={146}
						height={50}
					/>
				</Link>

				<div className="fm-nav-links">
					{navLinks.map((item, idx) => {
						const active = isLinkActive(item, idx);
						return (
							<SmartLink
								key={idx}
								href={item.url || "#"}
								aria-current={active ? "page" : undefined}
								className={clsx("fm-nav-link", active && "is-active")}
							>
								{item.label}
							</SmartLink>
						);
					})}
				</div>

				<div className="fm-nav-actions">
					<CityHeaderPill onCityChanged={onCityChanged} />
					<CityFirstVisitBanner variant="floating" />

					{user ? (
						<>
							<Link
								href={cartHref}
								className="fm-nav-icon-btn"
								aria-label={cartCount > 0 ? `Compras pendientes (${cartCount})` : "Compras pendientes"}
								title="Compras pendientes y carrito"
							>
								<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
									<circle cx="9" cy="21" r="1" />
									<circle cx="20" cy="21" r="1" />
									<path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6" />
								</svg>
								{cartCount > 0 && <span className="fm-nav-icon-badge">{cartCount}</span>}
							</Link>

							<Link
								href="/laboratory-purchases"
								className="fm-nav-icon-btn"
								aria-label={unreadNotifications > 0 ? `Notificaciones (${unreadNotifications} sin leer)` : "Notificaciones y resultados"}
								title="Notificaciones y resultados"
							>
								<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
									<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
									<path d="M13.73 21a2 2 0 0 1-3.46 0" />
								</svg>
								{unreadNotifications > 0 && (
									<span className="fm-nav-icon-badge">{unreadNotifications}</span>
								)}
							</Link>

							<div className="fm-account-wrap" ref={accountRef}>
								<button
									type="button"
									className="fm-account-pill"
									aria-expanded={accountMenuOpen}
									aria-haspopup="menu"
									onClick={() => setAccountMenuOpen((v) => !v)}
								>
									<span className="fm-account-avatar">{getInitials(user)}</span>
									<span className="fm-account-name">{getShortName(user)}</span>
									<span className="fm-account-chev" aria-hidden="true">▾</span>
								</button>

								{accountMenuOpen && (
									<div className="fm-account-dropdown" role="menu">
										<div className="fm-account-dd-head">
											<div className="fm-account-dd-name">{user.full_name || user.name}</div>
											<div className="fm-account-dd-email">{user.email}</div>
										</div>
										<div className="fm-account-dd-list">
											<Link
												href="/home"
												className={clsx("fm-account-dd-item", activeMatch === "/home" && "is-current")}
												role="menuitem"
												onClick={() => setAccountMenuOpen(false)}
											>
												Mi Inicio
											</Link>
											{userNavigation.map((item) => (
												<Link
													key={item.label}
													href={item.url}
													className={clsx("fm-account-dd-item", item.current && "is-current")}
													role="menuitem"
													onClick={() => setAccountMenuOpen(false)}
												>
													{item.label}
												</Link>
											))}
										</div>
										<div className="fm-account-dd-foot">
											<button
												type="button"
												className="fm-account-dd-logout"
												role="menuitem"
												onClick={() => {
													setAccountMenuOpen(false);
													router.post("/logout");
												}}
											>
												Cerrar sesión
											</button>
										</div>
									</div>
								)}
							</div>
						</>
					) : (
						<SmartLink
							href={accountHref}
							className="fm-nav-login"
							aria-label={accountLabel}
						>
							<span className="fm-nav-login-label">{accountLabel}</span>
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
					)}

					<button
						type="button"
						className="fm-nav-toggle"
						aria-label={mobileMenuOpen ? "Cerrar menú" : "Abrir menú"}
						aria-expanded={mobileMenuOpen}
						aria-controls="fm-mobile-menu"
						onClick={() => setMobileMenuOpen((v) => !v)}
					>
						<svg
							width="22"
							height="22"
							viewBox="0 0 24 24"
							fill="none"
							stroke="currentColor"
							strokeWidth="2.2"
							strokeLinecap="round"
							strokeLinejoin="round"
							aria-hidden="true"
						>
							{mobileMenuOpen ? (
								<path d="M6 18L18 6M6 6l12 12" />
							) : (
								<path d="M4 6h16M4 12h16M4 18h16" />
							)}
						</svg>
					</button>
				</div>
			</nav>

			{mobileMenuOpen && (
				<>
					<div
						className="fm-mobile-backdrop"
						onClick={() => setMobileMenuOpen(false)}
						aria-hidden="true"
					/>
					<div
						id="fm-mobile-menu"
						className={clsx("fm-mobile-menu", isBar && "fm-mobile-menu--bar")}
						role="dialog"
						aria-label="Menú de navegación"
					>
						{cityOptions.length > 0 && (
							<div className={clsx("fm-mobile-city", !selectedCityObj && "is-empty")} data-testid="mobile-menu-city">
								<button
									type="button"
									className="fm-mobile-city-toggle"
									aria-expanded={mobileCityOpen}
									onClick={() => setMobileCityOpen((v) => !v)}
								>
									<span className="fm-mobile-city-icon" aria-hidden="true">
										<PinIcon size={17} />
									</span>
									<span className="fm-mobile-city-text">
										<span className="fm-mobile-city-label">Tu ciudad</span>
										<strong className="fm-mobile-city-value">
											{selectedCityObj ? selectedCityObj.shortName : "Elige tu ciudad"}
										</strong>
									</span>
									<span className="fm-mobile-city-action">{selectedCityObj ? "Cambiar" : "Elegir"}</span>
									<span className={clsx("fm-mobile-city-caret", mobileCityOpen && "is-open")} aria-hidden="true">▾</span>
								</button>
								{mobileCityOpen && (
									<div className="fm-mobile-city-panel">
										<div className="fm-mobile-city-zones">
											{cityOptions.map((city) => (
												<button
													key={city.slug}
													type="button"
													className={clsx("fm-mobile-city-zone", city.slug === selectedCity && "is-active")}
													aria-pressed={city.slug === selectedCity}
													onClick={() => handleMobileCityPick(city.slug)}
												>
													{city.shortName}
													{city.slug === selectedCity ? " ✓" : ""}
												</button>
											))}
										</div>
										<div className="fm-mobile-city-links">
											<button
												type="button"
												className="fm-mobile-city-gps"
												disabled={geoStatus === "loading"}
												onClick={() =>
													detectLocation((found) => {
														setMobileCityOpen(false);
														setMobileMenuOpen(false);
														if (typeof onCityChanged === "function") onCityChanged(found.slug);
													})
												}
											>
												<GpsIcon size={14} />
												<span>{geoStatus === "loading" ? "Detectando..." : "Usar mi ubicación"}</span>
											</button>
											{selectedCityObj && (
												<button
													type="button"
													className="fm-mobile-city-all"
													onClick={() => {
														clearCity();
														setMobileCityOpen(false);
														setMobileMenuOpen(false);
														if (typeof onCityChanged === "function") onCityChanged(null);
													}}
												>
													Ver todo México
												</button>
											)}
										</div>
									</div>
								)}
							</div>
						)}
						{user && (
							<Link
								href="/home"
								className={clsx("fm-mobile-link", activeMatch === "/home" && "is-active")}
								onClick={() => setMobileMenuOpen(false)}
							>
								Mi Inicio
							</Link>
						)}
						{navLinks.map((item, idx) => {
							const active = isLinkActive(item, idx);
							return (
								<SmartLink
									key={idx}
									href={item.url || "#"}
									aria-current={active ? "page" : undefined}
									className={clsx("fm-mobile-link", active && "is-active")}
									onClick={() => setMobileMenuOpen(false)}
								>
									{item.label}
								</SmartLink>
							);
						})}
						<SmartLink href="/paquetes" className="fm-mobile-link" onClick={() => setMobileMenuOpen(false)}>
							Paquetes y Comparador
						</SmartLink>
						{user && userNavigation.length > 0 && (
							<div className="fm-mobile-account-section">
								<div className="fm-mobile-account-title">Mi cuenta</div>
								{userNavigation.map((item) => (
									<Link
										key={item.label}
										href={item.url}
										className="fm-mobile-link fm-mobile-link--sub"
										onClick={() => setMobileMenuOpen(false)}
									>
										{item.label}
									</Link>
								))}
							</div>
						)}
						<div className="fm-mobile-menu-footer">
							{user ? (
								<button
									type="button"
									className="fm-mobile-logout"
									onClick={() => {
										setMobileMenuOpen(false);
										router.post("/logout");
									}}
								>
									Cerrar sesión
								</button>
							) : (
								<SmartLink
									href={accountHref}
									className="fm-mobile-login"
									onClick={() => setMobileMenuOpen(false)}
								>
									{accountLabel}
								</SmartLink>
							)}
						</div>
					</div>
				</>
			)}
		</>
	);

	if (isBar) {
		return <header className="fm-page-header">{navContent}</header>;
	}

	return navContent;
}
