import { useState } from "react";
import clsx from "clsx";

const PLATFORM_STYLES = {
	instagram: { bg: "bg-gradient-to-r from-pink-500 to-amber-500", text: "text-white", badge: "Instagram" },
	facebook: { bg: "bg-[#1877F2]", text: "text-white", badge: "Facebook" },
	tiktok: { bg: "bg-[#1F1B4D]", text: "text-white", badge: "TikTok" },
	linkedin: { bg: "bg-[#0A66C2]", text: "text-white", badge: "LinkedIn" },
	x: { bg: "bg-[#1F1B4D]", text: "text-white", badge: "X" },
	youtube: { bg: "bg-[#FF0000]", text: "text-white", badge: "YouTube" },
	other: { bg: "bg-[#1F1B4D]", text: "text-white", badge: "Red social" },
};

export default function SocialPostCard({ post }) {
	const [showEmbed, setShowEmbed] = useState(false);
	const style = PLATFORM_STYLES[post.platform] || PLATFORM_STYLES.other;

	return (
		<article className="fm-comm-card flex flex-col">
			{showEmbed && post.embed_url ? (
				<div className="bg-[#F2F7FB]">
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
						className="block aspect-[16/10] bg-[#F2F7FB] overflow-hidden"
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

			<div className="p-5 sm:p-6 flex-1 flex flex-col">
				<div className="flex items-center justify-between gap-2 mb-3">
					<span className={clsx("px-3 py-1 rounded-full text-xs font-semibold", style.bg, style.text)}>
						{post.platform_label || style.badge}
					</span>
					{post.embed_url && (
						<button
							type="button"
							onClick={() => setShowEmbed((v) => !v)}
							className="text-xs font-semibold text-[#2A9BD8] hover:text-[#1F1B4D] transition-colors"
						>
							{showEmbed ? "Ocultar vista" : "Ver embebido"}
						</button>
					)}
				</div>

				{post.title && (
					<h3 className="text-[17px] font-semibold text-[#1F1B4D] leading-snug mb-1.5">
						{post.title}
					</h3>
				)}

				{post.caption && (
					<p className="text-sm text-[#1F1B4D]/70 leading-relaxed line-clamp-3 flex-1">
						{post.caption}
					</p>
				)}

				<div className="mt-5 pt-4 border-t border-[#E3EAF2]">
					<a
						href={post.url}
						target="_blank"
						rel="noopener noreferrer"
						className="fm-comm-btn-soft !py-2 !px-4 !text-xs"
					>
						<span>Abrir en {post.platform_label || style.badge}</span>
						<span aria-hidden="true">↗</span>
					</a>
				</div>
			</div>
		</article>
	);
}
