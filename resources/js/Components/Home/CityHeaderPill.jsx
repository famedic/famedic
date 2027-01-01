import { useEffect, useMemo, useRef, useState } from "react";
import clsx from "clsx";
import { useCity } from "@/Contexts/CityContext";
import LabBrandLogo from "@/Components/Home/LabBrandLogo";

export function PinIcon({ size = 15, className = "" }) {
	return (
		<svg
			width={size}
			height={size}
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="2.2"
			strokeLinecap="round"
			strokeLinejoin="round"
			className={className}
			aria-hidden="true"
		>
			<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z" />
			<circle cx="12" cy="9.5" r="2.5" />
		</svg>
	);
}

export function GpsIcon({ size = 15, className = "" }) {
	return (
		<svg
			width={size}
			height={size}
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="2.2"
			strokeLinecap="round"
			strokeLinejoin="round"
			className={className}
			aria-hidden="true"
		>
			<circle cx="12" cy="12" r="3" />
			<path d="M12 2v3M12 19v3M2 12h3M19 12h3" />
			<circle cx="12" cy="12" r="7" />
		</svg>
	);
}

export default function CityHeaderPill({ onCityChanged = null }) {
	const {
		selectedCity,
		selectedCityObj,
		cities,
		selectCity,
		clearCity,
		detectLocation,
		geoStatus,
		geoMessage,
		openMobileSheet,
	} = useCity();

	const [open, setOpen] = useState(false);
	const [search, setSearch] = useState("");
	const containerRef = useRef(null);

	useEffect(() => {
		if (!open) return undefined;
		const onDocClick = (e) => {
			if (containerRef.current && !containerRef.current.contains(e.target)) {
				setOpen(false);
			}
		};
		const onKey = (e) => {
			if (e.key === "Escape") setOpen(false);
		};
		document.addEventListener("mousedown", onDocClick);
		window.addEventListener("keydown", onKey);
		return () => {
			document.removeEventListener("mousedown", onDocClick);
			window.removeEventListener("keydown", onKey);
		};
	}, [open]);

	const filtered = useMemo(() => {
		const q = search.trim().toLowerCase();
		if (!q) return cities;
		return cities.filter((c) => {
			const hay = [c.name, c.displayName, c.shortName, (c.brandLabels || []).join(" ")].join(" ").toLowerCase();
			return hay.includes(q);
		});
	}, [cities, search]);

	const handlePick = (slug) => {
		selectCity(slug);
		setOpen(false);
		setSearch("");
		if (typeof onCityChanged === "function") onCityChanged(slug);
	};

	const handleClear = () => {
		clearCity();
		setOpen(false);
		setSearch("");
		if (typeof onCityChanged === "function") onCityChanged(null);
	};

	const pillMeta = selectedCityObj
		? selectedCityObj.brands.length > 1
			? selectedCityObj.brands.length + " labs"
			: selectedCityObj.storeCount + " suc."
		: null;

	return (
		<div className="fm-city-pill-wrap" ref={containerRef}>
			<button
				type="button"
				className={clsx("fm-city-pill fm-city-pill--desktop", selectedCityObj && "is-selected")}
				onClick={() => setOpen((v) => !v)}
				aria-expanded={open}
				aria-haspopup="listbox"
				data-testid="city-header-pill"
			>
				<PinIcon size={15} className="fm-city-pill-pin" />
				<span className="fm-city-pill-name">
					{selectedCityObj ? selectedCityObj.shortName : "Elige tu ciudad"}
				</span>
				{pillMeta && <span className="fm-city-pill-meta">· {pillMeta}</span>}
				<span className="fm-city-pill-caret" aria-hidden="true">▾</span>
			</button>

			<button
				type="button"
				className={clsx("fm-city-pill fm-city-pill--mobile", selectedCityObj && "is-selected")}
				onClick={openMobileSheet}
				aria-label="Seleccionar ciudad"
				data-testid="city-header-pill-mobile"
			>
				<PinIcon size={14} className="fm-city-pill-pin" />
				<span className="fm-city-pill-name">
					{selectedCityObj ? selectedCityObj.shortName : "Ciudad"}
				</span>
				<span className="fm-city-pill-caret" aria-hidden="true">▾</span>
			</button>

			{open && (
				<div className="fm-city-dropdown" role="dialog" aria-label="Selector de ciudad">
					<div className="fm-city-dd-title">Selecciona tu ciudad para ver precios y sucursales</div>
					<div className="fm-city-dd-search">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden="true">
							<circle cx="11" cy="11" r="7" />
							<path d="M20 20l-3.5-3.5" strokeLinecap="round" />
						</svg>
						<input
							type="text"
							value={search}
							onChange={(e) => setSearch(e.target.value)}
							placeholder="Buscar ciudad o estado..."
							aria-label="Buscar ciudad o estado"
						/>
					</div>

					<button
						type="button"
						className="fm-city-dd-gps"
						disabled={geoStatus === "loading"}
						onClick={() =>
							detectLocation((found) => {
								setOpen(false);
								if (typeof onCityChanged === "function") onCityChanged(found.slug);
							})
						}
					>
						<span className="fm-city-dd-gps-icon" aria-hidden="true">
							<GpsIcon size={14} />
						</span>
						<span>
							{geoStatus === "loading" ? "Detectando ubicación..." : "Usar mi ubicación actual (GPS)"}
						</span>
					</button>
					{geoMessage && geoStatus === "error" && (
						<p className="fm-city-dd-msg">{geoMessage}</p>
					)}

					<div className="fm-city-dd-list" role="listbox">
						{filtered.map((city) => {
							const active = city.slug === selectedCity;
							return (
								<button
									key={city.slug}
									type="button"
									role="option"
									aria-selected={active}
									className={clsx("fm-city-dd-item", active && "is-active")}
									onClick={() => handlePick(city.slug)}
								>
									<span className="fm-city-dd-item-left">
										<span className="fm-city-dd-item-name">{city.displayName}</span>
										<span className="fm-city-dd-logos">{(city.brandDetails && city.brandDetails.length > 0 ? city.brandDetails : (city.brandLabels || []).map((l) => ({ value: l, label: l, logoUrl: null }))).map((b) => (<LabBrandLogo key={b.value} logoUrl={b.logoUrl} label={b.label} color={b.color} size="xs" />))}</span>
									</span>
									<span className={clsx("fm-city-dd-count", active && "is-active")}>
										{city.storeCount} suc.{active ? " ✓" : ""}
									</span>
								</button>
							);
						})}

						{filtered.length === 0 && (
							<div className="fm-city-dd-empty">
								<p>Aún no tenemos cobertura en "{search.trim()}".</p>
								<a
									href={"/paquetes?ciudad=" + encodeURIComponent(search.trim())}
									className="fm-city-dd-empty-link"
									onClick={() => setOpen(false)}
								>
									Ver opciones cercanas o avisarme →
								</a>
							</div>
						)}
					</div>

					{selectedCityObj && (
						<button type="button" className="fm-city-dd-all" onClick={handleClear}>
							Ver catálogo general de todo México (precios desde)
						</button>
					)}
				</div>
			)}
		</div>
	);
}

