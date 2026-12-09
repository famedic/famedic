import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";
import { useState } from "react";

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

export default function AkubicaExternalConsumer({ active }) {
	const [form, setForm] = useState({ qa_user_id: "", qa_pat_id: "", approval_ref: "", expires_at: "" });
	const [result, setResult] = useState(null);
	const [error, setError] = useState(null);
	const [busy, setBusy] = useState(false);

	const submit = async (event) => {
		event.preventDefault();
		setBusy(true);
		setError(null);
		setResult(null);
		try {
			const response = await fetch(route("admin.akubica.external-consumer.store"), {
				method: "POST",
				headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
				credentials: "same-origin",
				cache: "no-store",
				body: JSON.stringify(form),
			});
			const body = await response.json();
			if (!response.ok || body.status !== "ok") throw new Error(body.error_code || "EMISSION_FAILED");
			setResult(body);
		} catch (exception) {
			setError(exception.message);
		} finally {
			setBusy(false);
		}
	};

	const revoke = async () => {
		if (!result?.metadata?.credential_id) return;
		setBusy(true);
		try {
			const response = await fetch(route("admin.akubica.external-consumer.revoke", result.metadata.credential_id), {
				method: "POST",
				headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
				credentials: "same-origin",
				cache: "no-store",
				body: JSON.stringify({ approval_ref: form.approval_ref }),
			});
			const body = await response.json();
			if (!response.ok || body.status !== "ok") throw new Error(body.error_code || "REVOKE_FAILED");
			setResult(null);
			setError("Credencial revocada. No la entregues.");
		} catch (exception) {
			setError(exception.message);
		} finally {
			setBusy(false);
		}
	};

	return (
		<AdminLayout title="Consumidor externo aKúbica">
			<div className="max-w-3xl space-y-6">
				<div>
					<Heading>Emisión manual de QA</Heading>
					<Text className="mt-2">El valor se muestra una sola vez en esta respuesta autenticada. Cópialo directamente a Bitwarden Send; nunca lo pegues en terminal, archivos, tickets o logs.</Text>
				</div>
				{active ? <div className="rounded border border-amber-300 bg-amber-50 p-4 text-sm">Ya existe una credencial externa activa. Revócala antes de emitir otra.</div> : null}
				<form onSubmit={submit} className="space-y-4 rounded border p-5">
					{[["qa_user_id", "ID de usuario QA"], ["qa_pat_id", "ID del PAT QA"], ["approval_ref", "Referencia de aprobación"], ["expires_at", "Vencimiento ISO-8601"]].map(([name, label]) => (
						<label key={name} className="block text-sm"><span className="mb-1 block font-medium">{label}</span><input required name={name} value={form[name]} onChange={(event) => setForm({ ...form, [name]: event.target.value })} className="w-full rounded border px-3 py-2" autoComplete="off" /></label>
					))}
					<Button type="submit" disabled={busy || Boolean(active)}>Emitir y mostrar una sola vez</Button>
				</form>
				{result ? <div className="space-y-3 rounded border border-red-300 bg-red-50 p-5"><p className="font-semibold">Copia ahora a Bitwarden Send. No actualices ni cierres esta respuesta hasta terminar.</p><textarea readOnly value={result.credential} className="w-full rounded border bg-white p-3 font-mono" rows={3} /><Button type="button" onClick={revoke} disabled={busy} outline>Revocar: no pude entregarla</Button></div> : null}
				{error ? <p className="rounded border p-3 text-sm">{error}</p> : null}
			</div>
		</AdminLayout>
	);
}
