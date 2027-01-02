import { useEffect, useMemo, useState } from "react";
import { Link, usePage } from "@inertiajs/react";
import BasicInfoForm from "@/Pages/Account/BasicInfoForm";
import ContactInfoForm from "@/Pages/Account/ContactInfoForm";
import UpdatePasswordForm from "@/Pages/Account/UpdatePasswordForm";
import PreferredCitySetting from "@/Pages/Account/PreferredCitySetting";
import PublicSiteShell from "@/Components/Home/PublicSiteShell";
import { Tab, TabGroup, TabList, TabPanel, TabPanels } from "@/Components/Catalyst/tabs";
import clsx from "clsx";
import "../../css/member-home.css";
import "../../css/account-redesign.css";

const TABS = [
	{ id: "datos-personales", label: "Información básica" },
	{ id: "contacto", label: "Contacto" },
	{ id: "seguridad", label: "Contraseña" },
];

function tabIndexFor(value) {
	if (value === "contacto") return 1;
	if (value === "seguridad" || value === "contrasena") return 2;
	if (value === "datos-personales" || value === "basica") return 0;

	return null;
}

function tabFromLocation() {
	if (typeof window === "undefined") return 0;

	if (window.location.hash) {
		const fromHash = tabIndexFor(window.location.hash.replace("#", ""));
		if (fromHash !== null) return fromHash;
	}

	const fromQuery = tabIndexFor(
		new URLSearchParams(window.location.search).get("tab"),
	);

	return fromQuery ?? 0;
}

function tabFromErrors(errors) {
	if (!errors) return null;

	if (errors.email || errors.phone || errors.phone_country) return 1;

	if (
		errors.current_password ||
		errors.password ||
		errors.password_confirmation
	) {
		return 2;
	}

	if (
		errors.name ||
		errors.paternal_lastname ||
		errors.maternal_lastname ||
		errors.birth_date ||
		errors.gender
	) {
		return 0;
	}

	return null;
}

function filled(value) {
	return value !== null && value !== undefined && String(value).trim() !== "";
}

function initials(user) {
	const parts = [user?.name, user?.paternal_lastname].filter(Boolean);
	const letters = parts.map((part) => part.trim().charAt(0)).join("");

	return (letters || "U").toUpperCase().slice(0, 2);
}

function memberSince(value) {
	if (!value) return null;
	const date = new Date(String(value).replace(" ", "T"));
	if (Number.isNaN(date.getTime())) return null;
	const formatted = new Intl.DateTimeFormat("es-MX", {
		month: "long",
		year: "numeric",
	}).format(date);

	return formatted.charAt(0).toUpperCase() + formatted.slice(1);
}

function countLabel(count, singular, plural) {
	const total = Number(count) || 0;

	return total === 0 ? "Sin registrar" : `${total} ${total === 1 ? singular : plural}`;
}

/** Completitud del perfil calculada solo con datos reales del usuario. */
function profileCompleteness(user, mustVerifyEmail, mustVerifyPhone) {
	const items = [
		{ key: "name", label: "Nombre", ok: filled(user?.name), tab: 0 },
		{ key: "paternal_lastname", label: "Apellido paterno", ok: filled(user?.paternal_lastname), tab: 0 },
		{ key: "maternal_lastname", label: "Apellido materno", ok: filled(user?.maternal_lastname), tab: 0 },
		{ key: "birth_date", label: "Fecha de nacimiento", ok: filled(user?.birth_date) || filled(user?.birth_date_string), tab: 0 },
		{ key: "gender", label: "Sexo", ok: filled(user?.gender), tab: 0 },
		{ key: "email", label: "Correo verificado", ok: filled(user?.email) && !mustVerifyEmail, tab: 1 },
		{ key: "phone", label: "Teléfono verificado", ok: filled(user?.phone) && !mustVerifyPhone, tab: 1 },
	];
	const done = items.filter((item) => item.ok).length;

	return {
		items,
		done,
		total: items.length,
		percent: Math.round((done / items.length) * 100),
		missing: items.filter((item) => !item.ok),
	};
}

