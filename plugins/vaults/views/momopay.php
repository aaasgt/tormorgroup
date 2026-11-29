<?php

$momopayIsManager = \Vaults\canManage();
$momopayManagementHome = !empty($momopayManagementHome);
$momopayBranches = $momopayBranches ?? [];
$momopayCreatableBranches = array_filter($momopayBranches, static function ($branch): bool {
    return empty($branch->vault_id);
});
$momopayTargetBranchId = (int)($momopayTargetBranchId ?? 0);
$momopayBranchListUrl = (string)($momopayBranchListUrl ?? (ROOT . '/admin/vaults/operations?tab=momopay'));
$momopayBranchId = (int)($momopayBranchId ?? 0);
$momopayVault = $momopaySummary['vault'] ?? null;
$momopayBranchName = (string)($momopayBranchName ?? $momopayVault->branch_name ?? 'Your branch');
$momopayBalance = (float)($momopaySummary['balance'] ?? 0);
$momopayAvailableBalance = (float)($momopaySummary['available_balance'] ?? $momopayBalance);
$momopayReservedBalance = (float)($momopaySummary['reserved_balance'] ?? 0);
$momopayStaff = $momopayStaff ?? [];
$momopayTransferStaff = $momopayTransferStaff ?? [];
$momopayMtnAccounts = $momopayMtnAccounts ?? [];
$momopayHigherRoles = $momopayHigherRoles ?? [];
$momopayTransfers = $momopayTransfers ?? [];
$momopayReconciliations = $momopayReconciliations ?? [];
$momopayMovements = $momopayMovements ?? [];
$momopayNotifications = $momopayNotifications ?? [];
$momopayAuditEvents = $momopayAuditEvents ?? [];
$momopayVarianceTrend = $momopayVarianceTrend ?? [];
$momopayTrendMax = 0.0;
foreach ($momopayVarianceTrend as $varianceMonth) {
    $momopayTrendMax = max($momopayTrendMax, (float)($varianceMonth->total_abs_variance ?? 0));
}
$momopayIsEmbedded = !empty($momopayIsEmbedded);
$momopaySection = $momopayIsEmbedded
    ? (string)($_GET['momopay_section'] ?? 'statement')
    : (string)($_GET['section'] ?? 'statement');
if ($momopaySection === 'overview') {
    $momopaySection = 'statement';
}
if (!in_array($momopaySection, ['transfers', 'reconciliation', 'statement'], true)) {
    $momopaySection = 'statement';
}
$momopayToday = date('Y-m-d');
$momopayTodayReconciliation = null;
foreach ($momopayReconciliations as $reconciliation) {
    if ((string)$reconciliation->reconciliation_date === $momopayToday) {
        $momopayTodayReconciliation = $reconciliation;
        break;
    }
}
$momopayPendingTransfers = (int)($momopayPendingTransfersTotal ?? count(array_filter(
    $momopayTransfers,
    static function ($transfer): bool {
        return in_array((string)$transfer->status, ['Pending First Party', 'Pending Second Party'], true);
    }
)));
$momopayAvgCompletionMinutes = (int)round((float)($momopaySummary['avg_completion_minutes'] ?? 0));
$momopayAvgCompletionLabel = $momopayAvgCompletionMinutes > 0
    ? ($momopayAvgCompletionMinutes >= 1440
        ? number_format($momopayAvgCompletionMinutes / 1440, 1) . ' days'
        : ($momopayAvgCompletionMinutes >= 60
            ? intdiv($momopayAvgCompletionMinutes, 60) . 'h ' . ($momopayAvgCompletionMinutes % 60) . 'm'
            : $momopayAvgCompletionMinutes . ' min'))
    : 'No recent completions';
$momopayName = static function ($user): string {
    return trim((string)($user->first_name ?? '') . ' ' . (string)($user->last_name ?? '')) ?: 'Staff member';
};
$momopayAgeLabel = static function (int $hours): string {
    $hours = max(0, $hours);
    if ($hours < 24) {
        return $hours . ' ' . ($hours === 1 ? 'hour' : 'hours');
    }
    $days = intdiv($hours, 24);
    $remainingHours = $hours % 24;
    return $days . ' ' . ($days === 1 ? 'day' : 'days')
        . ($remainingHours > 0 ? ' ' . $remainingHours . ' ' . ($remainingHours === 1 ? 'hour' : 'hours') : '');
};
$momopayProofUrl = static function ($path): string {
    $path = trim((string)$path);
    return $path === '' ? '' : rtrim(ROOT, '/') . '/' . ltrim($path, '/');
};
$momopayProofPreview = static function ($path, string $label, bool $compact = false) use ($momopayProofUrl): string {
    $url = $momopayProofUrl($path);
    if ($url === '') {
        return '';
    }

    return '<button class="momopay-proof-preview' . ($compact ? ' momopay-proof-preview--compact' : '') . '" type="button" data-momopay-image-open data-image-src="' . esc($url)
        . '" data-image-alt="' . esc($label) . '"><img src="' . esc($url) . '" alt="' . esc($label)
        . '" loading="lazy"><span>' . esc($label) . ' · View image</span></button>';
};
$momopaySelected = static function (int $actual, int $expected): string {
    return $actual === $expected ? ' selected' : '';
};
$momopayCsrfField = csrf() . '<input type="hidden" name="momopay_evault" value="1">'
    . '<input type="hidden" name="momopay_branch_id" value="' . $momopayBranchId . '">'
    . ($momopayIsEmbedded
        ? '<input type="hidden" name="vault_return_to" value="backoffice">'
        : '');
$momopayBackUrl = $momopayIsEmbedded
    ? ROOT . '/admin/back_office/list#vaults'
    : ROOT . '/admin/vaults' . (!empty($momopayIsOperationsView) ? '/operations' : '');
$momopayCurrentUrl = $momopayIsEmbedded
    ? ROOT . '/admin/back_office/list?vault_section=momopay&momopay_section=' . rawurlencode($momopaySection) . '#vaults'
    : ROOT . '/admin/vaults' . (!empty($momopayIsOperationsView) ? '/operations' : '') . '?tab=momopay&section=' . rawurlencode($momopaySection);
