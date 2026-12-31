import { useRef, useState } from "react";
import { Link } from "@inertiajs/react";
import { EyeIcon } from "@heroicons/react/20/solid";
import PublicSiteShell from "@/Components/Home/PublicSiteShell";
import { FramerArrowIcon } from "@/Components/Home/SiteHeader";
import BlockRenderer from "@/Components/Blog/BlockRenderer";
import ArticleAnalyticsTracker from "@/Components/HealthEducation/ArticleAnalyticsTracker";
import ArticleCommunity from "@/Components/HealthEducation/ArticleCommunity";
import HealthIcon from "@/Components/HealthEducation/HealthIcon";
import {
	ArticleMeta,
	Breadcrumbs,
	Leaf,
	NavyCtaCard,
	NewsletterBlock,
	QuickSearchModal,
	SearchBar,
	TopicGrid,
	TopicPill,
} from "@/Components/HealthEducation/Parts";
import "../../../css/blog-redesign.css";

export default function HealthEducationShow({ article, related = [], topics = [], home, homeShell = {}, preview, meta_title, meta_description, community }) {
	const articleRef = useRef(null);
	const hasOwnCta = (article.blocks || []).some((block) => block.type === "cta");

	return (
		<PublicSiteShell
			title={meta_title}
			seo={{
				title: meta_title || article.title,
				description: meta_description || article.excerpt || "",
				image: article.cover?.url,
				type: "article",
			}}
			homeShell={homeShell}
			activeMatch="/educacion-en-salud"
			rootClassName="fm-blog-root"
		>
			<div className="fm-blog-container">
				{preview && (
					<div role="status" className="mb-6 flex flex-col gap-2 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between">
						<span className="inline-flex items-center gap-2 font-semibold">
							<EyeIcon className="size-4" aria-hidden="true" />
							Vista previa · {preview.status_label}. Esta página no es pública ni se indexa.
						</span>
						<a href={preview.edit_url} className="font-semibold underline">
							Volver al editor
						</a>
					</div>
				)}

				<Breadcrumbs
					items={[
						{ label: "Educación en Salud", href: route("blog.index") },
						...(article.category ? [{ label: article.category.name, href: article.category.url }] : []),
						{ label: article.title },
					]}
				/>

				<div className="mt-6 grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem] xl:gap-10 xl:grid-cols-[minmax(0,1fr)_22rem]">
					<article ref={articleRef} className="min-w-0 space-y-7">
						<div className="rounded-[28px] border border-[#E3EAF2] bg-white p-6 shadow-[0_10px_32px_rgba(31,27,77,0.05)] sm:p-9 space-y-7">
							<header className="space-y-4">
								<TopicPill category={article.category} />
								<h1 className="font-poppins text-3xl font-extrabold leading-tight tracking-tight text-[#1F1B4D] sm:text-[2.55rem]">
									{article.title}
								</h1>
								{article.excerpt && <p className="text-base leading-relaxed text-[#575C70] sm:text-lg">{article.excerpt}</p>}
								<div className="flex flex-wrap items-center justify-between gap-4 border-t border-[#E3EAF2] pt-4">
									<div className="flex flex-wrap items-center gap-x-5 gap-y-1">
										<ArticleMeta article={article} className="text-sm" />
										{article.author && (
											<span className="text-sm text-[#6B7288]">
												Por{" "}
												{article.author.url ? (
													<Link href={article.author.url} rel="author" className="font-semibold text-[#1F1B4D] hover:text-[#2A9BD8] hover:underline">
														{article.author.name}
													</Link>
												) : (
													<span className="font-semibold text-[#1F1B4D]">{article.author.name}</span>
												)}
											</span>
										)}
									</div>
									<ShareRow share={article.share} />
								</div>
							</header>

							{article.cover && (
								<div className="relative">
									<Leaf className="-left-3 top-6 z-10 hidden h-20 w-16 -rotate-12 from-[#2A9BD8] to-[#1F1B4D] sm:block sm:-left-5 sm:h-24 sm:w-20" />
									<Leaf className="-right-2 bottom-5 z-10 hidden h-20 w-16 rotate-12 from-[#2A9BD8] to-[#DCEEF9] sm:block sm:-right-4" />
									<img
										src={article.cover.url}
										alt={article.cover.alt || ""}
										width={article.cover.width || undefined}
										height={article.cover.height || undefined}
										className="relative aspect-[16/8] h-auto w-full rounded-[24px] bg-[#EAF5FC] object-cover shadow-[0_14px_36px_rgba(31,27,77,0.12)]"
										fetchpriority="high"
									/>
								</div>
							)}

							<BlockRenderer blocks={article.blocks} />
						</div>

						<ArticleCommunity articleSlug={article.slug} community={community} preview={Boolean(preview)} />

						{!hasOwnCta && home?.article_cta_href && (
							<BottomCta title={home.article_cta_title} text={home.article_cta_text} button={home.article_cta_button} href={home.article_cta_href} />
						)}

						<NewsletterBlock home={home} source="health_education_article" articleId={article.id} variant="compact" />
					</article>

					<aside className="space-y-7" aria-label="Contenido relacionado">
						<SearchBar placeholder="Buscar artículos..." action={route("blog.articles")} size="sm" topics={topics} />

						{related.length > 0 && (
							<section aria-labelledby="related-title" className="space-y-3">
								<h2 id="related-title" className="font-poppins text-xl font-bold text-[#1F1B4D]">
									Artículos relacionados
								</h2>
								<ul className="space-y-3">
									{related.map((item) => (
										<li key={item.id}>
											<RelatedCard article={item} />
										</li>
									))}
								</ul>
							</section>
						)}

						<NavyCtaCard
							title={home.sidebar_cta_title}
							text={home.sidebar_cta_text}
							button={home.sidebar_cta_button}
							href={route("blog.topics")}
							illustration={article.category?.icon === "brain" ? "brain" : "clipboard"}
							ctaPosition="sidebar_cta"
							className="min-h-[13rem]"
						/>

						{topics.length > 0 && (
							<section aria-labelledby="topics-side-title" className="space-y-3">
								<h2 id="topics-side-title" className="font-poppins text-xl font-bold text-[#1F1B4D]">
									{home.topics_title}
								</h2>
								<TopicGrid topics={topics.slice(0, 6)} compact currentSlug={article.category?.slug} />
							</section>
						)}
					</aside>
				</div>
			</div>
			<ArticleAnalyticsTracker articleSlug={article.slug} preview={Boolean(preview)} articleRef={articleRef} />
			<QuickSearchModal topics={topics} placeholder={home?.search_placeholder} />
		</PublicSiteShell>
	);
}

