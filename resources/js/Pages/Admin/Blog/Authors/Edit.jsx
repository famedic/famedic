import { useForm } from "@inertiajs/react";
import { ArrowLeftIcon, ArrowTopRightOnSquareIcon } from "@heroicons/react/16/solid";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading, Subheading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import { Textarea } from "@/Components/Catalyst/textarea";
import { Checkbox, CheckboxField } from "@/Components/Catalyst/checkbox";
import { Label, Description } from "@/Components/Catalyst/fieldset";
import MediaField from "../Components/MediaField";
import BlogTabs from "../Components/BlogTabs";
import AuthorBioAssistant from "../Components/AuthorBioAssistant";

export default function Edit(props) {
	const { profile } = props;

	return (
		<AdminLayout title={profile ? `Perfil: ${profile.display_name}` : "Nuevo perfil de autor"}>
			<ProfileForm key={profile?.id ?? "new"} {...props} />
		</AdminLayout>
	);
}

function ProfileForm({ profile, canManage, mediaConfig, administrators, aiAvailable }) {
	const isNew = !profile;
	const form = useForm({
		display_name: profile?.display_name ?? "",
		slug: profile?.slug ?? "",
		headline: profile?.headline ?? "",
		bio: profile?.bio ?? "",
		photo_media_id: profile?.photo_media_id ?? null,
		photo_media: profile?.photo_media ?? null,
		photo_alt: profile?.photo_alt ?? "",
		is_active: profile?.is_active ?? true,
		administrator_id: profile?.administrator_id ?? "",
	});
	const { data, setData, errors, processing } = form;

	const submit = (e) => {
		e.preventDefault();
		form.transform(({ photo_media, ...rest }) => {
			const payload = { ...rest, administrator_id: rest.administrator_id || null };
			if (!canManage) {
				delete payload.slug;
				delete payload.is_active;
				delete payload.administrator_id;
			}
			return payload;
		});
		isNew
			? form.post(route("admin.blog.authors.store"))
			: form.put(route("admin.blog.authors.update", profile.id), { preserveScroll: true });
	};

	return (
		<form onSubmit={submit} className="space-y-6">
			<div className="space-y-1">
				{canManage && (
					<Button plain href={route("admin.blog.authors.index")}>
						<ArrowLeftIcon />
						Escritores
					</Button>
				)}
				<Heading>{isNew ? "Nuevo perfil de autor" : profile.is_own ? "Mi perfil público" : "Perfil de autor"}</Heading>
				<Text>Esta información es pública: aparece en tus artículos. No incluyas correo, teléfono ni otros datos privados.</Text>
			</div>

			{!canManage && <BlogTabs current="profile" capabilities={{ manageAll: false }} />}

			<div className="grid max-w-4xl gap-8 lg:grid-cols-[minmax(0,1fr)_18rem]">
				<div className="space-y-4">
					<div className="space-y-1">
						<label htmlFor="display-name" className="block text-sm font-medium">Nombre público</label>
						<Input id="display-name" value={data.display_name} maxLength={120} invalid={Boolean(errors.display_name)} onChange={(e) => setData("display_name", e.target.value)} />
						{errors.display_name && <p className="text-sm text-red-600">{errors.display_name}</p>}
					</div>
					<div className="space-y-1">
						<label htmlFor="headline" className="block text-sm font-medium">Cargo o especialidad (opcional)</label>
						<Input id="headline" value={data.headline} maxLength={160} onChange={(e) => setData("headline", e.target.value)} />
						{errors.headline && <p className="text-sm text-red-600">{errors.headline}</p>}
					</div>
					<div className="space-y-1">
						<label htmlFor="bio" className="block text-sm font-medium">Biografía breve</label>
						<Textarea id="bio" rows={4} maxLength={1000} value={data.bio} onChange={(e) => setData("bio", e.target.value)} />
						<p className="text-xs text-zinc-500">{data.bio.length}/1000</p>
						<AuthorBioAssistant
							authorId={profile?.id ?? null}
							displayName={data.display_name}
							headline={data.headline}
							bio={data.bio}
							aiAvailable={aiAvailable}
							onApply={(bio) => setData("bio", bio)}
						/>
						{errors.bio && <p className="text-sm text-red-600">{errors.bio}</p>}
					</div>

					{canManage && (
						<section className="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-white/10">
							<Subheading>Administración</Subheading>
							<div className="space-y-1">
								<label htmlFor="author-slug" className="block text-sm font-medium">Slug</label>
								<Input id="author-slug" value={data.slug} invalid={Boolean(errors.slug)} placeholder="Se genera a partir del nombre" onChange={(e) => setData("slug", e.target.value)} />
								{errors.slug && <p className="text-sm text-red-600">{errors.slug}</p>}
							</div>
							<div className="space-y-1">
								<label htmlFor="administrator" className="block text-sm font-medium">Cuenta vinculada</label>
								<Select id="administrator" value={data.administrator_id ?? ""} invalid={Boolean(errors.administrator_id)} onChange={(e) => setData("administrator_id", e.target.value ? Number(e.target.value) : "")}>
									<option value="">Sin cuenta (perfil editorial)</option>
									{administrators.map((option) => (
										<option key={option.value} value={option.value}>{option.label}</option>
									))}
								</Select>
								<p className="text-xs text-zinc-500">La cuenta vinculada puede editar este perfil y escribir artículos con él. Sólo se listan cuentas con acceso al blog.</p>
								{errors.administrator_id && <p className="text-sm text-red-600">{errors.administrator_id}</p>}
							</div>
							<CheckboxField>
								<Checkbox checked={data.is_active} onChange={(checked) => setData("is_active", checked)} />
								<Label>Perfil activo</Label>
								<Description>Si está inactivo, sus artículos siguen publicados pero sin enlace al perfil.</Description>
							</CheckboxField>
						</section>
					)}

					<div className="flex flex-wrap items-center gap-3">
						<Button type="submit" color="famedic" disabled={processing}>Guardar perfil</Button>
						{profile?.public_url && (
							<a href={profile.public_url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-sm text-famedic-light underline">
								Ver perfil público <ArrowTopRightOnSquareIcon className="size-3.5" />
							</a>
						)}
					</div>
				</div>

				<aside className="space-y-3">
					<MediaField
						kind="image"
						label="Foto del escritor"
						crop={{ aspect: "1:1", maxSize: 800, avatar: true }}
						media={data.photo_media}
						config={mediaConfig}
						error={errors.photo_media_id}
						onChange={(media) => setData((current) => ({ ...current, photo_media: media, photo_media_id: media?.id ?? null }))}
					/>
					<div className="space-y-1">
						<label htmlFor="photo-alt" className="block text-sm font-medium">Texto alternativo de la foto</label>
						<Input id="photo-alt" value={data.photo_alt} onChange={(e) => setData("photo_alt", e.target.value)} placeholder={data.display_name} />
					</div>
				</aside>
			</div>
		</form>
	);
}
