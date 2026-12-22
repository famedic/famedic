import { useState } from "react";
import { useForm } from "@inertiajs/react";
import { PlusIcon, PencilSquareIcon, TrashIcon } from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Select } from "@/Components/Catalyst/select";
import { Dialog, DialogActions, DialogBody, DialogDescription, DialogTitle } from "@/Components/Catalyst/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/Components/Catalyst/table";
import EmptyListCard from "@/Components/EmptyListCard";
import BlogTabs from "../Components/BlogTabs";

export default function Index({ profiles, reassignOptions }) {
	const [deleting, setDeleting] = useState(null);

	return (
		<AdminLayout title="Educación en Salud · Escritores">
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div>
					<Heading>Escritores</Heading>
					<Text>
						Perfiles públicos de autor. Para dar acceso a una persona, asígnale el rol <strong>Escritor</strong> en Personal y permisos → Administradores.
					</Text>
				</div>
				<Button color="famedic" href={route("admin.blog.authors.create")}>
					<PlusIcon />
					Nuevo perfil
				</Button>
			</div>

			<BlogTabs current="authors" capabilities={{ manageAll: true }} />

			{profiles.length === 0 ? (
				<EmptyListCard heading="Aún no hay perfiles" message="Se crean automáticamente cuando un escritor entra al blog, o puedes crearlos aquí." />
			) : (
				<Table striped>
					<TableHead>
						<TableRow>
							<TableHeader>Perfil público</TableHeader>
							<TableHeader>Cuenta vinculada</TableHeader>
							<TableHeader>Estado</TableHeader>
							<TableHeader>Artículos</TableHeader>
							<TableHeader className="text-right">Acciones</TableHeader>
						</TableRow>
					</TableHead>
					<TableBody>
						{profiles.map((profile) => (
							<TableRow key={profile.id}>
								<TableCell>
									<span className="block font-medium">{profile.display_name}</span>
									{profile.headline && <span className="block text-xs text-zinc-500">{profile.headline}</span>}
								</TableCell>
								<TableCell>{profile.account || "—"}</TableCell>
								<TableCell>
									<Badge color={profile.is_active ? "lime" : "zinc"}>{profile.is_active ? "Activo" : "Inactivo"}</Badge>
								</TableCell>
								<TableCell>
									{profile.published_articles_count} publicados · {profile.articles_count} en total
								</TableCell>
								<TableCell>
									<div className="flex justify-end gap-1">
										<Button plain href={profile.edit_url} aria-label={`Editar ${profile.display_name}`}>
											<PencilSquareIcon />
											Editar
										</Button>
										<Button plain onClick={() => setDeleting(profile)} aria-label={`Eliminar ${profile.display_name}`}>
											<TrashIcon className="!text-red-600" />
										</Button>
									</div>
								</TableCell>
							</TableRow>
						))}
					</TableBody>
				</Table>
			)}

			{deleting && (
				<DeleteProfileDialog
					profile={deleting}
					options={reassignOptions.filter((o) => o.value !== deleting.id)}
					onClose={() => setDeleting(null)}
				/>
			)}
		</AdminLayout>
	);
}

function DeleteProfileDialog({ profile, options, onClose }) {
	const { data, setData, delete: destroy, processing, errors } = useForm({ reassign_to: "" });
	const hasArticles = profile.articles_count > 0;

	return (
		<Dialog open onClose={onClose}>
			<form
				onSubmit={(e) => {
					e.preventDefault();
					destroy(route("admin.blog.authors.destroy", profile.id), { preserveScroll: true, onSuccess: onClose });
				}}
			>
				<DialogTitle>Eliminar perfil “{profile.display_name}”</DialogTitle>
				<DialogDescription>
					{hasArticles
						? `Tiene ${profile.articles_count} artículo(s). Puedes desactivarlo en lugar de eliminarlo, o reasignar sus artículos a otro autor.`
						: "El perfil no tiene artículos y se eliminará de forma permanente. La cuenta de administrador no se modifica."}
				</DialogDescription>
				{hasArticles && (
					<DialogBody className="space-y-1">
						<label htmlFor="reassign-author" className="block text-sm font-medium">Reasignar artículos a</label>
						<Select id="reassign-author" value={data.reassign_to} invalid={Boolean(errors.reassign_to)} onChange={(e) => setData("reassign_to", e.target.value)}>
							<option value="">Selecciona un autor…</option>
							{options.map((option) => (
								<option key={option.value} value={option.value}>{option.label}</option>
							))}
						</Select>
						{errors.reassign_to && <p className="text-sm text-red-600">{errors.reassign_to}</p>}
					</DialogBody>
				)}
				<DialogActions>
					<Button plain type="button" onClick={onClose}>Cancelar</Button>
					<Button type="submit" color="red" disabled={processing || (hasArticles && !data.reassign_to)}>
						{hasArticles ? "Reasignar y eliminar" : "Eliminar"}
					</Button>
				</DialogActions>
			</form>
		</Dialog>
	);
}
