import {
	MDXEditor,
	UndoRedo,
	BoldItalicUnderlineToggles,
	CreateLink,
	ListsToggle,
	Separator,
	toolbarPlugin,
	linkPlugin,
	linkDialogPlugin,
	listsPlugin,
	quotePlugin,
} from "@mdxeditor/editor";
import "@mdxeditor/editor/style.css";

/**
 * Texto con formato básico (negritas, cursivas, listas y enlaces). Reutiliza
 * MDXEditor, ya presente en el proyecto. Guarda Markdown; el servidor lo
 * convierte y sanitiza con lista blanca.
 */
export default function RichTextField({ id, value, onChange, label, invalid }) {
	return (
		<div
			className={`relative isolate rounded-lg border bg-white dark:bg-zinc-900 ${invalid ? "border-red-500" : "border-zinc-300 dark:border-white/15"}`}
		>
			<MDXEditor
				contentEditableClassName="prose prose-sm max-w-none min-h-[6rem] px-3 py-2"
				markdown={value || ""}
				onChange={onChange}
				aria-label={label}
				plugins={[
					listsPlugin(),
					quotePlugin(),
					linkPlugin(),
					linkDialogPlugin(),
					toolbarPlugin({
						toolbarContents: () => (
							<>
								<UndoRedo />
								<Separator />
								<BoldItalicUnderlineToggles options={["Bold", "Italic"]} />
								<Separator />
								<ListsToggle options={["bullet", "number"]} />
								<Separator />
								<CreateLink />
							</>
						),
					}),
				]}
			/>
			<input type="hidden" id={id} value={value || ""} readOnly />
		</div>
	);
}
