import { useEffect, useRef, useState } from "react";
import { router } from "@inertiajs/react";
import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";
import { ShieldCheckIcon } from "@heroicons/react/24/outline";

export default function PaymentGatewayThreeDS({
	sessionId,
	url3ds,
	token3ds,
	cardLastFour,
	amount,
}) {
	const iframeRef = useRef(null);
	const isFrictionless = !url3ds || !token3ds;
	const [status, setStatus] = useState(
		isFrictionless ? "frictionless" : "processing",
	);
	const [message, setMessage] = useState(
		isFrictionless
			? "Verificación automática. Confirmando con el banco..."
			: "Esperando autorización del banco...",
	);

	useEffect(() => {
		if (isFrictionless || !iframeRef.current) {
			return;
		}

		const form = document.createElement("form");
		form.method = "POST";
		form.action = url3ds;
		form.target = "adminThreeDSFrame";

		const input = document.createElement("input");
		input.type = "hidden";
		input.name = "creq";
		input.value = token3ds;

		form.appendChild(input);
		document.body.appendChild(form);
		form.submit();
		document.body.removeChild(form);
	}, [url3ds, token3ds, isFrictionless]);

	useEffect(() => {
		let interval = null;

		const poll = () => {
			fetch(route("admin.payment-gateways.test.3ds.status", { session: sessionId }), {
				headers: { Accept: "application/json" },
			})
				.then((response) => response.json())
				.then((data) => {
					if (!data.final) {
						setMessage(data.message || "Verificando estado 3DS...");
						return;
					}

					clearInterval(interval);
					setStatus(data.status === "completed" ? "success" : "error");
					setMessage(data.message || "Proceso 3DS finalizado.");

					setTimeout(() => {
						router.post(
							route("admin.payment-gateways.test.3ds.finish", {
								session: sessionId,
							}),
						);
					}, 1200);
				})
				.catch(() => {
					clearInterval(interval);
					setStatus("error");
					setMessage("Error verificando el estado 3DS.");
				});
		};

		const delay = setTimeout(() => {
			poll();
			interval = setInterval(poll, 5000);
		}, 4000);

		return () => {
			clearTimeout(delay);
			if (interval) {
				clearInterval(interval);
			}
		};
	}, [sessionId]);

	return (
		<AdminLayout title="Verificación 3DS de prueba">
			<div className="space-y-6">
				<div className="flex flex-wrap items-start justify-between gap-4">
					<div className="space-y-2">
						<Heading>Verificación 3DS de prueba</Heading>
						<Text>
							Tarjeta ****{cardLastFour} · ${Number(amount).toFixed(2)}{" "}
							MXN. Completa el reto del banco si aparece.
						</Text>
					</div>
					<Button href={route("admin.payment-gateways.test")} outline>
						Cancelar y volver
					</Button>
				</div>

				<div className="grid gap-6 lg:grid-cols-2">
					<section className="rounded-xl border border-zinc-200 bg-white p-6 text-center shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
						<div className="mx-auto flex size-16 items-center justify-center rounded-full bg-sky-50 dark:bg-sky-950/40">
							<ShieldCheckIcon className="size-8 text-sky-600" />
						</div>
						<h2 className="mt-4 text-lg font-semibold text-zinc-900 dark:text-white">
							{status === "success"
								? "Verificación completada"
								: status === "error"
									? "No se completó la verificación"
									: "Procesando 3DS"}
						</h2>
						<Text className="mt-2">{message}</Text>
					</section>

					<section className="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
						<iframe
							ref={iframeRef}
							name="adminThreeDSFrame"
							title="Challenge 3DS"
							className="h-[520px] w-full bg-white"
						/>
					</section>
				</div>
			</div>
		</AdminLayout>
	);
}
