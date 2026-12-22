import { useEffect, useRef, useState } from "react";
import axios from "axios";
import {
	SparklesIcon,
	XMarkIcon,
	MagnifyingGlassIcon,
	CheckCircleIcon,
	ExclamationTriangleIcon,
} from "@heroicons/react/20/solid";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Textarea } from "@/Components/Catalyst/textarea";
import { aiErrorMessage } from "../Components/aiRequest";

const AUDIENCES = [
	{ value: "general", label: "Público general", desc: "Adultos en México buscando info clara" },
	{ value: "first_time", label: "Primera vez", desc: "Sin tecnicismos, resuelve dudas básicas" },
	{ value: "families", label: "Familias", desc: "Padres y cuidadores de casa" },
	{ value: "seniors", label: "Adultos mayores", desc: "Pasos sencillos y prevención práctica" },
	{ value: "companies", label: "Empresas", desc: "Bienestar laboral y prevención" },
];

const TONES = [
	{ value: "warm_human", label: "Cercano y humano", desc: "Empático, como un médico de cabecera" },
	{ value: "clinical_clear", label: "Clínico claro", desc: "Ordenado, preciso y fácil de entender" },
	{ value: "practical_steps", label: "Práctico paso a paso", desc: "Accionable, checklists y preparación" },
];

const LENGTHS = [
	{ value: "short", label: "Corto", desc: "~2–3 min · 6–9 bloques" },
	{ value: "medium", label: "Medio", desc: "~4–5 min · 9–13 bloques" },
	{ value: "deep", label: "Profundo", desc: "~6–7 min · 13–18 bloques" },
];

const ANTI_AI_RULES = [
	{ key: "no_cliches", label: "Sin clichés de IA" },
	{ key: "mexico_examples", label: "Ejemplos cotidianos de México" },
	{ key: "direct_empathy", label: "Empatía directa al inicio" },
	{ key: "natural_rhythm", label: "Ritmo natural de lectura" },
	{ key: "subtle_cta", label: "CTA sutil y útil" },
];

const INCLUDE_BLOCKS = [
	{ key: "steps", label: "Pasos prácticos con iconos" },
	{ key: "highlights", label: "Recuadro de puntos clave" },
	{ key: "quote", label: "Cita o consejo editorial" },
	{ key: "faq", label: "Preguntas frecuentes" },
	{ key: "cta", label: "Bloque CTA al producto Famedic" },
	{ key: "seo", label: "Título y meta descripción SEO" },
];

