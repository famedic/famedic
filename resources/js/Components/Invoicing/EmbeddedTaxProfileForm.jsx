import { usePage } from "@inertiajs/react";
import TaxProfileForm from "@/Pages/TaxProfiles/TaxProfileForm";

/**
 * Alta / actualización de perfil fiscal sin salir de la pantalla actual.
 * En móvil el Dialog de Catalyst se muestra como hoja inferior; en escritorio, como diálogo.
 */
export default function EmbeddedTaxProfileForm({
	open,
	taxProfile = null,
	requireCertificate = false,
	onClose,
	onSaved,
}) {
	const { taxRegimes } = usePage().props;
	const isUpdate = Boolean(taxProfile);

	return (
		<TaxProfileForm
			isOpen={open}
			embedded
			requireCertificate={requireCertificate}
			taxProfile={taxProfile}
			taxRegimes={taxRegimes}
			onClose={onClose}
			onCreated={onSaved}
			dialogTitle={
				isUpdate ? "Actualiza tu perfil fiscal" : "Agrega un perfil fiscal"
			}
			successMessage={
				isUpdate
					? "Perfil fiscal actualizado."
					: "Perfil fiscal guardado. Ya lo seleccionamos para tu factura."
			}
		/>
	);
}
