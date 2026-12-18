import { useId, useMemo, useRef, useState } from "react";
import {
	ArrowDownIcon,
	ArrowUpIcon,
	DocumentDuplicateIcon,
	EyeIcon,
	PencilSquareIcon,
	TrashIcon,
	PlusIcon,
} from "@heroicons/react/16/solid";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import { Textarea } from "@/Components/Catalyst/textarea";
import RichTextField from "./RichTextField";
import MediaField from "./MediaField";
import CtaTargetPicker from "./CtaTargetPicker";
import BlockLivePreview from "./BlockLivePreview";
import { errorsWithPrefix, uid } from "./utils";

export const BLOCK_TYPES = [
	{ type: "paragraph", label: "Texto" },
	{ type: "heading", label: "Encabezado" },
	{ type: "list", label: "Lista" },
	{ type: "quote", label: "Cita" },
	{ type: "image", label: "Imagen" },
	{ type: "video", label: "Video" },
	{ type: "audio", label: "Audio" },
	{ type: "embed", label: "YouTube / Spotify" },
	{ type: "social", label: "Red social" },
	{ type: "cta", label: "Llamado a la acción" },
	{ type: "steps", label: "Pasos con icono e imagen" },
	{ type: "highlights", label: "Recuadro destacado" },
];

const DEFAULT_ICONS = [
	{ value: "heart-pulse", label: "Corazón / pulso" },
	{ value: "apple", label: "Manzana" },
	{ value: "run", label: "Persona corriendo" },
	{ value: "bed", label: "Cama" },
	{ value: "droplet", label: "Gota" },
	{ value: "lotus", label: "Flor de loto" },
];

const LABELS = Object.fromEntries(BLOCK_TYPES.map((b) => [b.type, b.label]));

const DEFAULT_DATA = {
	paragraph: () => ({ text: "" }),
	heading: () => ({ text: "", level: 2 }),
	list: () => ({ style: "unordered", items: [""] }),
	quote: () => ({ text: "", cite: "" }),
	image: () => ({ media_id: null, alt: "", caption: "" }),
	video: () => ({ media_id: null, title: "", caption: "" }),
	audio: () => ({ media_id: null, title: "", caption: "" }),
	embed: () => ({ url: "", caption: "" }),
	social: () => ({ url: "", caption: "" }),
	cta: () => ({ label: "", text: "", target: null }),
	steps: () => ({ title: "", numbered: true, items: [newStep()] }),
	highlights: () => ({ title: "", items: [{ icon: "heart-pulse", text: "" }] }),
};

function newStep() {
	return { icon: "heart-pulse", title: "", text: "", media_id: null, alt: "", media: null };
}

export function newBlock(type) {
	return { id: uid(), type, data: DEFAULT_DATA[type](), media: null };
}

