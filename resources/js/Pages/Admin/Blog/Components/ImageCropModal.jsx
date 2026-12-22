import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
	ArrowPathIcon,
	ArrowUturnLeftIcon,
	ArrowUturnRightIcon,
	MagnifyingGlassMinusIcon,
	MagnifyingGlassPlusIcon,
} from "@heroicons/react/16/solid";
import { Dialog, DialogTitle, DialogBody, DialogActions } from "@/Components/Catalyst/dialog";
import { Button } from "@/Components/Catalyst/button";
import { humanBytes } from "./utils";

const ASPECTS = [
	{ key: "1:1", label: "Cuadrada 1:1", ratio: 1 },
	{ key: "4:5", label: "Retrato 4:5", ratio: 4 / 5 },
	{ key: "16:9", label: "Horizontal 16:9", ratio: 16 / 9 },
	{ key: "free", label: "Libre", ratio: null },
];

const MAX_ZOOM = 4;
const STAGE_MAX_W = 460;
const STAGE_MAX_H = 360;

function canvasToBlob(canvas, type, quality) {
	return new Promise((resolve) => canvas.toBlob((blob) => resolve(blob), type, quality));
}

function loadImage(src) {
	return new Promise((resolve, reject) => {
		const img = new Image();
		// Necesario para poder exportar el canvas cuando la imagen viene de Cloudinary.
		if (!src.startsWith("blob:") && !src.startsWith("data:")) img.crossOrigin = "anonymous";
		img.onload = () => resolve(img);
		img.onerror = () => reject(new Error("No se pudo cargar la imagen."));
		img.src = src;
	});
}

/**
 * Recorta y optimiza una imagen en el navegador (Canvas) antes de subirla.
 *
 * - Proporciones 1:1, 4:5, 16:9 o libre; arrastrar para encuadrar, zoom, girar 90°.
 * - Salida WebP (o JPEG), tamaño máximo y calidad configurables.
 * - Muestra peso original vs optimizado y, en modo avatar, vista previa circular y de tarjeta.
 */
