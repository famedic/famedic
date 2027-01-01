import React, { useEffect, useLayoutEffect, useMemo, useRef, useState } from "react";
import { useCity } from "@/Contexts/CityContext";
import {
	MEXICO_BASE_PATH,
	MEXICO_MAP_VIEWBOX,
	MEXICO_STATE_PATHS,
} from "./mexicoMapPaths";

const PIN_PATH =
	"M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z";

function PinIcon({ stroke = "currentColor" }) {
	return (
		<svg
			width="16"
			height="16"
			viewBox="0 0 24 24"
			fill="none"
			stroke={stroke}
			strokeWidth="2.2"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
		>
			<path d={PIN_PATH} />
			<circle cx="12" cy="9.5" r="2.5" />
		</svg>
	);
}

const DEFAULT_CITY_COORDS = {
	chihuahua: {
		state_key: "chihuahua",
		marker_x: 37.62925598991173,
		marker_y: 22.570281124497992,
		card_x: 41,
		card_y: 3,
		zoom_scale: 1.69773,
		zoom_tx: -186.958,
		zoom_ty: 48.0636,
	},
	monterrey: {
		state_key: "nuevo_leon",
		marker_x: 58.02017654476671,
		marker_y: 40.88353413654618,
		card_x: 65,
		card_y: 30,
		zoom_scale: 2.35276,
		zoom_tx: -762.855,
		zoom_ty: -240.844,
	},
	queretaro: {
		state_key: "queretaro",
		marker_x: 58.3984867591425,
		marker_y: 66.74698795180723,
		card_x: 30,
		card_y: 58,
		zoom_scale: 3,
		zoom_tx: -1063.5,
		zoom_ty: -755.5,
	},
	cdmx: {
		state_key: "cdmx",
		marker_x: 60.88272383354351,
		marker_y: 75.28112449799195,
		card_x: 65,
		card_y: 72,
		zoom_scale: 4,
		zoom_tx: -1602,
		zoom_ty: -1249,
	},
};

function slugifyCity(name = "") {
	return String(name)
		.toLowerCase()
		.normalize("NFD")
		.replace(/[\u0300-\u036f]/g, "")
		.replace(/[^a-z0-9]+/g, "_")
		.replace(/^_|_$/g, "");
}

function toNumber(val, fallback) {
	const n = Number(val);
	return Number.isFinite(n) ? n : fallback;
}

function normalizeCity(raw, idx) {
	const slug = slugifyCity(raw?.id || raw?.name || `city_${idx}`);
	const preset =
		DEFAULT_CITY_COORDS[slug] ||
		(raw?.state_key === "nuevo_leon"
			? DEFAULT_CITY_COORDS.monterrey
			: DEFAULT_CITY_COORDS[raw?.state_key]) ||
		null;

	const markerX = toNumber(raw?.marker_x, preset ? preset.marker_x : 50);
	const markerY = toNumber(raw?.marker_y, preset ? preset.marker_y : 55);
	const cardX = toNumber(raw?.card_x, preset ? preset.card_x : Math.min(72, markerX + 5));
	const cardY = toNumber(raw?.card_y, preset ? preset.card_y : Math.max(5, markerY - 12));
	const zoomScale = toNumber(raw?.zoom_scale, preset ? preset.zoom_scale : 2.2);

	const hasExplicitTx = raw?.zoom_tx !== undefined && raw?.zoom_tx !== null && raw?.zoom_tx !== "";
	const hasExplicitTy = raw?.zoom_ty !== undefined && raw?.zoom_ty !== null && raw?.zoom_ty !== "";
	const px = (markerX / 100) * MEXICO_MAP_VIEWBOX.width;
	const py = (markerY / 100) * MEXICO_MAP_VIEWBOX.height;

	const zoomTx = hasExplicitTx
		? Number(raw.zoom_tx)
		: preset && Math.abs(markerX - preset.marker_x) < 0.05 && Math.abs(zoomScale - preset.zoom_scale) < 0.05
			? preset.zoom_tx
			: 0.41 * MEXICO_MAP_VIEWBOX.width - px * zoomScale;

	const zoomTy = hasExplicitTy
		? Number(raw.zoom_ty)
		: preset && Math.abs(markerY - preset.marker_y) < 0.05 && Math.abs(zoomScale - preset.zoom_scale) < 0.05
			? preset.zoom_ty
			: 0.48 * MEXICO_MAP_VIEWBOX.height - py * zoomScale;

	return {
		key: raw?.id || `${slug}-${idx}`,
		name: raw?.name || "Ciudad",
		labs: Array.isArray(raw?.labs) ? raw.labs.filter(Boolean) : [],
		branches_count: raw?.branches_count || "[XX]",
		state_key:
			raw?.state_key !== undefined && raw?.state_key !== null
				? raw.state_key
				: preset
					? preset.state_key
					: "",
		marker_x: markerX,
		marker_y: markerY,
		card_x: cardX,
		card_y: cardY,
		zoom_scale: zoomScale,
		zoom_tx: zoomTx,
		zoom_ty: zoomTy,
		is_active: raw?.is_active !== false,
		sort_order: toNumber(raw?.sort_order, idx),
	};
}

