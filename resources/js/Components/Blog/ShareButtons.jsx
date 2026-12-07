import { useState } from "react";
import { LinkIcon, CheckIcon } from "@heroicons/react/20/solid";

function copyWithFallback(text) {
	if (navigator?.clipboard?.writeText) {
		return navigator.clipboard.writeText(text);
	}

	return new Promise((resolve, reject) => {
		try {
			const input = document.createElement("textarea");
			input.value = text;
			input.setAttribute("readonly", "");
			input.style.position = "absolute";
			input.style.left = "-9999px";
			document.body.appendChild(input);
			input.select();
			document.execCommand("copy");
			document.body.removeChild(input);
			resolve();
		} catch (error) {
			reject(error);
		}
	});
}

const buttonClass =
	"inline-flex items-center gap-2 rounded-full border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-700 transition hover:border-famedic-dark hover:text-famedic-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-famedic-light dark:border-white/20 dark:bg-transparent dark:text-zinc-200";

export default function ShareButtons({ share }) {
	const [status, setStatus] = useState("idle");

	if (!share) return null;

	const copy = async () => {
		try {
			await copyWithFallback(share.url);
			setStatus("copied");
		} catch {
			setStatus("error");
		}
		setTimeout(() => setStatus("idle"), 2500);
	};

	return (
		<div className="flex flex-wrap items-center gap-2">
			<span className="text-sm font-semibold text-zinc-700 dark:text-zinc-200">
				Compartir:
			</span>
			<button type="button" onClick={copy} className={buttonClass}>
				{status === "copied" ? (
					<CheckIcon className="size-4" aria-hidden="true" />
				) : (
					<LinkIcon className="size-4" aria-hidden="true" />
				)}
				{status === "copied"
					? "Enlace copiado"
					: status === "error"
						? "No se pudo copiar"
						: "Copiar enlace"}
			</button>
			<a
				href={share.whatsapp_url}
				target="_blank"
				rel="noopener noreferrer"
				className={buttonClass}
			>
				WhatsApp
				<span className="sr-only">(se abre en una pestaña nueva)</span>
			</a>
			<a
				href={share.facebook_url}
				target="_blank"
				rel="noopener noreferrer"
				className={buttonClass}
			>
				Facebook
				<span className="sr-only">(se abre en una pestaña nueva)</span>
			</a>
			<a
				href={share.x_url}
				target="_blank"
				rel="noopener noreferrer"
				className={buttonClass}
			>
				X
				<span className="sr-only">(se abre en una pestaña nueva)</span>
			</a>
			<span role="status" aria-live="polite" className="sr-only">
				{status === "copied" ? "Enlace copiado al portapapeles" : ""}
			</span>
		</div>
	);
}
