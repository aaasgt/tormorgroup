<?php
$serviceErrors = is_array($errors ?? null) ? $errors : [];
$serviceBaseUrl = ROOT . '/' . $admin_route . '/' . $plugin_route . '/other-services';
$oldServiceType = sims_other_service_type_label((string)old_value('service_type', ''));
$oldSimType = (string)old_value('sim_type', '');
$oldNetwork = (string)old_value('network', '');
?>
<style>
	.other-service-choice{border-radius:999px;padding:.45rem 1rem;font-weight:600;transition:all .16s ease}
	.other-service-choice.active{box-shadow:0 6px 16px rgba(13,110,253,.18)}
	.other-service-choice{min-height:42px}
	.other-service-calculator-trigger{cursor:pointer}
	.other-service-denomination-table td,.other-service-denomination-table th{vertical-align:middle}
	.other-service-denomination-table input{max-width:130px}
	.other-service-form-shell{max-width:960px}
	.other-service-form-card{border:1px solid var(--bs-border-color)!important;border-radius:1.15rem}
	.other-service-form-card-header{background:linear-gradient(135deg,rgba(13,110,253,.08),var(--bs-body-bg))}
	.other-service-form-icon{display:grid;flex:0 0 2.8rem;width:2.8rem;height:2.8rem;place-items:center;border:1px solid rgba(var(--bs-primary-rgb),.18);border-radius:.9rem;background:rgba(var(--bs-primary-rgb),.1);color:var(--bs-primary);font-size:1.1rem}
	.other-service-form-kicker{color:var(--bs-primary);font-size:.72rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase}
	.other-service-form-card .form-label{letter-spacing:.01em}
	.other-service-form-card .form-control,.other-service-form-card .form-select,.other-service-form-card .input-group-text{min-height:46px}
	.other-service-form-card .form-control:focus,.other-service-form-card .form-select:focus{box-shadow:0 0 0 .22rem rgba(var(--bs-primary-rgb),.14)}
	.other-service-fee-panel,.other-service-cash-panel{height:100%;padding:1rem;border:1px solid var(--bs-border-color);border-radius:.95rem;background:var(--bs-tertiary-bg)}
	.other-service-fee-panel{border-color:rgba(var(--bs-primary-rgb),.22);background:rgba(var(--bs-primary-rgb),.045)}
	.other-service-cash-panel{border-color:rgba(25,135,84,.24);background:rgba(25,135,84,.045)}
	.other-service-calculator-trigger .btn{min-width:46px}
	.other-service-form-card .card-footer{border-top:1px solid var(--bs-border-color)}
	.other-service-form-card .card-footer .btn{min-height:46px}
	#otherServiceCalculatorSummary{background-color:var(--bs-body-bg)}
	#otherServiceChangeModal .modal-header{background:linear-gradient(135deg,#fff7ed,#ffedd5);border-bottom-color:#fed7aa}
	#otherServiceChangeModal .currency-header-kicker{color:#c2410c}
	#otherServiceChangeModal .modal-title{color:#7c2d12}
	#otherServiceChangeModal .other-service-change-callout{display:flex;align-items:center;gap:1rem;margin-bottom:1rem;padding:1rem 1.15rem;border:1px solid #fdba74;border-radius:1rem;background:#fff7ed;color:#7c2d12}
	#otherServiceChangeModal .other-service-change-callout__icon{display:grid;flex:0 0 2.8rem;width:2.8rem;height:2.8rem;place-items:center;border-radius:.9rem;background:#ffedd5;color:#c2410c;font-size:1.2rem}
	#otherServiceChangeModal .other-service-change-callout__label{display:block;color:#9a3412;font-size:.72rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
	#otherServiceChangeModal .other-service-change-callout__amount{display:block;font-size:1.45rem;font-weight:800;font-variant-numeric:tabular-nums}
	html[data-bs-theme="dark"] #otherServiceChangeModal .modal-header,body[data-bs-theme="dark"] #otherServiceChangeModal .modal-header{background:linear-gradient(135deg,#29211b,#3a281c);border-bottom-color:#854d0e}
	html[data-bs-theme="dark"] #otherServiceChangeModal .currency-header-kicker,body[data-bs-theme="dark"] #otherServiceChangeModal .currency-header-kicker{color:#fdba74}
	html[data-bs-theme="dark"] #otherServiceChangeModal .modal-title,body[data-bs-theme="dark"] #otherServiceChangeModal .modal-title{color:#ffedd5}
	html[data-bs-theme="dark"] #otherServiceChangeModal .other-service-change-callout,body[data-bs-theme="dark"] #otherServiceChangeModal .other-service-change-callout{border-color:#854d0e;background:#29211b;color:#ffedd5}
	html[data-bs-theme="dark"] #otherServiceChangeModal .other-service-change-callout__icon,body[data-bs-theme="dark"] #otherServiceChangeModal .other-service-change-callout__icon{background:#3a281c;color:#fdba74}
	html[data-bs-theme="dark"] #otherServiceChangeModal .other-service-change-callout__label,body[data-bs-theme="dark"] #otherServiceChangeModal .other-service-change-callout__label{color:#fdba74}
	html[data-bs-theme="dark"] .other-service-form-card-header,body[data-bs-theme="dark"] .other-service-form-card-header{background:linear-gradient(135deg,rgba(59,130,246,.13),var(--bs-body-bg))}
	html[data-bs-theme="dark"] .other-service-fee-panel,body[data-bs-theme="dark"] .other-service-fee-panel{border-color:rgba(96,165,250,.32);background:rgba(59,130,246,.08)}
	html[data-bs-theme="dark"] .other-service-cash-panel,body[data-bs-theme="dark"] .other-service-cash-panel{border-color:rgba(74,222,128,.25);background:rgba(34,197,94,.07)}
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
	@media(max-width:767.98px){
		.other-service-form-page{padding:.75rem!important}
		.other-service-form-heading{align-items:flex-start!important}
		.other-service-form-heading .btn{min-height:42px}
		.other-service-form-card .card-body{padding:1rem!important}
		.other-service-form-card .card-header{padding:1rem!important}
		.other-service-form-card .card-footer{position:sticky;bottom:0;z-index:5;display:grid!important;grid-template-columns:1fr;gap:.7rem!important;padding:1rem!important;background:var(--bs-body-bg);background:color-mix(in srgb,var(--bs-body-bg) 92%,transparent);backdrop-filter:blur(12px)}
		.other-service-form-card .card-footer .btn{width:100%}
		.other-service-form-card .card-footer>span{text-align:center}
		.other-service-calculator-trigger{display:grid;grid-template-columns:42px minmax(0,1fr) 42px;gap:.45rem}
		.other-service-calculator-trigger .btn:first-child{grid-column:1;grid-row:1}
		.other-service-calculator-trigger .form-control{grid-column:2;grid-row:1;width:100%!important;min-width:0;flex:initial!important}
		.other-service-calculator-trigger .btn:last-child{grid-column:3;grid-row:1;width:42px;min-width:42px;height:42px;padding:0;justify-self:end}
		.other-service-calculator-trigger .btn:last-child span{display:none!important}
		.other-service-calculator-trigger .btn:last-child i{margin:0!important}
	}
	@media(max-width:575.98px){
		.other-service-change-callout{align-items:flex-start!important}
		#otherServiceChangeModal .other-service-change-callout__amount{font-size:1.25rem}
	}
