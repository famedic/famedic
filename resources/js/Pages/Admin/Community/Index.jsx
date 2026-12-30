import AdminLayout from "@/Layouts/AdminLayout";
import { Link, router, useForm, usePage } from "@inertiajs/react";
import { useState } from "react";
import axios from "axios";
import clsx from "clsx";
import { uploadCommunityImage, uploadToCloudinary } from "./cloudinaryUpload";

const inputCls =
	"w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-sm focus:border-[#2A9BD8] focus:ring-2 focus:ring-[#2A9BD8]/20";

export default function CommunityAdminIndex({
	activeTab = "eventos",
	eventFilter = "todos",
	events = [],
	videos = [],
	socialPosts = [],
	categories = [],
	eventOptions = [],
	settings = {},
	mediaConfig = {},
	counts = {},
}) {
	const { flash } = usePage().props;

	const switchTab = (tab) => {
		router.get(route("admin.community.index"), { tab }, { preserveScroll: true });
	};

	const switchEventFilter = (filtro) => {
		router.get(route("admin.community.index"), { tab: "eventos", filtro }, { preserveScroll: true });
	};

	return (
		<AdminLayout title="Comunidad">

			<div className="max-w-7xl mx-auto px-4 sm:px-6 py-6 space-y-6">
				{/* Cabecera */}
				<div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex flex-wrap items-center justify-between gap-4">
					<div>
						<h1 className="text-2xl font-bold text-[#1F1B4D]">Comunidad Famedic</h1>
						<p className="text-sm text-slate-600 mt-0.5">
							Administra eventos próximos y pasados, videos de Cloudinary o YouTube, publicaciones de redes sociales y textos de la página pública.
						</p>
					</div>
					<div className="flex flex-wrap items-center gap-2.5">
						<a
							href="/comunidad"
							target="_blank"
							rel="noopener noreferrer"
							className="px-4 py-2.5 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50"
						>
							Ver página pública ↗
						</a>
						<Link
							href={route("admin.community.events.create")}
							className="px-5 py-2.5 rounded-xl bg-[#1F1B4D] text-white text-xs font-semibold hover:bg-[#2A9BD8] transition-colors"
						>
							+ Nuevo evento
						</Link>
					</div>
				</div>

				{flash?.success && (
					<div className="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800 font-medium">
						{flash.success}
					</div>
				)}

				{/* Pestañas */}
				<div className="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3">
					{[
						{ id: "eventos", label: "Eventos", count: counts.all_events ?? events.length },
						{ id: "videos", label: "Videos", count: counts.videos ?? videos.length },
						{ id: "redes", label: "Redes sociales", count: counts.social ?? socialPosts.length },
						{ id: "ajustes", label: "Ajustes y categorías", count: null },
					].map((t) => (
						<button
							key={t.id}
							type="button"
							onClick={() => switchTab(t.id)}
							className={clsx(
								"px-4 py-2 rounded-xl text-sm font-semibold transition-colors inline-flex items-center gap-2",
								activeTab === t.id
									? "bg-[#1F1B4D] text-white shadow-sm"
									: "bg-white text-slate-600 border border-slate-200 hover:border-[#2A9BD8]"
							)}
						>
							<span>{t.label}</span>
							{t.count !== null && (
								<span
									className={clsx(
										"px-2 py-0.5 rounded-full text-xs",
										activeTab === t.id ? "bg-white/20 text-white" : "bg-slate-100 text-slate-600"
									)}
								>
									{t.count}
								</span>
							)}
						</button>
					))}
				</div>

				{activeTab === "eventos" && (
					<EventsTab
						events={events}
						eventFilter={eventFilter}
						counts={counts}
						onFilter={switchEventFilter}
					/>
				)}

				{activeTab === "videos" && (
					<VideosTab
						videos={videos}
						categories={categories}
						eventOptions={eventOptions}
						mediaConfig={mediaConfig}
					/>
				)}

				{activeTab === "redes" && (
					<SocialTab socialPosts={socialPosts} mediaConfig={mediaConfig} />
				)}

				{activeTab === "ajustes" && (
					<SettingsTab settings={settings} categories={categories} />
				)}
			</div>
		</AdminLayout>
	);
}

