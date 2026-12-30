import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";
import { Text } from "@/Components/Catalyst/text";
import { usePage } from "@inertiajs/react";

export default function EfevooPayMaintenanceNotice({ className = "" }) {
	const {
		efevooPayEnabled = true,
		efevooPayMaintenanceMessage = "Los pagos con tarjeta no están disponibles temporalmente. Intenta más tarde o usa otro método de pago.",
	} = usePage().props;

	if (efevooPayEnabled !== false) {
		return null;
	}

	return (
		<div
			className={`rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 dark:border-amber-800 dark:bg-amber-950/30 ${className}`}
		>
			<div className="flex items-start gap-2">
				<ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400" />
				<Text className="text-sm text-amber-900 dark:text-amber-100">
					{efevooPayMaintenanceMessage}
				</Text>
			</div>
		</div>
	);
}

export function useEfevooPayEnabled() {
	const { efevooPayEnabled = true } = usePage().props;

	return efevooPayEnabled !== false;
}
