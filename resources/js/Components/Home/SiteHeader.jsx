import { Link } from "@inertiajs/react";
import { useEffect, useState } from "react";
import clsx from "clsx";
import { SmartLink } from "@/Components/Home/FramerHomeSections";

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

export default function SiteHeader({
	header = {},
	user = null,
	variant = "floating",
	activeMatch = null,
}) {
	const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

	useEffect(() => {
		if (!mobileMenuOpen) return undefined;
		const onKey = (e) => {
			if (e.key === "Escape") setMobileMenuOpen(false);
		};
		window.addEventListener("keydown", onKey);
		return () => window.removeEventListener("keydown", onKey);
	}, [mobileMenuOpen]);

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

	const navContent = (
		<>
			<nav
				id="inicio"
				className={clsx("fm-nav", isBar && "fm-nav--bar")}
				data-framer-name="Navegación"
				aria-label="Navegación principal"
			>
				<Link href={header.logo_url || "/"} className="fm-nav-logo">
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
						<div className="fm-mobile-menu-footer">
							<SmartLink
								href={accountHref}
								className="fm-mobile-login"
								onClick={() => setMobileMenuOpen(false)}
							>
								{accountLabel}
							</SmartLink>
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
