<?php
session_start();
require_once 'db.php';
require_role(['admin', 'superadmin']);

$campaigns = getCampaigns((int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['role'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Campaign Manager - Infinite Vision CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; }
    </style>
</head>
<body>

<?php
if (($_SESSION['role'] ?? '') === 'admin') {
    include 'components/admin_sidebar.php';
} else {
    include 'components/superadmin_sidebar.php';
}
?>

<div id="content" class="py-4">
    <div class="container-fluid">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center mb-3 pb-2 border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <?php if($_SESSION['role'] === 'admin'): ?>
                    <a href="dashboard_advanced.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                    <?php endif; ?>
                    <h1 class="h2 mb-0">Campaign Manager</h1>
                </div>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <?php if (($_SESSION['role'] ?? '') === 'superadmin'): ?>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#createCampaignModal">
                            <i class="fas fa-plus"></i> Create New Campaign
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success" role="alert">
                    <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-danger" role="alert">
                    <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <?php echo (($_SESSION['role'] ?? '') === 'admin') ? 'Assigned Campaigns' : 'All Campaigns'; ?>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">Campaign Name</th>
                                    <th scope="col">Created By</th>
                                    <th scope="col">Created At</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($campaigns)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center">No campaigns found. Create one to get started!</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($campaigns as $campaign): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($campaign['id']); ?></td>
                                        <td><strong><?php echo htmlspecialchars($campaign['name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($campaign['creator_name']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($campaign['created_at'])); ?></td>
                                        <td><span class="badge bg-<?php echo $campaign['status'] == 'active' ? 'success' : 'secondary'; ?>"><?php echo ucfirst($campaign['status']); ?></span></td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-2">
                                                <a href="campaign_edit.php?id=<?php echo $campaign['id']; ?>" class="btn btn-sm btn-primary">
                                                    <i class="fas fa-edit"></i> Manage
                                                </a>
                                                <a href="leads_advanced.php?campaign_id=<?php echo $campaign['id']; ?>" class="btn btn-sm btn-outline-info">
                                                    <i class="fas fa-list"></i> Leads
                                                </a>
                                                <?php if (($_SESSION['role'] ?? '') === 'superadmin'): ?>
                                                    <form action="campaign_actions.php" method="POST" class="d-inline" onsubmit="return confirm('Delete this campaign and its campaign-linked leads? This action cannot be undone.');">
                                                        <input type="hidden" name="action" value="delete_campaign">
                                                        <input type="hidden" name="campaign_id" value="<?php echo (int)$campaign['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <i class="fas fa-trash"></i> Delete
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
    </div>
</div>

<?php if (($_SESSION['role'] ?? '') === 'superadmin'): ?>
<div class="modal fade" id="createCampaignModal" tabindex="-1" aria-labelledby="createCampaignModalLabel" aria-hidden="true">
    <div class="modal-dialog">
    <div class="modal-content">
        <div class="modal-header">
        <h5 class="modal-title" id="createCampaignModalLabel">Create New Campaign</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form action="campaign_actions.php" method="POST">
        <div class="modal-body">
            <input type="hidden" name="action" value="create_campaign">
            <div class="mb-3">
                <label for="campaignName" class="form-label">Campaign Name</label>
                <input type="text" class="form-control" id="campaignName" name="campaign_name" placeholder="e.g., Summer Sale 2025" required>
                <div class="form-text">This will be the name of your marketing campaign.</div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <button type="submit" class="btn btn-primary">Create Campaign</button>
        </div>
        </form>
    </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
