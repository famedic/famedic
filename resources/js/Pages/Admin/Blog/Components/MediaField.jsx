import { useEffect, useId, useRef, useState } from "react";
import axios from "axios";
import {
	ArrowUpTrayIcon,
	ClipboardDocumentIcon,
	PhotoIcon,
	ScissorsIcon,
	XMarkIcon,
} from "@heroicons/react/16/solid";
import { Button } from "@/Components/Catalyst/button";
import { Dialog, DialogTitle, DialogBody, DialogActions } from "@/Components/Catalyst/dialog";
import { humanBytes } from "./utils";
import ImageCropModal from "./ImageCropModal";

function uploadToProvider(upload, file, onProgress) {
	return new Promise((resolve, reject) => {
		const body = new FormData();
		Object.entries(upload.fields).forEach(([key, value]) => body.append(key, value));
		body.append("file", file);

		// XHR sin cabeceras personalizadas: el navegador sube directo al proveedor
		// con la firma de alcance limitado; no se envían cookies ni CSRF.
		const xhr = new XMLHttpRequest();
		xhr.open("POST", upload.upload_url);
		xhr.upload.onprogress = (event) => {
			if (event.lengthComputable) onProgress(Math.round((event.loaded / event.total) * 100));
		};
		xhr.onload = () => {
			let payload = null;
			try {
				payload = JSON.parse(xhr.responseText);
			} catch {
				payload = null;
			}
			if (xhr.status >= 200 && xhr.status < 300 && payload) {
				resolve(payload);
			} else {
				reject(new Error(payload?.error?.message ? "Cloudinary: " + payload.error.message : "La carga falló. Intenta de nuevo."));
			}
		};
		xhr.onerror = () => reject(new Error("Error de red durante la carga."));
		xhr.onabort = () => reject(new Error("Carga cancelada."));
		xhr.send(body);
	});
}

function serverMessage(error, fallback) {
	const data = error?.response?.data;
	if (data?.errors) {
		const first = Object.values(data.errors)[0];
		return Array.isArray(first) ? first[0] : String(first);
	}
	return data?.message || error?.message || fallback;
}

async function uploadLocal(file, kind, onProgress) {
	const body = new FormData();
	body.append("kind", kind);
	body.append("file", file);
	const { data } = await axios.post(route("admin.blog.media.upload"), body, {
		headers: { "Content-Type": "multipart/form-data" },
		onUploadProgress: (event) => {
			if (event.total) onProgress(Math.round((event.loaded / event.total) * 100));
		},
	});
	return data.media;
}

export async function uploadBlogMedia(file, kind, onProgress = () => {}, config = null) {
	if (config?.mode === "local") {
		return uploadLocal(file, kind, onProgress);
	}
	const { data: ticket } = await axios.post(route("admin.blog.media.sign"), {
		kind,
		filename: file.name,
		bytes: file.size,
		mime: file.type || null,
	});
	const result = await uploadToProvider(ticket.upload, file, onProgress);
	const { data } = await axios.post(route("admin.blog.media.confirm", ticket.media.id), {
		public_id: result.public_id,
		version: result.version,
		signature: result.signature,
	});
	return data.media;
}

function extensionOf(file) {
	const fromName = file.name?.includes(".") ? file.name.split(".").pop()?.toLowerCase() : null;
	if (fromName) return fromName === "jpeg" ? "jpg" : fromName;
	const map = { "image/jpeg": "jpg", "image/png": "png", "image/webp": "webp", "image/gif": "gif" };
	return map[file.type] || null;
}

/**
 * Campo de medio: valida tipo/tamaño antes de subir, muestra progreso y
 * errores, y sólo cambia su propio valor (el resto del formulario se conserva).
 *
 * Para imágenes ofrece además: arrastrar y soltar, pegar desde el portapapeles,
 * elegir de la biblioteca de imágenes del blog y recortar/optimizar antes de subir.
 *
 * crop: { aspect, maxSize, avatar } activa el recorte por defecto.
 */
