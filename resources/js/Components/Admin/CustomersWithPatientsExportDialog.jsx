import { useMemo, useState } from "react";
import { useForm } from "@inertiajs/react";
import { Button } from "@/Components/Catalyst/button";
import { Text } from "@/Components/Catalyst/text";
import { Input } from "@/Components/Catalyst/input";
import { Select } from "@/Components/Catalyst/select";
import { Field, Label, ErrorMessage } from "@/Components/Catalyst/fieldset";
import {
	CloudArrowDownIcon,
	ArrowPathIcon,
} from "@heroicons/react/24/outline";
import {
	Dialog,
	DialogTitle,
	DialogDescription,
	DialogBody,
	DialogActions,
} from "@/Components/Catalyst/dialog";

const seasonalPeriods = ["q1", "q2", "q3", "q4", "year_end", "back_to_school"];

export default function CustomersWithPatientsExportDialog({
	canExport,
	exportUrl,
	initialFilters = {},
}) {
	const [open, setOpen] = useState(false);
	const currentYear = new Date().getFullYear();
	const hasListDates = Boolean(initialFilters.start_date || initialFilters.end_date);
	const { data, setData, post, processing, errors, transform } = useForm({
		scope: "customers_and_patients",
		purchase_status: "all",
		date_basis: hasListDates ? "registered" : "purchased",
		period: hasListDates ? "custom" : "all",
		period_year: String(currentYear),
		start_date: initialFilters.start_date || "",
		end_date: initialFilters.end_date || "",
		search: initialFilters.search || "",
		type:
			initialFilters.type === "regular" || initialFilters.type === "odessa"
				? initialFilters.type
				: "",
		gender: "",
		medical_attention_status: initialFilters.medical_attention_status || "",
		referral_status: initialFilters.referral_status || "",
		verification_status: initialFilters.verification_status || "",
		age_band: "",
		purchase_origin: "",
		brand: "",
	});

	transform((form) => {
		const next = { ...form };

		if (next.purchase_status === "without_purchases") {
			next.brand = "";
			next.purchase_origin = "";
			next.date_basis = "registered";
		}

		if (next.period !== "custom") {
			next.start_date = "";
			next.end_date = "";
		}

		return next;
	});

	const years = useMemo(
		() => Array.from({ length: 8 }, (_, index) => currentYear - index),
		[currentYear],
	);

	const summary = useMemo(() => describeFilters(data), [data]);
	const purchasesDisabled = data.purchase_status === "without_purchases";

	if (!canExport) {
		return null;
	}

	const download = () => {
		post(exportUrl, {
			preserveState: true,
			preserveScroll: true,
			onSuccess: () => setOpen(false),
		});
	};

	return (
		<>
			<Button outline onClick={() => setOpen(true)} disabled={processing}>
				<CloudArrowDownIcon />
				Clientes y sus pacientes
				{processing && <ArrowPathIcon className="animate-spin" />}
			</Button>

			<Dialog open={open} onClose={setOpen} size="3xl">
				<DialogTitle>Clientes y sus pacientes</DialogTitle>
				<DialogDescription>
					Configura el reporte antes de generarlo. El archivo llegará por correo.
				</DialogDescription>
				<DialogBody className="max-h-[65vh] overflow-y-auto pr-1">
					<div className="grid gap-4 sm:grid-cols-2">
						<FilterSelect
							label="Qué incluir"
							value={data.scope}
							onChange={(value) => setData("scope", value)}
						>
							<option value="customers">Solo clientes</option>
							<option value="customers_and_patients">
								Clientes y pacientes
							</option>
						</FilterSelect>
						<FilterSelect
							label="Compras de laboratorio"
							value={data.purchase_status}
							onChange={(value) => setData("purchase_status", value)}
						>
							<option value="all">Todos</option>
							<option value="with_purchases">Con compras</option>
							<option value="without_purchases">Sin compras</option>
						</FilterSelect>
						<FilterSelect
							label="Periodo"
							value={data.period}
							onChange={(value) => setData("period", value)}
						>
							<option value="all">Todo el historial</option>
							<option value="this_month">Este mes</option>
							<option value="last_month">Mes pasado</option>
							<option value="last_3_months">Últimos 3 meses</option>
							<option value="last_6_months">Últimos 6 meses</option>
							<option value="this_year">Este año</option>
							<option value="last_year">Año pasado</option>
							<option value="q1">Primer trimestre (ene–mar)</option>
							<option value="q2">Segundo trimestre (abr–jun)</option>
							<option value="q3">Tercer trimestre (jul–sep)</option>
							<option value="q4">Cuarto trimestre (oct–dic)</option>
							<option value="year_end">Fin de año (nov–dic)</option>
							<option value="back_to_school">
								Regreso a clases (ago–sep)
							</option>
							<option value="custom">Rango personalizado</option>
						</FilterSelect>
						{seasonalPeriods.includes(data.period) ? (
							<FilterSelect
								label="Año de la temporada"
								value={data.period_year}
								onChange={(value) => setData("period_year", value)}
							>
								{years.map((year) => (
									<option key={year} value={year}>
										{year}
									</option>
								))}
							</FilterSelect>
						) : (
							<FilterSelect
								label="La fecha corresponde a"
								value={purchasesDisabled ? "registered" : data.date_basis}
								disabled={purchasesDisabled}
								onChange={(value) => setData("date_basis", value)}
							>
								<option value="purchased">Compra de laboratorio</option>
								<option value="registered">Registro del cliente</option>
							</FilterSelect>
						)}
						{data.period === "custom" && (
							<>
								<Field>
									<Label>Desde</Label>
									<Input
										type="date"
										value={data.start_date}
										onChange={(event) =>
											setData("start_date", event.target.value)
										}
									/>
									{errors.start_date && (
										<ErrorMessage>{errors.start_date}</ErrorMessage>
									)}
								</Field>
								<Field>
									<Label>Hasta</Label>
									<Input
										type="date"
										value={data.end_date}
										onChange={(event) =>
											setData("end_date", event.target.value)
										}
									/>
									{errors.end_date && (
										<ErrorMessage>{errors.end_date}</ErrorMessage>
									)}
								</Field>
							</>
						)}
						{seasonalPeriods.includes(data.period) && (
							<FilterSelect
								label="La fecha corresponde a"
								value={purchasesDisabled ? "registered" : data.date_basis}
								disabled={purchasesDisabled}
								onChange={(value) => setData("date_basis", value)}
							>
								<option value="purchased">Compra de laboratorio</option>
								<option value="registered">Registro del cliente</option>
							</FilterSelect>
						)}
						<Field>
							<Label>Buscar cliente</Label>
							<Input
								value={data.search}
								placeholder="Nombre, correo o identificador"
								onChange={(event) => setData("search", event.target.value)}
							/>
						</Field>
						<FilterSelect
							label="Tipo de cuenta"
							value={data.type}
							onChange={(value) => setData("type", value)}
						>
							<option value="">Todos</option>
							<option value="regular">Regular</option>
							<option value="odessa">Odessa</option>
						</FilterSelect>
						<FilterSelect
							label="Sexo"
							value={data.gender}
							onChange={(value) => setData("gender", value)}
						>
							<option value="">Todos</option>
							<option value="female">Femenino</option>
							<option value="male">Masculino</option>
						</FilterSelect>
						<FilterSelect
							label="Edad"
							value={data.age_band}
							onChange={(value) => setData("age_band", value)}
						>
							<option value="">Todas</option>
							<option value="minor">0 a 17 años</option>
							<option value="adult_young">18 a 39 años</option>
							<option value="adult">40 a 59 años</option>
							<option value="senior">60 años o más</option>
						</FilterSelect>
						<FilterSelect
							label="Membresía médica"
							value={data.medical_attention_status}
							onChange={(value) =>
								setData("medical_attention_status", value)
							}
						>
							<option value="">Todas</option>
							<option value="active">Activa</option>
							<option value="inactive">Inactiva</option>
						</FilterSelect>
						<FilterSelect
							label="Referido"
							value={data.referral_status}
							onChange={(value) => setData("referral_status", value)}
						>
							<option value="">Todos</option>
							<option value="referred">Referenciados</option>
							<option value="not_referred">No referenciados</option>
						</FilterSelect>
						<FilterSelect
							label="Verificación"
							value={data.verification_status}
							onChange={(value) => setData("verification_status", value)}
						>
							<option value="">Todos</option>
							<option value="verified">Verificados</option>
							<option value="unverified">No verificados</option>
						</FilterSelect>
						<FilterSelect
							label="Origen de la compra"
							value={purchasesDisabled ? "" : data.purchase_origin}
							disabled={purchasesDisabled}
							onChange={(value) => setData("purchase_origin", value)}
						>
							<option value="">Todas</option>
							<option value="self">El titular se compró a sí mismo</option>
							<option value="for_patient">
								El titular compró para su paciente
							</option>
							<option value="patient_own">
								El paciente compró por su cuenta
							</option>
						</FilterSelect>
						<FilterSelect
							label="Marca de laboratorio"
							value={purchasesDisabled ? "" : data.brand}
							disabled={purchasesDisabled}
							onChange={(value) => setData("brand", value)}
						>
							<option value="">Todas</option>
							<option value="olab">Olab</option>
							<option value="swisslab">Swisslab</option>
							<option value="jenner">Jenner</option>
							<option value="liacsa">Liacsa</option>
							<option value="azteca">Azteca</option>
						</FilterSelect>
					</div>
					<Text className="mt-4">{summary}</Text>
				</DialogBody>
				<DialogActions>
					<Button plain onClick={() => setOpen(false)} disabled={processing}>
						Cancelar
					</Button>
					<Button color="famedic" onClick={download} disabled={processing}>
						{processing ? (
							<ArrowPathIcon className="animate-spin" />
						) : (
							<CloudArrowDownIcon />
						)}
						Generar reporte
					</Button>
				</DialogActions>
			</Dialog>
		</>
	);
}

