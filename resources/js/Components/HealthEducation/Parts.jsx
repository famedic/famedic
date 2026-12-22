import { useState } from "react";
import { Link, useForm, usePage } from "@inertiajs/react";
import clsx from "clsx";
import HealthIcon, { topicColor } from "./HealthIcon";
import { SmartSearchBar, QuickSearchModal, openQuickSearchModal } from "./SmartSearch";

export { QuickSearchModal, openQuickSearchModal };

export const BLUE = "#1D6FE0";

export function TopicPill({ category, className = "" }) {
	if (!category) return null;
	const classes = clsx(
		"inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold",
		topicColor(category.color).pill,
		className,
	);

	return category.url ? (
		<Link href={category.url} className={clsx(classes, "relative z-10 hover:opacity-80")}>
			{category.name}
		</Link>
	) : (
		<span className={classes}>{category.name}</span>
	);
}

export function ArticleMeta({ article, className = "" }) {
	return (
		<p className={clsx("flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-slate-500", className)}>
			{article.published_at && (
				<span className="inline-flex items-center gap-1.5">
					<HealthIcon name="calendar" className="size-4" />
					<time dateTime={article.published_at}>{article.published_short || article.published_label}</time>
				</span>
			)}
			{article.reading_minutes ? (
				<span className="inline-flex items-center gap-1.5">
					<HealthIcon name="clock" className="size-4" />
					{article.reading_minutes} min de lectura
				</span>
			) : null}
		</p>
	);
}

export function HealthArticleCard({ article, headingLevel = 3 }) {
	const Heading = "h" + headingLevel;

	return (
		<article className="group relative flex h-full flex-col overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-[0_8px_30px_rgba(15,60,130,0.08)] transition hover:-translate-y-0.5 hover:shadow-[0_14px_40px_rgba(15,60,130,0.14)]">
			{article.cover ? (
				<img
					src={article.cover.url}
					alt={article.cover.alt || ""}
					width={800}
					height={450}
					loading="lazy"
					decoding="async"
					className="aspect-[16/9] w-full bg-slate-100 object-cover"
				/>
			) : (
				<div className="flex aspect-[16/9] w-full items-center justify-center bg-gradient-to-br from-blue-50 to-sky-100" aria-hidden="true">
					<HealthIcon name="heart-pulse" className="size-10 text-blue-300" />
				</div>
			)}
			<div className="flex flex-1 flex-col gap-3 p-5">
				<div>
					<TopicPill category={article.category} />
				</div>
				<Heading className="font-poppins text-lg font-semibold leading-snug text-[#0B1F4B]">
					<Link href={article.url} className="focus:outline-none focus-visible:underline">
						<span className="absolute inset-0" aria-hidden="true" />
						{article.title}
					</Link>
				</Heading>
				<ArticleMeta article={article} className="mt-auto" />
			</div>
		</article>
	);
}

export function TopicCard({ topic, compact = false, active = false }) {
	const color = topicColor(topic.color);

	return (
		<Link
			href={topic.url}
			aria-current={active ? "page" : undefined}
			className={clsx(
				"group flex flex-col items-center justify-center gap-2 rounded-2xl border text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#1D6FE0]",
				compact ? "p-3" : "p-4 sm:p-5",
				active
					? "border-[#1D6FE0] bg-blue-50 shadow-sm"
					: "border-blue-100/70 bg-[#F3F7FE] hover:-translate-y-0.5 hover:border-blue-200 hover:bg-white hover:shadow-md",
			)}
		>
			<HealthIcon name={topic.icon} className={clsx(compact ? "size-7" : "size-9", color.icon)} strokeWidth={1.6} />
			<span className={clsx("font-medium leading-tight text-[#0B1F4B]", compact ? "text-xs" : "text-sm")}>{topic.name}</span>
		</Link>
	);
}

export function TopicGrid({ topics = [], compact = false, currentSlug = null }) {
	if (!topics.length) return null;

	return (
		<div
			className={clsx(
				"grid gap-3",
				compact ? "grid-cols-3" : "grid-cols-2 sm:grid-cols-4 lg:grid-cols-7",
			)}
		>
			{topics.map((topic) => (
				<TopicCard key={topic.id} topic={topic} compact={compact} active={topic.slug === currentSlug} />
			))}
		</div>
	);
}