export default function CoverageMap({ coverage = {} }) {
	const { selectedCity, selectedCityObj, selectCity, clearCity } = useCity();
	const [selectedKey, setSelectedKey] = useState("ALL");
	const mapRef = useRef(null);


	const cities = useMemo(() => {
		const raw = Array.isArray(coverage.cities) ? coverage.cities : [];
		return raw
			.map((c, idx) => normalizeCity(c, idx))
			.filter((c) => c.is_active)
			.sort((a, b) => a.sort_order - b.sort_order);
	}, [coverage.cities]);

	useEffect(() => {
	  if (!selectedCity) { setSelectedKey("ALL"); return; }
	  const targetKey = selectedCityObj?.mapKey || selectedCity;
	  const match = cities.find((c) => c.key === targetKey || c.key === selectedCity || slugifyCity(c.name) === targetKey);
	  if (match) setSelectedKey(match.key);
	}, [selectedCity, selectedCityObj, cities]);
	const handleMapCitySelect = (key) => {
	  setSelectedKey(key);
	  if (key === "ALL") { clearCity(); }
	  else { const slugMap = { cdmx: "cdmx", monterrey: "monterrey", chihuahua: "chihuahua", queretaro: "queretaro", estado_de_mexico: "edomex", edomex: "edomex" }; selectCity(slugMap[key] || key); }
	};
	const activeCity = useMemo(() => {
		if (selectedKey === "ALL") return null;
		return cities.find((c) => c.key === selectedKey) || null;
	}, [cities, selectedKey]);

	const isAll = !activeCity;
	const viewTransform = isAll
		? { tx: 0, ty: 0, scale: 1 }
		: {
				tx: activeCity.zoom_tx,
				ty: activeCity.zoom_ty,
				scale: activeCity.zoom_scale,
		  };

	const activeStateKeys = useMemo(() => {
		const seen = new Set();
		const list = [];
		for (const city of cities) {
			if (city.state_key && MEXICO_STATE_PATHS[city.state_key] && !seen.has(city.state_key)) {
				seen.add(city.state_key);
				list.push(city.state_key);
			}
		}
		return list;
	}, [cities]);

	// Las tarjetas de ciudad tienen ancho fijo en px y se colocan en % del mapa:
	// en mapas angostos (p. ej. viewport de 320px) la tarjeta de la derecha se
	// salía del mapa y del viewport. Se desplazan lo mínimo para quedar dentro.
	useLayoutEffect(() => {
		const map = mapRef.current;
		if (!map) return undefined;
		const clamp = () => {
			const mr = map.getBoundingClientRect();
			if (!mr.width) return;
			// Límites: el viewport visible (no el mapa), para no mover tarjetas
			// que sobresalen del mapa pero siguen completamente visibles.
			const bounds = { left: 0, right: document.documentElement.clientWidth };
			for (const btn of map.querySelectorAll("button[data-cov-card]")) {
				btn.style.marginLeft = "0px";
				const br = btn.getBoundingClientRect();
				let dx = 0;
				if (br.right > bounds.right) dx = bounds.right - br.right;
				if (br.left + dx < bounds.left) dx = bounds.left - br.left;
				if (dx) btn.style.marginLeft = dx + "px";
			}
		};
		clamp();
		const ro = typeof ResizeObserver !== "undefined" ? new ResizeObserver(clamp) : null;
		ro?.observe(map);
		window.addEventListener("resize", clamp);
		const t = setTimeout(clamp, 800);
		return () => {
			clearTimeout(t);
			ro?.disconnect();
			window.removeEventListener("resize", clamp);
		};
	}, [selectedKey, cities]);

	const title = coverage.badge || "Cobertura de Laboratorios";
	const statNumber = coverage.stat_number || "+250";
	const statLabel = coverage.stat_label || "sucursales";
	const description = coverage.heading || "Presencia en\nciudades clave\nde México";
	const allTabLabel = coverage.all_tab_label || "Todas";
	const alliedLabsLabel = coverage.allied_labs_label || "Laboratorios aliados:";

	return (
		<section id="cobertura" className="fm-cov-section mx-auto max-w-[1160px] px-4 pt-16 sm:px-6 lg:px-8 lg:pt-20">
			<div
				className="fm-cov-card"
				style={{
					maxWidth: "100%",
					width: "100%",
					boxSizing: "border-box",
					padding: "clamp(24px, 4.5vw, 56px)",
					background: "rgb(244, 246, 249)",
					borderRadius: "32px",
					display: "flex",
					flexWrap: "wrap",
					gap: "44px",
					alignItems: "center",
					fontFamily: "Poppins, system-ui, sans-serif",
					color: "rgb(31, 27, 77)",
					overflow: "hidden",
				}}
			>
				{/* Left Column: Title, Stat Block, City Filter Pills */}
				<div
					className="fm-cov-left"
					style={{
						flex: "1 1 320px",
						maxWidth: "400px",
						display: "flex",
						flexDirection: "column",
						gap: "32px",
					}}
				>
					<h2
						className="fm-cov-title"
						style={{
							margin: 0,
							fontSize: "clamp(30px, 3.5vw, 42px)",
							lineHeight: 1.15,
							fontWeight: 500,
							color: "rgb(31, 27, 77)",
							whiteSpace: "pre-line",
						}}
					>
						{title}
					</h2>

					<div
						style={{
							display: "flex",
							gap: "20px",
							alignItems: "flex-start",
							minHeight: "96px",
						}}
					>
						<div style={{ display: "flex", flexDirection: "column" }}>
							<span
								style={{
									fontSize: "48px",
									fontWeight: 600,
									lineHeight: 1,
									color: "rgb(42, 155, 216)",
								}}
							>
								{isAll ? statNumber : activeCity.branches_count}
							</span>
							<span
								style={{
									fontSize: "16px",
									fontWeight: 500,
									marginTop: "6px",
									color: "rgb(31, 27, 77)",
								}}
							>
								{statLabel}
							</span>
						</div>

						<div
							style={{
								display: "flex",
								flexDirection: "column",
								gap: "10px",
								paddingTop: "4px",
							}}
						>
							<span
								style={{
									fontSize: "18px",
									fontWeight: 500,
									lineHeight: 1.3,
									color: "rgb(42, 155, 216)",
									whiteSpace: "pre-line",
								}}
							>
								{isAll
									? description
									: `en ${activeCity.name}\n${alliedLabsLabel}`}
							</span>
							{!isAll && activeCity.labs.length > 0 && (
								<span
									style={{
										display: "flex",
										flexWrap: "wrap",
										alignItems: "center",
										gap: "10px",
									}}
								>
									{activeCity.labs.map((lab, lIdx) => (
										<span
											key={lIdx}
											style={{
												fontSize: "12px",
												fontWeight: 500,
												color: "#000000",
												background: "#EEF5FB",
												borderRadius: "6px",
												padding: "3px 8px",
											}}
										>
											{lab}
										</span>
									))}
								</span>
							)}
						</div>
					</div>

					<div
						role="group"
						aria-label="Filtrar por ciudad"
						style={{ display: "flex", flexWrap: "wrap", gap: "8px" }}
					>
						<button
							type="button"
							aria-pressed={isAll}
							onClick={() => handleMapCitySelect("ALL")}
							style={{
								display: "inline-flex",
								alignItems: "center",
								gap: "6px",
								minHeight: "44px",
								padding: "0 16px",
								borderRadius: "999px",
								border: "none",
								cursor: "pointer",
								fontFamily: "inherit",
								fontSize: "15px",
								fontWeight: 500,
								transition: "background .25s, color .25s",
								background: isAll ? "rgb(31, 27, 77)" : "rgb(220, 238, 249)",
								color: isAll ? "#FFFFFF" : "rgb(31, 27, 77)",
							}}
						>
							<PinIcon />
							{allTabLabel}
						</button>

						{cities.map((city) => {
							const selected = !isAll && activeCity.key === city.key;
							return (
								<button
									key={city.key}
									type="button"
									aria-pressed={selected}
									onClick={() => handleMapCitySelect(city.key)}
									style={{
										display: "inline-flex",
										alignItems: "center",
										gap: "6px",
										minHeight: "44px",
										padding: "0 16px",
										borderRadius: "999px",
										border: "none",
										cursor: "pointer",
										fontFamily: "inherit",
										fontSize: "15px",
										fontWeight: 500,
										transition: "background .25s, color .25s",
										background: selected
											? "rgb(31, 27, 77)"
											: "rgb(220, 238, 249)",
										color: selected ? "#FFFFFF" : "rgb(31, 27, 77)",
									}}
								>
									<PinIcon />
									{city.name}
								</button>
							);
						})}
					</div>
				</div>

				{/* Right Column: Interactive Mexico SVG Map + Markers + Floating Cards */}
				<div
					className="fm-cov-map"
					style={{
						flex: "2 1 480px",
						position: "relative",
						aspectRatio: "793 / 498",
					}}
					ref={mapRef}
				>
					<svg
						viewBox="0 0 793 498"
						width="100%"
						height="100%"
						aria-hidden="true"
						style={{
							display: "block",
							overflow: "hidden",
							borderRadius: "20px",
						}}
					>
						<g
							style={{
								transform: `translate(${viewTransform.tx}px, ${viewTransform.ty}px) scale(${viewTransform.scale})`,
								transformOrigin: "0 0",
								transition: "transform .7s cubic-bezier(.4,0,.2,1)",
							}}
						>
							<path
								d={MEXICO_BASE_PATH}
								fill="rgb(220, 238, 249)"
								stroke="rgb(244, 246, 249)"
								strokeWidth="1"
								vectorEffect="non-scaling-stroke"
							/>
							{activeStateKeys.map((stateKey) => {
								const highlighted =
									isAll || activeCity.state_key === stateKey;
								return (
									<path
										key={stateKey}
										d={MEXICO_STATE_PATHS[stateKey].d}
										fill={
											highlighted
												? "rgb(42, 155, 216)"
												: "rgb(169, 211, 238)"
										}
										stroke="#FFFFFF"
										strokeWidth="1.5"
										vectorEffect="non-scaling-stroke"
										style={{ transition: "fill .5s" }}
									/>
								);
							})}
						</g>
					</svg>

					{cities.map((city) => {
						const selected = !isAll && activeCity.key === city.key;
						const visible = isAll || selected;

						const px = (city.marker_x / 100) * MEXICO_MAP_VIEWBOX.width;
						const py = (city.marker_y / 100) * MEXICO_MAP_VIEWBOX.height;
						const dotLeft = isAll
							? city.marker_x
							: ((px * viewTransform.scale + viewTransform.tx) /
									MEXICO_MAP_VIEWBOX.width) *
							  100;
						const dotTop = isAll
							? city.marker_y
							: ((py * viewTransform.scale + viewTransform.ty) /
									MEXICO_MAP_VIEWBOX.height) *
							  100;

						const cardLeft = isAll ? city.card_x : dotLeft + 4;
						const cardTop = isAll ? city.card_y : dotTop - 12;

						return (
							<div key={city.key}>
								<span
									aria-hidden="true"
									style={{
										position: "absolute",
										left: `${dotLeft}%`,
										top: `${dotTop}%`,
										width: "14px",
										height: "14px",
										margin: "-7px 0 0 -7px",
										borderRadius: "50%",
										background: "rgb(31, 27, 77)",
										border: "3px solid #FFFFFF",
										boxShadow: "0 0 0 6px rgba(31,27,77,.15)",
										pointerEvents: "none",
										opacity: visible ? 1 : 0,
										transition:
											"left .7s cubic-bezier(.4,0,.2,1), top .7s cubic-bezier(.4,0,.2,1), opacity .4s",
									}}
								/>
								<button
									type="button"
									data-cov-card=""
									aria-label={`Ver cobertura en ${city.name}`}
									onClick={() => handleMapCitySelect(city.key)}
									style={{
										position: "absolute",
										left: `${cardLeft}%`,
										top: `${cardTop}%`,
										display: "flex",
										flexDirection: "column",
										alignItems: "flex-start",
										gap: "8px",
										textAlign: "left",
										background: "#FFFFFF",
										border: "1px solid #E3ECF4",
										borderRadius: "14px",
										fontFamily: "inherit",
										padding: "10px 14px",
										boxShadow: "0 6px 20px rgba(31,27,77,.08)",
										cursor: "pointer",
										opacity: visible ? 1 : 0,
										pointerEvents: visible ? "auto" : "none",
										transition:
											"left .7s cubic-bezier(.4,0,.2,1), top .7s cubic-bezier(.4,0,.2,1), opacity .4s",
									}}
								>
									<span
										style={{
											display: "flex",
											alignItems: "center",
											gap: "6px",
											fontSize: "14px",
											fontWeight: 600,
											color: "rgb(31, 27, 77)",
										}}
									>
										<PinIcon stroke="rgb(42, 155, 216)" />
										{city.name}
									</span>

									{selected && (
										<span
											style={{
												fontSize: "13px",
												color: "rgb(31, 27, 77)",
											}}
										>
											<b
												style={{
													fontSize: "22px",
													color: "rgb(42, 155, 216)",
													fontWeight: 600,
												}}
											>
												{city.branches_count}
											</b>{" "}
											{statLabel}
										</span>
									)}

									<span
										style={{
											display: "flex",
											flexWrap: "wrap",
											alignItems: "center",
											gap: "10px",
										}}
									>
										{city.labs.map((lab, lIdx) => (
											<span
												key={lIdx}
												style={{
													fontSize: "12px",
													fontWeight: 500,
													color: "#000000",
													background: "#EEF5FB",
													borderRadius: "6px",
													padding: "3px 8px",
												}}
											>
												{lab}
											</span>
										))}
									</span>
								</button>
							</div>
						);
					})}
				</div>
			</div>
		</section>
	);
}
