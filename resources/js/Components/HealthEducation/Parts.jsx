import { useState } from "react";
import { Link, useForm, usePage } from "@inertiajs/react";
import clsx from "clsx";
import HealthIcon, { topicColor } from "./HealthIcon";
import { SmartSearchBar, QuickSearchModal, openQuickSearchModal } from "./SmartSearch";
import { FramerArrowIcon } from "@/Components/Home/SiteHeader";

export { QuickSearchModal, openQuickSearchModal };

export const BLUE = "#2A9BD8";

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
		<p className={clsx("flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-[#6B7288]", className)}>
			{article.published_at && (
				<span className="inline-flex items-center gap-1.5">
					<HealthIcon name="calendar" className="size-4 text-[#2A9BD8]" />
					<time dateTime={article.published_at}>{article.published_short || article.published_label}</time>
				</span>
			)}
			{article.reading_minutes ? (
				<span className="inline-flex items-center gap-1.5">
					<HealthIcon name="clock" className="size-4 text-[#2A9BD8]" />
					{article.reading_minutes} min de lectura
				</span>
			) : null}
		</p>
	);
}

export function HealthArticleCard({ article, headingLevel = 3 }) {
	const Heading = "h" + headingLevel;

	return (
		<article className="fm-blog-card group relative flex h-full flex-col overflow-hidden">
			{article.cover ? (
				<img
					src={article.cover.url}
					alt={article.cover.alt || ""}
					width={800}
					height={450}
					loading="lazy"
					decoding="async"
					className="aspect-[16/9] w-full bg-[#EAF5FC] object-cover transition duration-300 group-hover:scale-[1.02]"
				/>
			) : (
				<div className="flex aspect-[16/9] w-full items-center justify-center bg-gradient-to-br from-[#EAF5FC] to-[#DCEEF9]" aria-hidden="true">
					<HealthIcon name="heart-pulse" className="size-10 text-[#2A9BD8]/60" />
				</div>
			)}
			<div className="flex flex-1 flex-col gap-3 p-5 sm:p-6">
				<div>
					<TopicPill category={article.category} />
				</div>
				<Heading className="font-poppins text-lg font-semibold leading-snug text-[#1F1B4D] transition group-hover:text-[#2A9BD8]">
					<Link href={article.url} className="focus:outline-none focus-visible:underline">
						<span className="absolute inset-0" aria-hidden="true" />
						{article.title}
					</Link>
				</Heading>
				<ArticleMeta article={article} className="mt-auto pt-1" />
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
				"group flex flex-col items-center justify-center gap-2.5 rounded-[22px] border text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2A9BD8]",
				compact ? "p-3" : "p-4 sm:p-5",
				active
					? "border-[#1F1B4D] bg-[#1F1B4D] text-white shadow-[0_10px_24px_rgba(31,27,77,0.16)]"
					: "border-[#E3EAF2] bg-white hover:-translate-y-0.5 hover:border-[#2A9BD8]/40 hover:bg-[#EAF5FC]/45 hover:shadow-[0_10px_24px_rgba(31,27,77,0.08)]",
			)}
		>
			<HealthIcon
				name={topic.icon}
				className={clsx(compact ? "size-7" : "size-9", active ? "text-[#C4EC12]" : color.icon)}
				strokeWidth={1.6}
			/>
			<span className={clsx("font-medium leading-tight", compact ? "text-xs" : "text-sm", active ? "text-white" : "text-[#1F1B4D]")}>
				{topic.name}
			</span>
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
			<h2 id={id} className="font-poppins text-2xl font-bold tracking-tight text-[#1F1B4D] sm:text-[1.85rem]">
				{title}
			</h2>
			{linkHref && (
				<Link
					href={linkHref}
					className="fm-blog-btn-soft !px-4 !py-2 !text-xs sm:!text-sm"
				>
					<span>{linkLabel}</span>
					<FramerArrowIcon className="h-3.5 w-4" />
				</Link>
			)}
		</div>
	);
}

