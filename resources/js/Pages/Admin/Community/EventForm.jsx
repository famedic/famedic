import AdminLayout from "@/Layouts/AdminLayout";
import { Link, router, useForm } from "@inertiajs/react";
import { useState } from "react";
import axios from "axios";
import clsx from "clsx";
import { uploadCommunityImage, uploadToCloudinary } from "./cloudinaryUpload";

function Field({ label, help, error, children }) {
	return (
		<div>
			<label className="block text-sm font-semibold text-slate-800 mb-1">
				{label}
			</label>
			{children}
			{help && <p className="mt-1 text-xs text-slate-500">{help}</p>}
			{error && <p className="mt-1 text-xs font-medium text-rose-600">{error}</p>}
		</div>
	);
}

const inputCls =
	"w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm focus:border-[#2A9BD8] focus:ring-2 focus:ring-[#2A9BD8]/20";

export default function CommunityEventForm({
	event = null,
	categories = [],
	mediaConfig = {},
}) {
	const isEdit = Boolean(event?.id);
	const { data, setData, post, put, processing, errors } = useForm({
		title: event?.title || "",
		slug: event?.slug || "",
		community_category_id: event?.category?.id || "",
		summary: event?.summary || "",
		description: event?.description || "",
		event_type: event?.event_type || "presencial",
		starts_at: event?.starts_at_input || "",
		ends_at: event?.ends_at_input || "",
		timezone: event?.timezone || "America/Mexico_City",
		venue_name: event?.venue_name || "",
		address: event?.address || "",
		city: event?.city || "",
		map_url: event?.map_url || "",
		online_url: event?.online_url || "",
		registration_url: event?.registration_url || "",
		registration_label: event?.registration_label || "Registrarme",
		capacity: event?.capacity || "",
		is_free: event ? Boolean(event.is_free) : true,
		price_label: event?.price_label || "",
		cover_image_url: event?.cover_image_url || "",
		cover_cloudinary_public_id: "",
		status: event?.status || "published",
		is_featured: Boolean(event?.is_featured),
		seo_title: event?.seo_title || "",
		seo_description: event?.seo_description || "",
	});

	const [coverUploading, setCoverUploading] = useState(false);
	const [coverProgress, setCoverProgress] = useState(0);
	const [coverError, setCoverError] = useState("");
	const [showSeo, setShowSeo] = useState(false);

	// Galería (disponible una vez guardado el evento)
	const [galleryUploading, setGalleryUploading] = useState(false);
	const [galleryProgress, setGalleryProgress] = useState(0);
	const [galleryError, setGalleryError] = useState("");
	const [videoUrlInput, setVideoUrlInput] = useState("");
	const [videoCaptionInput, setVideoCaptionInput] = useState("");
	const [photoCaptionInput, setPhotoCaptionInput] = useState("");

	const handleSubmit = (e) => {
		e.preventDefault();
		if (isEdit) {
			put(route("admin.community.events.update", event.id), { preserveScroll: true });
		} else {
			post(route("admin.community.events.store"));
		}
	};

	const handleCoverUpload = async (e) => {
		const file = e.target.files?.[0];
		if (!file) return;
		setCoverError("");
		setCoverUploading(true);
		setCoverProgress(0);
		try {
			const asset = await uploadCommunityImage(file, mediaConfig, setCoverProgress);
			setData((prev) => ({
				...prev,
				cover_image_url: asset.url,
				cover_cloudinary_public_id: asset.cloudinary_public_id || "",
			}));
		} catch (err) {
			setCoverError(err?.response?.data?.message || err?.message || "No se pudo subir la imagen.");
		} finally {
			setCoverUploading(false);
			e.target.value = "";
		}
	};

	const handleGalleryPhotoUpload = async (e) => {
		const file = e.target.files?.[0];
		if (!file || !isEdit) return;
		setGalleryError("");
		setGalleryUploading(true);
		setGalleryProgress(0);
		try {
			const asset = await uploadCommunityImage(file, mediaConfig, setGalleryProgress);
			router.post(
				route("admin.community.events.media.store", event.id),
				{
					media_type: "image",
					source: asset.source,
					url: asset.url,
					thumbnail_url: asset.thumbnail_url,
					cloudinary_public_id: asset.cloudinary_public_id,
					cloudinary_resource_type: asset.cloudinary_resource_type,
					caption: photoCaptionInput || null,
				},
				{
					preserveScroll: true,
					onSuccess: () => setPhotoCaptionInput(""),
				}
			);
		} catch (err) {
			setGalleryError(err?.response?.data?.message || err?.message || "No se pudo subir la foto.");
		} finally {
			setGalleryUploading(false);
			e.target.value = "";
		}
	};

	const handleGalleryVideoUpload = async (e) => {
		const file = e.target.files?.[0];
		if (!file || !isEdit) return;
		setGalleryError("");
		setGalleryUploading(true);
		setGalleryProgress(0);
		try {
			const asset = await uploadToCloudinary(file, "video", setGalleryProgress);
			router.post(
				route("admin.community.events.media.store", event.id),
				{
					media_type: "video",
					source: "cloudinary",
					url: asset.url,
					thumbnail_url: asset.thumbnail_url,
					cloudinary_public_id: asset.cloudinary_public_id,
					cloudinary_resource_type: "video",
					duration_seconds: asset.duration_seconds,
					caption: videoCaptionInput || file.name,
				},
				{
					preserveScroll: true,
					onSuccess: () => setVideoCaptionInput(""),
				}
			);
		} catch (err) {
			setGalleryError(err?.response?.data?.message || err?.message || "No se pudo subir el video.");
		} finally {
			setGalleryUploading(false);
			e.target.value = "";
		}
	};

	const handleGalleryVideoLink = (e) => {
		e.preventDefault();
		if (!videoUrlInput.trim() || !isEdit) return;
		setGalleryError("");
		router.post(
			route("admin.community.events.media.store", event.id),
			{
				media_type: "video",
				source: "youtube",
				url: videoUrlInput.trim(),
				caption: videoCaptionInput || null,
			},
			{
				preserveScroll: true,
				onSuccess: () => {
					setVideoUrlInput("");
					setVideoCaptionInput("");
				},
				onError: (errs) => setGalleryError(errs.url || "URL de video no válida."),
			}
		);
	};

	const moveMedia = (index, delta) => {
		const items = [...(event?.media || [])];
		const target = index + delta;
		if (target < 0 || target >= items.length) return;
		const [moved] = items.splice(index, 1);
		items.splice(target, 0, moved);
		router.post(
			route("admin.community.events.media.reorder", event.id),
			{ ids: items.map((m) => m.id) },
			{ preserveScroll: true }
		);
	};

	const deleteMedia = (mediaId) => {
		if (!window.confirm("¿Eliminar este elemento de la galería?")) return;
		router.delete(route("admin.community.events.media.destroy", [event.id, mediaId]), {
			preserveScroll: true,
		});
	};

	return (
		<AdminLayout title={isEdit ? "Editar evento | Comunidad" : "Nuevo evento | Comunidad"}>

			<div className="max-w-5xl mx-auto px-4 sm:px-6 py-6 space-y-6">
				{/* Barra superior */}
				<div className="flex flex-wrap items-center justify-between gap-4 bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
					<div>
						<Link
							href={route("admin.community.index", { tab: "eventos" })}
							className="text-xs font-semibold text-[#2A9BD8] hover:underline"
						>
							← Volver a Comunidad
						</Link>
						<h1 className="text-xl font-bold text-[#1F1B4D] mt-0.5">
							{isEdit ? "Editar evento" : "Crear nuevo evento"}
						</h1>
						<p className="text-xs text-slate-500">
							Los eventos aparecen automáticamente en Próximos o Pasados según su fecha y hora (CDMX).
						</p>
					</div>
					<div className="flex items-center gap-2">
						{isEdit && event.status === "published" && (
							<a
								href={event.url}
								target="_blank"
								rel="noopener noreferrer"
								className="px-4 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50"
							>
								Ver en el sitio ↗
							</a>
						)}
						<button
							type="button"
							onClick={handleSubmit}
							disabled={processing}
							className="px-5 py-2.5 rounded-xl bg-[#1F1B4D] text-white text-sm font-semibold hover:bg-[#2A9BD8] disabled:opacity-50 transition-colors"
						>
							{processing ? "Guardando..." : isEdit ? "Guardar cambios" : "Crear evento"}
						</button>
					</div>
				</div>

				<form onSubmit={handleSubmit} className="space-y-6">
					{/* Información general */}
					<div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
						<h2 className="text-base font-bold text-[#1F1B4D]">1. Información principal</h2>

						<div className="grid grid-cols-1 md:grid-cols-2 gap-5">
							<div className="md:col-span-2">
								<Field label="Título del evento *" error={errors.title}>
									<input
										type="text"
										value={data.title}
										onChange={(e) => setData("title", e.target.value)}
										placeholder="Ej. Más años, más energía: plática de salud preventiva"
										className={inputCls}
										required
									/>
								</Field>
							</div>

							<Field
								label="Categoría"
								help="Opcional. Ayuda a filtrar eventos en la página pública."
								error={errors.community_category_id}
							>
								<select
									value={data.community_category_id}
									onChange={(e) => setData("community_category_id", e.target.value)}
									className={inputCls}
								>
									<option value="">Sin categoría</option>
									{categories.map((c) => (
										<option key={c.id} value={c.id}>
											{c.name}
										</option>
									))}
								</select>
							</Field>

							<Field label="Modalidad *" error={errors.event_type}>
								<select
									value={data.event_type}
									onChange={(e) => setData("event_type", e.target.value)}
									className={inputCls}
								>
									<option value="presencial">Presencial</option>
									<option value="en_linea">En línea</option>
									<option value="hibrido">Híbrido (presencial + en línea)</option>
								</select>
							</Field>

							<div className="md:col-span-2">
								<Field
									label="Resumen corto"
									help="Se muestra en las tarjetas del listado y al compartir el enlace."
									error={errors.summary}
								>
									<textarea
										rows={2}
										value={data.summary}
										onChange={(e) => setData("summary", e.target.value)}
										placeholder="Describe en una o dos líneas de qué trata el evento..."
										className={inputCls}
									/>
								</Field>
							</div>

							<div className="md:col-span-2">
								<Field
									label="Descripción completa"
									help="Puedes escribir párrafos normales o HTML básico (p, h3, ul, li, strong, a). Se sanitiza automáticamente."
									error={errors.description}
								>
									<textarea
										rows={6}
										value={data.description}
										onChange={(e) => setData("description", e.target.value)}
										placeholder="Agenda, ponentes, qué incluye, recomendaciones..."
										className={inputCls}
									/>
								</Field>
							</div>
						</div>
					</div>

					{/* Fecha, lugar y registro */}
					<div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
						<h2 className="text-base font-bold text-[#1F1B4D]">2. Fecha, ubicación y registro</h2>

						<div className="grid grid-cols-1 md:grid-cols-2 gap-5">
							<Field
								label="Fecha y hora de inicio (CDMX) *"
								error={errors.starts_at}
							>
								<input
									type="datetime-local"
									value={data.starts_at}
									onChange={(e) => setData("starts_at", e.target.value)}
									className={inputCls}
									required
								/>
							</Field>

							<Field
								label="Fecha y hora de término (CDMX)"
								help="Opcional. Se usa para el calendario (.ics / Google Calendar)."
								error={errors.ends_at}
							>
								<input
									type="datetime-local"
									value={data.ends_at}
									onChange={(e) => setData("ends_at", e.target.value)}
									className={inputCls}
								/>
							</Field>

							{data.event_type !== "en_linea" && (
								<>
									<Field label="Sede / Lugar" error={errors.venue_name}>
										<input
											type="text"
											value={data.venue_name}
											onChange={(e) => setData("venue_name", e.target.value)}
											placeholder="Ej. Casa Famedic Monterrey"
											className={inputCls}
										/>
									</Field>

									<Field label="Ciudad" error={errors.city}>
										<input
											type="text"
											value={data.city}
											onChange={(e) => setData("city", e.target.value)}
											placeholder="Ej. Monterrey, N.L."
											className={inputCls}
										/>
									</Field>

									<Field label="Dirección" error={errors.address}>
										<input
											type="text"
											value={data.address}
											onChange={(e) => setData("address", e.target.value)}
											placeholder="Calle, número y colonia"
											className={inputCls}
										/>
									</Field>

									<Field label="Enlace de Google Maps" error={errors.map_url}>
										<input
											type="url"
											value={data.map_url}
											onChange={(e) => setData("map_url", e.target.value)}
											placeholder="https://maps.google.com/..."
											className={inputCls}
										/>
									</Field>
								</>
							)}

							{data.event_type !== "presencial" && (
								<div className="md:col-span-2">
									<Field
										label="Enlace de transmisión / videollamada"
										help="Zoom, Google Meet, YouTube Live, etc."
										error={errors.online_url}
									>
										<input
											type="url"
											value={data.online_url}
											onChange={(e) => setData("online_url", e.target.value)}
											placeholder="https://..."
											className={inputCls}
										/>
									</Field>
								</div>
							)}

							<Field
								label="Enlace de registro"
								help="URL de formulario, Eventbrite, WhatsApp o ruta interna como /register."
								error={errors.registration_url}
							>
								<input
									type="text"
									value={data.registration_url}
									onChange={(e) => setData("registration_url", e.target.value)}
									placeholder="/register o https://..."
									className={inputCls}
								/>
							</Field>

							<Field label="Texto del botón de registro" error={errors.registration_label}>
								<input
									type="text"
									value={data.registration_label}
									onChange={(e) => setData("registration_label", e.target.value)}
									placeholder="Reservar mi lugar"
									className={inputCls}
								/>
							</Field>

							<Field label="Cupo máximo (opcional)" error={errors.capacity}>
								<input
									type="number"
									min={1}
									value={data.capacity}
									onChange={(e) => setData("capacity", e.target.value)}
									placeholder="Ej. 60"
									className={inputCls}
								/>
							</Field>

							<div className="space-y-2">
								<label className="flex items-center gap-2 text-sm font-semibold text-slate-800 pt-2">
									<input
										type="checkbox"
										checked={data.is_free}
										onChange={(e) => setData("is_free", e.target.checked)}
										className="rounded border-slate-300 text-[#1F1B4D]"
									/>
									<span>Evento gratuito</span>
								</label>
								{!data.is_free && (
									<input
										type="text"
										value={data.price_label}
										onChange={(e) => setData("price_label", e.target.value)}
										placeholder="Ej. $150 MXN"
										className={inputCls}
									/>
								)}
							</div>
						</div>
					</div>

					{/* Portada y publicación */}
					<div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
						<h2 className="text-base font-bold text-[#1F1B4D]">3. Imagen de portada y publicación</h2>

						<div className="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
							<div className="md:col-span-5">
								<div className="aspect-[16/10] rounded-2xl overflow-hidden bg-slate-100 border border-slate-200 flex items-center justify-center">
									{data.cover_image_url ? (
										<img
											src={data.cover_image_url}
											alt="Portada"
											className="w-full h-full object-cover"
										/>
									) : (
										<span className="text-xs text-slate-400">Sin imagen de portada</span>
									)}
								</div>
							</div>
							<div className="md:col-span-7 space-y-4">
								<div className="flex flex-wrap items-center gap-3">
									<label className="cursor-pointer inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#2A9BD8] text-white text-xs font-semibold hover:bg-[#2388bf]">
										<span>
											{coverUploading
												? "Subiendo (" + coverProgress + "%)..."
												: mediaConfig.cloudinary_configured
													? "Subir portada a Cloudinary"
													: "Subir imagen de portada"}
										</span>
										<input
											type="file"
											accept="image/jpeg,image/png,image/webp,image/gif"
											onChange={handleCoverUpload}
											disabled={coverUploading}
											className="hidden"
										/>
									</label>
									{data.cover_image_url && (
										<button
											type="button"
											onClick={() => setData("cover_image_url", "")}
											className="text-xs font-medium text-rose-600 hover:underline"
										>
											Quitar portada
										</button>
									)}
								</div>
								{coverError && <p className="text-xs text-rose-600">{coverError}</p>}

								<Field
									label="O pega la URL de la portada"
									help="Recomendado 1200×750 px (JPG, PNG o WEBP)."
									error={errors.cover_image_url}
								>
									<input
										type="text"
										value={data.cover_image_url}
										onChange={(e) => setData("cover_image_url", e.target.value)}
										placeholder="/images/home-redesign/stack-7.webp o https://..."
										className={inputCls}
									/>
								</Field>

								<div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
									<Field label="Estado" error={errors.status}>
										<select
											value={data.status}
											onChange={(e) => setData("status", e.target.value)}
											className={inputCls}
										>
											<option value="published">Publicado (visible)</option>
											<option value="draft">Borrador (oculto)</option>
										</select>
									</Field>

									<div className="flex items-end pb-2">
										<label className="flex items-center gap-2 text-sm font-semibold text-slate-800">
											<input
												type="checkbox"
												checked={data.is_featured}
												onChange={(e) => setData("is_featured", e.target.checked)}
												className="rounded border-slate-300 text-[#1F1B4D]"
											/>
											<span>Destacar en portada de Comunidad</span>
										</label>
									</div>
								</div>
							</div>
						</div>

						{/* SEO colapsable */}
						<div className="pt-4 border-t border-slate-100">
							<button
								type="button"
								onClick={() => setShowSeo((v) => !v)}
								className="text-xs font-semibold text-slate-600 hover:text-[#1F1B4D]"
							>
								{showSeo ? "▼ Ocultar opciones de SEO y URL" : "▶ Opciones avanzadas de SEO y URL"}
							</button>
							{showSeo && (
								<div className="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
									<Field label="Slug (URL amigable)" help="Se genera automáticamente si lo dejas vacío.">
										<input
											type="text"
											value={data.slug}
											onChange={(e) => setData("slug", e.target.value)}
											className={inputCls}
										/>
									</Field>
									<Field label="Título SEO">
										<input
											type="text"
											value={data.seo_title}
											onChange={(e) => setData("seo_title", e.target.value)}
											className={inputCls}
										/>
									</Field>
									<div className="md:col-span-2">
										<Field label="Descripción SEO">
											<textarea
												rows={2}
												value={data.seo_description}
												onChange={(e) => setData("seo_description", e.target.value)}
												className={inputCls}
											/>
										</Field>
									</div>
								</div>
							)}
						</div>
					</div>
				</form>

				{/* 4. Galería de fotos y videos (en edición) */}
				<div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
					<div>
						<h2 className="text-base font-bold text-[#1F1B4D]">4. Galería de fotos y videos</h2>
						<p className="text-xs text-slate-500 mt-0.5">
							Ideal para subir fotos y videos resumen de eventos pasados o adelantos de próximos eventos.
						</p>
					</div>

					{!isEdit ? (
						<div className="rounded-xl bg-slate-50 border border-dashed border-slate-300 p-6 text-center text-sm text-slate-600">
							Guarda el evento primero para habilitar la galería de fotos y videos.
						</div>
					) : (
						<>
							{galleryError && (
								<div className="rounded-xl bg-rose-50 border border-rose-200 px-4 py-2.5 text-xs text-rose-700 font-medium">
									{galleryError}
								</div>
							)}

							<div className="grid grid-cols-1 md:grid-cols-2 gap-4">
								{/* Agregar foto */}
								<div className="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-3">
									<p className="text-sm font-semibold text-[#1F1B4D]">Agregar foto</p>
									<input
										type="text"
										value={photoCaptionInput}
										onChange={(e) => setPhotoCaptionInput(e.target.value)}
										placeholder="Pie de foto (opcional)"
										className={inputCls}
									/>
									<label className="cursor-pointer inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1F1B4D] text-white text-xs font-semibold hover:bg-[#2A9BD8]">
										<span>
											{galleryUploading ? "Subiendo (" + galleryProgress + "%)..." : "+ Seleccionar imagen"}
										</span>
										<input
											type="file"
											accept="image/jpeg,image/png,image/webp,image/gif"
											onChange={handleGalleryPhotoUpload}
											disabled={galleryUploading}
											className="hidden"
										/>
									</label>
								</div>

								{/* Agregar video */}
								<div className="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-3">
									<p className="text-sm font-semibold text-[#1F1B4D]">Agregar video (YouTube / Vimeo / Cloudinary)</p>
									<input
										type="text"
										value={videoCaptionInput}
										onChange={(e) => setVideoCaptionInput(e.target.value)}
										placeholder="Título o descripción corta del video"
										className={inputCls}
									/>
									<form onSubmit={handleGalleryVideoLink} className="flex gap-2">
										<input
											type="url"
											value={videoUrlInput}
											onChange={(e) => setVideoUrlInput(e.target.value)}
											placeholder="https://youtube.com/watch?v=..."
											className={inputCls}
										/>
										<button
											type="submit"
											className="px-3.5 py-2 rounded-xl bg-[#2A9BD8] text-white text-xs font-semibold shrink-0 hover:bg-[#2388bf]"
										>
											Agregar
										</button>
									</form>
									{mediaConfig.cloudinary_configured && (
										<label className="cursor-pointer inline-flex items-center gap-2 px-3.5 py-1.5 rounded-xl bg-white border border-slate-300 text-slate-700 text-xs font-semibold hover:bg-slate-100">
											<span>Subir video MP4/WEBM a Cloudinary</span>
											<input
												type="file"
												accept="video/mp4,video/webm,video/quicktime"
												onChange={handleGalleryVideoUpload}
												disabled={galleryUploading}
												className="hidden"
											/>
										</label>
									)}
								</div>
							</div>

							{/* Lista de elementos de galería */}
							{event.media && event.media.length > 0 ? (
								<div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 pt-2">
									{event.media.map((m, idx) => (
										<div
											key={m.id}
											className="rounded-xl border border-slate-200 overflow-hidden bg-white flex flex-col"
										>
											<div className="relative aspect-[16/10] bg-slate-100">
												{m.thumbnail_url ? (
													<img
														src={m.thumbnail_url}
														alt={m.caption || "Galería"}
														className="w-full h-full object-cover"
													/>
												) : (
													<div className="w-full h-full flex items-center justify-center text-xs text-slate-400">
														{m.media_type === "video" ? "Video" : "Imagen"}
													</div>
												)}
												<span className="absolute top-2 left-2 px-2 py-0.5 rounded-full bg-black/70 text-white text-[10px] font-semibold uppercase">
													{m.media_type === "video" ? "Video · " + m.source : "Foto"}
												</span>
											</div>
											<div className="p-3 flex items-center justify-between gap-2">
												<p className="text-xs text-slate-700 truncate">
													{m.caption || "Sin descripción"}
												</p>
												<div className="flex items-center gap-1 shrink-0">
													<button
														type="button"
														onClick={() => moveMedia(idx, -1)}
														disabled={idx === 0}
														className="px-1.5 py-1 rounded border border-slate-200 text-xs disabled:opacity-30"
														title="Mover izquierda"
													>
														↑
													</button>
													<button
														type="button"
														onClick={() => moveMedia(idx, 1)}
														disabled={idx === event.media.length - 1}
														className="px-1.5 py-1 rounded border border-slate-200 text-xs disabled:opacity-30"
														title="Mover derecha"
													>
														↓
													</button>
													<button
														type="button"
														onClick={() => deleteMedia(m.id)}
														className="px-2 py-1 rounded bg-rose-50 text-rose-600 text-xs font-semibold hover:bg-rose-100"
													>
														Borrar
													</button>
												</div>
											</div>
										</div>
									))}
								</div>
							) : (
								<p className="text-xs text-slate-500">
									Todavía no hay fotos ni videos en la galería de este evento.
								</p>
							)}
						</>
					)}
				</div>
			</div>
		</AdminLayout>
	);
}
