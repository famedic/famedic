import { Head, Link, usePage } from "@inertiajs/react";
import { useState } from "react";
import clsx from "clsx";

function isExternal(url) {
	return /^https?:\/\/|^mailto:|^tel:/i.test(url || "");
}

function NavLink({ href = "#", className = "", children, ...props }) {
	if (isExternal(href) || href.startsWith("#")) {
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

export default function CommunityShell({ seo = {}, homeShell = {}, children }) {
	const { auth } = usePage().props;
	const [mobileOpen, setMobileOpen] = useState(false);

	const header = homeShell?.header || {};
	const footer = homeShell?.footer || {};
	const navLinks = header.nav_links || [
		{ label: "Laboratorios", url: "/laboratory-brand-selection" },
		{ label: "Orientación Médica", url: "/medical-attention" },
		{ label: "Farmacia", url: "/online-pharmacy" },
		{ label: "Comunidad", url: "/comunidad" },
		{ label: "Educación en Salud", url: "/educacion-en-salud" },
	];

	const menuLinks = footer.menu_links || navLinks;
	const socialLinks = footer.social_links || [
		{ label: "Instagram", url: "https://www.instagram.com/famedicmx/" },
		{ label: "Facebook", url: "https://www.facebook.com/famedicmx/" },
		{ label: "LinkedIn", url: "https://www.linkedin.com/company/famedic/" },
	];

	const title = seo.title || "Comunidad Famedic";
	const description =
		seo.description ||
		"Eventos, pláticas, videos y redes sociales de la Comunidad Famedic.";

	return (
		<div className="min-h-screen bg-white text-[#1F1B4D] font-['Poppins',sans-serif] flex flex-col">
			<Head title={title}>
				<meta name="description" content={description} />
				<meta property="og:title" content={title} />
				<meta property="og:description" content={description} />
				<meta property="og:type" content="website" />
				{seo.url && <meta property="og:url" content={seo.url} />}
				{seo.image && <meta property="og:image" content={seo.image} />}
			</Head>

			<header className="sticky top-0 z-40 bg-white/95 backdrop-blur border-b border-slate-100">
				<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-4">
					<Link href="/" className="flex items-center shrink-0">
						<img
							src={header.logo_image || "/images/home-redesign/logo-famedic.svg"}
							alt={header.brand_name || "Famedic"}
							className="h-8 sm:h-9 w-auto"
						/>
					</Link>

					<nav
						aria-label="Navegación principal"
						className="hidden lg:flex items-center gap-1 bg-[#F4F7FA] px-2 py-1.5 rounded-full border border-slate-200/70"
					>
						{navLinks.map((item, idx) => {
							const isCommunity =
								item.url === "/comunidad" ||
								String(item.label || "").toLowerCase().includes("comunidad");
							return (
								<NavLink
									key={idx}
									href={isCommunity ? "/comunidad" : item.url}
									className={clsx(
										"px-4 py-1.5 rounded-full text-sm font-medium transition-colors",
										isCommunity
											? "bg-[#1F1B4D] text-white shadow-sm"
											: "text-[#1F1B4D]/80 hover:text-[#1F1B4D] hover:bg-white"
									)}
								>
									{item.label}
								</NavLink>
							);
						})}
					</nav>

					<div className="flex items-center gap-3">
						{auth?.user ? (
							<Link
								href={header.account_url || "/home"}
								className="hidden sm:inline-flex items-center px-5 py-2.5 rounded-full bg-[#1F1B4D] text-white text-sm font-medium hover:bg-[#2a2466] transition-colors"
							>
								{header.account_label || "Mi Cuenta"}
							</Link>
						) : (
							<Link
								href={header.login_url || "/login"}
								className="hidden sm:inline-flex items-center px-5 py-2.5 rounded-full bg-[#1F1B4D] text-white text-sm font-medium hover:bg-[#2a2466] transition-colors"
							>
								{header.login_label || "Inicia Sesión"}
							</Link>
						)}

						<button
							type="button"
							onClick={() => setMobileOpen((v) => !v)}
							className="lg:hidden inline-flex items-center justify-center p-2 rounded-xl text-[#1F1B4D] hover:bg-slate-100"
							aria-label="Abrir menú"
						>
							<svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
								{mobileOpen ? (
									<path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
								) : (
									<path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 6h16M4 12h16M4 18h16" />
								)}
							</svg>
						</button>
					</div>
				</div>

				{mobileOpen && (
					<div className="lg:hidden border-t border-slate-100 bg-white px-4 py-4 space-y-2">
						{navLinks.map((item, idx) => {
							const isCommunity =
								item.url === "/comunidad" ||
								String(item.label || "").toLowerCase().includes("comunidad");
							return (
								<NavLink
									key={idx}
									href={isCommunity ? "/comunidad" : item.url}
									onClick={() => setMobileOpen(false)}
									className={clsx(
										"block px-4 py-2.5 rounded-xl text-sm font-medium",
										isCommunity
											? "bg-[#1F1B4D] text-white"
											: "text-[#1F1B4D] hover:bg-slate-50"
									)}
								>
									{item.label}
								</NavLink>
							);
						})}
						<div className="pt-2 border-t border-slate-100">
							<Link
								href={auth?.user ? header.account_url || "/home" : header.login_url || "/login"}
								className="block w-full text-center px-4 py-2.5 rounded-full bg-[#C4EC12] text-[#1F1B4D] text-sm font-semibold"
							>
								{auth?.user ? header.account_label || "Mi Cuenta" : header.login_label || "Inicia Sesión"}
							</Link>
						</div>
					</div>
				)}
			</header>

			<main className="flex-1">{children}</main>

			<footer className="bg-[#1F1B4D] text-white mt-20">
				<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14">
					<div className="grid grid-cols-1 md:grid-cols-4 gap-10">
						<div className="md:col-span-2 space-y-4">
							<Link href="/" className="inline-block">
								<img
									src={footer.logo_path || "/images/home-redesign/icons/logo-footer.svg"}
									alt="Famedic"
									className="h-9 w-auto"
								/>
							</Link>
							<p className="text-sm text-white/75 max-w-md leading-relaxed">
								{footer.newsletter_description ||
									"Forma parte de nuestra comunidad y descubre eventos, pláticas y descuentos en salud para ti y tu familia."}
							</p>
							<div className="flex flex-wrap gap-3 pt-1">
								<Link
									href="/comunidad/eventos"
									className="inline-flex items-center px-4 py-2 rounded-full bg-[#2A9BD8] text-white text-xs font-semibold hover:bg-[#2388bf] transition-colors"
								>
									Ver eventos
								</Link>
								<Link
									href="/educacion-en-salud"
									className="inline-flex items-center px-4 py-2 rounded-full bg-white/10 text-white text-xs font-medium hover:bg-white/20 transition-colors"
								>
									Educación en Salud
								</Link>
							</div>
						</div>

						<div>
							<h3 className="text-xs font-semibold uppercase tracking-wider text-[#C4EC12] mb-4">
								{footer.menu_heading || "Menú"}
							</h3>
							<ul className="space-y-2.5 text-sm text-white/80">
								{menuLinks.map((item, idx) => (
									<li key={idx}>
										<NavLink href={item.url} className="hover:text-white transition-colors">
											{item.label}
										</NavLink>
									</li>
								))}
							</ul>
						</div>

						<div>
							<h3 className="text-xs font-semibold uppercase tracking-wider text-[#C4EC12] mb-4">
								{footer.social_heading || "Redes Sociales"}
							</h3>
							<ul className="space-y-2.5 text-sm text-white/80">
								{socialLinks.map((item, idx) => (
									<li key={idx}>
										<a
											href={item.url}
											target="_blank"
											rel="noopener noreferrer"
											className="hover:text-white transition-colors"
										>
											{item.label}
										</a>
									</li>
								))}
								{footer.contact_url && (
									<li className="pt-2">
										<a
											href={footer.contact_url}
											className="text-[#2A9BD8] hover:underline font-medium"
										>
											{footer.contact_label || "Contáctanos"}
										</a>
									</li>
								)}
							</ul>
						</div>
					</div>
				</div>
			</footer>
		</div>
	);
}
