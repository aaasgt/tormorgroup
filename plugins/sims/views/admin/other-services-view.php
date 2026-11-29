<?php
$serviceErrors = is_array($errors ?? null) ? $errors : [];
$serviceBaseUrl = ROOT . '/' . $admin_route . '/' . $plugin_route . '/other-services';
$serviceStatus = strtolower((string)($serviceRow->status ?? 'pending'));
$proofAvailable = !empty($serviceRow->proof_image) && sims_other_service_proof_available((string)$serviceRow->proof_image);
$proofUrl = $proofAvailable ? get_image($serviceRow->proof_image) : '';
$updatedByName = trim((string)($serviceRow->updater_first_name ?? '') . ' ' . (string)($serviceRow->updater_last_name ?? ''));
$changeDenominations = json_decode((string)($serviceRow->change_denominations ?? '[]'), true);
$changeDenominations = is_array($changeDenominations) ? $changeDenominations : [];
$collectedDenominations = json_decode((string)($serviceRow->collected_denominations ?? '[]'), true);
$collectedDenominations = is_array($collectedDenominations) ? $collectedDenominations : [];
?>
<style>
	.other-service-view-shell{max-width:980px}
	.other-service-view-card,.other-service-outcome-card{border:1px solid var(--bs-border-color)!important;border-radius:1.1rem}
	.other-service-view-header{background:linear-gradient(135deg,rgba(13,110,253,.08),var(--bs-body-bg))}
	.other-service-view-icon{display:grid;flex:0 0 2.8rem;width:2.8rem;height:2.8rem;place-items:center;border:1px solid rgba(var(--bs-primary-rgb),.18);border-radius:.9rem;background:rgba(var(--bs-primary-rgb),.1);color:var(--bs-primary)}
	.other-service-denomination-badge{background-color:var(--bs-tertiary-bg);border:1px solid var(--bs-border-color)!important;color:var(--bs-body-color);font-weight:600;padding:.5rem .75rem}
	.other-service-detail-table{width:100%;table-layout:fixed}
	.other-service-detail-table th{width:26%;color:var(--bs-secondary-color);font-size:.84rem;font-weight:700}
	.other-service-detail-table td{overflow-wrap:anywhere}
	.other-service-detail-table tbody tr:nth-child(even){background:var(--bs-tertiary-bg)}
	.other-service-outcome-choice{min-height:44px;min-width:132px;padding-inline:1rem;font-weight:700;transition:transform .15s ease,box-shadow .15s ease}
	.other-service-outcome-choice.active{transform:translateY(-1px);box-shadow:0 .45rem 1rem rgba(13,110,253,.17)}
	.other-service-proof-input{min-height:48px;padding:.65rem}
	html[data-bs-theme="dark"] .other-service-view-header,body[data-bs-theme="dark"] .other-service-view-header{background:linear-gradient(135deg,rgba(59,130,246,.13),var(--bs-body-bg))}
	@media(max-width:767.98px){
		.other-service-view-page{padding:.75rem!important}
		.other-service-view-heading{align-items:flex-start!important}
		.other-service-view-heading .btn{min-height:42px}
		.other-service-view-card .card-header,.other-service-outcome-card .card-header{padding:1rem!important}
		.other-service-view-card .table-responsive{overflow-x:hidden}
		.other-service-detail-table th,.other-service-detail-table td{padding:.7rem .55rem!important;border-bottom:1px solid var(--bs-border-color)!important}
		.other-service-detail-table th{width:36%!important;font-size:.73rem;line-height:1.35}
		.other-service-detail-table td{width:64%;font-size:.88rem;line-height:1.45}
		.other-service-detail-table .other-service-denomination-row,.other-service-detail-table .other-service-proof-row{display:flex;flex-direction:column;border-bottom:1px solid var(--bs-border-color)}
		.other-service-detail-table .other-service-denomination-row th,.other-service-detail-table .other-service-denomination-row td,.other-service-detail-table .other-service-proof-row th,.other-service-detail-table .other-service-proof-row td{display:block;width:100%!important;padding:.55rem .65rem!important;border:0!important}
		.other-service-detail-table .other-service-denomination-row th,.other-service-detail-table .other-service-proof-row th{padding-bottom:.15rem!important}
		.other-service-detail-table .other-service-proof-row img{width:100%;max-width:280px;height:auto;max-height:220px}
		.other-service-outcome-card .card-body{padding:1rem!important}
		.other-service-outcome-card .card-footer{position:sticky;bottom:0;z-index:5;padding:1rem!important;background:var(--bs-body-bg)}
		.other-service-outcome-card .card-footer .btn{width:100%;min-height:46px}
	}
	@media(max-width:420px){
		.other-service-detail-table th,.other-service-detail-table td{padding:.6rem .45rem!important}
		.other-service-detail-table th{width:38%!important}
		.other-service-detail-table td{width:62%;font-size:.85rem}
		.other-service-outcome-choice{flex:1}
	}