function CompletenessRing({ percent }) {
	const radius = 34;
	const circumference = 2 * Math.PI * radius;
	const offset = circumference * (1 - percent / 100);

	return (
		<div className="fm-acct-ring" role="img" aria-label={`Perfil completo al ${percent}%`}>
			<svg viewBox="0 0 80 80" width="80" height="80" aria-hidden="true">
				<circle cx="40" cy="40" r={radius} fill="none" stroke="#E3EAF2" strokeWidth="7" />
				<circle
					cx="40"
					cy="40"
					r={radius}
					fill="none"
					stroke={percent === 100 ? "#C4EC12" : "#2A9BD8"}
					strokeWidth="7"
					strokeLinecap="round"
					strokeDasharray={circumference}
					strokeDashoffset={offset}
					transform="rotate(-90 40 40)"
				/>
			</svg>
			<span className="fm-acct-ring-value">{percent}%</span>
		</div>
	);
}

const NAV_GROUPS = [
	{ title: "Mi cuenta", labels: ["Mi cuenta"] },
	{ title: "Compras", labels: ["Mis pedidos", "Compras pendientes"] },
	{ title: "Pagos y facturación", labels: ["Mis métodos de pago", "Mis perfiles fiscales", "Mis direcciones"] },
	{ title: "Personas", labels: ["Mi familia", "Mis pacientes frecuentes", "Invita a tus amigos"] },
	{ title: "Ayuda", labels: ["Soporte", "Administración"] },
];

function groupNavigation(links) {
	const used = new Set();
	const groups = NAV_GROUPS.map((group) => {
		const items = group.labels
			.map((label) => links.find((link) => link.label === label))
			.filter(Boolean);
		items.forEach((item) => used.add(item.label));

		return { title: group.title, items };
	}).filter((group) => group.items.length > 0);

	const rest = links.filter((link) => !used.has(link.label));
	if (rest.length) groups.push({ title: "Más", items: rest });

	return groups;
}

function MemberBottomNav({ packagesUrl, familyHref }) {
	return (
		<nav className="fm-mob-bottom-nav" aria-label="Navegación móvil">
			<Link href="/home" className="fm-mob-tab">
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
			<Link href={familyHref} className="fm-mob-tab">
				<span className="fm-mob-tab-ico" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M23 21v-2a4 4 0 0 0-3-3.87" /></svg>
				</span>
				<span>Familia</span>
			</Link>
			<Link href="/user" className="fm-mob-tab is-active" aria-current="page">
				<span className="fm-mob-tab-ico" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><circle cx="12" cy="8" r="4" /><path d="M5 20c1.5-3.5 4.2-5 7-5s5.5 1.5 7 5" /></svg>
				</span>
				<span>Cuenta</span>
			</Link>
		</nav>
	);
}

function Chevron() {
	return (
		<svg className="fm-acct-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
			<polyline points="9 18 15 12 9 6" />
		</svg>
	);
}

