import { Link, router } from "@inertiajs/react";
import { useState } from "react";
import clsx from "clsx";
import CommunityShell from "@/Components/Community/CommunityShell";
import VideoPlayerModal from "@/Components/Community/VideoPlayerModal";

export default function CommunityVideos({
	activeCategory = "",
	categories = [],
	videos = { data: [], links: [] },
	homeShell = {},
	seo = {},
}) {
	const [activeVideo, setActiveVideo] = useState(null);

	const filterCategory = (slug) => {
		router.get("/comunidad/videos", slug ? { categoria: slug } : {}, {
			preserveScroll: true,
		});
	};

	return (
		<CommunityShell seo={seo} homeShell={homeShell}>
			<section className="fm-comm-subhero">
				<div className="fm-comm-container">
					<Link href="/comunidad" className="fm-comm-back mb-5">
						<span>← Volver a Comunidad</span>
					</Link>
					<h1 className="text-3xl sm:text-4xl lg:text-[42px] font-semibold leading-tight text-[#1F1B4D]">
						Videos y <span className="text-[#2A9BD8]">pláticas</span>
					</h1>
					<p className="mt-2 text-[#1F1B4D]/75 max-w-2xl text-sm sm:text-base leading-relaxed">
						Revive pláticas con especialistas, cápsulas de bienestar y guías prácticas de salud preventiva.
					</p>
				</div>
			</section>

			<section className="fm-comm-container py-12 sm:py-16">
				{categories.length > 0 && (
					<div className="flex flex-wrap items-center gap-2 mb-8">
						<button
							type="button"
							onClick={() => filterCategory("")}
							className={clsx("fm-comm-filter-pill", !activeCategory && "is-active")}
						>
							Todos
						</button>
						{categories.map((cat) => (
							<button
								key={cat.id}
								type="button"
								onClick={() => filterCategory(cat.slug)}
								className={clsx("fm-comm-filter-pill", activeCategory === cat.slug && "is-active")}
							>
								{cat.name}
							</button>
						))}
					</div>
				)}

				{videos.data && videos.data.length > 0 ? (
					<>
						<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
							{videos.data.map((video) => (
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

									<div className="p-5 sm:p-6 flex-1 flex flex-col">
										<div className="flex flex-wrap items-center gap-2 mb-1.5">
											{video.category && (
												<span className="text-xs font-semibold text-[#2A9BD8]">
													{video.category.name}
												</span>
											)}
											{video.event && (
												<Link
													href={video.event.url}
													className="text-xs text-[#1F1B4D]/60 hover:text-[#1F1B4D] underline"
												>
													Evento: {video.event.title}
												</Link>
											)}
										</div>
										<h2 className="text-[17px] font-semibold text-[#1F1B4D] leading-snug">
											{video.title}
										</h2>
										{video.description && (
											<p className="mt-2 text-sm text-[#1F1B4D]/70 line-clamp-3">
												{video.description}
											</p>
										)}
									</div>
								</article>
							))}
						</div>

						{videos.links && videos.links.length > 3 && (
							<nav className="mt-10 flex flex-wrap justify-center gap-2" aria-label="Paginación">
								{videos.links.map((link, idx) =>
									link.url ? (
										<Link
											key={idx}
											href={link.url}
											className={clsx(
												"px-4 py-2 rounded-full text-sm font-semibold border transition-colors",
												link.active
													? "bg-[#1F1B4D] text-white border-[#1F1B4D]"
													: "bg-white text-[#1F1B4D] border-[#E3EAF2] hover:bg-[#DCEEF9]"
											)}
											dangerouslySetInnerHTML={{ __html: link.label }}
										/>
									) : (
										<span
											key={idx}
											className="px-4 py-2 rounded-full text-sm text-[#1F1B4D]/35 border border-[#E3EAF2]/60"
											dangerouslySetInnerHTML={{ __html: link.label }}
										/>
									)
								)}
							</nav>
						)}
					</>
				) : (
					<div className="fm-comm-panel p-12 text-center">
						<p className="text-base font-semibold text-[#1F1B4D]">
							Aún no hay videos publicados
						</p>
						<p className="text-sm text-[#1F1B4D]/70 mt-1">
							Vuelve pronto para ver nuestras pláticas médicas y cápsulas de bienestar.
						</p>
					</div>
				)}
			</section>

			<VideoPlayerModal video={activeVideo} onClose={() => setActiveVideo(null)} />
		</CommunityShell>
	);
}
