import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { router } from "@inertiajs/react";
import clsx from "clsx";
import HealthIcon from "./HealthIcon";

const RECENT_STORAGE_KEY = "he_recent_searches_v1";
const MAX_RECENT = 5;
const OPEN_MODAL_EVENT = "he:open-quick-search";

function normalizeForMatch(text) {
	return (text || "")
		.toLowerCase()
		.normalize("NFD")
		.replace(/[\u0300-\u036f]/g, "");
}

function readRecentSearches() {
	if (typeof window === "undefined") return [];
	try {
		const raw = window.localStorage.getItem(RECENT_STORAGE_KEY);
		const parsed = raw ? JSON.parse(raw) : [];
		return Array.isArray(parsed) ? parsed.filter((s) => typeof s === "string" && s.trim()).slice(0, MAX_RECENT) : [];
	} catch {
		return [];
	}
}

function saveRecentSearch(term) {
	const clean = (term || "").trim();
	if (!clean || typeof window === "undefined") return readRecentSearches();
	try {
		const norm = normalizeForMatch(clean);
		const next = [clean, ...readRecentSearches().filter((item) => normalizeForMatch(item) !== norm)].slice(0, MAX_RECENT);
		window.localStorage.setItem(RECENT_STORAGE_KEY, JSON.stringify(next));
		return next;
	} catch {
		return [];
	}
}

function clearRecentSearchesStorage() {
	if (typeof window === "undefined") return;
	try {
		window.localStorage.removeItem(RECENT_STORAGE_KEY);
	} catch {
		// ignore storage errors
	}
}

function getCsrfToken() {
	if (typeof document === "undefined") return "";
	return document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
}

function trackSuggestionClick({ query, articleId, topicSlug, source, resultsCount }) {
	if (!query || !articleId || typeof window === "undefined") return;
	try {
		const url = route("blog.search.click");
		fetch(url, {
			method: "POST",
			headers: {
				"Content-Type": "application/json",
				Accept: "application/json",
				"X-Requested-With": "XMLHttpRequest",
				"X-CSRF-TOKEN": getCsrfToken(),
			},
			body: JSON.stringify({
				query,
				article_id: articleId,
				topic_slug: topicSlug || null,
				source,
				results_count: resultsCount ?? 1,
			}),
			keepalive: true,
		}).catch(() => {});
	} catch {
		// non-blocking analytics
	}
}

function HighlightText({ text, query }) {
	const content = text || "";
	const normQuery = normalizeForMatch(query).trim();
	if (!normQuery || !content) return <>{content}</>;

	const tokens = Array.from(new Set(normQuery.split(/\s+/).filter((t) => t.length >= 2)));
	if (!tokens.length) return <>{content}</>;

	// Map each original character index to normalized characters so accents stay intact.
	const normChars = [];
	const origIndexMap = [];
	for (let i = 0; i < content.length; i++) {
		const piece = normalizeForMatch(content[i]);
		for (let j = 0; j < piece.length; j++) {
			normChars.push(piece[j]);
			origIndexMap.push(i);
		}
	}
	const normStr = normChars.join("");
	const highlighted = new Array(content.length).fill(false);

	for (const token of tokens) {
		let pos = 0;
		while ((pos = normStr.indexOf(token, pos)) !== -1) {
			for (let k = pos; k < pos + token.length; k++) {
				const origIdx = origIndexMap[k];
				if (origIdx !== undefined) highlighted[origIdx] = true;
			}
			pos += token.length;
		}
	}

	const parts = [];
	let i = 0;
	while (i < content.length) {
		const isMark = highlighted[i];
		let j = i + 1;
		while (j < content.length && highlighted[j] === isMark) j++;
		const slice = content.slice(i, j);
		parts.push(
			isMark ? (
				<mark key={i} className="rounded bg-blue-100/90 px-0.5 font-semibold text-[#0B1F4B]">
					{slice}
				</mark>
			) : (
				<span key={i}>{slice}</span>
			),
		);
		i = j;
	}

	return <>{parts}</>;
}

function useIsMac() {
	const [isMac, setIsMac] = useState(false);
	useEffect(() => {
		if (typeof navigator !== "undefined") {
			setIsMac(/Mac|iPod|iPhone|iPad/i.test(navigator.platform || navigator.userAgent || ""));
		}
	}, []);
	return isMac;
}

