import { useForm } from "@inertiajs/react";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Switch, SwitchField, SwitchGroup } from "@/Components/Catalyst/switch";
import {
	Description,
	Field,
	FieldGroup,
	Fieldset,
	Label,
} from "@/Components/Catalyst/fieldset";
import { Textarea } from "@/Components/Catalyst/textarea";
import { CreditCardIcon } from "@heroicons/react/24/outline";

export default function PaymentGatewaysIndex({ gateways = [] }) {
	const { data, setData, patch, processing, errors } = useForm({
		gateways: gateways.map((gateway) => ({
			slug: gateway.slug,
			is_enabled: Boolean(gateway.is_enabled),
			maintenance_message: gateway.maintenance_message || "",
		})),
	});

	const updateGateway = (slug, changes) => {
		setData(
			"gateways",
			data.gateways.map((gateway) =>
				gateway.slug === slug ? { ...gateway, ...changes } : gateway,
			),
		);
	};

	const submit = (event) => {
		event.preventDefault();
		patch(route("admin.payment-gateways.update"));
	};

	return (
		<AdminLayout title="Configuración de pasarelas">
			<div className="space-y-6">
				<div className="flex flex-wrap items-start justify-between gap-4">
					<div className="space-y-2">
						<Heading>Configuración de pasarelas</Heading>
						<Text>
							Activa o desactiva cada pasarela. Si EfevooPay queda en
							mantenimiento, los usuarios no podrán registrar tarjetas
							nuevas ni pagar con esta pasarela.
						</Text>
					</div>
					<Button href={route("admin.payment-gateways.test")} outline>
						Probar tokenización y cobros
					</Button>
				</div>

				<form onSubmit={submit} className="space-y-6">
					{gateways.map((gateway, index) => {
						const current = data.gateways[index] || {};
						const enabled = Boolean(current.is_enabled);

						return (
							<section
								key={gateway.slug}
								className="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900"
							>
								<div className="flex flex-wrap items-start justify-between gap-4">
									<div className="flex items-start gap-3">
										<span className="rounded-lg bg-zinc-100 p-2 dark:bg-zinc-800">
											<CreditCardIcon className="size-6 text-zinc-700 dark:text-zinc-200" />
										</span>
										<div className="space-y-1">
											<div className="flex flex-wrap items-center gap-2">
												<h2 className="text-base font-semibold text-zinc-900 dark:text-white">
													{gateway.name}
												</h2>
												<Badge color={enabled ? "green" : "amber"}>
													{enabled ? "Activa" : "En mantenimiento"}
												</Badge>
											</div>
											<Text>{gateway.description}</Text>
											{gateway.updated_at && (
												<Text className="text-xs text-zinc-500">
													Última actualización: {gateway.updated_at}
												</Text>
											)}
										</div>
									</div>
								</div>

								<Fieldset className="mt-6">
									<FieldGroup>
										<SwitchGroup>
											<SwitchField>
												<Label>Pasarela activa</Label>
												<Description>
													Al desactivarla se bloquea el alta de
													tarjetas y los cobros con {gateway.name}.
													PayPal y Odessa siguen disponibles si el
													cliente los tiene.
												</Description>
												<Switch
													color="green"
													checked={enabled}
													onChange={(checked) =>
														updateGateway(gateway.slug, {
															is_enabled: checked,
														})
													}
												/>
											</SwitchField>
										</SwitchGroup>

										<Field>
											<Label>Mensaje para el usuario</Label>
											<Description>
												Este texto se muestra cuando la pasarela
												está en mantenimiento.
											</Description>
											<Textarea
												rows={3}
												value={current.maintenance_message || ""}
												onChange={(event) =>
													updateGateway(gateway.slug, {
														maintenance_message:
															event.target.value,
													})
												}
											/>
											{errors[`gateways.${index}.maintenance_message`] && (
												<Text className="text-red-600">
													{
														errors[
															`gateways.${index}.maintenance_message`
														]
													}
												</Text>
											)}
										</Field>
									</FieldGroup>
								</Fieldset>
							</section>
						);
					})}

					<div className="flex justify-end">
						<Button type="submit" disabled={processing}>
							{processing ? "Guardando..." : "Guardar cambios"}
						</Button>
					</div>
				</form>
			</div>
		</AdminLayout>
	);
}
