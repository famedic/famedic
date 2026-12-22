import { useState } from "react";
import { useForm } from "@inertiajs/react";
import { PlusIcon, PencilSquareIcon, TrashIcon } from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import { Textarea } from "@/Components/Catalyst/textarea";
import { Checkbox, CheckboxField } from "@/Components/Catalyst/checkbox";
import { Label, Description } from "@/Components/Catalyst/fieldset";
import { Dialog, DialogActions, DialogBody, DialogDescription, DialogTitle } from "@/Components/Catalyst/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/Components/Catalyst/table";
import EmptyListCard from "@/Components/EmptyListCard";
import BlogTabs from "../Components/BlogTabs";
import HealthIcon, { topicColor } from "@/Components/HealthEducation/HealthIcon";
import { slugify } from "../Components/utils";

export default function Index({ categories, capabilities, iconOptions = [], colorOptions = [] }) {
	const [editing, setEditing] = useState(null); // null | "new" | category
	const [deleting, setDeleting] = useState(null);

	return (
		<AdminLayout title="Educación en Salud · Temas">
			<div className="flex flex-wrap items-end justify-between gap-4">
				<div>
					<Heading>Temas / Categorías</Heading>
					<Text>Los temas aparecen en “Explora por temas”. Los inactivos no se muestran en el sitio; sus artículos siguen visibles sin enlace a la categoría.</Text>
				</div>
				{capabilities.create && (
					<Button color="famedic" onClick={() => setEditing("new")}>
						<PlusIcon />
						Nuevo tema
					</Button>
				)}
			</div>

			<BlogTabs current="categories" capabilities={{ manageAll: capabilities.delete }} />

			{categories.length === 0 ? (
				<EmptyListCard heading="Aún no hay categorías" message="Crea una categoría para clasificar los artículos." />
			) : (
				<Table striped>
					<TableHead>
						<TableRow>
							<TableHeader>Nombre</TableHeader>
							<TableHeader>Estado</TableHeader>
							<TableHeader>Artículos</TableHeader>
							<TableHeader className="text-right">Acciones</TableHeader>
						</TableRow>
					</TableHead>
					<TableBody>
						{categories.map((category) => (
							<TableRow key={category.id}>
								<TableCell>
									<div className="flex items-center gap-3">
										<span className={"flex size-9 items-center justify-center rounded-lg " + topicColor(category.color).soft}>
											<HealthIcon name={category.icon} className={"size-5 " + topicColor(category.color).icon} />
										</span>
										<div>
											<span className={"inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold " + topicColor(category.color).pill}>{category.name}</span>
											<span className="block text-xs text-zinc-500">/educacion-en-salud/categoria/{category.slug} · orden {category.sort_order}</span>
										</div>
									</div>
								</TableCell>
								<TableCell>
									<Badge color={category.is_active ? "lime" : "zinc"}>{category.is_active ? "Activa" : "Inactiva"}</Badge>
								</TableCell>
								<TableCell>
									{category.published_articles_count} publicados · {category.articles_count} en total
								</TableCell>
								<TableCell>
									<div className="flex justify-end gap-1">
										{capabilities.create && (
											<Button plain onClick={() => setEditing(category)} aria-label={`Editar ${category.name}`}>
												<PencilSquareIcon />
												Editar
											</Button>
										)}
										{capabilities.delete && (
											<Button plain onClick={() => setDeleting(category)} aria-label={`Eliminar ${category.name}`}>
												<TrashIcon className="!text-red-600" />
											</Button>
										)}
									</div>
								</TableCell>
							</TableRow>
						))}
					</TableBody>
				</Table>
			)}

			{editing && <CategoryDialog category={editing === "new" ? null : editing} onClose={() => setEditing(null)} iconOptions={iconOptions} colorOptions={colorOptions} />}
			{deleting && (
				<DeleteCategoryDialog
					category={deleting}
					options={categories.filter((c) => c.id !== deleting.id)}
					onClose={() => setDeleting(null)}
				/>
			)}
		</AdminLayout>
	);
}

