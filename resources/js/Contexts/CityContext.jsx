import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { usePage } from "@inertiajs/react";

const CityContext = createContext(null);

const STORAGE_CITY_KEY = "famedic_city";
const STORAGE_BANNER_DISMISSED_KEY = "famedic_city_banner_dismissed";
const PROMPT_DISMISS_COOKIE = "famedic_city_prompt_dismissed_at";
const PROMPT_DISMISS_DAYS = 7;

function readCookie(name) {
	if (typeof document === "undefined") return null;
	const match = document.cookie.match(new RegExp("(?:^|; )" + name + "=([^;]*)"));
	return match ? decodeURIComponent(match[1]) : null;
}

/** El aviso se vuelve a mostrar 7 días después de cerrarlo. */
function isPromptDismissedRecently() {
	if (typeof window === "undefined") return false;
	let raw = null;
	try {
		raw = window.localStorage.getItem(PROMPT_DISMISS_COOKIE);
	} catch {}
	if (!raw) raw = readCookie(PROMPT_DISMISS_COOKIE);
	const ts = Number(raw);
	if (!ts || Number.isNaN(ts)) return false;
	return Date.now() - ts < PROMPT_DISMISS_DAYS * 24 * 60 * 60 * 1000;
}
const STORAGE_COORDS_KEY = "famedic_coords";

function readCsrfToken() {
	const meta = document.querySelector('meta[name="csrf-token"]');
	if (meta?.content) return meta.content;
	const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
	return match ? decodeURIComponent(match[1]) : "";
}

function haversineKm(lat1, lon1, lat2, lon2) {
	const toRad = (deg) => (deg * Math.PI) / 180;
	const R = 6371;
	const dLat = toRad(lat2 - lat1);
	const dLon = toRad(lon2 - lon1);
	const a =
		Math.sin(dLat / 2) ** 2 +
		Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
	return 2 * R * Math.asin(Math.min(1, Math.sqrt(a)));
}