export default function ImageCropModal({
	open,
	source,
	onClose,
	onApply,
	defaultAspect = "1:1",
	defaultMaxSize = 1600,
	avatarPreview = false,
	title = "Recortar y optimizar imagen",
}) {
	const [image, setImage] = useState(null);
	const [loadError, setLoadError] = useState(null);
	const [aspectKey, setAspectKey] = useState(defaultAspect);
	const [rotation, setRotation] = useState(0);
	const [zoom, setZoom] = useState(1);
	const [offset, setOffset] = useState({ x: 0, y: 0 });
	const [freeRatio, setFreeRatio] = useState(1);
	const [maxSize, setMaxSize] = useState(defaultMaxSize);
	const [format, setFormat] = useState("image/webp");
	const [quality, setQuality] = useState(0.85);
	const [optimized, setOptimized] = useState(null); // { blob, url, width, height }
	const [applying, setApplying] = useState(false);
	const dragRef = useRef(null);

	const originalBytes = source?.size ?? null;
	const originalName = source?.name || "imagen";

	useEffect(() => {
		if (!open || !source?.url) return undefined;
		let cancelled = false;
		setImage(null);
		setLoadError(null);
		setOptimized(null);
		setAspectKey(defaultAspect);
		setRotation(0);
		setZoom(1);
		setOffset({ x: 0, y: 0 });
		setMaxSize(defaultMaxSize);
		setFormat("image/webp");
		setQuality(0.85);
		loadImage(source.url)
			.then((img) => {
				if (cancelled) return;
				setImage(img);
				setFreeRatio(img.naturalWidth / img.naturalHeight || 1);
			})
			.catch((e) => !cancelled && setLoadError(e.message));
		return () => {
			cancelled = true;
		};
	}, [open, source?.url, defaultAspect, defaultMaxSize]);

	const rotated = rotation % 180 !== 0;
	const rotW = image ? (rotated ? image.naturalHeight : image.naturalWidth) : 1;
	const rotH = image ? (rotated ? image.naturalWidth : image.naturalHeight) : 1;

	const aspect = useMemo(() => {
		const preset = ASPECTS.find((a) => a.key === aspectKey);
		return preset?.ratio ?? freeRatio;
	}, [aspectKey, freeRatio]);

	const frame = useMemo(() => {
		let w = STAGE_MAX_W;
		let h = w / aspect;
		if (h > STAGE_MAX_H) {
			h = STAGE_MAX_H;
			w = h * aspect;
		}
		return { w: Math.round(w), h: Math.round(h) };
	}, [aspect]);

	const baseScale = Math.max(frame.w / rotW, frame.h / rotH);
	const scale = baseScale * zoom;

	const clampOffset = useCallback(
		(next, z = zoom) => {
			const s = baseScale * z;
			const maxX = Math.max(0, (rotW * s - frame.w) / 2);
			const maxY = Math.max(0, (rotH * s - frame.h) / 2);
			return {
				x: Math.min(maxX, Math.max(-maxX, next.x)),
				y: Math.min(maxY, Math.max(-maxY, next.y)),
			};
		},
		[baseScale, zoom, rotW, rotH, frame],
	);

	useEffect(() => {
		setOffset((current) => clampOffset(current));
	}, [clampOffset]);

	const changeZoom = (value) => {
		const z = Math.min(MAX_ZOOM, Math.max(1, value));
		setZoom(z);
		setOffset((current) => clampOffset(current, z));
	};

	const onPointerDown = (event) => {
		if (!image) return;
		event.currentTarget.setPointerCapture?.(event.pointerId);
		dragRef.current = { x: event.clientX, y: event.clientY, ox: offset.x, oy: offset.y };
	};
	const onPointerMove = (event) => {
		if (!dragRef.current) return;
		const dx = event.clientX - dragRef.current.x;
		const dy = event.clientY - dragRef.current.y;
		setOffset(clampOffset({ x: dragRef.current.ox + dx, y: dragRef.current.oy + dy }));
	};
	const onPointerUp = () => {
		dragRef.current = null;
	};
	const onWheel = (event) => {
		if (!image) return;
		changeZoom(zoom + (event.deltaY < 0 ? 0.1 : -0.1));
	};

	const rotate = (dir) => {
		setRotation((r) => (r + dir * 90 + 360) % 360);
		setOffset({ x: 0, y: 0 });
	};
	const reset = () => {
		setRotation(0);
		setZoom(1);
		setOffset({ x: 0, y: 0 });
		setAspectKey(defaultAspect);
	};

	const output = useMemo(() => {
		const visibleW = frame.w / scale;
		const visibleH = frame.h / scale;
		const factor = Math.min(1, maxSize / Math.max(visibleW, visibleH));
		return {
			w: Math.max(1, Math.round(visibleW * factor)),
			h: Math.max(1, Math.round(visibleH * factor)),
		};
	}, [frame, scale, maxSize]);

	const draw = useCallback(
		(canvas, outW, outH) => {
			if (!image) return;
			canvas.width = outW;
			canvas.height = outH;
			const ctx = canvas.getContext("2d");
			const k = outW / frame.w;
			if (format === "image/jpeg") {
				ctx.fillStyle = "#ffffff";
				ctx.fillRect(0, 0, outW, outH);
			} else {
				ctx.clearRect(0, 0, outW, outH);
			}
			ctx.imageSmoothingEnabled = true;
			ctx.imageSmoothingQuality = "high";
			ctx.save();
			ctx.translate(outW / 2 + offset.x * k, outH / 2 + offset.y * k);
			ctx.rotate((rotation * Math.PI) / 180);
			ctx.scale(scale * k, scale * k);
			ctx.drawImage(image, -image.naturalWidth / 2, -image.naturalHeight / 2);
			ctx.restore();
		},
		[image, frame, format, offset, rotation, scale],
	);

	useEffect(() => {
		if (!open || !image) return undefined;
		const timer = setTimeout(async () => {
			const canvas = document.createElement("canvas");
			try {
				draw(canvas, output.w, output.h);
				let blob = await canvasToBlob(canvas, format, quality);
				if (blob && blob.type !== format) blob = await canvasToBlob(canvas, "image/jpeg", quality);
				if (!blob) return;
				const url = URL.createObjectURL(blob);
				setOptimized((prev) => {
					if (prev?.url) URL.revokeObjectURL(prev.url);
					return { blob, url, width: output.w, height: output.h };
				});
			} catch {
				setLoadError("No se pudo procesar la imagen (puede venir de un origen sin permiso de lectura). Sube el archivo de nuevo.");
			}
		}, 150);
		return () => clearTimeout(timer);
	}, [open, image, draw, output, format, quality]);

	const apply = async () => {
		if (!optimized) return;
		setApplying(true);
		try {
			const ext = optimized.blob.type === "image/webp" ? "webp" : "jpg";
			const base = originalName.replace(/\.[^.]+$/, "").replace(/[^\w-]+/g, "-").slice(0, 60) || "imagen";
			const file = new File([optimized.blob], base + "-optimizada." + ext, { type: optimized.blob.type });
			await onApply(file);
		} finally {
			setApplying(false);
		}
	};

	const saved = originalBytes && optimized ? Math.round((1 - optimized.blob.size / originalBytes) * 100) : null;
	const previewUrl = optimized?.url;

	const imgStyle = image
		? {
				position: "absolute",
				left: "50%",
				top: "50%",
				width: image.naturalWidth * scale,
				height: image.naturalHeight * scale,
				maxWidth: "none",
				transform:
					"translate(calc(-50% + " + offset.x + "px), calc(-50% + " + offset.y + "px)) rotate(" + rotation + "deg)",
				transformOrigin: "center",
				pointerEvents: "none",
				userSelect: "none",
			}
		: {};

	return (
		<Dialog open={open} onClose={onClose} size="4xl">
			<DialogTitle>{title}</DialogTitle>
			<DialogBody>
				{loadError && (
					<p role="alert" className="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">
						{loadError}
					</p>
				)}
				<div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_16rem]">
					<div className="space-y-3">
						<div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Proporción">
							{ASPECTS.map((a) => (
								<button
									key={a.key}
									type="button"
									role="radio"
									aria-checked={aspectKey === a.key}
									onClick={() => {
										setAspectKey(a.key);
										setOffset({ x: 0, y: 0 });
									}}
									className={
										"rounded-full border px-3 py-1 text-xs font-medium " +
										(aspectKey === a.key
											? "border-famedic-dark bg-famedic-dark text-white"
											: "border-zinc-300 text-zinc-700 hover:bg-zinc-50 dark:border-white/15 dark:text-zinc-200")
									}
								>
									{a.label}
								</button>
							))}
						</div>

						<div className="flex justify-center rounded-xl bg-zinc-900/90 p-3">
							<div
								className="relative touch-none overflow-hidden rounded-md ring-2 ring-white/70"
								style={{ width: frame.w, height: frame.h, cursor: image ? "grab" : "default", maxWidth: "100%" }}
								onPointerDown={onPointerDown}
								onPointerMove={onPointerMove}
								onPointerUp={onPointerUp}
								onPointerCancel={onPointerUp}
								onWheel={onWheel}
								aria-label="Área de recorte: arrastra para encuadrar"
							>
								{image && <img src={source.url} alt="" draggable={false} style={imgStyle} />}
								{!image && !loadError && <p className="p-6 text-center text-sm text-white">Cargando imagen…</p>}
								<div className="pointer-events-none absolute inset-0 grid grid-cols-3 grid-rows-3 opacity-40">
									{Array.from({ length: 9 }).map((_, i) => (
										<div key={i} className="border border-white/30" />
									))}
								</div>
							</div>
						</div>

						<div className="flex flex-wrap items-center gap-3">
							<MagnifyingGlassMinusIcon className="size-4 text-zinc-500" />
							<input
								type="range"
								min="1"
								max={MAX_ZOOM}
								step="0.01"
								value={zoom}
								onChange={(e) => changeZoom(Number(e.target.value))}
								aria-label="Zoom"
								className="w-40 accent-famedic-dark"
							/>
							<MagnifyingGlassPlusIcon className="size-4 text-zinc-500" />
							<span className="text-xs text-zinc-500">{Math.round(zoom * 100)}%</span>
							<div className="ml-auto flex gap-1">
								<Button outline type="button" onClick={() => rotate(-1)} aria-label="Girar a la izquierda">
									<ArrowUturnLeftIcon />
								</Button>
								<Button outline type="button" onClick={() => rotate(1)} aria-label="Girar a la derecha">
									<ArrowUturnRightIcon />
								</Button>
								<Button plain type="button" onClick={reset}>
									<ArrowPathIcon />
									Restablecer
								</Button>
							</div>
						</div>
						<p className="text-xs text-zinc-500">Arrastra la imagen para encuadrarla y usa el zoom o la rueda del ratón.</p>

						{aspectKey === "free" && image && (
							<label className="block text-xs text-zinc-600 dark:text-zinc-300">
								Proporción libre: {(freeRatio).toFixed(2)} : 1
								<input
									type="range"
									min="0.4"
									max="2.5"
									step="0.01"
									value={freeRatio}
									onChange={(e) => setFreeRatio(Number(e.target.value))}
									className="mt-1 w-full accent-famedic-dark"
								/>
							</label>
						)}
					</div>

					<div className="space-y-4">
						{avatarPreview && (
							<div className="space-y-2">
								<p className="text-sm font-medium">Vista previa</p>
								<div className="flex items-center gap-3">
									<div className="size-20 shrink-0 overflow-hidden rounded-full bg-zinc-100 shadow ring-2 ring-white">
										{previewUrl && <img src={previewUrl} alt="" className="size-full object-cover" />}
									</div>
									<div className="flex flex-1 flex-col items-center gap-1 rounded-lg border border-zinc-200 p-2 text-center dark:border-white/10">
										<div className="size-14 overflow-hidden rounded-full bg-zinc-100">
											{previewUrl && <img src={previewUrl} alt="" className="size-full object-cover" />}
										</div>
										<span className="text-[11px] text-zinc-500">Tarjeta de autor</span>
									</div>
								</div>
							</div>
						)}
						{!avatarPreview && previewUrl && (
							<div className="space-y-2">
								<p className="text-sm font-medium">Vista previa</p>
								<img src={previewUrl} alt="" className="max-h-40 w-full rounded-lg object-contain" />
							</div>
						)}

						<div className="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
							<p className="text-sm font-medium">Optimización</p>
							<label className="block text-xs text-zinc-600 dark:text-zinc-300">
								Tamaño máximo (lado mayor)
								<select
									value={maxSize}
									onChange={(e) => setMaxSize(Number(e.target.value))}
									className="mt-1 w-full rounded-md border-zinc-300 text-sm dark:bg-zinc-800"
								>
									{[400, 600, 800, 1200, 1600, 2000].map((s) => (
										<option key={s} value={s}>
											{s} px
										</option>
									))}
								</select>
							</label>
							<label className="block text-xs text-zinc-600 dark:text-zinc-300">
								Formato
								<select
									value={format}
									onChange={(e) => setFormat(e.target.value)}
									className="mt-1 w-full rounded-md border-zinc-300 text-sm dark:bg-zinc-800"
								>
									<option value="image/webp">WebP (recomendado)</option>
									<option value="image/jpeg">JPEG</option>
								</select>
							</label>
							<label className="block text-xs text-zinc-600 dark:text-zinc-300">
								Calidad: {Math.round(quality * 100)}%
								<input
									type="range"
									min="0.4"
									max="1"
									step="0.01"
									value={quality}
									onChange={(e) => setQuality(Number(e.target.value))}
									className="mt-1 w-full accent-famedic-dark"
								/>
							</label>
						</div>

						<dl className="space-y-1 rounded-lg bg-zinc-50 p-3 text-xs dark:bg-white/5">
							<div className="flex justify-between gap-2">
								<dt>Original</dt>
								<dd>
									{originalBytes ? humanBytes(originalBytes) : "—"}
									{image ? " · " + image.naturalWidth + "×" + image.naturalHeight : ""}
								</dd>
							</div>
							<div className="flex justify-between gap-2">
								<dt>Optimizada</dt>
								<dd>
									{optimized ? humanBytes(optimized.blob.size) : "…"}
									{optimized ? " · " + optimized.width + "×" + optimized.height + " · " + optimized.blob.type.replace("image/", "").toUpperCase() : ""}
								</dd>
							</div>
							{saved !== null && (
								<div className="flex justify-between gap-2 font-medium">
									<dt>Ahorro</dt>
									<dd className={saved >= 0 ? "text-emerald-700" : "text-amber-700"}>{saved >= 0 ? saved + "%" : "+" + -saved + "%"}</dd>
								</div>
							)}
						</dl>
					</div>
				</div>
			</DialogBody>
			<DialogActions>
				<Button plain type="button" onClick={onClose}>
					Cancelar
				</Button>
				<Button color="famedic" type="button" onClick={apply} disabled={!optimized || applying || Boolean(loadError)}>
					{applying ? "Subiendo…" : "Aplicar y subir"}
				</Button>
			</DialogActions>
		</Dialog>
	);
}