</style>
<div class="container-fluid py-3 py-lg-4 other-service-view-page">
	<div class="mx-auto other-service-view-shell">
		<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 other-service-view-heading">
			<div>
				<div class="small text-uppercase text-primary fw-bold mb-1"><i class="fa-solid fa-layer-group me-1" aria-hidden="true"></i>SIM operations · Request #<?= (int)$serviceRow->id?></div>
				<h1 class="h3 mb-1"><?=htmlspecialchars(sims_other_service_type_label((string)$serviceRow->service_type), ENT_QUOTES, 'UTF-8')?></h1>
				<p class="text-muted mb-0"><?=$serviceStatus === 'complete' ? 'This request is complete and its outcome is locked.' : 'Review customer details and record the service outcome.'?></p>
			</div>
			<a class="btn btn-outline-secondary rounded-pill px-3" href="<?=htmlspecialchars($serviceBaseUrl, ENT_QUOTES, 'UTF-8')?>"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>Back to requests</a>
		</div>

		<?php if($serviceErrors):?>
			<div class="alert alert-danger" role="alert">
				<strong>Could not update this request:</strong>
				<ul class="mb-0 mt-2"><?php foreach($serviceErrors as $error):?><li><?=htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8')?></li><?php endforeach?></ul>
			</div>
		<?php endif?>

		<div class="card shadow-sm mb-4 other-service-view-card">
			<div class="card-header other-service-view-header d-flex justify-content-between align-items-center gap-2">
				<div class="d-flex align-items-center gap-3"><span class="other-service-view-icon"><i class="fa-solid fa-rectangle-list" aria-hidden="true"></i></span><div><h2 class="h5 mb-1">Request details</h2><small class="text-muted">Customer, service, and cash record</small></div></div>
				<?php
					$statusClass = match($serviceStatus){
						'complete' => 'text-bg-success',
						'not_complete' => 'text-bg-danger',
						default => 'text-bg-warning',
					};
				?>
				<span class="badge <?=$statusClass?>"><?=htmlspecialchars(ucwords(str_replace('_', ' ', $serviceStatus)), ENT_QUOTES, 'UTF-8')?></span>
			</div>
			<div class="table-responsive">
				<table class="table align-middle mb-0 other-service-detail-table">
					<tbody>
						<tr><th scope="row" class="w-25">Customer number</th><td class="font-monospace"><?=htmlspecialchars((string)$serviceRow->customer_number, ENT_QUOTES, 'UTF-8')?></td></tr>
						<tr><th scope="row">Service type</th><td><?=htmlspecialchars(sims_other_service_type_label((string)$serviceRow->service_type), ENT_QUOTES, 'UTF-8')?></td></tr>
						<?php if(!empty($serviceRow->network)):?><tr><th scope="row">Network</th><td><?=htmlspecialchars((string)$serviceRow->network, ENT_QUOTES, 'UTF-8')?></td></tr><?php endif?>
						<?php if(!empty($serviceRow->sim_type)):?><tr><th scope="row">SIM type</th><td><?=htmlspecialchars((string)$serviceRow->sim_type, ENT_QUOTES, 'UTF-8')?></td></tr><?php endif?>
						<?php if($serviceRow->account_amount !== null):?><tr><th scope="row">Amount in account</th><td>GHS <?=number_format((float)$serviceRow->account_amount, 2)?></td></tr><?php endif?>
						<?php if($serviceRow->current_limit !== null):?><tr><th scope="row">Current limit</th><td>GHS <?=number_format((float)$serviceRow->current_limit, 2)?></td></tr><?php endif?>
						<?php if($serviceRow->target_limit !== null):?><tr><th scope="row">Requested new limit</th><td>GHS <?=number_format((float)$serviceRow->target_limit, 2)?></td></tr><?php endif?>
						<tr><th scope="row">Service fee</th><td class="fw-bold">GHS <?=number_format((float)$serviceRow->service_fee, 2)?></td></tr>
						<?php if($collectedDenominations):?>
							<tr class="other-service-denomination-row">
								<th scope="row">Cash received</th>
								<td>
									<div class="mb-2 fw-semibold">GHS <?=number_format((float)($serviceRow->cash_received_amount ?? 0), 2)?></div>
									<div class="d-flex flex-wrap gap-2">
										<?php foreach($collectedDenominations as $denominationRow):?>
											<span class="badge rounded-pill other-service-denomination-badge"><?=htmlspecialchars((string)($denominationRow['count'] ?? 0), ENT_QUOTES, 'UTF-8')?> × GHS <?=number_format((float)($denominationRow['denomination'] ?? 0), 2)?></span>
										<?php endforeach?>
									</div>
								</td>
							</tr>
						<?php endif?>
						<?php if((float)($serviceRow->change_required ?? 0) > 0):?>
							<tr class="other-service-denomination-row">
								<th scope="row">Change returned</th>
								<td>
									<div class="mb-2 fw-semibold text-warning">GHS <?=number_format((float)$serviceRow->change_required, 2)?></div>
									<div class="d-flex flex-wrap gap-2">
										<?php foreach($changeDenominations as $denominationRow):?>
											<span class="badge rounded-pill other-service-denomination-badge"><?=htmlspecialchars((string)($denominationRow['count'] ?? 0), ENT_QUOTES, 'UTF-8')?> × GHS <?=number_format((float)($denominationRow['denomination'] ?? 0), 2)?></span>
										<?php endforeach?>
									</div>
								</td>
							</tr>
						<?php endif?>
						<tr><th scope="row">Created by</th><td><?=htmlspecialchars(trim((string)($serviceRow->creator_first_name ?? '') . ' ' . (string)($serviceRow->creator_last_name ?? '')) ?: 'Unknown', ENT_QUOTES, 'UTF-8')?> · <?=htmlspecialchars((string)$serviceRow->date_created, ENT_QUOTES, 'UTF-8')?></td></tr>
						<?php if(!empty($serviceRow->date_updated)):?><tr><th scope="row">Last updated</th><td><?=htmlspecialchars($updatedByName ?: 'Unknown', ENT_QUOTES, 'UTF-8')?> · <?=htmlspecialchars((string)$serviceRow->date_updated, ENT_QUOTES, 'UTF-8')?></td></tr><?php endif?>
						<?php if($proofUrl !== ''):?>
							<tr class="other-service-proof-row">
								<th scope="row">Customer proof</th>
								<td><a href="<?=htmlspecialchars((string)$proofUrl, ENT_QUOTES, 'UTF-8')?>" target="_blank" rel="noopener"><img src="<?=htmlspecialchars((string)$proofUrl, ENT_QUOTES, 'UTF-8')?>" alt="Customer proof for service request" class="img-thumbnail" style="max-width:280px;max-height:240px;object-fit:contain;"></a></td>
							</tr>
						<?php endif?>
					</tbody>
				</table>
			</div>
		</div>

		<?php if(user_can('edit_sim') && $serviceStatus !== 'complete'):?>
		<form method="post" action="<?=htmlspecialchars($serviceBaseUrl . '/view/' . (int)$serviceRow->id, ENT_QUOTES, 'UTF-8')?>" enctype="multipart/form-data" class="card shadow-sm other-service-outcome-card" id="otherServiceCompletionForm">
			<div class="card-header bg-body">
				<div class="d-flex align-items-center gap-3"><span class="other-service-view-icon"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span><div><h2 class="h5 mb-1">Record outcome</h2><small class="text-muted">Confirm whether the requested service was completed.</small></div></div>
			</div>
			<div class="card-body p-4">
				<?=csrf()?>
				<div class="row g-3">
					<div class="col-md-6">
						<label class="form-label fw-semibold" for="otherServiceStatus">Status</label>
						<input type="hidden" id="otherServiceStatus" name="status" value="">
						<div class="d-flex flex-wrap gap-2" role="group" aria-label="Service outcome">
							<button type="button" class="btn btn-outline-success rounded-pill other-service-outcome-choice js-other-service-status-choice" data-status="complete" aria-pressed="false"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>Complete</button>
							<button type="button" class="btn btn-outline-danger rounded-pill other-service-outcome-choice js-other-service-status-choice" data-status="not_complete" aria-pressed="false"><i class="fa-solid fa-xmark me-1" aria-hidden="true"></i>Not complete</button>
						</div>
						<?php if(!empty($serviceErrors['status'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['status'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>
					<div class="col-md-6">
						<label class="form-label fw-semibold" for="otherServiceProof">Proof picture from customer</label>
						<input class="form-control other-service-proof-input" type="file" id="otherServiceProof" name="proof_image" accept="image/*" aria-describedby="otherServiceProofHelp">
						<div class="form-text" id="otherServiceProofHelp"><?= $proofUrl !== '' ? 'A proof image is already on file. Upload another image to replace it.' : 'Required when marking the request Complete. Maximum file size: 1 MB.' ?></div>
						<?php if(!empty($serviceErrors['proof_image'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['proof_image'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>
				</div>
			</div>
			<div class="card-footer bg-body d-flex justify-content-end px-4 py-3">
				<button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1" aria-hidden="true"></i> Save outcome</button>
			</div>
		</form>
		<?php endif?>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function(){
	const status = document.getElementById('otherServiceStatus');
	const proof = document.getElementById('otherServiceProof');
	if(!status || !proof) return;
	document.querySelectorAll('.js-other-service-status-choice').forEach(button => {
		button.addEventListener('click', function(){
			status.value = button.dataset.status || '';
			document.querySelectorAll('.js-other-service-status-choice').forEach(choice => {
				const active = choice === button;
				choice.classList.toggle('active', active);
				choice.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
			updateProofRequirement();
		});
	});
	function updateProofRequirement(){
		proof.required = status.value === 'complete' && <?= $proofAvailable ? 'false' : 'true' ?>;
	}
	updateProofRequirement();
});
</script>