export default function MediaField({ kind, media, onChange, config, label, error, crop = null, enableLibrary = true }) {
	const inputId = useId();
	const inputRef = useRef(null);
	const zoneRef = useRef(null);
	const [progress, setProgress] = useState(null);
	const [uploadError, setUploadError] = useState(null);
	const [dragging, setDragging] = useState(false);
	const [cropSource, setCropSource] = useState(null); // { url, name, size, revoke }
	const [libraryOpen, setLibraryOpen] = useState(false);
	const kindConfig = config?.kinds?.[kind];
	const localMode = config?.mode === "local";
	const kindAllowed = !localMode || (config?.local_kinds || ["image"]).includes(kind);
	const enabled = Boolean(config?.enabled && kindConfig && kindAllowed);
	const isImage = kind === "image";
	const cropEnabled = isImage && crop !== false;

	const closeCrop = () => {
		setCropSource((current) => {
			if (current?.revoke) URL.revokeObjectURL(current.url);
			return null;
		});
	};

	const validate = (file) => {
		if (!kindConfig) return "Tipo de medio no disponible.";
		const extension = extensionOf(file);
		const formats = kindConfig.formats.map((f) => (f === "jpeg" ? "jpg" : f));
		if (!extension || !formats.includes(extension)) {
			return "Formato no admitido. Usa: " + kindConfig.formats.join(", ") + ".";
		}
		if (file.size > kindConfig.max_bytes) {
			return "El archivo pesa " + humanBytes(file.size) + "; el máximo es " + humanBytes(kindConfig.max_bytes) + ".";
		}
		return null;
	};

	const upload = async (file) => {
		setProgress(0);
		try {
			const uploaded = await uploadBlogMedia(file, kind, setProgress, config);
			onChange(uploaded);
			return true;
		} catch (exception) {
			setUploadError(serverMessage(exception, "No se pudo subir el archivo."));
			return false;
		} finally {
			setProgress(null);
		}
	};

	/** Recibe un archivo (selector, arrastre o pegado). Las imágenes pasan por el recorte. */
	const receive = async (file, { skipCrop = false } = {}) => {
		if (!file || !enabled) return;
		setUploadError(null);
		const problem = validate(file);
		if (problem) {
			setUploadError(problem);
			return;
		}
		if (cropEnabled && !skipCrop) {
			setCropSource({ url: URL.createObjectURL(file), name: file.name || "imagen", size: file.size, revoke: true });
			return;
		}
		await upload(file);
	};

	const choose = async (event) => {
		const file = event.target.files?.[0];
		event.target.value = "";
		await receive(file);
	};

	const onDrop = async (event) => {
		event.preventDefault();
		setDragging(false);
		const file = Array.from(event.dataTransfer?.files || [])[0];
		await receive(file);
	};

	const onPaste = async (event) => {
		if (!isImage || !enabled) return;
		const item = Array.from(event.clipboardData?.items || []).find((i) => i.type.startsWith("image/"));
		if (!item) return;
		event.preventDefault();
		const file = item.getAsFile();
		if (file) await receive(file);
	};

	const recropExisting = () => {
		if (!media?.url) return;
		setUploadError(null);
		setCropSource({ url: media.url, name: media.original_filename || "imagen", size: media.bytes ?? null, revoke: false });
	};

	const uploading = progress !== null;

	return (
		<div className="space-y-2" ref={zoneRef} onPaste={onPaste}>
			<label htmlFor={inputId} className="block text-sm font-medium text-zinc-950 dark:text-white">
				{label}
			</label>

			{media && (
				<div className="flex items-start gap-3 rounded-lg border border-zinc-200 p-2 dark:border-white/10">
					<Preview media={media} round={Boolean(crop?.avatar)} />
					<div className="min-w-0 flex-1 text-xs text-zinc-600 dark:text-zinc-300">
						<p className="truncate font-medium">{media.original_filename || "Archivo #" + media.id}</p>
						<p>
							{media.format?.toUpperCase()} {media.bytes ? "· " + humanBytes(media.bytes) : ""}
						</p>
						{cropEnabled && media.kind === "image" && (
							<button
								type="button"
								onClick={recropExisting}
								disabled={!enabled || uploading}
								className="mt-1 inline-flex items-center gap-1 text-famedic-light underline disabled:opacity-50"
							>
								<ScissorsIcon className="size-3.5" />
								Recortar / optimizar
							</button>
						)}
					</div>
					<Button plain type="button" onClick={() => onChange(null)} aria-label={"Quitar " + label.toLowerCase()}>
						<XMarkIcon />
					</Button>
				</div>
			)}

			{isImage ? (
				<div
					onDragOver={(e) => {
						e.preventDefault();
						if (enabled && !uploading) setDragging(true);
					}}
					onDragLeave={() => setDragging(false)}
					onDrop={onDrop}
					tabIndex={enabled ? 0 : -1}
					className={
						"rounded-lg border-2 border-dashed p-3 text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light " +
						(dragging ? "border-famedic-light bg-famedic-light/5" : "border-zinc-300 dark:border-white/15")
					}
				>
					<input
						ref={inputRef}
						id={inputId}
						type="file"
						className="sr-only"
						accept={kindConfig ? [...kindConfig.mimes, ...kindConfig.formats.map((f) => "." + f)].join(",") : undefined}
						onChange={choose}
						disabled={!enabled || uploading}
					/>
					<p className="text-xs text-zinc-600 dark:text-zinc-300">
						Arrastra una imagen aquí, pégala con <kbd className="rounded border px-1">Ctrl</kbd>+<kbd className="rounded border px-1">V</kbd> o
					</p>
					<div className="mt-2 flex flex-wrap justify-center gap-2">
						<Button outline type="button" disabled={!enabled || uploading} onClick={() => inputRef.current?.click()}>
							<ArrowUpTrayIcon />
							{media ? "Reemplazar" : "Elegir archivo"}
						</Button>
						{enableLibrary && (
							<Button outline type="button" disabled={!enabled || uploading} onClick={() => setLibraryOpen(true)}>
								<PhotoIcon />
								Biblioteca
							</Button>
						)}
					</div>
					{kindConfig && (
						<p className="mt-2 text-[11px] text-zinc-500">
							{kindConfig.formats.join(", ").toUpperCase()} · máx. {humanBytes(kindConfig.max_bytes)}
							{cropEnabled ? " · se recorta y optimiza antes de subir" : ""}
						</p>
					)}
				</div>
			) : (
				<div className="flex flex-wrap items-center gap-2">
					<input
						ref={inputRef}
						id={inputId}
						type="file"
						className="sr-only"
						accept={kindConfig ? [...kindConfig.mimes, ...kindConfig.formats.map((f) => "." + f)].join(",") : undefined}
						onChange={choose}
						disabled={!enabled || uploading}
					/>
					<Button outline type="button" disabled={!enabled || uploading} onClick={() => inputRef.current?.click()}>
						<ArrowUpTrayIcon />
						{media ? "Reemplazar" : "Subir archivo"}
					</Button>
					{kindConfig && (
						<span className="text-xs text-zinc-500">
							{kindConfig.formats.join(", ").toUpperCase()} · máx. {humanBytes(kindConfig.max_bytes)}
						</span>
					)}
				</div>
			)}

			{!config?.enabled && (
				<p className="text-xs text-amber-700">
					La carga de medios no está disponible: falta configurar Cloudinary en el servidor.
				</p>
			)}
			{config?.enabled && localMode && (
				<p className="text-xs text-zinc-500">
					{kindAllowed
						? "Cloudinary no está configurado: la imagen se guardará en el servidor (almacenamiento local)."
						: "Sin Cloudinary sólo se pueden subir imágenes."}
				</p>
			)}
			{config?.enabled && !localMode && isImage && (
				<p className="text-[11px] text-zinc-500">
					<ClipboardDocumentIcon className="mr-1 inline size-3" />
					Almacenamiento: Cloudinary
				</p>
			)}

			{uploading && (
				<div className="space-y-1" role="status" aria-live="polite">
					<div className="h-2 w-full overflow-hidden rounded-full bg-zinc-200">
						<div className="h-full bg-famedic-light transition-all" style={{ width: progress + "%" }} />
					</div>
					<p className="text-xs text-zinc-600">Subiendo… {progress}%</p>
				</div>
			)}

			{(uploadError || error) && (
				<p className="text-sm text-red-600" role="alert">
					{uploadError || error}
				</p>
			)}

			{cropEnabled && (
				<ImageCropModal
					open={Boolean(cropSource)}
					source={cropSource}
					defaultAspect={crop?.aspect || "16:9"}
					defaultMaxSize={crop?.maxSize || 1600}
					avatarPreview={Boolean(crop?.avatar)}
					title={crop?.avatar ? "Recortar y optimizar foto" : "Recortar y optimizar imagen"}
					onClose={closeCrop}
					onApply={async (file) => {
						const ok = await upload(file);
						if (ok) closeCrop();
					}}
				/>
			)}

			{isImage && enableLibrary && (
				<MediaLibraryDialog
					open={libraryOpen}
					onClose={() => setLibraryOpen(false)}
					onPick={(item) => {
						onChange(item);
						setLibraryOpen(false);
					}}
				/>
			)}
		</div>
	);
}

