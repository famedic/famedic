import axios from "axios";

/**
 * Sube una imagen o video directo a Cloudinary usando firma generada en el servidor.
 * El api_secret nunca sale del backend.
 */
export async function uploadToCloudinary(file, kind, onProgress) {
	const { data: ticket } = await axios.post(route("admin.community.media.sign"), {
		kind,
		filename: file.name,
		bytes: file.size,
		mime: file.type || null,
	});

	const formData = new FormData();
	Object.entries(ticket.fields || {}).forEach(([k, v]) => {
		formData.append(k, String(v));
	});
	formData.append("file", file);

	const cloudResult = await new Promise((resolve, reject) => {
		const xhr = new XMLHttpRequest();
		xhr.open("POST", ticket.upload_url, true);
		xhr.upload.onprogress = (ev) => {
			if (ev.lengthComputable && typeof onProgress === "function") {
				onProgress(Math.round((ev.loaded / ev.total) * 100));
			}
		};
		xhr.onload = () => {
			try {
				const parsed = JSON.parse(xhr.responseText || "{}");
				if (xhr.status >= 200 && xhr.status < 300) {
					resolve(parsed);
				} else {
					reject(new Error(parsed?.error?.message || "Cloudinary rechazó la carga."));
				}
			} catch (err) {
				reject(new Error("Respuesta inválida de Cloudinary."));
			}
		};
		xhr.onerror = () => reject(new Error("Error de red al subir a Cloudinary."));
		xhr.send(formData);
	});

	const { data: verified } = await axios.post(route("admin.community.media.verify"), {
		kind,
		public_id: cloudResult.public_id,
		version: cloudResult.version,
		signature: cloudResult.signature,
		secure_url: cloudResult.secure_url,
		duration: cloudResult.duration ?? null,
	});

	return verified.asset;
}

/**
 * Respaldo local para subir imágenes al disco público del servidor.
 */
export async function uploadLocalImage(file) {
	const formData = new FormData();
	formData.append("file", file);
	const { data } = await axios.post(route("admin.community.media.upload-image"), formData, {
		headers: { "Content-Type": "multipart/form-data" },
	});
	return data.asset;
}

/**
 * Elige automáticamente Cloudinary si está configurado, o carga local para imágenes.
 */
export async function uploadCommunityImage(file, mediaConfig, onProgress) {
	if (mediaConfig?.cloudinary_configured) {
		return uploadToCloudinary(file, "image", onProgress);
	}
	return uploadLocalImage(file);
}
