<?php
session_start();
require_once 'db.php';
require_role(['admin', 'superadmin']);

$campaign_id = isset($_GET['campaign_id']) ? (int)$_GET['campaign_id'] : 0;
$campaign = getCampaignById($campaign_id);

if (!$campaign) {
    $_SESSION['error_message'] = "Invalid Campaign.";
    header('Location: campaign_manager.php');
    exit;
}

// Handle File Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['import_file'])) {
    $file = $_FILES['import_file'];
    $allowed_exts = ['csv', 'xlsx', 'xls', 'txt', 'tsv', 'tab', 'psv'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed_exts)) {
        $error = "Invalid file type. Upload CSV, TXT, TSV, PSV, TAB, XLS, or XLSX files.";
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "File upload failed with error code: " . $file['error'];
    } else {
        // Move to imports directory
        $upload_dir = __DIR__ . '/uploads/imports/';
        if (!is_dir($upload_dir)) {
            @mkdir($upload_dir, 0777, true);
        }
        
        @chmod($upload_dir, 0777); // Attempt to force writable permissions
        
        if (!is_writable($upload_dir)) {
            $error = "Server error: The uploads folder is not writable. <br><br><strong>Mac/Linux Fix:</strong> Open Terminal and run: <br><code>chmod -R 777 " . __DIR__ . "/uploads</code>";
        } else {
            $filename = 'import_' . time() . '_' . preg_replace('/[^a-zA-Z0-9.]/', '_', $file['name']);
            $filepath = $upload_dir . $filename;

            if (move_uploaded_file($file['tmp_name'], $filepath)) {
                // Redirect to mapping page
                header("Location: campaign_import_mapping.php?campaign_id=$campaign_id&file=" . urlencode($filename));
                exit;
            } else {
                $error = "Failed to move the uploaded file. Ensure your PHP temporary directory is configured correctly.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Upload Leads - <?php echo htmlspecialchars($campaign['name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .drop-zone {
            border: 2px dashed #0d6efd;
            border-radius: 18px;
            background: #f8fbff;
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .drop-zone.drag-active {
            border-color: #198754;
            background: #eefbf3;
            transform: translateY(-1px);
        }

        .drop-zone input[type="file"] {
            display: none;
        }
    </style>
</head>
<body class="bg-light">
<div class="container mt-5">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
            <h4 class="mb-0"><i class="fas fa-upload"></i> Import Leads: <?php echo htmlspecialchars($campaign['name']); ?></h4>
        </div>
        <div class="card-body">
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            <form method="POST" enctype="multipart/form-data" id="importUploadForm">
                <div class="mb-4">
                    <label class="form-label fw-bold">Upload Lead File</label>
                    <label class="drop-zone d-block p-5 text-center" id="dropZone">
                        <input type="file" name="import_file" id="importFileInput" accept=".csv,.xlsx,.xls,.txt,.tsv,.tab,.psv" required>
                        <div class="mb-3"><i class="fas fa-cloud-upload-alt fa-3x text-primary"></i></div>
                        <div class="fw-bold mb-2">Drag and drop your file here</div>
                        <div class="text-muted mb-3">or click to browse</div>
                        <div class="small text-secondary" id="selectedFileLabel">Supported: CSV, TXT, TSV, TAB, PSV, XLS, XLSX</div>
                    </label>
                    <div class="form-text">
                        The first row should contain column headers. After upload, the system will read the top row, show a preview, and ask which fields to import or skip.
                    </div>
                </div>

                <div class="d-flex justify-content-between">
                    <a href="campaign_edit.php?id=<?php echo $campaign_id; ?>" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">Next: Map Fields <i class="fas fa-arrow-right"></i></button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    const dropZone = document.getElementById('dropZone');
    const fileInput = document.getElementById('importFileInput');
    const selectedFileLabel = document.getElementById('selectedFileLabel');

    function updateSelectedFileLabel(file) {
        if (!file) {
            selectedFileLabel.textContent = 'Supported: CSV, TXT, TSV, TAB, PSV, XLS, XLSX';
            return;
        }
        selectedFileLabel.textContent = 'Selected file: ' + file.name;
    }

    dropZone.addEventListener('dragover', function (event) {
        event.preventDefault();
        dropZone.classList.add('drag-active');
    });

    dropZone.addEventListener('dragleave', function () {
        dropZone.classList.remove('drag-active');
    });

    dropZone.addEventListener('drop', function (event) {
        event.preventDefault();
        dropZone.classList.remove('drag-active');
        if (event.dataTransfer.files && event.dataTransfer.files.length > 0) {
            fileInput.files = event.dataTransfer.files;
            updateSelectedFileLabel(event.dataTransfer.files[0]);
        }
    });

    fileInput.addEventListener('change', function () {
        updateSelectedFileLabel(fileInput.files[0] || null);
    });
</script>
</body>
</html>