function useSmartSearchEngine({ initialQuery = "", initialTopic = "", active, source = "autocomplete" }) {
	const [query, setQuery] = useState(initialQuery || "");
	const [topicSlug, setTopicSlug] = useState(initialTopic || "");
	const [loading, setLoading] = useState(false);
	const [data, setData] = useState({
		query: "",
		normalized_query: "",
		synonym_terms: [],
		topics: [],
		articles: [],
		popular_queries: [],
		total_matches: 0,
	});
	const [recent, setRecent] = useState(() => readRecentSearches());
	const [activeIndex, setActiveIndex] = useState(-1);
	const abortRef = useRef(null);

	useEffect(() => {
		setQuery(initialQuery || "");
	}, [initialQuery]);

	useEffect(() => {
		setTopicSlug(initialTopic || "");
	}, [initialTopic]);

	const fetchSuggestions = useCallback(async (q, topic) => {
		if (abortRef.current) {
			abortRef.current.abort();
		}
		const controller = new AbortController();
		abortRef.current = controller;
		setLoading(true);

		try {
			const params = new URLSearchParams();
			if (q.trim()) params.set("q", q.trim());
			if (topic) params.set("topic", topic);
			const url = route("blog.search.suggestions") + (params.toString() ? `?${params.toString()}` : "");
			const res = await fetch(url, {
				headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
				signal: controller.signal,
			});
			if (!res.ok) return;
			const json = await res.json();
			setData(json);
			setActiveIndex(-1);
		} catch (err) {
			if (err?.name !== "AbortError") {
				// fail silently without breaking typing
			}
		} finally {
			if (abortRef.current === controller) {
				setLoading(false);
			}
		}
	}, []);

	useEffect(() => {
		if (!active) return;
		const delay = query.trim() === "" ? 0 : 200;
		const timer = window.setTimeout(() => {
			fetchSuggestions(query, topicSlug);
		}, delay);
		return () => window.clearTimeout(timer);
	}, [active, query, topicSlug, fetchSuggestions]);

	useEffect(() => () => abortRef.current?.abort(), []);

	const hasQuery = query.trim().length > 0;

	// Build flat list of keyboard-selectable items
	const selectableItems = useMemo(() => {
		if (!hasQuery) return [];
		const list = [];
		for (const topic of data.topics || []) {
			list.push({ type: "topic", key: `topic-${topic.slug}`, item: topic });
		}
		for (const article of data.articles || []) {
			list.push({ type: "article", key: `article-${article.id}`, item: article });
		}
		list.push({ type: "submit-all", key: "submit-all" });
		return list;
	}, [hasQuery, data.topics, data.articles]);

	const navigateFullSearch = useCallback(
		(overrideQuery, overrideTopic) => {
			const finalQuery = (overrideQuery !== undefined ? overrideQuery : query).trim();
			const finalTopic = overrideTopic !== undefined ? overrideTopic : topicSlug;

			if (finalQuery) {
				setRecent(saveRecentSearch(finalQuery));
			}

			const params = {};
			if (finalQuery) params.q = finalQuery;
			if (finalTopic) params.tema = finalTopic;

			router.get(route("blog.articles"), params, { preserveScroll: false });
		},
		[query, topicSlug],
	);

	const selectArticle = useCallback(
		(article) => {
			const cleanQ = query.trim();
			if (cleanQ) {
				setRecent(saveRecentSearch(cleanQ));
				trackSuggestionClick({
					query: cleanQ,
					articleId: article.id,
					topicSlug: topicSlug || null,
					source,
					resultsCount: data.total_matches || 1,
				});
			}
			router.visit(article.url);
		},
		[query, topicSlug, source, data.total_matches],
	);

	const selectTopic = useCallback((topic) => {
		router.visit(topic.url);
	}, []);

	const clearRecent = useCallback(() => {
		clearRecentSearchesStorage();
		setRecent([]);
	}, []);

	const handleKeyDown = useCallback(
		(e, onClose) => {
			if (e.key === "Escape") {
				e.preventDefault();
				onClose?.();
				return;
			}

			if (!hasQuery || selectableItems.length === 0) {
				if (e.key === "Enter" && hasQuery) {
					e.preventDefault();
					onClose?.();
					navigateFullSearch();
				}
				return;
			}

			if (e.key === "ArrowDown") {
				e.preventDefault();
				setActiveIndex((prev) => (prev + 1) % selectableItems.length);
			} else if (e.key === "ArrowUp") {
				e.preventDefault();
				setActiveIndex((prev) => (prev <= 0 ? selectableItems.length - 1 : prev - 1));
			} else if (e.key === "Enter") {
				e.preventDefault();
				const selected = activeIndex >= 0 ? selectableItems[activeIndex] : null;
				onClose?.();
				if (!selected || selected.type === "submit-all") {
					navigateFullSearch();
				} else if (selected.type === "topic") {
					selectTopic(selected.item);
				} else if (selected.type === "article") {
					selectArticle(selected.item);
				}
			}
		},
		[hasQuery, selectableItems, activeIndex, navigateFullSearch, selectTopic, selectArticle],
	);

	return {
		query,
		setQuery,
		topicSlug,
		setTopicSlug,
		loading,
		data,
		recent,
		clearRecent,
		activeIndex,
		setActiveIndex,
		selectableItems,
		hasQuery,
		navigateFullSearch,
		selectArticle,
		selectTopic,
		handleKeyDown,
	};
}