/** Tarjeta azul marino con ilustración (CTA) alineada con el Home. */
export function NavyCtaCard({ title, text, button, href, illustration = "clipboard", className = "", ctaPosition }) {
	return (
		<div
			className={clsx(
				"relative flex flex-col justify-between gap-5 overflow-hidden rounded-[24px] bg-gradient-to-br from-[#1F1B4D] via-[#24215E] to-[#1A2D63] p-6 text-white shadow-[0_14px_34px_rgba(31,27,77,0.18)]",
				className,
			)}
		>
			<div className="relative z-10 space-y-2">
				<p className="font-poppins text-xl font-bold leading-snug sm:text-2xl">{title}</p>
				{text && <p className="max-w-[16rem] text-sm text-[#DCEEF9]/90">{text}</p>}
			</div>
			{href && (
				<Link
					href={href}
					data-blog-cta-position={ctaPosition || undefined}
					data-blog-cta-label={button || title}
					className="fm-blog-btn-lime relative z-10 w-fit"
				>
					<span>{button}</span>
					<FramerArrowIcon className="h-3.5 w-4" />
				</Link>
			)}
			<div className="pointer-events-none absolute -bottom-10 -right-10 size-40 rounded-full bg-[#2A9BD8]/30 blur-sm" aria-hidden="true" />
			<div className="pointer-events-none absolute bottom-4 right-4 flex size-24 rotate-6 items-center justify-center rounded-2xl bg-white/95 shadow-xl" aria-hidden="true">
				<HealthIcon name={illustration} className="size-12 text-[#2A9BD8]" strokeWidth={1.5} />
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
			className={clsx("pointer-events-none absolute rounded-[0_60%_0_60%] bg-gradient-to-br from-[#2A9BD8] to-[#1F1B4D] opacity-80", className)}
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
		"h-12 w-full rounded-2xl border bg-white px-4 text-sm text-[#1F1B4D] placeholder:text-[#6B7288] shadow-[0_2px_8px_rgba(31,27,77,0.03)] transition focus:border-[#2A9BD8] focus:outline-none focus:ring-2 focus:ring-[#2A9BD8]/20";

	let content;

	if (isSubscribed) {
		content = (
			<div className="w-full">
				<div className="flex items-start gap-3 rounded-[20px] bg-white p-4 shadow-sm ring-1 ring-emerald-200/80">
					<span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600" aria-hidden="true">
						<HealthIcon name="shield-check" className="size-5" strokeWidth={2} />
					</span>
					<div className="min-w-0 space-y-1">
						<p className="font-poppins text-sm font-semibold text-emerald-700 sm:text-base">Ya estás suscrito al boletín</p>
						{viewer.email && (
							<p className="truncate text-sm text-[#575C70]">
								Te enviamos las novedades a <span className="font-medium text-[#1F1B4D]">{viewer.email}</span>
							</p>
						)}
						{viewer.unsubscribe_url && (
							<a href={viewer.unsubscribe_url} className="inline-block text-xs font-medium text-[#6B7288] underline-offset-2 hover:text-[#2A9BD8] hover:underline">
								Administrar / cancelar suscripción
							</a>
						)}
					</div>
				</div>
			</div>
		);
	} else if (isAuthenticated) {
		content = (
			<div className="w-full">
				<form onSubmit={submit} noValidate className="space-y-3 rounded-[20px] border border-[#E3EAF2] bg-white p-4 shadow-sm sm:p-5">
					<div className="flex items-start gap-3">
						<span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#DCEEF9] text-[#1F1B4D]" aria-hidden="true">
							<HealthIcon name="person" className="size-5" strokeWidth={1.8} />
						</span>
						<p className="text-sm text-[#575C70]">
							<span className="font-semibold text-[#1F1B4D]">{firstName ? "Hola, " + firstName : "Hola"}</span>
							{viewer.email ? (
								<>
									{" "}
									— te enviaremos novedades a <span className="break-all font-medium text-[#1F1B4D]">{viewer.email}</span>
								</>
							) : null}
						</p>
					</div>
					<button
						type="submit"
						disabled={form.processing}
						className="fm-blog-btn-lime h-12 w-full disabled:opacity-60 sm:w-auto"
					>
						<HealthIcon name="mail" className="size-4" />
						{form.processing ? "Suscribiendo…" : "Suscribirme en 1 clic"}
					</button>
					<p className="text-xs text-[#6B7288]">Usaremos el nombre y correo de tu cuenta Famedic. Puedes darte de baja cuando quieras.</p>
				</form>
				<p id={msgId} role="status" aria-live="polite" className="mt-2 min-h-5 px-1 text-sm">
					{error ? <span className="text-red-600">{error}</span> : null}
				</p>
			</div>
		);
	} else if (success) {
		content = (
			<div className="w-full" role="status" aria-live="polite">
				<div className="flex items-start gap-3 rounded-[20px] bg-white p-4 shadow-sm ring-1 ring-emerald-200/80">
					<span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600" aria-hidden="true">
						<HealthIcon name="shield-check" className="size-5" strokeWidth={2} />
					</span>
					<div className="space-y-1">
						<p className="font-poppins text-sm font-semibold text-emerald-700 sm:text-base">¡Gracias por suscribirte!</p>
						<p className="text-sm text-[#575C70]">{success}</p>
					</div>
				</div>
			</div>
		);
	} else {
		content = (
			<form onSubmit={submit} noValidate className="w-full">
				<div className="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
					<label>
						No llenar
						<input type="text" name="website" tabIndex={-1} autoComplete="off" value={form.data.website} onChange={(e) => form.setData("website", e.target.value)} />
					</label>
				</div>
				<div className="space-y-3">
					<div className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
						<div className="min-w-0">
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
								className={clsx(inputClass, nameError ? "border-red-400" : "border-[#E3EAF2]")}
							/>
						</div>
						<div className="min-w-0">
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
								className={clsx(inputClass, emailError ? "border-red-400" : "border-[#E3EAF2]")}
							/>
						</div>
					</div>
					<button
						type="submit"
						disabled={form.processing}
						className="fm-blog-btn-lime h-12 w-full disabled:opacity-60"
					>
						<span>{form.processing ? "Enviando…" : "Suscribirme al boletín"}</span>
						<FramerArrowIcon className="h-3.5 w-4" />
					</button>
				</div>
				<p id={msgId} role="status" aria-live="polite" className="mt-2.5 min-h-5 px-1 text-sm">
					{error ? (
						<span className="text-red-600">{error}</span>
					) : (
						<span className="text-xs text-[#6B7288]">Escribe tu nombre y correo para recibir consejos de salud. Puedes darte de baja cuando quieras.</span>
					)}
				</p>
			</form>
		);
	}

	return (
		<section
			aria-labelledby={"newsletter-title-" + variant}
			className={clsx(
				"relative rounded-[24px] border border-[#E3EAF2] bg-gradient-to-r from-[#DCEEF9]/70 via-[#EAF5FC] to-white p-6 shadow-[0_8px_28px_rgba(31,27,77,0.04)] sm:p-8",
				isWide ? "grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:items-center lg:gap-8" : "space-y-5",
			)}
		>
			<div className="flex items-start gap-4">
				<span className="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-[#1F1B4D] text-[#C4EC12] shadow-sm">
					<HealthIcon name="mail" className="size-7" />
				</span>
				<div className="space-y-1">
					<h2 id={"newsletter-title-" + variant} className="font-poppins text-xl font-bold text-[#1F1B4D] sm:text-2xl">
						{home.newsletter_title}
					</h2>
					<p className="text-sm leading-relaxed text-[#575C70]">{home.newsletter_text}</p>
				</div>
			</div>
			{content}
		</section>
	);
}

export function Breadcrumbs({ items = [], dark = false }) {
	return (
		<nav aria-label="Ruta de navegación" className={clsx("text-xs sm:text-sm", dark ? "text-[#DCEEF9]/80" : "text-[#6B7288]")}>
			<ol className="flex flex-wrap items-center gap-2">
				<li>
					<Link
						href={route("blog.index")}
						className={clsx("inline-flex items-center transition", dark ? "hover:text-[#C4EC12]" : "hover:text-[#2A9BD8]")}
						aria-label="Educación en Salud"
					>
						<HealthIcon name="home" className="size-4" />
					</Link>
				</li>
				{items.map((item, index) => (
					<li key={index} className="flex items-center gap-2">
						<span aria-hidden="true" className={dark ? "text-[#DCEEF9]/50" : "text-[#94A3B8]"}>/</span>
						{item.href ? (
							<Link
								href={item.href}
								className={clsx("transition", dark ? "hover:text-[#C4EC12]" : "hover:text-[#2A9BD8]")}
							>
								{item.label}
							</Link>
						) : (
							<span className={clsx("font-medium", dark ? "text-white" : "text-[#1F1B4D]")}>{item.label}</span>
						)}
					</li>
				))}
			</ol>
		</nav>
	);
}