/* =========================== PESTAÑA EVENTOS =========================== */
function EventsTab({ events, eventFilter, counts, onFilter }) {
	const deleteEvent = (ev) => {
		if (!window.confirm("¿Eliminar el evento \"" + ev.title + "\"? Esta acción se puede revertir desde base de datos pero lo quitará del sitio.")) {
			return;
		}
		router.delete(route("admin.community.events.destroy", ev.id), { preserveScroll: true });
	};

	const toggleStatus = (ev) => {
		router.post(route("admin.community.events.toggle-status", ev.id), {}, { preserveScroll: true });
	};

	return (
		<div className="space-y-4">
			<div className="flex flex-wrap items-center gap-2">
				{[
					{ id: "todos", label: "Todos", count: counts.all_events ?? 0 },
					{ id: "proximos", label: "Próximos", count: counts.upcoming ?? 0 },
					{ id: "pasados", label: "Pasados", count: counts.past ?? 0 },
					{ id: "borradores", label: "Borradores", count: counts.drafts ?? 0 },
				].map((f) => (
					<button
						key={f.id}
						type="button"
						onClick={() => onFilter(f.id)}
						className={clsx(
							"px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors",
							eventFilter === f.id
								? "bg-[#2A9BD8] text-white border-[#2A9BD8]"
								: "bg-white text-slate-600 border-slate-200 hover:border-[#2A9BD8]"
						)}
					>
						{f.label} ({f.count})
					</button>
				))}
			</div>

			{events.length === 0 ? (
				<div className="bg-white rounded-2xl border border-slate-200 p-10 text-center">
					<p className="text-base font-semibold text-[#1F1B4D]">No hay eventos en esta vista</p>
					<p className="text-sm text-slate-500 mt-1">
						Crea tu primer evento con el botón “+ Nuevo evento”.
					</p>
				</div>
			) : (
				<div className="space-y-3">
					{events.map((ev) => (
						<div
							key={ev.id}
							className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col sm:flex-row sm:items-center gap-4"
						>
							<div className="w-full sm:w-36 aspect-[16/10] rounded-xl overflow-hidden bg-slate-100 shrink-0">
								{ev.cover_image_url ? (
									<img
										src={ev.cover_image_url}
										alt={ev.title}
										className="w-full h-full object-cover"
									/>
								) : (
									<div className="w-full h-full flex items-center justify-center text-xs text-slate-400">
										Sin portada
									</div>
								)}
							</div>

							<div className="flex-1 min-w-0">
								<div className="flex flex-wrap items-center gap-2 mb-1">
									<span
										className={clsx(
											"px-2.5 py-0.5 rounded-full text-[11px] font-semibold",
											ev.status === "published"
												? "bg-emerald-100 text-emerald-800"
												: "bg-amber-100 text-amber-800"
										)}
									>
										{ev.status === "published" ? "Publicado" : "Borrador"}
									</span>
									<span
										className={clsx(
											"px-2.5 py-0.5 rounded-full text-[11px] font-semibold",
											ev.is_upcoming
												? "bg-[#C4EC12] text-[#1F1B4D]"
												: "bg-slate-100 text-slate-600"
										)}
									>
										{ev.is_upcoming ? "Próximo" : "Pasado"}
									</span>
									<span className="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-sky-50 text-sky-700">
										{ev.event_type_label}
									</span>
									{ev.media_count > 0 && (
										<span className="text-[11px] text-slate-500">
											· {ev.media_count} en galería
										</span>
									)}
								</div>
								<h3 className="text-base font-bold text-[#1F1B4D] truncate">{ev.title}</h3>
								<p className="text-xs text-slate-500 mt-0.5">
									{ev.date_label}
									{ev.time_label ? " · " + ev.time_label : ""}
									{ev.location_label ? " · " + ev.location_label : ""}
								</p>
							</div>

							<div className="flex flex-wrap items-center gap-2 shrink-0">
								<button
									type="button"
									onClick={() => toggleStatus(ev)}
									className="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50"
								>
									{ev.status === "published" ? "Pasar a borrador" : "Publicar"}
								</button>
								<Link
									href={route("admin.community.events.edit", ev.id)}
									className="px-3.5 py-1.5 rounded-lg bg-[#1F1B4D] text-white text-xs font-semibold hover:bg-[#2A9BD8]"
								>
									Editar y galería
								</Link>
								<button
									type="button"
									onClick={() => deleteEvent(ev)}
									className="px-3 py-1.5 rounded-lg bg-rose-50 text-rose-600 text-xs font-semibold hover:bg-rose-100"
								>
									Eliminar
								</button>
							</div>
						</div>
					))}
				</div>
			)}
		</div>
	);
}

