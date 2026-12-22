import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from "react";
import * as Headless from "@headlessui/react";
import clsx from "clsx";
import { Badge } from "@/Components/Catalyst/badge";
import { MagnifyingGlassIcon } from "@heroicons/react/24/outline";
import { filterCfdiOptions } from "@/lib/cfdiUses";

const GAP = 4;
const VIEWPORT_PADDING = 8;
const PREFERRED_MAX_HEIGHT = 320;
const MIN_PANEL_HEIGHT = 160;

/**
 * Selector de Uso de CFDI con buscador interno.
 *
 * Se ve igual que el Listbox de Catalyst, pero al abrirse muestra un campo de
 * búsqueda que filtra por clave o descripción (sin distinguir mayúsculas ni
 * acentos). Teclado: ↑/↓ recorren, Enter elige, Esc cierra.
 *
 * Posicionamiento: el panel se renderiza en portal (para no quedar recortado
 * por tarjetas con overflow-hidden, p. ej. el Sidebar) y se coloca a mano con
 * position: fixed respecto al botón. No usamos el prop "anchor" de Headless UI:
 * en Combobox ese anclaje toma como referencia el Combobox.Input, que aquí vive
 * dentro del propio panel, y el panel terminaba lejos del campo y saltando al
 * filtrar. La dirección (abajo/arriba) se decide al abrir y no cambia mientras
 * se escribe, así el panel no se mueve al cambiar la altura de la lista.
 */