export function SectionHeader({ id, title, linkHref, linkLabel }) {
	return (
		<div className="flex flex-wrap items-end justify-between gap-3">
			<h2 id={id} className="font-poppins text-2xl font-bold text-[#0B1F4B] sm:text-[1.7rem]">
				{title}
			</h2>
			{linkHref && (
				<Link href={linkHref} className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#1D6FE0] hover:underline">
					{linkLabel}
					<HealthIcon name="arrow-right" className="size-4" strokeWidth={2} />
				</Link>
			)}
		</div>
	);
}

/** Tarjeta azul marino con ilustración (CTA). */
export function NavyCtaCard({ title, text, button, href, illustration = "clipboard", className = "", ctaPosition }) {
	return (
		<div className={clsx("relative flex flex-col justify-between gap-5 overflow-hidden rounded-2xl bg-gradient-to-br from-[#0B3B8C] to-[#0A2A66] p-6 text-white shadow-lg", className)}>
			<div className="relative z-10 space-y-2">
				<p className="font-poppins text-xl font-bold leading-snug sm:text-2xl">{title}</p>
				{text && <p className="max-w-[16rem] text-sm text-blue-100">{text}</p>}
			</div>
			{href && (
				<Link
					href={href}
					data-blog-cta-position={ctaPosition || undefined}
					data-blog-cta-label={button || title}
					className="relative z-10 inline-flex w-fit items-center gap-2 rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-[#0B1F4B] shadow hover:bg-blue-50"
				>
					{button}
					<HealthIcon name="arrow-right" className="size-4" strokeWidth={2} />
				</Link>
			)}
			<div className="pointer-events-none absolute -bottom-10 -right-10 size-40 rounded-full bg-sky-400/30 blur-sm" aria-hidden="true" />
			<div className="pointer-events-none absolute bottom-4 right-4 flex size-24 rotate-6 items-center justify-center rounded-2xl bg-white/95 shadow-xl" aria-hidden="true">
				<HealthIcon name={illustration} className="size-12 text-[#1D6FE0]" strokeWidth={1.5} />
			</div>
		</div>
	);
}

export function SearchBar(props) {
	return <SmartSearchBar {...props} />;
}

/** Formas decorativas azules tipo "hoja" del hero. */
export function Leaf({ className = "" }) {
	return (
		<div
			aria-hidden="true"
			className={clsx("pointer-events-none absolute rounded-[0_60%_0_60%] bg-gradient-to-br from-[#1D6FE0] to-[#0B4FB8] opacity-90", className)}
		/>
	);
}