function FilterSelect({ label, value, onChange, disabled = false, children }) {
	return (
		<Field disabled={disabled}>
			<Label>{label}</Label>
			<Select
				value={value}
				disabled={disabled}
				onChange={(event) => onChange(event.target.value)}
			>
				{children}
			</Select>
		</Field>
	);
}

function describeFilters(data) {
	const scope =
		data.scope === "customers"
			? "Solo el titular, sin familiares ni otros pacientes"
			: "Titular, familiares y pacientes de las compras";
	const purchases = {
		all: "con y sin compras",
		with_purchases: "solo clientes con compras",
		without_purchases: "solo clientes sin compras",
	}[data.purchase_status];
	const period = {
		all: "de todo el historial",
		this_month: "de este mes",
		last_month: "del mes pasado",
		last_3_months: "de los últimos 3 meses",
		last_6_months: "de los últimos 6 meses",
		this_year: "de este año",
		last_year: "del año pasado",
		q1: `del primer trimestre de ${data.period_year}`,
		q2: `del segundo trimestre de ${data.period_year}`,
		q3: `del tercer trimestre de ${data.period_year}`,
		q4: `del cuarto trimestre de ${data.period_year}`,
		year_end: `de fin de año ${data.period_year}`,
		back_to_school: `de regreso a clases ${data.period_year}`,
		custom:
			data.start_date && data.end_date
				? `del ${data.start_date} al ${data.end_date}`
				: "de un rango de fechas",
	}[data.period];
	const basis =
		data.purchase_status === "without_purchases" || data.period === "all"
			? ""
			: data.date_basis === "registered"
				? ", según la fecha de registro"
				: ", según la fecha de compra";

	return `${scope}, ${purchases}, ${period}${basis}.`;
}
