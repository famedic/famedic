import { Link } from "@inertiajs/react";
import clsx from "clsx";
import { FramerArrowIcon } from "@/Components/Home/SiteHeader";

export default function EventCard({ event }) {
	const typeColor =
		event.event_type === "en_linea"
			? "bg-[#DCEEF9] text-[#1F1B4D]"
			: event.event_type === "hibrido"
				? "bg-[#E5D9FF] text-[#1F1B4D]"
				: "bg-[#EEF6FC] text-[#1F1B4D]";

	return (
		<article className="group fm-comm-card flex flex-col">
			<Link href={event.url} className="relative block aspect-[16/10] bg-[#F2F7FB] overflow-hidden">
				{event.cover_image_url ? (
					<img
						src={event.cover_image_url}
						alt={event.title}
						className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
						loading="lazy"
					/>
				) : (
					<div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-[#1F1B4D] to-[#2A9BD8] text-white/95 font-semibold">
						Comunidad Famedic
					</div>
				)}

				{event.day_number && (
					<div className="absolute top-3 left-3 bg-white/95 backdrop-blur rounded-2xl px-3 py-1.5 text-center shadow-md min-w-[54px] border border-[#E3EAF2]">
						<div className="text-lg font-bold leading-none text-[#1F1B4D]">
							{event.day_number}
						</div>
						<div className="text-[10px] font-semibold tracking-wider text-[#2A9BD8] uppercase mt-0.5">
							{event.month_short}
						</div>
					</div>
				)}

				<div className="absolute top-3 right-3 flex items-center gap-1.5">
					{event.is_past && event.media_count > 0 && (
						<span className="px-3 py-1 rounded-full bg-[#1F1B4D]/90 text-white text-[11px] font-semibold backdrop-blur">
							{event.media_count} {event.media_count === 1 ? "foto/video" : "elementos"}
						</span>
					)}
					{event.is_upcoming && event.is_free && (
						<span className="px-3 py-1 rounded-full bg-[#D3F73C] text-[#1F1B4D] text-[11px] font-semibold shadow-sm">
							Gratuito
						</span>
					)}
				</div>
			</Link>

			<div className="p-5 sm:p-6 flex-1 flex flex-col">
				<div className="flex flex-wrap items-center gap-2 mb-3">
					<span className={clsx("px-3 py-1 rounded-full text-xs font-semibold", typeColor)}>
						{event.event_type_label}
					</span>
					{event.category && (
						<span className="px-3 py-1 rounded-full text-xs font-medium bg-[#F2F7FB] text-[#1F1B4D]/80 border border-[#E3EAF2]">
							{event.category.name}
						</span>
					)}
				</div>

				<h3 className="text-[18px] font-semibold text-[#1F1B4D] leading-snug group-hover:text-[#2A9BD8] transition-colors line-clamp-2">
					<Link href={event.url}>{event.title}</Link>
				</h3>

				{event.summary && (
					<p className="mt-2 text-sm text-[#1F1B4D]/70 line-clamp-2 leading-relaxed">
						{event.summary}
					</p>
				)}

				<div className="mt-4 pt-4 border-t border-[#E3EAF2] space-y-2 text-xs text-[#1F1B4D]/70">
					<div className="flex items-center gap-2">
						<svg className="w-4 h-4 text-[#2A9BD8] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
							<path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
						</svg>
						<span>
							{event.date_label}
							{event.time_label ? " · " + event.time_label : ""}
						</span>
					</div>
					{event.location_label && (
						<div className="flex items-center gap-2">
							<svg className="w-4 h-4 text-[#2A9BD8] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
								<path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
								<path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
							</svg>
							<span className="truncate">{event.location_label}</span>
						</div>
					)}
				</div>

				<div className="mt-5 pt-1 flex items-center justify-between gap-2">
					<Link
						href={event.url}
						className={event.is_upcoming ? "fm-comm-btn-lime !py-2.5 !px-5 !text-sm" : "fm-comm-btn-soft !py-2.5 !px-4 !text-sm"}
					>
						<span>{event.is_upcoming ? "Ver detalles" : "Ver resumen y galería"}</span>
						<span className="fm-comm-btn-arrow">
							<FramerArrowIcon className="w-4 h-3.5" />
						</span>
					</Link>
				</div>
			</div>
		</article>
	);
}
