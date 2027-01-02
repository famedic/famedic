import { useEffect, useRef } from "react";
import { router, usePage } from "@inertiajs/react";
import clsx from "clsx";
import { useCity } from "@/Contexts/CityContext";
import { GpsIcon, PinIcon } from "@/Components/Home/CityHeaderPill";

/**
 * Aviso compacto "¿En qué ciudad te atendemos?".
 * - variant="floating": tarjeta junto al chip de ciudad del encabezado (escritorio)
 *   o debajo del encabezado (móvil). No bloquea la página.
 * - variant="inline": bloque dentro de páginas que dependen de la ciudad
 *   (/paquetes, portal /home). Se muestra aunque el aviso flotante se haya cerrado.
 */
export default function CityFirstVisitBanner({ variant = "floating" }) {
	const {
		selectedCity,
		cities,
		selectCity,
		detectLocation,
		geoStatus,
		geoMessage,
		bannerDismissed,
		dismissBanner,
		promptOpen,
		closePrompt,
	} = useCity();
	const page = usePage();
	const isLoggedIn = Boolean(page.props?.auth?.user);
	const path = String(page.url || "").split("?")[0];
	const ref = useRef(null);

	const isInline = variant === "inline";
	// En /paquetes y en el portal /home el aviso va en línea, no flotando.
	const inlineHandledHere = path.startsWith("/paquetes") || (isLoggedIn && path === "/home");
	const visible =
		!selectedCity &&
		cities.length > 0 &&
		(isInline || (!inlineHandledHere && (!bannerDismissed || promptOpen)));

	useEffect(() => {
		if (!visible || isInline) return undefined;
		const onKey = (e) => {
			if (e.key === "Escape") {
				if (promptOpen) closePrompt();
				else dismissBanner();
			}
		};
		window.addEventListener("keydown", onKey);
		return () => window.removeEventListener("keydown", onKey);
	}, [visible, isInline, promptOpen, closePrompt, dismissBanner]);

	if (!visible) return null;

	const pick = (slug) => {
		selectCity(slug);
		if (path.startsWith("/paquetes")) {
			router.get("/paquetes", { ciudad: slug }, { preserveScroll: true });
		} else if (path === "/home") {
			router.reload({ only: ["activeCity", "recommendedPackages", "totalCityPackagesCount"] });
		}
	};

	return (
		<div
			ref={ref}
			className={clsx("fm-city-ask", isInline ? "fm-city-ask--inline" : "fm-city-ask--floating")}
			role={isInline ? "region" : "dialog"}
			aria-label="¿En qué ciudad te atendemos?"
			data-testid={isInline ? "city-inline-prompt" : "city-first-visit-banner"}
		>
			{!isInline && <span className="fm-city-ask-arrow" aria-hidden="true" />}
			<div className="fm-city-ask-head">
				<span className="fm-city-ask-icon" aria-hidden="true">
					<PinIcon size={18} />
				</span>
				<div className="fm-city-ask-copy">
					<strong className="fm-city-ask-title">¿En qué ciudad te atendemos?</strong>
					<p className="fm-city-ask-sub">
						{isLoggedIn
							? "La guardaremos como tu ciudad preferida para mostrarte precios y sucursales de tu zona."
							: "Te mostramos precios y sucursales de laboratorios cerca de ti."}
					</p>
				</div>
				{!isInline && (
					<button
						type="button"
						className="fm-city-ask-close"
						onClick={dismissBanner}
						aria-label="Ahora no, cerrar aviso de ciudad"
						title="Ahora no"
					>
						×
					</button>
				)}
			</div>

			<div className="fm-city-ask-zones">
				{cities.map((city) => (
					<button key={city.slug} type="button" className="fm-city-ask-zone" onClick={() => pick(city.slug)}>
						{city.shortName}
					</button>
				))}
			</div>

			<div className="fm-city-ask-foot">
				<button
					type="button"
					className="fm-city-ask-gps"
					disabled={geoStatus === "loading"}
					onClick={() => detectLocation()}
				>
					<GpsIcon size={14} />
					<span>{geoStatus === "loading" ? "Detectando..." : "Usar mi ubicación"}</span>
				</button>
				{!isInline && (
					<button type="button" className="fm-city-ask-later" onClick={dismissBanner}>
						Ahora no
					</button>
				)}
			</div>
			{geoMessage && geoStatus === "error" && <p className="fm-city-ask-msg">{geoMessage}</p>}
		</div>
	);
}
