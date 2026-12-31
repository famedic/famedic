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
			<section className="fm-comm-subhero">
				<div className="fm-comm-container">
					<Link href="/comunidad" className="fm-comm-back mb-5">
						<span>← Volver a Comunidad</span>
					</Link>
					<h1 className="text-3xl sm:text-4xl lg:text-[42px] font-semibold leading-tight text-[#1F1B4D]">
						Eventos de la <span className="text-[#2A9BD8]">Comunidad</span>
					</h1>
					<p className="mt-2 text-[#1F1B4D]/75 max-w-2xl text-sm sm:text-base leading-relaxed">
						Consulta nuestras próximas pláticas, talleres y jornadas de salud, o revive los eventos que ya compartimos.
					</p>

					{/* Pestañas Próximos / Pasados */}
					<div className="mt-6">
						<div className="fm-comm-tabs">
							<button
								type="button"
								onClick={() => goFilter("proximos", activeCategory)}
								className={clsx("fm-comm-tab", tab === "proximos" && "is-active")}
							>
								Próximos ({counts.upcoming ?? 0})
							</button>
							<button
								type="button"
								onClick={() => goFilter("pasados", activeCategory)}
								className={clsx("fm-comm-tab", tab === "pasados" && "is-active")}
							>
								Pasados ({counts.past ?? 0})
							</button>
						</div>
					</div>
				</div>
			</section>

			<section className="fm-comm-container py-12 sm:py-16">
				{categories.length > 0 && (
					<div className="flex flex-wrap items-center gap-2 mb-8">
						<button
							type="button"
							onClick={() => goFilter(tab, "")}
							className={clsx("fm-comm-filter-pill", !activeCategory && "is-active")}
						>
							Todas las categorías
						</button>
						{categories.map((cat) => (
							<button
								key={cat.id}
								type="button"
								onClick={() => goFilter(tab, cat.slug)}
								className={clsx("fm-comm-filter-pill", activeCategory === cat.slug && "is-active")}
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
							{tab === "proximos"
								? "No hay próximos eventos con este filtro."
								: "No hay eventos pasados con este filtro."}
						</p>
						<p className="text-sm text-[#1F1B4D]/70 mt-1">
							Prueba otra pestaña o limpia el filtro de categoría.
						</p>
					</div>
				)}
			</section>
		</CommunityShell>
	);
}
