import { useState } from "react";
import { router } from "@inertiajs/react";
import {
	CheckBadgeIcon,
	DocumentDuplicateIcon,
	PencilSquareIcon,
	PlusIcon,
	StarIcon,
	TrashIcon,
	PowerIcon,
} from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/Components/Catalyst/table";
import DeleteConfirmationModal from "@/Components/DeleteConfirmationModal";
import BlogTabs from "../Components/BlogTabs";

const STATUS_COLORS = {
	active_now: "green",
	scheduled: "sky",
	expired: "zinc",
	default: "blue",
	inactive: "amber",
};

function formatDate(iso) {
	if (!iso) return null;
	try {
		return new Intl.DateTimeFormat("es-MX", {
			dateStyle: "medium",
			timeStyle: "short",
		}).format(new Date(iso));
	} catch {
		return iso;
	}
}

export default function Index({ templates = [], usingBuiltInDefault = false, capabilities }) {
	const [deleting, setDeleting] = useState(null);
	const [processing, setProcessing] = useState(false);

	const confirmDelete = () => {
		if (!deleting) return;
		setProcessing(true);
		router.delete(route("admin.blog.newsletter-emails.destroy", deleting.id), {
			preserveScroll: true,
			onFinish: () => {
				setProcessing(false);
				setDeleting(null);
			},
		});
	};

	return (
		<AdminLayout title="Educación en Salud · Correos del boletín">
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div>
					<Heading>Correos del boletín / Temporadas</Heading>
					<Text>
						Configura el correo de bienvenida y programa plantillas por temporada con vigencia automática.
					</Text>
				</div>
				<Button href={route("admin.blog.newsletter-emails.create")}>
					<PlusIcon className="size-4" />
					Nueva plantilla
				</Button>
			</div>

			<BlogTabs current="newsletter-emails" capabilities={capabilities} />

			{usingBuiltInDefault && (
				<div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-blue-200 bg-blue-50/70 p-4 text-sm text-blue-950 dark:border-blue-500/30 dark:bg-blue-950/30 dark:text-blue-100">
					<div>
						<p className="font-semibold">Usando la plantilla base predeterminada del sistema</p>
						<p className="mt-0.5 text-xs opacity-85">
							Aún no hay plantillas guardadas. Los nuevos suscriptores reciben el diseño clásico de Famedic; crea tu
							primera plantilla base para personalizar textos, colores o banner.
						</p>
					</div>
					<Button href={route("admin.blog.newsletter-emails.create")}>Crear plantilla base</Button>
				</div>
			)}

			{templates.length > 0 && (
				<div className="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900">
					<Table dense>
						<TableHead>
							<TableRow>
								<TableHeader>Plantilla</TableHeader>
								<TableHeader>Estado</TableHeader>
								<TableHeader>Vigencia</TableHeader>
								<TableHeader>Tema</TableHeader>
								<TableHeader className="text-right">Acciones</TableHeader>
							</TableRow>
						</TableHead>
						<TableBody>
							{templates.map((tpl) => (
								<TableRow key={tpl.id}>
									<TableCell>
										<div className="flex items-center gap-3">
											{tpl.banner_url ? (
												<img
													src={tpl.banner_url}
													alt=""
													className="size-10 shrink-0 rounded-lg border border-zinc-200 object-cover"
												/>
											) : (
												<span
													className="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-xs font-bold text-white"
													style={{ backgroundColor: tpl.accent_color }}
												>
													F
												</span>
											)}
											<div className="min-w-0">
												<div className="flex flex-wrap items-center gap-2">
													<span className="font-semibold text-zinc-900 dark:text-white">{tpl.name}</span>
													{tpl.is_effective && (
														<Badge color="emerald">
															<CheckBadgeIcon className="size-3.5" />
															En uso ahora
														</Badge>
													)}
													{tpl.is_default && <Badge color="blue">Base</Badge>}
												</div>
												<p className="truncate text-xs text-zinc-500">{tpl.subject}</p>
											</div>
										</div>
									</TableCell>
									<TableCell>
										<Badge color={STATUS_COLORS[tpl.status] || "zinc"}>{tpl.status_label}</Badge>
									</TableCell>
									<TableCell className="text-xs text-zinc-600 dark:text-zinc-300">
										{tpl.is_default ? (
											<span>Siempre (respaldo)</span>
										) : tpl.starts_at || tpl.ends_at ? (
											<div className="space-y-0.5">
												{tpl.starts_at && <div>Desde: {formatDate(tpl.starts_at)}</div>}
												{tpl.ends_at && <div>Hasta: {formatDate(tpl.ends_at)}</div>}
												{tpl.priority !== 0 && <div className="text-zinc-400">Prioridad: {tpl.priority}</div>}
											</div>
										) : (
											<span>Sin límite de fechas</span>
										)}
									</TableCell>
									<TableCell>
										<div className="flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-300">
											<span className="inline-flex items-center -space-x-1">
												<span
													className="size-3.5 rounded-full ring-1 ring-white"
													style={{ backgroundColor: tpl.accent_color }}
													title="Color acento"
												/>
												<span
													className="size-3.5 rounded-full ring-1 ring-white"
													style={{ backgroundColor: tpl.primary_color }}
													title="Color principal"
												/>
												<span
													className="size-3.5 rounded-full ring-1 ring-zinc-300"
													style={{ backgroundColor: tpl.background_color }}
													title="Fondo"
												/>
											</span>
											<span>{tpl.theme_label}</span>
										</div>
									</TableCell>
									<TableCell className="text-right">
										<div className="inline-flex flex-wrap items-center justify-end gap-1.5">
											<Button plain href={route("admin.blog.newsletter-emails.edit", tpl.id)} title="Editar">
												<PencilSquareIcon className="size-4" />
												Editar
											</Button>
											<Button
												plain
												type="button"
												title="Duplicar"
												onClick={() =>
													router.post(route("admin.blog.newsletter-emails.duplicate", tpl.id), {}, { preserveScroll: true })
												}
											>
												<DocumentDuplicateIcon className="size-4" />
											</Button>
											{!tpl.is_default && (
												<>
													<Button
														plain
														type="button"
														title="Marcar como plantilla base"
														onClick={() =>
															router.post(route("admin.blog.newsletter-emails.default", tpl.id), {}, { preserveScroll: true })
														}
													>
														<StarIcon className="size-4" />
													</Button>
													<Button
														plain
														type="button"
														title={tpl.is_active ? "Desactivar" : "Activar"}
														onClick={() =>
															router.patch(route("admin.blog.newsletter-emails.toggle", tpl.id), {}, { preserveScroll: true })
														}
													>
														<PowerIcon className="size-4" />
													</Button>
												</>
											)}
											<Button plain type="button" title="Eliminar" onClick={() => setDeleting(tpl)}>
												<TrashIcon className="size-4 text-rose-600" />
											</Button>
										</div>
									</TableCell>
								</TableRow>
							))}
						</TableBody>
					</Table>
				</div>
			)}

			<DeleteConfirmationModal
				isOpen={Boolean(deleting)}
				close={() => setDeleting(null)}
				destroy={confirmDelete}
				processing={processing}
				title="Eliminar plantilla de correo"
				description={
					deleting
						? 'Se eliminará la plantilla "' +
						  deleting.name +
						  '". Si no queda ninguna plantilla activa ni base, el sistema usará la plantilla predeterminada.'
						: ""
				}
			/>
		</AdminLayout>
	);
}