function MediaLibraryDialog({ open, onClose, onPick }) {
	const [items, setItems] = useState([]);
	const [loading, setLoading] = useState(false);
	const [error, setError] = useState(null);
	const [q, setQ] = useState("");

	useEffect(() => {
		if (!open) return undefined;
		let cancelled = false;
		setLoading(true);
		setError(null);
		const timer = setTimeout(() => {
			axios
				.get(route("admin.blog.media.library"), { params: { q } })
				.then(({ data }) => !cancelled && setItems(data.media || []))
				.catch((e) => !cancelled && setError(serverMessage(e, "No se pudo cargar la biblioteca.")))
				.finally(() => !cancelled && setLoading(false));
		}, 200);
		return () => {
			cancelled = true;
			clearTimeout(timer);
		};
	}, [open, q]);

	return (
		<Dialog open={open} onClose={onClose} size="3xl">
			<DialogTitle>Biblioteca de imágenes</DialogTitle>
			<DialogBody>
				<input
					type="search"
					value={q}
					onChange={(e) => setQ(e.target.value)}
					placeholder="Buscar por nombre de archivo"
					aria-label="Buscar en la biblioteca"
					className="mb-3 w-full rounded-lg border-zinc-300 text-sm dark:bg-zinc-800"
				/>
				{loading && <p className="text-sm text-zinc-500">Cargando…</p>}
				{error && (
					<p role="alert" className="text-sm text-red-600">
						{error}
					</p>
				)}
				{!loading && !error && items.length === 0 && <p className="text-sm text-zinc-500">No hay imágenes disponibles.</p>}
				<div className="grid max-h-[60vh] grid-cols-3 gap-3 overflow-y-auto sm:grid-cols-4">
					{items.map((item) => (
						<button
							key={item.id}
							type="button"
							onClick={() => onPick(item)}
							className="group overflow-hidden rounded-lg border border-zinc-200 text-left hover:ring-2 hover:ring-famedic-light dark:border-white/10"
							title={item.original_filename || "Imagen #" + item.id}
						>
							<img src={item.url} alt="" className="aspect-square w-full object-cover" loading="lazy" />
							<span className="block truncate px-1.5 py-1 text-[11px] text-zinc-600 dark:text-zinc-300">
								{item.original_filename || "Imagen #" + item.id}
							</span>
						</button>
					))}
				</div>
			</DialogBody>
			<DialogActions>
				<Button plain type="button" onClick={onClose}>
					Cerrar
				</Button>
			</DialogActions>
		</Dialog>
	);
}

function Preview({ media, round = false }) {
	const shape = round ? "size-16 rounded-full" : "size-16 rounded";
	if (!media?.url) {
		return <div className={shape + " bg-zinc-100"} aria-hidden="true" />;
	}
	if (media.kind === "image") {
		return <img src={media.url} alt="" className={shape + " object-cover"} />;
	}
	if (media.kind === "video") {
		return <video src={media.url} poster={media.poster_url || undefined} className="h-16 w-28 rounded bg-black" controls preload="none" />;
	}
	return <audio src={media.url} controls preload="none" className="w-48" />;
}
