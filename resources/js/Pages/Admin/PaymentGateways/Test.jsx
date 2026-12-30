import { useMemo, useState } from "react";
import { router, useForm, usePage } from "@inertiajs/react";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Badge } from "@/Components/Catalyst/badge";
import { Button } from "@/Components/Catalyst/button";
import { Input } from "@/Components/Catalyst/input";
import { Checkbox, CheckboxField } from "@/Components/Catalyst/checkbox";
import {
	Description,
	Field,
	FieldGroup,
	Fieldset,
	Label,
} from "@/Components/Catalyst/fieldset";
import {
	CreditCardIcon,
	SignalIcon,
} from "@heroicons/react/24/outline";

const MAX_TEST_AMOUNT = 3;

function money(value) {
	return `$${Number(value || 0).toFixed(2)} MXN`;
}

function amountValidationError(value, amounts) {
	const amount = Number(value);
	const min = Number(amounts.min || 0.01);
	const max = Math.min(MAX_TEST_AMOUNT, Number(amounts.max || MAX_TEST_AMOUNT));

	if (!Number.isFinite(amount)) {
		return "Captura un monto válido en pesos mexicanos.";
	}

	if (amount < min) {
		return `El monto mínimo para pruebas es ${money(min)}.`;
	}

	if (amount > max) {
		return `El monto máximo para pruebas es ${money(max)}.`;
	}

	return null;
}