export default function CfdiUseCombobox({
	options = [],
	unavailableOptions = [],
	unavailableLabel = null,
	value,
	onChange,
	disabled = false,
	invalid = false,
	placeholder = "Selecciona un uso de CFDI",
	"aria-label": ariaLabel = "Uso de CFDI",
}) {
	const [query, setQuery] = useState("");
	const inputRef = useRef(null);
	const buttonRef = useRef(null);
	const selected =
		[...options, ...unavailableOptions].find(
			(option) => option.value === value,
		) ?? null;
	const filtered = useMemo(
		() => filterCfdiOptions(options, query),
		[options, query],
	);
	const filteredUnavailable = useMemo(
		() => filterCfdiOptions(unavailableOptions, query),
		[unavailableOptions, query],
	);

	return (
		<Headless.Combobox
			value={value || null}
			onChange={(next) => {
				if (next) onChange(next);
			}}
			onClose={() => setQuery("")}
			disabled={disabled}
			invalid={invalid}
			immediate
		>
			{({ open }) => (
				<div className="relative">
					<Headless.ComboboxButton
						ref={buttonRef}
						data-slot="control"
						aria-label={ariaLabel}
						className={clsx([
							// Basic layout
							"group relative block w-full",
							// Background color + shadow applied to inset pseudo element, so shadow blends with border in light mode
							"before:absolute before:inset-px before:rounded-[calc(theme(borderRadius.lg)-1px)] before:bg-white before:shadow",
							// Background color is moved to control and shadow is removed in dark mode so hide `before` pseudo
							"dark:before:hidden",
							// Hide default focus styles
							"focus:outline-none",
							// Focus ring
							"after:pointer-events-none after:absolute after:inset-0 after:rounded-lg after:ring-inset after:ring-transparent after:data-[focus]:ring-2 after:data-[focus]:ring-famedic-dark dark:after:data-[focus]:ring-famedic-light",
							// Disabled state
							"data-[disabled]:opacity-50 before:data-[disabled]:bg-zinc-950/5 before:data-[disabled]:shadow-none",
						])}
					>
						<span
							className={clsx([
								// Basic layout
								"relative block w-full appearance-none rounded-lg py-[calc(theme(spacing[2.5])-1px)] sm:py-[calc(theme(spacing[1.5])-1px)]",
								// Set minimum height for when no value is selected
								"min-h-11 sm:min-h-9",
								// Horizontal padding
								"pl-[calc(theme(spacing[3.5])-1px)] pr-[calc(theme(spacing.7)-1px)] sm:pl-[calc(theme(spacing.3)-1px)]",
								// Typography
								"text-left text-base/6 text-zinc-950 sm:text-sm/6 dark:text-white forced-colors:text-[CanvasText]",
								// Border
								"border border-zinc-950/10 group-data-[hover]:border-zinc-950/20 dark:border-slate-800 dark:group-data-[hover]:border-slate-700",
								// Background color
								"bg-transparent dark:bg-slate-900",
								// Invalid state
								"group-data-[invalid]:border-red-500 group-data-[invalid]:group-data-[hover]:border-red-500 group-data-[invalid]:dark:border-red-600 group-data-[invalid]:data-[hover]:dark:border-red-600",
								// Disabled state
								"group-data-[disabled]:border-zinc-950/20 group-data-[disabled]:opacity-100 group-data-[disabled]:dark:border-white/15 group-data-[disabled]:dark:bg-white/[2.5%] dark:data-[hover]:group-data-[disabled]:border-white/15",
							])}
						>
							{selected ? (
								<span className="flex min-w-0 items-center">
									<span className="shrink-0 font-medium">
										{selected.label}
									</span>
									<span className="ml-2 flex min-w-0 flex-1 overflow-hidden text-zinc-500 dark:text-slate-400">
										<span className="flex-1 truncate">
											{selected.description}
										</span>
									</span>
									{selected.suggested && (
										<Badge color="lime" className="ml-2 shrink-0">
											Sugerido
										</Badge>
									)}
								</span>
							) : (
								<span className="block truncate text-zinc-500 dark:text-slate-500">
									{placeholder}
								</span>
							)}
						</span>
						<span className="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2">
							<svg
								className="size-5 stroke-zinc-500 group-data-[disabled]:stroke-zinc-600 sm:size-4 dark:stroke-slate-400 forced-colors:stroke-[CanvasText]"
								viewBox="0 0 16 16"
								aria-hidden="true"
								fill="none"
							>
								<path
									d="M5.75 10.75L8 13L10.25 10.75"
									strokeWidth={1.5}
									strokeLinecap="round"
									strokeLinejoin="round"
								/>
								<path
									d="M10.25 5.25L8 3L5.75 5.25"
									strokeWidth={1.5}
									strokeLinecap="round"
									strokeLinejoin="round"
								/>
							</svg>
						</span>
					</Headless.ComboboxButton>

					<PanelPositioner open={open} buttonRef={buttonRef} inputRef={inputRef}>
						{(panelStyle) => (
							<Headless.ComboboxOptions
								portal
								transition
								modal={false}
								style={panelStyle ?? { position: "fixed", visibility: "hidden" }}
								className={clsx(
									// Above Catalyst Dialog (z-[100001]) when portaled
									"z-[100002]",
									// Base styles: mismo ancho que el campo
									"isolate select-none rounded-xl p-1",
									// Invisible border that is only visible in `forced-colors` mode for accessibility purposes
									"outline outline-1 outline-transparent focus:outline-none",
									// Layout: buscador fijo arriba, lista con scroll
									"flex flex-col overflow-hidden",
									// Popover background
									"bg-white/95 backdrop-blur-xl dark:bg-slate-900/95",
									// Shadows
									"shadow-lg ring-1 ring-zinc-950/10 dark:ring-inset dark:ring-white/10",
									// Transitions
									"transition-opacity duration-100 ease-in data-[transition]:pointer-events-none data-[closed]:data-[leave]:opacity-0",
								)}
							>
								<div className="relative shrink-0 p-1 pb-1.5">
									<MagnifyingGlassIcon
										aria-hidden="true"
										className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-zinc-500 dark:text-slate-400"
									/>
									<Headless.ComboboxInput
										ref={inputRef}
										autoComplete="off"
										aria-label="Buscar uso de CFDI"
										placeholder="Buscar por clave o descripción…"
										value={query}
										onChange={(event) => setQuery(event.target.value)}
										className={clsx(
											"block w-full rounded-lg border py-2 pl-9 pr-3 text-base/6 sm:py-1.5 sm:text-sm/6",
											"border-zinc-950/10 bg-white text-zinc-950 placeholder:text-zinc-500",
											"focus:border-famedic-dark focus:outline-none focus:ring-2 focus:ring-famedic-dark/30",
											"dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:placeholder:text-slate-500",
											"dark:focus:border-famedic-lime dark:focus:ring-famedic-lime/30",
										)}
									/>
								</div>

								<div className="min-h-0 flex-1 scroll-py-1 overflow-y-auto overscroll-contain">
									{filtered.length === 0 && filteredUnavailable.length === 0 && (
										<p className="px-3 py-3 text-sm text-zinc-500 dark:text-slate-400">
											Sin resultados para “{query}”.
										</p>
									)}
									{filtered.map((option) => renderOption(option))}
									{filteredUnavailable.length > 0 && (
										<div
											role="presentation"
											className="mt-1 border-t border-zinc-200 px-3 pb-1 pt-2 text-xs font-semibold text-zinc-500 dark:border-slate-700 dark:text-slate-400"
										>
											{unavailableLabel || "Otros usos del catálogo"}
										</div>
									)}
									{filteredUnavailable.map((option) =>
										renderOption(option, true),
									)}
								</div>
							</Headless.ComboboxOptions>
						)}
					</PanelPositioner>
				</div>
			)}
		</Headless.Combobox>
	);
}

