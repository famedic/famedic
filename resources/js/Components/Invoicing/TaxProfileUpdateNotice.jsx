import { useState } from "react";
import { router } from "@inertiajs/react";
import { Button } from "@/Components/Catalyst/button";
import { Text } from "@/Components/Catalyst/text";
import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";
import EmbeddedTaxProfileForm from "@/Components/Invoicing/EmbeddedTaxProfileForm";

/**
 * Aviso para perfiles "Requiere actualización" con acción directa:
 * abre la actualización (nueva constancia) sin salir del pedido.
 */
export default function TaxProfileUpdateNotice({
	taxProfile,
	message = "Este perfil necesita tu constancia fiscal vigente antes de poder facturar.",
	onUpdated,
	compact = false,
}) {
	const [open, setOpen] = useState(false);

	if (!taxProfile) return null;

	const handleSaved = (profile) => {
		setOpen(false);
		router.reload({
			only: ["taxProfiles"],
			preserveScroll: true,
			onSuccess: (page) => onUpdated?.(profile, page),
		});
	};

	return (
		<div
			className={`rounded-xl border border-amber-200 bg-amber-50 dark:border-amber-900/70 dark:bg-amber-950/30 ${compact ? "p-3" : "p-4"}`}
		>
			<div className="flex items-start gap-3">
				<ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0 text-amber-700 dark:text-amber-300" />
				<div className="min-w-0 flex-1 space-y-3">
					<Text className="text-sm font-medium text-amber-900 dark:text-amber-100">
						{message}
					</Text>
					<Button
						type="button"
						outline
						className="w-full sm:w-auto"
						onClick={() => setOpen(true)}
					>
						Actualizar con nueva constancia
					</Button>
				</div>
			</div>

			<EmbeddedTaxProfileForm
				open={open}
				taxProfile={taxProfile}
				requireCertificate
				onClose={() => setOpen(false)}
				onSaved={handleSaved}
			/>
		</div>
	);
}
