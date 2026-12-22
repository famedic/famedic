import { useState } from "react";
import axios from "axios";
import { SparklesIcon } from "@heroicons/react/16/solid";
import { Button } from "@/Components/Catalyst/button";
import { Select } from "@/Components/Catalyst/select";
import { Textarea } from "@/Components/Catalyst/textarea";
import { aiErrorMessage } from "./aiRequest";

const TASKS = [
	{ value: "excerpt", label: "Generar / mejorar resumen" },
	{ value: "seo", label: "Generar título SEO y meta descripción" },
	{ value: "polish", label: "Pulir o redactar un párrafo" },
	{ value: "outline", label: "Sugerir esquema / ideas" },
];

/** Convierte los bloques del editor en texto plano para dar contexto a la IA. */
export function blocksToPlainText(blocks = []) {
	return blocks
		.map(({ type, data = {} }) => {
			if (["paragraph", "heading", "quote"].includes(type)) return data.text || "";
			if (type === "list") return (data.items || []).map((i) => "- " + i).join("\n");
			if (type === "steps") return [data.title, ...(data.items || []).map((i) => (i.title || "") + ": " + (i.text || ""))].join("\n");
			if (type === "highlights") return [data.title, ...(data.items || []).map((i) => i.text || "")].join("\n");
			if (type === "image") return data.caption || "";
			return "";
		})
		.filter(Boolean)
		.join("\n\n");
}

/**
 * Asistente IA del editor de artículos: resumen, SEO, pulir texto y esquema.
 * Sólo sugiere; el editor decide aplicar y guardar.
 */