/** Cuenta palabras aproximadas en todos los bloques del artículo. */
export function countBlockWords(blocks = []) {
	const text = blocks
		.map(({ type, data = {} }) => {
			if (type === "paragraph" || type === "heading" || type === "quote") return data.text || "";
			if (type === "list") return (data.items || []).join(" ");
			if (type === "steps") return [data.title, ...(data.items || []).map((i) => (i.title || "") + " " + (i.text || ""))].join(" ");
			if (type === "highlights") return [data.title, ...(data.items || []).map((i) => i.text || "")].join(" ");
			if (type === "cta") return [data.text, data.label].join(" ");
			return "";
		})
		.join(" ")
		.replace(/[*_#>\x60\[\]()]/g, " ");
	return text.split(/\s+/).filter(Boolean).length;
}

/** Bloques listos para enviar: sin datos de vista previa del editor. */
export function serializeBlocks(blocks) {
	return blocks.map(({ id, type, data }) => ({
		id,
		type,
		data:
			type === "list"
				? { ...data, items: (data.items || []).map((i) => i.trim()).filter(Boolean) }
				: type === "steps"
					? { ...data, items: (data.items || []).map(({ media, ...item }) => item) }
					: data,
	}));
}

export default function BlockEditor({ blocks, onChange, errors, ctaOptions, mediaConfig, iconOptions = DEFAULT_ICONS }) {
	const listRef = useRef(null);
	const [previewIds, setPreviewIds] = useState(() => new Set());

	const stats = useMemo(() => {
		const words = countBlockWords(blocks);
		const minutes = Math.max(1, Math.ceil(words / 200));
		return { words, minutes };
	}, [blocks]);

	const allPreviewing = blocks.length > 0 && blocks.every((b) => previewIds.has(b.id));

	const toggleBlockPreview = (id) => {
		setPreviewIds((current) => {
			const next = new Set(current);
			if (next.has(id)) next.delete(id);
			else next.add(id);
			return next;
		});
	};

	const toggleAllPreviews = () => {
		if (allPreviewing) {
			setPreviewIds(new Set());
		} else {
			setPreviewIds(new Set(blocks.map((b) => b.id)));
		}
	};

	const focusBlock = (index) => {
		requestAnimationFrame(() => {
			listRef.current?.querySelectorAll("[data-block-card]")?.[index]?.focus();
		});
	};

	const insert = (index, type) => {
		const next = [...blocks];
		next.splice(index, 0, newBlock(type));
		onChange(next);
		focusBlock(index);
	};

	const duplicate = (index) => {
		const source = blocks[index];
		if (!source) return;
		const clonedData = JSON.parse(JSON.stringify(source.data || {}));
		const copy = {
			...source,
			id: uid(),
			data: clonedData,
		};
		const next = [...blocks];
		next.splice(index + 1, 0, copy);
		onChange(next);
		focusBlock(index + 1);
	};

	const update = (index, patch) => {
		onChange(blocks.map((block, i) => (i === index ? { ...block, ...patch } : block)));
	};

	const remove = (index) => {
		const removed = blocks[index];
		if (removed) {
			setPreviewIds((current) => {
				if (!current.has(removed.id)) return current;
				const next = new Set(current);
				next.delete(removed.id);
				return next;
			});
		}
		onChange(blocks.filter((_, i) => i !== index));
		focusBlock(Math.max(0, index - 1));
	};

	const move = (index, delta) => {
		const target = index + delta;
		if (target < 0 || target >= blocks.length) return;
		const next = [...blocks];
		[next[index], next[target]] = [next[target], next[index]];
		onChange(next);
		focusBlock(target);
	};

	return (
		<div className="space-y-3">
			<div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 bg-zinc-50/80 px-3.5 py-2 text-xs text-zinc-600 dark:border-white/10 dark:bg-zinc-900/60 dark:text-zinc-300">
				<div className="flex flex-wrap items-center gap-x-3 gap-y-1">
					<span>
						<strong className="font-semibold text-zinc-900 dark:text-white">{blocks.length}</strong> {blocks.length === 1 ? "bloque" : "bloques"}
					</span>
					<span aria-hidden="true">·</span>
					<span>
						<strong className="font-semibold text-zinc-900 dark:text-white">{stats.words}</strong> palabras
					</span>
					<span aria-hidden="true">·</span>
					<span>~{stats.minutes} min de lectura</span>
				</div>
				{blocks.length > 0 && (
					<button
						type="button"
						onClick={toggleAllPreviews}
						className="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-xs font-semibold text-[#0B1F4B] shadow-2xs transition hover:border-[#1D6FE0] hover:text-[#1D6FE0] dark:border-white/15 dark:bg-zinc-800 dark:text-white"
					>
						{allPreviewing ? <PencilSquareIcon className="size-3.5" /> : <EyeIcon className="size-3.5" />}
						{allPreviewing ? "Editar todos" : "Previsualizar todos"}
					</button>
				)}
			</div>

			{errors.blocks && (
				<p className="text-sm text-red-600" role="alert">
					{errors.blocks}
				</p>
			)}

			<ol ref={listRef} className="space-y-3" aria-label="Bloques del contenido">
				{blocks.map((block, index) => {
					const blockErrors = errorsWithPrefix(errors, "blocks." + index + ".");
					const fieldError = (field) => errors["blocks." + index + "." + field];
					const isPreview = previewIds.has(block.id);

					return (
						<li key={block.id}>
							<section
								data-block-card
								tabIndex={-1}
								aria-label={"Bloque " + (index + 1) + ": " + LABELS[block.type]}
								className={
									"rounded-xl border bg-white p-4 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:bg-zinc-900 " +
									(blockErrors.length ? "border-red-400" : isPreview ? "border-blue-200 bg-blue-50/15" : "border-zinc-200 dark:border-white/10")
								}
							>
								<header className="mb-3 flex flex-wrap items-center justify-between gap-2">
									<div className="flex items-center gap-2">
										<span className="text-xs font-semibold uppercase tracking-wide text-zinc-500">
											{index + 1}. {LABELS[block.type]}
										</span>
										{isPreview && (
											<span className="rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-[#1D6FE0]">
												Vista previa en vivo
											</span>
										)}
									</div>
									<div className="flex items-center gap-1">
										<button
											type="button"
											onClick={() => toggleBlockPreview(block.id)}
											aria-pressed={isPreview}
											className={
												"inline-flex items-center gap-1 rounded-lg border px-2 py-1 text-xs font-medium transition " +
												(isPreview
													? "border-[#1D6FE0] bg-[#EEF4FF] text-[#0B1F4B]"
													: "border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-800 dark:text-zinc-200")
											}
										>
											{isPreview ? <PencilSquareIcon className="size-3.5" /> : <EyeIcon className="size-3.5" />}
											{isPreview ? "Editar" : "Vista previa"}
										</button>
										<Button plain type="button" onClick={() => duplicate(index)} aria-label={"Duplicar bloque " + (index + 1)} title="Duplicar bloque">
											<DocumentDuplicateIcon />
										</Button>
										<Button plain type="button" onClick={() => move(index, -1)} disabled={index === 0} aria-label={"Subir bloque " + (index + 1)}>
											<ArrowUpIcon />
										</Button>
										<Button plain type="button" onClick={() => move(index, 1)} disabled={index === blocks.length - 1} aria-label={"Bajar bloque " + (index + 1)}>
											<ArrowDownIcon />
										</Button>
										<Button plain type="button" onClick={() => remove(index)} aria-label={"Eliminar bloque " + (index + 1)}>
											<TrashIcon className="!text-red-600" />
										</Button>
									</div>
								</header>

								{isPreview ? (
									<div className="rounded-xl border border-slate-100 bg-white p-4 shadow-2xs">
										<BlockLivePreview block={block} compact />
									</div>
								) : (
									<BlockFields
										block={block}
										onData={(data) => update(index, { data: { ...block.data, ...data } })}
										onMedia={(media) => update(index, { media, data: { ...block.data, media_id: media?.id ?? null } })}
										fieldError={fieldError}
										ctaOptions={ctaOptions}
										mediaConfig={mediaConfig}
										iconOptions={iconOptions}
									/>
								)}

								{errors["blocks." + index] && (
									<p className="mt-2 text-sm text-red-600">{errors["blocks." + index]}</p>
								)}
							</section>
							<InsertMenu onInsert={(type) => insert(index + 1, type)} compact />
						</li>
					);
				})}
			</ol>

			{blocks.length === 0 && (
				<p className="rounded-xl border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500">
					El artículo aún no tiene contenido. Agrega tu primer bloque o usa el generador completo con IA.
				</p>
			)}

			{blocks.length === 0 && <InsertMenu onInsert={(type) => insert(0, type)} />}
		</div>
	);
}
function InsertMenu({ onInsert, compact = false }) {
	const id = useId();

	return (
		<div className={`flex items-center gap-2 ${compact ? "py-1 pl-2" : "pt-2"}`}>
			<label htmlFor={id} className="sr-only">
				Agregar bloque
			</label>
			<PlusIcon className="size-4 text-zinc-400" aria-hidden="true" />
			<select
				id={id}
				value=""
				onChange={(e) => {
					if (e.target.value) onInsert(e.target.value);
				}}
				className="rounded-md border-0 bg-transparent py-1 pl-1 pr-7 text-sm text-zinc-600 hover:text-famedic-dark focus:ring-2 focus:ring-famedic-light dark:text-zinc-300"
			>
				<option value="">{compact ? "Agregar bloque aquí…" : "Agregar bloque…"}</option>
				{BLOCK_TYPES.map((option) => (
					<option key={option.type} value={option.type}>
						{option.label}
					</option>
				))}
			</select>
		</div>
	);
}

function Field({ label, error, children, hint }) {
	const id = useId();

	return (
		<div className="space-y-1">
			<label htmlFor={id} className="block text-sm font-medium text-zinc-950 dark:text-white">
				{label}
			</label>
			{children(id, Boolean(error))}
			{hint && <p className="text-xs text-zinc-500">{hint}</p>}
			{error && <p className="text-sm text-red-600">{error}</p>}
		</div>
	);
}

function BlockFields({ block, onData, onMedia, fieldError, ctaOptions, mediaConfig, iconOptions }) {
	const { data } = block;

	switch (block.type) {
		case "steps":
			return <StepsFields data={data} onData={onData} fieldError={fieldError} mediaConfig={mediaConfig} iconOptions={iconOptions} />;
		case "highlights":
			return <HighlightsFields data={data} onData={onData} fieldError={fieldError} iconOptions={iconOptions} />;
		case "paragraph":
			return (
				<Field label="Texto" error={fieldError("text")}>
					{(id, invalid) => (
						<RichTextField id={id} label="Texto" value={data.text} invalid={invalid} onChange={(text) => onData({ text })} />
					)}
				</Field>
			);
		case "heading":
			return (
				<div className="grid gap-3 sm:grid-cols-[8rem_1fr]">
					<Field label="Nivel">
						{(id) => (
							<Select id={id} value={data.level} onChange={(e) => onData({ level: Number(e.target.value) })}>
								<option value={2}>H2</option>
								<option value={3}>H3</option>
								<option value={4}>H4</option>
							</Select>
						)}
					</Field>
					<Field label="Encabezado" error={fieldError("text")}>
						{(id, invalid) => <Input id={id} value={data.text} invalid={invalid} onChange={(e) => onData({ text: e.target.value })} />}
					</Field>
				</div>
			);
		case "list":
			return (
				<div className="space-y-3">
					<Field label="Tipo de lista">
						{(id) => (
							<Select id={id} value={data.style} onChange={(e) => onData({ style: e.target.value })}>
								<option value="unordered">Viñetas</option>
								<option value="ordered">Numerada</option>
							</Select>
						)}
					</Field>
					<Field label="Elementos" error={fieldError("items")} hint="Un elemento por línea. Admite **negritas**, *cursivas* y [enlaces](https://…).">
						{(id, invalid) => (
							<Textarea id={id} rows={4} value={(data.items || []).join("\n")} invalid={invalid} onChange={(e) => onData({ items: e.target.value.split("\n") })} />
						)}
					</Field>
				</div>
			);
		case "quote":
			return (
				<div className="space-y-3">
					<Field label="Cita" error={fieldError("text")}>
						{(id, invalid) => <Textarea id={id} rows={3} value={data.text} invalid={invalid} onChange={(e) => onData({ text: e.target.value })} />}
					</Field>
					<Field label="Fuente (opcional)" error={fieldError("cite")}>
						{(id) => <Input id={id} value={data.cite} onChange={(e) => onData({ cite: e.target.value })} />}
					</Field>
				</div>
			);
		case "image":
			return (
				<div className="space-y-3">
					<MediaField kind="image" label="Imagen" media={block.media} onChange={onMedia} config={mediaConfig} error={fieldError("media_id")} />
					<Field label="Texto alternativo" error={fieldError("alt")} hint="Describe la imagen para personas que usan lector de pantalla.">
						{(id, invalid) => <Input id={id} value={data.alt} invalid={invalid} onChange={(e) => onData({ alt: e.target.value })} />}
					</Field>
					<Field label="Pie de imagen (opcional)" error={fieldError("caption")}>
						{(id) => <Input id={id} value={data.caption} onChange={(e) => onData({ caption: e.target.value })} />}
					</Field>
				</div>
			);
		case "video":
		case "audio":
			return (
				<div className="space-y-3">
					<MediaField
						kind={block.type}
						label={block.type === "video" ? "Archivo de video" : "Archivo de audio"}
						media={block.media}
						onChange={onMedia}
						config={mediaConfig}
						error={fieldError("media_id")}
					/>
					<Field label="Título (opcional)" error={fieldError("title")}>
						{(id) => <Input id={id} value={data.title} onChange={(e) => onData({ title: e.target.value })} />}
					</Field>
					<Field label="Descripción (opcional)" error={fieldError("caption")}>
						{(id) => <Input id={id} value={data.caption} onChange={(e) => onData({ caption: e.target.value })} />}
					</Field>
				</div>
			);
		case "embed":
			return (
				<div className="space-y-3">
					<Field label="Enlace de YouTube o Spotify" error={fieldError("url")} hint="Ejemplo: https://www.youtube.com/watch?v=… o https://open.spotify.com/episode/…">
						{(id, invalid) => <Input id={id} type="url" value={data.url} invalid={invalid} onChange={(e) => onData({ url: e.target.value })} />}
					</Field>
					<Field label="Descripción (opcional)" error={fieldError("caption")}>
						{(id) => <Input id={id} value={data.caption} onChange={(e) => onData({ caption: e.target.value })} />}
					</Field>
				</div>
			);
		case "social":
			return (
				<div className="space-y-3">
					<Field label="Enlace de Instagram, Facebook o TikTok" error={fieldError("url")} hint="Si la publicación no admite inserción, se mostrará como tarjeta con enlace.">
						{(id, invalid) => <Input id={id} type="url" value={data.url} invalid={invalid} onChange={(e) => onData({ url: e.target.value })} />}
					</Field>
					<Field label="Descripción (opcional)" error={fieldError("caption")}>
						{(id) => <Input id={id} value={data.caption} onChange={(e) => onData({ caption: e.target.value })} />}
					</Field>
				</div>
			);
		case "cta":
			return (
				<div className="space-y-3">
					<Field label="Texto del botón" error={fieldError("label")}>
						{(id, invalid) => <Input id={id} maxLength={80} value={data.label} invalid={invalid} onChange={(e) => onData({ label: e.target.value })} />}
					</Field>
					<Field label="Texto de apoyo (opcional)" error={fieldError("text")}>
						{(id) => <Input id={id} maxLength={300} value={data.text} onChange={(e) => onData({ text: e.target.value })} />}
					</Field>
					<CtaTargetPicker
						value={data.target}
						onChange={(target) => onData({ target })}
						options={ctaOptions}
						error={fieldError("target")}
					/>
				</div>
			);
		default:
			return null;
	}
}


function IconSelect({ value, onChange, options, label = "Icono" }) {
	return (
		<Select aria-label={label} value={value || "heart-pulse"} onChange={(e) => onChange(e.target.value)}>
			{options.map((option) => (
				<option key={option.value} value={option.value}>
					{option.label}
				</option>
			))}
		</Select>
	);
}

function StepsFields({ data, onData, fieldError, mediaConfig, iconOptions }) {
	const items = data.items || [];
	const setItem = (index, patch) => onData({ items: items.map((item, i) => (i === index ? { ...item, ...patch } : item)) });
	const removeItem = (index) => onData({ items: items.filter((_, i) => i !== index) });
	const moveItem = (index, delta) => {
		const target = index + delta;
		if (target < 0 || target >= items.length) return;
		const next = [...items];
		[next[index], next[target]] = [next[target], next[index]];
		onData({ items: next });
	};

	return (
		<div className="space-y-3">
			<Field label="Título de la sección (opcional)" error={fieldError("title")}>
				{(id) => <Input id={id} maxLength={200} value={data.title || ""} onChange={(e) => onData({ title: e.target.value })} />}
			</Field>
			<label className="flex items-center gap-2 text-sm">
				<input type="checkbox" checked={data.numbered !== false} onChange={(e) => onData({ numbered: e.target.checked })} className="rounded border-zinc-300" />
				Numerar los pasos (1., 2., 3.…)
			</label>
			{fieldError("items") && <p className="text-sm text-red-600">{fieldError("items")}</p>}
			<ol className="space-y-3">
				{items.map((item, index) => (
					<li key={index} className="space-y-2 rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-white/10 dark:bg-white/5">
						<div className="flex items-center justify-between gap-2">
							<span className="text-xs font-semibold text-zinc-500">Paso {index + 1}</span>
							<div className="flex gap-1">
								<Button plain type="button" onClick={() => moveItem(index, -1)} disabled={index === 0} aria-label={"Subir paso " + (index + 1)}>
									<ArrowUpIcon />
								</Button>
								<Button plain type="button" onClick={() => moveItem(index, 1)} disabled={index === items.length - 1} aria-label={"Bajar paso " + (index + 1)}>
									<ArrowDownIcon />
								</Button>
								<Button plain type="button" onClick={() => removeItem(index)} aria-label={"Eliminar paso " + (index + 1)}>
									<TrashIcon className="!text-red-600" />
								</Button>
							</div>
						</div>
						<div className="grid gap-2 sm:grid-cols-[12rem_minmax(0,1fr)]">
							<IconSelect value={item.icon} onChange={(icon) => setItem(index, { icon })} options={iconOptions} />
							<Input aria-label={"Título del paso " + (index + 1)} placeholder="Título del paso" maxLength={160} value={item.title || ""} invalid={Boolean(fieldError("items." + index + ".title"))} onChange={(e) => setItem(index, { title: e.target.value })} />
						</div>
						{fieldError("items." + index + ".title") && <p className="text-sm text-red-600">{fieldError("items." + index + ".title")}</p>}
						<Textarea aria-label={"Texto del paso " + (index + 1)} rows={2} maxLength={1000} placeholder="Descripción" value={item.text || ""} onChange={(e) => setItem(index, { text: e.target.value })} />
						<MediaField
							kind="image"
							label={"Imagen del paso " + (index + 1) + " (opcional)"}
							media={item.media}
							config={mediaConfig}
							error={fieldError("items." + index + ".media_id")}
							onChange={(media) => setItem(index, { media, media_id: media?.id ?? null })}
						/>
						{item.media_id && (
							<Input aria-label={"Texto alternativo del paso " + (index + 1)} placeholder="Texto alternativo de la imagen" maxLength={255} value={item.alt || ""} invalid={Boolean(fieldError("items." + index + ".alt"))} onChange={(e) => setItem(index, { alt: e.target.value })} />
						)}
						{fieldError("items." + index + ".alt") && <p className="text-sm text-red-600">{fieldError("items." + index + ".alt")}</p>}
					</li>
				))}
			</ol>
			<Button outline type="button" onClick={() => onData({ items: [...items, newStep()] })} disabled={items.length >= 12}>
				<PlusIcon />
				Agregar paso
			</Button>
		</div>
	);
}

function HighlightsFields({ data, onData, fieldError, iconOptions }) {
	const items = data.items || [];
	const setItem = (index, patch) => onData({ items: items.map((item, i) => (i === index ? { ...item, ...patch } : item)) });

	return (
		<div className="space-y-3">
			<Field label="Título del recuadro" error={fieldError("title")} hint="Ejemplo: ¿Por qué son importantes?">
				{(id) => <Input id={id} maxLength={200} value={data.title || ""} onChange={(e) => onData({ title: e.target.value })} />}
			</Field>
			{items.map((item, index) => (
				<div key={index} className="grid gap-2 sm:grid-cols-[12rem_minmax(0,1fr)_auto]">
					<IconSelect value={item.icon} onChange={(icon) => setItem(index, { icon })} options={iconOptions} />
					<Input aria-label={"Texto " + (index + 1)} maxLength={200} value={item.text || ""} onChange={(e) => setItem(index, { text: e.target.value })} />
					<Button plain type="button" onClick={() => onData({ items: items.filter((_, i) => i !== index) })} aria-label={"Eliminar elemento " + (index + 1)}>
						<TrashIcon className="!text-red-600" />
					</Button>
				</div>
			))}
			<Button outline type="button" onClick={() => onData({ items: [...items, { icon: "heart-pulse", text: "" }] })} disabled={items.length >= 6}>
				<PlusIcon />
				Agregar elemento
			</Button>
		</div>
	);
}
