<div class="modal fade" id="cashpickupRejectModal" tabindex="-1" aria-labelledby="cashpickupRejectModalLabel" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<form method="post" id="cashpickupRejectForm">
				<div class="modal-header">
					<h5 class="modal-title" id="cashpickupRejectModalLabel">Reject cashpickup transaction</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body">
					<?=csrf()?>
					<input type="hidden" name="customer_id" id="cashpickupRejectCustomerId" value="">
					<input type="hidden" name="return_to_view" id="cashpickupRejectReturnToView" value="0">
					<input type="hidden" name="return_to_withdraw" id="cashpickupRejectReturnToWithdraw" value="0">
					<label for="cashpickupRejectionReason" class="form-label">Rejection reason <span class="text-danger">*</span></label>
					<textarea class="form-control" id="cashpickupRejectionReason" name="denial_reason" rows="4" maxlength="500" required placeholder="Explain why this transaction is being rejected"></textarea>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep transaction</button>
					<button type="submit" class="btn btn-danger"><i class="fa fa-times me-1" aria-hidden="true"></i>Reject transaction</button>
				</div>
			</form>
		</div>
	</div>
</div>
<script>
	(function(){
		var modal = document.getElementById('cashpickupRejectModal');
		var form = document.getElementById('cashpickupRejectForm');
		var reason = document.getElementById('cashpickupRejectionReason');
		var customerId = document.getElementById('cashpickupRejectCustomerId');
		var returnToView = document.getElementById('cashpickupRejectReturnToView');
		var returnToWithdraw = document.getElementById('cashpickupRejectReturnToWithdraw');
		if (!modal || !form || !reason || !customerId || !returnToView || !returnToWithdraw) return;
		document.addEventListener('click', function(event){
			var trigger = event.target.closest('[data-cashpickup-reject]');
			if (!trigger) return;
			form.action = trigger.getAttribute('data-deny-url') || '';
			customerId.value = trigger.getAttribute('data-customer-id') || '';
			returnToView.value = trigger.getAttribute('data-reject-return-view') === '1' ? '1' : '0';
			returnToWithdraw.value = trigger.getAttribute('data-reject-return-withdraw') === '1' ? '1' : '0';
			reason.value = '';
			if (window.bootstrap && bootstrap.Modal) {
				bootstrap.Modal.getOrCreateInstance(modal).show();
			}
		});
		modal.addEventListener('shown.bs.modal', function(){ reason.focus(); });
	})();
</script>