export default function FullArticleAiModal({
	open,
	onClose,
	articleId,
	currentTitle = "",
	categoryName = "",
	ctaOptions = { brands: [], categories: [] },
	hasExistingBlocks = false,
	aiAvailable = false,
	onApply,
}) {
	const [topic, setTopic] = useState(currentTitle);
	const [audience, setAudience] = useState("general");
	const [tone, setTone] = useState("warm_human");
	const [length, setLength] = useState("medium");
	const [antiAiRules, setAntiAiRules] = useState(ANTI_AI_RULES.map((r) => r.key));
	const [includeBlocks, setIncludeBlocks] = useState(INCLUDE_BLOCKS.map((b) => b.key));
	const [editorNotes, setEditorNotes] = useState("");
	const [applyMode, setApplyMode] = useState(hasExistingBlocks ? "append" : "replace");

	const [product, setProduct] = useState(null);
	const [productQuery, setProductQuery] = useState("");
	const [productResults, setProductResults] = useState({ tests: [], landings: [] });
	const [searchingProduct, setSearchingProduct] = useState(false);

	const [loading, setLoading] = useState(false);
	const [error, setError] = useState(null);
	const searchSeq = useRef(0);

	useEffect(() => {
		if (open) {
			if (currentTitle && !topic) setTopic(currentTitle);
			setApplyMode(hasExistingBlocks ? "append" : "replace");
			setError(null);
		}
	}, [open, currentTitle, hasExistingBlocks]);

	useEffect(() => {
		if (!open) return;
		const onKey = (e) => {
			if (e.key === "Escape" && !loading) onClose();
		};
		window.addEventListener("keydown", onKey);
		return () => window.removeEventListener("keydown", onKey);
	}, [open, loading, onClose]);

	useEffect(() => {
		if (!open) return;
		const q = productQuery.trim();
		if (q.length < 2) {
			setProductResults({ tests: [], landings: [] });
			setSearchingProduct(false);
			return;
		}
		const seq = ++searchSeq.current;
		const timer = setTimeout(() => {
			setSearchingProduct(true);
			axios
				.get(route("admin.blog.cta-destinations.search"), { params: { q } })
				.then(({ data }) => {
					if (seq === searchSeq.current) {
						setProductResults({
							tests: data?.tests || [],
							landings: data?.landings || [],
						});
					}
				})
				.catch(() => {
					if (seq === searchSeq.current) setProductResults({ tests: [], landings: [] });
				})
				.finally(() => {
					if (seq === searchSeq.current) setSearchingProduct(false);
				});
		}, 280);
		return () => clearTimeout(timer);
	}, [productQuery, open]);

	if (!open) return null;

	const toggleRule = (key) => {
		setAntiAiRules((prev) => (prev.includes(key) ? prev.filter((k) => k !== key) : [...prev, key]));
	};

	const toggleBlock = (key) => {
		setIncludeBlocks((prev) => (prev.includes(key) ? prev.filter((k) => k !== key) : [...prev, key]));
	};

	const selectProduct = (item) => {
		setProduct(item);
		setProductQuery("");
		setProductResults({ tests: [], landings: [] });
	};

	const quickDestinations = [
		{
			label: "Membresía médica Famedic",
			meta: "Membresía médica",
			href: "/medical-attention",
			target: { type: "membership" },
		},
		...(ctaOptions?.brands || []).slice(0, 4).map((brand) => ({
			label: "Catálogo " + brand.label,
			meta: "Catálogo de laboratorio",
			href: "",
			target: { type: "laboratory_brand", brand: brand.value },
		})),
	];

	const handleGenerate = async () => {
		if (!aiAvailable || loading) return;
		const cleanTopic = topic.trim();
		if (cleanTopic.length < 3) {
			setError("Escribe un tema o título guía de al menos 3 caracteres.");
			return;
		}
		setLoading(true);
		setError(null);
		try {
			const { data } = await axios.post(route("admin.blog.ai.full-article"), {
				topic: cleanTopic,
				category_name: categoryName || null,
				audience,
				tone,
				length,
				anti_ai_rules: antiAiRules,
				include_blocks: includeBlocks,
				editor_notes: editorNotes.trim() || null,
				product: product
					? {
							label: product.label,
							meta: product.meta || "",
							href: product.href || "",
							target: product.target,
						}
					: null,
				article_id: articleId || null,
			});
			const suggestion = data?.suggestion;
			if (!suggestion || !Array.isArray(suggestion.blocks)) {
				throw new Error("Respuesta inesperada del servidor.");
			}
			onApply(suggestion, applyMode);
			onClose();
		} catch (err) {
			setError(aiErrorMessage(err));
		} finally {
			setLoading(false);
		}
	};

	const combinedResults = [
		...productResults.tests.map((item) => ({ ...item, badge: "Estudio" })),
		...productResults.landings.map((item) => ({ ...item, badge: "Landing" })),
	];

	return (
		<div
			role="dialog"
			aria-modal="true"
			aria-labelledby="full-ai-modal-title"
			className="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/60 p-3 backdrop-blur-xs sm:p-6"
		>
			<div className="flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-white/10 dark:bg-zinc-900">
				<div className="flex items-start justify-between gap-4 border-b border-zinc-200 bg-gradient-to-r from-[#EEF4FF] to-white px-5 py-4 dark:border-white/10 dark:from-zinc-900 dark:to-zinc-900">
					<div className="flex items-start gap-3">
						<span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#1D6FE0] text-white shadow-sm">
							<SparklesIcon className="size-5" aria-hidden="true" />
						</span>
						<div>
							<h2 id="full-ai-modal-title" className="font-poppins text-lg font-bold text-[#0B1F4B] dark:text-white">
								Generar artículo completo con IA
							</h2>
							<p className="text-xs text-zinc-600 dark:text-zinc-400">
								Crea un borrador estructurado en bloques conectado a Famedic. Nada se guarda automáticamente y todo queda 100% editable.
							</p>
						</div>
					</div>
					<button
						type="button"
						onClick={onClose}
						disabled={loading}
						aria-label="Cerrar generador"
						className="rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-800 disabled:opacity-40 dark:hover:bg-white/10"
					>
						<XMarkIcon className="size-5" />
					</button>
				</div>

				<div className="flex-1 space-y-5 overflow-y-auto px-5 py-5">
					{!aiAvailable && (
						<div role="alert" className="flex items-start gap-2.5 rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-sm text-amber-900">
							<ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0 text-amber-600" />
							<div>
								<p className="font-semibold">IA no configurada en este servidor</p>
								<p className="text-xs">Falta configurar <code className="rounded bg-amber-100 px-1">OPENAI_API_KEY</code> en el entorno para generar artículos con IA.</p>
							</div>
						</div>
					)}

					<div className="space-y-1.5">
						<label htmlFor="full-ai-topic" className="block text-sm font-semibold text-zinc-900 dark:text-white">
							1. Tema o título guía <span className="text-red-600">*</span>
						</label>
						<Input
							id="full-ai-topic"
							value={topic}
							maxLength={220}
							disabled={loading}
							placeholder="Ej. Biometría hemática: qué mide, cómo prepararte y cuándo conviene hacértela"
							onChange={(e) => setTopic(e.target.value)}
						/>
						<p className="text-xs text-zinc-500">
							{categoryName ? "Categoría actual: " + categoryName + " · " : ""}
							Entre más específico sea el ángulo, más natural saldrá el borrador.
						</p>
					</div>

					<div className="space-y-2 rounded-xl border border-blue-100 bg-[#F7FAFF] p-4 dark:border-white/10 dark:bg-white/5">
						<div className="flex flex-wrap items-center justify-between gap-2">
							<label htmlFor="full-ai-product-search" className="text-sm font-semibold text-[#0B1F4B] dark:text-white">
								2. Producto o servicio Famedic a integrar <span className="font-normal text-zinc-500">(opcional)</span>
							</label>
						</div>

						{product ? (
							<div className="flex items-center justify-between gap-3 rounded-xl border border-[#1D6FE0]/30 bg-white px-3.5 py-2.5 shadow-xs dark:bg-zinc-900">
								<div className="min-w-0">
									<p className="truncate text-sm font-semibold text-[#0B1F4B] dark:text-white">{product.label}</p>
									{product.meta && <p className="truncate text-xs text-zinc-500">{product.meta}</p>}
								</div>
								<button
									type="button"
									disabled={loading}
									onClick={() => setProduct(null)}
									aria-label="Quitar producto seleccionado"
									className="inline-flex items-center gap-1 rounded-full border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100"
								>
									<XMarkIcon className="size-3.5" /> Quitar
								</button>
							</div>
						) : (
							<>
								<div className="relative">
									<MagnifyingGlassIcon className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-zinc-400" />
									<input
										id="full-ai-product-search"
										type="search"
										value={productQuery}
										disabled={loading}
										onChange={(e) => setProductQuery(e.target.value)}
										placeholder="Busca un estudio de laboratorio (ej. Biometría, Química sanguínea, Perfil tiroideo) o landing…"
										className="w-full rounded-lg border border-zinc-300 bg-white py-2 pl-9 pr-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-[#1D6FE0] focus:outline-none focus:ring-2 focus:ring-[#1D6FE0]/20 dark:border-white/15 dark:bg-zinc-900 dark:text-white"
									/>
								</div>

								{searchingProduct && <p className="text-xs text-zinc-500">Buscando en el catálogo de Famedic…</p>}

								{combinedResults.length > 0 && (
									<ul className="max-h-44 divide-y divide-zinc-100 overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-sm dark:divide-white/5 dark:border-white/10 dark:bg-zinc-900">
										{combinedResults.map((item) => (
											<li key={JSON.stringify(item.target)}>
												<button
													type="button"
													onClick={() => selectProduct(item)}
													className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-blue-50/70 dark:hover:bg-white/5"
												>
													<span className="min-w-0">
														<span className="block truncate font-medium text-zinc-900 dark:text-white">{item.label}</span>
														{item.meta && <span className="block truncate text-xs text-zinc-500">{item.meta}</span>}
													</span>
													<span className="shrink-0 rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-[#1D6FE0]">
														{item.badge}
													</span>
												</button>
											</li>
										))}
									</ul>
								)}

								{!searchingProduct && productQuery.trim().length >= 2 && combinedResults.length === 0 && (
									<p className="text-xs text-zinc-500">Sin coincidencias en el catálogo para "{productQuery.trim()}".</p>
								)}

								<div className="flex flex-wrap items-center gap-1.5 pt-1">
									<span className="text-[11px] font-medium text-zinc-500">Accesos rápidos:</span>
									{quickDestinations.map((dest) => (
										<button
											key={dest.label}
											type="button"
											disabled={loading}
											onClick={() => selectProduct(dest)}
											className="rounded-full border border-blue-200 bg-white px-2.5 py-1 text-xs font-medium text-[#0B1F4B] transition hover:border-[#1D6FE0] hover:text-[#1D6FE0]"
										>
											+ {dest.label}
										</button>
									))}
								</div>
							</>
						)}
					</div>

					<div className="space-y-2">
						<p className="text-sm font-semibold text-zinc-900 dark:text-white">3. Público objetivo</p>
						<div className="grid gap-2 sm:grid-cols-3">
							{AUDIENCES.map((item) => {
								const active = audience === item.value;
								return (
									<button
										key={item.value}
										type="button"
										disabled={loading}
										onClick={() => setAudience(item.value)}
										className={
											"rounded-xl border p-2.5 text-left transition " +
											(active
												? "border-[#1D6FE0] bg-[#EEF4FF] text-[#0B1F4B] ring-1 ring-[#1D6FE0]"
												: "border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-200")
										}
									>
										<span className="block text-xs font-semibold">{item.label}</span>
										<span className="mt-0.5 block text-[11px] text-zinc-500">{item.desc}</span>
									</button>
								);
							})}
						</div>
					</div>

					<div className="grid gap-4 sm:grid-cols-2">
						<div className="space-y-2">
							<p className="text-sm font-semibold text-zinc-900 dark:text-white">4. Tono editorial</p>
							<div className="space-y-1.5">
								{TONES.map((item) => {
									const active = tone === item.value;
									return (
										<button
											key={item.value}
											type="button"
											disabled={loading}
											onClick={() => setTone(item.value)}
											className={
												"w-full rounded-xl border px-3 py-2 text-left transition " +
												(active
													? "border-[#1D6FE0] bg-[#EEF4FF] text-[#0B1F4B] ring-1 ring-[#1D6FE0]"
													: "border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-200")
											}
										>
											<span className="block text-xs font-semibold">{item.label}</span>
											<span className="block text-[11px] text-zinc-500">{item.desc}</span>
										</button>
									);
								})}
							</div>
						</div>

						<div className="space-y-2">
							<p className="text-sm font-semibold text-zinc-900 dark:text-white">5. Longitud</p>
							<div className="space-y-1.5">
								{LENGTHS.map((item) => {
									const active = length === item.value;
									return (
										<button
											key={item.value}
											type="button"
											disabled={loading}
											onClick={() => setLength(item.value)}
											className={
												"w-full rounded-xl border px-3 py-2 text-left transition " +
												(active
													? "border-[#1D6FE0] bg-[#EEF4FF] text-[#0B1F4B] ring-1 ring-[#1D6FE0]"
													: "border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-200")
											}
										>
											<span className="block text-xs font-semibold">{item.label}</span>
											<span className="block text-[11px] text-zinc-500">{item.desc}</span>
										</button>
									);
								})}
							</div>
						</div>
					</div>

					<div className="space-y-2">
						<p className="text-sm font-semibold text-zinc-900 dark:text-white">6. Reglas de estilo humano (anti-IA)</p>
						<div className="flex flex-wrap gap-2">
							{ANTI_AI_RULES.map((rule) => {
								const active = antiAiRules.includes(rule.key);
								return (
									<button
										key={rule.key}
										type="button"
										disabled={loading}
										onClick={() => toggleRule(rule.key)}
										aria-pressed={active}
										className={
											"inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition " +
											(active
												? "border-[#1D6FE0] bg-[#1D6FE0] text-white"
												: "border-zinc-200 bg-white text-zinc-600 hover:border-zinc-300 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-300")
										}
									>
										{active && <CheckCircleIcon className="size-3.5" />}
										{rule.label}
									</button>
								);
							})}
						</div>
					</div>

					<div className="space-y-2">
						<p className="text-sm font-semibold text-zinc-900 dark:text-white">7. Estructura de bloques a incluir</p>
						<div className="grid gap-2 sm:grid-cols-2">
							{INCLUDE_BLOCKS.map((item) => {
								const checked = includeBlocks.includes(item.key);
								return (
									<label
										key={item.key}
										className="flex cursor-pointer items-center gap-2.5 rounded-lg border border-zinc-200 px-3 py-2 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-white/10 dark:text-zinc-200"
									>
										<input
											type="checkbox"
											checked={checked}
											disabled={loading}
											onChange={() => toggleBlock(item.key)}
											className="size-4 rounded border-zinc-300 text-[#1D6FE0] focus:ring-[#1D6FE0]"
										/>
										{item.label}
									</label>
								);
							})}
						</div>
					</div>

					<div className="space-y-1.5">
						<label htmlFor="full-ai-notes" className="block text-sm font-semibold text-zinc-900 dark:text-white">
							8. Notas o enfoque propio del editor <span className="font-normal text-zinc-500">(opcional)</span>
						</label>
						<Textarea
							id="full-ai-notes"
							rows={3}
							maxLength={2000}
							disabled={loading}
							value={editorNotes}
							onChange={(e) => setEditorNotes(e.target.value)}
							placeholder="Ej. Mencionar que el ayuno suele ser de 8 a 12 horas, resolver el mito de que no se puede tomar agua natural, y cerrar invitando a revisar sus resultados con un médico."
						/>
						<p className="text-xs text-zinc-500">{editorNotes.length}/2000</p>
					</div>

					<div className="space-y-2 rounded-xl border border-zinc-200 bg-zinc-50/70 p-3.5 dark:border-white/10 dark:bg-white/5">
						<p className="text-xs font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-300">
							¿Cómo aplicar el borrador generado?
						</p>
						<div className="flex flex-wrap gap-4 text-sm">
							<label className="inline-flex cursor-pointer items-center gap-2">
								<input
									type="radio"
									name="full-ai-apply-mode"
									value="replace"
									checked={applyMode === "replace"}
									disabled={loading}
									onChange={() => setApplyMode("replace")}
									className="text-[#1D6FE0] focus:ring-[#1D6FE0]"
								/>
								Reemplazar contenido actual
							</label>
							<label className="inline-flex cursor-pointer items-center gap-2">
								<input
									type="radio"
									name="full-ai-apply-mode"
									value="append"
									checked={applyMode === "append"}
									disabled={loading}
									onChange={() => setApplyMode("append")}
									className="text-[#1D6FE0] focus:ring-[#1D6FE0]"
								/>
								Agregar bloques al final
							</label>
						</div>
						{hasExistingBlocks && applyMode === "replace" && (
							<p className="flex items-center gap-1.5 text-xs font-medium text-amber-800">
								<ExclamationTriangleIcon className="size-4 shrink-0 text-amber-600" />
								Atención: esto sustituirá los bloques que ya tienes en el editor (aún podrás revisar antes de guardar).
							</p>
						)}
					</div>

					{error && (
						<div role="alert" className="rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-sm text-red-700">
							{error}
						</div>
					)}
				</div>

				<div className="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 bg-zinc-50 px-5 py-3.5 dark:border-white/10 dark:bg-zinc-900">
					<p className="text-xs text-zinc-500">
						{loading ? "Redactando artículo estructurado con IA…" : "Podrás editar, reordenar o eliminar cualquier bloque al terminar."}
					</p>
					<div className="flex items-center gap-2">
						<Button outline type="button" onClick={onClose} disabled={loading}>
							Cancelar
						</Button>
						<Button
							type="button"
							color="famedic"
							disabled={!aiAvailable || loading || topic.trim().length < 3}
							onClick={handleGenerate}
						>
							<SparklesIcon />
							{loading ? "Redactando artículo estructurado…" : "Generar borrador completo"}
						</Button>
					</div>
				</div>
			</div>
		</div>
	);
}