export default function PaymentGatewayTest({
	status = {},
	gatewayError = null,
	customer = null,
	customerMissing = false,
	tokens = [],
	recentTransactions = [],
	lastResult = null,
}) {
	const { errors } = usePage().props;
	const amounts = {
		min: Number(status.amounts?.min || 0.01),
		default: Number(status.amounts?.default || 1.5),
		max: Math.min(MAX_TEST_AMOUNT, Number(status.amounts?.max || MAX_TEST_AMOUNT)),
	};
	const [tokenizeAmountError, setTokenizeAmountError] = useState(null);
	const [chargeAmountError, setChargeAmountError] = useState(null);
	const [health, setHealth] = useState(null);
	const [checkingHealth, setCheckingHealth] = useState(false);

	const tokenizeForm = useForm({
		customer_id: customer?.id || "",
		card_number: "",
		exp_month: "",
		exp_year: "",
		cvv: "",
		card_holder: "",
		alias: "",
		amount: amounts.default,
		confirm_real_operation: false,
		mode: "3ds",
	});

	const chargeForm = useForm({
		customer_id: customer?.id || "",
		token_id: tokens.find((token) => !token.is_mock)?.id || "",
		amount: amounts.default,
		confirm_real_charge: false,
	});

	const liveTokens = useMemo(
		() => tokens.filter((token) => !token.is_mock),
		[tokens],
	);

	const checkHealth = async () => {
		setCheckingHealth(true);
		setHealth(null);

		try {
			const response = await fetch(route("admin.payment-gateways.test.health"), {
				headers: { Accept: "application/json" },
			});
			setHealth(await response.json());
		} catch {
			setHealth({
				success: false,
				message: "No se pudo consultar el estado de EfevooPay.",
			});
		} finally {
			setCheckingHealth(false);
		}
	};

	const submitTokenize = (event) => {
		event.preventDefault();
		const amountError = amountValidationError(tokenizeForm.data.amount, amounts);
		setTokenizeAmountError(amountError);

		if (amountError) {
			return;
		}

		const target =
			tokenizeForm.data.mode === "direct"
				? route("admin.payment-gateways.test.tokenize")
				: route("admin.payment-gateways.test.3ds.start");

		tokenizeForm.post(target, { preserveScroll: true });
	};

	const submitCharge = (event) => {
		event.preventDefault();
		const amountError = amountValidationError(chargeForm.data.amount, amounts);
		setChargeAmountError(amountError);

		if (amountError) {
			return;
		}

		chargeForm.post(route("admin.payment-gateways.test.charge"), {
			preserveScroll: true,
		});
	};

	const refund = (transactionId) => {
		router.post(
			route("admin.payment-gateways.test.refund", {
				transaction: transactionId,
			}),
			{},
			{ preserveScroll: true },
		);
	};

	return (
		<AdminLayout title="Pruebas EfevooPay">
			<div className="space-y-6">
				<div className="flex flex-wrap items-start justify-between gap-4">
					<div className="space-y-2">
						<Heading>Pruebas controladas de EfevooPay</Heading>
						<Text>
							Tokeniza tarjetas y cobra con tokens usando el
							servicio real. Esta pantalla funciona aunque la
							pasarela pública esté en mantenimiento.
						</Text>
					</div>
					<Button href={route("admin.payment-gateways.index")} outline>
						Volver a pasarelas
					</Button>
				</div>

				<section className="rounded-xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-800/60 dark:bg-amber-950/30">
					<Text className="font-medium text-amber-950 dark:text-amber-100">
						Los cobros y tokenizaciones de esta pantalla pueden
						mover dinero real. Usa montos bajos, entre{" "}
						{money(amounts.min)} y {money(amounts.max)}.
					</Text>
				</section>

				<section className="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
					<div className="flex flex-wrap items-start justify-between gap-4">
						<div className="space-y-2">
							<h2 className="text-base font-semibold text-zinc-900 dark:text-white">
								Estado del entorno
							</h2>
							<div className="flex flex-wrap gap-2">
								<Badge color={status.credentials_ready ? "green" : "red"}>
									{status.credentials_ready
										? "Credenciales cargadas"
										: "Faltan credenciales"}
								</Badge>
								<Badge
									color={
										status.public_gateway_enabled
											? "green"
											: "amber"
									}
								>
									{status.public_gateway_enabled
										? "Pasarela pública activa"
										: "Pasarela pública en mantenimiento"}
								</Badge>
								<Badge color="sky">
									Ambiente Efevoo: {status.efevoo_environment}
								</Badge>
								<Badge color="zinc">
									Clientes usan:{" "}
									{status.customer_gateway === "mock"
										? "simulador"
										: "servicio real"}
								</Badge>
								<Badge color="indigo">
									Esta pantalla usa servicio real
								</Badge>
							</div>
							{gatewayError && (
								<Text className="text-red-600">{gatewayError}</Text>
							)}
							{health && (
								<Text
									className={
										health.success
											? "text-emerald-700 dark:text-emerald-300"
											: "text-red-600"
									}
								>
									{health.message}
								</Text>
							)}
						</div>
						<Button
							type="button"
							outline
							onClick={checkHealth}
							disabled={checkingHealth}
						>
							<SignalIcon className="size-4" />
							{checkingHealth
								? "Verificando..."
								: "Probar conexión"}
						</Button>
					</div>
				</section>

				<section className="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
					<h2 className="text-base font-semibold text-zinc-900 dark:text-white">
						Cuenta de prueba
					</h2>
					<Text className="mt-1">
						Esta pantalla solo usa las tarjetas tokenizadas de tu
						usuario. No se pueden buscar ni cobrar tokens de otros
						clientes.
					</Text>

					{customer ? (
						<div className="mt-4 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800">
							<Text className="font-medium text-zinc-900 dark:text-white">
								{customer.name}
							</Text>
							<Text>
								#{customer.id}
								{customer.email ? ` · ${customer.email}` : ""}
							</Text>
						</div>
					) : (
						<Text className="mt-4 text-red-600">
							{customerMissing
								? "Tu usuario administrador no tiene un perfil de cliente. Crea o vincula ese perfil para tokenizar y cobrar tarjetas de prueba."
								: "No hay una cuenta de cliente disponible para estas pruebas."}
						</Text>
					)}
				</section>

				{lastResult && (
					<section
						className={`rounded-xl border p-5 ${
							lastResult.success
								? "border-emerald-200 bg-emerald-50 dark:border-emerald-800/60 dark:bg-emerald-950/30"
								: "border-red-200 bg-red-50 dark:border-red-800/60 dark:bg-red-950/30"
						}`}
					>
						<h2 className="text-base font-semibold text-zinc-900 dark:text-white">
							Último resultado
						</h2>
						<Text className="mt-1">{lastResult.message}</Text>
						<dl className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
							<div>
								<dt className="text-zinc-500">Operación</dt>
								<dd>{lastResult.operation}</dd>
							</div>
							{lastResult.token_id && (
								<div>
									<dt className="text-zinc-500">Token</dt>
									<dd>#{lastResult.token_id}</dd>
								</div>
							)}
							{lastResult.reference && (
								<div>
									<dt className="text-zinc-500">Referencia</dt>
									<dd>{lastResult.reference}</dd>
								</div>
							)}
							{lastResult.transaction_id && (
								<div>
									<dt className="text-zinc-500">
										ID procesador
									</dt>
									<dd>{lastResult.transaction_id}</dd>
								</div>
							)}
							{lastResult.error_code && (
								<div>
									<dt className="text-zinc-500">Código</dt>
									<dd>{lastResult.error_code}</dd>
								</div>
							)}
						</dl>
					</section>
				)}

				<section className="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
					<div className="mb-4 flex items-center gap-2">
						<CreditCardIcon className="size-5 text-zinc-600" />
						<h2 className="text-base font-semibold text-zinc-900 dark:text-white">
							1. Tokenizar tarjeta
						</h2>
					</div>

					<form onSubmit={submitTokenize} className="space-y-5">
						<Fieldset>
							<FieldGroup>
								<div className="grid gap-4 md:grid-cols-2">
									<Field>
										<Label>Número de tarjeta</Label>
										<Input
											value={tokenizeForm.data.card_number}
											onChange={(event) =>
												tokenizeForm.setData(
													"card_number",
													event.target.value,
												)
											}
											autoComplete="off"
											inputMode="numeric"
										/>
										{tokenizeForm.errors.card_number && (
											<Text className="text-red-600">
												{tokenizeForm.errors.card_number}
											</Text>
										)}
									</Field>
									<Field>
										<Label>Titular</Label>
										<Input
											value={tokenizeForm.data.card_holder}
											onChange={(event) =>
												tokenizeForm.setData(
													"card_holder",
													event.target.value,
												)
											}
										/>
									</Field>
									<Field>
										<Label>Mes</Label>
										<Input
											value={tokenizeForm.data.exp_month}
											onChange={(event) =>
												tokenizeForm.setData(
													"exp_month",
													event.target.value,
												)
											}
											placeholder="MM"
										/>
									</Field>
									<Field>
										<Label>Año</Label>
										<Input
											value={tokenizeForm.data.exp_year}
											onChange={(event) =>
												tokenizeForm.setData(
													"exp_year",
													event.target.value,
												)
											}
											placeholder="AA"
										/>
									</Field>
									<Field>
										<Label>CVV</Label>
										<Input
											type="password"
											value={tokenizeForm.data.cvv}
											onChange={(event) =>
												tokenizeForm.setData(
													"cvv",
													event.target.value,
												)
											}
											autoComplete="off"
										/>
									</Field>
									<Field>
										<Label>Alias</Label>
										<Input
											value={tokenizeForm.data.alias}
											onChange={(event) =>
												tokenizeForm.setData(
													"alias",
													event.target.value,
												)
											}
											placeholder="prueba-admin"
										/>
									</Field>
									<Field>
										<Label>Monto de verificación</Label>
										<Input
											type="number"
											step="0.01"
											min={amounts.min}
											max={amounts.max}
											value={tokenizeForm.data.amount}
											onChange={(event) =>
												tokenizeForm.setData(
													"amount",
													event.target.value,
												)
											}
										/>
										<Description>
											Máximo {money(amounts.max)} para
											pruebas controladas.
										</Description>
										{(tokenizeAmountError ||
											tokenizeForm.errors.amount) && (
											<Text className="text-red-600">
												{tokenizeAmountError ||
													tokenizeForm.errors.amount}
											</Text>
										)}
									</Field>
									<Field>
										<Label>Flujo</Label>
										<select
											className="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-900"
											value={tokenizeForm.data.mode}
											onChange={(event) =>
												tokenizeForm.setData(
													"mode",
													event.target.value,
												)
											}
										>
											<option value="3ds">
												3DS + tokenización (flujo de
												clientes)
											</option>
											<option value="direct">
												Tokenización directa
												(diagnóstico)
											</option>
										</select>
									</Field>
								</div>

								<CheckboxField>
									<Checkbox
										checked={
											tokenizeForm.data
												.confirm_real_operation
										}
										onChange={(checked) =>
											tokenizeForm.setData(
												"confirm_real_operation",
												checked,
											)
										}
									/>
									<Label>
										Confirmo que esta tokenización puede
										generar un cargo real de verificación.
									</Label>
								</CheckboxField>
							</FieldGroup>
						</Fieldset>

						{(tokenizeForm.errors.error || errors?.error) && (
							<Text className="text-red-600">
								{tokenizeForm.errors.error || errors.error}
							</Text>
						)}

						<Button
							type="submit"
							disabled={
								tokenizeForm.processing ||
								!customer ||
								!tokenizeForm.data.confirm_real_operation
							}
						>
							{tokenizeForm.processing
								? "Procesando..."
								: tokenizeForm.data.mode === "direct"
									? "Tokenizar directo"
									: "Iniciar 3DS y tokenizar"}
						</Button>
					</form>
				</section>

				<section className="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
					<h2 className="text-base font-semibold text-zinc-900 dark:text-white">
						2. Cobrar con tarjeta tokenizada
					</h2>
					<Text className="mt-1">
						Usa un token real de tu propia cuenta. Los tokens
						de simulación no se pueden cobrar aquí.
					</Text>

					{liveTokens.length === 0 ? (
						<Text className="mt-4">
							Tu cuenta todavía no tiene tokens reales. Primero
							tokeniza una tarjeta.
						</Text>
					) : (
						<form onSubmit={submitCharge} className="mt-4 space-y-5">
							<Fieldset>
								<FieldGroup>
									<div className="grid gap-4 md:grid-cols-2">
										<Field>
											<Label>Token</Label>
											<select
												className="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-900"
												value={chargeForm.data.token_id}
												onChange={(event) =>
													chargeForm.setData(
														"token_id",
														event.target.value,
													)
												}
											>
												<option value="">
													Selecciona un token
												</option>
												{liveTokens.map((token) => (
													<option
														key={token.id}
														value={token.id}
													>
														#{token.id} · ****
														{token.card_last_four} ·{" "}
														{token.alias ||
															token.card_holder ||
															"Sin alias"}
													</option>
												))}
											</select>
											{chargeForm.errors.token_id && (
												<Text className="text-red-600">
													{chargeForm.errors.token_id}
												</Text>
											)}
										</Field>
										<Field>
											<Label>Monto</Label>
											<Input
												type="number"
												step="0.01"
												min={amounts.min}
												max={amounts.max}
												value={chargeForm.data.amount}
												onChange={(event) =>
													chargeForm.setData(
														"amount",
														event.target.value,
													)
												}
											/>
											<Description>
												Máximo {money(amounts.max)} para
												pruebas controladas.
											</Description>
											{(chargeAmountError ||
												chargeForm.errors.amount) && (
												<Text className="text-red-600">
													{chargeAmountError ||
														chargeForm.errors.amount}
												</Text>
											)}
										</Field>
									</div>
									<CheckboxField>
										<Checkbox
											checked={
												chargeForm.data
													.confirm_real_charge
											}
											onChange={(checked) =>
												chargeForm.setData(
													"confirm_real_charge",
													checked,
												)
											}
										/>
										<Label>
											Confirmo que este cobro es real y
											quiero ejecutarlo.
										</Label>
									</CheckboxField>
								</FieldGroup>
							</Fieldset>

							<Button
								type="submit"
								disabled={
									chargeForm.processing ||
									!customer ||
									!chargeForm.data.token_id ||
									!chargeForm.data.confirm_real_charge
								}
							>
								{chargeForm.processing
									? "Cobrando..."
									: "Cobrar token"}
							</Button>
						</form>
					)}
				</section>

				<section className="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
					<h2 className="text-base font-semibold text-zinc-900 dark:text-white">
						Cobros de prueba recientes
					</h2>
					{recentTransactions.length === 0 ? (
						<Text className="mt-3">
							Todavía no hay cobros de prueba para tu cuenta.
						</Text>
					) : (
						<div className="mt-4 overflow-x-auto">
							<table className="min-w-full text-left text-sm">
								<thead>
									<tr className="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
										<th className="py-2 pr-4">Fecha</th>
										<th className="py-2 pr-4">Tarjeta</th>
										<th className="py-2 pr-4">Monto</th>
										<th className="py-2 pr-4">Estado</th>
										<th className="py-2 pr-4">Referencia</th>
										<th className="py-2">Acción</th>
									</tr>
								</thead>
								<tbody>
									{recentTransactions.map((transaction) => (
										<tr
											key={transaction.id}
											className="border-b border-zinc-100 dark:border-zinc-800"
										>
											<td className="py-2 pr-4">
												{transaction.created_at}
											</td>
											<td className="py-2 pr-4">
												****
												{transaction.card_last_four ||
													"----"}
											</td>
											<td className="py-2 pr-4">
												{money(transaction.amount)}
											</td>
											<td className="py-2 pr-4">
												<Badge
													color={
														transaction.status ===
														"approved"
															? "green"
															: transaction.status ===
																  "refunded"
																? "sky"
																: "red"
													}
												>
													{transaction.status}
												</Badge>
											</td>
											<td className="py-2 pr-4">
												{transaction.reference}
											</td>
											<td className="py-2">
												{transaction.can_refund ? (
													<Button
														type="button"
														outline
														onClick={() =>
															refund(
																transaction.id,
															)
														}
													>
														Reembolsar
													</Button>
												) : (
													"—"
												)}
											</td>
										</tr>
									))}
								</tbody>
							</table>
						</div>
					)}
				</section>
			</div>
		</AdminLayout>
	);
}
