import { useMemo, useState } from "react";
import { router, useForm } from "@inertiajs/react";
import clsx from "clsx";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import {
	Description,
	ErrorMessage,
	Field,
	Label,
} from "@/Components/Catalyst/fieldset";
import {
	Listbox,
	ListboxDescription,
	ListboxLabel,
	ListboxOption,
} from "@/Components/Catalyst/listbox";
import { Text } from "@/Components/Catalyst/text";
import {
	ArrowPathIcon,
	CalendarDaysIcon,
	CheckCircleIcon,
	DocumentTextIcon,
	PlusIcon,
} from "@heroicons/react/24/outline";
import { getDefaultTaxProfileId } from "@/lib/taxProfileSelection";
import {
	buildCfdiOptions,
	buildUnavailableCfdiOptions,
	formatDaysLeft,
	pickDefaultCfdiUse,
} from "@/lib/cfdiUses";
import EmbeddedTaxProfileForm from "@/Components/Invoicing/EmbeddedTaxProfileForm";
import TaxProfileUpdateNotice from "@/Components/Invoicing/TaxProfileUpdateNotice";
import CfdiUseCombobox from "@/Components/Invoicing/CfdiUseCombobox";

const STEP_LABELS = ["Perfil fiscal", "Uso de CFDI", "Enviar"];

/** Fecha límite y días restantes, en una sola línea legible. */
export function InvoiceDeadline({ deadlineLabel, daysLeft, className }) {
	if (!deadlineLabel && !daysLeft) return null;

	const urgent = Number(daysLeft) > 0 && Number(daysLeft) <= 3;

	return (
		<div
			className={clsx(
				"flex items-start gap-2 rounded-xl px-3 py-2.5 text-sm",
				urgent
					? "bg-amber-50 text-amber-900 dark:bg-amber-950/30 dark:text-amber-100"
					: "bg-zinc-50 text-zinc-700 dark:bg-slate-900/60 dark:text-slate-300",
				className,
			)}
		>
			<CalendarDaysIcon className="mt-0.5 size-4 shrink-0" />
			<span>
				{deadlineLabel ? (
					<>
						Puedes solicitarla hasta el{" "}
						<strong className="font-semibold">{deadlineLabel}</strong>
					</>
				) : (
					"Solicítala antes de que termine el plazo"
				)}
				{daysLeft ? ` · ${formatDaysLeft(daysLeft).toLowerCase()}` : ""}
			</span>
		</div>
	);
}

function StepIndicator({ active }) {
	return (
		<ol className="flex items-center gap-2 text-xs" aria-label="Pasos">
			{STEP_LABELS.map((label, index) => {
				const step = index + 1;
				const done = step < active;
				const current = step === active;
				return (
					<li key={label} className="flex min-w-0 flex-1 items-center gap-2">
						<span
							className={clsx(
								"flex size-6 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold",
								done &&
									"bg-famedic-dark text-white dark:bg-famedic-lime dark:text-famedic-darker",
								current &&
									"bg-famedic-lime text-famedic-darker ring-2 ring-famedic-lime/40",
								!done &&
									!current &&
									"bg-zinc-100 text-zinc-500 dark:bg-slate-800 dark:text-slate-400",
							)}
						>
							{done ? "✓" : step}
						</span>
						<span
							className={clsx(
								"truncate",
								current
									? "font-semibold text-zinc-900 dark:text-white"
									: "text-zinc-500 dark:text-slate-400",
							)}
						>
							{label}
						</span>
					</li>
				);
			})}
		</ol>
	);
}

function EmptyTaxProfiles({ onAdd }) {
	return (
		<div className="rounded-2xl border border-dashed border-zinc-300 p-5 text-center dark:border-slate-700">
			<div className="mx-auto flex size-11 items-center justify-center rounded-full bg-famedic-lime/20">
				<DocumentTextIcon className="size-6 text-famedic-dark dark:text-famedic-lime" />
			</div>
			<p className="mt-3 text-base font-semibold text-zinc-900 dark:text-white">
				Agrega tus datos fiscales
			</p>
			<Text className="mx-auto mt-1 max-w-sm text-sm">
				Solo necesitas tu Constancia de Situación Fiscal en PDF. Leemos tus
				datos y tú solo los revisas. Lo harás una sola vez.
			</Text>
			<Button
				type="button"
				className="mt-4 w-full sm:w-auto"
				onClick={onAdd}
				dusk="addTaxProfileInline"
			>
				<PlusIcon />
				Agregar perfil fiscal
			</Button>
		</div>
	);
}

