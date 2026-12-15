import { useId, useRef, useState } from "react";
import axios from "axios";
import { ArrowUpTrayIcon, XMarkIcon } from "@heroicons/react/16/solid";
import { Button } from "@/Components/Catalyst/button";
import { humanBytes } from "./utils";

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
				reject(new Error(payload?.error?.message ? `Cloudinary: ${payload.error.message}` : "La carga falló. Intenta de nuevo."));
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

/**
 * Campo de medio: valida tipo/tamaño antes de subir, muestra progreso y
 * errores, y sólo cambia su propio valor (el resto del formulario se conserva).
 */
export default function MediaField({ kind, media, onChange, config, label, error }) {
	const inputId = useId();
	const inputRef = useRef(null);
	const [progress, setProgress] = useState(null);
	const [uploadError, setUploadError] = useState(null);
	const kindConfig = config?.kinds?.[kind];
	const localMode = config?.mode === "local";
	const kindAllowed = !localMode || (config?.local_kinds || ["image"]).includes(kind);
	const enabled = Boolean(config?.enabled && kindConfig && kindAllowed);

	const choose = async (event) => {
		const file = event.target.files?.[0];
		event.target.value = "";
		if (!file || !kindConfig) return;

		setUploadError(null);
		const extension = file.name.split(".").pop()?.toLowerCase();
		if (!extension || !kindConfig.formats.includes(extension)) {
			setUploadError(`Formato no admitido. Usa: ${kindConfig.formats.join(", ")}.`);
			return;
		}
		if (file.size > kindConfig.max_bytes) {
			setUploadError(`El archivo pesa ${humanBytes(file.size)}; el máximo es ${humanBytes(kindConfig.max_bytes)}.`);
			return;
		}

		setProgress(0);
		try {
			const uploaded = await uploadBlogMedia(file, kind, setProgress, config);
			onChange(uploaded);
		} catch (exception) {
			setUploadError(serverMessage(exception, "No se pudo subir el archivo."));
		} finally {
			setProgress(null);
		}
	};

	const uploading = progress !== null;

	return (
		<div className="space-y-2">
			<label htmlFor={inputId} className="block text-sm font-medium text-zinc-950 dark:text-white">
				{label}
			</label>

			{media && (
				<div className="flex items-start gap-3 rounded-lg border border-zinc-200 p-2 dark:border-white/10">
					<Preview media={media} />
					<div className="min-w-0 flex-1 text-xs text-zinc-600 dark:text-zinc-300">
						<p className="truncate font-medium">{media.original_filename || `Archivo #${media.id}`}</p>
						<p>
							{media.format?.toUpperCase()} {media.bytes ? `· ${humanBytes(media.bytes)}` : ""}
						</p>
					</div>
					<Button plain type="button" onClick={() => onChange(null)} aria-label={`Quitar ${label.toLowerCase()}`}>
						<XMarkIcon />
					</Button>
				</div>
			)}

			<div className="flex flex-wrap items-center gap-2">
				<input
					ref={inputRef}
					id={inputId}
					type="file"
					className="sr-only"
					accept={kindConfig ? [...kindConfig.mimes, ...kindConfig.formats.map((f) => `.${f}`)].join(",") : undefined}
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

			{uploading && (
				<div className="space-y-1" role="status" aria-live="polite">
					<div className="h-2 w-full overflow-hidden rounded-full bg-zinc-200">
						<div className="h-full bg-famedic-light transition-all" style={{ width: `${progress}%` }} />
					</div>
					<p className="text-xs text-zinc-600">Subiendo… {progress}%</p>
				</div>
			)}

			{(uploadError || error) && (
				<p className="text-sm text-red-600" role="alert">
					{uploadError || error}
				</p>
			)}
		</div>
	);
}

function Preview({ media }) {
	if (!media?.url) {
		return <div className="size-16 rounded bg-zinc-100" aria-hidden="true" />;
	}
	if (media.kind === "image") {
		return <img src={media.url} alt="" className="size-16 rounded object-cover" />;
	}
	if (media.kind === "video") {
		return <video src={media.url} poster={media.poster_url || undefined} className="h-16 w-28 rounded bg-black" controls preload="none" />;
	}
	return <audio src={media.url} controls preload="none" className="w-48" />;
}
