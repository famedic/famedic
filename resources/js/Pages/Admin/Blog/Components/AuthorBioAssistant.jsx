import { useState } from "react";
import axios from "axios";
import { SparklesIcon } from "@heroicons/react/16/solid";
import { Button } from "@/Components/Catalyst/button";
import { Select } from "@/Components/Catalyst/select";
import { Textarea } from "@/Components/Catalyst/textarea";
import { aiErrorMessage } from "./aiRequest";

/**
 * "Generar biografía con IA" para el perfil de escritor.
 * Usa nombre, cargo/especialidad y biografía actual; el editor revisa la
 * sugerencia antes de insertarla y nada se guarda hasta pulsar "Guardar perfil".
 */
export default function AuthorBioAssistant({ authorId, displayName, headline, bio, onApply, aiAvailable = true }) {
	const [open, setOpen] = useState(false);
	const [mode, setMode] = useState("generate");
	const [tone, setTone] = useState("profesional");
	const [length, setLength] = useState("breve");
	const [instructions, setInstructions] = useState("");
	const [loading, setLoading] = useState(false);
	const [error, setError] = useState(null);
	const [suggestion, setSuggestion] = useState(null);

	const generate = async (requestedMode = mode) => {
		setLoading(true);
		setError(null);
		try {
			const { data } = await axios.post(route("admin.blog.ai.author-bio"), {
				mode: requestedMode,
				tone,
				length,
				instructions,
				display_name: displayName || "",
				headline: headline || "",
				bio: requestedMode === "improve" && suggestion ? suggestion : bio || "",
				author_id: authorId || null,
			});
			setSuggestion(data.suggestion?.bio || "");
		} catch (e) {
			setError(aiErrorMessage(e));
		} finally {
			setLoading(false);
		}
	};

	return (
		<div className="space-y-2">
			<Button outline type="button" onClick={() => setOpen((v) => !v)} aria-expanded={open}>
				<SparklesIcon className="!text-famedic-light" />
				Generar biografía con IA
			</Button>

			{open && (
				<div className="space-y-3 rounded-xl border border-famedic-light/30 bg-famedic-light/5 p-3">
					<div className="flex items-center justify-between gap-2">
						<p className="text-sm font-semibold">Asistente IA · Biografía</p>
						<button type="button" className="text-xs text-zinc-500 underline" onClick={() => setOpen(false)}>
							Cerrar
						</button>
					</div>

					{!aiAvailable && (
						<p className="rounded-md bg-amber-50 p-2 text-xs text-amber-800">
							La IA no está configurada en el servidor (falta OPENAI_API_KEY).
						</p>
					)}

					<div className="grid gap-2 sm:grid-cols-3">
						<label className="text-xs font-medium">
							Acción
							<Select value={mode} onChange={(e) => setMode(e.target.value)} className="mt-1">
								<option value="generate">Generar nueva</option>
								<option value="improve">Mejorar biografía actual</option>
							</Select>
						</label>
						<label className="text-xs font-medium">
							Tono
							<Select value={tone} onChange={(e) => setTone(e.target.value)} className="mt-1">
								<option value="profesional">Profesional</option>
								<option value="cercano">Cercano</option>
							</Select>
						</label>
						<label className="text-xs font-medium">
							Extensión
							<Select value={length} onChange={(e) => setLength(e.target.value)} className="mt-1">
								<option value="breve">Breve</option>
								<option value="media">Media</option>
							</Select>
						</label>
					</div>

					<label className="block text-xs font-medium">
						Indicaciones (opcional)
						<Textarea
							rows={2}
							maxLength={600}
							value={instructions}
							onChange={(e) => setInstructions(e.target.value)}
							placeholder="Ej. Menciona su enfoque en prevención y chequeos anuales."
							className="mt-1"
						/>
					</label>
					<p className="text-[11px] text-zinc-500">
						Se usan el nombre público, el cargo o especialidad y la biografía actual. No inventa credenciales; revisa el resultado antes de guardar.
					</p>

					<div className="flex flex-wrap gap-2">
						<Button type="button" color="famedic" disabled={loading || !aiAvailable} onClick={() => generate(mode)}>
							<SparklesIcon />
							{loading ? "Generando…" : suggestion ? "Generar otra vez" : "Generar"}
						</Button>
						{suggestion && bio && mode !== "improve" && (
							<Button outline type="button" disabled={loading} onClick={() => generate("improve")}>
								Mejorar esta sugerencia
							</Button>
						)}
					</div>

					{loading && (
						<p role="status" className="text-xs text-zinc-600">
							Consultando a la IA…
						</p>
					)}
					{error && (
						<p role="alert" className="text-sm text-red-600">
							{error}
						</p>
					)}

					{suggestion !== null && !loading && (
						<div className="space-y-2 rounded-lg border border-zinc-200 bg-white p-3 dark:border-white/10 dark:bg-zinc-900">
							<p className="text-xs font-medium text-zinc-500">Sugerencia ({suggestion.length}/1000)</p>
							<p className="whitespace-pre-line text-sm">{suggestion}</p>
							<div className="flex flex-wrap gap-2">
								<Button
									type="button"
									color="famedic"
									onClick={() => {
										onApply(suggestion);
										setOpen(false);
									}}
								>
									{bio ? "Reemplazar biografía" : "Usar biografía"}
								</Button>
								{bio && (
									<Button
										outline
										type="button"
										onClick={() => {
											onApply((bio.trim() + "\n\n" + suggestion).slice(0, 1000));
											setOpen(false);
										}}
									>
										Agregar al final
									</Button>
								)}
								<Button plain type="button" onClick={() => setSuggestion(null)}>
									Descartar
								</Button>
							</div>
						</div>
					)}
				</div>
			)}
		</div>
	);
}