function RelatedCard({ article }) {
	return (
		<Link
			href={article.url}
			data-blog-cta-position="related_article"
			data-blog-cta-label={article.title}
			className="group flex gap-3 rounded-[20px] border border-[#E3EAF2] bg-white p-2.5 shadow-[0_6px_20px_rgba(31,27,77,0.04)] transition hover:-translate-y-0.5 hover:border-[#CBDCEB] hover:shadow-[0_10px_28px_rgba(31,27,77,0.09)]"
		>
			{article.cover ? (
				<img src={article.cover.url} alt="" loading="lazy" className="h-20 w-24 shrink-0 rounded-2xl object-cover" />
			) : (
				<div className="h-20 w-24 shrink-0 rounded-2xl bg-[#EAF5FC]" aria-hidden="true" />
			)}
			<div className="min-w-0 space-y-1.5 py-0.5">
				{article.category && <TopicPill category={{ ...article.category, url: null }} className="!px-2 !py-0.5 !text-[11px]" />}
				<p className="line-clamp-2 text-sm font-semibold leading-snug text-[#1F1B4D] group-hover:text-[#2A9BD8]">{article.title}</p>
				{article.reading_minutes ? (
					<p className="inline-flex items-center gap-1 text-[11px] text-[#6B7288]">
						<HealthIcon name="clock" className="size-3.5 text-[#2A9BD8]" />
						{article.reading_minutes} min de lectura
					</p>
				) : null}
			</div>
		</Link>
	);
}