/**
 * Formulario único para solicitar factura (laboratorio y farmacia).
 *
 * - Alta de perfil fiscal en hoja inferior / diálogo sin salir del pedido.
 * - Uso de CFDI filtrado por el régimen del perfil, con sugeridos (D01, G03).
 * - CTA fijo al fondo en móvil (stickyMobile).
 */
export default function InvoiceRequestForm({
	storeUrl,
	taxProfiles = [],
	cfdiCatalog,
	initialProfileId = null,
	initialCfdiUse = null,
	deadlineLabel = null,
	daysLeft = null,
	submitLabel = "Solicitar factura",
	stickyMobile = false,
	onSuccess,
}) {
	const firstId =
		initialProfileId ??
		getDefaultTaxProfileId(taxProfiles) ??
		(taxProfiles.length === 1 ? taxProfiles[0].id : null);
	const firstProfile = taxProfiles.find(
		(profile) => String(profile.id) === String(firstId),
	);

	const { data, setData, post, processing, errors, clearErrors } = useForm({
		tax_profile: firstId,
		cfdi_use:
			initialCfdiUse || pickDefaultCfdiUse(cfdiCatalog, firstProfile),
	});
	const [creating, setCreating] = useState(false);
	const [notice, setNotice] = useState(null);

	const selectedProfile = taxProfiles.find(
		(profile) => String(profile.id) === String(data.tax_profile),
	);
	const needsUpdate = selectedProfile?.needs_update === true;
	// La solicitud copia la constancia del perfil; si el archivo no está
	// disponible, pedimos subirla antes de enviar (el backend también lo valida).
	const missingCertificate =
		Boolean(selectedProfile) &&
		!needsUpdate &&
		selectedProfile?.missing_certificate === true;
	const profileBlocked = needsUpdate || missingCertificate;
	const cfdiOptions = useMemo(
		() => buildCfdiOptions(cfdiCatalog, selectedProfile?.tax_regime),
		[cfdiCatalog, selectedProfile?.tax_regime],
	);
	// Catálogo completo (sin CP01/CN01): los usos no habituales para el régimen
	// se muestran debajo, en un grupo aparte, y también se pueden elegir.
	const unavailableCfdiOptions = useMemo(
		() =>
			selectedProfile
				? buildUnavailableCfdiOptions(
						cfdiCatalog,
						selectedProfile.tax_regime,
					)
				: [],
		[cfdiCatalog, selectedProfile],
	);
	const regimeLabel = selectedProfile
		? selectedProfile.formatted_tax_regime || selectedProfile.tax_regime
		: null;
	const unavailableLabel = regimeLabel
		? "Otros usos del catálogo (no habituales para régimen " + regimeLabel + ")"
		: "Otros usos del catálogo";
	const selectedCfdi = [...cfdiOptions, ...unavailableCfdiOptions].find(
		(o) => o.value === data.cfdi_use,
	);

	const activeStep =
		!selectedProfile || profileBlocked ? 1 : !selectedCfdi ? 2 : 3;
	const canSubmit = Boolean(selectedProfile && selectedCfdi && !profileBlocked);

	const selectProfile = (id, list = taxProfiles, fallbackProfile = null) => {
		const profile =
			list.find((p) => String(p.id) === String(id)) || fallbackProfile;
		setData({
			tax_profile: id,
			cfdi_use: pickDefaultCfdiUse(cfdiCatalog, profile),
		});
		clearErrors();
	};

	const handleProfileSaved = (profile) => {
		setCreating(false);
		router.reload({
			only: ["taxProfiles"],
			preserveScroll: true,
			onSuccess: (page) => {
				const list = page?.props?.taxProfiles || [];
				if (profile?.id) {
					selectProfile(profile.id, list, profile);
					setNotice("Perfil fiscal guardado y seleccionado.");
				}
			},
		});
	};

	const submit = (event) => {
		// Los formularios en diálogo (alta de perfil) se renderizan en portal,
		// pero su evento submit burbujea por el árbol de React: lo ignoramos.
		if (event.target !== event.currentTarget) return;
		event.preventDefault();
		if (processing || !canSubmit) return;
		post(storeUrl, {
			preserveScroll: true,
			onSuccess: () => onSuccess?.(),
		});
	};

	if (taxProfiles.length === 0) {
		return (
			<div className="space-y-4">
				<InvoiceDeadline deadlineLabel={deadlineLabel} daysLeft={daysLeft} />
				<EmptyTaxProfiles onAdd={() => setCreating(true)} />
				<EmbeddedTaxProfileForm
					open={creating}
					onClose={() => setCreating(false)}
					onSaved={handleProfileSaved}
				/>
			</div>
		);
	}

	return (
		<form onSubmit={submit} className="space-y-5" noValidate>
			<InvoiceDeadline deadlineLabel={deadlineLabel} daysLeft={daysLeft} />
			<StepIndicator active={activeStep} />

			{notice && (
				<p className="flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200">
					<CheckCircleIcon className="size-5 shrink-0" />
					{notice}
				</p>
			)}

			<Field>
				<div className="flex items-center justify-between gap-2">
					<Label>Perfil fiscal</Label>
					<button
						type="button"
						onClick={() => setCreating(true)}
						className="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-famedic-dark underline-offset-4 hover:underline sm:min-h-0 dark:text-famedic-lime"
					>
						<PlusIcon className="size-4" />
						Agregar otro
					</button>
				</div>
				<Listbox
					invalid={!!errors.tax_profile}
					placeholder="Selecciona un perfil fiscal"
					value={data.tax_profile}
					onChange={(value) => {
						setNotice(null);
						selectProfile(value);
					}}
					disabled={processing}
				>
					{taxProfiles.map((profile) => (
						<ListboxOption key={profile.id} value={profile.id}>
							<ListboxLabel className="min-w-0">
								{profile.name}
							</ListboxLabel>
							<ListboxDescription className="shrink-0">
								{profile.rfc}
								{profile.needs_update
										? " · Requiere actualización"
										: profile.missing_certificate
											? " · Falta constancia"
											: ""}
							</ListboxDescription>
						</ListboxOption>
					))}
				</Listbox>
				{selectedProfile && !needsUpdate && (
					<Description>
						{selectedProfile.formatted_tax_regime ||
							selectedProfile.tax_regime}{" "}
						· CP {selectedProfile.zipcode}
					</Description>
				)}
				{errors.tax_profile && <ErrorMessage>{errors.tax_profile}</ErrorMessage>}
			</Field>

			{profileBlocked && (
				<TaxProfileUpdateNotice
					taxProfile={selectedProfile}
					message={
						needsUpdate
							? "Este perfil necesita tu constancia fiscal vigente. Actualízalo aquí mismo y continúa con tu factura."
							: "No encontramos la Constancia de Situación Fiscal de este perfil. Súbela aquí mismo y continúa con tu factura."
					}
					onUpdated={(profile, page) =>
						selectProfile(
							profile?.id ?? selectedProfile.id,
							page?.props?.taxProfiles || taxProfiles,
							profile,
						)
					}
				/>
			)}

			<Field>
				<Label>Uso de CFDI</Label>
				<CfdiUseCombobox
					invalid={!!errors.cfdi_use}
					placeholder="Selecciona un uso de CFDI"
					value={data.cfdi_use}
					onChange={(value) => setData("cfdi_use", value)}
					disabled={processing || !selectedProfile || profileBlocked}
					options={cfdiOptions}
					unavailableOptions={unavailableCfdiOptions}
					unavailableLabel={unavailableLabel}
				/>
				<Description>
					Para estudios y medicamentos lo más común es D01 (gastos
					médicos) o G03 (gastos en general). Puedes elegir otros usos
					del catálogo; si no son habituales para tu régimen,
					verifica con tu contador.
				</Description>
				{errors.cfdi_use && <ErrorMessage>{errors.cfdi_use}</ErrorMessage>}
			</Field>

			<div
				className={clsx(
					stickyMobile &&
						"max-sm:sticky max-sm:bottom-0 max-sm:z-20 max-sm:-mx-4 max-sm:border-t max-sm:border-zinc-200 max-sm:bg-white/95 max-sm:px-4 max-sm:pb-[max(0.75rem,env(safe-area-inset-bottom))] max-sm:pt-3 max-sm:backdrop-blur dark:max-sm:border-slate-800 dark:max-sm:bg-slate-950/95",
				)}
			>
				<Button
					type="submit"
					disabled={processing || !canSubmit}
					className="w-full sm:w-auto"
					dusk="submitInvoiceRequest"
				>
					{submitLabel}
					{processing && <ArrowPathIcon className="ml-2 size-4 animate-spin" />}
				</Button>
				{!canSubmit && !processing && (
					<p className="mt-2 text-center text-xs text-zinc-500 sm:text-left dark:text-slate-400">
						{profileBlocked
							? "Sube la constancia del perfil fiscal para continuar."
							: !selectedProfile
								? "Selecciona un perfil fiscal para continuar."
								: "Elige el uso de CFDI para continuar."}
					</p>
				)}
			</div>

			<EmbeddedTaxProfileForm
				open={creating}
				onClose={() => setCreating(false)}
				onSaved={handleProfileSaved}
			/>
		</form>
	);
}
