import { Link, router } from "@inertiajs/react";
import clsx from "clsx";
import CommunityShell from "@/Components/Community/CommunityShell";
import EventCard from "@/Components/Community/EventCard";

export default function CommunityEvents({
	tab = "proximos",
	activeCategory = "",
	categories = [],
	events = { data: [], links: [] },
	counts = {},
	homeShell = {},
	seo = {},
}) {
	const goFilter = (nextTab, nextCat) => {
		const params = { tab: nextTab };
		if (nextCat) params.categoria = nextCat;
		router.get("/comunidad/eventos", params, { preserveScroll: true });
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
					<h1 className="text-3xl sm:text-4xl font-bold">Eventos de la Comunidad</h1>
					<p className="mt-2 text-white/80 max-w-2xl text-sm sm:text-base">
						Consulta nuestras próximas pláticas, talleres y jornadas de salud, o revive los eventos que ya compartimos.
					</p>

					{/* Pestañas Próximos / Pasados */}
					<div className="mt-6 inline-flex items-center gap-1 bg-white/10 p-1.5 rounded-full">
						<button
							type="button"
							onClick={() => goFilter("proximos", activeCategory)}
							className={clsx(
								"px-5 py-2 rounded-full text-sm font-semibold transition-colors",
								tab === "proximos"
									? "bg-[#C4EC12] text-[#1F1B4D]"
									: "text-white hover:bg-white/10"
							)}
						>
							Próximos ({counts.upcoming ?? 0})
						</button>
						<button
							type="button"
							onClick={() => goFilter("pasados", activeCategory)}
							className={clsx(
								"px-5 py-2 rounded-full text-sm font-semibold transition-colors",
								tab === "pasados"
									? "bg-[#C4EC12] text-[#1F1B4D]"
									: "text-white hover:bg-white/10"
							)}
						>
							Pasados ({counts.past ?? 0})
						</button>
					</div>
				</div>
			</section>

			<section className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
				{categories.length > 0 && (
					<div className="flex flex-wrap items-center gap-2 mb-8">
						<button
							type="button"
							onClick={() => goFilter(tab, "")}
							className={clsx(
								"px-4 py-1.5 rounded-full text-xs font-semibold border transition-colors",
								!activeCategory
									? "bg-[#1F1B4D] text-white border-[#1F1B4D]"
									: "bg-white text-slate-600 border-slate-200 hover:border-[#2A9BD8]"
							)}
						>
							Todas las categorías
						</button>
						{categories.map((cat) => (
							<button
								key={cat.id}
								type="button"
								onClick={() => goFilter(tab, cat.slug)}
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

				{events.data && events.data.length > 0 ? (
					<>
						<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
							{events.data.map((event) => (
								<EventCard key={event.id} event={event} />
							))}
						</div>

						{events.links && events.links.length > 3 && (
							<nav className="mt-10 flex flex-wrap justify-center gap-2" aria-label="Paginación">
								{events.links.map((link, idx) =>
									link.url ? (
										<Link
											key={idx}
											href={link.url}
											className={clsx(
												"px-4 py-2 rounded-full text-sm font-medium border transition-colors",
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
							{tab === "proximos"
								? "No hay próximos eventos con este filtro."
								: "No hay eventos pasados con este filtro."}
						</p>
						<p className="text-sm text-slate-600 mt-1">
							Prueba otra pestaña o limpia el filtro de categoría.
						</p>
					</div>
				)}
			</section>
		</CommunityShell>
	);
}