export function BottomCta({ title, text, button, href, icon = "calendar" }) {
	return (
		<div className="not-prose flex flex-col gap-4 rounded-[24px] border border-[#E3EAF2] bg-gradient-to-r from-[#1F1B4D] to-[#262362] p-6 text-white shadow-[0_12px_30px_rgba(31,27,77,0.14)] sm:flex-row sm:items-center sm:justify-between sm:p-7">
			<div className="flex items-center gap-4">
				<span className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white/12 text-[#C4EC12]">
					<HealthIcon name={icon} className="size-6" />
				</span>
				<div>
					<p className="font-poppins text-lg font-bold text-white">{title}</p>
					{text && <p className="text-sm text-[#DCEEF9]/90">{text}</p>}
				</div>
			</div>
			<Link href={href} data-blog-cta-position="article_cta" data-blog-cta-label={button || title} className="fm-blog-btn-lime w-fit shrink-0">
				<span>{button}</span>
				<FramerArrowIcon className="h-3.5 w-4" />
			</Link>
		</div>
	);
}

function ShareRow({ share }) {
	const [copied, setCopied] = useState(false);
	if (!share) return null;

	const copy = async () => {
		try {
			await navigator.clipboard.writeText(share.url);
			setCopied(true);
			setTimeout(() => setCopied(false), 2000);
		} catch {
			window.prompt("Copia el enlace:", share.url);
		}
	};

	const circle = "flex size-9 items-center justify-center rounded-full border border-[#E3EAF2] bg-[#F2F7FB] text-[#1F1B4D] transition hover:border-[#2A9BD8] hover:bg-[#DCEEF9] hover:text-[#1F1B4D]";

	return (
		<div className="flex items-center gap-2 text-sm text-[#6B7288]">
			<span>Compartir:</span>
			<a href={share.whatsapp_url} target="_blank" rel="noopener noreferrer" className={circle + " hover:!border-emerald-500 hover:!text-emerald-600"} aria-label="Compartir en WhatsApp">
				<svg viewBox="0 0 24 24" className="size-4" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.08 1.75-.72 2-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35M12.04 21.5h-.01a9.4 9.4 0 0 1-4.8-1.31l-.34-.2-3.57.94.95-3.48-.22-.36a9.43 9.43 0 1 1 8 4.41m8.02-17.45A11.33 11.33 0 0 0 12.04.72 11.36 11.36 0 0 0 2.2 17.74L.6 23.5l5.9-1.55a11.32 11.32 0 0 0 5.43 1.38h.01A11.36 11.36 0 0 0 20.06 4.05"/></svg>
			</a>
			<a href={share.facebook_url} target="_blank" rel="noopener noreferrer" className={circle} aria-label="Compartir en Facebook">
				<svg viewBox="0 0 24 24" className="size-4" fill="currentColor" aria-hidden="true"><path d="M13.5 21v-7.5h2.5l.4-3h-2.9V8.6c0-.87.24-1.46 1.49-1.46h1.6V4.46A21 21 0 0 0 14.27 4.3c-2.3 0-3.87 1.4-3.87 3.97v2.23H7.8v3h2.6V21z"/></svg>
			</a>
			<a href={share.x_url} target="_blank" rel="noopener noreferrer" className={circle} aria-label="Compartir en X">
				<svg viewBox="0 0 24 24" className="size-3.5" fill="currentColor" aria-hidden="true"><path d="M18.24 2.25h3.31l-7.23 8.26 8.5 11.24h-6.66l-5.21-6.82-5.97 6.82H1.67l7.73-8.84L1.25 2.25h6.83l4.71 6.23zm-1.16 17.52h1.83L7.08 4.13H5.12z"/></svg>
			</a>
			<button type="button" onClick={copy} className={circle} aria-label="Copiar enlace">
				<HealthIcon name="link" className="size-4" />
			</button>
			<span role="status" aria-live="polite" className="text-xs text-emerald-600">
				{copied ? "¡Copiado!" : ""}
			</span>
		</div>
	);
}
