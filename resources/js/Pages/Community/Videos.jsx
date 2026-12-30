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
			<section className="bg-[#1F1B4D] text-white py-14">
				<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
					<Link
						href="/comunidad"
						className="inline-flex items-center gap-1.5 text-xs font-medium text-white/75 hover:text-[#C4EC12] mb-4"
					>
						<span>← Volver a Comunidad</span>
					</Link>
					<h1 className="text-3xl sm:text-4xl font-bold">Videos y pláticas</h1>
					<p className="mt-2 text-white/80 max-w-2xl text-sm sm:text-base">
						Revive pláticas con especialistas, cápsulas de bienestar y guías prácticas de salud preventiva.
					</p>
				</div>
			</section>

			<section className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
				{categories.length > 0 && (
					<div className="flex flex-wrap items-center gap-2 mb-8">
						<button
							type="button"
							onClick={() => filterCategory("")}
							className={clsx(
								"px-4 py-1.5 rounded-full text-xs font-semibold border transition-colors",
								!activeCategory
									? "bg-[#1F1B4D] text-white border-[#1F1B4D]"
									: "bg-white text-slate-600 border-slate-200 hover:border-[#2A9BD8]"
							)}
						>
							Todos
						</button>
						{categories.map((cat) => (
							<button
								key={cat.id}
								type="button"
								onClick={() => filterCategory(cat.slug)}
								className={clsx(
									"px-4 py-1.5 rounded-full text-xs font-semibold border transition-colors",
									activeCategory === cat.slug
										? "bg-[#2A9BD8] text-white border-[#2A9BD8]"
										: "bg-white text-slate-600 border-slate-200 hover:border-[#2A9BD8]"
								)}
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
											<span className="w-14 h-14 rounded-full bg-[#C4EC12] text-[#1F1B4D] flex items-center justify-center shadow-lg">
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
										<div className="flex flex-wrap items-center gap-2 mb-1.5">
											{video.category && (
												<span className="text-xs font-semibold text-[#2A9BD8]">
													{video.category.name}
												</span>
											)}
											{video.event && (
												<Link
													href={video.event.url}
													className="text-xs text-slate-500 hover:text-[#1F1B4D] underline"
												>
													Evento: {video.event.title}
												</Link>
											)}
										</div>
										<h2 className="text-base font-bold text-[#1F1B4D] leading-snug">
											{video.title}
										</h2>
										{video.description && (
											<p className="mt-2 text-sm text-slate-600 line-clamp-3">
												{video.description}
											</p>
										)}
									</div>
								</article>
							))}
						</div>

						{videos.links && videos.links.length > 3 && (
							<nav className="mt-10 flex flex-wrap justify-center gap-2">
								{videos.links.map((link, idx) =>
									link.url ? (
										<Link
											key={idx}
											href={link.url}
											className={clsx(
												"px-4 py-2 rounded-full text-sm font-medium border",
												link.active
													? "bg-[#1F1B4D] text-white border-[#1F1B4D]"
													: "bg-white text-[#1F1B4D] border-slate-200 hover:border-[#2A9BD8]"
											)}
											dangerouslySetInnerHTML={{ __html: link.label }}
										/>
									) : (
										<span
											key={idx}
											className="px-4 py-2 rounded-full text-sm text-slate-400 border border-slate-100"
											dangerouslySetInnerHTML={{ __html: link.label }}
										/>
									)
								)}
							</nav>
						)}
					</>
				) : (
					<div className="rounded-3xl bg-[#F4F7FA] border border-slate-200/70 p-12 text-center">
						<p className="text-base font-semibold text-[#1F1B4D]">
							Aún no hay videos publicados
						</p>
						<p className="text-sm text-slate-600 mt-1">
							Vuelve pronto para ver nuestras pláticas médicas y cápsulas de bienestar.
						</p>
					</div>
				)}
			</section>

			<VideoPlayerModal video={activeVideo} onClose={() => setActiveVideo(null)} />
		</CommunityShell>
	);
}