/* =========================== PESTAÑA VIDEOS =========================== */
function VideosTab({ videos, categories, eventOptions, mediaConfig }) {
	const [editingId, setEditingId] = useState(null);
	const [uploading, setUploading] = useState(false);
	const [progress, setProgress] = useState(0);
	const [uploadErr, setUploadErr] = useState("");
	const [preview, setPreview] = useState(null);

	const { data, setData, post, put, reset, processing, errors } = useForm({
		title: "",
		description: "",
		source: "youtube",
		url: "",
		thumbnail_url: "",
		cloudinary_public_id: "",
		cloudinary_resource_type: "video",
		duration_seconds: "",
		community_category_id: "",
		community_event_id: "",
		is_featured: false,
		is_published: true,
	});

	const handlePreviewUrl = async () => {
		if (!data.url.trim()) return;
		setUploadErr("");
		try {
			const { data: res } = await axios.post(route("admin.community.videos.preview"), {
				url: data.url.trim(),
			});
			setPreview(res);
			setData((prev) => ({
				...prev,
				source: res.source,
				url: res.url,
				thumbnail_url: prev.thumbnail_url || res.thumbnail_url || "",
			}));
		} catch (err) {
			setPreview(null);
			setUploadErr(err?.response?.data?.message || "No se reconoció el enlace de YouTube o Vimeo.");
		}
	};

	const handleCloudinaryVideo = async (e) => {
		const file = e.target.files?.[0];
		if (!file) return;
		setUploadErr("");
		setUploading(true);
		setProgress(0);
		try {
			const asset = await uploadToCloudinary(file, "video", setProgress);
			setData((prev) => ({
				...prev,
				source: "cloudinary",
				url: asset.url,
				thumbnail_url: asset.thumbnail_url || "",
				cloudinary_public_id: asset.cloudinary_public_id || "",
				cloudinary_resource_type: "video",
				duration_seconds: asset.duration_seconds ?? "",
				title: prev.title || file.name.replace(/\.[^.]+$/, ""),
			}));
			setPreview({ source: "cloudinary", thumbnail_url: asset.thumbnail_url });
		} catch (err) {
			setUploadErr(err?.response?.data?.message || err?.message || "Error al subir video.");
		} finally {
			setUploading(false);
			e.target.value = "";
		}
	};

	const submitVideo = (e) => {
		e.preventDefault();
		const opts = {
			preserveScroll: true,
			onSuccess: () => {
				reset();
				setEditingId(null);
				setPreview(null);
			},
		};
		if (editingId) {
			put(route("admin.community.videos.update", editingId), opts);
		} else {
			post(route("admin.community.videos.store"), opts);
		}
	};

	const startEdit = (v) => {
		setEditingId(v.id);
		setPreview({ source: v.source, thumbnail_url: v.thumbnail_url, embed_url: v.embed_url });
		setData({
			title: v.title || "",
			description: v.description || "",
			source: v.source || "youtube",
			url: v.url || "",
			thumbnail_url: v.thumbnail_url || "",
			cloudinary_public_id: v.cloudinary_public_id || "",
			cloudinary_resource_type: "video",
			duration_seconds: v.duration_seconds ?? "",
			community_category_id: v.community_category_id || "",
			community_event_id: v.community_event_id || "",
			is_featured: Boolean(v.is_featured),
			is_published: Boolean(v.is_published),
		});
	};

	const moveVideo = (idx, delta) => {
		const copy = [...videos];
		const target = idx + delta;
		if (target < 0 || target >= copy.length) return;
		const [item] = copy.splice(idx, 1);
		copy.splice(target, 0, item);
		router.post(route("admin.community.videos.reorder"), { ids: copy.map((v) => v.id) }, { preserveScroll: true });
	};

	return (
		<div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
			{/* Formulario */}
			<form onSubmit={submitVideo} className="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
				<div className="flex items-center justify-between">
					<h2 className="text-base font-bold text-[#1F1B4D]">
						{editingId ? "Editar video" : "Agregar video"}
					</h2>
					{editingId && (
						<button
							type="button"
							onClick={() => {
								setEditingId(null);
								setPreview(null);
								reset();
							}}
							className="text-xs text-slate-500 hover:underline"
						>
							Cancelar edición
						</button>
					)}
				</div>

				{/* Origen */}
				<div className="flex gap-2">
					<button
						type="button"
						onClick={() => setData("source", "youtube")}
						className={clsx(
							"flex-1 py-2 rounded-xl text-xs font-semibold border",
							data.source !== "cloudinary"
								? "bg-[#1F1B4D] text-white border-[#1F1B4D]"
								: "bg-white text-slate-600 border-slate-200"
						)}
					>
						YouTube / Vimeo
					</button>
					<button
						type="button"
						onClick={() => setData("source", "cloudinary")}
						disabled={!mediaConfig.cloudinary_configured}
						className={clsx(
							"flex-1 py-2 rounded-xl text-xs font-semibold border disabled:opacity-50",
							data.source === "cloudinary"
								? "bg-[#2A9BD8] text-white border-[#2A9BD8]"
								: "bg-white text-slate-600 border-slate-200"
						)}
					>
						Subir a Cloudinary
					</button>
				</div>

				{!mediaConfig.cloudinary_configured && (
					<p className="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2">
						Cloudinary no está configurado en este entorno. Puedes publicar videos desde YouTube o Vimeo.
					</p>
				)}

				{data.source === "cloudinary" ? (
					<div className="rounded-xl bg-slate-50 border border-dashed border-slate-300 p-4 space-y-2">
						<label className="cursor-pointer inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#2A9BD8] text-white text-xs font-semibold hover:bg-[#2388bf]">
							<span>{uploading ? "Subiendo (" + progress + "%)..." : "Seleccionar video (MP4/WEBM/MOV)"}</span>
							<input
								type="file"
								accept="video/mp4,video/webm,video/quicktime"
								onChange={handleCloudinaryVideo}
								disabled={uploading}
								className="hidden"
							/>
						</label>
						{uploading && (
							<div className="w-full bg-slate-200 rounded-full h-2 overflow-hidden">
								<div className="bg-[#2A9BD8] h-2 transition-all" style={{ width: progress + "%" }} />
							</div>
						)}
						{data.url && (
							<p className="text-xs text-emerald-700 font-medium truncate">
								Video cargado correctamente en Cloudinary.
							</p>
						)}
					</div>
				) : (
					<div>
						<label className="block text-xs font-semibold text-slate-700 mb-1">
							Enlace de YouTube o Vimeo *
						</label>
						<div className="flex gap-2">
							<input
								type="url"
								value={data.url}
								onChange={(e) => setData("url", e.target.value)}
								onBlur={handlePreviewUrl}
								placeholder="https://www.youtube.com/watch?v=..."
								className={inputCls}
								required
							/>
							<button
								type="button"
								onClick={handlePreviewUrl}
								className="px-3 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50 shrink-0"
							>
								Validar
							</button>
						</div>
						{errors.url && <p className="text-xs text-rose-600 mt-1">{errors.url}</p>}
					</div>
				)}

				{uploadErr && <p className="text-xs text-rose-600 font-medium">{uploadErr}</p>}

				{preview?.thumbnail_url && (
					<div className="aspect-video rounded-xl overflow-hidden bg-slate-900 border border-slate-200">
						<img src={preview.thumbnail_url} alt="Vista previa" className="w-full h-full object-cover" />
					</div>
				)}

				<div>
					<label className="block text-xs font-semibold text-slate-700 mb-1">Título *</label>
					<input
						type="text"
						value={data.title}
						onChange={(e) => setData("title", e.target.value)}
						placeholder="Ej. Cómo prepararte para tus estudios clínicos"
						className={inputCls}
						required
					/>
					{errors.title && <p className="text-xs text-rose-600 mt-1">{errors.title}</p>}
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-700 mb-1">Descripción</label>
					<textarea
						rows={2}
						value={data.description}
						onChange={(e) => setData("description", e.target.value)}
						className={inputCls}
					/>
				</div>

				<div className="grid grid-cols-2 gap-3">
					<div>
						<label className="block text-xs font-semibold text-slate-700 mb-1">Categoría</label>
						<select
							value={data.community_category_id}
							onChange={(e) => setData("community_category_id", e.target.value)}
							className={inputCls}
						>
							<option value="">Ninguna</option>
							{categories.map((c) => (
								<option key={c.id} value={c.id}>{c.name}</option>
							))}
						</select>
					</div>
					<div>
						<label className="block text-xs font-semibold text-slate-700 mb-1">Evento relacionado</label>
						<select
							value={data.community_event_id}
							onChange={(e) => setData("community_event_id", e.target.value)}
							className={inputCls}
						>
							<option value="">Ninguno</option>
							{eventOptions.map((ev) => (
								<option key={ev.id} value={ev.id}>{ev.title}</option>
							))}
						</select>
					</div>
				</div>

				<div className="flex items-center gap-4 pt-1">
					<label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
						<input
							type="checkbox"
							checked={data.is_published}
							onChange={(e) => setData("is_published", e.target.checked)}
							className="rounded border-slate-300"
						/>
						<span>Publicado</span>
					</label>
					<label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
						<input
							type="checkbox"
							checked={data.is_featured}
							onChange={(e) => setData("is_featured", e.target.checked)}
							className="rounded border-slate-300"
						/>
						<span>Destacado</span>
					</label>
				</div>

				<button
					type="submit"
					disabled={processing || uploading || !data.url}
					className="w-full py-2.5 rounded-xl bg-[#1F1B4D] text-white text-sm font-semibold hover:bg-[#2A9BD8] disabled:opacity-50"
				>
					{processing ? "Guardando..." : editingId ? "Actualizar video" : "Guardar video"}
				</button>
			</form>

			{/* Listado */}
			<div className="lg:col-span-7 space-y-3">
				{videos.length === 0 ? (
					<div className="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">
						Aún no hay videos agregados. Sube uno a Cloudinary o pega un enlace de YouTube/Vimeo.
					</div>
				) : (
					videos.map((v, idx) => (
						<div
							key={v.id}
							className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex items-center gap-4"
						>
							<div className="w-28 aspect-video rounded-xl overflow-hidden bg-slate-900 shrink-0">
								{v.thumbnail_url && (
									<img src={v.thumbnail_url} alt={v.title} className="w-full h-full object-cover" />
								)}
							</div>
							<div className="flex-1 min-w-0">
								<div className="flex items-center gap-2 mb-0.5">
									<span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700">
										{v.source_label}
									</span>
									<span
										className={clsx(
											"px-2 py-0.5 rounded-full text-[10px] font-semibold",
											v.is_published ? "bg-emerald-100 text-emerald-800" : "bg-amber-100 text-amber-800"
										)}
									>
										{v.is_published ? "Visible" : "Oculto"}
									</span>
								</div>
								<p className="text-sm font-bold text-[#1F1B4D] truncate">{v.title}</p>
							</div>
							<div className="flex items-center gap-1.5 shrink-0">
								<button type="button" onClick={() => moveVideo(idx, -1)} disabled={idx === 0} className="px-2 py-1 rounded border text-xs disabled:opacity-30">↑</button>
								<button type="button" onClick={() => moveVideo(idx, 1)} disabled={idx === videos.length - 1} className="px-2 py-1 rounded border text-xs disabled:opacity-30">↓</button>
								<button
									type="button"
									onClick={() => router.post(route("admin.community.videos.toggle-publish", v.id), {}, { preserveScroll: true })}
									className="px-2.5 py-1 rounded border text-xs font-medium"
								>
									{v.is_published ? "Ocultar" : "Mostrar"}
								</button>
								<button type="button" onClick={() => startEdit(v)} className="px-2.5 py-1 rounded bg-slate-100 text-xs font-semibold">
									Editar
								</button>
								<button
									type="button"
									onClick={() => {
										if (window.confirm("¿Eliminar este video?")) {
											router.delete(route("admin.community.videos.destroy", v.id), { preserveScroll: true });
										}
									}}
									className="px-2.5 py-1 rounded bg-rose-50 text-rose-600 text-xs font-semibold"
								>
									Borrar
								</button>
							</div>
						</div>
					))
				)}
			</div>
		</div>
	);
}

