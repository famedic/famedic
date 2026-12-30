import { Link } from "@inertiajs/react";
import { useState } from "react";
import CommunityShell from "@/Components/Community/CommunityShell";
import EventCard from "@/Components/Community/EventCard";
import SocialPostCard from "@/Components/Community/SocialPostCard";
import VideoPlayerModal from "@/Components/Community/VideoPlayerModal";

function isExternal(url) {
	return /^https?:\/\//i.test(url || "");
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

	return (
		<CommunityShell seo={seo} homeShell={homeShell}>
			{/* Hero */}
			<section className="relative overflow-hidden bg-[#1F1B4D] text-white">
				<div className="absolute inset-0 opacity-20 pointer-events-none bg-[radial-gradient(circle_at_top_right,#2A9BD8,transparent_55%),radial-gradient(circle_at_bottom_left,#C4EC12,transparent_45%)]" />
				<div className="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 sm:py-24">
					<div className="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
						<div className="lg:col-span-7 space-y-6">
							<span className="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-white/10 text-[#C4EC12] text-xs font-semibold tracking-wide uppercase">
								<span className="w-2 h-2 rounded-full bg-[#C4EC12]" />
								{settings.hero_badge || "Comunidad Famedic"}
							</span>
							<h1 className="text-3xl sm:text-5xl font-bold leading-tight tracking-tight">
								{settings.hero_title || "Aprende, participa y cuida tu salud en comunidad."}
							</h1>
							<p className="text-base sm:text-lg text-white/80 max-w-2xl leading-relaxed">
								{settings.hero_subtitle ||
									"Eventos presenciales y en línea, pláticas con especialistas, videos educativos y nuestra conversación diaria en redes sociales."}
							</p>

							<div className="flex flex-wrap items-center gap-3 pt-2">
								{isExternal(ctaUrl) ? (
									<a
										href={ctaUrl}
										target="_blank"
										rel="noopener noreferrer"
										className="inline-flex items-center gap-2 px-7 py-3.5 rounded-full bg-[#C4EC12] text-[#1F1B4D] font-semibold text-sm hover:brightness-95 transition"
									>
										<span>{settings.join_cta_label || "Unirme gratis"}</span>
										<span aria-hidden="true">→</span>
									</a>
								) : (
									<Link
										href={ctaUrl}
										className="inline-flex items-center gap-2 px-7 py-3.5 rounded-full bg-[#C4EC12] text-[#1F1B4D] font-semibold text-sm hover:brightness-95 transition"
									>
										<span>{settings.join_cta_label || "Unirme gratis"}</span>
										<span aria-hidden="true">→</span>
									</Link>
								)}
								<Link
									href="/comunidad/eventos"
									className="inline-flex items-center gap-2 px-6 py-3.5 rounded-full bg-white/10 text-white font-medium text-sm hover:bg-white/20 transition"
								>
									Explorar eventos
								</Link>
							</div>

							{profiles.length > 0 && (
								<div className="flex flex-wrap items-center gap-2 pt-3">
									<span className="text-xs text-white/60 mr-1">Síguenos:</span>
									{profiles.map((p, idx) => (
										<a
											key={idx}
											href={p.url}
											target="_blank"
											rel="noopener noreferrer"
											className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-white/10 hover:bg-[#2A9BD8] text-xs font-medium text-white transition-colors"
										>
											<span>{p.label}</span>
											{p.handle && <span className="text-white/70">{p.handle}</span>}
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
									className="block group bg-white/10 backdrop-blur-md border border-white/15 rounded-3xl overflow-hidden shadow-2xl"
								>
									<div className="relative aspect-[16/10] bg-[#141136] overflow-hidden">
										<img
											src={upcomingEvents[0].cover_image_url || "/images/home-redesign/stack-7.webp"}
											alt={upcomingEvents[0].title}
											className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
										/>
										<span className="absolute top-3 left-3 px-3 py-1 rounded-full bg-[#C4EC12] text-[#1F1B4D] text-xs font-bold">
											Siguiente evento
										</span>
									</div>
									<div className="p-5 space-y-2">
										<p className="text-xs font-semibold text-[#C4EC12]">
											{upcomingEvents[0].date_label}
											{upcomingEvents[0].time_label ? " · " + upcomingEvents[0].time_label : ""}
										</p>
										<h2 className="text-lg font-bold text-white leading-snug group-hover:text-[#C4EC12] transition-colors">
											{upcomingEvents[0].title}
										</h2>
										<p className="text-xs text-white/75">{upcomingEvents[0].location_label}</p>
									</div>
								</Link>
							) : (
								<div className="bg-white/10 backdrop-blur-md border border-white/15 rounded-3xl overflow-hidden shadow-2xl">
									<img
										src="/images/home-redesign/stack-5.webp"
										alt="Comunidad Famedic"
										className="w-full aspect-[16/10] object-cover"
									/>
									<div className="p-5">
										<p className="text-sm text-white/90 font-medium">
											Pláticas, talleres y actividades de salud pensadas para ti y tu familia.
										</p>
									</div>
								</div>
							)}
						</div>
					</div>
				</div>
			</section>

			{/* Próximos eventos */}
			<section className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-16">
				<div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
					<div>
						<span className="text-xs font-semibold uppercase tracking-wider text-[#2A9BD8]">
							Agenda abierta
						</span>
						<h2 className="text-2xl sm:text-3xl font-bold text-[#1F1B4D] mt-1">
							{settings.upcoming_heading || "Próximos eventos"}
						</h2>
						{settings.upcoming_subtitle && (
							<p className="text-sm text-slate-600 mt-1 max-w-2xl">
								{settings.upcoming_subtitle}
							</p>
						)}
					</div>
					<Link
						href="/comunidad/eventos?tab=proximos"
						className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#2A9BD8] hover:text-[#1F1B4D] shrink-0"
					>
						<span>Ver todos ({counts.upcoming ?? upcomingEvents.length})</span>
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
					<div className="rounded-3xl bg-[#F4F7FA] border border-slate-200/70 p-10 text-center">
						<p className="text-base font-semibold text-[#1F1B4D]">
							Muy pronto anunciaremos nuevos eventos
						</p>
						<p className="text-sm text-slate-600 mt-1">
							Mientras tanto, explora nuestros eventos pasados y síguenos en redes sociales.
						</p>
					</div>
				)}
			</section>

			{/* Eventos pasados */}
			<section className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-20">
				<div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
					<div>
						<span className="text-xs font-semibold uppercase tracking-wider text-[#2A9BD8]">
							Memoria de comunidad
						</span>
						<h2 className="text-2xl sm:text-3xl font-bold text-[#1F1B4D] mt-1">
							{settings.past_heading || "Eventos pasados"}
						</h2>
						{settings.past_subtitle && (
							<p className="text-sm text-slate-600 mt-1 max-w-2xl">
								{settings.past_subtitle}
							</p>
						)}
					</div>
					<Link
						href="/comunidad/eventos?tab=pasados"
						className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#2A9BD8] hover:text-[#1F1B4D] shrink-0"
					>
						<span>Ver archivo ({counts.past ?? pastEvents.length})</span>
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
					<div className="rounded-3xl bg-[#F4F7FA] border border-slate-200/70 p-8 text-center text-sm text-slate-600">
						Aún no hay eventos pasados publicados.
					</div>
				)}
			</section>

			{/* Videos */}
			<section className="mt-20 bg-[#F4F7FA] py-16">
				<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
					<div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
						<div>
							<span className="text-xs font-semibold uppercase tracking-wider text-[#2A9BD8]">
								Videoteca
							</span>
							<h2 className="text-2xl sm:text-3xl font-bold text-[#1F1B4D] mt-1">
								{settings.videos_heading || "Videos y pláticas"}
							</h2>
							{settings.videos_subtitle && (
								<p className="text-sm text-slate-600 mt-1 max-w-2xl">
									{settings.videos_subtitle}
								</p>
							)}
						</div>
						<Link
							href="/comunidad/videos"
							className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#2A9BD8] hover:text-[#1F1B4D] shrink-0"
						>
							<span>Ver todos los videos ({counts.videos ?? videos.length})</span>
							<span aria-hidden="true">→</span>
						</Link>
					</div>

					{videos.length > 0 ? (
						<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
							{videos.map((video) => (
								<article
									key={video.id}
									className="group bg-white rounded-3xl border border-slate-200/80 overflow-hidden shadow-sm hover:shadow-xl transition-all flex flex-col"
								>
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
										<div className="absolute inset-0 bg-black/25 group-hover:bg-black/40 transition-colors flex items-center justify-center">
											<span className="w-14 h-14 rounded-full bg-[#C4EC12] text-[#1F1B4D] flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
												<svg className="w-6 h-6 ml-0.5" fill="currentColor" viewBox="0 0 24 24">
													<path d="M8 5v14l11-7z" />
												</svg>
											</span>
										</div>
										<span className="absolute top-3 left-3 px-2.5 py-1 rounded-full bg-[#1F1B4D]/85 text-white text-[11px] font-medium">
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
										<h3 className="text-base font-bold text-[#1F1B4D] leading-snug line-clamp-2">
											{video.title}
										</h3>
										{video.description && (
											<p className="mt-2 text-sm text-slate-600 line-clamp-2">
												{video.description}
											</p>
										)}
									</div>
								</article>
							))}
						</div>
					) : (
						<div className="rounded-3xl bg-white border border-slate-200/70 p-10 text-center">
							<p className="text-base font-semibold text-[#1F1B4D]">
								Próximamente nuevas pláticas y cápsulas en video
							</p>
							<p className="text-sm text-slate-600 mt-1">
								Estamos preparando contenido práctico de prevención y salud familiar.
							</p>
						</div>
					)}
				</div>
			</section>

			{/* Redes sociales */}
			{socialPosts.length > 0 && (
				<section className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-20">
					<div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
						<div>
							<span className="text-xs font-semibold uppercase tracking-wider text-[#2A9BD8]">
								Conversación diaria
							</span>
							<h2 className="text-2xl sm:text-3xl font-bold text-[#1F1B4D] mt-1">
								{settings.social_heading || "Síguenos en redes"}
							</h2>
							{settings.social_subtitle && (
								<p className="text-sm text-slate-600 mt-1 max-w-2xl">
									{settings.social_subtitle}
								</p>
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