function SuggestionPanelBody({ engine, topics = [], onClose, inModal = false }) {
	const {
		query,
		setQuery,
		topicSlug,
		setTopicSlug,
		loading,
		data,
		recent,
		clearRecent,
		activeIndex,
		setActiveIndex,
		selectableItems,
		hasQuery,
		navigateFullSearch,
		selectArticle,
		selectTopic,
	} = engine;

	const indexOfKey = (key) => selectableItems.findIndex((entry) => entry.key === key);

	return (
		<div className="flex max-h-[70vh] flex-col overflow-hidden">
			{topics.length > 0 && (
				<div className="flex items-center gap-1.5 overflow-x-auto border-b border-slate-100 bg-slate-50/70 px-3.5 py-2.5">
					<button
						type="button"
						onMouseDown={(e) => e.preventDefault()}
						onClick={() => setTopicSlug("")}
						className={clsx(
							"shrink-0 rounded-full px-3 py-1 text-xs font-semibold transition",
							!topicSlug
								? "bg-[#1D6FE0] text-white shadow-sm"
								: "bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-blue-50 hover:text-[#1D6FE0]",
						)}
					>
						Todos
					</button>
					{topics.map((topic) => (
						<button
							key={topic.slug}
							type="button"
							onMouseDown={(e) => e.preventDefault()}
							onClick={() => setTopicSlug(topicSlug === topic.slug ? "" : topic.slug)}
							className={clsx(
								"shrink-0 rounded-full px-3 py-1 text-xs font-semibold transition",
								topicSlug === topic.slug
									? "bg-[#1D6FE0] text-white shadow-sm"
									: "bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-blue-50 hover:text-[#1D6FE0]",
							)}
						>
							{topic.name}
						</button>
					))}
				</div>
			)}

			<div className="flex-1 overflow-y-auto p-3.5 space-y-4">
				{!hasQuery ? (
					<>
						{recent.length > 0 && (
							<div className="space-y-2">
								<div className="flex items-center justify-between">
									<p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
										Búsquedas recientes
									</p>
									<button
										type="button"
										onMouseDown={(e) => e.preventDefault()}
										onClick={clearRecent}
										className="text-xs font-medium text-slate-400 hover:text-[#1D6FE0]"
									>
										Limpiar
									</button>
								</div>
								<div className="flex flex-wrap gap-1.5">
									{recent.map((term) => (
										<button
											key={term}
											type="button"
											onMouseDown={(e) => e.preventDefault()}
											onClick={() => {
												setQuery(term);
												onClose?.();
												navigateFullSearch(term);
											}}
											className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700 transition hover:bg-blue-50 hover:text-[#1D6FE0]"
										>
											<HealthIcon name="clock" className="size-3.5 text-slate-400" />
											{term}
										</button>
									))}
								</div>
							</div>
						)}

						{(data.popular_queries || []).length > 0 && (
							<div className="space-y-2">
								<p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
									Lo más buscado
								</p>
								<div className="flex flex-wrap gap-1.5">
									{data.popular_queries.map((term) => (
										<button
											key={term}
											type="button"
											onMouseDown={(e) => e.preventDefault()}
											onClick={() => {
												setQuery(term);
												if (!inModal) {
													onClose?.();
													navigateFullSearch(term);
												}
											}}
											className="inline-flex items-center gap-1.5 rounded-full border border-blue-100 bg-[#F3F7FE] px-3 py-1 text-xs font-medium text-[#0B1F4B] transition hover:border-[#1D6FE0] hover:bg-blue-50 hover:text-[#1D6FE0]"
										>
											<HealthIcon name="search" className="size-3 text-[#1D6FE0]" />
											{term}
										</button>
									))}
								</div>
							</div>
						)}

						{(data.topics || []).length > 0 && (
							<div className="space-y-2">
								<p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
									Temas populares
								</p>
								<div className="grid gap-1.5 sm:grid-cols-2">
									{data.topics.map((topic) => (
										<button
											key={topic.slug}
											type="button"
											onMouseDown={(e) => e.preventDefault()}
											onClick={() => {
												onClose?.();
												selectTopic(topic);
											}}
											className="flex items-center justify-between rounded-xl border border-slate-100 px-3 py-2 text-left text-sm transition hover:border-blue-200 hover:bg-[#F3F7FE]"
										>
											<span className="font-medium text-[#0B1F4B]">{topic.name}</span>
											<span className="text-xs text-slate-400">
												{topic.articles_count} {topic.articles_count === 1 ? "art." : "arts."}
											</span>
										</button>
									))}
								</div>
							</div>
						)}
					</>
				) : (
					<>
						{loading && (
							<div className="flex items-center gap-2 text-xs text-slate-500">
								<span className="inline-block size-3.5 animate-spin rounded-full border-2 border-[#1D6FE0] border-t-transparent" />
								Buscando artículos y temas…
							</div>
						)}

						{(data.synonym_terms || []).length > 0 && (
							<div className="flex items-start gap-2 rounded-xl border border-blue-100 bg-blue-50/70 px-3 py-2 text-xs text-[#0B1F4B]">
								<HealthIcon name="sparkles" className="mt-0.5 size-4 shrink-0 text-[#1D6FE0]" />
								<span>
									También incluimos resultados de:{" "}
									<strong className="font-semibold">{data.synonym_terms.slice(0, 4).join(", ")}</strong>
								</span>
							</div>
						)}

						{(data.topics || []).length > 0 && (
							<div className="space-y-1.5">
								<p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
									Temas
								</p>
								<div className="grid gap-1 sm:grid-cols-2">
									{data.topics.map((topic) => {
										const idx = indexOfKey(`topic-${topic.slug}`);
										const isActive = idx === activeIndex;
										return (
											<button
												key={topic.slug}
												type="button"
												onMouseEnter={() => setActiveIndex(idx)}
												onMouseDown={(e) => e.preventDefault()}
												onClick={() => {
													onClose?.();
													selectTopic(topic);
												}}
												className={clsx(
													"flex items-center justify-between rounded-xl px-3 py-2 text-left text-sm transition",
													isActive ? "bg-blue-50 text-[#1D6FE0] ring-1 ring-blue-200" : "hover:bg-slate-50 text-[#0B1F4B]",
												)}
											>
												<span className="font-medium">
													<HighlightText text={topic.name} query={query} />
												</span>
												<span className="text-xs text-slate-400">{topic.articles_count}</span>
											</button>
										);
									})}
								</div>
							</div>
						)}

						{(data.articles || []).length > 0 ? (
							<div className="space-y-1.5">
								<p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
									Artículos sugeridos
								</p>
								<ul className="space-y-1" role="listbox">
									{data.articles.map((article) => {
										const idx = indexOfKey(`article-${article.id}`);
										const isActive = idx === activeIndex;
										return (
											<li key={article.id} role="option" aria-selected={isActive}>
												<button
													type="button"
													onMouseEnter={() => setActiveIndex(idx)}
													onMouseDown={(e) => e.preventDefault()}
													onClick={() => {
														onClose?.();
														selectArticle(article);
													}}
													className={clsx(
														"flex w-full items-center gap-3 rounded-xl p-2 text-left transition",
														isActive ? "bg-blue-50 ring-1 ring-blue-200" : "hover:bg-slate-50",
													)}
												>
													{article.image_url ? (
														<img
															src={article.image_url}
															alt=""
															className="size-12 shrink-0 rounded-lg bg-slate-100 object-cover"
														/>
													) : (
														<span className="flex size-12 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#1D6FE0]">
															<HealthIcon name="heart-pulse" className="size-5" />
														</span>
													)}
													<div className="min-w-0 flex-1">
														<p className="truncate text-sm font-semibold text-[#0B1F4B]">
															<HighlightText text={article.title} query={query} />
														</p>
														<div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-slate-500">
															{article.topic_name && (
																<span className="font-medium text-[#1D6FE0]">{article.topic_name}</span>
															)}
															{article.reading_time ? <span>· {article.reading_time} min</span> : null}
															{article.matched_via_synonym && (
																<span className="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-800">
																	Tema relacionado
																</span>
															)}
														</div>
													</div>
													<HealthIcon name="arrow-right" className="size-4 shrink-0 text-slate-300" />
												</button>
											</li>
										);
									})}
								</ul>
							</div>
						) : (
							!loading && (
								<div className="space-y-3 rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-4 text-center">
									<p className="text-sm font-medium text-slate-700">
										No encontramos sugerencias para “{query.trim()}”
										{topicSlug ? " en este tema" : ""}.
									</p>
									{topicSlug && (
										<button
											type="button"
											onMouseDown={(e) => e.preventDefault()}
											onClick={() => setTopicSlug("")}
											className="text-xs font-semibold text-[#1D6FE0] hover:underline"
										>
											Buscar en todos los temas
										</button>
									)}
									{(data.popular_queries || []).length > 0 && (
										<div className="flex flex-wrap justify-center gap-1.5 pt-1">
											{data.popular_queries.map((term) => (
												<button
													key={term}
													type="button"
													onMouseDown={(e) => e.preventDefault()}
													onClick={() => setQuery(term)}
													className="rounded-full bg-white px-2.5 py-1 text-xs font-medium text-slate-600 ring-1 ring-slate-200 hover:text-[#1D6FE0]"
												>
													{term}
												</button>
											))}
										</div>
									)}
								</div>
							)
						)}
					</>
				)}
			</div>

			{hasQuery && (
				<div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/90 px-3.5 py-2.5">
					{(() => {
						const submitIdx = indexOfKey("submit-all");
						const isActive = submitIdx === activeIndex;
						return (
							<button
								type="button"
								onMouseEnter={() => setActiveIndex(submitIdx)}
								onMouseDown={(e) => e.preventDefault()}
								onClick={() => {
									onClose?.();
									navigateFullSearch();
								}}
								className={clsx(
									"inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold transition",
									isActive ? "bg-[#1D6FE0] text-white" : "text-[#1D6FE0] hover:bg-blue-50",
								)}
							>
								<HealthIcon name="search" className="size-3.5" />
								<span>
									Ver todos los resultados para “{query.trim()}”
									{typeof data.total_matches === "number" ? ` (${data.total_matches})` : ""}
								</span>
							</button>
						);
					})()}
					<span className="hidden text-[11px] text-slate-400 sm:inline">
						↑↓ navegar · Enter buscar · Esc cerrar
					</span>
				</div>
			)}
		</div>
	);
}

export function openQuickSearchModal() {
	if (typeof window !== "undefined") {
		window.dispatchEvent(new CustomEvent(OPEN_MODAL_EVENT));
	}
}

export function SmartSearchBar({
	placeholder = "Buscar síntomas, estudios o temas de salud…",
	defaultValue = "",
	action,
	size = "lg",
	topics = [],
	initialTopic = "",
}) {
	const [open, setOpen] = useState(false);
	const [panelStyle, setPanelStyle] = useState(null);
	const containerRef = useRef(null);
	const inputRef = useRef(null);
	const panelRef = useRef(null);
	const isMac = useIsMac();

	const engine = useSmartSearchEngine({
		initialQuery: defaultValue,
		initialTopic,
		active: open,
		source: "autocomplete",
	});

	const updatePanelPosition = useCallback(() => {
		if (!containerRef.current || typeof window === "undefined") return;
		const rect = containerRef.current.getBoundingClientRect();
		const margin = 12;
		const desiredWidth = Math.max(rect.width, size === "sm" ? 360 : rect.width);
		const maxAllowedWidth = window.innerWidth - margin * 2;
		const width = Math.min(desiredWidth, maxAllowedWidth);
		let left = rect.left;
		if (left + width > window.innerWidth - margin) {
			left = Math.max(margin, window.innerWidth - margin - width);
		}
		setPanelStyle({
			position: "fixed",
			top: rect.bottom + 8,
			left,
			width,
			zIndex: 60,
		});
	}, [size]);

	useEffect(() => {
		if (!open) return;
		updatePanelPosition();
		const onScrollOrResize = () => updatePanelPosition();
		const onMouseDown = (e) => {
			if (
				containerRef.current?.contains(e.target) ||
				panelRef.current?.contains(e.target)
			) {
				return;
			}
			setOpen(false);
		};
		window.addEventListener("scroll", onScrollOrResize, true);
		window.addEventListener("resize", onScrollOrResize);
		document.addEventListener("mousedown", onMouseDown);
		return () => {
			window.removeEventListener("scroll", onScrollOrResize, true);
			window.removeEventListener("resize", onScrollOrResize);
			document.removeEventListener("mousedown", onMouseDown);
		};
	}, [open, updatePanelPosition]);

	const handleSubmit = (e) => {
		e.preventDefault();
		setOpen(false);
		engine.navigateFullSearch();
	};

	return (
		<div ref={containerRef} className={clsx("relative w-full", size === "lg" ? "max-w-xl" : "")}>
			<form
				role="search"
				method="get"
				action={action || route("blog.articles")}
				onSubmit={handleSubmit}
				className={clsx(
					"flex w-full items-center gap-1.5 rounded-full border bg-white p-1.5 transition",
					open
						? "border-[#1D6FE0] shadow-[0_10px_35px_rgba(29,111,224,0.18)] ring-2 ring-blue-100"
						: "border-blue-100 shadow-[0_8px_30px_rgba(15,60,130,0.10)]",
				)}
			>
				<HealthIcon name="search" className={clsx("shrink-0 text-[#1D6FE0]", size === "lg" ? "ml-3 size-5" : "ml-2.5 size-4")} strokeWidth={2} />
				<label className="sr-only" htmlFor={"he-search-" + size}>
					Buscar en Educación en Salud
				</label>
				<input
					ref={inputRef}
					id={"he-search-" + size}
					type="search"
					name="q"
					autoComplete="off"
					value={engine.query}
					onFocus={() => setOpen(true)}
					onChange={(e) => {
						engine.setQuery(e.target.value);
						if (!open) setOpen(true);
					}}
					onKeyDown={(e) => engine.handleKeyDown(e, () => setOpen(false))}
					placeholder={placeholder}
					maxLength={120}
					aria-expanded={open}
					aria-autocomplete="list"
					className={clsx(
						"min-w-0 flex-1 border-0 bg-transparent px-1 text-sm text-slate-700 placeholder:text-slate-400 focus:ring-0 [&::-webkit-search-cancel-button]:hidden",
						size === "lg" ? "py-2" : "py-1.5",
					)}
				/>
				{engine.topicSlug && <input type="hidden" name="tema" value={engine.topicSlug} />}

				{engine.query && (
					<button
						type="button"
						onClick={() => {
							engine.setQuery("");
							inputRef.current?.focus();
						}}
						aria-label="Limpiar búsqueda"
						className="flex size-7 shrink-0 items-center justify-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-600"
					>
						<span aria-hidden="true" className="text-base leading-none">×</span>
					</button>
				)}

				{size === "lg" && (
					engine.query ? (
						<span className="hidden shrink-0 items-center rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-500 sm:inline-flex">
							Enter ↵
						</span>
					) : (
						<button
							type="button"
							onClick={openQuickSearchModal}
							title="Abrir buscador rápido"
							className="hidden shrink-0 items-center gap-0.5 rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-500 hover:border-blue-200 hover:bg-blue-50 hover:text-[#1D6FE0] sm:inline-flex"
						>
							<kbd className="font-sans">{isMac ? "⌘" : "Ctrl"}</kbd>
							<kbd className="font-sans">K</kbd>
						</button>
					)
				)}

				<button
					type="submit"
					title="Buscar (Enter)"
					className={clsx(
						"shrink-0 rounded-full bg-[#1D6FE0] font-semibold text-white shadow hover:bg-[#165cc0] focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-300",
						size === "lg" ? "px-5 py-2.5 text-sm sm:px-6" : "px-3.5 py-1.5 text-xs",
					)}
				>
					Buscar
				</button>
			</form>

			{open &&
				panelStyle &&
				typeof document !== "undefined" &&
				createPortal(
					<div
						ref={panelRef}
						style={panelStyle}
						className="overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-[0_20px_50px_rgba(11,31,75,0.16)]"
					>
						<SuggestionPanelBody
							engine={engine}
							topics={topics}
							onClose={() => setOpen(false)}
						/>
					</div>,
					document.body,
				)}
		</div>
	);
}

export function QuickSearchModal({ topics = [], placeholder = "Buscar síntomas, estudios o temas de salud…" }) {
	const [open, setOpen] = useState(false);
	const inputRef = useRef(null);

	const engine = useSmartSearchEngine({
		initialQuery: "",
		initialTopic: "",
		active: open,
		source: "modal",
	});

	useEffect(() => {
		const onKeyDown = (e) => {
			if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") {
				const tag = e.target?.tagName?.toLowerCase();
				const isEditable = e.target?.isContentEditable || tag === "input" || tag === "textarea" || tag === "select";
				if (isEditable && !open) return;
				e.preventDefault();
				setOpen((prev) => !prev);
			}
		};
		const onCustomOpen = () => setOpen(true);

		window.addEventListener("keydown", onKeyDown);
		window.addEventListener(OPEN_MODAL_EVENT, onCustomOpen);
		return () => {
			window.removeEventListener("keydown", onKeyDown);
			window.removeEventListener(OPEN_MODAL_EVENT, onCustomOpen);
		};
	}, [open]);

	useEffect(() => {
		if (!open) return;
		const timer = window.setTimeout(() => inputRef.current?.focus(), 20);
		return () => window.clearTimeout(timer);
	}, [open]);

	if (!open || typeof document === "undefined") return null;

	return createPortal(
		<div
			role="dialog"
			aria-modal="true"
			aria-label="Buscador rápido de Educación en Salud"
			className="fixed inset-0 z-50 flex items-start justify-center bg-[#0B1F4B]/45 px-4 pt-16 backdrop-blur-xs sm:pt-24"
			onMouseDown={(e) => {
				if (e.target === e.currentTarget) setOpen(false);
			}}
		>
			<div className="w-full max-w-2xl overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-2xl">
				<form
					role="search"
					onSubmit={(e) => {
						e.preventDefault();
						setOpen(false);
						engine.navigateFullSearch();
					}}
					className="flex items-center gap-2 border-b border-slate-100 px-4 py-3"
				>
					<HealthIcon name="search" className="size-5 shrink-0 text-[#1D6FE0]" strokeWidth={2} />
					<input
						ref={inputRef}
						type="search"
						autoComplete="off"
						value={engine.query}
						onChange={(e) => engine.setQuery(e.target.value)}
						onKeyDown={(e) => engine.handleKeyDown(e, () => setOpen(false))}
						placeholder={placeholder}
						maxLength={120}
						className="min-w-0 flex-1 border-0 bg-transparent text-base text-slate-800 placeholder:text-slate-400 focus:ring-0 [&::-webkit-search-cancel-button]:hidden"
					/>
					{engine.query && (
						<button
							type="button"
							onClick={() => {
								engine.setQuery("");
								inputRef.current?.focus();
							}}
							aria-label="Limpiar"
							className="flex size-7 items-center justify-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-600"
						>
							×
						</button>
					)}
					<button
						type="button"
						onClick={() => setOpen(false)}
						className="rounded-md border border-slate-200 px-2 py-0.5 text-xs font-medium text-slate-500 hover:bg-slate-50"
					>
						Esc
					</button>
				</form>

				<SuggestionPanelBody
					engine={engine}
					topics={topics}
					onClose={() => setOpen(false)}
					inModal
				/>
			</div>
		</div>,
		document.body,
	);
}