?>
<style>
    .momopay-page { --mp-accent:#f59e0b; --mp-accent-soft:rgba(245,158,11,.12); }
    .momopay-hero { position:relative; overflow:hidden; border:0; border-radius:1.15rem; color:#fff; background:linear-gradient(125deg,#0f172a,#12344a 65%,#0f766e); }
    .momopay-hero:after { content:""; position:absolute; width:15rem; height:15rem; right:-5rem; top:-7rem; border:1.5rem solid rgba(255,255,255,.07); border-radius:50%; pointer-events:none; }
    .momopay-metric { height:100%; padding:1rem; border:1px solid var(--bs-border-color); border-radius:.9rem; background:var(--bs-tertiary-bg); }
    .momopay-metric-icon { display:grid; width:2.35rem; height:2.35rem; place-items:center; border-radius:.8rem; color:#9a5b00; background:var(--mp-accent-soft); }
    .momopay-metric-value { font-size:clamp(1.05rem,3vw,1.45rem); font-weight:750; font-variant-numeric:tabular-nums; overflow-wrap:anywhere; }
    .momopay-section { border:1px solid var(--bs-border-color); border-radius:1rem; background:var(--bs-body-bg); }
    .momopay-section-head { display:flex; align-items:center; justify-content:space-between; gap:.75rem; padding:1rem 1.15rem; border-bottom:1px solid var(--bs-border-color); }
    .momopay-section-body { padding:1rem 1.15rem; }
    .momopay-status { white-space:nowrap; }
    .momopay-party { display:flex; align-items:center; justify-content:space-between; gap:.35rem .65rem; padding:.2rem 0; }
    .momopay-party-details { min-width:0; }
    .momopay-party-role { color:var(--bs-secondary-color); font-size:.68rem; font-weight:700; letter-spacing:.035em; text-transform:uppercase; }
    .momopay-party-name { overflow-wrap:anywhere; }
    .momopay-party-status { flex:0 0 auto; font-size:.68rem; white-space:nowrap; }
    .momopay-workflow { margin-bottom:1rem; padding:1rem; border:1px solid var(--bs-border-color); border-radius:.85rem; background:var(--bs-tertiary-bg); }
    .momopay-workflow-steps { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.65rem; }
    .momopay-workflow-step { min-width:0; padding:.8rem; border:1px solid var(--bs-border-color); border-radius:.7rem; background:var(--bs-body-bg); }
    .momopay-workflow-step.is-complete { border-color:rgba(var(--bs-success-rgb),.5); }
    .momopay-workflow-step.is-current { border-color:rgba(var(--bs-warning-rgb),.65); box-shadow:0 0 0 .15rem rgba(var(--bs-warning-rgb),.1); }
    .momopay-workflow-step.is-stopped { border-color:rgba(var(--bs-danger-rgb),.45); }
    .momopay-workflow-step-title { font-weight:700; }
    .momopay-workflow-step-detail { min-height:2.5em; color:var(--bs-secondary-color); font-size:.8rem; overflow-wrap:anywhere; }
    .momopay-workflow-status { display:inline-block; margin-top:.5rem; font-size:.7rem; white-space:normal; }
    .momopay-transfer-details { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.65rem; margin-bottom:1rem; }
    .momopay-transfer-detail { min-width:0; padding:.7rem .8rem; border:1px solid var(--bs-border-color); border-radius:.65rem; }
    .momopay-transfer-detail-label { color:var(--bs-secondary-color); font-size:.72rem; }
    .momopay-transfer-detail-value { font-weight:600; overflow-wrap:anywhere; }
    .momopay-proof-previews { display:flex; flex-wrap:wrap; gap:.75rem; }
    .momopay-proof-preview { display:grid; gap:.35rem; width:min(100%,12rem); padding:.4rem; border:1px solid var(--bs-border-color); border-radius:.75rem; color:var(--bs-body-color); background:var(--bs-tertiary-bg); text-align:left; }
    .momopay-proof-preview:hover,.momopay-proof-preview:focus-visible { border-color:var(--bs-primary); box-shadow:0 0 0 .2rem rgba(var(--bs-primary-rgb),.14); }
    .momopay-proof-preview img { width:100%; height:7.25rem; border-radius:.5rem; object-fit:cover; background:var(--bs-secondary-bg); }
    .momopay-proof-preview span { padding:0 .2rem; font-size:.75rem; font-weight:600; }
    .momopay-proof-preview--compact { width:5.5rem; padding:.2rem; }
    .momopay-proof-preview--compact img { height:3.25rem; border-radius:.4rem; }
    .momopay-proof-preview--compact span { font-size:.65rem; }
    .momopay-audit-json { max-height:16rem; overflow:auto; margin:.4rem 0 0; padding:.65rem; border-radius:.5rem; color:var(--bs-body-color); background:var(--bs-tertiary-bg); font-size:.75rem; white-space:pre-wrap; overflow-wrap:anywhere; }
    .momopay-trend-row { display:grid; grid-template-columns:4.5rem minmax(4rem,1fr) auto; align-items:center; gap:.65rem; padding:.45rem 0; }
    .momopay-trend-track { height:.5rem; overflow:hidden; border-radius:999px; background:var(--bs-secondary-bg); }
    .momopay-trend-bar { display:block; height:100%; border-radius:inherit; background:linear-gradient(90deg,#f59e0b,#0f766e); }
    .momopay-image-viewer { position:fixed; z-index:1110; inset:0; display:none; align-items:center; justify-content:center; padding:1rem; background:rgba(2,6,23,.9); }
    .momopay-image-viewer.is-open { display:flex; }
    .momopay-image-viewer-content { display:flex; flex-direction:column; align-items:center; width:min(100%,70rem); max-height:100%; gap:.75rem; }
    .momopay-image-viewer-header { display:flex; align-items:center; justify-content:space-between; width:100%; gap:1rem; color:#fff; }
    .momopay-image-viewer-image { display:block; max-width:100%; max-height:calc(100vh - 7rem); object-fit:contain; border-radius:.75rem; background:#0f172a; box-shadow:0 1.5rem 4rem rgba(0,0,0,.4); }
    .momopay-proof-link { display:inline-flex; align-items:center; gap:.35rem; }
    .momopay-table td { vertical-align:middle; }
    .momopay-empty { padding:1.5rem; color:var(--bs-secondary-color); text-align:center; }
    .momopay-tabs { gap:.35rem; padding:.35rem; border:1px solid var(--bs-border-color); border-radius:.9rem; background:var(--bs-tertiary-bg); }
    .momopay-tabs .nav-link { border-radius:.65rem; color:var(--bs-secondary-color); }
    .momopay-tabs .nav-link.active { color:var(--bs-emphasis-color); background:var(--bs-body-bg); box-shadow:0 .15rem .5rem rgba(0,0,0,.08); }
    .momopay-modal { position:fixed; z-index:1090; inset:0; display:none; align-items:center; justify-content:center; padding:1rem; background:rgba(15,23,42,.62); }
    .momopay-modal.is-open { display:flex; }
    .momopay-modal-dialog { width:min(100%,40rem); max-height:calc(100vh - 2rem); overflow:auto; border:1px solid var(--bs-border-color); border-radius:1rem; background:var(--bs-body-bg); box-shadow:0 1.5rem 4rem rgba(0,0,0,.28); }
    .momopay-modal-header,.momopay-modal-footer { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding:1rem 1.25rem; }
    .momopay-modal-header { border-bottom:1px solid var(--bs-border-color); }
    .momopay-modal-footer { justify-content:flex-end; border-top:1px solid var(--bs-border-color); }
    .momopay-modal-body { padding:1.25rem; }
    body.momopay-modal-open { overflow:hidden; }
    .momopay-page .select2-container { width:100% !important; }
    .momopay-page .select2-container--default .select2-selection--single {
        display:flex; align-items:center; min-height:44px; padding-right:2.25rem;
        border:1px solid var(--bs-border-color); border-radius:.6rem; background:var(--bs-body-bg);
    }
    .momopay-page .select2-container--default .select2-selection--single .select2-selection__rendered {
        display:flex; align-items:center; min-width:0; color:var(--bs-body-color); line-height:1.25; padding-left:.75rem;
    }
    .momopay-page .select2-container--default .select2-selection--single .select2-selection__arrow { height:42px; }
    .momopay-page .select2-container--default.select2-container--focus .select2-selection--single,
    .momopay-page .select2-container--default.select2-container--open .select2-selection--single {
        border-color:var(--bs-primary); box-shadow:0 0 0 .2rem rgba(var(--bs-primary-rgb),.14);
    }
    .momopay-page .select2-dropdown {
        z-index:1095; overflow:hidden; border:1px solid var(--bs-border-color); border-radius:.65rem;
        background:var(--bs-body-bg); color:var(--bs-body-color); box-shadow:0 1rem 2rem rgba(0,0,0,.18);
    }
    .momopay-page .select2-container--default .select2-search--dropdown { padding:.5rem; }
    .momopay-page .select2-container--default .select2-search--dropdown .select2-search__field {
        border:1px solid var(--bs-border-color); border-radius:.45rem; background:var(--bs-body-bg); color:var(--bs-body-color);
    }
    .momopay-page .select2-container--default .select2-results__option { padding:.55rem .75rem; color:var(--bs-body-color); }
    .momopay-page .select2-container--default .select2-results__option--highlighted[aria-selected] { background:var(--bs-primary); color:var(--bs-white); }
    .momopay-select-option { display:inline-flex; align-items:center; gap:.55rem; min-width:0; }
    .momopay-select-option i { width:1rem; color:var(--bs-primary); text-align:center; }
    @media(max-width:767.98px) {
        .momopay-section-head,.momopay-section-body { padding:.85rem; }
        .momopay-table thead { display:none; }
        .momopay-table tbody tr { display:grid; gap:.45rem; margin:.6rem 0; padding:.75rem; border:1px solid var(--bs-border-color); border-radius:.85rem; background:var(--bs-tertiary-bg); }
        .momopay-table tbody td { display:flex; justify-content:space-between; gap:.75rem; padding:.2rem 0; border:0; text-align:right; }
        .momopay-table tbody td:before { content:attr(data-label); color:var(--bs-secondary-color); font-size:.75rem; font-weight:600; text-align:left; }
        .momopay-table tbody td:first-child { display:block; text-align:left; }
        .momopay-table tbody td:first-child:before { content:none; }
        .momopay-table tbody td[data-label="Parties"] { display:block; text-align:left; }
        .momopay-table tbody td[data-label="Parties"]:before { display:block; margin-bottom:.35rem; }
        .momopay-party { align-items:flex-start; }
        .momopay-workflow-steps,.momopay-transfer-details { grid-template-columns:minmax(0,1fr); }
        .momopay-tabs { flex-wrap:nowrap; overflow-x:auto; }
        .momopay-tabs .nav-link { white-space:nowrap; }
    }
</style>

<main class="momopay-page container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <div class="text-uppercase small fw-semibold text-warning-emphasis">Branch e-Vault</div>
            <h1 class="h3 mb-1">Vaults · Momopay e-Vault</h1>
            <div class="text-muted"><?= esc($momopayBranchName) ?> · MTN MoMoPay funds</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (!empty($momopayIsOperationsView) && !$momopayManagementHome): ?>
                <a class="btn btn-outline-primary" href="<?= esc($momopayBranchListUrl) ?>"><i class="fa fa-list me-1" aria-hidden="true"></i> Branch e-Vaults</a>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="<?= esc($momopayBackUrl) ?>"><i class="fa fa-vault me-1" aria-hidden="true"></i> Cash vaults</a>
        </div>
    </div>
    <nav class="nav nav-pills mb-3" aria-label="Vault type">
        <a class="nav-link" href="<?= esc($momopayBackUrl) ?>"><i class="fa fa-building-columns me-1" aria-hidden="true"></i> Cash vaults</a>
        <a class="nav-link active" aria-current="page" href="<?= esc($momopayCurrentUrl) ?>"><i class="fa fa-mobile-screen-button me-1" aria-hidden="true"></i> Momopay e-Vault</a>
    </nav>

    <?php if ($momopayManagementHome): ?>
        <section class="momopay-section mb-3">
            <div class="momopay-section-head">
                <div>
                    <h2 class="h5 mb-1"><i class="fa fa-building me-1 text-warning" aria-hidden="true"></i> Branch e-Vaults</h2>
                    <div class="small text-muted">Create one Momopay e-Vault for each active branch, then open it to view its balance and workflows.</div>
                </div>
                <button class="btn btn-primary btn-sm text-nowrap" type="button" data-momopay-open="create-branch"<?= $momopayCreatableBranches ? '' : ' disabled' ?>>
                    <i class="fa fa-plus me-1" aria-hidden="true"></i> Create e-Vault
                </button>
            </div>
            <div class="momopay-section-body">
                <div class="alert alert-info">
                    <div class="fw-semibold mb-1">How branch e-Vaults work</div>
                    <div class="small">Each branch has its own separate e-Vault. It holds funds from eZwich transfers and service commissions. An eZwich transfer is credited when performed and saved as Approved; staff commissions are credited after staff submit them through Backoffice Pay Commission and the assigned higher role approves them. A higher role initiates each payout and assigns two branch staff. The initiating higher role can edit or reject the request until the first party acts; after sending, the first party uploads proof and the recipient confirms with MTN transaction proof. Staff submit end-of-day balance reconciliation, a second party confirms it, and the assigned higher role closes the day.</div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle momopay-table mb-0">
                        <thead><tr><th>Branch</th><th>Status</th><th>Available balance</th><th>Created</th><th></th></tr></thead>
                        <tbody>
                        <?php if (!$momopayBranches): ?><tr><td class="momopay-empty" colspan="5">No active branches found.</td></tr><?php endif; ?>
                        <?php foreach ($momopayBranches as $branch): ?>
                            <?php $hasAnyBranchVault = !empty($branch->vault_id); $hasBranchVault = $hasAnyBranchVault && (int)$branch->vault_active === 1; ?>
                            <tr>
                                <td data-label="Branch"><strong><?= esc((string)$branch->branch_name) ?></strong></td>
                                <td data-label="Status"><span class="badge <?= $hasBranchVault ? 'text-bg-success' : ($hasAnyBranchVault ? 'text-bg-warning' : 'text-bg-secondary') ?>"><?= $hasBranchVault ? 'Created' : ($hasAnyBranchVault ? 'Inactive' : 'Not created') ?></span></td>
                                <td data-label="Balance"><?= $hasBranchVault ? 'GH₵ ' . number_format((float)$branch->balance, 2) : '—' ?></td>
                                <td data-label="Created"><?= $hasAnyBranchVault && !empty($branch->vault_created_at) ? esc(date('j M Y', strtotime((string)$branch->vault_created_at))) : '—' ?></td>
                                <td data-label="Action" class="text-end">
                                    <?php if ($hasBranchVault): ?>
                                        <a class="btn btn-sm btn-outline-primary" href="<?= esc($momopayBranchListUrl) ?>&amp;branch_id=<?= (int)$branch->branch_id ?>"><i class="fa fa-arrow-up-right-from-square me-1" aria-hidden="true"></i> Open e-Vault</a>
                                    <?php elseif (!$hasAnyBranchVault): ?>
                                        <button class="btn btn-sm btn-primary" type="button" data-momopay-create-branch="<?= (int)$branch->branch_id ?>" data-branch-name="<?= esc((string)$branch->branch_name) ?>"><i class="fa fa-plus me-1" aria-hidden="true"></i> Create</button>
                                    <?php else: ?>
                                        <span class="small text-muted">Contact an administrator</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <div class="momopay-modal" data-momopay-modal="create-branch" aria-hidden="true">
            <div class="momopay-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="momopayCreateBranchTitle">
                <form method="post">
                    <div class="momopay-modal-header"><div><h2 class="h5 mb-1" id="momopayCreateBranchTitle">Create branch e-Vault</h2><div class="small text-muted">This creates a separate Momopay ledger for the selected branch.</div></div><button class="btn-close" type="button" data-momopay-close aria-label="Close"></button></div>
                    <div class="momopay-modal-body">
                        <?= $momopayCsrfField ?><input type="hidden" name="action" value="create_branch_vault">
                        <label class="form-label" for="momopayCreateBranchSelect">Branch</label>
                        <select class="form-select mb-3" id="momopayCreateBranchSelect" name="branch_id" required data-momopay-create-branch-select>
                            <option value="">Select a branch</option>
                            <?php foreach ($momopayBranches as $branch): ?>
                                <?php if (empty($branch->vault_id)): ?><option value="<?= (int)$branch->branch_id ?>"><?= esc((string)$branch->branch_name) ?></option><?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <div class="alert alert-warning mb-0">You are creating the e-Vault for <strong data-momopay-create-branch-name>the selected branch</strong>. It will be visible to staff assigned to that branch.</div>
                    </div>
                    <div class="momopay-modal-footer"><button class="btn btn-outline-secondary" type="button" data-momopay-close>Cancel</button><button class="btn btn-primary" type="submit">Create branch e-Vault</button></div>
                </form>
            </div>
        </div>
    <?php elseif (!$momopayVault): ?>
        <section class="momopay-section">
            <div class="momopay-section-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h2 class="h5 mb-1">Momopay e-Vault is not set up</h2>
                    <p class="text-muted mb-0">Set up the branch account to start tracking approved eZwich transfers and staff commissions.</p>
                </div>
                <?php if ($momopayIsManager): ?>
                    <button class="btn btn-primary" type="button" data-momopay-open="setup">
                        <i class="fa fa-circle-plus me-1" aria-hidden="true"></i> Set up branch e-Vault
                    </button>
                <?php endif; ?>
            </div>
        </section>
        <?php if ($momopayIsManager): ?>
            <div class="momopay-modal" data-momopay-modal="setup" aria-hidden="true">
                <div class="momopay-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="momopaySetupTitle">
                    <form method="post">
                        <div class="momopay-modal-header">
                            <h2 class="h5 mb-0" id="momopaySetupTitle">Set up branch e-Vault</h2>
                            <button class="btn-close" type="button" data-momopay-close aria-label="Close"></button>
                        </div>
                        <div class="momopay-modal-body">
                            <p class="mb-0">This creates the Momopay ledger for <strong><?= esc($momopayBranchName) ?></strong>. It holds eZwich transfer funds and service commissions submitted by staff through Backoffice Pay Commission and approved by the assigned higher role.</p>
                            <?= $momopayCsrfField ?>
                            <input type="hidden" name="action" value="setup_vault">
                            <input type="hidden" name="branch_id" value="<?= $momopayTargetBranchId ?>">
                        </div>
                        <div class="momopay-modal-footer">
                            <button class="btn btn-outline-secondary" type="button" data-momopay-close>Cancel</button>
                            <button class="btn btn-primary" type="submit">Set up e-Vault</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="alert alert-info">
            <div class="fw-semibold mb-1">How this branch e-Vault works</div>
            <div class="small">This vault holds eZwich transfer funds and service commissions. An eZwich transfer is credited when performed and saved as Approved; staff submit commissions through Backoffice Pay Commission and funds are credited after the assigned higher role approves them. A higher role initiates payouts and assigns two branch staff. The initiating higher role can edit or reject the request until the first party acts; then the first party sends the funds and uploads proof, and the recipient confirms with MTN transaction proof. Staff submit end-of-day balance and photo reconciliation, a second party confirms it, and the assigned higher role closes the day.</div>
        </div>
        <section class="momopay-hero card shadow-sm mb-3">
            <div class="card-body p-4 position-relative" style="z-index:1">
                <div class="row align-items-center g-3">
                    <div class="col-12 col-lg">
                        <div class="small text-white-50 mb-1"><i class="fa fa-mobile-screen-button me-1" aria-hidden="true"></i> AVAILABLE E-VAULT BALANCE</div>
                        <div class="display-5 fw-bold">GH₵ <?= number_format($momopayAvailableBalance, 2) ?></div>
                        <div class="small text-white-50 mt-2">Available to transfer · GH₵ <?= number_format($momopayBalance, 2) ?> ledger balance · GH₵ <?= number_format($momopayReservedBalance, 2) ?> reserved in pending transfers</div>
                    </div>
                    <div class="col-6 col-lg-auto"><div class="small text-white-50">Credits this month</div><div class="h4 mb-0">GH₵ <?= number_format((float)($momopaySummary['month_credits'] ?? 0), 2) ?></div></div>
                    <div class="col-6 col-lg-auto"><div class="small text-white-50">Transfers this month</div><div class="h4 mb-0">GH₵ <?= number_format((float)($momopaySummary['month_debits'] ?? 0), 2) ?></div></div>
                </div>
            </div>
        </section>

        <div class="row g-2 mb-3" aria-label="Momopay e-Vault sections">
            <div class="col-12">
                <div class="nav momopay-tabs" role="tablist">
                    <button class="nav-link<?= $momopaySection === 'statement' ? ' active' : '' ?>" id="momopay-tab-statement" type="button" role="tab" aria-controls="momopay-panel-statement" aria-selected="<?= $momopaySection === 'statement' ? 'true' : 'false' ?>" data-momopay-tab="statement"><i class="fa fa-chart-pie me-1" aria-hidden="true"></i> Overview &amp; Statement</button>
                    <button class="nav-link<?= $momopaySection === 'transfers' ? ' active' : '' ?>" id="momopay-tab-transfers" type="button" role="tab" aria-controls="momopay-panel-transfers" aria-selected="<?= $momopaySection === 'transfers' ? 'true' : 'false' ?>" data-momopay-tab="transfers"><i class="fa fa-paper-plane me-1" aria-hidden="true"></i> Transfers<?php if ($momopayPendingTransfers > 0): ?> <span class="badge rounded-pill text-bg-warning ms-1"><?= $momopayPendingTransfers ?></span><?php endif; ?></button>
                    <button class="nav-link<?= $momopaySection === 'reconciliation' ? ' active' : '' ?>" id="momopay-tab-reconciliation" type="button" role="tab" aria-controls="momopay-panel-reconciliation" aria-selected="<?= $momopaySection === 'reconciliation' ? 'true' : 'false' ?>" data-momopay-tab="reconciliation"><i class="fa fa-clipboard-check me-1" aria-hidden="true"></i> Reconciliation</button>
                </div>
            </div>
        </div>

        <section class="momopay-tab-panel" id="momopay-panel-transfers" role="tabpanel" aria-labelledby="momopay-tab-transfers" tabindex="0" data-momopay-panel="transfers"<?= $momopaySection !== 'transfers' ? ' hidden' : '' ?>>
            <section class="momopay-section">
                <div class="momopay-section-head">
                    <div><h2 class="h5 mb-1"><i class="fa fa-paper-plane text-warning me-1" aria-hidden="true"></i> Transfer workflow</h2><div class="small text-muted">The e-Vault is debited after the recipient confirms MTN credit.</div></div>
                    <?php if ($momopayIsManager): ?><button class="btn btn-primary btn-sm text-nowrap" type="button" data-momopay-open="new-transfer"><i class="fa fa-plus me-1" aria-hidden="true"></i> New transfer</button><?php endif; ?>
                </div>
                <div class="momopay-grid-controls row g-2 align-items-end p-3 border-bottom" data-momopay-grid-controls="transfers">
                    <div class="col-12 col-lg"><label class="form-label small mb-1" for="momopayTransferSearch">Search transfers</label><input class="form-control form-control-sm" id="momopayTransferSearch" type="search" placeholder="Reference, staff, MTN number…" data-momopay-filter="search"></div>
                    <div class="col-6 col-lg-3"><label class="form-label small mb-1" for="momopayTransferStatus">Status</label><select class="form-select form-select-sm" id="momopayTransferStatus" data-momopay-filter="status"><option value="">All statuses</option><option>Pending First Party</option><option>Pending Second Party</option><option>Approved</option><option>Rejected</option></select></div>
                    <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="momopayTransferFrom">From</label><input class="form-control form-control-sm" id="momopayTransferFrom" type="date" data-momopay-filter="date-from"></div>
                    <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="momopayTransferTo">To</label><input class="form-control form-control-sm" id="momopayTransferTo" type="date" data-momopay-filter="date-to"></div>
                    <div class="col-12 col-lg-auto"><button class="btn btn-outline-secondary btn-sm w-100" type="button" data-momopay-filter-reset><i class="fa fa-rotate-left me-1" aria-hidden="true"></i>Clear filters</button></div>
                </div>
                <div class="table-responsive momopay-section-body">
                    <table class="table table-hover momopay-table mb-0" data-momopay-grid="transfers" data-grid-total="<?= (int)($momopayTransferTotal ?? count($momopayTransfers)) ?>">
                        <thead><tr><th>Request</th><th>Amount</th><th>Parties & MTN account</th><th>Status</th><th>Proof / action</th></tr></thead>
                        <tbody>
                        <?php if (!$momopayTransfers): ?><tr data-momopay-grid-empty><td class="momopay-empty" colspan="5">No Momopay transfers yet.</td></tr><?php endif; ?>
                        <?php foreach ($momopayTransfers as $transfer): ?>
                            <?php
                                $isFirstParty = (int)$transfer->first_party_id === $userId;
                                $isRecipient = (int)$transfer->recipient_user_id === $userId;
                                $isInitiator = (int)$transfer->initiated_by === $userId;
                                $pendingFirst = (string)$transfer->status === 'Pending First Party';
                                $pendingRecipient = (string)$transfer->status === 'Pending Second Party';
                                $waitingHours = (int)($transfer->waiting_hours ?? 0);
                                $statusClass = match ((string)$transfer->status) {
                                    'Approved' => 'text-bg-success',
                                    'Rejected' => 'text-bg-danger',
                                    default => 'text-bg-warning',
                                };
                                [$senderStatus, $senderStatusClass] = match ((string)$transfer->status) {
                                    'Pending First Party' => ['Action required', 'text-bg-warning'],
                                    'Pending Second Party' => ['Proof submitted', 'text-bg-info'],
                                    'Approved' => ['Completed', 'text-bg-success'],
                                    'Rejected' => ['Request rejected', 'text-bg-danger'],
                                    default => ['Pending', 'text-bg-secondary'],
                                };
                                [$recipientStatus, $recipientStatusClass] = match ((string)$transfer->status) {
                                    'Pending First Party' => ['Waiting for sender', 'text-bg-secondary'],
                                    'Pending Second Party' => ['Action required', 'text-bg-warning'],
                                    'Approved' => ['Confirmed', 'text-bg-success'],
                                    'Rejected' => ['Request rejected', 'text-bg-danger'],
                                    default => ['Pending', 'text-bg-secondary'],
                                };
                                $canAct = ($isFirstParty && ($pendingFirst || $pendingRecipient))
                                    || ($isRecipient && $pendingRecipient)
                                    || ($momopayIsManager && $isInitiator && $pendingFirst);
                            ?>
                            <tr data-momopay-grid-row data-grid-record-id="<?= (int)$transfer->id ?>" data-grid-status="<?= esc((string)$transfer->status) ?>" data-grid-date="<?= esc(date('Y-m-d', strtotime((string)$transfer->date_created))) ?>">
                                <td data-label="Request"><strong>#<?= (int)$transfer->id ?></strong><div class="small text-muted"><?= esc(date('j M Y H:i', strtotime((string)$transfer->date_created))) ?></div><div class="small text-muted">By <?= esc($momopayName((object)['first_name' => $transfer->initiator_first_name, 'last_name' => $transfer->initiator_last_name])) ?></div></td>
                                <td data-label="Amount"><strong>GH₵ <?= number_format((float)$transfer->amount, 2) ?></strong></td>
                                <td data-label="Parties">
                                    <div class="momopay-party">
                                        <div class="momopay-party-details"><div class="momopay-party-role">Sender · First party</div><strong class="momopay-party-name"><?= esc($momopayName((object)['first_name' => $transfer->first_party_first_name, 'last_name' => $transfer->first_party_last_name])) ?></strong></div>
                                        <span class="badge momopay-party-status <?= $senderStatusClass ?>"><?= esc($senderStatus) ?></span>
                                    </div>
                                    <div class="momopay-party">
                                        <div class="momopay-party-details"><div class="momopay-party-role">Recipient · Second party</div><strong class="momopay-party-name"><?= esc($momopayName((object)['first_name' => $transfer->recipient_first_name, 'last_name' => $transfer->recipient_last_name])) ?></strong></div>
                                        <span class="badge momopay-party-status <?= $recipientStatusClass ?>"><?= esc($recipientStatus) ?></span>
                                    </div>
                                    <div class="small text-muted">MTN <?= esc((string)$transfer->recipient_mtn_number) ?></div>
                                </td>
                                <td data-label="Status"><span class="badge momopay-status <?= $statusClass ?>"><?= esc((string)$transfer->status) ?></span><?php if ($pendingFirst || $pendingRecipient): ?><div class="small mt-1">Needs <?= $pendingFirst ? 'sender · first party' : 'recipient · second party' ?></div><div class="small <?= $waitingHours >= 24 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= $waitingHours >= 24 ? '<i class="fa fa-triangle-exclamation me-1" aria-hidden="true"></i>Overdue · ' : 'Waiting · ' ?><?= esc($momopayAgeLabel($waitingHours)) ?></div><?php endif; ?><?php if (trim((string)$transfer->reject_reason) !== ''): ?><div class="small text-danger mt-1"><?= esc((string)$transfer->reject_reason) ?></div><?php endif; ?></td>
                                <td data-label="Proof / action">
                                    <?php if ($momopayProofUrl($transfer->first_party_proof) !== ''): ?><a class="momopay-proof-link small me-2" href="<?= esc($momopayProofUrl($transfer->first_party_proof)) ?>" target="_blank" rel="noopener noreferrer"><i class="fa fa-image" aria-hidden="true"></i> Sender proof</a><?php endif; ?>
                                    <?php if ($momopayProofUrl($transfer->recipient_proof) !== ''): ?><a class="momopay-proof-link small me-2" href="<?= esc($momopayProofUrl($transfer->recipient_proof)) ?>" target="_blank" rel="noopener noreferrer"><i class="fa fa-image" aria-hidden="true"></i> MTN proof</a><?php endif; ?>
                                    <button class="btn btn-sm btn-outline-secondary d-block mt-1" type="button" data-momopay-open="transfer-<?= (int)$transfer->id ?>"><i class="fa fa-eye me-1" aria-hidden="true"></i> View transfer</button>
                                    <?php if ($canAct): ?><button class="btn btn-sm btn-outline-primary d-block mt-1" type="button" data-momopay-open="transfer-<?= (int)$transfer->id ?>"><i class="fa fa-pen-to-square me-1" aria-hidden="true"></i> Take action</button><?php endif; ?>
                                    <?php if (!$canAct && $momopayProofUrl($transfer->first_party_proof) === '' && $momopayProofUrl($transfer->recipient_proof) === ''): ?><span class="small text-muted">No proof uploaded</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="momopay-grid-footer d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 border-top" data-momopay-grid-footer="transfers">
                    <span class="small text-body-secondary" data-momopay-grid-summary aria-live="polite"></span>
                    <div class="d-flex align-items-center gap-2"><label class="small text-body-secondary" for="momopayTransferPageSize">Rows</label><select class="form-select form-select-sm" id="momopayTransferPageSize" data-momopay-page-size><option>10</option><option selected>25</option><option>50</option><option>100</option></select><button class="btn btn-outline-secondary btn-sm" type="button" data-momopay-prev>Previous</button><span class="small text-nowrap" data-momopay-page></span><button class="btn btn-outline-secondary btn-sm" type="button" data-momopay-next>Next</button></div>
                </div>
            </section>

            <?php foreach ($momopayTransfers as $transfer): ?>
                <?php
                    $isFirstParty = (int)$transfer->first_party_id === $userId;
                    $isRecipient = (int)$transfer->recipient_user_id === $userId;
                    $isInitiator = (int)$transfer->initiated_by === $userId;
                    $pendingFirst = (string)$transfer->status === 'Pending First Party';
                    $pendingRecipient = (string)$transfer->status === 'Pending Second Party';
                    $canAct = ($isFirstParty && ($pendingFirst || $pendingRecipient))
                        || ($isRecipient && $pendingRecipient)
                        || ($momopayIsManager && $isInitiator && $pendingFirst);
                    $hasSenderProof = $momopayProofUrl($transfer->first_party_proof) !== '';
                    $hasRecipientProof = $momopayProofUrl($transfer->recipient_proof) !== '';
                    [$senderStepState, $senderStepStatus] = match ((string)$transfer->status) {
                        'Pending First Party' => ['is-current', 'Awaiting sender'],
                        'Pending Second Party' => ['is-complete', 'Proof submitted'],
                        'Approved' => ['is-complete', 'Proof submitted'],
                        'Rejected' => $hasSenderProof ? ['is-complete', 'Proof submitted'] : ['is-stopped', 'Request rejected'],
                        default => ['', 'Pending'],
                    };
                    [$recipientStepState, $recipientStepStatus] = match ((string)$transfer->status) {
                        'Pending First Party' => ['', 'Waiting for sender'],
                        'Pending Second Party' => ['is-current', 'Awaiting confirmation'],
                        'Approved' => ['is-complete', 'Confirmed'],
                        'Rejected' => [
                            'is-stopped',
                            (int)($transfer->reviewed_by ?? 0) === (int)$transfer->recipient_user_id
                                ? 'Rejected by recipient'
                                : 'Not reached',
                        ],
                        default => ['', 'Pending'],
                    };
                ?>
                <div class="momopay-modal" data-momopay-modal="transfer-<?= (int)$transfer->id ?>" aria-hidden="true">
                    <div class="momopay-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="momopayTransferTitle<?= (int)$transfer->id ?>">
                        <div class="momopay-modal-header">
                            <div>
                                <div class="small text-uppercase fw-semibold text-primary">Transfer request #<?= (int)$transfer->id ?></div>
                                <h2 class="h3 mb-1" id="momopayTransferTitle<?= (int)$transfer->id ?>">GH₵ <?= number_format((float)$transfer->amount, 2) ?></h2>
                                <span class="badge <?= $transfer->status === 'Approved' ? 'text-bg-success' : ($transfer->status === 'Rejected' ? 'text-bg-danger' : 'text-bg-warning') ?>"><?= esc((string)$transfer->status) ?></span>
                            </div>
                            <button class="btn-close" type="button" data-momopay-close aria-label="Close"></button>
                        </div>
                        <div class="momopay-modal-body">
                            <section class="momopay-workflow" aria-label="Transfer workflow map">
                                <h3 class="h6 mb-3"><i class="fa fa-diagram-project text-primary me-1" aria-hidden="true"></i> Workflow map</h3>
                                <div class="momopay-workflow-steps">
                                    <div class="momopay-workflow-step is-complete">
                                        <div class="momopay-workflow-step-title"><i class="fa fa-circle-check text-success me-1" aria-hidden="true"></i> 1. Initiated</div>
                                        <div class="momopay-workflow-step-detail">Higher role · <?= esc($momopayName((object)['first_name' => $transfer->initiator_first_name, 'last_name' => $transfer->initiator_last_name])) ?></div>
                                        <span class="badge text-bg-success momopay-workflow-status">Request created</span>
                                    </div>
                                    <div class="momopay-workflow-step <?= esc($senderStepState) ?>"<?= $pendingFirst ? ' aria-current="step"' : '' ?>>
                                        <div class="momopay-workflow-step-title"><i class="fa fa-paper-plane text-primary me-1" aria-hidden="true"></i> 2. Sender · First party</div>
                                        <div class="momopay-workflow-step-detail"><?= esc($momopayName((object)['first_name' => $transfer->first_party_first_name, 'last_name' => $transfer->first_party_last_name])) ?> · transfer funds and upload proof</div>
                                        <span class="badge <?= $senderStepState === 'is-current' ? 'text-bg-warning' : ($senderStepState === 'is-stopped' ? 'text-bg-danger' : ($senderStepState === 'is-complete' ? 'text-bg-success' : 'text-bg-secondary')) ?> momopay-workflow-status"><?= esc($senderStepStatus) ?></span>
                                    </div>
                                    <div class="momopay-workflow-step <?= esc($recipientStepState) ?>"<?= $pendingRecipient ? ' aria-current="step"' : '' ?>>
                                        <div class="momopay-workflow-step-title"><i class="fa fa-mobile-screen-button text-primary me-1" aria-hidden="true"></i> 3. Recipient · Second party</div>
                                        <div class="momopay-workflow-step-detail"><?= esc($momopayName((object)['first_name' => $transfer->recipient_first_name, 'last_name' => $transfer->recipient_last_name])) ?> · MTN <?= esc((string)$transfer->recipient_mtn_number) ?></div>
                                        <span class="badge <?= $recipientStepState === 'is-current' ? 'text-bg-warning' : ($recipientStepState === 'is-stopped' ? 'text-bg-danger' : ($recipientStepState === 'is-complete' ? 'text-bg-success' : 'text-bg-secondary')) ?> momopay-workflow-status"><?= esc($recipientStepStatus) ?></span>
                                    </div>
                                </div>
                            </section>
                            <div class="momopay-transfer-details">
                                <div class="momopay-transfer-detail"><div class="momopay-transfer-detail-label">Amount</div><div class="momopay-transfer-detail-value">GH₵ <?= number_format((float)$transfer->amount, 2) ?></div></div>
                                <div class="momopay-transfer-detail"><div class="momopay-transfer-detail-label">Created</div><div class="momopay-transfer-detail-value"><?= esc(date('j M Y H:i', strtotime((string)$transfer->date_created))) ?></div></div>
                                <?php if (trim((string)$transfer->notes) !== ''): ?><div class="momopay-transfer-detail"><div class="momopay-transfer-detail-label">Instructions</div><div class="momopay-transfer-detail-value"><?= esc((string)$transfer->notes) ?></div></div><?php endif; ?>
                            </div>
                            <?php if ($hasSenderProof || $hasRecipientProof): ?>
                                <div class="momopay-proof-previews mb-3">
                                    <?= $momopayProofPreview($transfer->first_party_proof, 'Sender transfer proof') ?>
                                    <?= $momopayProofPreview($transfer->recipient_proof, 'Recipient MTN confirmation') ?>
                                </div>
                                <div class="small text-muted mb-3">
                                    <?php if ($hasSenderProof): ?><div><i class="fa fa-upload me-1" aria-hidden="true"></i> Sender proof uploaded by <?= esc($momopayName((object)['first_name' => $transfer->first_party_first_name, 'last_name' => $transfer->first_party_last_name])) ?><?= !empty($transfer->first_party_submitted_at) ? ' · ' . esc(date('j M Y H:i', strtotime((string)$transfer->first_party_submitted_at))) : '' ?></div><?php endif; ?>
                                    <?php if ($hasRecipientProof): ?><div><i class="fa fa-upload me-1" aria-hidden="true"></i> MTN proof submitted by <?= esc($momopayName((object)['first_name' => $transfer->reviewer_first_name ?? '', 'last_name' => $transfer->reviewer_last_name ?? ''])) ?><?= !empty($transfer->reviewed_at) ? ' · ' . esc(date('j M Y H:i', strtotime((string)$transfer->reviewed_at))) : '' ?></div><?php endif; ?>
                                </div>
                            <?php else: ?>
                                <p class="small text-muted mb-3">No proof has been uploaded yet.</p>
                            <?php endif; ?>
                            <?php if (trim((string)$transfer->reject_reason) !== ''): ?><div class="alert alert-danger py-2"><?= esc((string)$transfer->reject_reason) ?></div><?php endif; ?>
                            <?php if ($canAct): ?><hr><h3 class="h6 mb-3">Your available action</h3><?php endif; ?>
                            <?php if ($isFirstParty && ($pendingFirst || $pendingRecipient)): ?>
                                <form method="post" enctype="multipart/form-data" class="mb-3">
                                    <?= $momopayCsrfField ?><input type="hidden" name="action" value="first_party_submit"><input type="hidden" name="transfer_id" value="<?= (int)$transfer->id ?>"><input type="hidden" name="choice" value="<?= $pendingFirst ? 'submit' : 'update' ?>">
                                    <label class="form-label"><?= $pendingFirst ? 'Upload transfer screenshot' : 'Replace sender proof' ?></label>
                                    <input class="form-control mb-2" type="file" name="first_party_proof" accept="image/*" required>
                                    <button class="btn btn-primary" type="submit"><?= $pendingFirst ? 'Submit proof' : 'Update proof' ?></button>
                                </form>
                                <form method="post" onsubmit="return confirm('Reject this transfer request?');">
                                    <?= $momopayCsrfField ?><input type="hidden" name="action" value="first_party_submit"><input type="hidden" name="transfer_id" value="<?= (int)$transfer->id ?>"><input type="hidden" name="choice" value="reject">
                                    <label class="form-label">Reject request</label><input class="form-control mb-2" name="reason" placeholder="Reason for rejecting" required>
                                    <button class="btn btn-outline-danger" type="submit">Reject request</button>
                                </form>
                            <?php elseif ($isRecipient && $pendingRecipient): ?>
                                <form method="post" enctype="multipart/form-data" class="mb-3">
                                    <?= $momopayCsrfField ?><input type="hidden" name="action" value="recipient_review"><input type="hidden" name="transfer_id" value="<?= (int)$transfer->id ?>"><input type="hidden" name="choice" value="approve">
                                    <label class="form-label">Proof of MTN credit</label><input class="form-control mb-2" type="file" name="recipient_proof" accept="image/*" required>
                                    <button class="btn btn-success" type="submit">Confirm &amp; approve</button>
                                </form>
                                <form method="post" onsubmit="return confirm('Reject this transfer?');">
                                    <?= $momopayCsrfField ?><input type="hidden" name="action" value="recipient_review"><input type="hidden" name="transfer_id" value="<?= (int)$transfer->id ?>"><input type="hidden" name="choice" value="reject">
                                    <label class="form-label">Reject transfer</label><input class="form-control mb-2" name="reason" placeholder="Reason for rejecting" required>
                                    <button class="btn btn-outline-danger" type="submit">Reject</button>
                                </form>
                            <?php elseif ($momopayIsManager && $isInitiator && $pendingFirst): ?>
                                <form method="post">
                                    <?= $momopayCsrfField ?><input type="hidden" name="action" value="edit_transfer"><input type="hidden" name="transfer_id" value="<?= (int)$transfer->id ?>">
                                    <div class="mb-3"><label class="form-label">Amount (GHS)</label><input class="form-control" name="amount" type="number" min="0.01" step="0.01" value="<?= esc((string)$transfer->amount) ?>" required></div>
                                    <div class="mb-3"><label class="form-label">First party · sender</label><select class="form-select momopay-transfer-select" name="first_party_id" data-momopay-first-party data-placeholder="Search eligible staff" required><option value="">Select eligible staff</option><?php foreach ($momopayTransferStaff as $staff): ?><option value="<?= (int)$staff->id ?>" data-user-id="<?= (int)$staff->id ?>" data-icon="user"<?= $momopaySelected((int)$transfer->first_party_id, (int)$staff->id) ?>><?= esc($momopayName($staff)) ?></option><?php endforeach; ?></select></div>
                                    <div class="mb-3"><label class="form-label">MTN recipient</label><select class="form-select momopay-transfer-select" name="recipient_sim_assignment_id" data-momopay-edit-recipient data-momopay-second-party data-placeholder="Search eligible MTN accounts" required><option value="">Select eligible MTN account</option><?php foreach ($momopayMtnAccounts as $account): ?><option value="<?= (int)$account->sim_assignment_id ?>" data-user-id="<?= (int)$account->user_id ?>" data-icon="phone"<?= $momopaySelected((int)$transfer->recipient_sim_assignment_id, (int)$account->sim_assignment_id) ?>><?= esc($momopayName($account) . ' · ' . $account->phone_number) ?></option><?php endforeach; ?></select></div>
                                    <div class="mb-3"><label class="form-label">Instructions</label><input class="form-control" name="notes" maxlength="1000" value="<?= esc((string)$transfer->notes) ?>"></div>
                                    <?php if (!$momopayTransferStaff || !$momopayMtnAccounts): ?><div class="alert alert-warning">Available transfer assignees must have a cashdrawer created today and an active assigned MTN SIM.</div><?php endif; ?>
                                    <button class="btn btn-primary" type="submit">Save changes</button>
                                </form>
                                <form method="post" class="mt-3" onsubmit="return confirm('Reject this transfer request before the first party acts?');">
                                    <?= $momopayCsrfField ?><input type="hidden" name="action" value="cancel_transfer"><input type="hidden" name="transfer_id" value="<?= (int)$transfer->id ?>">
                                    <label class="form-label">Reject request before first-party action</label>
                                    <input class="form-control mb-2" name="reason" maxlength="1000" placeholder="Reason for rejecting this request" required>
                                    <button class="btn btn-outline-danger" type="submit"><i class="fa fa-ban me-1" aria-hidden="true"></i> Reject request</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            <details class="momopay-section mt-3">
                <summary class="momopay-section-head"><span><i class="fa-brands fa-whatsapp text-success me-1" aria-hidden="true"></i> <strong>WhatsApp delivery history</strong><span class="badge rounded-pill text-bg-secondary ms-2"><?= count($momopayNotifications) ?></span><span class="small text-muted ms-2">Assigned staff can retry actionable notifications</span></span></summary>
                <div class="table-responsive momopay-section-body">
                    <table class="table table-hover momopay-table mb-0">
                        <thead><tr><th>Attempt</th><th>Recipient / next action</th><th>Result</th><th>Delivery breakdown</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php if (!$momopayNotifications): ?><tr><td colspan="5" class="momopay-empty">No WhatsApp notification attempts yet.</td></tr><?php endif; ?>
                        <?php foreach ($momopayNotifications as $notification): ?>
                            <?php
                                $notificationStatus = (string)$notification->result_status;
                                $notificationStatusClass = match ($notificationStatus) {
                                    'sent' => 'text-bg-success',
                                    'failed', 'partial' => 'text-bg-danger',
                                    'ready' => 'text-bg-info',
                                    default => 'text-bg-secondary',
                                };
                                $canRetryNotification = (int)$notification->retry_available === 1
                                    && ((int)$notification->recipient_id === $userId || $momopayIsManager);
                                $notificationDetails = json_decode((string)$notification->details_json, true);
                                $notificationReasons = json_decode((string)$notification->reasons_json, true);
                                $notificationLinks = json_decode((string)$notification->links_json, true);
                            ?>
                            <tr>
                                <td data-label="Attempt"><strong>#<?= (int)$notification->id ?> · <?= esc(ucwords(str_replace('-', ' ', (string)$notification->record_type))) ?> #<?= (int)$notification->record_id ?></strong><div class="small text-muted"><?= esc(date('j M Y H:i', strtotime((string)$notification->date_created))) ?></div></td>
                                <td data-label="Recipient"><?= esc($momopayName((object)['first_name' => $notification->recipient_first_name, 'last_name' => $notification->recipient_last_name])) ?><div class="small text-muted"><?= esc((string)$notification->next_action) ?></div><?php if (is_array($notificationDetails) && !empty($notificationDetails)): ?><details class="small mt-1"><summary>Message context</summary><div class="mt-1"><?= esc(implode(' · ', array_map(static fn($key, $value): string => ucwords(str_replace('_', ' ', (string)$key)) . ': ' . (is_scalar($value) ? (string)$value : json_encode($value)), array_keys($notificationDetails), array_values($notificationDetails)))) ?></div></details><?php endif; ?></td>
                                <td data-label="Result"><span class="badge <?= $notificationStatusClass ?>"><?= esc(ucfirst($notificationStatus)) ?></span><div class="small text-muted"><?= esc((string)$notification->notification_label) ?></div></td>
                                <td data-label="Delivery breakdown" class="small"><span class="text-success">Sent <?= (int)$notification->sent_count ?></span> · <span class="text-primary">Ready <?= (int)$notification->ready_count ?></span> · <span class="text-danger">Failed <?= (int)$notification->failed_count ?></span> · Skipped <?= (int)$notification->skipped_count ?><?php if (is_array($notificationLinks) && $notificationLinks): ?><div class="mt-1"><?php foreach ($notificationLinks as $notificationLink): ?><?php if (is_string($notificationLink) && filter_var($notificationLink, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($notificationLink, PHP_URL_SCHEME)), ['http', 'https'], true)): ?><a class="d-inline-flex me-2" href="<?= esc($notificationLink) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-whatsapp me-1" aria-hidden="true"></i>Open WhatsApp</a><?php endif; ?><?php endforeach; ?></div><?php endif; ?><?php if (is_array($notificationReasons) && $notificationReasons): ?><details class="mt-1"><summary>Delivery notes</summary><ul class="mb-0"><?php foreach ($notificationReasons as $reason): ?><li><?= esc((string)$reason) ?></li><?php endforeach; ?></ul></details><?php endif; ?></td>
                                <td data-label="Action"><?php if ($canRetryNotification): ?><form method="post" onsubmit="return confirm('Retry this WhatsApp notification?');"><?= $momopayCsrfField ?><input type="hidden" name="action" value="retry_notification"><input type="hidden" name="notification_attempt_id" value="<?= (int)$notification->id ?>"><input type="hidden" name="notification_section" value="<?= esc(in_array((string)$notification->section, ['transfers', 'reconciliation'], true) ? (string)$notification->section : 'transfers') ?>"><button class="btn btn-sm btn-outline-success" type="submit"><i class="fa-brands fa-whatsapp me-1" aria-hidden="true"></i> Retry</button></form><?php elseif ((int)$notification->retry_available === 1): ?><span class="small text-muted">Recipient or manager only</span><?php else: ?><span class="small text-muted">No retry available</span><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
            <details class="momopay-section mt-3">
                <summary class="momopay-section-head"><span><i class="fa fa-shield-halved text-primary me-1" aria-hidden="true"></i> <strong>Append-only audit history</strong><span class="small text-muted ms-2">Recent workflow and notification events</span></span></summary>
                <div class="table-responsive momopay-section-body">
                    <table class="table table-hover momopay-table mb-0">
                        <thead><tr><th>Date</th><th>Activity</th><th>Record</th><th>Actor</th><th>Event details</th></tr></thead>
                        <tbody>
                        <?php if (!$momopayAuditEvents): ?><tr><td colspan="5" class="momopay-empty">No audit events have been recorded yet.</td></tr><?php endif; ?>
                        <?php foreach ($momopayAuditEvents as $auditEvent): ?>
                            <?php
                                $auditDetails = json_decode((string)$auditEvent->details_json, true);
                                $auditDetailsJson = is_array($auditDetails)
                                    ? json_encode($auditDetails, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                                    : (string)$auditEvent->details_json;
                            ?>
                            <tr>
                                <td data-label="Date"><?= esc(date('j M Y H:i', strtotime((string)$auditEvent->date_created))) ?></td>
                                <td data-label="Activity"><?= esc(ucwords(str_replace('_', ' ', (string)$auditEvent->event_type))) ?></td>
                                <td data-label="Record"><?= esc(ucwords(str_replace('_', ' ', (string)$auditEvent->entity_type))) ?> #<?= (int)$auditEvent->entity_id ?></td>
                                <td data-label="Actor"><?= esc($momopayName($auditEvent)) ?></td>
                                <td data-label="Event details"><details><summary>View details</summary><pre class="momopay-audit-json"><?= esc(is_string($auditDetailsJson) ? $auditDetailsJson : '') ?></pre></details></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </section>

        <?php if ($momopayIsManager): ?>
            <div class="momopay-modal" data-momopay-modal="new-transfer" aria-hidden="true">
                <div class="momopay-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="momopayNewTransferTitle">
                    <form method="post">
                        <div class="momopay-modal-header"><div><h2 class="h5 mb-1" id="momopayNewTransferTitle">Initiate a transfer</h2><div class="small text-muted">Assign a sender and the MTN account holder in your branch.</div></div><button class="btn-close" type="button" data-momopay-close aria-label="Close"></button></div>
                        <div class="momopay-modal-body">
                            <?= $momopayCsrfField ?><input type="hidden" name="action" value="initiate_transfer">
                            <div class="mb-3"><label class="form-label" for="momopayAmount">Amount (GHS)</label><input class="form-control" id="momopayAmount" name="amount" type="number" min="0.01" step="0.01" max="<?= esc((string)$momopayAvailableBalance) ?>" required><div class="form-text">Available to transfer: GH₵ <?= number_format($momopayAvailableBalance, 2) ?>. Pending transfers are reserved until completed or rejected.</div></div>
                            <div class="mb-3"><label class="form-label" for="momopayFirstParty">First party · sender</label><select class="form-select momopay-transfer-select" id="momopayFirstParty" name="first_party_id" data-momopay-first-party data-placeholder="Search eligible staff" required><option value="">Select eligible staff</option><?php foreach ($momopayTransferStaff as $staff): ?><option value="<?= (int)$staff->id ?>" data-user-id="<?= (int)$staff->id ?>" data-icon="user"><?= esc($momopayName($staff)) ?></option><?php endforeach; ?></select></div>
                            <div class="mb-3"><label class="form-label" for="momopayRecipient">Second party · MTN recipient</label><select class="form-select momopay-transfer-select" id="momopayRecipient" name="recipient_sim_assignment_id" data-momopay-second-party data-placeholder="Search eligible MTN accounts" required><option value="">Select eligible MTN account</option><?php foreach ($momopayMtnAccounts as $account): ?><option value="<?= (int)$account->sim_assignment_id ?>" data-user-id="<?= (int)$account->user_id ?>" data-icon="phone"><?= esc($momopayName($account) . ' · ' . $account->phone_number) ?></option><?php endforeach; ?></select></div>
                            <div><label class="form-label" for="momopayTransferNotes">Transfer instructions <span class="text-muted">(optional)</span></label><input class="form-control" id="momopayTransferNotes" name="notes" maxlength="1000" placeholder="Reference or other instructions"></div>
                            <?php if (!$momopayTransferStaff || !$momopayMtnAccounts): ?><div class="alert alert-warning mt-3 mb-0">Only active branch staff with a cashdrawer created today and an active assigned MTN SIM can be selected for a transfer.</div><?php endif; ?>
                        </div>
                        <div class="momopay-modal-footer"><button class="btn btn-outline-secondary" type="button" data-momopay-close>Cancel</button><button class="btn btn-primary" type="submit"<?= (!$momopayTransferStaff || !$momopayMtnAccounts) ? ' disabled' : '' ?>><i class="fa fa-paper-plane me-1" aria-hidden="true"></i> Assign transfer</button></div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <section class="momopay-tab-panel" id="momopay-panel-reconciliation" role="tabpanel" aria-labelledby="momopay-tab-reconciliation" tabindex="0" data-momopay-panel="reconciliation"<?= $momopaySection !== 'reconciliation' ? ' hidden' : '' ?>>
            <section class="momopay-section">
                <div class="momopay-section-head">
                    <div><h2 class="h5 mb-1"><i class="fa fa-clipboard-check text-warning me-1" aria-hidden="true"></i> End-of-day reconciliation</h2><div class="small text-muted">Staff submits the count, a second party confirms, and a higher role closes the day.</div></div>
                    <?php if (!$momopayTodayReconciliation || (string)$momopayTodayReconciliation->status === 'Rejected'): ?><button class="btn btn-primary btn-sm text-nowrap" type="button" data-momopay-open="submit-reconciliation"><i class="fa fa-plus me-1" aria-hidden="true"></i> Submit count</button><?php endif; ?>
                </div>
                <div class="momopay-section-body">
                    <?php if ($momopayTodayReconciliation && (string)$momopayTodayReconciliation->status !== 'Rejected'): ?>
                        <div class="alert alert-info mb-0 d-flex flex-wrap justify-content-between gap-2">
                            <span>Today’s reconciliation: <strong><?= esc((string)$momopayTodayReconciliation->status) ?></strong></span>
                            <?php $todayVariance = round((float)$momopayTodayReconciliation->counted_balance - (float)$momopayTodayReconciliation->system_balance, 2); ?>
                            <span>System GH₵ <?= number_format((float)$momopayTodayReconciliation->system_balance, 2) ?> · Counted GH₵ <?= number_format((float)$momopayTodayReconciliation->counted_balance, 2) ?> · Variance <strong class="<?= $todayVariance < 0 ? 'text-danger' : ($todayVariance > 0 ? 'text-success' : '') ?>"><?= $todayVariance > 0 ? '+' : ($todayVariance < 0 ? '−' : '') ?>GH₵ <?= number_format(abs($todayVariance), 2) ?></strong></span>
                        </div>
                    <?php else: ?>
                        <div class="text-muted small">No reconciliation has been submitted for today.</div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="momopay-section mt-3">
                <div class="momopay-section-head"><div><h2 class="h5 mb-1">Reconciliation history</h2><div class="small text-muted">Review submitted counts, proofs, and approval progress.</div></div></div>
                <div class="table-responsive momopay-section-body">
                    <table class="table table-hover momopay-table mb-0">
                        <thead><tr><th>Date / submitted by</th><th>Balances</th><th>Status / photo</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php if (!$momopayReconciliations): ?><tr><td colspan="4" class="momopay-empty">No reconciliation records.</td></tr><?php endif; ?>
                        <?php foreach ($momopayReconciliations as $reconciliation): ?>
                            <?php
                                $isSecondParty = (int)$reconciliation->second_party_id === $userId;
                                $isHigherReviewer = (int)$reconciliation->assigned_higher_role_id === $userId && $momopayIsManager;
                                $reconciliationVariance = round((float)$reconciliation->counted_balance - (float)$reconciliation->system_balance, 2);
                                $canReview = ($isSecondParty && $reconciliation->status === 'Pending Second Party')
                                    || ($isHigherReviewer && $reconciliation->status === 'Pending Higher Role');
                            ?>
                            <tr>
                                <td data-label="Date"><strong><?= esc(date('j M Y', strtotime((string)$reconciliation->reconciliation_date))) ?></strong><div class="small text-muted">By <?= esc($momopayName((object)['first_name' => $reconciliation->submitter_first_name, 'last_name' => $reconciliation->submitter_last_name])) ?></div></td>
                                <td data-label="Balances"><div>System GH₵ <?= number_format((float)$reconciliation->system_balance, 2) ?></div><div>Counted GH₵ <?= number_format((float)$reconciliation->counted_balance, 2) ?></div><div class="small">Variance <strong class="<?= $reconciliationVariance < 0 ? 'text-danger' : ($reconciliationVariance > 0 ? 'text-success' : '') ?>"><?= $reconciliationVariance > 0 ? '+' : ($reconciliationVariance < 0 ? '−' : '') ?>GH₵ <?= number_format(abs($reconciliationVariance), 2) ?></strong></div><?php if (abs($reconciliationVariance) > .01): ?><span class="badge text-bg-warning">Variance</span><?php endif; ?></td>
                                <td data-label="Status"><span class="badge <?= $reconciliation->status === 'Closed' ? 'text-bg-success' : ($reconciliation->status === 'Rejected' ? 'text-bg-danger' : 'text-bg-warning') ?>"><?= esc((string)$reconciliation->status) ?></span><div class="momopay-proof-previews mt-2"><?= $momopayProofPreview($reconciliation->proof_image, 'Reconciliation photo', true) ?></div><div class="small text-muted">Proof by <?= esc($momopayName((object)['first_name' => $reconciliation->proof_uploader_first_name, 'last_name' => $reconciliation->proof_uploader_last_name])) ?><?= !empty($reconciliation->proof_uploaded_at) ? ' · ' . esc(date('j M Y H:i', strtotime((string)$reconciliation->proof_uploaded_at))) : '' ?></div><?php if (trim((string)$reconciliation->notes) !== ''): ?><details class="small mt-1"><summary>Staff notes</summary><div><?= esc((string)$reconciliation->notes) ?></div></details><?php endif; ?><?php if (trim((string)$reconciliation->variance_reason) !== ''): ?><details class="small mt-1"><summary>Reviewer variance explanation</summary><div><?= esc((string)$reconciliation->variance_reason) ?></div></details><?php endif; ?><?php if (trim((string)$reconciliation->reject_reason) !== ''): ?><div class="small text-danger"><?= esc((string)$reconciliation->reject_reason) ?></div><?php endif; ?></td>
                                <td data-label="Action"><?php if ($canReview): ?><button class="btn btn-sm btn-outline-primary" type="button" data-momopay-open="reconciliation-<?= (int)$reconciliation->id ?>">Review</button><?php else: ?><span class="small text-muted">Second party: <?= esc($momopayName((object)['first_name' => $reconciliation->second_party_first_name, 'last_name' => $reconciliation->second_party_last_name])) ?><br>Closer: <?= esc($momopayName((object)['first_name' => $reconciliation->higher_first_name, 'last_name' => $reconciliation->higher_last_name])) ?></span><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <div class="momopay-modal" data-momopay-modal="submit-reconciliation" aria-hidden="true">
                <div class="momopay-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="momopayReconTitle">
                    <form method="post" enctype="multipart/form-data">
                        <div class="momopay-modal-header"><div><h2 class="h5 mb-1" id="momopayReconTitle">Submit end-of-day count</h2><div class="small text-muted">A second party and higher-role reviewer are required.</div></div><button class="btn-close" type="button" data-momopay-close aria-label="Close"></button></div>
                        <div class="momopay-modal-body">
                            <?= $momopayCsrfField ?><input type="hidden" name="action" value="submit_reconciliation">
                            <div class="mb-3"><label class="form-label" for="momopayCountedBalance">Actual MTN balance (GHS)</label><input class="form-control" id="momopayCountedBalance" name="counted_balance" type="number" min="0" step="0.01" data-momopay-counted-balance data-system-balance="<?= esc((string)$momopayBalance) ?>" required></div>
                            <div class="mb-3"><label class="form-label" for="momopaySecondParty">Second-party confirmation</label><select class="form-select" id="momopaySecondParty" name="second_party_id" required><option value="">Select branch staff</option><?php foreach ($momopayStaff as $staff): ?><option value="<?= (int)$staff->id ?>"><?= esc($momopayName($staff)) ?></option><?php endforeach; ?></select></div>
                            <div class="mb-3"><label class="form-label" for="momopayHigherRole">Higher-role closer</label><select class="form-select" id="momopayHigherRole" name="assigned_higher_role_id" required><option value="">Select reviewer</option><?php foreach ($momopayHigherRoles as $higher): ?><option value="<?= (int)$higher->id ?>"><?= esc($momopayName($higher)) ?></option><?php endforeach; ?></select></div>
                            <div class="mb-3"><label class="form-label" for="momopayReconProof">MTN balance screenshot</label><input class="form-control" id="momopayReconProof" name="reconciliation_proof" type="file" accept="image/*" required></div>
                            <div><label class="form-label" for="momopayReconNotes">Notes / variance explanation</label><textarea class="form-control" id="momopayReconNotes" name="notes" rows="2" data-momopay-reconciliation-notes placeholder="Add context for any difference from system balance"></textarea><div class="form-text" data-momopay-variance-hint>A written explanation is required if the entered count differs from the ledger balance.</div></div>
                        </div>
                        <div class="momopay-modal-footer"><button class="btn btn-outline-secondary" type="button" data-momopay-close>Cancel</button><button class="btn btn-primary" type="submit"<?= (!$momopayStaff || !$momopayHigherRoles) ? ' disabled' : '' ?>>Submit reconciliation</button></div>
                    </form>
                </div>
            </div>
            <?php foreach ($momopayReconciliations as $reconciliation): ?>
                <?php
                    $isSecondParty = (int)$reconciliation->second_party_id === $userId;
                    $isHigherReviewer = (int)$reconciliation->assigned_higher_role_id === $userId && $momopayIsManager;
                    $reconciliationVariance = round((float)$reconciliation->counted_balance - (float)$reconciliation->system_balance, 2);
                ?>
                <?php if (($isSecondParty && $reconciliation->status === 'Pending Second Party') || ($isHigherReviewer && $reconciliation->status === 'Pending Higher Role')): ?>
                    <div class="momopay-modal" data-momopay-modal="reconciliation-<?= (int)$reconciliation->id ?>" aria-hidden="true">
                        <div class="momopay-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="momopayReviewTitle<?= (int)$reconciliation->id ?>">
                            <div class="momopay-modal-header"><div><h2 class="h5 mb-1" id="momopayReviewTitle<?= (int)$reconciliation->id ?>">Review reconciliation</h2><div class="small text-muted"><?= esc(date('j M Y', strtotime((string)$reconciliation->reconciliation_date))) ?> · <?= esc((string)$reconciliation->status) ?></div></div><button class="btn-close" type="button" data-momopay-close aria-label="Close"></button></div>
                            <div class="momopay-modal-body">
                                <p>System: <strong>GH₵ <?= number_format((float)$reconciliation->system_balance, 2) ?></strong> · Counted: <strong>GH₵ <?= number_format((float)$reconciliation->counted_balance, 2) ?></strong> · Variance: <strong class="<?= $reconciliationVariance < 0 ? 'text-danger' : ($reconciliationVariance > 0 ? 'text-success' : '') ?>"><?= $reconciliationVariance > 0 ? '+' : ($reconciliationVariance < 0 ? '−' : '') ?>GH₵ <?= number_format(abs($reconciliationVariance), 2) ?></strong></p>
                                <div class="momopay-proof-previews mb-3"><?= $momopayProofPreview($reconciliation->proof_image, 'Submitted reconciliation photo') ?></div>
                                <div class="small text-muted mb-3">Proof uploaded by <?= esc($momopayName((object)['first_name' => $reconciliation->proof_uploader_first_name, 'last_name' => $reconciliation->proof_uploader_last_name])) ?><?= !empty($reconciliation->proof_uploaded_at) ? ' · ' . esc(date('j M Y H:i', strtotime((string)$reconciliation->proof_uploaded_at))) : '' ?><?php if (trim((string)$reconciliation->notes) !== ''): ?><div class="mt-1"><strong>Staff notes:</strong> <?= esc((string)$reconciliation->notes) ?></div><?php endif; ?></div>
                                <?php if ($isSecondParty && $reconciliation->status === 'Pending Second Party'): ?>
                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                        <form method="post"><?= $momopayCsrfField ?><input type="hidden" name="action" value="review_reconciliation"><input type="hidden" name="reconciliation_id" value="<?= (int)$reconciliation->id ?>"><input type="hidden" name="choice" value="confirm"><button class="btn btn-success" type="submit"><i class="fa fa-check me-1" aria-hidden="true"></i> Confirm count</button></form>
                                    </div>
                                    <form method="post" onsubmit="return confirm('Reject this reconciliation?');"><?= $momopayCsrfField ?><input type="hidden" name="action" value="review_reconciliation"><input type="hidden" name="reconciliation_id" value="<?= (int)$reconciliation->id ?>"><input type="hidden" name="choice" value="reject"><label class="form-label">Reject with reason</label><input class="form-control mb-2" name="reason" placeholder="Reason for rejection" required><button class="btn btn-outline-danger" type="submit">Reject reconciliation</button></form>
                                <?php elseif ($isHigherReviewer && $reconciliation->status === 'Pending Higher Role'): ?>
                                    <form method="post" class="mb-3"><?= $momopayCsrfField ?><input type="hidden" name="action" value="close_reconciliation"><input type="hidden" name="reconciliation_id" value="<?= (int)$reconciliation->id ?>"><input type="hidden" name="choice" value="close"><label class="form-label">Variance explanation <span class="text-muted">(required if balances differ)</span></label><input class="form-control mb-2" name="reason" placeholder="Explain any variance"<?= abs((float)$reconciliation->counted_balance - (float)$reconciliation->system_balance) > .01 ? ' required' : '' ?>><button class="btn btn-primary" type="submit"><i class="fa fa-lock me-1" aria-hidden="true"></i> End day &amp; close</button></form>
                                    <form method="post" onsubmit="return confirm('Return this reconciliation for correction?');"><?= $momopayCsrfField ?><input type="hidden" name="action" value="close_reconciliation"><input type="hidden" name="reconciliation_id" value="<?= (int)$reconciliation->id ?>"><input type="hidden" name="choice" value="reject"><label class="form-label">Return for correction</label><input class="form-control mb-2" name="reason" placeholder="Reason for return" required><button class="btn btn-outline-danger" type="submit">Return</button></form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>

        <section class="momopay-tab-panel" id="momopay-panel-statement" role="tabpanel" aria-labelledby="momopay-tab-statement" tabindex="0" data-momopay-panel="statement"<?= $momopaySection !== 'statement' ? ' hidden' : '' ?>>
            <div class="row g-3 mb-3">
                <div class="col-6 col-xl-3 col-xxl"><div class="momopay-metric"><span class="momopay-metric-icon mb-2"><i class="fa fa-arrow-trend-up" aria-hidden="true"></i></span><div class="small text-muted">All-time credits</div><div class="momopay-metric-value">GH₵ <?= number_format((float)($momopaySummary['total_credits'] ?? 0), 2) ?></div></div></div>
                <div class="col-6 col-xl-3 col-xxl"><div class="momopay-metric"><span class="momopay-metric-icon mb-2"><i class="fa fa-arrow-trend-down" aria-hidden="true"></i></span><div class="small text-muted">All-time payouts</div><div class="momopay-metric-value">GH₵ <?= number_format((float)($momopaySummary['total_debits'] ?? 0), 2) ?></div></div></div>
                <div class="col-6 col-xl-3 col-xxl"><div class="momopay-metric"><span class="momopay-metric-icon mb-2"><i class="fa fa-hourglass-start" aria-hidden="true"></i></span><div class="small text-muted">Awaiting first party</div><div class="momopay-metric-value"><?= (int)($momopaySummary['pending_first_party'] ?? 0) ?></div></div></div>
                <div class="col-6 col-xl-3 col-xxl"><div class="momopay-metric"><span class="momopay-metric-icon mb-2"><i class="fa fa-hourglass-half" aria-hidden="true"></i></span><div class="small text-muted">Awaiting second party</div><div class="momopay-metric-value"><?= (int)($momopaySummary['pending_second_party'] ?? 0) ?></div></div></div>
                <div class="col-6 col-xl-3 col-xxl"><div class="momopay-metric"><span class="momopay-metric-icon mb-2"><i class="fa fa-stopwatch" aria-hidden="true"></i></span><div class="small text-muted">Average completion · 30 days</div><div class="momopay-metric-value fs-5"><?= esc($momopayAvgCompletionLabel) ?></div></div></div>
                <div class="col-6 col-xl-3 col-xxl"><div class="momopay-metric"><span class="momopay-metric-icon mb-2"><i class="fa fa-scale-balanced" aria-hidden="true"></i></span><div class="small text-muted">Closed variance · this month</div><div class="momopay-metric-value">GH₵ <?= number_format((float)($momopaySummary['month_abs_variance'] ?? 0), 2) ?></div><div class="small text-muted"><?= (int)($momopaySummary['month_closed_reconciliations'] ?? 0) ?> reconciliations</div></div></div>
                <div class="col-6 col-xl-3 col-xxl"><div class="momopay-metric"><span class="momopay-metric-icon mb-2"><i class="fa fa-clipboard-check" aria-hidden="true"></i></span><div class="small text-muted">Today’s reconciliation</div><div class="momopay-metric-value fs-5"><?= esc((string)($momopayTodayReconciliation->status ?? 'Required')) ?></div></div></div>
            </div>
            <details class="momopay-section mb-3">
                <summary class="momopay-section-head"><span><i class="fa fa-chart-column text-primary me-1" aria-hidden="true"></i> <strong>Reconciliation variance trend</strong><span class="small text-muted ms-2">Last <?= count($momopayVarianceTrend) ?> months · closed counts only</span></span></summary>
                <div class="momopay-section-body">
                    <div class="small text-muted mb-2">Bars show total absolute variance; the signed net below each month compares counted balances with ledger balances.</div>
                    <?php foreach ($momopayVarianceTrend as $varianceMonth): ?>
                        <?php
                            $monthVariance = (float)$varianceMonth->total_abs_variance;
                            $monthBarWidth = $momopayTrendMax > 0 && $monthVariance > 0
                                ? max(2, min(100, ($monthVariance / $momopayTrendMax) * 100))
                                : 0;
                            $monthNetVariance = (float)$varianceMonth->net_variance;
                        ?>
                        <div class="momopay-trend-row">
                            <span class="small fw-semibold"><?= esc((string)$varianceMonth->month_label) ?></span>
                            <div>
                                <div class="momopay-trend-track" role="progressbar" aria-label="<?= esc((string)$varianceMonth->month_label) ?> absolute variance" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= esc((string)round($monthBarWidth)) ?>"><span class="momopay-trend-bar" style="width:<?= esc((string)round($monthBarWidth, 1)) ?>%"></span></div>
                                <div class="small text-muted"><?= (int)$varianceMonth->reconciliation_count ?> closed count<?= (int)$varianceMonth->reconciliation_count === 1 ? '' : 's' ?> · Net <span class="<?= $monthNetVariance < 0 ? 'text-danger' : ($monthNetVariance > 0 ? 'text-success' : '') ?>"><?= $monthNetVariance > 0 ? '+' : ($monthNetVariance < 0 ? '−' : '') ?>GH₵ <?= number_format(abs($monthNetVariance), 2) ?></span></div>
                            </div>
                            <strong class="small text-nowrap">GH₵ <?= number_format($monthVariance, 2) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
            <section class="momopay-section mb-3">
                <div class="momopay-section-head">
                    <div><h2 class="h5 mb-1">Branch e-Vault activity</h2><div class="small text-muted">Approved eZwich transfers and commissions add funds; confirmed payouts reduce the balance.</div></div>
                </div>
                <div class="momopay-section-body d-flex flex-wrap align-items-center gap-2">
                    <button class="btn btn-outline-primary" type="button" data-momopay-tab-link="transfers"><i class="fa fa-list-check me-1" aria-hidden="true"></i> Review transfers</button>
                    <?php if ($momopayIsManager): ?>
                        <button class="btn btn-primary" type="button" data-momopay-open="new-transfer"><i class="fa fa-paper-plane me-1" aria-hidden="true"></i> Initiate transfer</button>
                    <?php endif; ?>
                    <button class="btn btn-outline-primary" type="button" data-momopay-tab-link="reconciliation"><i class="fa fa-clipboard-check me-1" aria-hidden="true"></i> Open reconciliation</button>
                </div>
            </section>
            <section class="momopay-section">
                <div class="momopay-section-head"><div><h2 class="h5 mb-1"><i class="fa fa-clock-rotate-left text-warning me-1" aria-hidden="true"></i> e-Vault statement</h2><div class="small text-muted">Approved eZwich transfers, commissions, and authorized MTN payouts.</div></div></div>
                <div class="momopay-grid-controls row g-2 align-items-end p-3 border-bottom" data-momopay-grid-controls="statement">
                    <div class="col-12 col-lg"><label class="form-label small mb-1" for="momopayStatementSearch">Search statement</label><input class="form-control form-control-sm" id="momopayStatementSearch" type="search" placeholder="Reference, description, staff…" data-momopay-filter="search"></div>
                    <div class="col-6 col-lg-3"><label class="form-label small mb-1" for="momopayStatementType">Activity</label><select class="form-select form-select-sm" id="momopayStatementType" data-momopay-filter="type"><option value="">All activities</option><option value="ezwich_transfer">eZwich transfer</option><option value="ezwich_withdrawal">eZwich withdrawal</option><option value="commission">Approved commission</option><option value="transfer">MTN payout</option></select></div>
                    <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="momopayStatementDirection">Direction</label><select class="form-select form-select-sm" id="momopayStatementDirection" data-momopay-filter="direction"><option value="">All directions</option><option value="in">Credits</option><option value="out">Debits</option></select></div>
                    <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="momopayStatementFrom">From</label><input class="form-control form-control-sm" id="momopayStatementFrom" type="date" data-momopay-filter="date-from"></div>
                    <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="momopayStatementTo">To</label><input class="form-control form-control-sm" id="momopayStatementTo" type="date" data-momopay-filter="date-to"></div>
                    <div class="col-12 col-lg-auto"><button class="btn btn-outline-secondary btn-sm w-100" type="button" data-momopay-filter-reset><i class="fa fa-rotate-left me-1" aria-hidden="true"></i>Clear filters</button></div>
                </div>
                <div class="table-responsive momopay-section-body">
                    <table class="table table-hover momopay-table mb-0" data-momopay-grid="statement" data-grid-total="<?= (int)($momopayMovementTotal ?? count($momopayMovements)) ?>"><thead><tr><th>Date</th><th>Activity</th><th>Reference</th><th>Recorded by</th><th class="text-end">Amount</th><th>Details</th></tr></thead><tbody>
                    <?php if (!$momopayMovements): ?><tr data-momopay-grid-empty><td colspan="6" class="momopay-empty">No e-Vault movements yet.</td></tr><?php endif; ?>
                    <?php foreach ($momopayMovements as $movement): ?>
                        <?php $movementLabel = match ((string)$movement->movement_type) { 'ezwich_transfer' => 'eZwich transfer', 'ezwich_withdrawal' => 'eZwich withdrawal', 'commission' => 'Approved commission', 'transfer' => 'MTN payout', default => ucwords(str_replace('_', ' ', (string)$movement->movement_type)) }; ?>
                        <tr data-momopay-grid-row data-grid-record-id="<?= (int)$movement->id ?>" data-grid-type="<?= esc((string)$movement->movement_type) ?>" data-grid-direction="<?= (float)$movement->amount < 0 ? 'out' : 'in' ?>" data-grid-date="<?= esc(date('Y-m-d', strtotime((string)$movement->date_created))) ?>">
                            <td data-label="Date"><?= esc(date('j M Y H:i', strtotime((string)$movement->date_created))) ?></td>
                            <td data-label="Activity"><?= esc($movementLabel) ?></td>
                            <td data-label="Reference">#<?= (int)$movement->source_id ?><div class="small text-muted"><?= esc((string)$movement->memo) ?></div></td>
                            <td data-label="Recorded by"><?= esc($momopayName($movement)) ?></td>
                            <td data-label="Amount" class="text-end fw-semibold <?= (float)$movement->amount < 0 ? 'text-danger' : 'text-success' ?>"><?= (float)$movement->amount < 0 ? '−' : '+' ?>GH₵ <?= number_format(abs((float)$movement->amount), 2) ?></td>
                            <td data-label="Details"><button class="btn btn-sm btn-outline-primary" type="button" data-momopay-open="statement-<?= (int)$movement->id ?>"><i class="fa fa-eye me-1" aria-hidden="true"></i> View entry</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody></table>
                </div>
                <div class="momopay-grid-footer d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 border-top" data-momopay-grid-footer="statement">
                    <span class="small text-body-secondary" data-momopay-grid-summary aria-live="polite"></span>
                    <div class="d-flex align-items-center gap-2"><label class="small text-body-secondary" for="momopayStatementPageSize">Rows</label><select class="form-select form-select-sm" id="momopayStatementPageSize" data-momopay-page-size><option>10</option><option selected>25</option><option>50</option><option>100</option></select><button class="btn btn-outline-secondary btn-sm" type="button" data-momopay-prev>Previous</button><span class="small text-nowrap" data-momopay-page></span><button class="btn btn-outline-secondary btn-sm" type="button" data-momopay-next>Next</button></div>
                </div>
                <?php foreach ($momopayMovements as $movement): ?>
                    <?php
                        $movementLabel = match ((string)$movement->movement_type) {
                            'ezwich_transfer' => 'eZwich transfer',
                            'ezwich_withdrawal' => 'eZwich withdrawal',
                            'commission' => 'Approved commission',
                            'transfer' => 'MTN payout',
                            default => ucwords(str_replace('_', ' ', (string)$movement->movement_type)),
                        };
                        $isPayoutMovement = (string)$movement->movement_type === 'transfer';
                        $hasMovementSenderProof = $momopayProofUrl($movement->transfer_first_party_proof ?? '') !== '';
                        $hasMovementRecipientProof = $momopayProofUrl($movement->transfer_recipient_proof ?? '') !== '';
                    ?>
                    <div class="momopay-modal" data-momopay-modal="statement-<?= (int)$movement->id ?>" aria-hidden="true">
                        <div class="momopay-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="momopayStatementTitle<?= (int)$movement->id ?>">
                            <div class="momopay-modal-header">
                                <div>
                                    <div class="small text-uppercase fw-semibold text-primary">Statement entry #<?= (int)$movement->id ?></div>
                                    <h2 class="h4 mb-0" id="momopayStatementTitle<?= (int)$movement->id ?>"><?= esc($movementLabel) ?></h2>
                                </div>
                                <button class="btn-close" type="button" data-momopay-close aria-label="Close"></button>
                            </div>
                            <div class="momopay-modal-body">
                                <div class="momopay-transfer-details">
                                    <div class="momopay-transfer-detail"><div class="momopay-transfer-detail-label">Amount</div><div class="momopay-transfer-detail-value <?= (float)$movement->amount < 0 ? 'text-danger' : 'text-success' ?>"><?= (float)$movement->amount < 0 ? '−' : '+' ?>GH₵ <?= number_format(abs((float)$movement->amount), 2) ?></div></div>
                                    <div class="momopay-transfer-detail"><div class="momopay-transfer-detail-label">Date and time</div><div class="momopay-transfer-detail-value"><?= esc(date('j M Y H:i', strtotime((string)$movement->date_created))) ?></div></div>
                                    <div class="momopay-transfer-detail"><div class="momopay-transfer-detail-label">Source</div><div class="momopay-transfer-detail-value"><?= esc(ucwords(str_replace('_', ' ', (string)$movement->source_type))) ?> · #<?= (int)$movement->source_id ?></div></div>
                                    <div class="momopay-transfer-detail"><div class="momopay-transfer-detail-label">Recorded by</div><div class="momopay-transfer-detail-value"><?= esc($momopayName($movement)) ?></div></div>
                                </div>
                                <?php if (trim((string)$movement->memo) !== ''): ?>
                                    <div class="momopay-transfer-detail mb-3"><div class="momopay-transfer-detail-label">Description</div><div class="momopay-transfer-detail-value"><?= esc((string)$movement->memo) ?></div></div>
                                <?php endif; ?>
                                <?php if ($isPayoutMovement): ?>
                                    <div class="momopay-transfer-detail mb-3">
                                        <div class="momopay-transfer-detail-label">Transfer parties</div>
                                        <div class="momopay-transfer-detail-value">Sender · First party: <?= esc($momopayName((object)['first_name' => $movement->transfer_first_party_first_name ?? '', 'last_name' => $movement->transfer_first_party_last_name ?? ''])) ?></div>
                                        <div class="momopay-transfer-detail-value">Recipient · Second party: <?= esc($momopayName((object)['first_name' => $movement->transfer_recipient_first_name ?? '', 'last_name' => $movement->transfer_recipient_last_name ?? ''])) ?></div>
                                        <?php if (trim((string)($movement->transfer_mtn_number ?? '')) !== ''): ?><div class="small text-muted">MTN <?= esc((string)$movement->transfer_mtn_number) ?></div><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($hasMovementSenderProof || $hasMovementRecipientProof): ?>
                                    <div class="momopay-proof-previews">
                                        <?= $momopayProofPreview($movement->transfer_first_party_proof ?? '', 'Sender transfer proof') ?>
                                        <?= $momopayProofPreview($movement->transfer_recipient_proof ?? '', 'Recipient MTN confirmation') ?>
                                    </div>
                                <?php else: ?>
                                    <p class="small text-muted mb-0">No image is attached to this statement entry.</p>
                                <?php endif; ?>
                            </div>
                            <div class="momopay-modal-footer"><button class="btn btn-outline-secondary" type="button" data-momopay-close>Close</button></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </section>
        </section>
    <?php endif; ?>
    <div class="momopay-image-viewer" data-momopay-image-viewer aria-hidden="true" role="dialog" aria-modal="true" aria-label="Proof image preview">
        <div class="momopay-image-viewer-content">
            <div class="momopay-image-viewer-header">
                <span data-momopay-image-caption>Proof image</span>
                <button class="btn-close btn-close-white" type="button" data-momopay-image-close aria-label="Close image preview"></button>
            </div>
            <img class="momopay-image-viewer-image" data-momopay-image-full alt="">
        </div>
    </div>
</main>

<script>
(() => {
    const root = document.querySelector('.momopay-page');
    if (!root) return;

    const setTab = (name, updateUrl = true) => {
        root.querySelectorAll('[data-momopay-tab]').forEach((tab) => {
            const active = tab.dataset.momopayTab === name;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        root.querySelectorAll('[data-momopay-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.momopayPanel !== name;
        });
        if (updateUrl) {
            const url = new URL(window.location.href);
            if (url.searchParams.has('vault_section')) {
                url.searchParams.set('momopay_section', name);
            } else {
                url.searchParams.set('tab', 'momopay');
                url.searchParams.set('section', name);
            }
            history.replaceState(null, '', url);
        }
    };

    root.querySelectorAll('[data-momopay-tab]').forEach((tab) => {
        tab.addEventListener('click', () => setTab(tab.dataset.momopayTab));
    });
    root.querySelectorAll('[data-momopay-tab-link]').forEach((button) => {
        button.addEventListener('click', () => {
            setTab(button.dataset.momopayTabLink);
            root.querySelector('.momopay-tabs')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });

    root.querySelectorAll('[data-momopay-grid]').forEach((table) => {
        const gridName = table.dataset.momopayGrid;
        const body = table.tBodies[0];
        const controls = root.querySelector(`[data-momopay-grid-controls="${gridName}"]`);
        const footer = root.querySelector(`[data-momopay-grid-footer="${gridName}"]`);
        if (!body || !controls || !footer) return;

        const filters = {};
        controls.querySelectorAll('[data-momopay-filter]').forEach((filter) => {
            filters[filter.dataset.momopayFilter] = filter;
        });
        const pageSize = footer.querySelector('[data-momopay-page-size]');
        const summary = footer.querySelector('[data-momopay-grid-summary]');
        const pageLabel = footer.querySelector('[data-momopay-page]');
        const previous = footer.querySelector('[data-momopay-prev]');
        const next = footer.querySelector('[data-momopay-next]');
        if (!pageSize || !summary || !pageLabel || !previous || !next) return;

        let currentPage = 1;
        let renderedPage = 1;
        let renderedPageSize = Number(pageSize.value) || 25;
        let totalRecords = Number(table.dataset.gridTotal) || 0;
        let requestSequence = 0;
        let activeRequest = null;
        let searchTimer = null;
        const pageCount = () => Math.max(1, Math.ceil(totalRecords / (Number(pageSize.value) || 25)));
        const updateFooter = () => {
            const rowsPerPage = Math.max(1, Number(pageSize.value) || 25);
            const shownStart = totalRecords ? (currentPage - 1) * rowsPerPage + 1 : 0;
            const shownEnd = Math.min(currentPage * rowsPerPage, totalRecords);
            summary.classList.remove('text-danger');
            summary.textContent = totalRecords
                ? `Showing ${shownStart}–${shownEnd} of ${totalRecords} records`
                : 'No records match these filters.';
            pageLabel.textContent = `Page ${currentPage} of ${pageCount()}`;
            previous.disabled = currentPage <= 1;
            next.disabled = currentPage >= pageCount();
        };

        const loadPage = async () => {
            const thisRequest = ++requestSequence;
            activeRequest?.abort();
            activeRequest = new AbortController();
            const url = new URL(window.location.href);
            url.searchParams.set('momopay_ajax', 'grid');
            url.searchParams.set('grid', gridName);
            url.searchParams.set('page', String(currentPage));
            url.searchParams.set('page_size', String(Math.max(1, Number(pageSize.value) || 25)));
            ['search', 'status', 'type', 'direction', 'date_from', 'date_to'].forEach((key) => {
                url.searchParams.delete(key);
            });
            Object.entries(filters).forEach(([key, filter]) => {
                const requestKey = key === 'date-from' ? 'date_from' : (key === 'date-to' ? 'date_to' : key);
                if (filter.value.trim()) url.searchParams.set(requestKey, filter.value.trim());
                else url.searchParams.delete(requestKey);
            });
            table.setAttribute('aria-busy', 'true');
            summary.classList.remove('text-danger');
            summary.textContent = 'Loading…';
            summary.setAttribute('aria-busy', 'true');
            previous.disabled = true;
            next.disabled = true;
            try {
                const response = await fetch(url.toString(), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    signal: activeRequest.signal,
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok || typeof payload.html !== 'string') {
                    throw new Error(payload.error || 'Unable to load records.');
                }
                if (thisRequest !== requestSequence) return;
                const parsed = new DOMParser().parseFromString(payload.html, 'text/html');
                const responseTable = parsed.querySelector(`[data-momopay-grid="${gridName}"]`);
                if (!responseTable?.tBodies[0]) {
                    throw new Error('The server returned an incomplete list.');
                }
                const responseRows = Array.from(responseTable.tBodies[0].querySelectorAll('[data-momopay-grid-row]'));
                const importedRows = responseRows.map((row) => document.importNode(row, true));
                if (!importedRows.length) {
                    const empty = document.createElement('tr');
                    empty.dataset.momopayGridEmpty = '';
                    const cell = document.createElement('td');
                    cell.colSpan = table.tHead.rows[0].cells.length;
                    cell.className = 'momopay-empty';
                    cell.textContent = 'No records match these filters.';
                    empty.appendChild(cell);
                    importedRows.push(empty);
                }

                const modalPrefix = gridName === 'transfers' ? 'transfer-' : 'statement-';
                const responseModals = Array.from(parsed.querySelectorAll('[data-momopay-modal]'))
                    .filter((modal) => modal.dataset.momopayModal.startsWith(modalPrefix));
                const importedModals = responseModals.map((modal) => document.importNode(modal, true));
                closeModal();
                root.querySelectorAll(`[data-momopay-modal^="${modalPrefix}"]`).forEach((modal) => modal.remove());
                body.replaceChildren(...importedRows);
                importedModals.forEach((modal) => root.appendChild(modal));
                totalRecords = Math.max(0, Number(payload.total) || 0);
                table.dataset.gridTotal = String(totalRecords);
                currentPage = Math.max(1, Math.min(Number(payload.page) || 1, pageCount()));
                renderedPage = currentPage;
                renderedPageSize = Number(pageSize.value) || 25;
                updateFooter();
                if (gridName === 'transfers') initializeTransferSelects();
            } catch (error) {
                if (error.name === 'AbortError' || thisRequest !== requestSequence) return;
                currentPage = renderedPage;
                pageSize.value = String(renderedPageSize);
                previous.disabled = renderedPage <= 1;
                next.disabled = renderedPage >= Math.max(1, Math.ceil(totalRecords / renderedPageSize));
                summary.classList.add('text-danger');
                summary.textContent = `${error.message || 'Unable to load records.'} Previous results are still shown.`;
            } finally {
                if (thisRequest === requestSequence) {
                    table.removeAttribute('aria-busy');
                    summary.removeAttribute('aria-busy');
                    activeRequest = null;
                }
            }
        };

        const applyFilters = () => {
            window.clearTimeout(searchTimer);
            currentPage = 1;
            loadPage();
        };
        Object.values(filters).forEach((filter) => {
            if (filter.type === 'search') {
                filter.addEventListener('input', () => {
                    window.clearTimeout(searchTimer);
                    searchTimer = window.setTimeout(applyFilters, 250);
                });
            } else {
                filter.addEventListener('change', applyFilters);
            }
        });
        pageSize.addEventListener('change', () => {
            currentPage = 1;
            loadPage();
        });
        previous.addEventListener('click', () => {
            if (currentPage > 1) {
                currentPage--;
                loadPage();
            }
        });
        next.addEventListener('click', () => {
            if (currentPage < pageCount()) {
                currentPage++;
                loadPage();
            }
        });
        controls.querySelector('[data-momopay-filter-reset]')?.addEventListener('click', () => {
            Object.values(filters).forEach((filter) => {
                filter.value = '';
            });
            window.clearTimeout(searchTimer);
            applyFilters();
        });
        updateFooter();
    });

    let activeModal = null;
    let previousFocus = null;
    const closeModal = () => {
        if (!activeModal) return;
        activeModal.classList.remove('is-open');
        activeModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('momopay-modal-open');
        activeModal = null;
        previousFocus?.focus();
    };
    const imageViewer = root.querySelector('[data-momopay-image-viewer]');
    const imageViewerImage = imageViewer?.querySelector('[data-momopay-image-full]');
    const imageViewerCaption = imageViewer?.querySelector('[data-momopay-image-caption]');
    const imageViewerClose = imageViewer?.querySelector('[data-momopay-image-close]');
    let imageViewerReturnFocus = null;
    const closeImageViewer = () => {
        if (!imageViewer?.classList.contains('is-open')) return;
        imageViewer.classList.remove('is-open');
        imageViewer.setAttribute('aria-hidden', 'true');
        if (!activeModal) document.body.classList.remove('momopay-modal-open');
        imageViewerReturnFocus?.focus();
    };
    imageViewerClose?.addEventListener('click', closeImageViewer);
    imageViewer?.addEventListener('click', (event) => {
        if (event.target === imageViewer) closeImageViewer();
    });
    root.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const imageButton = event.target.closest('[data-momopay-image-open]');
        if (imageButton) {
            const imageUrl = imageButton.dataset.imageSrc || '';
            if (!imageViewer || !imageViewerImage || !imageUrl) return;
            imageViewerReturnFocus = imageButton;
            imageViewerImage.src = imageUrl;
            imageViewerImage.alt = imageButton.dataset.imageAlt || 'Proof image preview';
            if (imageViewerCaption) imageViewerCaption.textContent = imageViewerImage.alt;
            imageViewer.classList.add('is-open');
            imageViewer.setAttribute('aria-hidden', 'false');
            document.body.classList.add('momopay-modal-open');
            imageViewerClose?.focus();
            return;
        }
        if (event.target.closest('[data-momopay-close]')) {
            closeModal();
            return;
        }
        const openButton = event.target.closest('[data-momopay-open]');
        if (openButton) {
            const modal = root.querySelector(`[data-momopay-modal="${openButton.dataset.momopayOpen}"]`);
            if (!modal) return;
            previousFocus = openButton;
            activeModal = modal;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('momopay-modal-open');
            modal.querySelector('input:not([type="hidden"]),select,textarea,button')?.focus();
            return;
        }
        if (event.target.matches('[data-momopay-modal]')) closeModal();
    });
    const createBranchSelect = root.querySelector('[data-momopay-create-branch-select]');
    const createBranchName = root.querySelector('[data-momopay-create-branch-name]');
    const syncCreateBranchName = () => {
        if (createBranchSelect && createBranchName) {
            createBranchName.textContent = createBranchSelect.selectedOptions[0]?.textContent || 'the selected branch';
        }
    };
    createBranchSelect?.addEventListener('change', syncCreateBranchName);
    root.querySelectorAll('[data-momopay-create-branch]').forEach((button) => {
        button.addEventListener('click', () => {
            if (createBranchSelect) {
                createBranchSelect.value = button.dataset.momopayCreateBranch || '';
                syncCreateBranchName();
            }
            root.querySelector('[data-momopay-open="create-branch"]')?.click();
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            if (imageViewer?.classList.contains('is-open')) {
                closeImageViewer();
            } else {
                closeModal();
            }
        }
    });

    const countedBalance = root.querySelector('[data-momopay-counted-balance]');
    const reconciliationNotes = root.querySelector('[data-momopay-reconciliation-notes]');
    const varianceHint = root.querySelector('[data-momopay-variance-hint]');
    const syncVarianceNotes = () => {
        if (!countedBalance || !reconciliationNotes) return;
        const counted = Number(countedBalance.value);
        const system = Number(countedBalance.dataset.systemBalance);
        const hasVariance = countedBalance.value !== '' && Number.isFinite(counted)
            && Number.isFinite(system) && Math.abs(counted - system) > 0.01;
        reconciliationNotes.required = hasVariance;
        if (varianceHint) {
            varianceHint.textContent = hasVariance
                ? 'Required: explain why the entered count differs from the ledger balance.'
                : 'A written explanation is required if the entered count differs from the ledger balance.';
        }
    };
    countedBalance?.addEventListener('input', syncVarianceNotes);

    const initializeTransferSelects = () => {
        const jquery = window.jQuery;
        const renderPartyOption = (data) => {
            if (!data.id) return data.text;
            if (data.element?.disabled) return null;
            const iconName = data.element?.dataset.icon === 'phone' ? 'fa-mobile-screen-button' : 'fa-user';
            const option = jquery('<span class="momopay-select-option"></span>');
            option.append(jquery('<i aria-hidden="true"></i>').addClass(`fa ${iconName}`));
            option.append(jquery('<span></span>').text(data.text));
            return option;
        };
        if (jquery?.fn?.select2) {
            root.querySelectorAll('.momopay-transfer-select').forEach((select) => {
                if (jquery(select).hasClass('select2-hidden-accessible')) return;
                const modal = select.closest('.momopay-modal');
                jquery(select).select2({
                    width: '100%',
                    placeholder: select.dataset.placeholder || 'Search',
                    allowClear: true,
                    minimumResultsForSearch: 0,
                    dropdownParent: modal ? jquery(modal) : jquery(select.parentElement),
                    templateResult: renderPartyOption,
                    templateSelection: renderPartyOption,
                });
            });
        }

        root.querySelectorAll('[data-momopay-first-party]').forEach((firstParty) => {
            const form = firstParty.closest('form');
            const secondParty = form?.querySelector('[data-momopay-second-party]');
            if (!secondParty || form.dataset.momopayPartyBound === 'true') return;
            form.dataset.momopayPartyBound = 'true';
            let syncing = false;
            const syncPartyOptions = () => {
                if (syncing) return;
                syncing = true;
                const firstUserId = firstParty.value;
                const selectedSecondParty = secondParty.selectedOptions[0];
                if (firstUserId && selectedSecondParty?.dataset.userId === firstUserId) {
                    secondParty.value = '';
                }
                const secondUserId = secondParty.selectedOptions[0]?.dataset.userId || '';
                Array.from(secondParty.options).forEach((option) => {
                    const unavailable = Boolean(firstUserId && option.dataset.userId === firstUserId);
                    option.disabled = unavailable;
                    option.hidden = unavailable;
                });
                Array.from(firstParty.options).forEach((option) => {
                    const unavailable = Boolean(secondUserId && option.dataset.userId === secondUserId);
                    option.disabled = unavailable;
                    option.hidden = unavailable;
                });
                if (jquery?.fn?.select2) {
                    jquery(firstParty).trigger('change.select2');
                    jquery(secondParty).trigger('change.select2');
                }
                syncing = false;
            };
            if (jquery?.fn?.select2) {
                jquery(firstParty).on('change.momopayTransfer', syncPartyOptions);
                jquery(secondParty).on('change.momopayTransfer', syncPartyOptions);
            } else {
                firstParty.addEventListener('change', syncPartyOptions);
                secondParty.addEventListener('change', syncPartyOptions);
            }
            syncPartyOptions();
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeTransferSelects, { once: true });
    } else {
        initializeTransferSelects();
    }
})();
</script>
