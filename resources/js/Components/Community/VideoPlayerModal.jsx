import { useEffect } from "react";

export default function VideoPlayerModal({ video, onClose }) {
	useEffect(() => {
		if (!video) return;
		const onKey = (e) => {
			if (e.key === "Escape") onClose();
		};
		window.addEventListener("keydown", onKey);
		return () => window.removeEventListener("keydown", onKey);
	}, [video, onClose]);

	if (!video) return null;

	const isCloudinary = video.source === "cloudinary" || (!video.embed_url && video.url);

	return (
		<div
			className="fm-home-root fixed inset-0 z-50 flex items-center justify-center bg-[#1F1B4D]/80 backdrop-blur-sm p-4"
			role="dialog"
			aria-modal="true"
			aria-label={video.title || "Reproductor de video"}
			onClick={onClose}
		>
			<div
				className="relative w-full max-w-4xl bg-[#1F1B4D] rounded-[24px] overflow-hidden shadow-2xl border border-white/10"
				onClick={(e) => e.stopPropagation()}
			>
				<div className="flex items-center justify-between px-5 py-4 border-b border-white/10">
					<div className="min-w-0 pr-4">
						<h3 className="text-white font-semibold text-base sm:text-lg truncate">
							{video.title || video.caption || "Video de Comunidad"}
						</h3>
						{video.source_label && (
							<p className="text-xs text-white/70">{video.source_label}</p>
						)}
					</div>
					<button
						type="button"
						onClick={onClose}
						className="inline-flex items-center justify-center w-9 h-9 rounded-full bg-white/10 text-white hover:bg-[#D3F73C] hover:text-[#1F1B4D] transition-colors shrink-0"
						aria-label="Cerrar video"
					>
						<svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
							<path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
						</svg>
					</button>
				</div>

				<div className="aspect-video bg-black">
					{video.embed_url && !isCloudinary ? (
						<iframe
							src={video.embed_url}
							title={video.title || "Video"}
							className="w-full h-full"
							allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
							allowFullScreen
							referrerPolicy="strict-origin-when-cross-origin"
						/>
					) : (
						<video
							src={video.url}
							poster={video.thumbnail_url || undefined}
							controls
							autoPlay
							playsInline
							className="w-full h-full object-contain"
						/>
					)}
				</div>

				{video.description && (
					<div className="px-5 py-4 text-sm text-white/85 leading-relaxed max-h-36 overflow-y-auto">
						{video.description}
					</div>
				)}
			</div>
		</div>
	);
}
