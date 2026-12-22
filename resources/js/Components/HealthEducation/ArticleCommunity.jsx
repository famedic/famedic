import { useState } from "react";
import { Link } from "@inertiajs/react";
import axios from "axios";
import clsx from "clsx";
import {
	ChatBubbleLeftRightIcon,
	CheckBadgeIcon,
	CheckCircleIcon,
	LockClosedIcon,
	PaperAirplaneIcon,
	ShieldCheckIcon,
} from "@heroicons/react/24/outline";

const REACTIONS = [
	{ type: "useful", emoji: "👍", label: "Útil" },
	{ type: "helpful", emoji: "❤️", label: "Me sirvió" },
	{ type: "insightful", emoji: "💡", label: "Aprendí algo" },
	{ type: "interested", emoji: "🩺", label: "Quiero agendar" },
];

function initialsFrom(name) {
	const parts = String(name || "?")
		.trim()
		.split(/\s+/)
		.filter(Boolean);
	if (parts.length === 0) return "?";
	if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
	return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

export default function ArticleCommunity({ articleSlug, community, preview = false }) {
	const initialReactions = community?.reactions ?? { enabled: false, counts: {}, viewer_reactions: [] };
	const initialComments = community?.comments ?? {
		visible: false,
		open: false,
		allow_visitors: true,
		require_moderation: true,
		viewer: { is_authenticated: false, name: null },
		count: 0,
		items: [],
	};

	const [counts, setCounts] = useState(initialReactions.counts || {});
	const [viewerReactions, setViewerReactions] = useState(initialReactions.viewer_reactions || []);
	const [togglingType, setTogglingType] = useState(null);
	const [reactionError, setReactionError] = useState("");

	const [items, setItems] = useState(initialComments.items || []);
	const [commentCount, setCommentCount] = useState(initialComments.count || 0);
	const [authorName, setAuthorName] = useState("");
	const [authorEmail, setAuthorEmail] = useState("");
	const [body, setBody] = useState("");
	const [website, setWebsite] = useState("");
	const [submitting, setSubmitting] = useState(false);
	const [fieldErrors, setFieldErrors] = useState({});
	const [formError, setFormError] = useState("");
	const [successMessage, setSuccessMessage] = useState("");

	if (!initialReactions.enabled && !initialComments.visible) {
		return null;
	}

	const toggleReaction = async (type) => {
		if (preview || togglingType) return;
		setTogglingType(type);
		setReactionError("");

		try {
			const response = await axios.post(route("blog.articles.reactions.toggle", articleSlug), {
				reaction_type: type,
			});
			setCounts(response.data.counts || {});
			setViewerReactions(response.data.viewer_reactions || []);
		} catch (error) {
			if (error.response?.status === 429) {
				setReactionError("Demasiados intentos. Espera un momento e inténtalo de nuevo.");
			} else {
				setReactionError(error.response?.data?.message || "No pudimos registrar tu reacción. Inténtalo de nuevo.");
			}
		} finally {
			setTogglingType(null);
		}
	};

	const submitComment = async (event) => {
		event.preventDefault();
		if (preview || submitting) return;

		setSubmitting(true);
		setFieldErrors({});
		setFormError("");
		setSuccessMessage("");

		const payload = initialComments.viewer?.is_authenticated
			? { body, website }
			: { author_name: authorName, author_email: authorEmail, body, website };

		try {
			const response = await axios.post(route("blog.articles.comments.store", articleSlug), payload);
			setSuccessMessage(response.data.message || "Gracias por tu comentario.");
			setBody("");
			if (!initialComments.viewer?.is_authenticated) {
				setAuthorName("");
				setAuthorEmail("");
			}
			if (response.data.comment) {
				setItems((prev) => [response.data.comment, ...prev]);
				setCommentCount((prev) => prev + 1);
			}
		} catch (error) {
			if (error.response?.status === 422 && error.response.data?.errors) {
				setFieldErrors(error.response.data.errors);
			} else if (error.response?.status === 429) {
				setFormError("Has enviado varios comentarios recientemente. Inténtalo de nuevo en unos minutos.");
			} else {
				setFormError(error.response?.data?.message || "No pudimos enviar tu comentario. Inténtalo de nuevo.");
			}
		} finally {
			setSubmitting(false);
		}
	};

	return (
		<section aria-label="Reacciones y comentarios" className="not-prose space-y-8 border-t border-slate-200 pt-8">
			{initialReactions.enabled && (
				<div className="rounded-2xl border border-slate-200/80 bg-gradient-to-br from-slate-50/80 to-white p-5 sm:p-6">
					<div className="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
						<div>
							<h2 className="font-poppins text-lg font-bold text-[#0B1F4B]">¿Te resultó útil este artículo?</h2>
							<p className="text-sm text-slate-600">Comparte tu reacción rápida para ayudarnos a crear mejor contenido de salud.</p>
						</div>
						{preview && (
							<span className="inline-flex w-fit items-center rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-800">
								Deshabilitado en vista previa
							</span>
						)}
					</div>

					<div className="mt-4 flex flex-wrap gap-2.5">
						{REACTIONS.map((item) => {
							const active = viewerReactions.includes(item.type);
							const count = Number(counts[item.type] || 0);
							const busy = togglingType === item.type;

							return (
								<button
									key={item.type}
									type="button"
									disabled={preview || busy}
									aria-pressed={active}
									onClick={() => toggleReaction(item.type)}
									className={clsx(
										"inline-flex items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#1D6FE0]",
										active
											? "border-[#1D6FE0] bg-[#EEF4FF] text-[#0B1F4B] shadow-sm ring-1 ring-[#1D6FE0]/25"
											: "border-slate-200 bg-white text-slate-700 hover:border-[#1D6FE0]/50 hover:bg-slate-50",
										(preview || busy) && "cursor-not-allowed opacity-70",
									)}
								>
									<span className="text-base leading-none" aria-hidden="true">
										{item.emoji}
									</span>
									<span>{item.label}</span>
									<span
										className={clsx(
											"inline-flex min-w-[1.5rem] items-center justify-center rounded-full px-1.5 py-0.5 text-xs font-semibold tabular-nums",
											active ? "bg-[#1D6FE0] text-white" : "bg-slate-100 text-slate-600",
										)}
									>
										{count}
									</span>
								</button>
							);
						})}
					</div>

					{reactionError && (
						<p role="alert" className="mt-3 text-xs font-medium text-red-600">
							{reactionError}
						</p>
					)}
				</div>
			)}

			{initialComments.visible && (
				<div className="space-y-6">
					<div className="flex flex-wrap items-center justify-between gap-2">
						<h2 className="inline-flex items-center gap-2 font-poppins text-xl font-bold text-[#0B1F4B]">
							<ChatBubbleLeftRightIcon className="size-6 text-[#1D6FE0]" aria-hidden="true" />
							<span>Comentarios ({commentCount})</span>
						</h2>
						{initialComments.open && initialComments.require_moderation && (
							<span className="inline-flex items-center gap-1.5 text-xs text-slate-500">
								<ShieldCheckIcon className="size-4 text-slate-400" aria-hidden="true" />
								Los comentarios pasan por revisión antes de publicarse.
							</span>
						)}
					</div>

					{initialComments.open ? (
						initialComments.viewer?.is_authenticated || initialComments.allow_visitors ? (
							<form onSubmit={submitComment} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
								{initialComments.viewer?.is_authenticated ? (
									<div className="flex flex-wrap items-center gap-2 text-sm text-slate-700">
										<span>
											Comentando como <strong className="text-[#0B1F4B]">{initialComments.viewer.name}</strong>
										</span>
										<span className="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-[#1D6FE0]">
											<CheckBadgeIcon className="size-3.5" aria-hidden="true" />
											Usuario Famedic
										</span>
									</div>
								) : (
									<div className="grid gap-4 sm:grid-cols-2">
										<div>
											<label htmlFor="comment-author-name" className="block text-sm font-medium text-slate-700">
												Tu nombre <span className="text-red-500">*</span>
											</label>
											<input
												id="comment-author-name"
												type="text"
												required
												maxLength={120}
												disabled={preview || submitting}
												value={authorName}
												onChange={(e) => setAuthorName(e.target.value)}
												placeholder="Ej. María González"
												className="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#1D6FE0] focus:outline-none focus:ring-2 focus:ring-[#1D6FE0]/20"
											/>
											{fieldErrors.author_name?.[0] && (
												<p className="mt-1 text-xs text-red-600">{fieldErrors.author_name[0]}</p>
											)}
										</div>
										<div>
											<label htmlFor="comment-author-email" className="block text-sm font-medium text-slate-700">
												Correo <span className="font-normal text-slate-400">(opcional, no se publica)</span>
											</label>
											<input
												id="comment-author-email"
												type="email"
												maxLength={160}
												disabled={preview || submitting}
												value={authorEmail}
												onChange={(e) => setAuthorEmail(e.target.value)}
												placeholder="tu@correo.com"
												className="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#1D6FE0] focus:outline-none focus:ring-2 focus:ring-[#1D6FE0]/20"
											/>
											{fieldErrors.author_email?.[0] && (
												<p className="mt-1 text-xs text-red-600">{fieldErrors.author_email[0]}</p>
											)}
										</div>
									</div>
								)}

								<div className="hidden" aria-hidden="true">
									<label htmlFor="comment-website">Sitio web</label>
									<input
										id="comment-website"
										type="text"
										name="website"
										tabIndex={-1}
										autoComplete="off"
										value={website}
										onChange={(e) => setWebsite(e.target.value)}
									/>
								</div>

								<div>
									<label htmlFor="comment-body" className="block text-sm font-medium text-slate-700">
										Tu comentario <span className="text-red-500">*</span>
									</label>
									<textarea
										id="comment-body"
										rows={4}
										required
										minLength={3}
										maxLength={1500}
										disabled={preview || submitting}
										value={body}
										onChange={(e) => setBody(e.target.value)}
										placeholder="Comparte tu experiencia, opinión o duda sobre este tema..."
										className="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#1D6FE0] focus:outline-none focus:ring-2 focus:ring-[#1D6FE0]/20"
									/>
									<div className="mt-1.5 flex items-center justify-between gap-2 text-xs">
										<span className="text-red-600">{fieldErrors.body?.[0] || ""}</span>
										<span className="text-slate-400 tabular-nums">{body.length}/1500</span>
									</div>
								</div>

								{formError && (
									<div role="alert" className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
										{formError}
									</div>
								)}

								{successMessage && (
									<div role="status" className="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
										<CheckCircleIcon className="mt-0.5 size-5 shrink-0 text-emerald-600" aria-hidden="true" />
										<span>{successMessage}</span>
									</div>
								)}

								<div className="flex flex-wrap items-center justify-between gap-3">
									<p className="text-xs text-slate-500">
										Recuerda no compartir datos médicos sensibles o personales en los comentarios públicos.
									</p>
									<button
										type="submit"
										disabled={preview || submitting}
										className={clsx(
											"inline-flex items-center gap-2 rounded-full bg-[#1D6FE0] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#165cc0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#1D6FE0]",
											(preview || submitting) && "cursor-not-allowed opacity-60",
										)}
									>
										<PaperAirplaneIcon className="size-4" aria-hidden="true" />
										{submitting
											? "Enviando..."
											: initialComments.viewer?.is_authenticated
												? "Publicar comentario"
												: "Enviar comentario"}
									</button>
								</div>
							</form>
						) : (
							<div className="flex flex-col gap-3 rounded-2xl border border-blue-100 bg-[#F5F9FF] p-5 sm:flex-row sm:items-center sm:justify-between">
								<div className="flex items-start gap-3">
									<span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white text-[#1D6FE0] shadow-sm">
										<LockClosedIcon className="size-5" aria-hidden="true" />
									</span>
									<div>
										<p className="font-semibold text-[#0B1F4B]">Inicia sesión en tu cuenta Famedic para dejar un comentario</p>
										<p className="text-sm text-slate-600">Solo los usuarios registrados pueden participar en la conversación de este artículo.</p>
									</div>
								</div>
								<Link
									href={route("login")}
									className="inline-flex w-fit shrink-0 items-center justify-center rounded-full bg-[#1D6FE0] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#165cc0]"
								>
									Iniciar sesión
								</Link>
							</div>
						)
					) : (
						<div className="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
							Los comentarios están cerrados en este artículo.
						</div>
					)}

					{items.length > 0 ? (
						<ul className="space-y-4">
							{items.map((comment) => (
								<li key={comment.id} className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
									<div className="flex items-start gap-3.5">
										<div
											aria-hidden="true"
											className={clsx(
												"flex size-10 shrink-0 items-center justify-center rounded-full text-xs font-bold",
												comment.is_verified_user ? "bg-[#EEF4FF] text-[#1D6FE0]" : "bg-slate-100 text-slate-600",
											)}
										>
											{initialsFrom(comment.author_name)}
										</div>
										<div className="min-w-0 flex-1 space-y-1.5">
											<div className="flex flex-wrap items-center gap-2">
												<span className="font-semibold text-[#0B1F4B]">{comment.author_name}</span>
												{comment.is_verified_user && (
													<span className="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-[#1D6FE0]">
														<CheckBadgeIcon className="size-3.5" aria-hidden="true" />
														Usuario Famedic
													</span>
												)}
												{comment.created_at_label && (
													<time dateTime={comment.created_at || undefined} className="text-xs text-slate-400">
														· {comment.created_at_label}
													</time>
												)}
											</div>
											<p className="whitespace-pre-line break-words text-sm leading-relaxed text-slate-700">{comment.body}</p>
										</div>
									</div>
								</li>
							))}
						</ul>
					) : (
						initialComments.open && (
							<p className="rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 px-5 py-6 text-center text-sm text-slate-500">
								Aún no hay comentarios en este artículo. ¡Sé el primero en participar!
							</p>
						)
					)}
				</div>
			)}
		</section>
	);
}