export default function ArticleAiAssistant({ articleId, data, categoryName, aiAvailable = true, onApply }) {
	const [open, setOpen] = useState(false);
	const [task, setTask] = useState("excerpt");
	const [tone, setTone] = useState("cercano");
	const [instructions, setInstructions] = useState("");
	const [text, setText] = useState("");
	const [loading, setLoading] = useState(false);
	const [error, setError] = useState(null);
	const [result, setResult] = useState(null);
	const [applied, setApplied] = useState(null);

	const generate = async () => {
		setLoading(true);
		setError(null);
		setApplied(null);
		try {
			const response = await axios.post(route("admin.blog.ai.article"), {
				task,
				tone,
				instructions,
				title: data.title || "",
				category: categoryName || "",
				excerpt: data.excerpt || "",
				content: blocksToPlainText(data.blocks).slice(0, 20000),
				text: task === "polish" ? text : "",
				article_id: articleId || null,
			});
			setResult({ task, ...response.data.suggestion });
		} catch (e) {
			setError(aiErrorMessage(e));
		} finally {
			setLoading(false);
		}
	};

	const apply = (field, value) => {
		onApply(field, value);
		setApplied(field);
	};

	return (
		<section className="space-y-3 rounded-xl border border-famedic-light/30 bg-famedic-light/5 p-4">
			<div className="flex flex-wrap items-center justify-between gap-2">
				<p className="flex items-center gap-1.5 text-sm font-semibold">
					<SparklesIcon className="size-4 text-famedic-light" />
					Asistente IA (OpenAI)
				</p>
				<Button outline type="button" onClick={() => setOpen((v) => !v)} aria-expanded={open}>
					{open ? "Ocultar" : "Pedir ayuda con IA"}
				</Button>
			</div>

			{open && (
				<div className="space-y-3">
					{!aiAvailable && (
						<p className="rounded-md bg-amber-50 p-2 text-xs text-amber-800">
							La IA no está configurada en el servidor (falta OPENAI_API_KEY).
						</p>
					)}
					<div className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_10rem]">
						<label className="text-xs font-medium">
							¿Qué necesitas?
							<Select value={task} onChange={(e) => { setTask(e.target.value); setResult(null); }} className="mt-1">
								{TASKS.map((t) => (
									<option key={t.value} value={t.value}>
										{t.label}
									</option>
								))}
							</Select>
						</label>
						<label className="text-xs font-medium">
							Tono
							<Select value={tone} onChange={(e) => setTone(e.target.value)} className="mt-1">
								<option value="cercano">Cercano</option>
								<option value="profesional">Profesional</option>
							</Select>
						</label>
					</div>

					{task === "polish" && (
						<label className="block text-xs font-medium">
							Texto a pulir (opcional; si lo dejas vacío propone un párrafo introductorio)
							<Textarea rows={4} maxLength={8000} value={text} onChange={(e) => setText(e.target.value)} className="mt-1" />
						</label>
					)}

					<label className="block text-xs font-medium">
						Indicaciones (opcional)
						<Textarea
							rows={2}
							maxLength={600}
							value={instructions}
							onChange={(e) => setInstructions(e.target.value)}
							placeholder="Ej. Enfocado a adultos mayores; evita tecnicismos."
							className="mt-1"
						/>
					</label>

					<Button type="button" color="famedic" disabled={loading || !aiAvailable} onClick={generate}>
						<SparklesIcon />
						{loading ? "Generando…" : result ? "Generar otra vez" : "Generar sugerencia"}
					</Button>
					{loading && <p role="status" className="text-xs text-zinc-600">Consultando a la IA…</p>}
					{error && (
						<p role="alert" className="text-sm text-red-600">
							{error}
						</p>
					)}

					{result && !loading && (
						<div className="space-y-3 rounded-lg border border-zinc-200 bg-white p-3 text-sm dark:border-white/10 dark:bg-zinc-900">
							{result.task === "excerpt" && (
								<Suggestion label={"Resumen (" + result.excerpt.length + "/300)"} text={result.excerpt} onUse={() => apply("excerpt", result.excerpt)} used={applied === "excerpt"} />
							)}
							{result.task === "seo" && (
								<>
									<Suggestion label={"Título SEO (" + result.seo_title.length + "/70)"} text={result.seo_title} onUse={() => apply("seo_title", result.seo_title)} used={applied === "seo_title"} />
									<Suggestion label={"Meta descripción (" + result.seo_description.length + "/170)"} text={result.seo_description} onUse={() => apply("seo_description", result.seo_description)} used={applied === "seo_description"} />
								</>
							)}
							{result.task === "polish" && (
								<Suggestion
									label="Texto sugerido"
									text={result.text}
									onUse={() => apply("append_paragraph", result.text)}
									useLabel="Agregar como bloque de texto al final"
									used={applied === "append_paragraph"}
								/>
							)}
							{result.task === "outline" && (
								<div className="space-y-2">
									<p className="text-xs font-medium text-zinc-500">Esquema sugerido</p>
									<ol className="list-decimal space-y-1 pl-5">
										{(result.outline || []).map((item, i) => (
											<li key={i}>{item}</li>
										))}
									</ol>
									<Button
										outline
										type="button"
										onClick={() => apply("append_outline", result.outline || [])}
										disabled={!(result.outline || []).length}
									>
										{applied === "append_outline" ? "Agregado ✓" : "Agregar como encabezados al final"}
									</Button>
								</div>
							)}
							<p className="text-[11px] text-zinc-500">Revisa la sugerencia: la IA puede equivocarse. Recuerda guardar el artículo.</p>
						</div>
					)}
				</div>
			)}
		</section>
	);
}

function Suggestion({ label, text, onUse, useLabel = "Usar", used }) {
	const [copied, setCopied] = useState(false);
	return (
		<div className="space-y-1">
			<p className="text-xs font-medium text-zinc-500">{label}</p>
			<p className="whitespace-pre-line">{text || "—"}</p>
			<div className="flex flex-wrap gap-2">
				<Button outline type="button" onClick={onUse} disabled={!text}>
					{used ? "Aplicado ✓" : useLabel}
				</Button>
				<Button
					plain
					type="button"
					disabled={!text}
					onClick={async () => {
						try {
							await navigator.clipboard.writeText(text);
							setCopied(true);
							setTimeout(() => setCopied(false), 1500);
						} catch {
							setCopied(false);
						}
					}}
				>
					{copied ? "Copiado" : "Copiar"}
				</Button>
			</div>
		</div>
	);
}