function CategoryDialog({ category, onClose, iconOptions, colorOptions }) {
	const [slugTouched, setSlugTouched] = useState(Boolean(category));
	const { data, setData, post, put, processing, errors } = useForm({
		name: category?.name ?? "",
		slug: category?.slug ?? "",
		description: category?.description ?? "",
		is_active: category?.is_active ?? true,
		icon: category?.icon ?? "heart-pulse",
		color: category?.color ?? "blue",
		sort_order: category?.sort_order ?? 0,
	});

	const submit = (e) => {
		e.preventDefault();
		const options = { preserveScroll: true, onSuccess: onClose };
		category ? put(route("admin.blog.categories.update", category.id), options) : post(route("admin.blog.categories.store"), options);
	};

	return (
		<Dialog open onClose={onClose}>
			<form onSubmit={submit}>
				<DialogTitle>{category ? "Editar tema" : "Nuevo tema"}</DialogTitle>
				<DialogBody className="space-y-4">
					<div className="space-y-1">
						<label htmlFor="category-name" className="block text-sm font-medium">Nombre</label>
						<Input
							id="category-name"
							value={data.name}
							invalid={Boolean(errors.name)}
							onChange={(e) =>
								setData((current) => ({ ...current, name: e.target.value, slug: slugTouched ? current.slug : slugify(e.target.value) }))
							}
						/>
						{errors.name && <p className="text-sm text-red-600">{errors.name}</p>}
					</div>
					<div className="space-y-1">
						<label htmlFor="category-slug" className="block text-sm font-medium">Slug</label>
						<Input
							id="category-slug"
							value={data.slug}
							invalid={Boolean(errors.slug)}
							onChange={(e) => {
								setSlugTouched(true);
								setData("slug", e.target.value);
							}}
						/>
						{category?.is_active && <p className="text-xs text-zinc-500">Si cambias el slug, la URL anterior redirigirá (301) a la nueva.</p>}
						{errors.slug && <p className="text-sm text-red-600">{errors.slug}</p>}
					</div>
					<div className="space-y-1">
						<label htmlFor="category-description" className="block text-sm font-medium">Descripción</label>
						<Textarea id="category-description" rows={3} maxLength={500} value={data.description} onChange={(e) => setData("description", e.target.value)} />
						{errors.description && <p className="text-sm text-red-600">{errors.description}</p>}
					</div>
					<div className="grid gap-3 sm:grid-cols-3">
						<div className="space-y-1">
							<label htmlFor="category-icon" className="block text-sm font-medium">Icono</label>
							<div className="flex items-center gap-2">
								<HealthIcon name={data.icon} className={"size-6 shrink-0 " + topicColor(data.color).icon} />
								<Select id="category-icon" value={data.icon} onChange={(e) => setData("icon", e.target.value)}>
									{iconOptions.map((o) => (
										<option key={o.value} value={o.value}>{o.label}</option>
									))}
								</Select>
							</div>
							{errors.icon && <p className="text-sm text-red-600">{errors.icon}</p>}
						</div>
						<div className="space-y-1">
							<label htmlFor="category-color" className="block text-sm font-medium">Color</label>
							<Select id="category-color" value={data.color} onChange={(e) => setData("color", e.target.value)}>
								{colorOptions.map((o) => (
									<option key={o.value} value={o.value}>{o.label}</option>
								))}
							</Select>
							<span className={"inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold " + topicColor(data.color).pill}>{data.name || "Vista previa"}</span>
						</div>
						<div className="space-y-1">
							<label htmlFor="category-order" className="block text-sm font-medium">Orden</label>
							<Input id="category-order" type="number" min={0} max={1000} value={data.sort_order} onChange={(e) => setData("sort_order", e.target.value === "" ? 0 : Number(e.target.value))} />
						</div>
					</div>
					<CheckboxField>
						<Checkbox checked={data.is_active} onChange={(checked) => setData("is_active", checked)} />
						<Label>Activa</Label>
						<Description>Las categorías inactivas no aparecen en el sitio ni se pueden asignar a nuevos artículos.</Description>
					</CheckboxField>
				</DialogBody>
				<DialogActions>
					<Button plain type="button" onClick={onClose}>Cancelar</Button>
					<Button type="submit" color="famedic" disabled={processing}>Guardar</Button>
				</DialogActions>
			</form>
		</Dialog>
	);
}

function DeleteCategoryDialog({ category, options, onClose }) {
	const { data, setData, delete: destroy, processing, errors } = useForm({ reassign_to: "" });
	const hasArticles = category.articles_count > 0;

	const submit = (e) => {
		e.preventDefault();
		destroy(route("admin.blog.categories.destroy", category.id), { preserveScroll: true, onSuccess: onClose });
	};

	return (
		<Dialog open onClose={onClose}>
			<form onSubmit={submit}>
				<DialogTitle>Eliminar “{category.name}”</DialogTitle>
				<DialogDescription>
					{hasArticles
						? `Tiene ${category.articles_count} artículo(s). Puedes desactivarla en lugar de eliminarla, o reasignar sus artículos a otra categoría.`
						: "Esta categoría no tiene artículos y se eliminará de forma permanente."}
				</DialogDescription>
				{hasArticles && (
					<DialogBody className="space-y-1">
						<label htmlFor="reassign-category" className="block text-sm font-medium">Reasignar artículos a</label>
						<Select id="reassign-category" value={data.reassign_to} invalid={Boolean(errors.reassign_to)} onChange={(e) => setData("reassign_to", e.target.value)}>
							<option value="">Selecciona una categoría…</option>
							{options.map((option) => (
								<option key={option.id} value={option.id}>
									{option.name}
									{option.is_active ? "" : " (inactiva)"}
								</option>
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