export default function Account() {
	const {
		errors,
		auth,
		mustVerifyEmail,
		mustVerifyPhone,
		accountOverview,
		pendingPurchasesSummary,
		medicalAttentionSubscriptionIsActive,
		userNavigation = [],
		homeShell = {},
	} = usePage().props;

	const [selectedIndex, setSelectedIndex] = useState(tabFromLocation);

	useEffect(() => {
		const sync = () => setSelectedIndex(tabFromLocation());
		window.addEventListener("hashchange", sync);

		return () => window.removeEventListener("hashchange", sync);
	}, []);

	useEffect(() => {
		const fromErrors = tabFromErrors(errors);
		if (fromErrors !== null) {
			setSelectedIndex(fromErrors);
			document.getElementById("fm-acct-forms")?.scrollIntoView({ behavior: "smooth", block: "start" });
		}
	}, [errors]);

	const selectTab = (index) => {
		setSelectedIndex(index);
		const url = `${window.location.pathname}${window.location.search}#${TABS[index].id}`;
		window.history.replaceState(null, "", url);
	};

	const goToTab = (index) => {
		selectTab(index);
		document.getElementById("fm-acct-forms")?.scrollIntoView({ behavior: "smooth", block: "start" });
	};

	const user = auth?.user || {};
	const overview = {
		addresses: 0,
		payment_methods: 0,
		tax_profiles: 0,
		contacts: 0,
		orders: 0,
		...accountOverview,
	};
	const pendingPurchases = Number(pendingPurchasesSummary?.total ?? 0);
	const since = memberSince(user?.created_at);
	const phone = filled(user?.phone) ? user.phone : user?.full_phone || "";
	const completeness = useMemo(
		() => profileCompleteness(user, mustVerifyEmail, mustVerifyPhone),
		[user, mustVerifyEmail, mustVerifyPhone],
	);
	const groups = useMemo(() => groupNavigation(userNavigation), [userNavigation]);

	const sections = [
		{
			title: "Compras",
			cards: [
				{ label: "Mis pedidos", detail: countLabel(overview.orders, "pedido", "pedidos"), href: route("laboratory-purchases.index") },
				{
					label: "Compras pendientes",
					detail: pendingPurchases > 0 ? `${pendingPurchases} por terminar` : "Nada pendiente",
					href: route("user.purchases.index"),
					attention: pendingPurchases > 0,
				},
			],
		},
		{
			title: "Pagos, facturación y envíos",
			cards: [
				{ label: "Mis métodos de pago", detail: countLabel(overview.payment_methods, "método guardado", "métodos guardados"), href: route("payment-methods.index") },
				{ label: "Mis perfiles fiscales", detail: countLabel(overview.tax_profiles, "perfil fiscal", "perfiles fiscales"), href: route("tax-profiles.index") },
				{ label: "Mis direcciones", detail: countLabel(overview.addresses, "dirección", "direcciones"), href: route("addresses.index") },
			],
		},
		{
			title: "Personas y ayuda",
			cards: [
				{ label: "Mis pacientes frecuentes", detail: countLabel(overview.contacts, "paciente", "pacientes"), href: route("contacts.index") },
				...(medicalAttentionSubscriptionIsActive
					? [{ label: "Mi familia", detail: "Administra a tu familia", href: route("family.index") }]
					: []),
				{ label: "Invita a tus amigos", detail: "Comparte tu invitación", href: route("user.invitations") },
				{ label: "Soporte", detail: "¿Necesitas ayuda? Escríbenos", href: route("user.support") },
			],
		},
	];

	return (
		<PublicSiteShell
			title="Mi cuenta"
			homeShell={homeShell}
			activeMatch="/user"
			rootClassName="fm-account-page"
		>
			<div className="fm-acct-wrap">
				<div className="fm-acct-layout">
					<aside className="fm-acct-side" aria-label="Secciones de tu cuenta">
						{groups.map((group) => (
							<div key={group.title} className="fm-acct-side-group">
								<div className="fm-acct-side-title">{group.title}</div>
								{group.items.map((item) =>
									item.label === "Mi cuenta" ? (
										<div key={item.label}>
											<span className="fm-acct-side-link is-current" aria-current="page">
												{item.label}
											</span>
											<div className="fm-acct-side-sub">
												{TABS.map((tab, index) => (
													<button
														key={tab.id}
														type="button"
														className={clsx("fm-acct-side-sublink", selectedIndex === index && "is-current")}
														onClick={() => goToTab(index)}
													>
														{tab.label}
													</button>
												))}
											</div>
										</div>
									) : (
										<Link key={item.label} href={item.url} className="fm-acct-side-link">
											{item.label}
										</Link>
									),
								)}
							</div>
						))}
						<Link href={route("logout")} method="post" as="button" className="fm-acct-side-logout">
							Cerrar sesión
						</Link>
					</aside>

					<div className="fm-acct-main">
						<header className="fm-acct-profile">
							<div className="fm-acct-avatar" aria-hidden="true">{initials(user)}</div>
							<div className="fm-acct-profile-info">
								<p className="fm-acct-eyebrow">Mi cuenta</p>
								<h1 className="fm-acct-name">{user.full_name || "Tu perfil"}</h1>
								<p className="fm-acct-meta">
									<span>{user.email}</span>
									{phone && <span>{phone}</span>}
									{since && <span>Miembro desde {since}</span>}
								</p>
								<div className="fm-acct-pills">
									<span className={clsx("fm-acct-pill", mustVerifyEmail ? "is-warn" : "is-ok")}>
										{mustVerifyEmail ? "Correo sin verificar" : "Correo verificado"}
									</span>
									<span className={clsx("fm-acct-pill", mustVerifyPhone ? "is-warn" : "is-ok")}>
										{mustVerifyPhone ? "Teléfono sin verificar" : "Teléfono verificado"}
									</span>
								</div>
							</div>
							<div className="fm-acct-complete">
								<CompletenessRing percent={completeness.percent} />
								<div className="fm-acct-complete-text">
									<strong>Perfil {completeness.percent === 100 ? "completo" : "al " + completeness.percent + "%"}</strong>
									<span>{completeness.done} de {completeness.total} datos</span>
									{completeness.missing.length > 0 && (
										<button
											type="button"
											className="fm-acct-complete-link"
											onClick={() => goToTab(completeness.missing[0].tab)}
										>
											Completar: {completeness.missing[0].label.toLowerCase()} →
										</button>
									)}
								</div>
							</div>
						</header>

						<section id="fm-acct-forms" className="fm-acct-section" aria-labelledby="fm-acct-forms-title">
							<div className="fm-acct-section-head">
								<h2 id="fm-acct-forms-title">Datos de tu cuenta</h2>
								<p>Actualiza tu información personal, de contacto y tu contraseña.</p>
							</div>
							<TabGroup selectedIndex={selectedIndex} onChange={selectTab}>
								<TabList className="fm-acct-tabs">
									{TABS.map((tab) => (
										<Tab key={tab.id} dusk={`accountTab-${tab.id}`} className="fm-acct-tab">
											{(selected) => (
												<span className={clsx("fm-acct-tab-label", selected && "is-selected")}>
													{tab.label}
												</span>
											)}
										</Tab>
									))}
								</TabList>

								<TabPanels className="fm-acct-panels">
									{[BasicInfoForm, ContactInfoForm, UpdatePasswordForm].map((Form, index) => (
										<TabPanel key={TABS[index].id} unmount={false} className="fm-acct-panel">
											<Form />
										</TabPanel>
									))}
								</TabPanels>
							</TabGroup>
						</section>

						<PreferredCitySetting />

						{sections.map((section) => (
							<section key={section.title} className="fm-acct-section" aria-label={section.title}>
								<div className="fm-acct-section-head">
									<h2>{section.title}</h2>
								</div>
								<div className="fm-acct-cards">
									{section.cards.map((card) => (
										<Link key={card.label} href={card.href} className={clsx("fm-acct-card", card.attention && "is-attention")}>
											<span className="fm-acct-card-text">
												<strong>{card.label}</strong>
												<span>{card.detail}</span>
											</span>
											<Chevron />
										</Link>
									))}
								</div>
							</section>
						))}
					</div>
				</div>
			</div>

			<MemberBottomNav
				packagesUrl="/paquetes"
				familyHref={medicalAttentionSubscriptionIsActive ? "/family" : "/contacts"}
			/>
		</PublicSiteShell>
	);
}
