import {
	Dialog,
	DialogTitle,
	DialogDescription,
	DialogBody,
	DialogActions,
} from "@/Components/Catalyst/dialog";
import {
	Alert,
	AlertTitle,
	AlertDescription,
	AlertActions,
} from "@/Components/Catalyst/alert";
import { Field, Label } from "@/Components/Catalyst/fieldset";
import { Input } from "@/Components/Catalyst/input";
import { Button } from "@/Components/Catalyst/button";
import { usePage, useForm, router } from "@inertiajs/react";
import { ErrorMessage } from "@/Components/Catalyst/fieldset";
import { useEffect, useMemo, useState, useRef } from "react";
import {
	ArrowPathIcon,
	DocumentTextIcon,
	CheckCircleIcon,
	ExclamationTriangleIcon,
	ArrowUpTrayIcon,
	ChevronRightIcon,
	DocumentArrowUpIcon,
	PencilSquareIcon,
	ArrowLeftIcon,
	SparklesIcon,
} from "@heroicons/react/24/solid";
import {
	Listbox,
	ListboxLabel,
	ListboxOption,
} from "@/Components/Catalyst/listbox";
import {
	TaxProfileModalCloseButton,
	TaxProfileFormStepper,
	TaxProfileEntryModeCard,
	TaxProfileCompactAlert,
	TaxProfilePhysicalPersonNotice,
	TaxProfilePersonTypeCard,
} from "@/Pages/TaxProfiles/TaxProfileFormUI";
import {
	mapExtractionResponseToTaxProfileForm,
	formatFileSize,
	isPdfFile,
	MAX_TAX_CERTIFICATE_BYTES,
} from "@/lib/mapExtractionResponseToTaxProfileForm";
import {
	mapTaxProfileExtractionError,
	TAX_PROFILE_EXTRACTION_CODES,
} from "@/lib/taxProfileExtractionErrors";
import { mapTaxProfileSaveErrorMessage } from "@/lib/taxProfileSaveErrors";
import {
	normalizeRfcInput,
	classifyRfcForIndividualProfile,
	rfcHintMessage,
} from "@/lib/taxProfileRfcHints";

// Pasos del proceso. La revisión final incluye la confirmación y el guardado.
const STEPS = {
	ELIGIBILITY: 1,
	METHOD: 2,
	REVIEW: 3,
};

// Modos de entrada de datos
const ENTRY_MODES = {
	AUTOMATIC: "automatic",
	MANUAL: "manual",
};

const TAX_PERSON_TYPES = {
	INDIVIDUAL: "individual",
	COMPANY: "company",
};

const FIELD_LABELS = {
	name: "Nombre",
	rfc: "RFC",
	zipcode: "Código postal",
	tax_regime: "Régimen fiscal",
};

const EXTRACTION_MESSAGES = [
	"Validando la constancia…",
	"Extrayendo los datos fiscales…",
	"Preparando la información para que la revises…",
];

// En móvil las acciones quedan fijas al fondo de la hoja inferior.
const STICKY_ACTIONS_CLASSES =
	"max-sm:sticky max-sm:bottom-0 max-sm:z-10 max-sm:-mx-[--gutter] max-sm:mb-[calc(var(--gutter)*-1)] max-sm:border-t max-sm:border-slate-200 max-sm:bg-white max-sm:px-[--gutter] max-sm:pb-[max(1rem,env(safe-area-inset-bottom))] max-sm:pt-4 dark:max-sm:border-slate-800 dark:max-sm:bg-slate-900";

const EXTRACTION_MESSAGE_INTERVAL_MS = 2600;
const EXTRACTION_SLOW_NOTICE_MS = 12000;
const EXTRACTION_TIMEOUT_MS = 45000;