/** Una opción del listado; las del grupo "otros usos" llevan una nota sutil. */
function renderOption(option, isUnusual = false) {
	return (
		<Headless.ComboboxOption
			key={option.value}
			value={option.value}
			className={clsx(
				// Basic layout
				"group/option grid cursor-default grid-cols-[theme(spacing.5),1fr] items-baseline gap-x-2 rounded-lg py-2.5 pl-2 pr-3.5 sm:grid-cols-[theme(spacing.4),1fr] sm:py-1.5 sm:pl-1.5 sm:pr-3",
				// Typography
				"text-base/6 text-zinc-950 sm:text-sm/6 dark:text-white forced-colors:text-[CanvasText]",
				// Focus
				"outline-none data-[focus]:bg-famedic-dark data-[focus]:text-white dark:data-[focus]:bg-famedic-light",
				// Forced colors mode
				"forced-color-adjust-none forced-colors:data-[focus]:bg-[Highlight] forced-colors:data-[focus]:text-[HighlightText]",
				// Disabled
				"data-[disabled]:opacity-50 data-[disabled]:cursor-not-allowed",
			)}
		>
			<svg
				className="relative hidden size-5 self-center stroke-current group-data-[selected]/option:inline sm:size-4"
				viewBox="0 0 16 16"
				fill="none"
				aria-hidden="true"
			>
				<path
					d="M4 8.5l3 3L12 4"
					strokeWidth={1.5}
					strokeLinecap="round"
					strokeLinejoin="round"
				/>
			</svg>
			<span className="col-start-2 flex min-w-0 items-center">
				<span className="shrink-0 font-medium">
					{option.label}
				</span>
				<span className="ml-2 flex min-w-0 flex-1 overflow-hidden text-zinc-500 before:w-2 before:min-w-0 before:shrink group-data-[focus]/option:text-white dark:text-slate-400">
					<span className="flex-1 truncate">
						{option.description}
					</span>
				</span>
				{option.suggested && (
					<Badge color="lime" className="ml-2 shrink-0">
						Sugerido
					</Badge>
				)}
				{isUnusual && (
					<span className="ml-2 shrink-0 text-xs italic text-zinc-400 dark:text-slate-500">
						Verifica con tu contador
					</span>
				)}
			</span>
		</Headless.ComboboxOption>
	);
}

/**
 * Calcula la posición fija del panel respecto al botón y enfoca el buscador
 * sin desplazar la página.
 */
function PanelPositioner({ open, buttonRef, inputRef, children }) {
	const [style, setStyle] = useState(null);
	const placementRef = useRef(null);

	const update = useCallback(
		(choosePlacement) => {
			const button = buttonRef.current;
			if (!button) return;

			const rect = button.getBoundingClientRect();
			const viewportHeight =
				window.innerHeight || document.documentElement.clientHeight;
			const spaceBelow =
				viewportHeight - rect.bottom - GAP - VIEWPORT_PADDING;
			const spaceAbove = rect.top - GAP - VIEWPORT_PADDING;

			if (choosePlacement || !placementRef.current) {
				placementRef.current =
					spaceBelow < PREFERRED_MAX_HEIGHT && spaceAbove > spaceBelow
						? "top"
						: "bottom";
			}

			const above = placementRef.current === "top";
			const available = above ? spaceAbove : spaceBelow;
			const maxHeight = Math.max(
				MIN_PANEL_HEIGHT,
				Math.min(PREFERRED_MAX_HEIGHT, available),
			);

			const next = {
				position: "fixed",
				left: rect.left,
				width: rect.width,
				maxHeight,
				margin: 0,
			};
			if (above) {
				next.bottom = viewportHeight - rect.top + GAP;
				next.top = "auto";
			} else {
				next.top = rect.bottom + GAP;
				next.bottom = "auto";
			}

			setStyle((prev) =>
				prev &&
				prev.left === next.left &&
				prev.width === next.width &&
				prev.maxHeight === next.maxHeight &&
				prev.top === next.top &&
				prev.bottom === next.bottom
					? prev
					: next,
			);
		},
		[buttonRef],
	);

	useLayoutEffect(() => {
		if (!open) {
			placementRef.current = null;
			setStyle(null);
			return;
		}

		update(true);

		const onMove = () => update(false);
		// capture: también detecta scroll de contenedores internos (modales)
		window.addEventListener("scroll", onMove, true);
		window.addEventListener("resize", onMove);
		window.visualViewport?.addEventListener("resize", onMove);
		window.visualViewport?.addEventListener("scroll", onMove);

		return () => {
			window.removeEventListener("scroll", onMove, true);
			window.removeEventListener("resize", onMove);
			window.visualViewport?.removeEventListener("resize", onMove);
			window.visualViewport?.removeEventListener("scroll", onMove);
		};
	}, [open, update]);

	useEffect(() => {
		if (!open) return;
		const id = requestAnimationFrame(() =>
			inputRef.current?.focus({ preventScroll: true }),
		);
		return () => cancelAnimationFrame(id);
	}, [open, inputRef]);

	return children(style);
}