</style>
<div class="container-fluid py-3 py-lg-4 other-service-form-page">
	<div class="mx-auto other-service-form-shell">
		<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 other-service-form-heading">
			<div>
				<div class="other-service-form-kicker mb-1"><i class="fa-solid fa-sparkles me-1" aria-hidden="true"></i>SIM operations</div>
				<h1 class="h3 mb-1">New Other Service</h1>
				<p class="text-muted mb-0">Capture the customer request, fee, and cash denominations.</p>
			</div>
			<a class="btn btn-outline-secondary rounded-pill px-3" href="<?=htmlspecialchars($serviceBaseUrl, ENT_QUOTES, 'UTF-8')?>"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>Back to requests</a>
		</div>

		<?php if($serviceErrors):?>
			<div class="alert alert-danger" role="alert">
				<strong>Please check the form:</strong>
				<ul class="mb-0 mt-2"><?php foreach($serviceErrors as $error):?><li><?=htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8')?></li><?php endforeach?></ul>
			</div>
		<?php endif?>

		<form method="post" action="<?=htmlspecialchars($serviceBaseUrl . '/add', ENT_QUOTES, 'UTF-8')?>" class="card shadow-sm other-service-form-card" id="otherServiceAddForm">
			<div class="card-header other-service-form-card-header px-4 py-3">
				<div class="d-flex align-items-center gap-3">
					<span class="other-service-form-icon"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i></span>
					<div><h2 class="h5 mb-1">Customer and service details</h2><small class="text-muted">Fields adapt to the selected service.</small></div>
				</div>
			</div>
			<div class="card-body p-4">
				<?=csrf()?>
				<div class="row g-3">
					<div class="col-md-6">
						<label class="form-label fw-semibold" for="otherServiceCustomerNumber">Customer number</label>
						<input class="form-control" type="tel" inputmode="tel" autocomplete="tel" id="otherServiceCustomerNumber" name="customer_number" value="<?=htmlspecialchars((string)old_value('customer_number', ''), ENT_QUOTES, 'UTF-8')?>" placeholder="e.g. 0241234567" required>
						<?php if(!empty($serviceErrors['customer_number'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['customer_number'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>
					<div class="col-md-6">
						<label class="form-label fw-semibold" for="otherServiceType">Service type</label>
						<select class="form-select" id="otherServiceType" name="service_type" required>
							<option value="">Choose a service</option>
							<?php foreach(sims_other_service_types() as $serviceType):?>
								<option value="<?=htmlspecialchars($serviceType, ENT_QUOTES, 'UTF-8')?>" data-icon="<?=htmlspecialchars(sims_other_service_type_icon($serviceType), ENT_QUOTES, 'UTF-8')?>" <?=$oldServiceType === $serviceType ? 'selected' : ''?>><?=htmlspecialchars($serviceType, ENT_QUOTES, 'UTF-8')?></option>
							<?php endforeach?>
						</select>
						<?php if(!empty($serviceErrors['service_type'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['service_type'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>

					<div class="col-md-6" id="otherServiceSimTypeGroup" hidden>
						<label class="form-label fw-semibold">SIM type</label>
						<input type="hidden" id="otherServiceSimType" name="sim_type" value="<?=htmlspecialchars($oldSimType, ENT_QUOTES, 'UTF-8')?>">
						<div class="d-flex flex-wrap gap-2" role="group" aria-label="SIM type">
							<?php foreach(['Subscriber', 'Agent', 'Merchant'] as $simType):?>
								<button type="button" class="btn btn-outline-primary other-service-choice js-service-choice <?=$oldSimType === $simType ? 'active' : ''?>" data-choice-group="simType" data-choice-value="<?=$simType?>" aria-pressed="<?=$oldSimType === $simType ? 'true' : 'false'?>"><?=$simType?></button>
							<?php endforeach?>
						</div>
						<?php if(!empty($serviceErrors['sim_type'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['sim_type'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>

					<div class="col-md-6" id="otherServiceAccountAmountGroup" hidden>
						<label class="form-label fw-semibold" for="otherServiceAccountAmount">Amount in account (GHS)</label>
						<input class="form-control" type="number" min="0" step="0.01" id="otherServiceAccountAmount" name="account_amount" value="<?=htmlspecialchars((string)old_value('account_amount', ''), ENT_QUOTES, 'UTF-8')?>" placeholder="0.00">
						<div class="form-text">GHS 500 or less: GHS 50 fee. Above GHS 500: 10% of account balance.</div>
						<?php if(!empty($serviceErrors['account_amount'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['account_amount'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>

					<div class="col-md-6" id="otherServiceCurrentLimitGroup" hidden>
						<label class="form-label fw-semibold" for="otherServiceCurrentLimit">Current limit (GHS)</label>
						<input class="form-control" type="number" min="0" step="0.01" id="otherServiceCurrentLimit" name="current_limit" value="<?=htmlspecialchars((string)old_value('current_limit', ''), ENT_QUOTES, 'UTF-8')?>" placeholder="e.g. 5000">
						<?php if(!empty($serviceErrors['current_limit'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['current_limit'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>
					<div class="col-md-6" id="otherServiceTargetLimitGroup" hidden>
						<label class="form-label fw-semibold" for="otherServiceTargetLimit">Requested new limit (GHS)</label>
						<input class="form-control" type="number" min="0.01" max="9999999999.99" step="0.01" id="otherServiceTargetLimit" name="target_limit" value="<?=htmlspecialchars((string)old_value('target_limit', ''), ENT_QUOTES, 'UTF-8')?>" placeholder="Enter requested limit">
						<div class="form-text">Up to GHS 10,000: GHS 50 · above GHS 10,000 to 15,000: GHS 70 · above GHS 15,000: GHS 100.</div>
						<?php if(!empty($serviceErrors['target_limit'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['target_limit'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>

					<div class="col-md-6" id="otherServiceNetworkGroup" hidden>
						<label class="form-label fw-semibold">Network</label>
						<input type="hidden" id="otherServiceNetwork" name="network" value="<?=htmlspecialchars($oldNetwork, ENT_QUOTES, 'UTF-8')?>">
						<div class="d-flex flex-wrap gap-2" role="group" aria-label="Network">
							<?php foreach(['MTN', 'Telecel', 'AT'] as $networkOption):?>
								<button type="button" class="btn btn-outline-primary other-service-choice js-service-choice <?=$oldNetwork === $networkOption ? 'active' : ''?>" data-choice-group="network" data-choice-value="<?=$networkOption?>" aria-pressed="<?=$oldNetwork === $networkOption ? 'true' : 'false'?>"><?=$networkOption?></button>
							<?php endforeach?>
						</div>
						<?php if(!empty($serviceErrors['network'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['network'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>

					<div class="col-sm-6">
						<div class="other-service-fee-panel">
						<label class="form-label fw-semibold" for="otherServiceFee">Service fee (GHS)</label>
						<div class="input-group">
							<span class="input-group-text">GHS</span>
							<input class="form-control" type="number" min="0" step="0.01" id="otherServiceFee" name="service_fee" value="<?=htmlspecialchars((string)old_value('service_fee', ''), ENT_QUOTES, 'UTF-8')?>" placeholder="Enter fee" required>
						</div>
						<div class="form-text" id="otherServiceFeeHelp">Enter the agreed service fee.</div>
						<?php if(!empty($serviceErrors['service_fee'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['service_fee'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
						</div>
					</div>
					<div class="col-sm-6">
						<div class="other-service-cash-panel">
						<label class="form-label fw-semibold" for="otherServiceCalculatorSummary">Cash received (GHS)</label>
						<div class="input-group other-service-calculator-trigger">
							<button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#otherServiceDenominationModal" data-currency-expected-input="#otherServiceFee" aria-label="Open GHS cash denomination calculator"><i class="fa-solid fa-calculator" aria-hidden="true"></i></button>
							<input class="form-control" type="text" id="otherServiceCalculatorSummary" placeholder="Tap to capture received notes and coins" readonly aria-label="Open GHS cash denomination calculator">
							<button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#otherServiceDenominationModal" data-currency-expected-input="#otherServiceFee" aria-label="Capture received cash denominations"><i class="fa-solid fa-money-bill-wave me-1" aria-hidden="true"></i><span class="d-none d-md-inline">Capture received cash</span><span class="d-md-none">Capture cash</span></button>
						</div>
						<input type="hidden" name="cash_received_amount" id="otherServiceCashReceivedAmount" value="<?=htmlspecialchars((string)old_value('cash_received_amount', ''), ENT_QUOTES, 'UTF-8')?>">
						<input type="hidden" name="collected_denominations" id="otherServiceCollectedDenominations" value="<?=htmlspecialchars((string)old_value('collected_denominations', ''), ENT_QUOTES, 'UTF-8')?>">
						<input type="hidden" name="change_required" id="otherServiceChangeRequired" value="<?=htmlspecialchars((string)old_value('change_required', '0.00'), ENT_QUOTES, 'UTF-8')?>">
						<input type="hidden" name="change_denominations" id="otherServiceChangeDenominations" value="<?=htmlspecialchars((string)old_value('change_denominations', '[]'), ENT_QUOTES, 'UTF-8')?>">
						<div class="form-text">Enter all cash received. Any amount above the fee must be returned as change.</div>
						<?php if(!empty($serviceErrors['collected_denominations'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['collected_denominations'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
						<?php if(!empty($serviceErrors['change_denominations'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['change_denominations'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
						<div class="alert alert-warning d-none mt-2 mb-0" id="otherServiceChangeSummary" role="status" aria-live="polite">
							<div class="d-flex flex-wrap align-items-center gap-2">
								<div class="me-auto"><div class="fw-semibold">Change due: <span id="otherServiceChangeAmount">GHS 0.00</span></div><small id="otherServiceChangeSummaryNote">Capture the denominations to return.</small></div>
								<button type="button" class="btn btn-sm btn-outline-primary" id="otherServiceOpenChangeCalculator"><i class="fa-solid fa-money-bill-transfer me-1" aria-hidden="true"></i>Capture change</button>
								<button type="button" class="btn btn-sm btn-outline-secondary d-none" id="otherServiceClearChange"><i class="fa-solid fa-rotate-left me-1" aria-hidden="true"></i>Clear</button>
							</div>
							</div>
						</div>
					</div>
				</div>
			</div>
			<div class="card-footer bg-body d-flex justify-content-between align-items-center gap-3 px-4 py-3">
				<span class="small text-muted"><i class="fa-regular fa-clock me-1" aria-hidden="true"></i>Saved as <span class="badge rounded-pill text-bg-warning">Pending</span></span>
				<button class="btn btn-primary px-4" type="submit"><i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i> Save request</button>
			</div>
		</form>
	</div>
</div>
<div class="modal fade app-currency-calculator-modal" id="otherServiceDenominationModal" data-currency="GHS" data-currency-expected-input="#otherServiceFee" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="otherServiceDenominationTitle" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable app-currency-calculator-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<div class="currency-header-copy">
					<span class="currency-header-kicker">Cash received</span>
					<h2 class="modal-title" id="otherServiceDenominationTitle">Count Ghana cedis</h2>
					<p class="currency-header-subtitle mb-0">Enter the notes and coins collected for this service fee.</p>
				</div>
				<div class="app-currency-expected-total"><span class="app-currency-expected-total__label">Service fee</span><strong class="app-currency-expected-total__amount">GHS 0.00</strong></div>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
			</div>
			<div class="modal-body">
				<table class="table app-currency-calculator-table mb-0">
					<thead><tr><th scope="col">Denomination</th><th scope="col">Count</th><th scope="col">Amount</th></tr></thead>
					<tbody>
						<tr><th colspan="3">Banknotes</th></tr>
						<?php foreach([200, 100, 50, 20, 10, 5, 2, 1] as $denomination):?>
							<tr data-denomination="<?=$denomination?>" data-currency="GHS">
								<td>GHS <?=number_format((float)$denomination, 2)?></td>
								<td><input class="form-control count-input js-other-service-denomination-count" type="number" min="0" max="100000" step="1" inputmode="numeric" placeholder="0" aria-label="Count of GHS <?=number_format((float)$denomination, 2)?> notes"></td>
								<td><input class="form-control volume-input" type="text" placeholder="GHS 0.00" readonly aria-label="Amount for GHS <?=number_format((float)$denomination, 2)?> notes"></td>
							</tr>
						<?php endforeach?>
						<tr><th colspan="3">Coins</th></tr>
						<?php foreach([2, 1, 0.5, 0.2, 0.1, 0.05, 0.01] as $denomination):?>
							<tr data-denomination="<?=$denomination?>" data-currency="GHS">
								<td>GHS <?=number_format((float)$denomination, 2)?></td>
								<td><input class="form-control count-input js-other-service-denomination-count" type="number" min="0" max="100000" step="1" inputmode="numeric" placeholder="0" aria-label="Count of GHS <?=number_format((float)$denomination, 2)?> coins"></td>
								<td><input class="form-control volume-input" type="text" placeholder="GHS 0.00" readonly aria-label="Amount for GHS <?=number_format((float)$denomination, 2)?> coins"></td>
							</tr>
						<?php endforeach?>
					</tbody>
				</table>
				<div class="alert alert-danger d-none mt-3 mb-0" id="currency-total-error" role="alert"></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1" aria-hidden="true"></i>Close</button>
				<div class="currency-footer-actions">
					<button type="button" class="btn btn-outline-secondary reset" id="otherServiceDenominationReset"><i class="fa-solid fa-rotate-left me-1" aria-hidden="true"></i>Clear</button>
					<button type="button" class="btn btn-success currency-confirm-button" id="otherServiceDenominationDone"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>Confirm received cash</button>
				</div>
			</div>
		</div>
	</div>
</div>
<div class="modal fade app-currency-calculator-modal" id="otherServiceChangeModal" data-currency="GHS" data-hide-expected-amount="true" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="otherServiceChangeTitle" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable app-currency-calculator-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<div class="currency-header-copy">
					<span class="currency-header-kicker"><i class="fa-solid fa-arrow-rotate-left me-1" aria-hidden="true"></i>Return to customer</span>
					<h2 class="modal-title" id="otherServiceChangeTitle">Prepare customer change</h2>
					<p class="currency-header-subtitle mb-0">Count the notes and coins you are giving back.</p>
				</div>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
			</div>
			<div class="modal-body">
				<div class="other-service-change-callout" role="status" aria-live="polite">
					<span class="other-service-change-callout__icon"><i class="fa-solid fa-money-bill-transfer" aria-hidden="true"></i></span>
					<div><span class="other-service-change-callout__label">Change due to customer</span><strong class="other-service-change-callout__amount" id="otherServiceChangeModalAmount">GHS 0.00</strong></div>
				</div>
				<table class="table app-currency-calculator-table mb-0">
					<thead><tr><th scope="col">Denomination</th><th scope="col">Count</th><th scope="col">Amount</th></tr></thead>
					<tbody>
						<tr><th colspan="3">Banknotes</th></tr>
						<?php foreach([200, 100, 50, 20, 10, 5, 2, 1] as $denomination):?>
							<tr data-denomination="<?=$denomination?>" data-currency="GHS">
								<td>GHS <?=number_format((float)$denomination, 2)?></td>
								<td><input class="form-control count-input js-other-service-change-count" type="number" min="0" max="100000" step="1" inputmode="numeric" placeholder="0" aria-label="Count of GHS <?=number_format((float)$denomination, 2)?> notes to return"></td>
								<td><input class="form-control volume-input" type="text" placeholder="GHS 0.00" readonly aria-label="Change amount for GHS <?=number_format((float)$denomination, 2)?> notes"></td>
							</tr>
						<?php endforeach?>
						<tr><th colspan="3">Coins</th></tr>
						<?php foreach([2, 1, 0.5, 0.2, 0.1, 0.05, 0.01] as $denomination):?>
							<tr data-denomination="<?=$denomination?>" data-currency="GHS">
								<td>GHS <?=number_format((float)$denomination, 2)?></td>
								<td><input class="form-control count-input js-other-service-change-count" type="number" min="0" max="100000" step="1" inputmode="numeric" placeholder="0" aria-label="Count of GHS <?=number_format((float)$denomination, 2)?> coins to return"></td>
								<td><input class="form-control volume-input" type="text" placeholder="GHS 0.00" readonly aria-label="Change amount for GHS <?=number_format((float)$denomination, 2)?> coins"></td>
							</tr>
						<?php endforeach?>
					</tbody>
				</table>
				<div class="alert alert-danger currency-total-error d-none mt-3 mb-0" id="otherServiceChangeError" role="alert"></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1" aria-hidden="true"></i>Close</button>
				<div class="currency-footer-actions">
					<button type="button" class="btn btn-outline-secondary reset" id="otherServiceChangeReset"><i class="fa-solid fa-rotate-left me-1" aria-hidden="true"></i>Clear</button>
					<button type="button" class="btn btn-success currency-confirm-button" id="otherServiceChangeDone"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>Confirm change</button>
				</div>
			</div>
		</div>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function(){
	const serviceType = document.getElementById('otherServiceType');
	const fee = document.getElementById('otherServiceFee');
	const feeHelp = document.getElementById('otherServiceFeeHelp');
	const accountAmount = document.getElementById('otherServiceAccountAmount');
	const currentLimit = document.getElementById('otherServiceCurrentLimit');
	const targetLimit = document.getElementById('otherServiceTargetLimit');
	const simType = document.getElementById('otherServiceSimType');
	const network = document.getElementById('otherServiceNetwork');
	const groups = {
		simType: document.getElementById('otherServiceSimTypeGroup'),
		accountAmount: document.getElementById('otherServiceAccountAmountGroup'),
		currentLimit: document.getElementById('otherServiceCurrentLimitGroup'),
		targetLimit: document.getElementById('otherServiceTargetLimitGroup'),
		network: document.getElementById('otherServiceNetworkGroup')
	};
	function syncFields(){
		const selected = serviceType.value;
		const serviceChanged = selected !== lastServiceType;
		lastServiceType = selected;
		const accountService = selected === 'MTN PIN reset (Subscriber & Agent)' || selected === 'MTN dormant activation (Subscriber & Agent)';
		const limitService = selected === 'Limit Expansion or Enhancement';
		const registrationService = selected === 'MoMo Registration';
		groups.simType.hidden = !accountService;
		groups.accountAmount.hidden = !accountService;
		groups.currentLimit.hidden = !limitService;
		groups.targetLimit.hidden = !limitService;
		groups.network.hidden = !registrationService;
		accountAmount.required = accountService;
		currentLimit.required = limitService;
		targetLimit.required = limitService;

		const automaticFee = accountService || limitService;
		fee.readOnly = false;
		fee.required = true;
		feeHelp.textContent = automaticFee ? 'Prefilled from the entered balance or requested limit. Adjust it for a custom fee.' : 'Enter the agreed service fee.';
		if(serviceChanged) fee.value = '';
		if(!registrationService) network.value = '';
		syncChoiceButtons('network', network.value);
		updateFee();
	}
	function updateFee(){
		const selected = serviceType.value;
		let result = null;
		if(selected === 'MTN PIN reset (Subscriber & Agent)' || selected === 'MTN dormant activation (Subscriber & Agent)'){
			const amount = Number(accountAmount.value);
			if(accountAmount.value !== '' && Number.isFinite(amount) && amount >= 0) result = amount <= 500 ? 50 : Math.round(amount * 10) / 100;
		}else if(selected === 'Limit Expansion or Enhancement'){
			const limit = Number(targetLimit.value);
			if(targetLimit.value !== '' && Number.isFinite(limit) && limit > 0){
				result = limit <= 10000 ? 50 : (limit <= 15000 ? 70 : 100);
			}
		}
		if(result !== null) fee.value = result.toFixed(2);
		else if(selected === 'MTN PIN reset (Subscriber & Agent)' || selected === 'MTN dormant activation (Subscriber & Agent)' || selected === 'Limit Expansion or Enhancement') fee.value = '';
		updateReceivedSummary();
	}
	let lastServiceType = serviceType.value;
	function syncChoiceButtons(group, value){
		document.querySelectorAll('[data-choice-group="' + group + '"]').forEach(button => {
			const active = button.dataset.choiceValue === value;
			button.classList.toggle('active', active);
			button.setAttribute('aria-pressed', active ? 'true' : 'false');
		});
	}
	document.querySelectorAll('.js-service-choice').forEach(button => {
		button.addEventListener('click', function(){
			const group = button.dataset.choiceGroup;
			const target = group === 'simType' ? simType : network;
			target.value = button.dataset.choiceValue || '';
			syncChoiceButtons(group, target.value);
		});
	});

	const receivedRows = Array.from(document.querySelectorAll('#otherServiceDenominationModal tbody tr[data-denomination]'));
	const changeRows = Array.from(document.querySelectorAll('#otherServiceChangeModal tbody tr[data-denomination]'));
	const denominationsInput = document.getElementById('otherServiceCollectedDenominations');
	const cashReceivedInput = document.getElementById('otherServiceCashReceivedAmount');
	const changeRequiredInput = document.getElementById('otherServiceChangeRequired');
	const changeDenominationsInput = document.getElementById('otherServiceChangeDenominations');
	const receivedError = document.getElementById('currency-total-error');
	const changeError = document.getElementById('otherServiceChangeError');
	const calculatorSummary = document.getElementById('otherServiceCalculatorSummary');
	const changeSummary = document.getElementById('otherServiceChangeSummary');
	const changeSummaryAmount = document.getElementById('otherServiceChangeAmount');
	const changeModalAmount = document.getElementById('otherServiceChangeModalAmount');
	const changeSummaryNote = document.getElementById('otherServiceChangeSummaryNote');
	const clearChangeButton = document.getElementById('otherServiceClearChange');
	const currencyFormatter = new Intl.NumberFormat('en-GH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
	let receivedTotalCents = 0;
	let changeTotalCents = 0;
	function readDenominationRows(rows){
		const captured = [];
		let totalCents = 0;
		rows.forEach(row => {
			const denomination = Number(row.dataset.denomination);
			const countInput = row.querySelector('.count-input');
			const count = Math.max(0, Math.floor(Number(countInput.value) || 0));
			const volumeCents = Math.round(denomination * 100) * count;
			const volume = volumeCents / 100;
			row.querySelector('.volume-input').value = 'GHS ' + currencyFormatter.format(volume);
			if(count > 0){
				totalCents += volumeCents;
				captured.push({currency: 'GHS', denomination: denomination, count: count, volume: volume});
			}
		});
		return {captured, totalCents};
	}
	function restoreDenominations(input, rows){
		try{
			const savedRows = JSON.parse(input.value || '[]');
			if(Array.isArray(savedRows)){
				savedRows.forEach(saved => {
					const row = rows.find(item => Number(item.dataset.denomination) === Number(saved.denomination));
					const countInput = row?.querySelector('.count-input');
					if(countInput) countInput.value = (Number(countInput.value) || 0) + (Number(saved.count) || 0);
				});
			}
		}catch(error){
			input.value = '[]';
		}
	}
	function updateChangeSummary(){
		const result = readDenominationRows(changeRows);
		changeTotalCents = result.totalCents;
		changeDenominationsInput.value = JSON.stringify(result.captured);
		const requiredCents = Math.max(0, Math.round((Number(changeRequiredInput.value) || 0) * 100));
		const matches = changeTotalCents === requiredCents;
		changeModalAmount.textContent = 'GHS ' + currencyFormatter.format(requiredCents / 100);
		changeError.textContent = matches ? '' : `Change denominations must total GHS ${currencyFormatter.format(requiredCents / 100)}.`;
		changeError.classList.toggle('d-none', matches);
		if(requiredCents <= 0){
			changeSummary.classList.add('d-none');
			clearChangeButton.classList.add('d-none');
			const openChangeButton = document.getElementById('otherServiceOpenChangeCalculator');
			openChangeButton.querySelector('i').className = 'fa-solid fa-money-bill-transfer me-1';
			openChangeButton.lastChild.textContent = 'Capture change';
			return;
		}
		changeSummary.classList.remove('d-none');
		changeSummaryAmount.textContent = 'GHS ' + currencyFormatter.format(requiredCents / 100);
		changeSummaryNote.textContent = matches && result.captured.length
			? 'Change denominations captured and balanced.'
			: 'Capture the notes and coins being returned to the customer.';
		const openChangeButton = document.getElementById('otherServiceOpenChangeCalculator');
		const openChangeIcon = openChangeButton.querySelector('i');
		const hasChange = result.captured.length > 0;
		openChangeIcon.className = 'fa-solid ' + (hasChange ? 'fa-pen-to-square' : 'fa-money-bill-transfer') + ' me-1';
		openChangeButton.lastChild.textContent = hasChange ? 'Edit change' : 'Capture change';
		clearChangeButton.classList.toggle('d-none', !hasChange);
	}
	function clearChangeRows(){
		changeRows.forEach(row => row.querySelector('.count-input').value = '');
		changeDenominationsInput.value = '[]';
		updateChangeSummary();
	}
	function updateReceivedSummary(){
		const result = readDenominationRows(receivedRows);
		receivedTotalCents = result.totalCents;
		denominationsInput.value = JSON.stringify(result.captured);
		cashReceivedInput.value = (receivedTotalCents / 100).toFixed(2);
		calculatorSummary.value = result.captured.length
			? 'GHS ' + currencyFormatter.format(receivedTotalCents / 100) + ' received'
			: '';
		const feeCents = Math.max(0, Math.round((Number(fee.value) || 0) * 100));
		const previousChangeCents = Math.max(0, Math.round((Number(changeRequiredInput.value) || 0) * 100));
		const nextChangeCents = Math.max(0, receivedTotalCents - feeCents);
		changeRequiredInput.value = (nextChangeCents / 100).toFixed(2);
		if(previousChangeCents !== nextChangeCents || nextChangeCents === 0) clearChangeRows();

		const enoughReceived = receivedTotalCents >= feeCents;
		receivedError.textContent = enoughReceived
			? ''
			: `Cash received must cover the service fee of GHS ${currencyFormatter.format(feeCents / 100)}.`;
		receivedError.classList.toggle('d-none', enoughReceived);
		updateChangeSummary();
	}
	receivedRows.forEach(row => row.querySelector('.count-input').addEventListener('input', updateReceivedSummary));
	changeRows.forEach(row => row.querySelector('.count-input').addEventListener('input', updateChangeSummary));
	restoreDenominations(denominationsInput, receivedRows);
	restoreDenominations(changeDenominationsInput, changeRows);
	document.getElementById('otherServiceDenominationDone').addEventListener('click', function(){
		updateReceivedSummary();
		if(receivedTotalCents >= Math.round((Number(fee.value) || 0) * 100)){
			bootstrap.Modal.getOrCreateInstance(document.getElementById('otherServiceDenominationModal')).hide();
			if(Number(changeRequiredInput.value) > 0 && changeTotalCents !== Math.round(Number(changeRequiredInput.value) * 100)){
				window.setTimeout(() => bootstrap.Modal.getOrCreateInstance(document.getElementById('otherServiceChangeModal')).show(), 180);
			}
		}else{
			receivedError.classList.remove('d-none');
			receivedRows[0]?.querySelector('.count-input').focus();
		}
	});
	document.getElementById('otherServiceDenominationReset').addEventListener('click', function(){
		receivedRows.forEach(row => row.querySelector('.count-input').value = '');
		updateReceivedSummary();
	});
	document.getElementById('otherServiceChangeDone').addEventListener('click', function(){
		updateChangeSummary();
		const requiredCents = Math.round(Number(changeRequiredInput.value) * 100);
		if(changeTotalCents === requiredCents){
			bootstrap.Modal.getOrCreateInstance(document.getElementById('otherServiceChangeModal')).hide();
		}else{
			changeError.classList.remove('d-none');
			changeRows[0]?.querySelector('.count-input').focus();
		}
	});
	document.getElementById('otherServiceChangeReset').addEventListener('click', clearChangeRows);
	document.getElementById('otherServiceOpenChangeCalculator').addEventListener('click', function(){
		bootstrap.Modal.getOrCreateInstance(document.getElementById('otherServiceChangeModal')).show();
	});
	document.getElementById('otherServiceClearChange').addEventListener('click', clearChangeRows);
	document.getElementById('otherServiceDenominationModal').addEventListener('show.bs.modal', updateReceivedSummary);
	document.getElementById('otherServiceChangeModal').addEventListener('show.bs.modal', updateChangeSummary);
	document.getElementById('otherServiceAddForm')?.addEventListener('submit', function(event){
		updateReceivedSummary();
		updateChangeSummary();
		const feeCents = Math.round((Number(fee.value) || 0) * 100);
		const changeRequiredCents = Math.max(0, receivedTotalCents - feeCents);
		if(receivedTotalCents < feeCents){
			event.preventDefault();
			const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('otherServiceDenominationModal'));
			modal.show();
			receivedError.textContent = 'Capture at least the full service fee before saving.';
			receivedError.classList.remove('d-none');
		}else if(changeRequiredCents > 0 && changeTotalCents !== changeRequiredCents){
			event.preventDefault();
			const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('otherServiceChangeModal'));
			modal.show();
			changeError.textContent = 'Capture change denominations totalling GHS ' + currencyFormatter.format(changeRequiredCents / 100) + ' before saving.';
			changeError.classList.remove('d-none');
		}
		if(groups.simType.hidden === false && !simType.value){
			event.preventDefault();
			document.getElementById('otherServiceSimTypeGroup').scrollIntoView({behavior: 'smooth', block: 'center'});
		}
	});
	if(window.jQuery && window.jQuery.fn && window.jQuery.fn.select2){
		const formatServiceType = function(option){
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
		};
		window.jQuery('#otherServiceType').select2({
			width: '100%',
			placeholder: 'Choose a service',
			allowClear: false,
			templateResult: formatServiceType,
			templateSelection: formatServiceType
		});
		window.jQuery('#otherServiceType').on('change select2:select select2:clear', syncFields);
	}
	serviceType.addEventListener('change', syncFields);
	serviceType.addEventListener('input', syncFields);
	[accountAmount, targetLimit].forEach(input => {
		input.addEventListener('input', updateFee);
		input.addEventListener('change', updateFee);
	});
	fee.addEventListener('input', updateReceivedSummary);
	fee.addEventListener('change', updateReceivedSummary);
	syncFields();
	updateReceivedSummary();
});
</script>
