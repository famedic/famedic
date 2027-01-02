import { useState } from "react";
import clsx from "clsx";
import { useCity } from "@/Contexts/CityContext";
import { GpsIcon, PinIcon } from "@/Components/Home/CityHeaderPill";

/** Preferencia "Ciudad preferida" en /user. Usa el mismo endpoint que el selector del menú. */
export default function PreferredCitySetting() {
	const { selectedCity, selectedCityObj, cities, selectCity, clearCity, detectLocation, geoStatus, geoMessage } = useCity();
	const [saved, setSaved] = useState(false);

	const choose = (slug) => {
		if (slug) selectCity(slug);
		else clearCity();
		setSaved(true);
		window.setTimeout(() => setSaved(false), 2600);
	};

	return (
		<section id="ciudad-preferida" className="fm-acct-section fm-acct-city" aria-labelledby="fm-acct-city-title" data-testid="preferred-city-setting">
			<div className="fm-acct-section-head">
				<h2 id="fm-acct-city-title">Ciudad preferida</h2>
				<p>La usamos para mostrarte precios, paquetes y sucursales de tu zona. Se guarda en tu cuenta y se aplica cuando inicias sesión.</p>
			</div>
			<div className="fm-acct-city-current">
				<span className="fm-acct-city-pin" aria-hidden="true">
					<PinIcon size={18} />
				</span>
				<span className="fm-acct-city-current-text">
					<span>Ciudad actual</span>
					<strong>{selectedCityObj ? selectedCityObj.displayName || selectedCityObj.shortName : "Sin ciudad preferida"}</strong>
				</span>
				{saved && (
					<span className="fm-acct-city-saved" role="status">
						Guardado ✓
					</span>
				)}
			</div>
			<div className="fm-acct-city-zones" role="group" aria-label="Elige tu ciudad preferida">
				{cities.map((city) => (
					<button
						key={city.slug}
						type="button"
						className={clsx("fm-acct-city-zone", city.slug === selectedCity && "is-active")}
						aria-pressed={city.slug === selectedCity}
						onClick={() => choose(city.slug)}
					>
						{city.displayName || city.shortName}
						{city.slug === selectedCity ? " ✓" : ""}
					</button>
				))}
			</div>
			<div className="fm-acct-city-actions">
				<button
					type="button"
					className="fm-acct-city-gps"
					disabled={geoStatus === "loading"}
					onClick={() =>
						detectLocation(() => {
							setSaved(true);
							window.setTimeout(() => setSaved(false), 2600);
						})
					}
				>
					<GpsIcon size={14} />
					<span>{geoStatus === "loading" ? "Detectando..." : "Usar mi ubicación"}</span>
				</button>
				{selectedCityObj && (
					<button type="button" className="fm-acct-city-clear" onClick={() => choose(null)}>
						Quitar ciudad preferida
					</button>
				)}
			</div>
			{geoMessage && geoStatus === "error" && <p className="fm-acct-city-msg">{geoMessage}</p>}
		</section>
	);
}