/* =========================== PESTAÑA REDES =========================== */
function SocialTab({ socialPosts, mediaConfig }) {
	const [editingId, setEditingId] = useState(null);
	const [detectNote, setDetectNote] = useState("");
	const [thumbUploading, setThumbUploading] = useState(false);

	const { data, setData, post, put, reset, processing, errors } = useForm({
		platform: "instagram",
		title: "",
		url: "",
		caption: "",
		thumbnail_url: "",
		is_published: true,
	});

	const detectPlatform = async () => {
		if (!data.url.trim()) return;
		try {
			const { data: res } = await axios.post(route("admin.community.social.preview"), {
				url: data.url.trim(),
			});
			setData((prev) => ({ ...prev, platform: res.platform, url: res.url }));
			setDetectNote(
				"Detectado: " +
					res.platform_label +
					(res.embed_url ? " (admite vista embebida)" : " (se mostrará como tarjeta con enlace)")
			);
		} catch (err) {
			setDetectNote(err?.response?.data?.message || "URL inválida.");
		}
	};

	const uploadThumb = async (e) => {
		const file = e.target.files?.[0];
		if (!file) return;
		setThumbUploading(true);
		try {
			const asset = await uploadCommunityImage(file, mediaConfig);
			setData("thumbnail_url", asset.url);
		} finally {
			setThumbUploading(false);
			e.target.value = "";
		}
	};

	const submitPost = (e) => {
		e.preventDefault();
		const opts = {
			preserveScroll: true,
			onSuccess: () => {
				reset();
				setEditingId(null);
				setDetectNote("");
			},
		};
		if (editingId) {
			put(route("admin.community.social.update", editingId), opts);
		} else {
			post(route("admin.community.social.store"), opts);
		}
	};

	const movePost = (idx, delta) => {
		const copy = [...socialPosts];
		const target = idx + delta;
		if (target < 0 || target >= copy.length) return;
		const [item] = copy.splice(idx, 1);
		copy.splice(target, 0, item);
		router.post(route("admin.community.social.reorder"), { ids: copy.map((p) => p.id) }, { preserveScroll: true });
	};

	return (
		<div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
			<form onSubmit={submitPost} className="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
				<div className="flex items-center justify-between">
					<h2 className="text-base font-bold text-[#1F1B4D]">
						{editingId ? "Editar publicación" : "Agregar enlace o publicación"}
					</h2>
					{editingId && (
						<button type="button" onClick={() => { setEditingId(null); reset(); }} className="text-xs text-slate-500 hover:underline">
							Cancelar
						</button>
					)}
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-700 mb-1">
						Enlace de red social *
					</label>
					<input
						type="url"
						value={data.url}
						onChange={(e) => setData("url", e.target.value)}
						onBlur={detectPlatform}
						placeholder="https://www.instagram.com/p/..."
						className={inputCls}
						required
					/>
					{detectNote && <p className="text-xs text-[#2A9BD8] mt-1">{detectNote}</p>}
					{errors.url && <p className="text-xs text-rose-600 mt-1">{errors.url}</p>}
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-700 mb-1">Plataforma</label>
					<select value={data.platform} onChange={(e) => setData("platform", e.target.value)} className={inputCls}>
						<option value="instagram">Instagram</option>
						<option value="facebook">Facebook</option>
						<option value="tiktok">TikTok</option>
						<option value="linkedin">LinkedIn</option>
						<option value="x">X (Twitter)</option>
						<option value="youtube">YouTube</option>
						<option value="other">Otra</option>
					</select>
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-700 mb-1">Título corto</label>
					<input
						type="text"
						value={data.title}
						onChange={(e) => setData("title", e.target.value)}
						placeholder="Ej. 5 señales para hacerte un check-up anual"
						className={inputCls}
					/>
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-700 mb-1">Texto / resumen</label>
					<textarea rows={2} value={data.caption} onChange={(e) => setData("caption", e.target.value)} className={inputCls} />
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-700 mb-1">Imagen de vista previa (opcional)</label>
					<div className="flex gap-2">
						<input
							type="text"
							value={data.thumbnail_url}
							onChange={(e) => setData("thumbnail_url", e.target.value)}
							placeholder="/images/... o https://..."
							className={inputCls}
						/>
						<label className="cursor-pointer px-3 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50 shrink-0">
							<span>{thumbUploading ? "..." : "Subir"}</span>
							<input type="file" accept="image/*" onChange={uploadThumb} className="hidden" />
						</label>
					</div>
				</div>

				<label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
					<input
						type="checkbox"
						checked={data.is_published}
						onChange={(e) => setData("is_published", e.target.checked)}
						className="rounded border-slate-300"
					/>
					<span>Visible en la página pública</span>
				</label>

				<button
					type="submit"
					disabled={processing}
					className="w-full py-2.5 rounded-xl bg-[#1F1B4D] text-white text-sm font-semibold hover:bg-[#2A9BD8] disabled:opacity-50"
				>
					{processing ? "Guardando..." : editingId ? "Actualizar" : "Agregar publicación"}
				</button>
			</form>

			<div className="lg:col-span-7 space-y-3">
				{socialPosts.length === 0 ? (
					<div className="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">
						Aún no hay enlaces de redes sociales agregados.
					</div>
				) : (
					socialPosts.map((p, idx) => (
						<div key={p.id} className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex items-center gap-4">
							{p.thumbnail_url && (
								<img src={p.thumbnail_url} alt={p.title || p.platform_label} className="w-20 h-14 rounded-xl object-cover shrink-0" />
							)}
							<div className="flex-1 min-w-0">
								<div className="flex items-center gap-2 mb-0.5">
									<span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#1F1B4D] text-white">
										{p.platform_label}
									</span>
									<span className={clsx("px-2 py-0.5 rounded-full text-[10px] font-semibold", p.is_published ? "bg-emerald-100 text-emerald-800" : "bg-amber-100 text-amber-800")}>
										{p.is_published ? "Visible" : "Oculta"}
									</span>
								</div>
								<p className="text-sm font-bold text-[#1F1B4D] truncate">{p.title || p.url}</p>
								<p className="text-xs text-slate-500 truncate">{p.url}</p>
							</div>
							<div className="flex items-center gap-1.5 shrink-0">
								<button type="button" onClick={() => movePost(idx, -1)} disabled={idx === 0} className="px-2 py-1 rounded border text-xs disabled:opacity-30">↑</button>
								<button type="button" onClick={() => movePost(idx, 1)} disabled={idx === socialPosts.length - 1} className="px-2 py-1 rounded border text-xs disabled:opacity-30">↓</button>
								<button
									type="button"
									onClick={() => {
										setEditingId(p.id);
										setData({
											platform: p.platform,
											title: p.title || "",
											url: p.url || "",
											caption: p.caption || "",
											thumbnail_url: p.thumbnail_url || "",
											is_published: Boolean(p.is_published),
										});
									}}
									className="px-2.5 py-1 rounded bg-slate-100 text-xs font-semibold"
								>
									Editar
								</button>
								<button
									type="button"
									onClick={() => {
										if (window.confirm("¿Eliminar esta publicación?")) {
											router.delete(route("admin.community.social.destroy", p.id), { preserveScroll: true });
										}
									}}
									className="px-2.5 py-1 rounded bg-rose-50 text-rose-600 text-xs font-semibold"
								>
									Borrar
								</button>
							</div>
						</div>
					))
				)}
			</div>
		</div>
	);
}

