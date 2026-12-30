import { Link } from "@inertiajs/react";
import { useState } from "react";
import CommunityShell from "@/Components/Community/CommunityShell";
import EventCard from "@/Components/Community/EventCard";
import VideoPlayerModal from "@/Components/Community/VideoPlayerModal";

function isExternal(url) {
	return /^https?:\/\//i.test(url || "");
}

export default function CommunityEventShow({
	event,
	relatedEvents = [],
	homeShell = {},
	seo = {},
}) {
	const [activeVideo, setActiveVideo] = useState(null);
	const [lightboxImage, setLightboxImage] = useState(null);
	const [copied, setCopied] = useState(false);

	const shareUrl = seo.url || (typeof window !== "undefined" ? window.location.href : "");
	const shareText = encodeURIComponent(event.title + " — Comunidad Famedic");
	const encodedUrl = encodeURIComponent(shareUrl);

	const copyLink = async () => {
		try {
			await navigator.clipboard.writeText(shareUrl);
			setCopied(true);
			setTimeout(() => setCopied(false), 2000);
		} catch (_) {}
	};

	const galleryImages = (event.media || []).filter((m) => m.media_type === "image");
	const galleryVideos = (event.media || []).filter((m) => m.media_type === "video");
	const allVideos = [...galleryVideos, ...(event.videos || [])];

	return (
		<CommunityShell seo={seo} homeShell={homeShell}>
			{/* Hero del evento */}
			<section className="bg-[#1F1B4D] text-white py-12 sm:py-16">
				<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
					<Link
						href="/comunidad/eventos"
						className="inline-flex items-center gap-1.5 text-xs font-medium text-white/75 hover:text-[#C4EC12] mb-5"
					>
						<span>← Todos los eventos</span>
					</Link>

					<div className="grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">
						<div className="lg:col-span-7 space-y-5">
							<div className="flex flex-wrap items-center gap-2">
								<span
									className={
										event.is_upcoming
											? "px-3 py-1 rounded-full bg-[#C4EC12] text-[#1F1B4D] text-xs font-bold"
											: "px-3 py-1 rounded-full bg-white/15 text-white text-xs font-semibold"
									}
								>
									{event.is_upcoming ? "Próximo evento" : "Evento pasado"}
								</span>
								<span className="px-3 py-1 rounded-full bg-[#2A9BD8]/25 text-[#9ee0ff] text-xs font-semibold">
									{event.event_type_label}
								</span>
								{event.category && (
									<span className="px-3 py-1 rounded-full bg-white/10 text-white/90 text-xs font-medium">
										{event.category.name}
									</span>
								)}
							</div>

							<h1 className="text-3xl sm:text-4xl lg:text-5xl font-bold leading-tight">
								{event.title}
							</h1>

							{event.summary && (
								<p className="text-base sm:text-lg text-white/80 leading-relaxed">
									{event.summary}
								</p>
							)}

							{/* Acciones principales */}
							<div className="flex flex-wrap items-center gap-3 pt-2">
								{event.is_upcoming && event.registration_url && (
									isExternal(event.registration_url) ? (
										<a
											href={event.registration_url}
											target="_blank"
											rel="noopener noreferrer"
											className="inline-flex items-center gap-2 px-7 py-3.5 rounded-full bg-[#C4EC12] text-[#1F1B4D] font-bold text-sm hover:brightness-95 transition"
										>
											<span>{event.registration_label || "Registrarme"}</span>
											<span aria-hidden="true">→</span>
										</a>
									) : (
										<Link
											href={event.registration_url}
											className="inline-flex items-center gap-2 px-7 py-3.5 rounded-full bg-[#C4EC12] text-[#1F1B4D] font-bold text-sm hover:brightness-95 transition"
										>
											<span>{event.registration_label || "Registrarme"}</span>
											<span aria-hidden="true">→</span>
										</Link>
									)
								)}

								{event.is_upcoming && (
									<>
										<a
											href={event.google_calendar_url}
											target="_blank"
											rel="noopener noreferrer"
											className="inline-flex items-center gap-2 px-5 py-3 rounded-full bg-white/10 text-white text-sm font-medium hover:bg-white/20 transition"
										>
											<span>Google Calendar</span>
										</a>
										<a
											href={event.ics_url}
											className="inline-flex items-center gap-2 px-5 py-3 rounded-full bg-white/10 text-white text-sm font-medium hover:bg-white/20 transition"
										>
											<span>Descargar .ics</span>
										</a>
									</>
								)}
							</div>
						</div>

						{/* Portada */}
						<div className="lg:col-span-5">
							<div className="rounded-3xl overflow-hidden shadow-2xl border border-white/10 bg-[#141136] aspect-[16/10]">
								{event.cover_image_url ? (
									<img
										src={event.cover_image_url}
										alt={event.title}
										className="w-full h-full object-cover"
									/>
								) : (
									<div className="w-full h-full flex items-center justify-center text-white/70 font-semibold">
										Comunidad Famedic
									</div>
								)}
							</div>
						</div>
					</div>
				</div>
			</section>

			{/* Cuerpo + ficha lateral */}
			<section className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
				<div className="grid grid-cols-1 lg:grid-cols-12 gap-10">
					{/* Contenido principal */}
					<div className="lg:col-span-8 space-y-10">
						{event.description && (
							<div className="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm">
								<h2 className="text-xl font-bold text-[#1F1B4D] mb-4">
									Acerca de este evento
								</h2>
								<div
									className="prose prose-slate max-w-none prose-headings:text-[#1F1B4D] prose-a:text-[#2A9BD8] leading-relaxed"
									dangerouslySetInnerHTML={{ __html: event.description }}
								/>
							</div>
						)}

						{/* Galería de fotos */}
						{galleryImages.length > 0 && (
							<div>
								<h2 className="text-xl font-bold text-[#1F1B4D] mb-4">
									Galería de fotos ({galleryImages.length})
								</h2>
								<div className="grid grid-cols-2 sm:grid-cols-3 gap-4">
									{galleryImages.map((img) => (
										<button
											key={img.id}
											type="button"
											onClick={() => setLightboxImage(img)}
											className="group relative aspect-[4/3] rounded-2xl overflow-hidden bg-slate-100 border border-slate-200/70 text-left"
										>
											<img
												src={img.thumbnail_url || img.url}
												alt={img.caption || event.title}
												className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
												loading="lazy"
											/>
											{img.caption && (
												<span className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-3 py-2 text-[11px] text-white truncate">
													{img.caption}
												</span>
											)}
										</button>
									))}
								</div>
							</div>
						)}

						{/* Videos del evento */}
						{allVideos.length > 0 && (
							<div>
								<h2 className="text-xl font-bold text-[#1F1B4D] mb-4">
									Videos del evento ({allVideos.length})
								</h2>
								<div className="grid grid-cols-1 sm:grid-cols-2 gap-5">
									{allVideos.map((vid, idx) => (
										<button
											key={(vid.id || idx) + "-vid"}
											type="button"
											onClick={() => setActiveVideo(vid)}
											className="group text-left bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-sm hover:shadow-lg transition"
										>
											<div className="relative aspect-video bg-[#1F1B4D]">
												{vid.thumbnail_url && (
													<img
														src={vid.thumbnail_url}
														alt={vid.title || vid.caption || "Video"}
														className="w-full h-full object-cover group-hover:scale-105 transition-transform"
													/>
												)}
												<div className="absolute inset-0 bg-black/30 flex items-center justify-center">
													<span className="w-12 h-12 rounded-full bg-[#C4EC12] text-[#1F1B4D] flex items-center justify-center shadow">
														<svg className="w-5 h-5 ml-0.5" fill="currentColor" viewBox="0 0 24 24">
															<path d="M8 5v14l11-7z" />
														</svg>
													</span>
												</div>
											</div>
											<div className="p-4">
												<p className="text-sm font-semibold text-[#1F1B4D] line-clamp-2">
													{vid.title || vid.caption || "Ver video"}
												</p>
											</div>
										</button>
									))}
								</div>
							</div>
						)}
					</div>

					{/* Ficha lateral */}
					<aside className="lg:col-span-4 space-y-6">
						<div className="bg-[#F4F7FA] rounded-3xl border border-slate-200/80 p-6 space-y-5">
							<h2 className="text-base font-bold text-[#1F1B4D]">
								Detalles del evento
							</h2>

							<div className="space-y-4 text-sm">
								<div>
									<p className="text-xs font-semibold uppercase tracking-wider text-slate-500">
										Fecha y hora
									</p>
									<p className="font-semibold text-[#1F1B4D] mt-0.5">{event.date_label}</p>
									{event.time_label && (
										<p className="text-slate-600">{event.time_label}</p>
									)}
								</div>

								<div>
									<p className="text-xs font-semibold uppercase tracking-wider text-slate-500">
										Modalidad
									</p>
									<p className="font-semibold text-[#1F1B4D] mt-0.5">
										{event.event_type_label}
									</p>
								</div>

								{(event.venue_name || event.address || event.city) && (
									<div>
										<p className="text-xs font-semibold uppercase tracking-wider text-slate-500">
											Ubicación
										</p>
										{event.venue_name && (
											<p className="font-semibold text-[#1F1B4D] mt-0.5">
												{event.venue_name}
											</p>
										)}
										{event.address && (
											<p className="text-slate-600">{event.address}</p>
										)}
										{event.city && (
											<p className="text-slate-600">{event.city}</p>
										)}
										{event.map_url && (
											<a
												href={event.map_url}
												target="_blank"
												rel="noopener noreferrer"
												className="inline-flex items-center gap-1 mt-2 text-xs font-semibold text-[#2A9BD8] hover:underline"
											>
												<span>Ver en Google Maps ↗</span>
											</a>
										)}
									</div>
								)}

								{event.online_url && event.event_type !== "presencial" && (
									<div>
										<p className="text-xs font-semibold uppercase tracking-wider text-slate-500">
											Acceso en línea
										</p>
										<a
											href={event.online_url}
											target="_blank"
											rel="noopener noreferrer"
											className="inline-flex items-center gap-1 mt-1 text-xs font-semibold text-[#2A9BD8] hover:underline break-all"
										>
											<span>Abrir enlace de sesión ↗</span>
										</a>
									</div>
								)}

								<div className="flex items-center justify-between pt-3 border-t border-slate-200/80">
									<div>
										<p className="text-xs text-slate-500">Acceso</p>
										<p className="font-bold text-[#1F1B4D]">{event.price_label}</p>
									</div>
									{event.capacity && (
										<div className="text-right">
											<p className="text-xs text-slate-500">Cupo</p>
											<p className="font-semibold text-[#1F1B4D]">
												{event.capacity} personas
											</p>
										</div>
									)}
								</div>
							</div>
						</div>

						{/* Compartir */}
						<div className="bg-white rounded-3xl border border-slate-200/80 p-6">
							<p className="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">
								Compartir evento
							</p>
							<div className="flex flex-wrap gap-2">
								<a
									href={"https://wa.me/?text=" + shareText + "%20" + encodedUrl}
									target="_blank"
									rel="noopener noreferrer"
									className="px-3.5 py-2 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold hover:bg-emerald-100"
								>
									WhatsApp
								</a>
								<a
									href={"https://www.linkedin.com/sharing/share-offsite/?url=" + encodedUrl}
									target="_blank"
									rel="noopener noreferrer"
									className="px-3.5 py-2 rounded-full bg-sky-50 text-sky-700 text-xs font-semibold hover:bg-sky-100"
								>
									LinkedIn
								</a>
								<a
									href={"https://twitter.com/intent/tweet?text=" + shareText + "&url=" + encodedUrl}
									target="_blank"
									rel="noopener noreferrer"
									className="px-3.5 py-2 rounded-full bg-slate-100 text-slate-800 text-xs font-semibold hover:bg-slate-200"
								>
									X
								</a>
								<button
									type="button"
									onClick={copyLink}
									className="px-3.5 py-2 rounded-full bg-[#1F1B4D]/10 text-[#1F1B4D] text-xs font-semibold hover:bg-[#1F1B4D]/20"
								>
									{copied ? "¡Enlace copiado!" : "Copiar enlace"}
								</button>
							</div>
						</div>
					</aside>
				</div>

				{/* Otros eventos */}
				{relatedEvents.length > 0 && (
					<div className="mt-20 pt-12 border-t border-slate-200">
						<h2 className="text-2xl font-bold text-[#1F1B4D] mb-6">
							Más eventos de la comunidad
						</h2>
						<div className="grid grid-cols-1 md:grid-cols-3 gap-6">
							{relatedEvents.map((ev) => (
								<EventCard key={ev.id} event={ev} />
							))}
						</div>
					</div>
				)}
			</section>

			{/* Lightbox de foto */}
			{lightboxImage && (
				<div
					className="fixed inset-0 z-50 bg-black/85 backdrop-blur-sm flex items-center justify-center p-4"
					onClick={() => setLightboxImage(null)}
					role="dialog"
					aria-modal="true"
				>
					<div className="max-w-4xl w-full" onClick={(e) => e.stopPropagation()}>
						<div className="flex justify-end mb-2">
							<button
								type="button"
								onClick={() => setLightboxImage(null)}
								className="px-4 py-1.5 rounded-full bg-white/15 text-white text-xs font-semibold hover:bg-white/25"
							>
								Cerrar ✕
							</button>
						</div>
						<img
							src={lightboxImage.url}
							alt={lightboxImage.caption || event.title}
							className="w-full max-h-[80vh] object-contain rounded-2xl bg-black"
						/>
						{lightboxImage.caption && (
							<p className="text-center text-sm text-white/85 mt-3">
								{lightboxImage.caption}
							</p>
						)}
					</div>
				</div>
			)}

			<VideoPlayerModal video={activeVideo} onClose={() => setActiveVideo(null)} />
		</CommunityShell>
	);
}
