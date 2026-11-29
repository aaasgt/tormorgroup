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
	.other-service-denomination-badge{background-color:var(--bs-tertiary-bg);border:1px solid var(--bs-border-color)!important;color:var(--bs-body-color);font-weight:600}
</style>
<div class="container py-4">
	<div class="mx-auto" style="max-width:900px;">
		<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
			<div>
				<h1 class="h3 mb-1">Other Service Request #<?= (int)$serviceRow->id?></h1>
				<p class="text-muted mb-0"><?=$serviceStatus === 'complete' ? 'This request is complete and its outcome is locked.' : 'Review customer details and record the service outcome.'?></p>
			</div>
			<a class="btn btn-outline-secondary" href="<?=htmlspecialchars($serviceBaseUrl, ENT_QUOTES, 'UTF-8')?>">Back to requests</a>
		</div>

		<?php if($serviceErrors):?>
			<div class="alert alert-danger" role="alert">
				<strong>Could not update this request:</strong>
				<ul class="mb-0 mt-2"><?php foreach($serviceErrors as $error):?><li><?=htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8')?></li><?php endforeach?></ul>
			</div>
		<?php endif?>

		<div class="card border-0 shadow-sm mb-4">
			<div class="card-header bg-body d-flex justify-content-between align-items-center gap-2">
				<h2 class="h5 mb-0">Request details</h2>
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
				<table class="table table-striped align-middle mb-0">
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
							<tr>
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
							<tr>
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
							<tr>
								<th scope="row">Customer proof</th>
								<td><a href="<?=htmlspecialchars((string)$proofUrl, ENT_QUOTES, 'UTF-8')?>" target="_blank" rel="noopener"><img src="<?=htmlspecialchars((string)$proofUrl, ENT_QUOTES, 'UTF-8')?>" alt="Customer proof for service request" class="img-thumbnail" style="max-width:280px;max-height:240px;object-fit:contain;"></a></td>
							</tr>
						<?php endif?>
					</tbody>
				</table>
			</div>
		</div>

		<?php if(user_can('edit_sim') && $serviceStatus !== 'complete'):?>
		<form method="post" action="<?=htmlspecialchars($serviceBaseUrl . '/view/' . (int)$serviceRow->id, ENT_QUOTES, 'UTF-8')?>" enctype="multipart/form-data" class="card border-0 shadow-sm" id="otherServiceCompletionForm">
			<div class="card-header bg-body">
				<h2 class="h5 mb-0">Record outcome</h2>
			</div>
			<div class="card-body p-4">
				<?=csrf()?>
				<div class="row g-3">
					<div class="col-md-6">
						<label class="form-label fw-semibold" for="otherServiceStatus">Status</label>
						<input type="hidden" id="otherServiceStatus" name="status" value="">
						<div class="d-flex flex-wrap gap-2" role="group" aria-label="Service outcome">
							<button type="button" class="btn btn-outline-success rounded-pill js-other-service-status-choice" data-status="complete" aria-pressed="false"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>Complete</button>
							<button type="button" class="btn btn-outline-danger rounded-pill js-other-service-status-choice" data-status="not_complete" aria-pressed="false"><i class="fa-solid fa-xmark me-1" aria-hidden="true"></i>Not complete</button>
						</div>
						<?php if(!empty($serviceErrors['status'])):?><div class="text-danger small mt-1"><?=htmlspecialchars($serviceErrors['status'], ENT_QUOTES, 'UTF-8')?></div><?php endif?>
					</div>
					<div class="col-md-6">
						<label class="form-label fw-semibold" for="otherServiceProof">Proof picture from customer</label>
						<input class="form-control" type="file" id="otherServiceProof" name="proof_image" accept="image/*" aria-describedby="otherServiceProofHelp">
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
