import { useEffect, useId, useRef, useState } from "react";
import axios from "axios";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";

/**
 * Selector de destino interno del CTA. El valor es un objeto estructurado
 * (tipo + id/slug) que el servidor valida y convierte en la ruta real del
 * catálogo; nunca se guarda una URL libre externa.
 */
export default function CtaTargetPicker({ value, onChange, options, error }) {
	const ids = { type: useId(), search: useId(), brand: useId(), category: useId(), path: useId() };
	const target = value || { type: "" };
	const [resolved, setResolved] = useState(null);
	const [resolveError, setResolveError] = useState(null);

	useEffect(() => {
		if (!target.type) {
			setResolved(null);
			setResolveError(null);
			return;
		}
		const complete =
			(target.type === "laboratory_test" && target.id) ||
			(target.type === "laboratory_category" && target.brand && target.category_id) ||
			(target.type === "laboratory_brand" && target.brand) ||
			target.type === "membership" ||
			(target.type === "landing" && target.link_id) ||
			(target.type === "path" && target.path);
		if (!complete) {
			setResolved(null);
			setResolveError(null);
			return;
		}

		let cancelled = false;
		const timer = setTimeout(() => {
			axios
				.post(route("admin.blog.cta-destinations.resolve"), { target })
				.then(({ data }) => {
					if (cancelled) return;
					setResolved(data.destination);
					setResolveError(data.destination ? null : "El destino ya no existe o no está disponible.");
				})
				.catch((exception) => {
					if (cancelled) return;
					setResolved(null);
					setResolveError(exception?.response?.data?.message || "Destino no válido.");
				});
		}, 300);

		return () => {
			cancelled = true;
			clearTimeout(timer);
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [JSON.stringify(target)]);

	const setType = (type) => onChange(type ? { type } : null);

	return (
		<div className="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
			<div className="space-y-1">
				<label htmlFor={ids.type} className="block text-sm font-medium">
					Destino
				</label>
				<Select id={ids.type} value={target.type || ""} onChange={(e) => setType(e.target.value)} invalid={Boolean(error)}>
					<option value="">Selecciona un tipo de destino…</option>
					{options.types.map((type) => (
						<option key={type.value} value={type.value}>
							{type.label}
						</option>
					))}
				</Select>
			</div>

			{(target.type === "laboratory_category" || target.type === "laboratory_brand") && (
				<div className="space-y-1">
					<label htmlFor={ids.brand} className="block text-sm font-medium">
						Laboratorio
					</label>
					<Select id={ids.brand} value={target.brand || ""} onChange={(e) => onChange({ ...target, brand: e.target.value })}>
						<option value="">Selecciona…</option>
						{options.brands.map((brand) => (
							<option key={brand.value} value={brand.value}>
								{brand.label}
							</option>
						))}
					</Select>
				</div>
			)}

			{target.type === "laboratory_category" && (
				<div className="space-y-1">
					<label htmlFor={ids.category} className="block text-sm font-medium">
						Categoría de estudios
					</label>
					<Select
						id={ids.category}
						value={target.category_id || ""}
						onChange={(e) => onChange({ ...target, category_id: e.target.value ? Number(e.target.value) : null })}
					>
						<option value="">Selecciona…</option>
						{options.categories.map((category) => (
							<option key={category.value} value={category.value}>
								{category.label}
							</option>
						))}
					</Select>
				</div>
			)}

			{(target.type === "laboratory_test" || target.type === "landing") && (
				<CatalogSearch
					id={ids.search}
					kind={target.type === "laboratory_test" ? "tests" : "landings"}
					onSelect={(selected) => onChange(selected)}
				/>
			)}

			{target.type === "path" && (
				<div className="space-y-1">
					<label htmlFor={ids.path} className="block text-sm font-medium">
						Ruta interna
					</label>
					<Input
						id={ids.path}
						value={target.path || ""}
						placeholder="/laboratorios"
						onChange={(e) => onChange({ ...target, path: e.target.value })}
					/>
					<p className="text-xs text-zinc-500">Sólo páginas públicas de Famedic (catálogo, membresía, landings).</p>
				</div>
			)}

			<div aria-live="polite" className="text-sm">
				{resolved && (
					<p className="text-emerald-700 dark:text-emerald-400">
						{resolved.type_label}: <strong>{resolved.description}</strong>{" "}
						<code className="text-xs text-zinc-500">{resolved.href}</code>
					</p>
				)}
				{(resolveError || error) && <p className="text-red-600">{error || resolveError}</p>}
			</div>
		</div>
	);
}

function CatalogSearch({ id, kind, onSelect }) {
	const [query, setQuery] = useState("");
	const [results, setResults] = useState([]);
	const [loading, setLoading] = useState(false);
	const request = useRef(0);

	useEffect(() => {
		if (query.trim().length < 2) {
			setResults([]);
			return;
		}
		const current = ++request.current;
		const timer = setTimeout(() => {
			setLoading(true);
			axios
				.get(route("admin.blog.cta-destinations.search"), { params: { q: query.trim() } })
				.then(({ data }) => {
					if (current === request.current) setResults(data[kind] || []);
				})
				.catch(() => current === request.current && setResults([]))
				.finally(() => current === request.current && setLoading(false));
		}, 300);
		return () => clearTimeout(timer);
	}, [query, kind]);

	return (
		<div className="space-y-1">
			<label htmlFor={id} className="block text-sm font-medium">
				{kind === "tests" ? "Buscar estudio" : "Buscar landing activa"}
			</label>
			<Input
				id={id}
				type="search"
				value={query}
				placeholder={kind === "tests" ? "Nombre o clave del estudio" : "Nombre o slug de la landing"}
				onChange={(e) => setQuery(e.target.value)}
			/>
			{loading && <p className="text-xs text-zinc-500">Buscando…</p>}
			{results.length > 0 && (
				<ul className="max-h-56 divide-y divide-zinc-100 overflow-auto rounded-lg border border-zinc-200 dark:divide-white/5 dark:border-white/10">
					{results.map((result) => (
						<li key={JSON.stringify(result.target)}>
							<button
								type="button"
								className="w-full px-3 py-2 text-left text-sm hover:bg-zinc-50 focus:bg-zinc-100 focus:outline-none dark:hover:bg-white/5"
								onClick={() => {
									onSelect(result.target);
									setQuery("");
									setResults([]);
								}}
							>
								<span className="font-medium">{result.label}</span>
								{result.meta && <span className="block text-xs text-zinc-500">{result.meta}</span>}
							</button>
						</li>
					))}
				</ul>
			)}
			{!loading && query.trim().length >= 2 && results.length === 0 && (
				<p className="text-xs text-zinc-500">Sin resultados.</p>
			)}
		</div>
	);
}
