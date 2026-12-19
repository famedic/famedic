import { useEffect, useRef } from "react";

function getCsrfToken() {
	if (typeof document === "undefined") return "";
	const meta = document.querySelector('meta[name="csrf-token"]');
	return meta ? meta.getAttribute("content") || "" : "";
}

function createSessionKey() {
	if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
		return crypto.randomUUID().replace(/-/g, "").slice(0, 32);
	}
	return Date.now().toString(36) + Math.random().toString(36).slice(2, 14);
}

function sendBlogEvent(slug, payload) {
	if (!slug || typeof window === "undefined") return;

	let url;
	try {
		url = route("blog.articles.events.store", slug);
	} catch {
		url = "/educacion-en-salud/" + encodeURIComponent(slug) + "/eventos";
	}

	const body = JSON.stringify(payload);
	const csrfToken = getCsrfToken();

	try {
		fetch(url, {
			method: "POST",
			keepalive: true,
			credentials: "same-origin",
			headers: {
				"Content-Type": "application/json",
				Accept: "application/json",
				"X-Requested-With": "XMLHttpRequest",
				...(csrfToken ? { "X-CSRF-TOKEN": csrfToken } : {}),
			},
			body,
		}).catch(() => {});
	} catch {
		// Silencioso: la analítica nunca debe interrumpir la lectura.
	}
}

/**
 * Tracker ligero y privado (sin scripts externos) para artículos de Educación en Salud:
 * - Registra 1 vista por carga (deduplicada en servidor por 30 min).
 * - Mide profundidad real de scroll sobre el artículo y tiempo activo (pausa en pestaña oculta).
 * - Dispara read_complete una sola vez al alcanzar >= 75% de scroll y >= 8 s activos.
 * - Envía read_progress con keepalive: true al cambiar visibilidad o salir.
 * - Captura clics en CTAs marcados con data-blog-cta-position o data-blog-cta.
 */
export default function ArticleAnalyticsTracker({ articleSlug, preview = false, articleRef }) {
	const sessionKeyRef = useRef(null);

	useEffect(() => {
		if (preview || !articleSlug || typeof window === "undefined" || typeof document === "undefined") {
			return undefined;
		}

		const sessionKey = createSessionKey();
		sessionKeyRef.current = sessionKey;

		const params = new URLSearchParams(window.location.search);
		const utmSource = params.get("utm_source") || undefined;
		const utmMedium = params.get("utm_medium") || undefined;
		const referrer = document.referrer || undefined;

		// 1. Registrar vista inicial una sola vez por montaje.
		sendBlogEvent(articleSlug, {
			event_type: "view",
			session_key: sessionKey,
			referrer,
			utm_source: utmSource,
			utm_medium: utmMedium,
		});

		// 2. Medición de tiempo activo y profundidad de scroll.
		let activeMs = 0;
		let lastTick = document.visibilityState === "visible" ? Date.now() : null;
		let maxScrollDepth = 0;
		let readCompleteSent = false;
		let lastReportedDepth = 0;
		let lastReportedSeconds = 0;

		const getActiveSeconds = () => {
			const extra = lastTick !== null ? Math.max(0, Date.now() - lastTick) : 0;
			return Math.min(3600, Math.floor((activeMs + extra) / 1000));
		};

		const measureScrollDepth = () => {
			const el = articleRef?.current;
			let percent = 0;

			if (el) {
				const rect = el.getBoundingClientRect();
				const totalHeight = Math.max(1, el.offsetHeight);
				const viewedBottom = window.innerHeight - rect.top;
				percent = Math.round((viewedBottom / totalHeight) * 100);
			} else {
				const docHeight = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
				percent = Math.round((window.scrollY / docHeight) * 100);
			}

			percent = Math.max(0, Math.min(100, percent));
			if (percent > maxScrollDepth) {
				maxScrollDepth = percent;
			}
			return maxScrollDepth;
		};

		const maybeSendReadComplete = () => {
			if (readCompleteSent) return;
			const depth = measureScrollDepth();
			const seconds = getActiveSeconds();
			if (depth >= 75 && seconds >= 8) {
				readCompleteSent = true;
				lastReportedDepth = depth;
				lastReportedSeconds = seconds;
				sendBlogEvent(articleSlug, {
					event_type: "read_complete",
					session_key: sessionKey,
					scroll_depth: depth,
					read_seconds: seconds,
				});
			}
		};

		const flushProgress = () => {
			const depth = measureScrollDepth();
			const seconds = getActiveSeconds();
			if (depth <= 0 && seconds < 3) return;
			if (depth <= lastReportedDepth && seconds <= lastReportedSeconds + 2) return;

			lastReportedDepth = Math.max(lastReportedDepth, depth);
			lastReportedSeconds = Math.max(lastReportedSeconds, seconds);

			sendBlogEvent(articleSlug, {
				event_type: "read_progress",
				session_key: sessionKey,
				scroll_depth: depth,
				read_seconds: seconds,
			});
		};

		const onScroll = () => {
			measureScrollDepth();
			maybeSendReadComplete();
		};

		const onVisibilityChange = () => {
			if (document.visibilityState === "hidden") {
				if (lastTick !== null) {
					activeMs += Math.max(0, Date.now() - lastTick);
					lastTick = null;
				}
				maybeSendReadComplete();
				flushProgress();
			} else {
				lastTick = Date.now();
			}
		};

		const onPageHide = () => {
			if (lastTick !== null) {
				activeMs += Math.max(0, Date.now() - lastTick);
				lastTick = null;
			}
			maybeSendReadComplete();
			flushProgress();
		};

		// 3. Captura delegada de clics en CTAs del artículo y sidebar.
		const onDocumentClick = (event) => {
			const target = event.target instanceof Element ? event.target.closest("[data-blog-cta-position], [data-blog-cta]") : null;
			if (!target) return;

			const position = target.getAttribute("data-blog-cta-position") || "block_cta";
			const label = (
				target.getAttribute("data-blog-cta-label") ||
				target.textContent ||
				""
			)
				.replace(/\s+/g, " ")
				.trim()
				.slice(0, 160);
			const destination = (
				target.getAttribute("data-blog-cta-destination") ||
				target.getAttribute("href") ||
				""
			)
				.trim()
				.slice(0, 255);

			sendBlogEvent(articleSlug, {
				event_type: "cta_click",
				session_key: sessionKey,
				cta_label: label || "CTA",
				cta_destination: destination || undefined,
				cta_position: position,
			});
		};

		const timer = window.setInterval(maybeSendReadComplete, 3000);
		window.addEventListener("scroll", onScroll, { passive: true });
		document.addEventListener("visibilitychange", onVisibilityChange);
		window.addEventListener("pagehide", onPageHide);
		document.addEventListener("click", onDocumentClick, true);

		measureScrollDepth();

		return () => {
			window.clearInterval(timer);
			window.removeEventListener("scroll", onScroll);
			document.removeEventListener("visibilitychange", onVisibilityChange);
			window.removeEventListener("pagehide", onPageHide);
			document.removeEventListener("click", onDocumentClick, true);
			onPageHide();
		};
	}, [articleSlug, preview, articleRef]);

	return null;
}
