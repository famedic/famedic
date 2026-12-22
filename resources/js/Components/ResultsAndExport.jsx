import SearchResultsWithFilters from "@/Components/Admin/SearchResultsWithFilters";
import ExportDialog from "@/Components/ExportDialog";
import CustomersWithPatientsExportDialog from "@/Components/Admin/CustomersWithPatientsExportDialog";

export default function ResultsAndExport({
	paginatedData,
	filterBadges,
	canExport,
	filters,
	exportUrl,
	exportTitle,
	extraExports = [],
	patientsExport = null,
	hideAppliedFilters = false,
}) {
	return (
		<>
			<SearchResultsWithFilters
				paginatedData={paginatedData}
				filterBadges={hideAppliedFilters ? [] : filterBadges}
			/>
			<div className="flex flex-wrap items-center gap-2">
				<ExportDialog
					canExport={canExport}
					filters={filters}
					filterBadges={filterBadges}
					exportUrl={exportUrl}
					title={exportTitle}
				/>
				{extraExports.map((extraExport) => (
					<ExportDialog
						key={extraExport.exportUrl}
						canExport={canExport}
						filters={filters}
						filterBadges={filterBadges}
						exportUrl={extraExport.exportUrl}
						title={extraExport.exportTitle}
						buttonLabel={extraExport.buttonLabel}
					/>
				))}
				{patientsExport && (
					<CustomersWithPatientsExportDialog
						canExport={canExport}
						exportUrl={patientsExport.exportUrl}
						initialFilters={patientsExport.initialFilters}
					/>
				)}
			</div>
		</>
	);
}