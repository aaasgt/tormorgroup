<?php
$serviceBaseUrl = ROOT . '/' . rawurlencode((string)$admin_route) . '/' . rawurlencode((string)$plugin_route) . '/other-services';
$serviceFilters = [
	'search' => (string)($serviceSearch ?? ''),
	'status' => (string)($serviceStatusFilter ?? ''),
	'service_type' => (string)($serviceTypeFilter ?? ''),
	'date_from' => (string)($serviceDateFrom ?? ''),
	'date_to' => (string)($serviceDateTo ?? ''),
];
$servicePageUrl = static function(int $page) use ($serviceBaseUrl, $serviceFilters): string {
	$params = array_filter($serviceFilters, static fn($value) => $value !== '');
	$params['page'] = $page;
	return $serviceBaseUrl . '?' . http_build_query($params);
};
$serviceTotalRows = (int)($serviceTotalRows ?? count($otherServices ?? []));
$servicePage = (int)($servicePage ?? 1);
$serviceTotalPages = (int)($serviceTotalPages ?? 1);
$servicePageSize = (int)($servicePageSize ?? 25);
$serviceMetrics = $serviceMetrics ?? (object)['total_requests' => 0, 'total_fees' => 0, 'pending_count' => 0, 'complete_count' => 0];
$serviceStatuses = [
	'' => 'All statuses',
	'pending' => 'Pending',
	'complete' => 'Complete',
	'not_complete' => 'Not complete',
];
?>
<style>
	.other-service-metric{height:100%;border:1px solid var(--bs-border-color);border-radius:1rem;background:var(--bs-body-bg);box-shadow:0 .45rem 1.4rem rgba(15,23,42,.06);transition:transform .18s ease,box-shadow .18s ease}
	.other-service-metric:hover{transform:translateY(-2px);box-shadow:0 .8rem 1.8rem rgba(15,23,42,.1)}
	.other-service-metric-icon{width:2.7rem;height:2.7rem;display:grid;place-items:center;border-radius:.9rem;background:rgba(13,110,253,.1);color:var(--bs-primary)}
	.other-service-filter-card,.other-service-table-card{border:1px solid var(--bs-border-color);border-radius:1rem;overflow:hidden}
	.other-service-status-choice{border-radius:999px}
	.other-service-status-choice.active{box-shadow:0 4px 12px rgba(13,110,253,.16)}
	.other-service-table-card .table thead th{white-space:nowrap;background:var(--bs-tertiary-bg);font-size:.77rem;letter-spacing:.045em;text-transform:uppercase;color:var(--bs-secondary-color)}
	.other-service-table-card tbody tr{transition:background-color .15s ease}
	.other-service-table-card tbody tr:hover{background:rgba(13,110,253,.035)}
	.other-service-table-card td[data-label="Service"] .fa-solid{display:inline-grid;width:2rem;height:2rem;place-items:center;border-radius:.7rem;background:rgba(13,110,253,.1)}
	.other-service-pagination .page-link{border-radius:.6rem;margin:0 .12rem}
	.other-service-pagination{max-width:100%;overflow-x:auto}
	.other-service-pagination .pagination{flex-wrap:nowrap}
	.select2-container{width:100%!important}
	.select2-container--default .select2-selection--single{height:44px;border:1px solid var(--bs-border-color);border-radius:.7rem;background:var(--bs-body-bg);transition:border-color .15s ease,box-shadow .15s ease}
	.select2-container--default .select2-selection--single .select2-selection__rendered{line-height:42px;color:var(--bs-body-color);padding-left:.85rem}
	.select2-container--default .select2-selection--single .select2-selection__arrow{height:42px;right:.45rem}
	.select2-container--default.select2-container--focus .select2-selection--single,.select2-container--default.select2-container--open .select2-selection--single{border-color:var(--bs-primary);box-shadow:0 0 0 .2rem rgba(var(--bs-primary-rgb),.14)}
	.select2-dropdown{border:1px solid var(--bs-border-color);border-radius:.75rem;background:var(--bs-body-bg);color:var(--bs-body-color);box-shadow:0 1rem 2rem rgba(15,23,42,.16);overflow:hidden}
	.select2-container--default .select2-search--dropdown .select2-search__field{border:1px solid var(--bs-border-color);border-radius:.5rem;background:var(--bs-body-bg);color:var(--bs-body-color);padding:.5rem .7rem}
	.select2-container--default .select2-results__option{background:var(--bs-body-bg);color:var(--bs-body-color);padding:.6rem .8rem}
	.select2-container--default .select2-results__option--selectable{transition:background-color .14s ease,color .14s ease}
	.select2-container--default .select2-results__option--selectable:hover,.select2-container--default .select2-results__option--highlighted.select2-results__option--selectable{background:var(--bs-primary)!important;color:#fff!important}
	.other-service-select2-option{display:inline-flex;align-items:center;gap:.65rem}
	.other-service-select2-option i{width:1rem;text-align:center;color:var(--bs-primary)}
	.select2-container--default .select2-results__option--highlighted.select2-results__option--selectable .other-service-select2-option i,.select2-container--default .select2-results__option--selectable:hover .other-service-select2-option i{color:#fff!important}
	html[data-bs-theme="dark"] .select2-dropdown,body[data-bs-theme="dark"] .select2-dropdown{border-color:#475569;background:#111827;color:#e5e7eb}
	html[data-bs-theme="dark"] .select2-container--default .select2-selection--single,body[data-bs-theme="dark"] .select2-container--default .select2-selection--single{border-color:#475569;background:#111827;color:#e5e7eb}
	html[data-bs-theme="dark"] .select2-container--default .select2-selection--single .select2-selection__rendered,body[data-bs-theme="dark"] .select2-container--default .select2-selection--single .select2-selection__rendered{color:#e5e7eb}
	html[data-bs-theme="dark"] .select2-container--default .select2-results__option,body[data-bs-theme="dark"] .select2-container--default .select2-results__option{background:#111827;color:#e5e7eb}
	html[data-bs-theme="dark"] .select2-container--default .select2-results__option--selectable:hover,html[data-bs-theme="dark"] .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable,body[data-bs-theme="dark"] .select2-container--default .select2-results__option--selectable:hover,body[data-bs-theme="dark"] .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable{background:#1d4ed8!important;color:#fff!important}
	html[data-bs-theme="dark"] .select2-container--default .select2-search--dropdown .select2-search__field,body[data-bs-theme="dark"] .select2-container--default .select2-search--dropdown .select2-search__field{border-color:#475569;background:#0b1220;color:#e5e7eb}
	html[data-bs-theme="dark"] .other-service-select2-option i,body[data-bs-theme="dark"] .other-service-select2-option i{color:#93c5fd}
	#otherServiceResultsCard[aria-busy="true"]{opacity:.68;pointer-events:none;transition:opacity .15s ease}
	#otherServiceLoading:not([hidden]){display:inline-flex;align-items:center;gap:.5rem}
	@media(max-width:767.98px){
		.other-service-page-heading{align-items:flex-start!important}
		.other-service-page-actions{width:100%}
		.other-service-page-actions .btn{flex:1;min-height:44px}
		#otherServiceFilters .form-control,#otherServiceFilters .form-select{min-height:44px}
		.other-service-status-choice{min-height:40px;padding-inline:.85rem}
		.other-service-metric{border-radius:.85rem}
		.other-service-metric .h3{font-size:clamp(1.05rem,4.2vw,1.45rem);overflow-wrap:anywhere}
		.other-service-table-card .table-responsive{overflow:visible}
		.other-service-table-card .table{border-collapse:separate;border-spacing:0}
		.other-service-table-card .table thead{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
		.other-service-table-card .table tbody{display:grid;gap:.75rem;padding:.25rem .75rem .75rem}
		.other-service-table-card .table tbody tr{position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.1rem .65rem;padding:.65rem .75rem;border:1px solid var(--bs-border-color);border-radius:.85rem;background:var(--bs-body-bg);box-shadow:0 .25rem .7rem rgba(15,23,42,.045)}
		.other-service-table-card .table tbody td{display:block;min-width:0;padding:.16rem .2rem;border:0!important;text-align:left!important;white-space:normal!important;overflow-wrap:anywhere}
		.other-service-table-card .table tbody td::before{display:block;margin-bottom:.08rem;color:var(--bs-secondary-color);font-size:.6rem;font-weight:800;letter-spacing:.065em;text-transform:uppercase;content:attr(data-label)}
		.other-service-table-card .table tbody td[data-label="Service"]{grid-column:1/-1;grid-row:1;display:grid;grid-template-columns:1.9rem minmax(0,1fr);align-items:center;gap:.5rem;padding-right:4.25rem!important}
		.other-service-table-card .table tbody td[data-label="Service"]::before,.other-service-table-card .table tbody td[data-label="Action"]::before{display:none}
		.other-service-table-card .table tbody td[data-label="Service"] .fa-solid{width:1.9rem;height:1.9rem}
		.other-service-service-name{display:-webkit-box;overflow:hidden;-webkit-box-orient:vertical;-webkit-line-clamp:2;font-size:.94rem;line-height:1.25}
		.other-service-table-card .table tbody td[data-label="Customer"]{grid-column:1;grid-row:2;font-size:.88rem}
		.other-service-table-card .table tbody td[data-label="Fee"]{grid-column:2;grid-row:2;text-align:right!important;font-size:.9rem}
		.other-service-table-card .table tbody td[data-label="Created"]{grid-column:1;grid-row:3;font-size:.76rem}
		.other-service-table-card .table tbody td[data-label="Status"]{grid-column:2;grid-row:3;justify-self:end}
		.other-service-table-card .table tbody td[data-label="Type / network"]{grid-column:1;grid-row:4;color:var(--bs-secondary-color);font-size:.72rem}
		.other-service-table-card .table tbody td[data-label="Created by"]{grid-column:2;grid-row:4;color:var(--bs-secondary-color);font-size:.72rem}
		.other-service-table-card .table tbody td[data-label="Action"]{position:absolute;top:.55rem;right:.55rem;width:auto;padding:0}
		.other-service-table-card .table tbody td[data-label="Action"] .btn{min-height:32px;padding:.25rem .55rem;border-radius:999px;font-size:.75rem}
		.other-service-table-card .card-footer{align-items:flex-start!important}
		.other-service-pagination{width:100%}
		.other-service-pagination .pagination{justify-content:flex-start}
		.other-service-pagination .page-link{min-width:38px;min-height:38px;display:grid;place-items:center}
	}
	@media(max-width:420px){
		.other-service-page-actions{display:grid!important;grid-template-columns:1fr}
		.other-service-metric{padding:.75rem!important}
		.other-service-metric-icon{width:2.2rem;height:2.2rem;border-radius:.7rem}
		.other-service-table-card .table tbody tr{padding:.55rem .65rem;gap:.08rem .4rem}
	}
	@media(prefers-reduced-motion:reduce){.other-service-metric,.other-service-table-card tbody tr{transition:none}}
</style>
<div class="container-fluid py-3 py-lg-4" id="otherServicesPage" data-service-url="<?=htmlspecialchars($serviceBaseUrl, ENT_QUOTES, 'UTF-8')?>">
	<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 other-service-page-heading">
		<div>
			<div class="small text-uppercase text-primary fw-bold mb-1"><i class="fa-solid fa-layer-group me-1" aria-hidden="true"></i>SIM operations</div>
			<h1 class="h3 mb-1">Other services</h1>
			<p class="text-muted mb-0">Monitor customer requests, collected fees, and service outcomes.</p>
		</div>
		<div class="d-flex flex-wrap gap-2 other-service-page-actions">
			<a class="btn btn-outline-secondary" href="<?=htmlspecialchars(ROOT . '/' . $admin_route . '/' . $plugin_route, ENT_QUOTES, 'UTF-8')?>"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i> Back to SIMs</a>
			<?php if(user_can('add_sim')):?>
				<a class="btn btn-primary" href="<?=htmlspecialchars($serviceBaseUrl . '/add', ENT_QUOTES, 'UTF-8')?>"><i class="fa-solid fa-plus me-1" aria-hidden="true"></i> New service</a>
			<?php endif?>
		</div>
	</div>

	<?php if(!empty($serviceSchemaError)):?>
		<div class="alert alert-danger" role="alert">Other-service requests are unavailable because their database table could not be prepared. Check the application error log or run the SIMs migrations.</div>
	<?php elseif(!user_can('view_sim') && !user_can('add_sim') && !user_can('edit_sim')):?>
		<div class="alert alert-danger text-center" role="alert">You do not have permission to view SIM service requests.</div>
	<?php elseif(!empty($serviceLoadError)):?>
		<div class="alert alert-danger" role="alert">Unable to load service requests right now. Please try again or contact an administrator.</div>
	<?php else:?>
		<div class="row g-3 mb-4">
			<div class="col-6 col-xl-3"><div class="other-service-metric p-3 p-lg-4"><div class="d-flex justify-content-between align-items-start"><div><div class="small text-muted mb-1">Matching requests</div><div class="h3 fw-bold mb-0" id="otherServiceMetricRequests"><?=number_format((int)($serviceMetrics->total_requests ?? 0))?></div></div><span class="other-service-metric-icon"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i></span></div></div></div>
			<div class="col-6 col-xl-3"><div class="other-service-metric p-3 p-lg-4"><div class="d-flex justify-content-between align-items-start"><div><div class="small text-muted mb-1">Fees collected</div><div class="h3 fw-bold mb-0 text-success" id="otherServiceMetricFees">GHS <?=number_format((float)($serviceMetrics->total_fees ?? 0), 2)?></div></div><span class="other-service-metric-icon text-success" style="background:rgba(25,135,84,.1)"><i class="fa-solid fa-coins" aria-hidden="true"></i></span></div></div></div>
			<div class="col-6 col-xl-3"><div class="other-service-metric p-3 p-lg-4"><div class="d-flex justify-content-between align-items-start"><div><div class="small text-muted mb-1">Pending</div><div class="h3 fw-bold mb-0 text-warning" id="otherServiceMetricPending"><?=number_format((int)($serviceMetrics->pending_count ?? 0))?></div></div><span class="other-service-metric-icon text-warning" style="background:rgba(255,193,7,.14)"><i class="fa-regular fa-clock" aria-hidden="true"></i></span></div></div></div>
			<div class="col-6 col-xl-3"><div class="other-service-metric p-3 p-lg-4"><div class="d-flex justify-content-between align-items-start"><div><div class="small text-muted mb-1">Completed</div><div class="h3 fw-bold mb-0 text-primary" id="otherServiceMetricCompleted"><?=number_format((int)($serviceMetrics->complete_count ?? 0))?></div></div><span class="other-service-metric-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span></div></div></div>
		</div>

		<div class="alert alert-danger d-none" id="otherServiceAsyncError" role="alert"></div>
		<form method="get" action="<?=htmlspecialchars($serviceBaseUrl, ENT_QUOTES, 'UTF-8')?>" class="card other-service-filter-card shadow-sm mb-3" id="otherServiceFilters">
			<div class="card-body p-3 p-lg-4">
				<div class="row g-3 align-items-end">
					<div class="col-12 col-lg-4">
						<label class="form-label small fw-semibold" for="otherServiceSearch">Search requests</label>
						<div class="input-group">
							<span class="input-group-text bg-body"><i class="fa-solid fa-magnifying-glass text-muted" aria-hidden="true"></i></span>
							<input class="form-control" type="search" id="otherServiceSearch" name="search" value="<?=htmlspecialchars($serviceSearch, ENT_QUOTES, 'UTF-8')?>" placeholder="Customer, service, or creator">
						</div>
					</div>
					<div class="col-12 col-md-6 col-lg-3">
						<label class="form-label small fw-semibold" for="otherServiceTypeFilter">Service type</label>
						<select class="form-select" id="otherServiceTypeFilter" name="service_type">
							<option value="">All service types</option>
							<?php foreach(sims_other_service_types() as $serviceTypeOption):?>
								<option value="<?=htmlspecialchars($serviceTypeOption, ENT_QUOTES, 'UTF-8')?>" data-icon="<?=htmlspecialchars(sims_other_service_type_icon($serviceTypeOption), ENT_QUOTES, 'UTF-8')?>" <?=$serviceTypeFilter === $serviceTypeOption ? 'selected' : ''?>><?=htmlspecialchars($serviceTypeOption, ENT_QUOTES, 'UTF-8')?></option>
							<?php endforeach?>
						</select>
					</div>
					<div class="col-6 col-md-3 col-lg-2">
						<label class="form-label small fw-semibold" for="otherServiceDateFrom">From</label>
						<input class="form-control" type="date" id="otherServiceDateFrom" name="date_from" value="<?=htmlspecialchars($serviceDateFrom, ENT_QUOTES, 'UTF-8')?>">
					</div>
					<div class="col-6 col-md-3 col-lg-2">
						<label class="form-label small fw-semibold" for="otherServiceDateTo">To</label>
						<input class="form-control" type="date" id="otherServiceDateTo" name="date_to" value="<?=htmlspecialchars($serviceDateTo, ENT_QUOTES, 'UTF-8')?>">
					</div>
					<div class="col-12 col-lg-1 d-grid">
						<button class="btn btn-primary" type="submit" aria-label="Apply filters"><i class="fa-solid fa-filter" aria-hidden="true"></i><span class="d-lg-none ms-2">Filter</span></button>
					</div>
					<div class="col-12">
						<div class="d-flex flex-wrap align-items-center gap-2" role="group" aria-label="Filter by status">
							<span class="small text-muted fw-semibold me-1">Status</span>
							<?php foreach($serviceStatuses as $statusValue => $statusLabel):?>
								<input class="btn-check" type="radio" name="status" id="otherServiceStatusFilter-<?=htmlspecialchars($statusValue !== '' ? $statusValue : 'all', ENT_QUOTES, 'UTF-8')?>" value="<?=htmlspecialchars($statusValue, ENT_QUOTES, 'UTF-8')?>" <?=$serviceStatusFilter === $statusValue ? 'checked' : ''?>>
								<label class="btn btn-sm btn-outline-secondary other-service-status-choice <?=$serviceStatusFilter === $statusValue ? 'active' : ''?>" for="otherServiceStatusFilter-<?=htmlspecialchars($statusValue !== '' ? $statusValue : 'all', ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8')?></label>
							<?php endforeach?>
						</div>
					</div>
				</div>
			</div>
			<div class="card-footer bg-body d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
				<span class="small text-muted"><span id="otherServiceFilterCount"><?=number_format($serviceTotalRows)?></span> matching requests · metrics update with filters</span>
				<button class="btn btn-link btn-sm p-0 text-decoration-none" type="button" id="otherServiceClearFilters"><i class="fa-solid fa-rotate-left me-1" aria-hidden="true"></i>Clear filters</button>
			</div>
		</form>

		<div class="card other-service-table-card shadow-sm" id="otherServiceResultsCard" aria-busy="false">
			<div class="card-header bg-body d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
				<div><h2 class="h5 mb-0">Service requests</h2><small class="text-muted">Recent activity and fee collection</small></div>
				<span class="badge rounded-pill bg-body border text-body"><span id="otherServiceHeaderCount"><?=number_format($serviceTotalRows)?></span> total</span>
				<span class="small text-primary" id="otherServiceLoading" role="status" hidden><span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Updating</span>
			</div>
			<div class="table-responsive">
				<table class="table table-hover align-middle mb-0">
					<thead><tr><th>Created</th><th>Customer</th><th>Service</th><th>Type / network</th><th class="text-end">Fee</th><th>Status</th><th>Created by</th><th class="text-end">Action</th></tr></thead>
					<tbody id="otherServiceRows">
						<?php if(!empty($otherServices)):?>
							<?php foreach($otherServices as $service):?>
								<?php
									$status = (string)($service->status ?? 'pending');
									$statusClass = match($status){'complete' => 'text-bg-success', 'not_complete' => 'text-bg-danger', default => 'text-bg-warning'};
									$typeOrNetwork = trim(implode(' · ', array_filter([(string)($service->sim_type ?? ''), (string)($service->network ?? '')])));
								?>
								<tr>
									<td class="text-nowrap" data-label="Created"><span class="fw-semibold"><?=htmlspecialchars(date('M j, Y', strtotime((string)$service->date_created)), ENT_QUOTES, 'UTF-8')?></span><small class="d-block text-muted"><?=htmlspecialchars(date('g:i A', strtotime((string)$service->date_created)), ENT_QUOTES, 'UTF-8')?></small></td>
									<td class="font-monospace" data-label="Customer"><?=htmlspecialchars((string)$service->customer_number, ENT_QUOTES, 'UTF-8')?></td>
									<td class="fw-semibold" data-label="Service"><i class="fa-solid <?=htmlspecialchars(sims_other_service_type_icon((string)$service->service_type), ENT_QUOTES, 'UTF-8')?> text-primary me-2" aria-hidden="true"></i><span class="other-service-service-name"><?=htmlspecialchars((string)$service->service_type, ENT_QUOTES, 'UTF-8')?></span></td>
									<td data-label="Type / network"><?=htmlspecialchars($typeOrNetwork !== '' ? $typeOrNetwork : '—', ENT_QUOTES, 'UTF-8')?></td>
									<td class="text-end text-nowrap fw-semibold" data-label="Fee">GHS <?=number_format((float)$service->service_fee, 2)?></td>
									<td data-label="Status"><span class="badge rounded-pill <?=$statusClass?>"><?=htmlspecialchars(ucwords(str_replace('_', ' ', $status)), ENT_QUOTES, 'UTF-8')?></span></td>
									<td data-label="Created by"><?=htmlspecialchars(trim((string)($service->creator_first_name ?? '') . ' ' . (string)($service->creator_last_name ?? '')) ?: 'Unknown', ENT_QUOTES, 'UTF-8')?></td>
									<td class="text-end" data-label="Action"><a class="btn btn-sm btn-outline-primary" href="<?=htmlspecialchars($serviceBaseUrl . '/view/' . (int)$service->id, ENT_QUOTES, 'UTF-8')?>">View <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i></a></td>
								</tr>
							<?php endforeach?>
						<?php else:?>
							<tr><td colspan="8" class="text-center py-5"><div class="text-muted mb-2"><i class="fa-regular fa-folder-open fa-2x" aria-hidden="true"></i></div><div class="fw-semibold"><?= $serviceTotalRows > 0 ? 'No requests match these filters' : 'No service requests yet' ?></div><small class="text-muted"><?= $serviceTotalRows > 0 ? 'Adjust the search or filters to see more results.' : 'Create a request to start tracking service fees.' ?></small></td></tr>
						<?php endif?>
					</tbody>
				</table>
			</div>
			<div class="card-footer bg-body d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
				<small class="text-muted" id="otherServicePageSummary" aria-live="polite">
					<?php if($serviceTotalRows > 0):?>
						Showing <?=number_format(($servicePage - 1) * $servicePageSize + 1)?>–<?=number_format(min($servicePage * $servicePageSize, $serviceTotalRows))?> of <?=number_format($serviceTotalRows)?>
					<?php else:?>Showing 0 requests<?php endif?>
				</small>
				<nav aria-label="Service request pages" id="otherServicePagination" data-total-pages="<?=$serviceTotalPages?>"><ul class="pagination pagination-sm other-service-pagination mb-0">
					<?php if($serviceTotalPages > 1):?>
						<li class="page-item <?=$servicePage <= 1 ? 'disabled' : ''?>"><a class="page-link" href="<?=htmlspecialchars($servicePageUrl(max(1, $servicePage - 1)), ENT_QUOTES, 'UTF-8')?>" aria-label="Previous page"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a></li>
						<?php
							$pageStart = max(1, $servicePage - 2);
							$pageEnd = min($serviceTotalPages, $servicePage + 2);
							if($pageStart > 1):?><li class="page-item"><a class="page-link" href="<?=htmlspecialchars($servicePageUrl(1), ENT_QUOTES, 'UTF-8')?>">1</a></li><?php if($pageStart > 2):?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; endif;
							for($pageNumber = $pageStart; $pageNumber <= $pageEnd; $pageNumber++):?>
								<li class="page-item <?=$pageNumber === $servicePage ? 'active' : ''?>"><a class="page-link" href="<?=htmlspecialchars($servicePageUrl($pageNumber), ENT_QUOTES, 'UTF-8')?>" <?=$pageNumber === $servicePage ? 'aria-current="page"' : ''?>><?=$pageNumber?></a></li>
							<?php endfor;
							if($pageEnd < $serviceTotalPages): if($pageEnd < $serviceTotalPages - 1):?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif;?><li class="page-item"><a class="page-link" href="<?=htmlspecialchars($servicePageUrl($serviceTotalPages), ENT_QUOTES, 'UTF-8')?>"><?=$serviceTotalPages?></a></li><?php endif;
						?>
						<li class="page-item <?=$servicePage >= $serviceTotalPages ? 'disabled' : ''?>"><a class="page-link" href="<?=htmlspecialchars($servicePageUrl(min($serviceTotalPages, $servicePage + 1)), ENT_QUOTES, 'UTF-8')?>" aria-label="Next page"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a></li>
					<?php endif?>
				</ul></nav>
			</div>
		</div>
	<?php endif?>
</div>
<script>
document.addEventListener('DOMContentLoaded', function(){
	const page = document.getElementById('otherServicesPage');
	const filterForm = document.getElementById('otherServiceFilters');
	const resultsCard = document.getElementById('otherServiceResultsCard');
	const errorAlert = document.getElementById('otherServiceAsyncError');
	const loading = document.getElementById('otherServiceLoading');
	const rowsBody = document.getElementById('otherServiceRows');
	const pagination = document.getElementById('otherServicePagination');
	const formatter = new Intl.NumberFormat('en-GH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
	const integerFormatter = new Intl.NumberFormat('en-GH');
	let activeController = null;
	let requestVersion = 0;
	let searchDebounce = null;

	function formatServiceType(option){
		if(!option.id) return option.text;
		const result = document.createElement('span');
		result.className = 'other-service-select2-option';
		const icon = document.createElement('i');
		icon.className = 'fa-solid ' + (option.element?.dataset.icon || 'fa-mobile-screen-button');
		icon.setAttribute('aria-hidden', 'true');
		const label = document.createElement('span');
		label.textContent = option.text;
		result.append(icon, label);
		return window.jQuery(result);
	}

	if(window.jQuery && window.jQuery.fn && window.jQuery.fn.select2){
		window.jQuery('#otherServiceTypeFilter').select2({
			width: '100%',
			placeholder: 'All service types',
			templateResult: formatServiceType,
			templateSelection: formatServiceType
		});
		window.jQuery('#otherServiceTypeFilter').on('change', () => loadData(1, 'replace'));
	}

	function currentFilters(){
		const filters = new URLSearchParams();
		for(const [key, value] of new FormData(filterForm).entries()){
			if(typeof value === 'string' && value !== '') filters.set(key, value);
		}
		return filters;
	}

	function buildUrl(pageNumber, isAjax){
		const url = new URL(page.dataset.serviceUrl, window.location.origin);
		url.search = currentFilters().toString();
		if(pageNumber > 1) url.searchParams.set('page', String(pageNumber));
		if(isAjax) url.searchParams.set('ajax', 'other_services');
		return url;
	}

	function setLoading(isLoading){
		loading.hidden = !isLoading;
		resultsCard.setAttribute('aria-busy', isLoading ? 'true' : 'false');
	}

	function makeCell(text, className, label){
		const cell = document.createElement('td');
		if(className) cell.className = className;
		if(label) cell.dataset.label = label;
		cell.textContent = text;
		return cell;
	}

	function renderRows(items, totalRows){
		rowsBody.replaceChildren();
		if(!items.length){
			const row = document.createElement('tr');
			const cell = document.createElement('td');
			cell.colSpan = 8;
			cell.className = 'text-center py-5';
			const icon = document.createElement('i');
			icon.className = 'fa-regular fa-folder-open fa-2x text-muted d-block mb-2';
			icon.setAttribute('aria-hidden', 'true');
			const title = document.createElement('span');
			title.className = 'fw-semibold d-block';
			title.textContent = totalRows ? 'No requests match these filters' : 'No service requests yet';
			const detail = document.createElement('small');
			detail.className = 'text-muted';
			detail.textContent = totalRows ? 'Adjust the search or filters to see more results.' : 'Create a request to start tracking service fees.';
			cell.append(icon, title, detail);
			row.appendChild(cell);
			rowsBody.appendChild(row);
			return;
		}

		const serviceIcons = {
			'Limit Expansion or Enhancement': 'fa-up-right-and-down-left-from-center',
			'MoMo Registration': 'fa-user-plus',
			'MTN MoMo Registration': 'fa-user-plus',
			'Telecel MoMo Registration': 'fa-user-plus',
			'MTN PIN change': 'fa-key',
			'MTN PIN reset (Subscriber & Agent)': 'fa-lock-open',
			'MTN SIM swap': 'fa-right-left',
			'MTN dormant activation (Subscriber & Agent)': 'fa-power-off',
			'MTN statement': 'fa-file-lines'
		};
		items.forEach(item => {
			const row = document.createElement('tr');
			const created = String(item.date_created || '');
			const dateCell = document.createElement('td');
			dateCell.className = 'text-nowrap';
			dateCell.dataset.label = 'Created';
			const dateLabel = document.createElement('span');
			dateLabel.className = 'fw-semibold';
			const timeLabel = document.createElement('small');
			timeLabel.className = 'd-block text-muted';
			const datePart = created.slice(0, 10);
			const timePart = created.slice(11, 16);
			const parsedDate = new Date(datePart + 'T00:00:00');
			dateLabel.textContent = Number.isNaN(parsedDate.getTime())
				? datePart
				: new Intl.DateTimeFormat('en-GH', {month: 'short', day: 'numeric', year: 'numeric'}).format(parsedDate);
			timeLabel.textContent = timePart ? new Intl.DateTimeFormat('en-GH', {hour: 'numeric', minute: '2-digit'}).format(new Date('2000-01-01T' + timePart + ':00')) : '';
			dateCell.append(dateLabel, timeLabel);
			row.append(dateCell, makeCell(String(item.customer_number || ''), 'font-monospace', 'Customer'));

			const serviceCell = document.createElement('td');
			serviceCell.className = 'fw-semibold';
			serviceCell.dataset.label = 'Service';
			const serviceIcon = document.createElement('i');
			serviceIcon.className = 'fa-solid ' + (serviceIcons[item.service_type] || 'fa-mobile-screen-button') + ' text-primary me-2';
			serviceIcon.setAttribute('aria-hidden', 'true');
			const serviceName = document.createElement('span');
			serviceName.className = 'other-service-service-name';
			serviceName.textContent = String(item.service_type || '');
			serviceCell.append(serviceIcon, serviceName);
			row.appendChild(serviceCell);

			const typeOrNetwork = [item.sim_type, item.network].filter(Boolean).join(' · ');
			row.appendChild(makeCell(typeOrNetwork || '—', '', 'Type / network'));
			row.appendChild(makeCell('GHS ' + formatter.format(Number(item.service_fee) || 0), 'text-end text-nowrap fw-semibold', 'Fee'));

			const status = String(item.status || 'pending');
			const statusCell = document.createElement('td');
			statusCell.dataset.label = 'Status';
			const statusBadge = document.createElement('span');
			statusBadge.className = 'badge rounded-pill ' + (status === 'complete' ? 'text-bg-success' : (status === 'not_complete' ? 'text-bg-danger' : 'text-bg-warning'));
			statusBadge.textContent = status.replaceAll('_', ' ').replace(/\b\w/g, character => character.toUpperCase());
			statusCell.appendChild(statusBadge);
			row.appendChild(statusCell);

			const creator = [item.creator_first_name, item.creator_last_name].filter(Boolean).join(' ').trim() || 'Unknown';
			row.appendChild(makeCell(creator, '', 'Created by'));
			const actionCell = document.createElement('td');
			actionCell.className = 'text-end';
			actionCell.dataset.label = 'Action';
			const actionLink = document.createElement('a');
			actionLink.className = 'btn btn-sm btn-outline-primary';
			actionLink.href = page.dataset.serviceUrl + '/view/' + encodeURIComponent(String(item.id));
			actionLink.append(document.createTextNode('View '));
			const arrow = document.createElement('i');
			arrow.className = 'fa-solid fa-arrow-right ms-1';
			arrow.setAttribute('aria-hidden', 'true');
			actionLink.appendChild(arrow);
			actionCell.appendChild(actionLink);
			row.appendChild(actionCell);
			rowsBody.appendChild(row);
		});
	}

	function makePageLink(label, targetPage, currentPage, disabled, iconClass){
		const item = document.createElement('li');
		item.className = 'page-item' + (disabled ? ' disabled' : '') + (targetPage === currentPage && !iconClass ? ' active' : '');
		if(disabled){
			const labelElement = document.createElement('span');
			labelElement.className = 'page-link';
			labelElement.textContent = label;
			item.appendChild(labelElement);
			return item;
		}
		const link = document.createElement('a');
		link.className = 'page-link';
		link.href = buildUrl(targetPage, false).toString();
		link.dataset.servicePage = String(targetPage);
		if(iconClass){
			link.setAttribute('aria-label', label);
			const icon = document.createElement('i');
			icon.className = iconClass;
			icon.setAttribute('aria-hidden', 'true');
			link.appendChild(icon);
		}else{
			link.textContent = label;
		}
		if(targetPage === currentPage && !iconClass) link.setAttribute('aria-current', 'page');
		item.appendChild(link);
		return item;
	}

	function renderPagination(state){
		const pageNumber = Number(state.page) || 1;
		const pageCount = Number(state.total_pages) || 1;
		pagination.dataset.totalPages = String(pageCount);
		const list = pagination.querySelector('ul');
		list.replaceChildren();
		if(pageCount <= 1) return;
		list.append(
			makePageLink('Previous page', pageNumber - 1, pageNumber, pageNumber <= 1, 'fa-solid fa-chevron-left')
		);
		const start = Math.max(1, pageNumber - 2);
		const end = Math.min(pageCount, pageNumber + 2);
		if(start > 1){
			list.appendChild(makePageLink('1', 1, pageNumber, false));
			if(start > 2){
				const gap = document.createElement('li');
				gap.className = 'page-item disabled';
				gap.innerHTML = '<span class="page-link">…</span>';
				list.appendChild(gap);
			}
		}
		for(let current = start; current <= end; current++) list.appendChild(makePageLink(String(current), current, pageNumber, false));
		if(end < pageCount){
			if(end < pageCount - 1){
				const gap = document.createElement('li');
				gap.className = 'page-item disabled';
				gap.innerHTML = '<span class="page-link">…</span>';
				list.appendChild(gap);
			}
			list.appendChild(makePageLink(String(pageCount), pageCount, pageNumber, false));
		}
		list.appendChild(makePageLink('Next page', pageNumber + 1, pageNumber, pageNumber >= pageCount, 'fa-solid fa-chevron-right'));
	}

	async function loadData(pageNumber, historyMode){
		const version = ++requestVersion;
		if(activeController) activeController.abort();
		activeController = new AbortController();
		const requestUrl = buildUrl(pageNumber, true);
		const displayUrl = buildUrl(pageNumber, false);
		setLoading(true);
		errorAlert.classList.add('d-none');
		if(historyMode === 'push') window.history.pushState({}, '', displayUrl);
		else if(historyMode === 'replace') window.history.replaceState({}, '', displayUrl);
		try{
			const response = await fetch(requestUrl, {
				credentials: 'same-origin',
				cache: 'no-store',
				signal: activeController.signal,
				headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
			});
			const payload = await response.json();
			if(!response.ok || !payload.success) throw new Error(payload.message || 'Unable to refresh service requests.');
			if(version !== requestVersion) return;
			const metrics = payload.metrics || {};
			const pageState = payload.pagination || {};
			window.history.replaceState({}, '', buildUrl(Number(pageState.page) || 1, false));
			document.getElementById('otherServiceMetricRequests').textContent = integerFormatter.format(Number(metrics.total_requests) || 0);
			document.getElementById('otherServiceMetricFees').textContent = 'GHS ' + formatter.format(Number(metrics.total_fees) || 0);
			document.getElementById('otherServiceMetricPending').textContent = integerFormatter.format(Number(metrics.pending_count) || 0);
			document.getElementById('otherServiceMetricCompleted').textContent = integerFormatter.format(Number(metrics.complete_count) || 0);
			document.getElementById('otherServiceFilterCount').textContent = integerFormatter.format(Number(pageState.total_rows) || 0);
			document.getElementById('otherServiceHeaderCount').textContent = integerFormatter.format(Number(pageState.total_rows) || 0);
			document.getElementById('otherServicePageSummary').textContent = pageState.total_rows
				? `Showing ${integerFormatter.format(pageState.from)}–${integerFormatter.format(pageState.to)} of ${integerFormatter.format(pageState.total_rows)}`
				: 'Showing 0 requests';
			renderRows(Array.isArray(payload.items) ? payload.items : [], Number(pageState.total_rows) || 0);
			renderPagination(pageState);
		}catch(error){
			if(error.name !== 'AbortError' && version === requestVersion){
				errorAlert.textContent = error.message || 'Unable to refresh service requests. Please try again.';
				errorAlert.classList.remove('d-none');
			}
		}finally{
			if(version === requestVersion) setLoading(false);
		}
	}

	filterForm.addEventListener('submit', event => {
		event.preventDefault();
		loadData(1, 'replace');
	});
	document.getElementById('otherServiceSearch').addEventListener('input', () => {
		window.clearTimeout(searchDebounce);
		searchDebounce = window.setTimeout(() => loadData(1, 'replace'), 250);
	});
	filterForm.querySelectorAll('input[type="date"],input[type="radio"]').forEach(input => {
		input.addEventListener('change', () => loadData(1, 'replace'));
	});
	document.getElementById('otherServiceClearFilters').addEventListener('click', () => {
		filterForm.reset();
		filterForm.querySelector('[name="search"]').value = '';
		filterForm.querySelector('[name="date_from"]').value = '';
		filterForm.querySelector('[name="date_to"]').value = '';
		filterForm.querySelector('[name="status"][value=""]').checked = true;
		window.jQuery?.('#otherServiceTypeFilter').val('').trigger('change.select2');
		loadData(1, 'replace');
	});
	pagination.addEventListener('click', event => {
		const link = event.target instanceof Element ? event.target.closest('a.page-link') : null;
		if(!link) return;
		event.preventDefault();
		const linkPage = Number(link.dataset.servicePage || new URL(link.href, window.location.origin).searchParams.get('page')) || 1;
		loadData(linkPage, 'push');
	});
	window.addEventListener('popstate', () => {
		const params = new URLSearchParams(window.location.search);
		filterForm.querySelector('[name="search"]').value = params.get('search') || '';
		filterForm.querySelector('[name="date_from"]').value = params.get('date_from') || '';
		filterForm.querySelector('[name="date_to"]').value = params.get('date_to') || '';
		const status = params.get('status') || '';
		const statusRadio = filterForm.querySelector(`[name="status"][value="${CSS.escape(status)}"]`);
		if(statusRadio) statusRadio.checked = true;
		window.jQuery?.('#otherServiceTypeFilter').val(params.get('service_type') || '').trigger('change.select2');
		loadData(Number(params.get('page')) || 1, 'none');
	});
	loadData(<?=max(1, $servicePage)?>, 'none');
});
</script>
