import { Link } from "@inertiajs/react";
import { useState } from "react";
import CommunityShell from "@/Components/Community/CommunityShell";
import EventCard from "@/Components/Community/EventCard";
import SocialPostCard from "@/Components/Community/SocialPostCard";
import VideoPlayerModal from "@/Components/Community/VideoPlayerModal";
import { FramerArrowIcon } from "@/Components/Home/SiteHeader";

function isExternal(url) {
	return /^https?:///i.test(url || "");
}

export default function CommunityIndex({
	settings = {},
	upcomingEvents = [],
	pastEvents = [],
	videos = [],
	socialPosts = [],
	counts = {},
	homeShell = {},
	seo = {},
}) {
	const [activeVideo, setActiveVideo] = useState(null);
	const profiles = settings.social_profiles || [];
	const ctaUrl = settings.join_cta_url || "/register";

	const upcomingCount = counts.upcoming ?? upcomingEvents.length;
	const pastCount = counts.past ?? pastEvents.length;
	const videosCount = counts.videos ?? videos.length;

	return (
		<CommunityShell seo={seo} homeShell={homeShell}>
			{/* Hero heredando estética luminosa del Home */}
			<section className="fm-comm-hero">
				<div className="fm-comm-container">
					<div className="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
						<div className="lg:col-span-7 space-y-6">
							<span className="fm-comm-badge">
								<span className="fm-comm-badge-dot" />
								{settings.hero_badge || "Comunidad Famedic"}
							</span>
							<h1 className="text-3xl sm:text-5xl font-semibold leading-[1.1] tracking-[-0.015em] text-[#1F1B4D]">
								{settings.hero_title || "Aprende, participa y cuida tu salud en comunidad."}
							</h1>
							<p className="text-base sm:text-[18px] text-[#1F1B4D]/80 max-w-2xl leading-[1.5]">
								{settings.hero_subtitle ||
									"Eventos presenciales y en línea, pláticas con especialistas, videos educativos y nuestra conversación diaria en redes sociales."}
							</p>

							<div className="flex flex-wrap items-center gap-3 pt-1">
								{isExternal(ctaUrl) ? (
									<a
										href={ctaUrl}
										target="_blank"
										rel="noopener noreferrer"
										className="fm-comm-btn-lime"
									>
										<span>{settings.join_cta_label || "Unirme gratis"}</span>
										<span className="fm-comm-btn-arrow">
											<FramerArrowIcon />
										</span>
									</a>
								) : (
									<Link href={ctaUrl} className="fm-comm-btn-lime">
										<span>{settings.join_cta_label || "Unirme gratis"}</span>
										<span className="fm-comm-btn-arrow">
											<FramerArrowIcon />
										</span>
									</Link>
								)}
								<Link href="/comunidad/eventos" className="fm-comm-btn-outline">
									Explorar eventos
								</Link>
							</div>

							{profiles.length > 0 && (
								<div className="flex flex-wrap items-center gap-2 pt-2">
									<span className="text-xs font-semibold text-[#1F1B4D]/60 mr-1">Síguenos:</span>
									{profiles.map((p, idx) => (
										<a
											key={idx}
											href={p.url}
											target="_blank"
											rel="noopener noreferrer"
											className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-white border border-[#1F1B4D]/10 hover:bg-[#2A9BD8] hover:border-[#2A9BD8] hover:text-white text-xs font-semibold text-[#1F1B4D] transition-colors shadow-sm"
										>
											<span>{p.label}</span>
											{p.handle && <span className="opacity-70">{p.handle}</span>}
										</a>
									))}
								</div>
							)}
						</div>

						{/* Tarjeta destacada derecha */}
						<div className="lg:col-span-5">
							{upcomingEvents[0] ? (
								<Link
									href={upcomingEvents[0].url}
									className="block group fm-comm-card"
								>
									<div className="relative aspect-[16/10] bg-[#F2F7FB] overflow-hidden">
										<img
											src={upcomingEvents[0].cover_image_url || "/images/home-redesign/stack-7.webp"}
											alt={upcomingEvents[0].title}
											className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
										/>
										<span className="absolute top-3 left-3 px-3.5 py-1 rounded-full bg-[#D3F73C] text-[#1F1B4D] text-xs font-semibold shadow-sm">
											Siguiente evento
										</span>
									</div>
									<div className="p-5 sm:p-6 space-y-2">
										<p className="text-xs font-semibold text-[#2A9BD8]">
											{upcomingEvents[0].date_label}
											{upcomingEvents[0].time_label ? " · " + upcomingEvents[0].time_label : ""}
										</p>
										<h2 className="text-lg font-semibold text-[#1F1B4D] leading-snug group-hover:text-[#2A9BD8] transition-colors">
											{upcomingEvents[0].title}
										</h2>
										<p className="text-xs text-[#1F1B4D]/70">{upcomingEvents[0].location_label}</p>
									</div>
								</Link>
							) : (
								<div className="fm-comm-card">
									<img
										src="/images/home-redesign/stack-5.webp"
										alt="Comunidad Famedic"
										className="w-full aspect-[16/10] object-cover"
									/>
									<div className="p-5 sm:p-6">
										<p className="text-sm text-[#1F1B4D] font-medium leading-relaxed">
											Pláticas, talleres y actividades de salud pensadas para ti y tu familia.
										</p>
									</div>
								</div>
							)}
						</div>
					</div>
				</div>
			</section>

			{/* Barra azul de accesos rápidos (misma firma visual que .fm-promo-bar del Home) */}
			<div className="fm-comm-bar-wrap">
				<div className="fm-comm-bar">
					<Link href="/comunidad/eventos?tab=proximos" className="fm-comm-bar-item">
						<span>Próximos eventos</span>
						<span className="fm-comm-bar-count">{upcomingCount}</span>
					</Link>
					<span className="fm-comm-bar-divider" aria-hidden="true" />
					<Link href="/comunidad/eventos?tab=pasados" className="fm-comm-bar-item">
						<span>Eventos pasados</span>
						<span className="fm-comm-bar-count">{pastCount}</span>
					</Link>
					<span className="fm-comm-bar-divider" aria-hidden="true" />
					<Link href="/comunidad/videos" className="fm-comm-bar-item">
						<span>Videos y pláticas</span>
						<span className="fm-comm-bar-count">{videosCount}</span>
					</Link>
				</div>
			</div>

			{/* Próximos eventos */}
			<section className="fm-comm-container pt-14 sm:pt-16">
				<div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
					<div>
						<span className="fm-comm-eyebrow">Agenda abierta</span>
						<h2 className="fm-comm-h2">
							{settings.upcoming_heading || (
								<>
									Próximos <span className="text-[#2A9BD8]">eventos</span>
								</>
							)}
						</h2>
						{settings.upcoming_subtitle && (
							<p className="fm-comm-sub max-w-2xl">{settings.upcoming_subtitle}</p>
						)}
					</div>
					<Link href="/comunidad/eventos?tab=proximos" className="fm-comm-btn-soft shrink-0 self-start sm:self-auto">
						<span>Ver todos ({upcomingCount})</span>
						<span aria-hidden="true">→</span>
					</Link>
				</div>

				{upcomingEvents.length > 0 ? (
					<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
						{upcomingEvents.map((event) => (
							<EventCard key={event.id} event={event} />
						))}
					</div>
				) : (
					<div className="fm-comm-panel p-10 text-center">
						<p className="text-base font-semibold text-[#1F1B4D]">
							Muy pronto anunciaremos nuevos eventos
						</p>
						<p className="text-sm text-[#1F1B4D]/70 mt-1">
							Mientras tanto, explora nuestros eventos pasados y síguenos en redes sociales.
						</p>
					</div>
				)}
			</section>

			{/* Eventos pasados */}
			<section className="fm-comm-container pt-16 sm:pt-20">
				<div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
					<div>
						<span className="fm-comm-eyebrow">Memoria de comunidad</span>
						<h2 className="fm-comm-h2">
							{settings.past_heading || (
								<>
									Eventos <span className="text-[#2A9BD8]">pasados</span>
								</>
							)}
						</h2>
						{settings.past_subtitle && (
							<p className="fm-comm-sub max-w-2xl">{settings.past_subtitle}</p>
						)}
					</div>
					<Link href="/comunidad/eventos?tab=pasados" className="fm-comm-btn-soft shrink-0 self-start sm:self-auto">
						<span>Ver archivo ({pastCount})</span>
						<span aria-hidden="true">→</span>
					</Link>
				</div>

				{pastEvents.length > 0 ? (
					<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
						{pastEvents.map((event) => (
							<EventCard key={event.id} event={event} />
						))}
					</div>
				) : (
					<div className="fm-comm-panel p-8 text-center text-sm text-[#1F1B4D]/70">
						Aún no hay eventos pasados publicados.
					</div>
				)}
			</section>

			{/* Videos */}
			<section className="mt-16 sm:mt-20 fm-comm-section-alt py-16">
				<div className="fm-comm-container">
					<div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
						<div>
							<span className="fm-comm-eyebrow">Videoteca</span>
							<h2 className="fm-comm-h2">
								{settings.videos_heading || (
									<>
										Videos y <span className="text-[#2A9BD8]">pláticas</span>
									</>
								)}
							</h2>
							{settings.videos_subtitle && (
								<p className="fm-comm-sub max-w-2xl">{settings.videos_subtitle}</p>
							)}
						</div>
						<Link href="/comunidad/videos" className="fm-comm-btn-soft shrink-0 self-start sm:self-auto">
							<span>Ver todos los videos ({videosCount})</span>
							<span aria-hidden="true">→</span>
						</Link>
					</div>

					{videos.length > 0 ? (
						<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
							{videos.map((video) => (
								<article key={video.id} className="group fm-comm-card flex flex-col">
									<button
										type="button"
										onClick={() => setActiveVideo(video)}
										className="relative block w-full aspect-video bg-[#1F1B4D] overflow-hidden text-left"
									>
										{video.thumbnail_url ? (
											<img
												src={video.thumbnail_url}
												alt={video.title}
												className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
												loading="lazy"
											/>
										) : (
											<div className="w-full h-full bg-gradient-to-br from-[#1F1B4D] to-[#2A9BD8]" />
										)}
										<div className="absolute inset-0 bg-[#1F1B4D]/25 group-hover:bg-[#1F1B4D]/40 transition-colors flex items-center justify-center">
											<span className="w-14 h-14 rounded-full bg-[#D3F73C] text-[#1F1B4D] flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
												<svg className="w-6 h-6 ml-0.5" fill="currentColor" viewBox="0 0 24 24">
													<path d="M8 5v14l11-7z" />
												</svg>
											</span>
										</div>
										<span className="absolute top-3 left-3 px-2.5 py-1 rounded-full bg-[#1F1B4D]/85 text-white text-[11px] font-semibold">
											{video.source_label}
										</span>
										{video.duration_label && (
											<span className="absolute bottom-3 right-3 px-2 py-0.5 rounded-md bg-black/75 text-white text-xs font-medium">
												{video.duration_label}
											</span>
										)}
									</button>
									<div className="p-5 flex-1 flex flex-col">
										{video.category && (
											<span className="text-xs font-semibold text-[#2A9BD8] mb-1">
												{video.category.name}
											</span>
										)}
										<h3 className="text-[17px] font-semibold text-[#1F1B4D] leading-snug line-clamp-2">
											{video.title}
										</h3>
										{video.description && (
											<p className="mt-2 text-sm text-[#1F1B4D]/70 line-clamp-2">
												{video.description}
											</p>
										)}
									</div>
								</article>
							))}
						</div>
					) : (
						<div className="rounded-[24px] bg-white border border-[#E3EAF2] p-10 text-center shadow-sm">
							<p className="text-base font-semibold text-[#1F1B4D]">
								Próximamente nuevas pláticas y cápsulas en video
							</p>
							<p className="text-sm text-[#1F1B4D]/70 mt-1">
								Estamos preparando contenido práctico de prevención y salud familiar.
							</p>
						</div>
					)}
				</div>
			</section>

			{/* Redes sociales */}
			{socialPosts.length > 0 && (
				<section className="fm-comm-container py-16 sm:py-20">
					<div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
						<div>
							<span className="fm-comm-eyebrow">Conversación diaria</span>
							<h2 className="fm-comm-h2">
								{settings.social_heading || (
									<>
										Síguenos en <span className="text-[#2A9BD8]">redes</span>
									</>
								)}
							</h2>
							{settings.social_subtitle && (
								<p className="fm-comm-sub max-w-2xl">{settings.social_subtitle}</p>
							)}
						</div>
					</div>

					<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
						{socialPosts.map((post) => (
							<SocialPostCard key={post.id} post={post} />
						))}
					</div>
				</section>
			)}

			<VideoPlayerModal video={activeVideo} onClose={() => setActiveVideo(null)} />
		</CommunityShell>
	);
}