export function CityProvider({ children, initialCityOverride = undefined }) {
	const pageProps = usePage().props;
	const serverCtx = pageProps?.cityContext || { selectedCity: null, cities: [], brands: {} };
	const cities = Array.isArray(serverCtx.cities) ? serverCtx.cities : [];
	const brands = serverCtx.brands || {};

	const resolveInitialCity = () => {
		if (initialCityOverride !== undefined) return initialCityOverride;
		if (serverCtx.selectedCity) return serverCtx.selectedCity;
		if (typeof window !== "undefined") {
			const stored = window.localStorage.getItem(STORAGE_CITY_KEY);
			if (stored && stored !== "none" && cities.some((c) => c.slug === stored)) {
				return stored;
			}
		}
		return null;
	};

	const [selectedCity, setSelectedCity] = useState(resolveInitialCity);
	const [bannerDismissed, setBannerDismissed] = useState(isPromptDismissedRecently);
	const [promptOpen, setPromptOpen] = useState(false);
	const [mobileSheetOpen, setMobileSheetOpen] = useState(false);
	const [geoStatus, setGeoStatus] = useState("idle");
	const [geoMessage, setGeoMessage] = useState("");
	const [userCoords, setUserCoords] = useState(() => {
		if (typeof window === "undefined") return null;
		try {
			const raw = window.localStorage.getItem(STORAGE_COORDS_KEY);
			if (!raw) return null;
			const parsed = JSON.parse(raw);
			if (parsed && typeof parsed.lat === "number" && typeof parsed.lng === "number") return parsed;
		} catch {}
		return null;
	});

	useEffect(() => {
		if (initialCityOverride !== undefined) {
			setSelectedCity(initialCityOverride);
		} else if (serverCtx.selectedCity !== undefined && serverCtx.selectedCity !== null) {
			setSelectedCity(serverCtx.selectedCity);
		}
	}, [serverCtx.selectedCity, initialCityOverride]);

	const persistCity = useCallback((slugOrNull) => {
		if (typeof window !== "undefined") {
			window.localStorage.setItem(STORAGE_CITY_KEY, slugOrNull || "none");
			const val = encodeURIComponent(slugOrNull || "none");
			document.cookie = "famedic_city=" + val + "; path=/; max-age=" + (60 * 60 * 24 * 180) + "; SameSite=Lax";
		}

		const token = readCsrfToken();
		fetch("/ubicacion/ciudad", {
			method: "POST",
			headers: {
				"Content-Type": "application/json",
				Accept: "application/json",
				...(token ? { "X-CSRF-TOKEN": token, "X-XSRF-TOKEN": token } : {}),
			},
			credentials: "same-origin",
			body: JSON.stringify({ city: slugOrNull }),
		}).catch(() => {});
	}, []);

	const selectCity = useCallback(
		(slugOrNull) => {
			const normalized = slugOrNull && cities.some((c) => c.slug === slugOrNull) ? slugOrNull : null;
			setSelectedCity(normalized);
			setPromptOpen(false);
			persistCity(normalized);
			setGeoMessage("");
		},
		[cities, persistCity]
	);

	const clearCity = useCallback(() => {
		setSelectedCity(null);
		persistCity(null);
	}, [persistCity]);

	const dismissBanner = useCallback(() => {
		setBannerDismissed(true);
		setPromptOpen(false);
		if (typeof window !== "undefined") {
			const now = String(Date.now());
			try {
				window.localStorage.setItem(PROMPT_DISMISS_COOKIE, now);
				window.localStorage.removeItem(STORAGE_BANNER_DISMISSED_KEY);
			} catch {}
			document.cookie = PROMPT_DISMISS_COOKIE + "=" + now + "; path=/; max-age=" + (60 * 60 * 24 * 30) + "; SameSite=Lax";
		}
	}, []);

	const detectLocation = useCallback(
		(onFound) => {
			if (typeof navigator === "undefined" || !navigator.geolocation) {
				setGeoStatus("error");
				setGeoMessage("Tu navegador no soporta geolocalización. Elige tu ciudad de la lista.");
				return;
			}
			setGeoStatus("loading");
			setGeoMessage("Detectando tu ubicación...");
			navigator.geolocation.getCurrentPosition(
				(pos) => {
					const { latitude, longitude } = pos.coords;
					const nextCoords = { lat: latitude, lng: longitude };
					setUserCoords(nextCoords);
					if (typeof window !== "undefined") {
						window.localStorage.setItem(STORAGE_COORDS_KEY, JSON.stringify(nextCoords));
						document.cookie = "famedic_coords=" + encodeURIComponent(latitude.toFixed(5) + "," + longitude.toFixed(5)) + "; path=/; max-age=" + (60 * 60 * 24 * 30) + "; SameSite=Lax";
					}
					let best = null;
					let bestDist = Infinity;
					for (const c of cities) {
						const d = haversineKm(latitude, longitude, Number(c.lat), Number(c.lng));
						if (d < bestDist) {
							bestDist = d;
							best = c;
						}
					}
					if (best) {
						selectCity(best.slug);
						setGeoStatus("done");
						setGeoMessage("Ubicación detectada: " + best.shortName);
						if (typeof onFound === "function") onFound(best);
					} else {
						setGeoStatus("error");
						setGeoMessage("No encontramos una ciudad cercana.");
					}
				},
				() => {
					setGeoStatus("error");
					setGeoMessage("No se pudo acceder a tu ubicación. Selecciona tu ciudad manualmente.");
				},
				{ enableHighAccuracy: false, timeout: 8000, maximumAge: 300000 }
			);
		},
		[cities, selectCity]
	);

	const selectedCityObj = useMemo(
		() => cities.find((c) => c.slug === selectedCity) || null,
		[cities, selectedCity]
	);

	const getNearestBranch = useCallback(
		(cityObj, brandVal) => {
			if (!cityObj || !brandVal) return null;
			const list = cityObj.storesByBrand?.[brandVal];
			if (!Array.isArray(list) || list.length === 0) {
				return cityObj.sampleBranches?.[brandVal] || cityObj.fallbackBranch || null;
			}
			const refLat = userCoords ? userCoords.lat : Number(cityObj.lat);
			const refLng = userCoords ? userCoords.lng : Number(cityObj.lng);
			let best = null;
			let bestD = Infinity;
			for (const s of list) {
				if (typeof s.lat === "number" && typeof s.lng === "number") {
					const d = haversineKm(refLat, refLng, s.lat, s.lng);
					if (d < bestD) {
						bestD = d;
						best = s.name;
					}
				}
			}
			return best || list[0]?.name || cityObj.sampleBranches?.[brandVal] || cityObj.fallbackBranch || null;
		},
		[userCoords]
	);

	const value = useMemo(
		() => ({
			selectedCity,
			selectedCityObj,
			cities,
			brands,
			selectCity,
			clearCity,
			detectLocation,
			geoStatus,
			geoMessage,
			userCoords,
			getNearestBranch,
			bannerDismissed,
			dismissBanner,
			promptOpen,
			openPrompt: () => setPromptOpen(true),
			closePrompt: () => setPromptOpen(false),
			mobileSheetOpen,
			openMobileSheet: () => setMobileSheetOpen(true),
			closeMobileSheet: () => setMobileSheetOpen(false),
		}),
		[
			selectedCity,
			selectedCityObj,
			cities,
			brands,
			selectCity,
			clearCity,
			detectLocation,
			geoStatus,
			geoMessage,
			userCoords,
			getNearestBranch,
			bannerDismissed,
			dismissBanner,
			promptOpen,
			mobileSheetOpen,
		]
	);

	return <CityContext.Provider value={value}>{children}</CityContext.Provider>;
}

export function useCity() {
	const ctx = useContext(CityContext);
	if (!ctx) {
		return {
			selectedCity: null,
			selectedCityObj: null,
			cities: [],
			brands: {},
			selectCity: () => {},
			clearCity: () => {},
			detectLocation: () => {},
			geoStatus: "idle",
			geoMessage: "",
			userCoords: null,
			getNearestBranch: () => null,
			bannerDismissed: true,
			dismissBanner: () => {},
			promptOpen: false,
			openPrompt: () => {},
			closePrompt: () => {},
			mobileSheetOpen: false,
			openMobileSheet: () => {},
			closeMobileSheet: () => {},
		};
	}
	return ctx;
}
