import { useCity } from "@/Contexts/CityContext";
import { GpsIcon, PinIcon } from "@/Components/Home/CityHeaderPill";

export default function CityFirstVisitBanner() {
	const {
		selectedCity,
		cities,
		selectCity,
		detectLocation,
		geoStatus,
		bannerDismissed,
		dismissBanner,
		openMobileSheet,
	} = useCity();

	if (selectedCity || bannerDismissed || cities.length === 0) {
		return null;
	}

	return (
		<section className="fm-city-banner-wrap" aria-label="Selecciona tu ciudad" data-testid="city-first-visit-banner">
			<div className="fm-city-banner">
				<div className="fm-city-banner-left">
					<span className="fm-city-banner-icon" aria-hidden="true">
						<PinIcon size={20} />
					</span>
					<div className="fm-city-banner-copy">
						<strong className="fm-city-banner-title">¿En qué ciudad estás? Elige tu ciudad</strong>
						<p className="fm-city-banner-sub">
							Te mostraremos los laboratorios con sucursal cerca de ti y precios exactos en tu zona.
						</p>
					</div>
				</div>

				<div className="fm-city-banner-actions">
					<div className="fm-city-banner-pills">
						{cities.map((city, idx) => (
							<button
								key={city.slug}
								type="button"
								className={idx === 0 ? "fm-city-banner-pill is-highlight" : "fm-city-banner-pill"}
								onClick={() => selectCity(city.slug)}
							>
								{idx === 0 ? city.shortName + " · " + city.storeCount + " suc." : city.shortName}
							</button>
						))}
						<button
							type="button"
							className="fm-city-banner-pill is-gps"
							disabled={geoStatus === "loading"}
							onClick={() => detectLocation()}
						>
							<GpsIcon size={13} />
							<span>{geoStatus === "loading" ? "Detectando..." : "Mi ubicación"}</span>
						</button>
					</div>

					<button
						type="button"
						className="fm-city-banner-mobile-btn"
						onClick={openMobileSheet}
					>
						Elegir mi ciudad →
					</button>

					<button
						type="button"
						className="fm-city-banner-close"
						onClick={dismissBanner}
						aria-label="Cerrar aviso de ciudad"
						title="Ocultar aviso"
					>
						×
					</button>
				</div>
			</div>
		</section>
	);
}