export function NewsletterBlock({ home, source = "health_education_home", articleId = null, variant = "wide" }) {
	const { newsletterFlash, newsletterViewer } = usePage().props;
	const viewer = newsletterViewer || { is_authenticated: false, is_subscribed: false };
	const form = useForm({ email: "", name: "", website: "", source, article_id: articleId });
	const [sent, setSent] = useState(false);
	const [justSubscribed, setJustSubscribed] = useState(false);
	const [clientErrors, setClientErrors] = useState({});

	const isWide = variant === "wide";
	const isAuthenticated = Boolean(viewer.is_authenticated);
	const isSubscribed = isAuthenticated && (Boolean(viewer.is_subscribed) || justSubscribed);
	const firstName = (viewer.name || "").trim().split(/\s+/)[0] || "";

	const submit = (e) => {
		e.preventDefault();

		if (!isAuthenticated) {
			const errors = {};
			if (!form.data.name.trim()) errors.name = "Escribe tu nombre.";
			if (!form.data.email.trim()) errors.email = "Escribe tu correo electrónico.";
			else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.data.email.trim())) errors.email = "Escribe un correo electrónico válido.";
			setClientErrors(errors);
			if (Object.keys(errors).length) return;
		}

		form.post(route("blog.newsletter.subscribe"), {
			preserveScroll: true,
			errorBag: "newsletter",
			onSuccess: () => {
				form.reset("email", "name");
				setSent(true);
				if (isAuthenticated) setJustSubscribed(true);
			},
		});
	};

	const nameError = clientErrors.name || form.errors.name;
	const emailError = clientErrors.email || form.errors.email;
	const error = nameError || emailError;
	const success = sent && newsletterFlash?.message;
	const msgId = "newsletter-msg-" + variant;
	const inputClass =
		"min-w-0 flex-1 rounded-full border-0 bg-transparent px-4 py-2.5 text-sm placeholder:text-slate-400 focus:ring-0";

	let content;

	if (isSubscribed) {
		// Usuario con sesión que ya está suscrito.
		content = (
			<div className={clsx("w-full", isWide ? "lg:max-w-md" : "")}>
				<div className="flex items-start gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-emerald-100">
					<span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600" aria-hidden="true">
						<HealthIcon name="shield-check" className="size-5" strokeWidth={2} />
					</span>
					<div className="min-w-0 space-y-1">
						<p className="font-poppins text-sm font-semibold text-emerald-700 sm:text-base">Ya estás suscrito al boletín</p>
						{viewer.email && (
							<p className="truncate text-sm text-slate-600">
								Te enviamos las novedades a <span className="font-medium text-[#0B1F4B]">{viewer.email}</span>
							</p>
						)}
						{viewer.unsubscribe_url && (
							<a href={viewer.unsubscribe_url} className="inline-block text-xs font-medium text-slate-500 underline-offset-2 hover:text-[#1D6FE0] hover:underline">
								Administrar / cancelar suscripción
							</a>
						)}
					</div>
				</div>
			</div>
		);
	} else if (isAuthenticated) {
		// Usuario con sesión que aún no está suscrito: 1 clic.
		content = (
			<div className={clsx("w-full", isWide ? "lg:max-w-md" : "")}>
				<form onSubmit={submit} noValidate className="space-y-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-blue-100">
					<div className="flex items-start gap-3">
						<span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-blue-50 text-[#1D6FE0]" aria-hidden="true">
							<HealthIcon name="person" className="size-5" strokeWidth={1.8} />
						</span>
						<p className="text-sm text-slate-600">
							<span className="font-semibold text-[#0B1F4B]">{firstName ? "Hola, " + firstName : "Hola"}</span>
							{viewer.email ? (
								<>
									{" "}
									— te enviaremos novedades a <span className="break-all font-medium text-[#0B1F4B]">{viewer.email}</span>
								</>
							) : null}
						</p>
					</div>
					<button
						type="submit"
						disabled={form.processing}
						className="inline-flex w-full items-center justify-center gap-2 rounded-full bg-[#1D6FE0] px-6 py-2.5 text-sm font-semibold text-white shadow hover:bg-[#165cc0] disabled:opacity-60 sm:w-auto"
					>
						<HealthIcon name="mail" className="size-4" />
						{form.processing ? "Suscribiendo…" : "Suscribirme en 1 clic"}
					</button>
					<p className="text-xs text-slate-500">Usaremos el nombre y correo de tu cuenta Famedic. Puedes darte de baja cuando quieras.</p>
				</form>
				<p id={msgId} role="status" aria-live="polite" className="mt-2 min-h-5 px-2 text-sm">
					{error ? <span className="text-red-600">{error}</span> : null}
				</p>
			</div>
		);
	} else if (success) {
		// Visitante que acaba de suscribirse.
		content = (
			<div className={clsx("w-full", isWide ? "lg:max-w-md" : "")} role="status" aria-live="polite">
				<div className="flex items-start gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-emerald-100">
					<span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600" aria-hidden="true">
						<HealthIcon name="shield-check" className="size-5" strokeWidth={2} />
					</span>
					<div className="space-y-1">
						<p className="font-poppins text-sm font-semibold text-emerald-700 sm:text-base">¡Gracias por suscribirte!</p>
						<p className="text-sm text-slate-600">{success}</p>
					</div>
				</div>
			</div>
		);
	} else {
		// Visitante sin sesión: nombre + correo.
		content = (
			<form onSubmit={submit} noValidate className={clsx("w-full", isWide ? "lg:max-w-md" : "")}>
				{/* Campo trampa anti-spam: oculto para personas. */}
				<div className="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
					<label>
						No llenar
						<input type="text" name="website" tabIndex={-1} autoComplete="off" value={form.data.website} onChange={(e) => form.setData("website", e.target.value)} />
					</label>
				</div>
				<div className="flex flex-col gap-2 rounded-2xl bg-white p-1.5 shadow-sm ring-1 ring-blue-100 sm:flex-row sm:flex-wrap sm:items-center">
					<div className={clsx("min-w-0", isWide ? "sm:w-36 sm:border-r sm:border-blue-100" : "w-full")}>
						<label htmlFor={"newsletter-name-" + variant} className="sr-only">
							Tu nombre
						</label>
						<input
							id={"newsletter-name-" + variant}
							type="text"
							required
							autoComplete="given-name"
							maxLength={120}
							value={form.data.name}
							onChange={(e) => {
								form.setData("name", e.target.value);
								if (clientErrors.name) setClientErrors((prev) => ({ ...prev, name: undefined }));
							}}
							placeholder="Tu nombre"
							aria-invalid={Boolean(nameError)}
							aria-describedby={msgId}
							className={clsx(inputClass, "w-full")}
						/>
					</div>
					<div className="min-w-0 flex-1">
						<label htmlFor={"newsletter-email-" + variant} className="sr-only">
							Correo electrónico
						</label>
						<input
							id={"newsletter-email-" + variant}
							type="email"
							required
							autoComplete="email"
							value={form.data.email}
							onChange={(e) => {
								form.setData("email", e.target.value);
								if (clientErrors.email) setClientErrors((prev) => ({ ...prev, email: undefined }));
							}}
							placeholder="tu@correo.com"
							aria-invalid={Boolean(emailError)}
							aria-describedby={msgId}
							className={clsx(inputClass, "w-full")}
						/>
					</div>
					<button
						type="submit"
						disabled={form.processing}
						className="rounded-full bg-[#1D6FE0] px-6 py-2.5 text-sm font-semibold text-white shadow hover:bg-[#165cc0] disabled:opacity-60"
					>
						{form.processing ? "Enviando…" : "Suscribirme al boletín"}
					</button>
				</div>
				<p id={msgId} role="status" aria-live="polite" className="mt-2 min-h-5 px-2 text-sm">
					{error ? (
						<span className="text-red-600">{error}</span>
					) : (
						<span className="text-xs text-slate-500">Escribe tu nombre y correo para recibir consejos de salud. Puedes darte de baja cuando quieras.</span>
					)}
				</p>
			</form>
		);
	}

	return (
		<section
			aria-labelledby={"newsletter-title-" + variant}
			className={clsx(
				"relative rounded-2xl border border-blue-100 bg-gradient-to-r from-[#EEF4FF] to-[#F5F9FF] p-6 sm:p-8",
				isWide ? "flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between" : "space-y-4",
			)}
		>
			<div className="flex items-start gap-4">
				<span className="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-white text-[#1D6FE0] shadow-sm">
					<HealthIcon name="mail" className="size-7" />
				</span>
				<div className="space-y-1">
					<h2 id={"newsletter-title-" + variant} className="font-poppins text-xl font-bold text-[#0B1F4B] sm:text-2xl">
						{home.newsletter_title}
					</h2>
					<p className="text-sm text-slate-600">{home.newsletter_text}</p>
				</div>
			</div>
			{content}
		</section>
	);
}

export function Breadcrumbs({ items = [] }) {
	return (
		<nav aria-label="Ruta de navegación" className="text-xs text-slate-500 sm:text-sm">
			<ol className="flex flex-wrap items-center gap-2">
				<li>
					<Link href={route("blog.index")} className="inline-flex items-center hover:text-[#1D6FE0]" aria-label="Educación en Salud">
						<HealthIcon name="home" className="size-4" />
					</Link>
				</li>
				{items.map((item, index) => (
					<li key={index} className="inline-flex items-center gap-2">
						<span aria-hidden="true">›</span>
						{item.href ? (
							<Link href={item.href} className="hover:text-[#1D6FE0]">
								{item.label}
							</Link>
						) : (
							<span aria-current="page" className="text-slate-700">
								{item.label}
							</span>
						)}
					</li>
				))}
			</ol>
		</nav>
	);
}