/* =========================== PESTAÑA AJUSTES =========================== */
function SettingsTab({ settings, categories }) {
	const { data, setData, post, processing, errors } = useForm({
		hero_badge: settings.hero_badge || "Comunidad Famedic",
		hero_title: settings.hero_title || "",
		hero_subtitle: settings.hero_subtitle || "",
		join_cta_label: settings.join_cta_label || "Unirme gratis",
		join_cta_url: settings.join_cta_url || "/register",
		upcoming_heading: settings.upcoming_heading || "Próximos eventos",
		upcoming_subtitle: settings.upcoming_subtitle || "",
		past_heading: settings.past_heading || "Eventos pasados",
		past_subtitle: settings.past_subtitle || "",
		videos_heading: settings.videos_heading || "Videos y pláticas",
		videos_subtitle: settings.videos_subtitle || "",
		social_heading: settings.social_heading || "Síguenos en redes",
		social_subtitle: settings.social_subtitle || "",
		social_profiles: settings.social_profiles || [],
	});

	const [newCat, setNewCat] = useState("");

	const addProfile = () => {
		setData("social_profiles", [
			...data.social_profiles,
			{ platform: "instagram", label: "Instagram", handle: "", url: "https://" },
		]);
	};

	const updateProfile = (idx, field, val) => {
		const copy = [...data.social_profiles];
		copy[idx] = { ...copy[idx], [field]: val };
		setData("social_profiles", copy);
	};

	const removeProfile = (idx) => {
		setData("social_profiles", data.social_profiles.filter((_, i) => i !== idx));
	};

	const submitSettings = (e) => {
		e.preventDefault();
		post(route("admin.community.settings.update"), { preserveScroll: true });
	};

	const addCategory = (e) => {
		e.preventDefault();
		if (!newCat.trim()) return;
		router.post(
			route("admin.community.categories.store"),
			{ name: newCat.trim() },
			{ preserveScroll: true, onSuccess: () => setNewCat("") }
		);
	};

	return (
		<div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
			<form onSubmit={submitSettings} className="lg:col-span-8 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
				<h2 className="text-base font-bold text-[#1F1B4D]">Textos y perfiles oficiales de /comunidad</h2>

				<div className="grid grid-cols-1 md:grid-cols-2 gap-4">
					<div>
						<label className="block text-xs font-semibold text-slate-700 mb-1">Etiqueta superior</label>
						<input type="text" value={data.hero_badge} onChange={(e) => setData("hero_badge", e.target.value)} className={inputCls} />
					</div>
					<div>
						<label className="block text-xs font-semibold text-slate-700 mb-1">Texto del botón principal</label>
						<input type="text" value={data.join_cta_label} onChange={(e) => setData("join_cta_label", e.target.value)} className={inputCls} />
					</div>
					<div className="md:col-span-2">
						<label className="block text-xs font-semibold text-slate-700 mb-1">Título del Hero</label>
						<input type="text" value={data.hero_title} onChange={(e) => setData("hero_title", e.target.value)} className={inputCls} />
					</div>
					<div className="md:col-span-2">
						<label className="block text-xs font-semibold text-slate-700 mb-1">Subtítulo del Hero</label>
						<textarea rows={2} value={data.hero_subtitle} onChange={(e) => setData("hero_subtitle", e.target.value)} className={inputCls} />
					</div>
					<div className="md:col-span-2">
						<label className="block text-xs font-semibold text-slate-700 mb-1">Enlace del botón principal</label>
						<input type="text" value={data.join_cta_url} onChange={(e) => setData("join_cta_url", e.target.value)} className={inputCls} />
						{errors.join_cta_url && <p className="text-xs text-rose-600 mt-1">{errors.join_cta_url}</p>}
					</div>
				</div>

				<div className="pt-4 border-t border-slate-100 space-y-3">
					<div className="flex items-center justify-between">
						<h3 className="text-sm font-bold text-[#1F1B4D]">Perfiles principales de redes sociales</h3>
						<button type="button" onClick={addProfile} className="text-xs font-semibold text-[#2A9BD8] hover:underline">
							+ Agregar perfil
						</button>
					</div>
					{data.social_profiles.map((p, idx) => (
						<div key={idx} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center bg-slate-50 p-3 rounded-xl">
							<select
								value={p.platform}
								onChange={(e) => updateProfile(idx, "platform", e.target.value)}
								className="sm:col-span-3 rounded-lg border-slate-300 text-xs py-1.5"
							>
								<option value="instagram">Instagram</option>
								<option value="facebook">Facebook</option>
								<option value="tiktok">TikTok</option>
								<option value="linkedin">LinkedIn</option>
								<option value="x">X</option>
								<option value="youtube">YouTube</option>
								<option value="other">Otra</option>
							</select>
							<input
								type="text"
								value={p.label}
								onChange={(e) => updateProfile(idx, "label", e.target.value)}
								placeholder="Nombre"
								className="sm:col-span-3 rounded-lg border-slate-300 text-xs py-1.5"
							/>
							<input
								type="url"
								value={p.url}
								onChange={(e) => updateProfile(idx, "url", e.target.value)}
								placeholder="https://..."
								className="sm:col-span-5 rounded-lg border-slate-300 text-xs py-1.5"
							/>
							<button type="button" onClick={() => removeProfile(idx)} className="sm:col-span-1 text-rose-600 text-xs font-bold">
								✕
							</button>
						</div>
					))}
				</div>

				<button
					type="submit"
					disabled={processing}
					className="px-6 py-2.5 rounded-xl bg-[#1F1B4D] text-white text-sm font-semibold hover:bg-[#2A9BD8] disabled:opacity-50"
				>
					{processing ? "Guardando..." : "Guardar ajustes"}
				</button>
			</form>

			{/* Categorías */}
			<div className="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
				<h2 className="text-base font-bold text-[#1F1B4D]">Categorías compartidas</h2>
				<p className="text-xs text-slate-500">Se usan para clasificar eventos y videos.</p>

				<form onSubmit={addCategory} className="flex gap-2">
					<input
						type="text"
						value={newCat}
						onChange={(e) => setNewCat(e.target.value)}
						placeholder="Ej. Nutrición"
						className={inputCls}
					/>
					<button type="submit" className="px-4 py-2 rounded-xl bg-[#2A9BD8] text-white text-xs font-semibold shrink-0">
						Crear
					</button>
				</form>

				<ul className="divide-y divide-slate-100">
					{categories.map((c) => (
						<li key={c.id} className="py-2.5 flex items-center justify-between text-sm">
							<span className="font-medium text-slate-800">{c.name}</span>
							<button
								type="button"
								onClick={() => {
									if (window.confirm("¿Eliminar categoría \"" + c.name + "\"?")) {
										router.delete(route("admin.community.categories.destroy", c.id), { preserveScroll: true });
									}
								}}
								className="text-xs text-rose-600 hover:underline"
							>
								Eliminar
							</button>
						</li>
					))}
				</ul>
			</div>
		</div>
	);
}
