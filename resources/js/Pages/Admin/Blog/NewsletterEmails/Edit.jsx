import { useEffect, useRef, useState } from "react";
import { useForm } from "@inertiajs/react";
import axios from "axios";
import clsx from "clsx";
import {
	ArrowLeftIcon,
	ComputerDesktopIcon,
	DevicePhoneMobileIcon,
	PaperAirplaneIcon,
} from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading, Subheading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Textarea } from "@/Components/Catalyst/textarea";
import BlogTabs from "../Components/BlogTabs";
import MediaField from "../Components/MediaField";

function Panel({ title, description, children }) {
	return (
		<section className="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-white/10 dark:bg-zinc-900">
			<div>
				<Subheading>{title}</Subheading>
				{description && <Text className="mt-1 !text-xs">{description}</Text>}
			</div>
			{children}
		</section>
	);
}

function FieldLabel({ htmlFor, label, error, hint, children }) {
	return (
		<div className="space-y-1">
			<label htmlFor={htmlFor} className="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
				{label}
			</label>
			{children}
			{hint && <p className="text-xs text-zinc-500">{hint}</p>}
			{error && <p className="text-xs font-medium text-rose-600">{error}</p>}
		</div>
	);
}

export default function Edit({ template, themePresets = [], mediaConfig, defaultTestEmail = "", capabilities }) {
	const isEditing = Boolean(template.id);

	const form = useForm({
		name: template.name || "",
		is_default: Boolean(template.is_default),
		is_active: template.is_active !== false,
		starts_at: template.starts_at || "",
		ends_at: template.ends_at || "",
		priority: template.priority ?? 0,
		subject: template.subject || "",
		preheader: template.preheader || "",
		theme_preset: template.theme_preset || "classic",
		primary_color: template.primary_color || "#1D6FE0",
		accent_color: template.accent_color || "#0B2A5B",
		background_color: template.background_color || "#F4F7FB",
		banner_media_id: template.banner_media_id ?? null,
		banner_media: template.banner_media ?? null,
		content_media_id: template.content_media_id ?? null,
		content_media: template.content_media ?? null,
		content_image_caption: template.content_image_caption || "",
		eyebrow_text: template.eyebrow_text || "",
		greeting: template.greeting || "",
		intro_text: template.intro_text || "",
		body_text: template.body_text || "",
		show_source_context: template.show_source_context !== false,
		show_recommended_articles: template.show_recommended_articles !== false,
		cta_label: template.cta_label || "",
		cta_url: template.cta_url || "",
		footer_text: template.footer_text || "",
	});

	const { data, setData, errors, processing } = form;

	const [viewport, setViewport] = useState("desktop");
	const [context, setContext] = useState("home");
	const [preview, setPreview] = useState({ subject: data.subject, html: "", loading: true, error: null });
	const requestSeq = useRef(0);

	const [testEmail, setTestEmail] = useState(defaultTestEmail || "");
	const [testState, setTestState] = useState({ sending: false, ok: null, message: "" });

	const buildPayload = () => {
		const { banner_media, content_media, ...rest } = data;
		return rest;
	};

	useEffect(() => {
		const seq = ++requestSeq.current;
		const timer = setTimeout(async () => {
			setPreview((prev) => ({ ...prev, loading: true, error: null }));
			try {
				const { data: res } = await axios.post(route("admin.blog.newsletter-emails.preview"), {
					...buildPayload(),
					context,
				});
				if (seq === requestSeq.current) {
					setPreview({ subject: res.subject, html: res.html, loading: false, error: null });
				}
			} catch (err) {
				if (seq === requestSeq.current) {
					setPreview((prev) => ({
						...prev,
						loading: false,
						error: err?.response?.data?.message || "No se pudo actualizar la vista previa.",
					}));
				}
			}
		}, 320);

		return () => clearTimeout(timer);
	}, [
		context,
		data.name,
		data.subject,
		data.preheader,
		data.theme_preset,
		data.primary_color,
		data.accent_color,
		data.background_color,
		data.banner_media_id,
		data.content_media_id,
		data.content_image_caption,
		data.eyebrow_text,
		data.greeting,
		data.intro_text,
		data.body_text,
		data.show_source_context,
		data.show_recommended_articles,
		data.cta_label,
		data.cta_url,
		data.footer_text,
	]);

	const applyPreset = (preset) => {
		setData((current) => ({
			...current,
			theme_preset: preset.key,
			...(preset.key !== "custom"
				? {
						primary_color: preset.primary_color,
						accent_color: preset.accent_color,
						background_color: preset.background_color,
				  }
				: {}),
		}));
	};

	const setColor = (field, value) => {
		setData((current) => ({
			...current,
			[field]: value,
			theme_preset: "custom",
		}));
	};

	const submit = (e) => {
		e.preventDefault();
		form.transform(({ banner_media, content_media, ...rest }) => rest);
		if (isEditing) {
			form.put(route("admin.blog.newsletter-emails.update", template.id), { preserveScroll: true });
		} else {
			form.post(route("admin.blog.newsletter-emails.store"), { preserveScroll: true });
		}
	};

	const handleSendTest = async (e) => {
		e.preventDefault();
		if (!testEmail.trim()) {
			setTestState({ sending: false, ok: false, message: "Escribe un correo de destino." });
			return;
		}
		setTestState({ sending: true, ok: null, message: "" });
		try {
			const { data: res } = await axios.post(route("admin.blog.newsletter-emails.send-test"), {
				...buildPayload(),
				test_email: testEmail.trim(),
				context,
			});
			setTestState({ sending: false, ok: true, message: res.message || "Correo de prueba enviado." });
		} catch (err) {
			const msg =
				err?.response?.data?.message ||
				Object.values(err?.response?.data?.errors || {})?.[0]?.[0] ||
				"No se pudo enviar el correo de prueba.";
			setTestState({ sending: false, ok: false, message: msg });
		}
	};

	return (
		<AdminLayout title={isEditing ? "Editar plantilla de correo" : "Nueva plantilla de correo"}>
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div>
					<Heading>{isEditing ? "Editar plantilla de correo" : "Nueva plantilla de correo"}</Heading>
					<Text>Personaliza el correo de bienvenida del boletín y previsualízalo en tiempo real.</Text>
				</div>
				<Button outline href={route("admin.blog.newsletter-emails.index")}>
					<ArrowLeftIcon className="size-4" />
					Volver al listado
				</Button>
			</div>

			<BlogTabs current="newsletter-emails" capabilities={capabilities} />

			<div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
				<form onSubmit={submit} className="space-y-6">
					<Panel
						title="Identificación y vigencia"
						description="Las plantillas de temporada activas dentro de su rango de fechas tienen prioridad automática sobre la plantilla base."
					>
						<FieldLabel htmlFor="tpl-name" label="Nombre interno de la plantilla" error={errors.name}>
							<Input
								id="tpl-name"
								value={data.name}
								onChange={(e) => setData("name", e.target.value)}
								placeholder="Ej. Invierno / Navidad 2026"
								required
							/>
						</FieldLabel>

						<div className="flex flex-wrap gap-6 pt-1">
							<label className="inline-flex items-center gap-2 text-sm text-zinc-800 dark:text-zinc-200">
								<input
									type="checkbox"
									checked={data.is_active}
									onChange={(e) => setData("is_active", e.target.checked)}
									className="rounded border-zinc-300 text-famedic-dark focus:ring-famedic-light"
								/>
								Plantilla activa
							</label>

							<label className="inline-flex items-center gap-2 text-sm text-zinc-800 dark:text-zinc-200">
								<input
									type="checkbox"
									checked={data.is_default}
									onChange={(e) => setData("is_default", e.target.checked)}
									className="rounded border-zinc-300 text-famedic-dark focus:ring-famedic-light"
								/>
								Usar como plantilla base (respaldo)
							</label>
						</div>

						{!data.is_default && (
							<div className="grid gap-4 sm:grid-cols-3">
								<FieldLabel htmlFor="tpl-starts" label="Inicio de vigencia" error={errors.starts_at}>
									<Input
										id="tpl-starts"
										type="datetime-local"
										value={data.starts_at}
										onChange={(e) => setData("starts_at", e.target.value)}
									/>
								</FieldLabel>
								<FieldLabel htmlFor="tpl-ends" label="Fin de vigencia" error={errors.ends_at}>
									<Input
										id="tpl-ends"
										type="datetime-local"
										value={data.ends_at}
										onChange={(e) => setData("ends_at", e.target.value)}
									/>
								</FieldLabel>
								<FieldLabel
									htmlFor="tpl-priority"
									label="Prioridad"
									error={errors.priority}
									hint="Mayor número gana si se traslapan fechas."
								>
									<Input
										id="tpl-priority"
										type="number"
										min={-100}
										max={100}
										value={data.priority}
										onChange={(e) => setData("priority", Number(e.target.value || 0))}
									/>
								</FieldLabel>
							</div>
						)}
					</Panel>

					<Panel title="Tema y banner de temporada" description="Colores seguros para Gmail, Outlook y Apple Mail.">
						<div className="flex flex-wrap gap-2">
							{themePresets.map((preset) => (
								<button
									key={preset.key}
									type="button"
									onClick={() => applyPreset(preset)}
									className={clsx(
										"inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium transition",
										data.theme_preset === preset.key
											? "border-famedic-dark bg-famedic-dark text-white"
											: "border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-800 dark:text-zinc-200",
									)}
								>
									<span className="inline-flex -space-x-1">
										<span className="size-3 rounded-full ring-1 ring-white" style={{ backgroundColor: preset.accent_color }} />
										<span className="size-3 rounded-full ring-1 ring-white" style={{ backgroundColor: preset.primary_color }} />
									</span>
									{preset.label}
								</button>
							))}
						</div>

						<div className="grid gap-4 sm:grid-cols-3">
							<FieldLabel htmlFor="tpl-primary" label="Color principal (botones)" error={errors.primary_color}>
								<div className="flex items-center gap-2">
									<input
										id="tpl-primary"
										type="color"
										value={data.primary_color}
										onChange={(e) => setColor("primary_color", e.target.value)}
										className="h-9 w-11 cursor-pointer rounded border border-zinc-300 bg-white p-0.5"
									/>
									<Input value={data.primary_color} onChange={(e) => setColor("primary_color", e.target.value)} />
								</div>
							</FieldLabel>
							<FieldLabel htmlFor="tpl-accent" label="Color acento (encabezado)" error={errors.accent_color}>
								<div className="flex items-center gap-2">
									<input
										id="tpl-accent"
										type="color"
										value={data.accent_color}
										onChange={(e) => setColor("accent_color", e.target.value)}
										className="h-9 w-11 cursor-pointer rounded border border-zinc-300 bg-white p-0.5"
									/>
									<Input value={data.accent_color} onChange={(e) => setColor("accent_color", e.target.value)} />
								</div>
							</FieldLabel>
							<FieldLabel htmlFor="tpl-bg" label="Color de fondo" error={errors.background_color}>
								<div className="flex items-center gap-2">
									<input
										id="tpl-bg"
										type="color"
										value={data.background_color}
										onChange={(e) => setColor("background_color", e.target.value)}
										className="h-9 w-11 cursor-pointer rounded border border-zinc-300 bg-white p-0.5"
									/>
									<Input value={data.background_color} onChange={(e) => setColor("background_color", e.target.value)} />
								</div>
							</FieldLabel>
						</div>

						<MediaField
							kind="image"
							label="Banner superior (opcional)"
							crop={{ aspect: "16:9", maxSize: 1200 }}
							media={data.banner_media}
							config={mediaConfig}
							error={errors.banner_media_id}
							onChange={(media) =>
								setData((current) => ({ ...current, banner_media: media, banner_media_id: media?.id ?? null }))
							}
						/>
					</Panel>

					<Panel title="Contenido del correo">
						<FieldLabel htmlFor="tpl-subject" label="Asunto del correo" error={errors.subject}>
							<Input
								id="tpl-subject"
								value={data.subject}
								onChange={(e) => setData("subject", e.target.value)}
								required
							/>
						</FieldLabel>

						<FieldLabel
							htmlFor="tpl-preheader"
							label="Preheader (resumen en la bandeja)"
							error={errors.preheader}
						>
							<Input
								id="tpl-preheader"
								value={data.preheader}
								onChange={(e) => setData("preheader", e.target.value)}
							/>
						</FieldLabel>

						<FieldLabel htmlFor="tpl-eyebrow" label="Etiqueta superior (encabezado)" error={errors.eyebrow_text}>
							<Input
								id="tpl-eyebrow"
								value={data.eyebrow_text}
								onChange={(e) => setData("eyebrow_text", e.target.value)}
							/>
						</FieldLabel>

						<FieldLabel htmlFor="tpl-greeting" label="Saludo / Título principal" error={errors.greeting}>
							<Input
								id="tpl-greeting"
								value={data.greeting}
								onChange={(e) => setData("greeting", e.target.value)}
								required
							/>
						</FieldLabel>

						<FieldLabel htmlFor="tpl-intro" label="Párrafo de introducción" error={errors.intro_text}>
							<Textarea
								id="tpl-intro"
								rows={3}
								value={data.intro_text}
								onChange={(e) => setData("intro_text", e.target.value)}
							/>
						</FieldLabel>

						<FieldLabel htmlFor="tpl-body" label="Texto adicional / mensaje de temporada" error={errors.body_text}>
							<Textarea
								id="tpl-body"
								rows={3}
								value={data.body_text}
								onChange={(e) => setData("body_text", e.target.value)}
							/>
						</FieldLabel>

						<div className="space-y-3 rounded-lg border border-dashed border-zinc-300 p-4 dark:border-zinc-700">
							<MediaField
								kind="image"
								label="Imagen dentro del contenido (opcional)"
								crop={{ aspect: "16:9", maxSize: 1200 }}
								media={data.content_media}
								config={mediaConfig}
								error={errors.content_media_id}
								onChange={(media) =>
									setData((current) => ({
										...current,
										content_media: media,
										content_media_id: media?.id ?? null,
									}))
								}
							/>
							<FieldLabel
								htmlFor="tpl-content-caption"
								label="Pie de imagen (opcional)"
								error={errors.content_image_caption}
								hint="Se muestra debajo de la imagen, dentro del cuerpo del correo. También sirve como texto alternativo."
							>
								<Input
									id="tpl-content-caption"
									value={data.content_image_caption}
									onChange={(e) => setData("content_image_caption", e.target.value)}
									maxLength={255}
									placeholder="Ej. Agenda tu chequeo anual en Famedic"
								/>
							</FieldLabel>
						</div>

						<div className="flex flex-wrap gap-6 pt-1">
							<label className="inline-flex items-center gap-2 text-sm text-zinc-800 dark:text-zinc-200">
								<input
									type="checkbox"
									checked={data.show_source_context}
									onChange={(e) => setData("show_source_context", e.target.checked)}
									className="rounded border-zinc-300 text-famedic-dark focus:ring-famedic-light"
								/>
								Mostrar pantalla o artículo desde donde se suscribió
							</label>

							<label className="inline-flex items-center gap-2 text-sm text-zinc-800 dark:text-zinc-200">
								<input
									type="checkbox"
									checked={data.show_recommended_articles}
									onChange={(e) => setData("show_recommended_articles", e.target.checked)}
									className="rounded border-zinc-300 text-famedic-dark focus:ring-famedic-light"
								/>
								Incluir lecturas recomendadas
							</label>
						</div>

						<div className="grid gap-4 sm:grid-cols-2">
							<FieldLabel htmlFor="tpl-cta-label" label="Texto del botón CTA" error={errors.cta_label}>
								<Input
									id="tpl-cta-label"
									value={data.cta_label}
									onChange={(e) => setData("cta_label", e.target.value)}
									placeholder="Explorar Educación en Salud"
								/>
							</FieldLabel>
							<FieldLabel htmlFor="tpl-cta-url" label="URL del botón CTA" error={errors.cta_url}>
								<Input
									id="tpl-cta-url"
									type="url"
									value={data.cta_url}
									onChange={(e) => setData("cta_url", e.target.value)}
									placeholder="https://..."
								/>
							</FieldLabel>
						</div>

						<FieldLabel
							htmlFor="tpl-footer"
							label="Texto de pie de correo"
							error={errors.footer_text}
							hint="El enlace firmado «Darse de baja del boletín» siempre se incluye automáticamente al final."
						>
							<Textarea
								id="tpl-footer"
								rows={2}
								value={data.footer_text}
								onChange={(e) => setData("footer_text", e.target.value)}
							/>
						</FieldLabel>
					</Panel>

					<div className="flex items-center justify-end gap-3">
						<Button outline href={route("admin.blog.newsletter-emails.index")}>
							Cancelar
						</Button>
						<Button type="submit" disabled={processing}>
							{processing ? "Guardando…" : isEditing ? "Guardar cambios" : "Crear plantilla"}
						</Button>
					</div>
				</form>

				<aside className="space-y-4 xl:sticky xl:top-6 xl:self-start">
					<section className="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900">
						<div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 bg-zinc-50 px-4 py-3 dark:border-white/10 dark:bg-zinc-800/60">
							<div>
								<p className="text-sm font-semibold text-zinc-900 dark:text-white">Vista previa en vivo</p>
								<p className="text-xs text-zinc-500">HTML real del correo tal como llega al suscriptor.</p>
							</div>
							<div className="flex flex-wrap items-center gap-2">
								<div className="inline-flex rounded-lg border border-zinc-200 bg-white p-0.5 text-xs dark:border-white/10 dark:bg-zinc-900">
									<button
										type="button"
										onClick={() => setContext("home")}
										className={clsx(
											"rounded-md px-2.5 py-1 font-medium",
											context === "home" ? "bg-famedic-dark text-white" : "text-zinc-600 hover:text-zinc-900",
										)}
									>
										Desde Home
									</button>
									<button
										type="button"
										onClick={() => setContext("article")}
										className={clsx(
											"rounded-md px-2.5 py-1 font-medium",
											context === "article" ? "bg-famedic-dark text-white" : "text-zinc-600 hover:text-zinc-900",
										)}
									>
										Desde Artículo
									</button>
								</div>

								<div className="inline-flex rounded-lg border border-zinc-200 bg-white p-0.5 text-xs dark:border-white/10 dark:bg-zinc-900">
									<button
										type="button"
										onClick={() => setViewport("desktop")}
										className={clsx(
											"inline-flex items-center gap-1 rounded-md px-2 py-1 font-medium",
											viewport === "desktop" ? "bg-famedic-dark text-white" : "text-zinc-600 hover:text-zinc-900",
										)}
										title="Vista escritorio"
									>
										<ComputerDesktopIcon className="size-3.5" />
										Escritorio
									</button>
									<button
										type="button"
										onClick={() => setViewport("mobile")}
										className={clsx(
											"inline-flex items-center gap-1 rounded-md px-2 py-1 font-medium",
											viewport === "mobile" ? "bg-famedic-dark text-white" : "text-zinc-600 hover:text-zinc-900",
										)}
										title="Vista móvil (375 px)"
									>
										<DevicePhoneMobileIcon className="size-3.5" />
										Móvil
									</button>
								</div>
							</div>
						</div>

						<div className="flex items-center justify-between gap-2 border-b border-zinc-200 px-4 py-2 text-xs text-zinc-600 dark:border-white/10 dark:text-zinc-300">
							<span className="truncate">
								<strong className="text-zinc-900 dark:text-white">Asunto:</strong> {preview.subject || data.subject}
							</span>
							{preview.loading && <span className="shrink-0 text-zinc-400">Actualizando…</span>}
						</div>

						{preview.error && (
							<div className="bg-rose-50 px-4 py-2 text-xs text-rose-700">{preview.error}</div>
						)}

						<div className="flex justify-center bg-zinc-100 p-3 dark:bg-zinc-950">
							<iframe
								title="Vista previa del correo de bienvenida"
								srcDoc={preview.html}
								sandbox="allow-same-origin"
								className={clsx(
									"h-[620px] rounded-lg border border-zinc-200 bg-white shadow-sm transition-all",
									viewport === "mobile" ? "w-[375px]" : "w-full",
								)}
							/>
						</div>
					</section>

					<section className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
						<p className="text-sm font-semibold text-zinc-900 dark:text-white">Enviar correo de prueba</p>
						<p className="mt-0.5 text-xs text-zinc-500">
							Envía el borrador actual de inmediato usando el contexto seleccionado ({context === "article" ? "Desde Artículo" : "Desde Home"}).
						</p>
						<form onSubmit={handleSendTest} className="mt-3 flex flex-col gap-2 sm:flex-row">
							<Input
								type="email"
								value={testEmail}
								onChange={(e) => setTestEmail(e.target.value)}
								placeholder="tu-correo@famedic.com.mx"
								required
							/>
							<Button type="submit" disabled={testState.sending} className="shrink-0">
								<PaperAirplaneIcon className="size-4" />
								{testState.sending ? "Enviando…" : "Enviar prueba"}
							</Button>
						</form>
						{testState.message && (
							<p
								role="status"
								className={clsx("mt-2 text-xs font-medium", testState.ok ? "text-emerald-700" : "text-rose-600")}
							>
								{testState.message}
							</p>
						)}
					</section>
				</aside>
			</div>
		</AdminLayout>
	);
}
