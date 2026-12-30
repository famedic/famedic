import { useState } from "react";
import clsx from "clsx";

const PLATFORM_STYLES = {
	instagram: { bg: "bg-gradient-to-r from-pink-500 to-amber-500", text: "text-white", badge: "Instagram" },
	facebook: { bg: "bg-[#1877F2]", text: "text-white", badge: "Facebook" },
	tiktok: { bg: "bg-slate-900", text: "text-white", badge: "TikTok" },
	linkedin: { bg: "bg-[#0A66C2]", text: "text-white", badge: "LinkedIn" },
	x: { bg: "bg-black", text: "text-white", badge: "X" },
	youtube: { bg: "bg-[#FF0000]", text: "text-white", badge: "YouTube" },
	other: { bg: "bg-[#1F1B4D]", text: "text-white", badge: "Red social" },
};

export default function SocialPostCard({ post }) {
	const [showEmbed, setShowEmbed] = useState(false);
	const style = PLATFORM_STYLES[post.platform] || PLATFORM_STYLES.other;

	return (
		<article className="bg-white rounded-3xl border border-slate-200/80 overflow-hidden shadow-sm hover:shadow-lg transition-shadow flex flex-col">
			{showEmbed && post.embed_url ? (
				<div className="bg-slate-50">
					<iframe
						src={post.embed_url}
						title={post.title || post.platform_label}
						className="w-full h-[380px] border-0"
						loading="lazy"
						referrerPolicy="strict-origin-when-cross-origin"
					/>
				</div>
			) : (
				post.thumbnail_url && (
					<a
						href={post.url}
						target="_blank"
						rel="noopener noreferrer"
						className="block aspect-[16/10] bg-slate-100 overflow-hidden"
					>
						<img
							src={post.thumbnail_url}
							alt={post.title || post.platform_label}
							className="w-full h-full object-cover hover:scale-105 transition-transform duration-300"
							loading="lazy"
						/>
					</a>
				)
			)}

			<div className="p-5 flex-1 flex flex-col">
				<div className="flex items-center justify-between gap-2 mb-3">
					<span className={clsx("px-3 py-1 rounded-full text-xs font-semibold", style.bg, style.text)}>
						{post.platform_label || style.badge}
					</span>
					{post.embed_url && (
						<button
							type="button"
							onClick={() => setShowEmbed((v) => !v)}
							className="text-xs font-medium text-[#2A9BD8] hover:text-[#1F1B4D]"
						>
							{showEmbed ? "Ocultar vista" : "Ver embebido"}
						</button>
					)}
				</div>

				{post.title && (
					<h3 className="text-base font-bold text-[#1F1B4D] leading-snug mb-1.5">
						{post.title}
					</h3>
				)}

				{post.caption && (
					<p className="text-sm text-slate-600 leading-relaxed line-clamp-3 flex-1">
						{post.caption}
					</p>
				)}

				<div className="mt-4 pt-3 border-t border-slate-100">
					<a
						href={post.url}
						target="_blank"
						rel="noopener noreferrer"
						className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#2A9BD8] hover:text-[#1F1B4D] transition-colors"
					>
						<span>Abrir en {post.platform_label || style.badge}</span>
						<span aria-hidden="true">↗</span>
					</a>
				</div>
			</div>
		</article>
	);
}
