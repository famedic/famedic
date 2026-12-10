import AdminLayout from "@/Layouts/AdminLayout";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { Button } from "@/Components/Catalyst/button";
import { useState } from "react";

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

export default function AkubicaExternalConsumer({ active }) {
	const [form, setForm] = useState({ qa_user_id: "", qa_pat_id: "", approval_ref: "", expires_at: "" });
	const [bootstrapForm, setBootstrapForm] = useState({ qa_user_id: "", approval_ref: "", expires_at: "" });
	const [result, setResult] = useState(null);
	const [bootstrapResult, setBootstrapResult] = useState(null);
	const [error, setError] = useState(null);
	const [busy, setBusy] = useState(false);
	const [activeApproval, setActiveApproval] = useState("");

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

	const revoke = async (credentialId, approvalRef) => {
		if (!credentialId || !approvalRef) return;
		setBusy(true);
		try {
			const response = await fetch(route("admin.akubica.external-consumer.revoke", credentialId), {
				method: "POST",
				headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
				credentials: "same-origin",
				cache: "no-store",
				body: JSON.stringify({ approval_ref: approvalRef }),
			});
			const body = await response.json();
			if (!response.ok || body.status !== "ok") throw new Error(body.error_code || "REVOKE_FAILED");
			setResult(null);
			setActiveApproval("");
			setError("Credencial revocada. No la entregues.");
		} catch (exception) {
			setError(exception.message);
		} finally {
			setBusy(false);
		}
	};

	const submitBootstrap = async (event) => {
		event.preventDefault();
		setBusy(true);
		setError(null);
		setBootstrapResult(null);
		try {
			const response = await fetch(route("admin.akubica.external-consumer.bootstrap"), {
				method: "POST",
				headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf() },
				credentials: "same-origin",
				cache: "no-store",
				body: JSON.stringify(bootstrapForm),
			});
			const body = await response.json();
			if (!response.ok || body.status !== "ok") throw new Error(body.error_code || "BOOTSTRAP_FAILED");
			setBootstrapResult(body);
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
				{active ? <div className="space-y-3 rounded border border-amber-300 bg-amber-50 p-4 text-sm"><p>Ya existe una credencial externa activa. El valor no se puede volver a revelar. Si no fue entregado, introduce la referencia de aprobación y revócala.</p><input value={activeApproval} onChange={(event) => setActiveApproval(event.target.value)} placeholder="Referencia de aprobación" className="w-full rounded border bg-white px-3 py-2" autoComplete="off" /><Button type="button" onClick={() => revoke(active.id, activeApproval)} disabled={busy || !activeApproval} outline>Revocar registro activo</Button></div> : null}
				<form onSubmit={submit} className="space-y-4 rounded border p-5">
					{[["qa_user_id", "ID de usuario QA"], ["qa_pat_id", "ID del PAT QA"], ["approval_ref", "Referencia de aprobación"], ["expires_at", "Vencimiento ISO-8601"]].map(([name, label]) => (
						<label key={name} className="block text-sm"><span className="mb-1 block font-medium">{label}</span><input required name={name} value={form[name]} onChange={(event) => setForm({ ...form, [name]: event.target.value })} className="w-full rounded border px-3 py-2" autoComplete="off" /></label>
					))}
					<Button type="submit" disabled={busy || Boolean(active)}>Emitir y mostrar una sola vez</Button>
				</form>
				<form onSubmit={submitBootstrap} className="space-y-4 rounded border border-blue-300 p-5">
					<p className="font-semibold">Bootstrap de PAT QA para fixture Brayan</p>
					<p className="text-sm">Valida el ledger de <code>akubica-qa-brayan-external-v1</code> y crea el PAT y la credencial de máquina en una sola transacción. Ambos valores se muestran una sola vez.</p>
					{[["qa_user_id", "ID de usuario QA"], ["approval_ref", "Referencia de aprobación"], ["expires_at", "Vencimiento ISO-8601"]].map(([name, label]) => (
						<label key={name} className="block text-sm"><span className="mb-1 block font-medium">{label}</span><input required name={name} value={bootstrapForm[name]} onChange={(event) => setBootstrapForm({ ...bootstrapForm, [name]: event.target.value })} className="w-full rounded border px-3 py-2" autoComplete="off" /></label>
					))}
					<Button type="submit" disabled={busy || Boolean(active)}>Crear PAT y emitir credencial una sola vez</Button>
				</form>
				{bootstrapResult ? <div className="space-y-3 rounded border border-red-300 bg-red-50 p-5"><p className="font-semibold">Copia ambos valores ahora a la custodia aprobada. No actualices ni cierres esta respuesta.</p><label className="block text-sm">PAT QA<textarea readOnly value={bootstrapResult.qa_pat} className="w-full rounded border bg-white p-3 font-mono" rows={3} /></label><label className="block text-sm">Credencial de máquina<textarea readOnly value={bootstrapResult.credential} className="w-full rounded border bg-white p-3 font-mono" rows={3} /></label><p className="text-sm">PAT ID: {bootstrapResult.metadata.qa_pat_id}; vencimiento PAT: {bootstrapResult.metadata.qa_pat_expires_at}; vencimiento credencial: {bootstrapResult.metadata.credential_expires_at}</p><Button type="button" onClick={() => revoke(bootstrapResult.metadata.credential_id, bootstrapForm.approval_ref)} disabled={busy} outline>Revocar ambos si no fueron entregados</Button></div> : null}
				{result ? <div className="space-y-3 rounded border border-red-300 bg-red-50 p-5"><p className="font-semibold">Copia ahora a Bitwarden Send. No actualices ni cierres esta respuesta hasta terminar.</p><textarea readOnly value={result.credential} className="w-full rounded border bg-white p-3 font-mono" rows={3} /><Button type="button" onClick={() => revoke(result.metadata.credential_id, form.approval_ref)} disabled={busy} outline>Revocar: no pude entregarla</Button></div> : null}
				{error ? <p className="rounded border p-3 text-sm">{error}</p> : null}
			</div>
		</AdminLayout>
	);
}