export default function TaxProfileForm({
	isOpen,
	adminMode = false,
	taxProfile: taxProfileProp = null,
	taxRegimes: taxRegimesProp = null,
	extractUrl = null,
	storeUrl = null,
	updateUrl = null,
	onCreated = null,
	onClose = null,
	dialogTitle = null,
	dialogDescription = null,
	successMessage = null,
	// embedded: el formulario se usa dentro de otra pantalla (p. ej. la pestaña
	// Facturas del pedido). Al guardar llama onCreated(perfil) y no navega.
	embedded = false,
	// requireCertificate: en edición, exige subir una constancia nueva
	// (perfiles marcados como "Requiere actualización").
	requireCertificate = false,
}) {
	const callbackMode = adminMode || embedded;
	const pageProps = usePage().props;
	const { taxProfile: pageTaxProfile, taxRegimes: pageTaxRegimes } =
		pageProps;
	const resolvedTaxProfile = taxProfileProp ?? pageTaxProfile ?? null;
	const resolvedTaxRegimes = useMemo(() => {
		const hasRegimes = (value) =>
			value &&
			typeof value === "object" &&
			Object.keys(value).length > 0;

		if (hasRegimes(taxRegimesProp)) {
			return taxRegimesProp;
		}

		if (hasRegimes(pageTaxRegimes)) {
			return pageTaxRegimes;
		}

		return {};
	}, [taxRegimesProp, pageTaxRegimes]);

	const [cachedTaxRegimes, setCachedTaxRegimes] =
		useState(resolvedTaxRegimes);
	const [cachedEditMode, setCachedEditMode] = useState(
		callbackMode
			? Boolean(taxProfileProp)
			: route().current("tax-profiles.edit") || false,
	);
	const [cachedTaxProfile, setCachedTaxProfile] =
		useState(resolvedTaxProfile);

	// Flujo en 2 pasos: 1) subir constancia, 2) revisar y guardar.
	// La confirmación de persona física se comunica con un aviso y se valida con el RFC.
	const [activeStep, setActiveStep] = useState(STEPS.METHOD);
	const [taxPersonType, setTaxPersonType] = useState(
		TAX_PERSON_TYPES.INDIVIDUAL,
	);
	const [entryMode, setEntryMode] = useState(ENTRY_MODES.AUTOMATIC);
	const [isModeSelected, setIsModeSelected] = useState(true);
	const [showAutomaticUpload, setShowAutomaticUpload] = useState(true);
	const [autoExtractToken, setAutoExtractToken] = useState(0);

	const [uploadedFile, setUploadedFile] = useState(null);
	const [isDragging, setIsDragging] = useState(false);
	const [processingPdf, setProcessingPdf] = useState(false);
	const [extractionMessage, setExtractionMessage] = useState(
		EXTRACTION_MESSAGES[0],
	);
	const [showSlowNotice, setShowSlowNotice] = useState(false);
	const [extractionError, setExtractionError] = useState(null);

	const [extractedData, setExtractedData] = useState(null);
	const [missingFields, setMissingFields] = useState([]);
	const [warnings, setWarnings] = useState([]);

	const [infoMessage, setInfoMessage] = useState(null);
	const [isSaving, setIsSaving] = useState(false);
	const [saveStep, setSaveStep] = useState("");
	const [showDiscardConfirm, setShowDiscardConfirm] = useState(false);

	const resetFormData = (profile) => ({
		name: profile?.name || "",
		rfc: profile?.rfc || "",
		zipcode: profile?.zipcode || "",
		tax_regime: profile?.tax_regime || null,
		cfdi_use: profile?.cfdi_use || "G03",
		fiscal_certificate: null,
		confirm_data: false,
	});

	const { data, setData, errors, setError, clearErrors } = useForm(
		resetFormData(resolvedTaxProfile || {}),
	);

	// Refs
	const fileInputRef = useRef(null);
	const manualFileInputRef = useRef(null);
	const extractInFlightRef = useRef(false);
	const saveInFlightRef = useRef(false);
	const abortControllerRef = useRef(null);
	const abortReasonRef = useRef(null); // 'user' | 'timeout' | null
	const extractionGenerationRef = useRef(0);
	const initialFormSnapshotRef = useRef(null);
	const messageCycleRef = useRef(null);
	const slowNoticeTimeoutRef = useRef(null);

	const stopExtractionMessageCycle = () => {
		if (messageCycleRef.current) {
			clearInterval(messageCycleRef.current);
			messageCycleRef.current = null;
		}
		if (slowNoticeTimeoutRef.current) {
			clearTimeout(slowNoticeTimeoutRef.current);
			slowNoticeTimeoutRef.current = null;
		}
	};

	const abortExtractionSilently = () => {
		if (!abortControllerRef.current) return;
		abortReasonRef.current = "user";
		extractionGenerationRef.current += 1;
		abortControllerRef.current.abort();
		abortControllerRef.current = null;
		// Invalidar generación evita que el finally tardío restaure estado;
		// limpiar aquí porque el finally de esa generación ya no tocará UI.
		stopExtractionMessageCycle();
		setProcessingPdf(false);
		setShowSlowNotice(false);
		extractInFlightRef.current = false;
	};

	/**
	 * Rebuild extracted_data for store: user-visible corrections win;
	 * whitelist only persisted metadata keys; force tipo_persona=fisica.
	 */
	const buildStoreExtractedData = () => {
		if (!extractedData || typeof extractedData !== "object") {
			return null;
		}

		return {
			rfc: data.rfc || null,
			nombre: data.name || null,
			razon_social: data.name || null,
			codigo_postal: data.zipcode || null,
			codigo_postal_original: data.zipcode || null,
			regimen_fiscal:
				extractedData.regimen_fiscal_original ||
				extractedData.regimen_fiscal ||
				data.tax_regime ||
				null,
			regimen_fiscal_original:
				extractedData.regimen_fiscal_original ||
				extractedData.regimen_fiscal ||
				null,
			tax_regime: data.tax_regime || null,
			domicilio_fiscal: extractedData.domicilio_fiscal || null,
			fecha_emision: extractedData.fecha_emision || null,
			fecha_emision_constancia:
				extractedData.fecha_emision_constancia ||
				extractedData.fecha_emision ||
				null,
			fecha_inscripcion: extractedData.fecha_inscripcion || null,
			estatus_sat: extractedData.estatus_sat || null,
			actividades_economicas:
				extractedData.actividades_economicas || null,
			tipo_persona: "fisica",
			tipo_persona_confianza:
				typeof extractedData.tipo_persona_confianza === "number"
					? extractedData.tipo_persona_confianza
					: null,
			tipo_persona_detectado_por:
				extractedData.tipo_persona_detectado_por || null,
		};
	};

	useEffect(() => {
		if (!isOpen) return;

		const profileSource = taxProfileProp ?? pageTaxProfile ?? null;
		const isEditMode = callbackMode
			? Boolean(taxProfileProp)
			: route().current("tax-profiles.edit") || false;
		const nextForm = resetFormData(profileSource || {});

		setCachedTaxRegimes(resolvedTaxRegimes);
		setCachedTaxProfile(profileSource);
		setCachedEditMode(isEditMode);
		setData(nextForm);
		initialFormSnapshotRef.current = isEditMode
			? {
					name: nextForm.name,
					rfc: nextForm.rfc,
					zipcode: nextForm.zipcode,
					tax_regime: nextForm.tax_regime,
					cfdi_use: nextForm.cfdi_use,
				}
			: null;

		setUploadedFile(null);
		setIsDragging(false);
		setProcessingPdf(false);
		setShowSlowNotice(false);
		setExtractionError(null);
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setInfoMessage(null);
		setIsSaving(false);
		setSaveStep("");
		setShowDiscardConfirm(false);
		saveInFlightRef.current = false;

		extractInFlightRef.current = false;
		abortExtractionSilently();
		stopExtractionMessageCycle();
		abortReasonRef.current = null;

		if (isEditMode && profileSource && !requireCertificate) {
			setTaxPersonType(TAX_PERSON_TYPES.INDIVIDUAL);
			setEntryMode(ENTRY_MODES.MANUAL);
			setIsModeSelected(true);
			setShowAutomaticUpload(false);
			setActiveStep(STEPS.REVIEW);
		} else {
			setTaxPersonType(TAX_PERSON_TYPES.INDIVIDUAL);
			setEntryMode(ENTRY_MODES.AUTOMATIC);
			setIsModeSelected(true);
			setShowAutomaticUpload(true);
			setActiveStep(STEPS.METHOD);
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [
		isOpen,
		adminMode,
		taxProfileProp,
		pageTaxProfile,
		resolvedTaxRegimes,
		requireCertificate,
		setData,
	]);

	useEffect(() => {
		return () => {
			stopExtractionMessageCycle();
			abortExtractionSilently();
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, []);

	const encontrarRegimenPorTexto = (textoRegimen) => {
		if (!textoRegimen || !cachedTaxRegimes) return null;

		const textoLower = textoRegimen.toLowerCase();

		const mapeoTerminos = {
			sueldos: "605",
			salarios: "605",
			arrendamiento: "606",
			empresariales: "612",
			profesionales: "612",
			incorporación: "621",
			fiscal: "621",
			resico: "626",
			simplificado: "626",
			confianza: "626",
			agrícolas: "622",
			ganaderas: "622",
			silvícolas: "622",
			pesqueras: "622",
			preferentes: "629",
			multinacionales: "629",
			enajenación: "630",
			dividendos: "611",
			intereses: "614",
			premios: "615",
			ingresos: "608",
			actividades: "612",
		};

		for (const [termino, clave] of Object.entries(mapeoTerminos)) {
			if (textoLower.includes(termino) && cachedTaxRegimes[clave]) {
				return clave;
			}
		}

		for (const [key, regimen] of Object.entries(cachedTaxRegimes)) {
			const regimenLower = (regimen?.name || "").toLowerCase();
			if (
				regimenLower &&
				(textoLower.includes(regimenLower) ||
					regimenLower.includes(textoLower))
			) {
				return key;
			}
		}

		return null;
	};

	// ------------------------------------------------------------------
	// Selección / validación de archivo
	// ------------------------------------------------------------------

	const validateSelectedFile = (file) => {
		if (!file) return "Selecciona un archivo.";
		if (!isPdfFile(file)) return "Solo se aceptan archivos PDF.";
		if (file.size > MAX_TAX_CERTIFICATE_BYTES) {
			return `El archivo no debe superar ${formatFileSize(MAX_TAX_CERTIFICATE_BYTES)}.`;
		}
		return null;
	};

	const applySelectedFile = (file) => {
		if (processingPdf) {
			abortExtractionSilently();
		}

		const validationError = validateSelectedFile(file);
		if (validationError) {
			setError("fiscal_certificate", validationError);
			return;
		}

		clearErrors("fiscal_certificate");
		setExtractionError(null);
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setData("confirm_data", false);
		setUploadedFile(file);
		setData("fiscal_certificate", file);
		if (entryMode === ENTRY_MODES.AUTOMATIC) {
			// Lee la constancia en cuanto se elige: un toque menos para el paciente.
			setAutoExtractToken((token) => token + 1);
		}
	};

	const handleFileInputChange = (e) => {
		const file = e.target.files?.[0];
		e.target.value = "";
		if (file) applySelectedFile(file);
	};

	const handleManualFileInputChange = (e) => {
		const file = e.target.files?.[0];
		e.target.value = "";
		if (!file) return;

		const validationError = validateSelectedFile(file);
		if (validationError) {
			setError("fiscal_certificate", validationError);
			return;
		}

		clearErrors("fiscal_certificate");
		setUploadedFile(file);
		setData("fiscal_certificate", file);
	};

	const handleDragOver = (e) => {
		e.preventDefault();
		if (!processingPdf) setIsDragging(true);
	};

	const handleDragLeave = (e) => {
		e.preventDefault();
		setIsDragging(false);
	};

	const handleDrop = (e) => {
		e.preventDefault();
		setIsDragging(false);
		if (processingPdf) return;
		const file = e.dataTransfer.files?.[0];
		if (file) applySelectedFile(file);
	};

	const handleRemoveFile = () => {
		if (processingPdf) {
			abortExtractionSilently();
		}
		setUploadedFile(null);
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setExtractionError(null);
		setData("fiscal_certificate", null);
		clearErrors("fiscal_certificate");

		if (fileInputRef.current) fileInputRef.current.value = "";
		if (manualFileInputRef.current) manualFileInputRef.current.value = "";
	};

	// ------------------------------------------------------------------
	// Extracción automática (PF-IA.2: POST tax-profiles.extract-data)
	// ------------------------------------------------------------------

	const handleBlockedExtraction = () => {
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setData("name", "");
		setData("rfc", "");
		setData("zipcode", "");
		setData("tax_regime", null);
		setData("confirm_data", false);
		setExtractionError(
			mapTaxProfileExtractionError(
				TAX_PROFILE_EXTRACTION_CODES.LEGAL_ENTITY_NOT_ALLOWED,
			),
		);
	};

	const applyExtractionError = (mappedError) => {
		setExtractionError(mappedError);
		if (mappedError.clearExtractedData) {
			setExtractedData(null);
			setMissingFields([]);
			setWarnings([]);
		}
	};

	const startExtraction = async () => {
		if (extractInFlightRef.current || processingPdf) return;
		if (!uploadedFile) return;

		const validationError = validateSelectedFile(uploadedFile);
		if (validationError) {
			setError("fiscal_certificate", validationError);
			return;
		}

		const generation = extractionGenerationRef.current + 1;
		extractionGenerationRef.current = generation;
		abortReasonRef.current = null;

		extractInFlightRef.current = true;
		setProcessingPdf(true);
		setExtractionError(null);
		setShowSlowNotice(false);
		setExtractionMessage(EXTRACTION_MESSAGES[0]);
		clearErrors("fiscal_certificate");
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setData("name", "");
		setData("rfc", "");
		setData("zipcode", "");
		setData("tax_regime", null);
		setData("confirm_data", false);

		let messageIndex = 0;
		messageCycleRef.current = setInterval(() => {
			messageIndex = (messageIndex + 1) % EXTRACTION_MESSAGES.length;
			setExtractionMessage(EXTRACTION_MESSAGES[messageIndex]);
		}, EXTRACTION_MESSAGE_INTERVAL_MS);

		slowNoticeTimeoutRef.current = setTimeout(() => {
			setShowSlowNotice(true);
		}, EXTRACTION_SLOW_NOTICE_MS);

		const controller = new AbortController();
		abortControllerRef.current = controller;
		const abortTimeoutId = setTimeout(() => {
			abortReasonRef.current = "timeout";
			controller.abort();
		}, EXTRACTION_TIMEOUT_MS);

		const isCurrentGeneration = () =>
			generation === extractionGenerationRef.current;

		try {
			let csrfToken = document
				.querySelector('meta[name="csrf-token"]')
				?.getAttribute("content");

			const submitExtraction = (token) => {
				const formData = new FormData();
				formData.append("fiscal_certificate", uploadedFile);
				if (token) formData.append("_token", token);

				return fetch(extractUrl || route("tax-profiles.extract-data"), {
					method: "POST",
					body: formData,
					credentials: "include",
					headers: {
						"X-Requested-With": "XMLHttpRequest",
						Accept: "application/json",
						...(token ? { "X-CSRF-TOKEN": token } : {}),
					},
					signal: controller.signal,
				});
			};

			let response = await submitExtraction(csrfToken);

			// A page can remain open after the session/CSRF token rotates. Refresh
			// the token from the current page and retry the upload once.
			if (response.status === 419) {
				const refreshResponse = await fetch(window.location.href, {
					credentials: "include",
					headers: { Accept: "text/html" },
					signal: controller.signal,
				});
				const html = await refreshResponse.text();
				const refreshedToken = html.match(
					/<meta[^>]+name=["']csrf-token["'][^>]+content=["']([^"']+)["']/i,
				)?.[1];

				if (refreshedToken) {
					csrfToken = refreshedToken;
					document
						.querySelector('meta[name="csrf-token"]')
						?.setAttribute("content", refreshedToken);
					response = await submitExtraction(refreshedToken);
				}
			}

			if (!isCurrentGeneration()) return;

			let result = null;
			try {
				result = await response.json();
			} catch {
				if (!isCurrentGeneration()) return;
				applyExtractionError(
					mapTaxProfileExtractionError(null, null, response.status),
				);
				return;
			}

			if (!isCurrentGeneration()) return;

			if (response.ok && result?.success) {
				const mapped = mapExtractionResponseToTaxProfileForm(
					result.data,
					encontrarRegimenPorTexto,
				);

				if (mapped.status === "rejected_legal_entity") {
					handleBlockedExtraction();
					return;
				}

				if (!mapped.confirmable) {
					setExtractionError(
						mapTaxProfileExtractionError(
							TAX_PROFILE_EXTRACTION_CODES.EXTRACTION_FAILED,
						),
					);
					return;
				}

				if (mapped.form.name) setData("name", mapped.form.name);
				if (mapped.form.rfc) setData("rfc", mapped.form.rfc);
				if (mapped.form.zipcode)
					setData("zipcode", mapped.form.zipcode);
				if (mapped.form.tax_regime)
					setData("tax_regime", mapped.form.tax_regime);

				setExtractedData(mapped.extractedPayload);
				setMissingFields(mapped.missingFields);
				setWarnings(mapped.warnings);
				setExtractionError(null);
				setActiveStep(STEPS.REVIEW);
				return;
			}

			if (
				result?.code ===
				TAX_PROFILE_EXTRACTION_CODES.LEGAL_ENTITY_NOT_ALLOWED
			) {
				handleBlockedExtraction();
				return;
			}

			applyExtractionError(
				mapTaxProfileExtractionError(
					result?.code,
					result?.message,
					response.status,
				),
			);
		} catch (error) {
			if (!isCurrentGeneration()) return;

			if (error?.name === "AbortError") {
				// Cierre/cancelación/reemplazo deliberado: no mostrar error al paciente.
				if (abortReasonRef.current === "user") {
					return;
				}
				applyExtractionError(
					mapTaxProfileExtractionError(
						TAX_PROFILE_EXTRACTION_CODES.EXTRACTION_TIMEOUT,
					),
				);
			} else {
				applyExtractionError(mapTaxProfileExtractionError(null));
			}
		} finally {
			clearTimeout(abortTimeoutId);
			stopExtractionMessageCycle();
			if (isCurrentGeneration()) {
				setShowSlowNotice(false);
				setProcessingPdf(false);
				extractInFlightRef.current = false;
				abortControllerRef.current = null;
				abortReasonRef.current = null;
			}
		}
	};

	useEffect(() => {
		if (autoExtractToken === 0) return;
		if (!uploadedFile || processingPdf || extractInFlightRef.current) return;
		startExtraction();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [autoExtractToken]);

	const handleRetryWithNewFile = () => {
		setUploadedFile(null);
		setData("fiscal_certificate", null);
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setExtractionError(null);
		setData("name", "");
		setData("rfc", "");
		setData("zipcode", "");
		setData("tax_regime", null);
		setData("confirm_data", false);
		setTaxPersonType(TAX_PERSON_TYPES.INDIVIDUAL);
		setIsModeSelected(true);
		setEntryMode(ENTRY_MODES.AUTOMATIC);
		setShowAutomaticUpload(true);
		setActiveStep(STEPS.METHOD);
		if (fileInputRef.current) fileInputRef.current.value = "";
	};

	const handleSwitchToManual = () => {
		// Conserva el archivo (si lo hay) para el envío final, pero descarta
		// cualquier metadato de la extracción automática.
		setEntryMode(ENTRY_MODES.MANUAL);
		setShowAutomaticUpload(false);
		setExtractionError(null);
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setActiveStep(STEPS.REVIEW);
	};

	// ------------------------------------------------------------------
	// Navegación entre pasos
	// ------------------------------------------------------------------

	const handleEntryModeChange = (mode) => {
		setEntryMode(mode);
		setIsModeSelected(true);
		setShowAutomaticUpload(false);
		clearErrors("fiscal_certificate");
		setExtractionError(null);

		if (uploadedFile) {
			setUploadedFile(null);
			setExtractedData(null);
			setMissingFields([]);
			setWarnings([]);
			setData("fiscal_certificate", null);
		}
	};

	const handleBackToModeSelection = () => {
		if (processingPdf) return;
		setIsModeSelected(false);
		setShowAutomaticUpload(false);
		setUploadedFile(null);
		setData("fiscal_certificate", null);
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setExtractionError(null);
		clearErrors();
	};

	const handleNextStep = () => {
		if (activeStep === STEPS.ELIGIBILITY) {
			if (taxPersonType !== TAX_PERSON_TYPES.INDIVIDUAL) {
				setInfoMessage({
					type: "error",
					message:
						"Para continuar, confirma que el perfil fiscal corresponde a una persona física.",
				});
				return;
			}

			setInfoMessage(null);
			setActiveStep(STEPS.METHOD);
			return;
		}

		if (activeStep !== STEPS.METHOD) return;

		if (!isModeSelected) {
			setInfoMessage({
				type: "error",
				message: "Selecciona un método para ingresar tus datos.",
			});
			return;
		}

		if (entryMode === ENTRY_MODES.MANUAL) {
			setInfoMessage(null);
			setActiveStep(STEPS.REVIEW);
			return;
		}

		setInfoMessage(null);
		setShowAutomaticUpload(true);
	};

	const handleBackFromReview = () => {
		if (isSaving) return;
		if (cachedEditMode && !requireCertificate) {
			requestClose();
			return;
		}
		setEntryMode(ENTRY_MODES.AUTOMATIC);
		setShowAutomaticUpload(true);
		setActiveStep(STEPS.METHOD);
	};

	const handleReplaceCertificate = () => {
		if (!cachedEditMode && entryMode === ENTRY_MODES.AUTOMATIC) {
			if (processingPdf) {
				abortExtractionSilently();
			}
			setUploadedFile(null);
			setData("fiscal_certificate", null);
			setExtractedData(null);
			setMissingFields([]);
			setWarnings([]);
			setExtractionError(null);
			setData("confirm_data", false);
			clearErrors("fiscal_certificate");
			setShowAutomaticUpload(true);
			setActiveStep(STEPS.METHOD);
			return;
		}
		manualFileInputRef.current?.click();
	};

	// ------------------------------------------------------------------
	// Cierre / descarte
	// ------------------------------------------------------------------

	const isDirty = () => {
		if (uploadedFile) return true;
		if (extractedData) return true;
		if (extractionError) return true;

		if (cachedEditMode && initialFormSnapshotRef.current) {
			const initial = initialFormSnapshotRef.current;
			return (
				data.name !== initial.name ||
				data.rfc !== initial.rfc ||
				data.zipcode !== initial.zipcode ||
				data.tax_regime !== initial.tax_regime ||
				(data.cfdi_use || "G03") !== (initial.cfdi_use || "G03")
			);
		}

		return !!(data.name || data.rfc || data.zipcode || data.tax_regime);
	};

	const closeDialog = () => {
		abortExtractionSilently();
		setShowDiscardConfirm(false);
		setUploadedFile(null);
		setExtractedData(null);
		setMissingFields([]);
		setWarnings([]);
		setExtractionError(null);
		setInfoMessage(null);
		clearErrors();
		setActiveStep(STEPS.METHOD);
		setTaxPersonType(TAX_PERSON_TYPES.INDIVIDUAL);
		setEntryMode(ENTRY_MODES.AUTOMATIC);
		setIsModeSelected(true);
		setShowAutomaticUpload(true);
		initialFormSnapshotRef.current = null;

		if (callbackMode && onClose) {
			onClose();
			return;
		}

		router.get(
			route("tax-profiles.index"),
			{},
			{ preserveState: true, preserveScroll: true },
		);
	};

	const requestClose = () => {
		if (processingPdf || isSaving) return;

		if (isDirty()) {
			setShowDiscardConfirm(true);
			return;
		}

		closeDialog();
	};

	// ------------------------------------------------------------------
	// Guardado (tax-profiles.store / tax-profiles.update)
	// ------------------------------------------------------------------

	const submit = async (e) => {
		e.preventDefault();

		if (activeStep !== STEPS.REVIEW) {
			handleNextStep();
			return;
		}

		if (isSaving || saveInFlightRef.current) return;

		setInfoMessage(null);
		clearErrors();

		const requiredFields = {
			name: data.name,
			rfc: data.rfc,
			zipcode: data.zipcode,
			tax_regime: data.tax_regime,
		};

		const missingRequired = Object.entries(requiredFields)
			.filter(([, value]) => !value)
			.map(([key]) => key);

		if (missingRequired.length > 0) {
			missingRequired.forEach((field) =>
				setError(field, "Este campo es requerido"),
			);
			setInfoMessage({
				type: "error",
				message:
					"Completa todos los campos requeridos antes de continuar.",
			});
			return;
		}

		const rfcClassification = classifyRfcForIndividualProfile(data.rfc);
		if (rfcClassification !== "individual") {
			setError(
				"rfc",
				rfcHintMessage(data.rfc) || "Formato de RFC inválido.",
			);
			setInfoMessage({
				type: "error",
				message: "Verifica el formato de tu RFC.",
			});
			return;
		}

		if (!/^\d{5}$/.test(data.zipcode)) {
			setError("zipcode", "Debe tener 5 dígitos");
			setInfoMessage({
				type: "error",
				message: "El código postal debe tener 5 dígitos.",
			});
			return;
		}

		const certificateFile =
			data.fiscal_certificate instanceof File
				? data.fiscal_certificate
				: uploadedFile instanceof File
					? uploadedFile
					: null;

		if ((!cachedEditMode || requireCertificate) && !certificateFile) {
			setError("fiscal_certificate", "Debe subir una constancia fiscal");
			setInfoMessage({
				type: "error",
				message: "Debe subir una constancia fiscal.",
			});
			return;
		}

		// Guardar desde la revisión equivale a confirmar los datos extraídos.
		const confirmFlag = Boolean(extractedData) || Boolean(data.confirm_data);

		saveInFlightRef.current = true;
		setIsSaving(true);
		setSaveStep("Validando datos...");

		await new Promise((resolve) => {
			requestAnimationFrame(() => requestAnimationFrame(resolve));
		});

		try {
			const formData = new FormData();
			formData.append("name", data.name);
			formData.append("rfc", data.rfc);
			formData.append("zipcode", data.zipcode);
			formData.append("tax_regime", data.tax_regime);
			formData.append("cfdi_use", data.cfdi_use || "G03");

			if (certificateFile) {
				formData.append("fiscal_certificate", certificateFile);
			}

			formData.append("confirm_data", confirmFlag ? "1" : "0");

			const storeExtracted = buildStoreExtractedData();
			if (storeExtracted) {
				formData.append(
					"extracted_data",
					JSON.stringify(storeExtracted),
				);
			}

			const csrfToken = document.querySelector(
				'meta[name="csrf-token"]',
			)?.content;
			if (csrfToken) {
				formData.append("_token", csrfToken);
			}

			let url = storeUrl || route("tax-profiles.store");
			let method = "POST";

			if (adminMode && cachedEditMode && cachedTaxProfile && updateUrl) {
				formData.append("_method", "PUT");
				url = updateUrl;
			} else if (!adminMode && cachedEditMode && cachedTaxProfile) {
				formData.append("_method", "PUT");
				url = route("tax-profiles.update", {
					tax_profile: cachedTaxProfile.id,
				});
			}

			setSaveStep("Enviando al servidor...");

			const response = await fetch(url, {
				method: method,
				body: formData,
				headers: {
					Accept: "application/json",
					"X-Requested-With": "XMLHttpRequest",
				},
			});

			const responseText = await response.text();

			try {
				const result = JSON.parse(responseText);

				if (response.ok && result.success) {
					const resolvedSuccessMessage =
						successMessage ||
						(cachedEditMode
							? "Tu perfil fiscal ha sido actualizado correctamente."
							: "Tu perfil fiscal ha sido creado correctamente.");

					setInfoMessage({
						type: "success",
						message: resolvedSuccessMessage,
					});

					if (embedded && onCreated) {
						onCreated({ ...(result.data || {}), ...(result.profile || {}) });
						return;
					}

					setTimeout(() => {
						if (adminMode && onCreated) {
							onCreated(result.data);
							return;
						}

						router.visit(route("tax-profiles.index"), {
							preserveState: true,
							preserveScroll: true,
						});
					}, 800);
				} else {
					if (result.errors) {
						Object.keys(result.errors).forEach((key) => {
							setError(key, result.errors[key][0]);
						});

						setInfoMessage({
							type: "error",
							message:
								"Por favor corrija los errores en el formulario.",
						});
					} else {
						const saveMessage = mapTaxProfileSaveErrorMessage({
							status: response.status,
							message: result.message,
						});

						setInfoMessage({
							type: "error",
							message: saveMessage,
						});

						if (
							typeof result.message === "string" &&
							result.message.toLowerCase().includes("rfc")
						) {
							setError("rfc", result.message);
						}
					}
				}
			} catch {
				if (response.ok) {
					setInfoMessage({
						type: "success",
						message: "La operación se completó correctamente.",
					});

					setTimeout(() => {
						router.visit(route("tax-profiles.index"), {
							preserveState: true,
							preserveScroll: true,
						});
					}, 1500);
				} else {
					setInfoMessage({
						type: "error",
						message: mapTaxProfileSaveErrorMessage({
							status: response.status,
						}),
					});
				}
			}
		} catch {
			setInfoMessage({
				type: "error",
				message: "Verifique su internet e intente nuevamente.",
			});
		} finally {
			setIsSaving(false);
			setSaveStep("");
			saveInFlightRef.current = false;
		}
	};

	// ------------------------------------------------------------------
	// Render: banner informativo genérico
	// ------------------------------------------------------------------

	const renderInfoMessage = () => {
		if (!infoMessage) return null;

		return (
			<div
				className={`rounded-lg p-4 ${
					infoMessage.type === "success"
						? "border border-green-200 bg-green-50"
						: infoMessage.type === "error"
							? "border border-red-200 bg-red-50"
							: "border border-yellow-200 bg-yellow-50"
				}`}
				role="alert"
			>
				<div className="flex items-start">
					{infoMessage.type === "success" ? (
						<CheckCircleIcon className="mr-2 h-5 w-5 shrink-0 text-green-400" />
					) : (
						<ExclamationTriangleIcon className="mr-2 h-5 w-5 shrink-0 text-red-400" />
					)}
					<div className="min-w-0 space-y-3">
						<span className="block font-medium">
							{infoMessage.message}
						</span>
					</div>
				</div>
			</div>
		);
	};

	// ------------------------------------------------------------------
	// Paso: confirmación de persona física
	// ------------------------------------------------------------------

	const renderEligibilityStep = () => {
		const isIndividual = taxPersonType === TAX_PERSON_TYPES.INDIVIDUAL;
		const isCompany = taxPersonType === TAX_PERSON_TYPES.COMPANY;

		return (
			<>
				<DialogTitle>
					{dialogTitle ||
						(cachedEditMode
							? "Actualizar perfil fiscal"
							: "Nuevo perfil fiscal")}
				</DialogTitle>
				<DialogDescription>
					Primero confirma el tipo de persona fiscal para tu factura.
				</DialogDescription>

				<DialogBody className="space-y-5 sm:space-y-6">
					<TaxProfilePhysicalPersonNotice />

					{renderInfoMessage()}

					<div className="space-y-3">
						<p className="text-base font-semibold text-slate-900 dark:text-white">
							¿Eres persona física?
						</p>
						<div
							className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4"
							role="group"
							aria-label="Tipo de persona fiscal"
						>
							<TaxProfilePersonTypeCard
								selected={isIndividual}
								onSelect={() => {
									setTaxPersonType(
										TAX_PERSON_TYPES.INDIVIDUAL,
									);
									setInfoMessage(null);
								}}
								title="Sí, soy persona física"
								subtitle="Puedes crear tu perfil fiscal y solicitar factura a tu nombre."
								tone="blue"
							/>
							<TaxProfilePersonTypeCard
								selected={isCompany}
								onSelect={() => {
									setTaxPersonType(TAX_PERSON_TYPES.COMPANY);
									setInfoMessage(null);
								}}
								title="No, soy persona moral"
								subtitle="Por ahora Famedic no registra perfiles fiscales de empresas."
								tone="slate"
							/>
						</div>
					</div>

					{isCompany && (
						<TaxProfileCompactAlert tone="blue">
							En este momento la facturación en Famedic está
							disponible para personas físicas. Si necesitas
							facturar como empresa, contáctanos para revisar
							alternativas.
						</TaxProfileCompactAlert>
					)}
				</DialogBody>

				<DialogActions>
					<Button
						autoFocus
						dusk="cancel"
						plain
						type="button"
						onClick={requestClose}
					>
						Cancelar
					</Button>
					<Button
						type="button"
						onClick={handleNextStep}
						disabled={!isIndividual}
					>
						Continuar
						<ChevronRightIcon className="ml-2 h-4 w-4" />
					</Button>
				</DialogActions>
			</>
		);
	};

	// ------------------------------------------------------------------
	// Paso: selección de modo de entrada
	// ------------------------------------------------------------------

	const renderModeSelectionStep = () => {
		return (
			<>
				<DialogTitle>
					{dialogTitle ||
						(cachedEditMode
							? "Actualizar perfil fiscal"
							: "Nuevo perfil fiscal")}
				</DialogTitle>
				<DialogDescription>
					{dialogDescription ||
						"Elige cómo quieres registrar tu información fiscal."}
				</DialogDescription>

				<DialogBody className="space-y-5 sm:space-y-6">
					<TaxProfilePhysicalPersonNotice />

					{renderInfoMessage()}

					<div
						className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:items-stretch sm:gap-4"
						role="group"
						aria-label="Método para registrar el perfil fiscal"
					>
						<TaxProfileEntryModeCard
							selected={
								isModeSelected &&
								entryMode === ENTRY_MODES.AUTOMATIC
							}
							onSelect={() =>
								handleEntryModeChange(ENTRY_MODES.AUTOMATIC)
							}
							icon={DocumentArrowUpIcon}
							title="Subir constancia fiscal"
							subtitle="La IA leerá tu PDF y extraerá tus datos automáticamente. Podrás revisarlos antes de guardar."
							features={[
								"Lectura asistida con IA",
								"Requiere un PDF legible de tu constancia",
							]}
							ctaLabel="Usar extracción automática"
							accent="blue"
							methodBadge={{
								label: "Lectura con IA",
								icon: "chip",
							}}
						/>
						<TaxProfileEntryModeCard
							selected={
								isModeSelected &&
								entryMode === ENTRY_MODES.MANUAL
							}
							onSelect={() =>
								handleEntryModeChange(ENTRY_MODES.MANUAL)
							}
							icon={PencilSquareIcon}
							title="Capturar datos manualmente"
							subtitle="Completa directamente la información de tu perfil fiscal."
							features={[
								"Captura paso a paso",
								"Deberás adjuntar tu constancia al guardar",
							]}
							ctaLabel="Capturar manualmente"
							accent="emerald"
							methodBadge={{
								label: "Captura manual",
								icon: "manual",
							}}
						/>
					</div>
				</DialogBody>

				<DialogActions>
					<Button
						autoFocus
						dusk="cancel"
						plain
						type="button"
						onClick={requestClose}
					>
						Cancelar
					</Button>
					<Button
						type="button"
						onClick={handleNextStep}
						disabled={!isModeSelected}
					>
						Continuar
						<ChevronRightIcon className="ml-2 h-4 w-4" />
					</Button>
				</DialogActions>
			</>
		);
	};

	// ------------------------------------------------------------------
	// Paso: constancia bloqueada (persona moral detectada)
	// ------------------------------------------------------------------

	const renderBlockedStep = () => {
		return (
			<>
				<DialogTitle>{extractionError.title}</DialogTitle>
				<DialogDescription>{extractionError.message}</DialogDescription>

				<DialogBody className="space-y-4">
					<TaxProfileCompactAlert tone="red">
						{extractionError.message}
					</TaxProfileCompactAlert>
				</DialogBody>

				<DialogActions>
					<Button
						dusk="cancel"
						plain
						type="button"
						onClick={requestClose}
					>
						Cancelar
					</Button>
					<Button type="button" onClick={handleRetryWithNewFile}>
						Cargar otra constancia
					</Button>
				</DialogActions>
			</>
		);
	};

	// ------------------------------------------------------------------
	// Paso: subir constancia (modo automático)
	// ------------------------------------------------------------------

	const renderUploadStep = () => {
		return (
			<>
				<DialogTitle>
					{dialogTitle ||
						(cachedEditMode
							? "Actualiza tu constancia fiscal"
							: "Sube tu constancia fiscal")}
				</DialogTitle>
				<DialogDescription>
					{cachedEditMode
						? "Necesitamos tu Constancia de Situación Fiscal vigente. Leeremos el PDF y podrás revisar tus datos antes de guardar."
						: "Elige el PDF de tu Constancia de Situación Fiscal. Leeremos tus datos para que solo tengas que revisarlos."}
				</DialogDescription>

				<DialogBody className="space-y-6">
					<TaxProfilePhysicalPersonNotice />

					{!uploadedFile && (
						<div
							role="button"
							tabIndex={0}
							aria-label="Zona para seleccionar o soltar la constancia fiscal en PDF"
							onDragOver={handleDragOver}
							onDragLeave={handleDragLeave}
							onDrop={handleDrop}
							onKeyDown={(e) => {
								if (e.key === "Enter" || e.key === " ") {
									e.preventDefault();
									fileInputRef.current?.click();
								}
							}}
							className={`rounded-xl border-2 border-dashed p-5 text-center sm:p-8 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-500 ${
								isDragging
									? "border-blue-400 bg-blue-50"
									: "border-slate-200 bg-slate-50/80 dark:border-slate-700 dark:bg-slate-800/40"
							}`}
						>
							<div className="mx-auto max-w-sm">
								<div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-blue-100">
									<ArrowUpTrayIcon className="h-6 w-6 text-blue-600" />
								</div>
								<p className="hidden text-base font-semibold text-slate-900 sm:block dark:text-white">
									Arrastra tu constancia aquí
								</p>
								<p className="mt-1 hidden text-sm text-slate-500 sm:block dark:text-slate-400">
									o selecciona el archivo PDF desde tu
									computadora
								</p>
								<p className="text-base font-semibold text-slate-900 sm:hidden dark:text-white">
									Elige tu constancia en PDF
								</p>
								<p className="mt-1 text-sm text-slate-500 sm:hidden dark:text-slate-400">
									Desde los archivos de tu celular
								</p>
								<Button
									type="button"
									onClick={() =>
										fileInputRef.current?.click()
									}
									className="mt-5 inline-flex items-center gap-2"
								>
									<ArrowUpTrayIcon className="h-4 w-4" />
									Seleccionar archivo
								</Button>
								<input
									ref={fileInputRef}
									type="file"
									className="hidden"
									accept="application/pdf"
									onChange={handleFileInputChange}
								/>
							</div>
							<div className="mt-4 border-t border-gray-200 pt-4 dark:border-slate-700">
								<p className="text-xs text-gray-500 dark:text-slate-400">
									Solo archivos PDF · Máximo{" "}
									{formatFileSize(MAX_TAX_CERTIFICATE_BYTES)}
								</p>
							</div>
						</div>
					)}

					{errors.fiscal_certificate && (
						<ErrorMessage>{errors.fiscal_certificate}</ErrorMessage>
					)}

					{!uploadedFile && (
						<div className="space-y-2 text-sm">
							<a
								href="https://wwwmat.sat.gob.mx/aplicacion/login/53027/genera-tu-constancia-de-situacion-fiscal"
								target="_blank"
								rel="noopener noreferrer"
								className="inline-flex min-h-11 items-center font-medium text-famedic-dark underline-offset-4 hover:underline dark:text-famedic-lime"
							>
								¿No tienes tu constancia? Descárgala en el SAT
							</a>
							<button
								type="button"
								onClick={handleSwitchToManual}
								className="block min-h-11 text-left text-slate-500 underline-offset-4 hover:text-slate-700 hover:underline dark:text-slate-400 dark:hover:text-slate-200"
							>
								Prefiero capturar mis datos manualmente (te pediremos el PDF al guardar)
							</button>
						</div>
					)}

					{uploadedFile && (
						<div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800/40">
							<div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
								<div className="flex min-w-0 items-center gap-3">
									<div className="shrink-0 rounded-lg bg-blue-100 p-2">
										<DocumentTextIcon className="h-6 w-6 text-blue-600" />
									</div>
									<div className="min-w-0">
										<p className="text-xs font-semibold uppercase tracking-wide text-blue-600 dark:text-blue-300">
											Constancia lista para leer
										</p>
										<p className="truncate text-sm font-medium text-slate-900 dark:text-white">
											{uploadedFile.name}
										</p>
										<p className="text-xs text-slate-500 dark:text-slate-400">
											{formatFileSize(uploadedFile.size)}
										</p>
									</div>
								</div>
								<button
									type="button"
									onClick={handleRemoveFile}
									disabled={processingPdf}
									className="self-start text-sm font-medium text-slate-500 underline-offset-4 hover:text-slate-700 hover:underline disabled:pointer-events-none disabled:opacity-50 dark:text-slate-400 dark:hover:text-slate-200"
								>
									Cambiar archivo
								</button>
							</div>

							{!processingPdf && !extractionError && (
								<div className="mt-5 rounded-lg border border-blue-100 bg-blue-50/70 p-4 dark:border-blue-500/20 dark:bg-blue-500/10">
									<div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
										<div className="min-w-0">
											<p className="text-sm font-semibold text-slate-900 dark:text-white">
												Lee la constancia
												automáticamente
											</p>
											<p className="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
												La IA extraerá los datos
												fiscales del PDF y después
												podrás revisarlos.
											</p>
										</div>
										<Button
											type="button"
											onClick={startExtraction}
											disabled={processingPdf}
											className="w-full shrink-0 sm:w-auto"
										>
											<SparklesIcon className="mr-2 h-4 w-4" />
											Leer constancia con IA
										</Button>
									</div>
									<div className="mt-4 border-t border-blue-100 pt-3 dark:border-blue-400/20">
										<button
											type="button"
											onClick={handleSwitchToManual}
											className="text-sm text-slate-500 underline-offset-4 hover:text-slate-700 hover:underline dark:text-slate-400 dark:hover:text-slate-200"
										>
											Prefiero capturar mis datos
											manualmente
										</button>
									</div>
								</div>
							)}

							{processingPdf && (
								<div className="mt-5 rounded-lg border border-blue-100 bg-blue-50/70 p-4 dark:border-blue-500/20 dark:bg-blue-500/10">
									<div className="flex items-center gap-3">
										<ArrowPathIcon
											className="h-5 w-5 shrink-0 animate-spin text-blue-600"
											aria-hidden
										/>
										<span
											role="status"
											aria-live="polite"
											className="text-sm font-medium text-slate-700 dark:text-slate-300"
										>
											{extractionMessage}
										</span>
									</div>
									<div className="mt-4 h-1.5 w-full overflow-hidden rounded-full bg-blue-100 dark:bg-slate-700">
										<div className="h-full w-full animate-pulse rounded-full bg-gradient-to-r from-blue-400 via-blue-600 to-blue-400" />
									</div>
									{showSlowNotice && (
										<p
											className="mt-3 text-xs text-amber-600 dark:text-amber-400"
											role="status"
											aria-live="polite"
										>
											Está tomando más tiempo de lo
											esperado. Puedes esperar, reintentar
											o capturar tus datos manualmente.
										</p>
									)}
								</div>
							)}
						</div>
					)}

					{extractionError &&
						extractionError.variant !== "blocked" && (
							<TaxProfileCompactAlert tone="red">
								<div className="space-y-2">
									<p className="font-medium">
										{extractionError.title}
									</p>
									<p>{extractionError.message}</p>
									<div className="flex flex-wrap gap-2 pt-1">
										{extractionError.allowRetry && (
											<Button
												type="button"
												outline
												onClick={startExtraction}
											>
												Reintentar
											</Button>
										)}
										{extractionError.allowManual && (
											<Button
												type="button"
												outline
												onClick={handleSwitchToManual}
											>
												Capturar manualmente
											</Button>
										)}
									</div>
								</div>
							</TaxProfileCompactAlert>
						)}
				</DialogBody>

				<DialogActions className={STICKY_ACTIONS_CLASSES}>
					<Button
						autoFocus
						dusk="cancel"
						plain
						type="button"
						onClick={requestClose}
						disabled={processingPdf}
					>
						Cancelar
					</Button>
				</DialogActions>
			</>
		);
	};

	// ------------------------------------------------------------------
	// Paso: revisar y confirmar (común a ambos modos y a edición)
	// ------------------------------------------------------------------

	const renderReviewStep = () => {
		const rfcClassification = classifyRfcForIndividualProfile(data.rfc);
		const rfcHint = !errors.rfc ? rfcHintMessage(data.rfc) : null;
		const rfcHintTone =
			rfcClassification === "moral" || rfcClassification === "invalid"
				? "text-red-600"
				: "text-amber-600";

		return (
			<>
				<DialogTitle>
					{!cachedEditMode && (
						<button
							type="button"
							onClick={handleBackFromReview}
							className="mb-2 flex items-center text-sm text-gray-500 hover:text-gray-700"
							disabled={isSaving}
						>
							<ArrowLeftIcon className="mr-1 h-4 w-4" />
							Volver
						</button>
					)}
					{cachedEditMode && !requireCertificate
						? "Actualiza tus datos fiscales"
						: "Revisa tus datos fiscales"}
				</DialogTitle>
				<DialogDescription>
					Revisa que los datos coincidan con tu Constancia de
					Situación Fiscal antes de guardar el perfil.
				</DialogDescription>

				<DialogBody className="space-y-6">

					{renderInfoMessage()}

					{warnings.length > 0 && (
						<TaxProfileCompactAlert tone="amber">
							<div className="space-y-1">
								<p className="font-medium">
									Revisa estos puntos antes de guardar:
								</p>
								<ul className="list-disc space-y-0.5 pl-4">
									{warnings.map((warning, index) => (
										<li key={index}>{warning}</li>
									))}
								</ul>
							</div>
						</TaxProfileCompactAlert>
					)}

					{missingFields.length > 0 && (
						<TaxProfileCompactAlert tone="amber">
							<div className="space-y-2">
								<p className="font-medium">
									No pudimos detectar estos campos
									automáticamente. Complétalos manualmente:
								</p>
								<div className="flex flex-wrap gap-2">
									{missingFields.map((field) => (
										<span
											key={field}
											className="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-500/20 dark:text-amber-200"
										>
											{FIELD_LABELS[field] || field}
											<span className="rounded-full bg-amber-200 px-1.5 text-[10px] font-semibold uppercase tracking-wide text-amber-900 dark:bg-amber-500/30 dark:text-amber-100">
												Pendiente
											</span>
										</span>
									))}
								</div>
							</div>
						</TaxProfileCompactAlert>
					)}

					{uploadedFile ? (
						<div className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/40">
							<div className="flex min-w-0 items-center gap-3">
								<div className="shrink-0 rounded-lg bg-blue-100 p-2">
									<DocumentTextIcon className="h-5 w-5 text-blue-600" />
								</div>
								<div className="min-w-0">
									<p className="truncate text-sm font-medium text-slate-900 dark:text-white">
										{uploadedFile.name}
									</p>
									<p className="text-xs text-slate-500 dark:text-slate-400">
										{formatFileSize(uploadedFile.size)}
									</p>
								</div>
							</div>
							<Button
								type="button"
								plain
								onClick={handleReplaceCertificate}
								disabled={isSaving}
							>
								Reemplazar constancia
							</Button>
							<input
								ref={manualFileInputRef}
								type="file"
								className="hidden"
								accept="application/pdf"
								onChange={handleManualFileInputChange}
							/>
						</div>
					) : (
						<div className="space-y-2">
							<div className="rounded-lg border-2 border-dashed border-gray-300 p-6 text-center dark:border-slate-700">
								<DocumentTextIcon className="mx-auto mb-3 h-10 w-10 text-gray-400" />
								<p className="mb-4 text-sm text-gray-600 dark:text-slate-400">
									{cachedEditMode
										? `Opcional: sube tu constancia fiscal en PDF (máximo ${formatFileSize(MAX_TAX_CERTIFICATE_BYTES)}) para reemplazar la actual.`
										: `Sube tu constancia fiscal en PDF (máximo ${formatFileSize(MAX_TAX_CERTIFICATE_BYTES)}).`}
								</p>
								<Button
									type="button"
									onClick={() =>
										manualFileInputRef.current?.click()
									}
									className="inline-flex items-center gap-2"
									disabled={isSaving}
								>
									<ArrowUpTrayIcon className="h-4 w-4" />
									Seleccionar archivo
								</Button>
								<input
									ref={manualFileInputRef}
									type="file"
									className="hidden"
									accept="application/pdf"
									onChange={handleManualFileInputChange}
								/>
							</div>
							{errors.fiscal_certificate && (
								<ErrorMessage>
									{errors.fiscal_certificate}
								</ErrorMessage>
							)}
						</div>
					)}

					<Field>
						<Label>Nombre *</Label>
						<Input
							dusk="name"
							required
							invalid={!!errors.name}
							value={data.name}
							onChange={(e) => {
								setData("name", e.target.value);
								clearErrors("name");
							}}
							type="text"
							autoComplete="given-name"
							disabled={isSaving}
							placeholder="Ej: Juan Pérez García"
						/>
						{errors.name && (
							<ErrorMessage>{errors.name}</ErrorMessage>
						)}
					</Field>

					<Field>
						<Label>RFC *</Label>
						<Input
							dusk="rfc"
							required
							invalid={!!errors.rfc}
							value={data.rfc}
							onChange={(e) => {
								setData(
									"rfc",
									normalizeRfcInput(e.target.value),
								);
								clearErrors("rfc");
							}}
							onBlur={() => {
								if (!data.rfc) return;
								if (
									classifyRfcForIndividualProfile(data.rfc) !==
									"individual"
								) {
									setError(
										"rfc",
										rfcHintMessage(data.rfc) ||
											"El RFC debe tener 13 caracteres con formato de persona física.",
									);
								}
							}}
							type="text"
							autoCapitalize="characters"
							autoCorrect="off"
							spellCheck={false}
							maxLength={13}
							disabled={isSaving}
							placeholder="Ej: XAXX010101000"
						/>
						{errors.rfc && (
							<ErrorMessage>{errors.rfc}</ErrorMessage>
						)}
						{rfcHint && (
							<p className={`mt-1 text-xs ${rfcHintTone}`}>
								{rfcHint}
							</p>
						)}
					</Field>

					<Field>
						<Label>Código postal *</Label>
						<Input
							dusk="zipcode"
							required
							invalid={!!errors.zipcode}
							type="text"
							inputMode="numeric"
							pattern="[0-9]*"
							maxLength={5}
							autoComplete="postal-code"
							value={data.zipcode}
							onBlur={() => {
								if (data.zipcode && !/^\d{5}$/.test(data.zipcode)) {
									setError(
										"zipcode",
										"El código postal debe tener exactamente 5 dígitos.",
									);
								}
							}}
							onChange={(e) => {
								const value = e.target.value
									.replace(/\D/g, "")
									.slice(0, 5);
								setData("zipcode", value);
								clearErrors("zipcode");
							}}
							disabled={isSaving}
							placeholder="Ej: 64000"
						/>
						{errors.zipcode && (
							<ErrorMessage>{errors.zipcode}</ErrorMessage>
						)}
					</Field>

					<Field>
						<Label>Régimen fiscal *</Label>
						<Listbox
							invalid={!!errors.tax_regime}
							placeholder="Selecciona un régimen fiscal"
							value={data.tax_regime}
							onChange={(value) => {
								setData("tax_regime", value);
								clearErrors("tax_regime");
							}}
							disabled={isSaving}
						>
							{data.tax_regime &&
								!(cachedTaxRegimes || {})[data.tax_regime] && (
									<ListboxOption value={data.tax_regime} disabled>
										<ListboxLabel>{`${data.tax_regime} - No disponible para personas físicas`}</ListboxLabel>
									</ListboxOption>
								)}
							{Object.keys(cachedTaxRegimes || {}).length > 0 ? (
								Object.entries(cachedTaxRegimes).map(
									([key, regimen]) => (
										<ListboxOption key={key} value={key}>
											<ListboxLabel>{`${key} - ${regimen?.name || "Desconocido"}`}</ListboxLabel>
										</ListboxOption>
									),
								)
							) : (
								<ListboxOption value="" disabled>
									<ListboxLabel>
										No hay regímenes fiscales disponibles
									</ListboxLabel>
								</ListboxOption>
							)}
						</Listbox>
						{errors.tax_regime && (
							<ErrorMessage>{errors.tax_regime}</ErrorMessage>
						)}
					</Field>

					{extractedData && (
						<p className="border-t border-slate-200 pt-4 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-400">
							Al guardar confirmas que los datos coinciden con tu
							Constancia de Situación Fiscal.
						</p>
					)}
				</DialogBody>

				<DialogActions className={STICKY_ACTIONS_CLASSES}>
					<Button
						plain
						type="button"
						onClick={handleBackFromReview}
						disabled={isSaving}
					>
						{cachedEditMode && !requireCertificate ? "Cancelar" : "Volver"}
					</Button>
					<Button
						dusk="saveTaxProfile"
						type="submit"
						disabled={isSaving}
						aria-busy={isSaving}
						aria-live="polite"
						className={`min-w-[11.5rem] transition-opacity ${
							isSaving ? "cursor-wait opacity-90" : ""
						}`}
					>
						{isSaving ? (
							<span className="inline-flex items-center justify-center gap-2">
								<ArrowPathIcon
									className="h-4 w-4 shrink-0 animate-spin"
									aria-hidden
								/>
								<span>Guardando...</span>
							</span>
						) : (
							<span>
								{cachedEditMode
									? "Guardar cambios"
									: extractedData
										? "Confirmar y guardar"
										: "Guardar perfil fiscal"}
							</span>
						)}
					</Button>
				</DialogActions>
			</>
		);
	};

	// ------------------------------------------------------------------
	// Overlay de guardado
	// ------------------------------------------------------------------

	const SavingProgress = () => (
		<div
			className="fixed inset-0 z-[200] flex items-center justify-center bg-slate-950/50 px-4 backdrop-blur-[2px]"
			role="alertdialog"
			aria-modal="true"
			aria-labelledby="saving-progress-title"
			aria-describedby="saving-progress-desc"
		>
			<div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-2xl dark:border-slate-700 dark:bg-slate-900">
				<div className="text-center">
					<div className="relative mx-auto mb-5 flex h-14 w-14 items-center justify-center">
						<span className="absolute inset-0 animate-ping rounded-full bg-blue-500/20" />
						<span className="relative flex h-14 w-14 items-center justify-center rounded-full bg-blue-500/10 ring-1 ring-blue-500/30">
							<ArrowPathIcon
								className="h-7 w-7 animate-spin text-blue-600 dark:text-blue-400"
								aria-hidden
							/>
						</span>
					</div>
					<h3
						id="saving-progress-title"
						className="text-lg font-semibold text-slate-900 dark:text-white"
					>
						{cachedEditMode
							? "Actualizando perfil fiscal..."
							: "Guardando perfil fiscal..."}
					</h3>
					<p
						id="saving-progress-desc"
						className="mt-2 text-sm text-slate-600 dark:text-slate-400"
					>
						{saveStep}
					</p>
					<div className="mt-5 h-1.5 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
						<div className="h-full w-full animate-pulse rounded-full bg-gradient-to-r from-blue-400 via-blue-600 to-blue-400 dark:from-blue-500 dark:via-blue-400 dark:to-blue-500" />
					</div>
					<p className="mt-4 text-xs text-slate-500 dark:text-slate-500">
						Por favor no cierres esta ventana
					</p>
				</div>
			</div>
		</div>
	);

	// ------------------------------------------------------------------
	// Render principal
	// ------------------------------------------------------------------

	const renderContent = () => {
		if (extractionError?.variant === "blocked") {
			return renderBlockedStep();
		}

		// Flujo de 2 pasos: ya no se muestran los pasos de "¿Eres persona física?"
		// ni de selección de método (quedan como código heredado sin usar).
		if (activeStep === STEPS.REVIEW) {
			return renderReviewStep();
		}

		return renderUploadStep();
	};

	return (
		<>
			{isSaving && <SavingProgress />}
			<Dialog
				size="3xl"
				className="max-sm:[--gutter:theme(spacing.5)]"
				open={isOpen}
				onClose={isSaving || processingPdf ? () => {} : requestClose}
			>
				<form dusk="taxProfileForm" onSubmit={submit}>
					<div className="relative border-b border-slate-200/80 pb-5 pt-1 sm:pt-0 dark:border-slate-800">
						<TaxProfileModalCloseButton
							onClose={requestClose}
							disabled={isSaving || processingPdf}
						/>
						<TaxProfileFormStepper
							activeStep={activeStep === STEPS.REVIEW ? 2 : 1}
						/>
					</div>

					{renderContent()}
				</form>
			</Dialog>

			<Alert
				open={showDiscardConfirm}
				onClose={() => setShowDiscardConfirm(false)}
			>
				<AlertTitle>¿Descartar los cambios?</AlertTitle>
				<AlertDescription>
					Si cierras, se descartarán los datos no guardados. ¿Deseas
					continuar?
				</AlertDescription>
				<AlertActions>
					<Button
						autoFocus
						plain
						type="button"
						onClick={() => setShowDiscardConfirm(false)}
					>
						Seguir editando
					</Button>
					<Button type="button" color="red" onClick={closeDialog}>
						Descartar
					</Button>
				</AlertActions>
			</Alert>
		</>
	);
}