export function CityMobileSheet({ onCityChanged = null }) {
	const {
		selectedCity,
		cities,
		selectCity,
		clearCity,
		detectLocation,
		geoStatus,
		geoMessage,
		mobileSheetOpen,
		closeMobileSheet,
	} = useCity();

	const [search, setSearch] = useState("");
	const [draftCity, setDraftCity] = useState(selectedCity || cities[0]?.slug || "cdmx");

	useEffect(() => {
		if (mobileSheetOpen) {
			setDraftCity(selectedCity || cities[0]?.slug || "cdmx");
			setSearch("");
		}
	}, [mobileSheetOpen, selectedCity, cities]);

	useEffect(() => {
		if (!mobileSheetOpen) return undefined;
		const onKey = (e) => {
			if (e.key === "Escape") closeMobileSheet();
		};
		window.addEventListener("keydown", onKey);
		return () => window.removeEventListener("keydown", onKey);
	}, [mobileSheetOpen, closeMobileSheet]);

	if (!mobileSheetOpen) return null;

	const filtered = cities.filter((c) => {
		const q = search.trim().toLowerCase();
		if (!q) return true;
		return [c.name, c.displayName, c.shortName, (c.brandLabels || []).join(" ")].join(" ").toLowerCase().includes(q);
	});

	const draftObj = cities.find((c) => c.slug === draftCity) || cities[0];

	const handleConfirm = () => {
		if (draftObj) {
			selectCity(draftObj.slug);
			if (typeof onCityChanged === "function") onCityChanged(draftObj.slug);
		}
		closeMobileSheet();
	};

	const handleAllMexico = () => {
		clearCity();
		if (typeof onCityChanged === "function") onCityChanged(null);
		closeMobileSheet();
	};

	return (
		<div className="fm-city-sheet-backdrop" onClick={closeMobileSheet} role="presentation">
			<div
				className="fm-city-sheet"
				role="dialog"
				aria-modal="true"
				aria-label="¿En qué ciudad estás?"
				onClick={(e) => e.stopPropagation()}
			>
				<div className="fm-city-sheet-handle" aria-hidden="true" />
				<div className="fm-city-sheet-head">
					<div>
						<h3 className="fm-city-sheet-title">¿En qué ciudad estás?</h3>
						<p className="fm-city-sheet-sub">
							Verás los laboratorios y precios de paquetes disponibles en tu zona.
						</p>
					</div>
					<button
						type="button"
						className="fm-city-sheet-close"
						onClick={closeMobileSheet}
						aria-label="Cerrar"
					>
						×
					</button>
				</div>

				<button
					type="button"
					className="fm-city-sheet-gps"
					disabled={geoStatus === "loading"}
					onClick={() =>
						detectLocation((found) => {
							setDraftCity(found.slug);
							closeMobileSheet();
							if (typeof onCityChanged === "function") onCityChanged(found.slug);
						})
					}
				>
					<GpsIcon size={16} />
					<span>{geoStatus === "loading" ? "Detectando ubicación..." : "Usar mi ubicación actual"}</span>
				</button>
				{geoMessage && geoStatus === "error" && (
					<p className="fm-city-dd-msg">{geoMessage}</p>
				)}

				<div className="fm-city-dd-search fm-city-sheet-search">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden="true">
						<circle cx="11" cy="11" r="7" />
						<path d="M20 20l-3.5-3.5" strokeLinecap="round" />
					</svg>
					<input
						type="text"
						value={search}
						onChange={(e) => setSearch(e.target.value)}
						placeholder="Buscar ciudad..."
						aria-label="Buscar ciudad"
					/>
				</div>

				<div className="fm-city-sheet-list">
					{filtered.map((city) => {
						const active = city.slug === draftCity;
						return (
							<button
								key={city.slug}
								type="button"
								className={clsx("fm-city-sheet-card", active && "is-active")}
								onClick={() => setDraftCity(city.slug)}
							>
								<span className="fm-city-dd-item-left">
									<span className="fm-city-dd-item-name">{city.displayName}</span>
									<span className="fm-city-dd-logos">{(city.brandDetails && city.brandDetails.length > 0 ? city.brandDetails : (city.brandLabels || []).map((l) => ({ value: l, label: l, logoUrl: null }))).map((b) => (<LabBrandLogo key={b.value} logoUrl={b.logoUrl} label={b.label} color={b.color} size="xs" />))}</span>
								</span>
								<span className={clsx("fm-city-dd-count", active && "is-active")}>
									{city.storeCount} suc.{active ? " ✓" : ""}
								</span>
							</button>
						);
					})}
				</div>

				<button type="button" className="fm-city-sheet-cta" onClick={handleConfirm}>
					Ver laboratorios en {draftObj ? draftObj.shortName : "tu ciudad"}
				</button>
				<button type="button" className="fm-city-sheet-all" onClick={handleAllMexico}>
					Ver catálogo general de todo México
				</button>
			</div>
		</div>
	);
}
