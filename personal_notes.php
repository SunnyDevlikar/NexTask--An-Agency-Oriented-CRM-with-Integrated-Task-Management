<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$username = $_SESSION['username'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Advanced Notes & Reminders</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4e73df;
            --bg-color: #f0f2f5;
        }
        body { background-color: var(--bg-color); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .navbar-custom { background: linear-gradient(135deg, var(--primary) 0%, #224abe 100%); box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .page-header { background: linear-gradient(135deg, var(--primary) 0%, #224abe 100%); color: white; padding: 2rem 0; margin-bottom: 2rem; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        
        .notes-container {
            column-count: 4;
            column-gap: 1.5rem;
        }
        @media (max-width: 1200px) { .notes-container { column-count: 3; } }
        @media (max-width: 992px) { .notes-container { column-count: 2; } }
        @media (max-width: 576px) { .notes-container { column-count: 1; } }

        .note-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            break-inside: avoid;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: transform 0.2s, box-shadow 0.2s;
            position: relative;
            border: 1px solid rgba(0,0,0,0.05);
        }
        .note-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        .note-title {
            font-size: 1.25rem;
            font-weight: bold;
            margin-bottom: 0.75rem;
            color: #2c3e50;
        }
        .note-details {
            font-size: 0.95rem;
            color: #555;
            white-space: pre-wrap;
            margin-bottom: 1rem;
        }
        .note-meta {
            font-size: 0.8rem;
            color: #888;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid rgba(0,0,0,0.05);
        }
        .note-actions {
            position: absolute;
            top: 1rem;
            right: 1rem;
            opacity: 0;
            transition: opacity 0.2s;
        }
        .note-card:hover .note-actions {
            opacity: 1;
        }
        .color-picker {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        .color-dot {
            width: 25px;
            height: 25px;
            border-radius: 50%;
            cursor: pointer;
            border: 2px solid transparent;
        }
        .color-dot.active {
            border-color: #333;
        }
        .badge-recurrence {
            background-color: #e3f2fd;
            color: #0d6efd;
            padding: 0.35rem 0.65rem;
            border-radius: 50rem;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <?php if($role === 'superadmin' || $role === 'admin') include 'components/superadmin_sidebar.php'; ?>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="fas fa-sticky-note"></i> Notes & Reminders</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="<?php echo ($role==='superadmin'?'superadmin_dashboard.php':($role==='admin'?'dashboard_advanced.php':'user_dashboard.php')); ?>"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="page-header">
        <div class="container-fluid px-4">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0 fw-bold">My Personal Notes</h1>
                    <p class="mb-0 text-white-50">Manage your tasks, ideas, and recurring reminders.</p>
                </div>
                <button class="btn btn-light btn-lg text-primary fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#createNoteModal">
                    <i class="fas fa-plus-circle me-2"></i>New Note
                </button>
            </div>
        </div>
    </div>

    <div class="container-fluid px-4 pb-5">
        <div class="notes-container" id="notesContainer">
            <div class="text-center w-100 mt-5 text-muted" id="loadingNotes">
                <i class="fas fa-spinner fa-spin fa-3x mb-3"></i>
                <h5>Loading your notes...</h5>
            </div>
        </div>
    </div>

    <!-- Create Note Modal -->
    <div class="modal fade" id="createNoteModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-light border-0">
                    <h5 class="modal-title fw-bold text-dark"><i class="fas fa-edit text-primary me-2"></i>Create Advanced Note</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="advancedNoteForm">
                        <input type="hidden" name="action" value="create_note">
                        <input type="hidden" name="color" id="noteColor" value="#ffffff">
                        <div class="mb-3">
                            <input type="text" class="form-control form-control-lg border-0 bg-light" name="title" placeholder="Title" required style="font-weight: 600;">
                        </div>
                        <div class="mb-3">
                            <textarea class="form-control border-0 bg-light" name="details" rows="4" placeholder="Take a note..."></textarea>
                        </div>
                        <div class="p-3 bg-light rounded-3 mb-3">
                            <label class="form-label fw-bold text-secondary small text-uppercase"><i class="fas fa-bell me-1"></i> Reminder & Recurrence</label>
                            <div class="row g-2">
                                <div class="col-md-7">
                                    <input type="datetime-local" class="form-control" name="reminder_time">
                                </div>
                                <div class="col-md-5">
                                    <select class="form-select" name="recurrence">
                                        <option value="none">Does not repeat</option>
                                        <option value="daily">Daily</option>
                                        <option value="weekly">Weekly (Every Mon/Tue etc)</option>
                                        <option value="monthly">Monthly</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-bold text-secondary small text-uppercase">Color Tag</label>
                            <div class="color-picker">
                                <div class="color-dot active" style="background-color: #ffffff; border: 1px solid #ddd;" data-color="#ffffff"></div>
                                <div class="color-dot" style="background-color: #f28b82;" data-color="#f28b82"></div>
                                <div class="color-dot" style="background-color: #fbbc04;" data-color="#fbbc04"></div>
                                <div class="color-dot" style="background-color: #fff475;" data-color="#fff475"></div>
                                <div class="color-dot" style="background-color: #ccff90;" data-color="#ccff90"></div>
                                <div class="color-dot" style="background-color: #a7ffeb;" data-color="#a7ffeb"></div>
                                <div class="color-dot" style="background-color: #cbf0f8;" data-color="#cbf0f8"></div>
                                <div class="color-dot" style="background-color: #aecbfa;" data-color="#aecbfa"></div>
                                <div class="color-dot" style="background-color: #d7aefb;" data-color="#d7aefb"></div>
                                <div class="color-dot" style="background-color: #fdcfe8;" data-color="#fdcfe8"></div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary px-4 fw-bold" onclick="saveAdvancedNote()"><i class="fas fa-save me-1"></i> Save Note</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.color-dot').forEach(dot => {
            dot.addEventListener('click', function() {
                document.querySelectorAll('.color-dot').forEach(d => d.classList.remove('active'));
                this.classList.add('active');
                document.getElementById('noteColor').value = this.dataset.color;
                document.querySelector('.modal-content').style.backgroundColor = this.dataset.color;
            });
        });

        document.getElementById('createNoteModal').addEventListener('hidden.bs.modal', function () {
            document.querySelector('.modal-content').style.backgroundColor = '#ffffff';
            document.getElementById('advancedNoteForm').reset();
            document.querySelectorAll('.color-dot').forEach(d => d.classList.remove('active'));
            document.querySelector('.color-dot[data-color="#ffffff"]').classList.add('active');
            document.getElementById('noteColor').value = '#ffffff';
        });

        function loadNotes() {
            const formData = new FormData();
            formData.append('action', 'get_notes');
            
            fetch('note_actions.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                const container = document.getElementById('notesContainer');
                if (!data.success) { container.innerHTML = '<div class="alert alert-danger">Failed to load notes.</div>'; return; }
                
                if (data.notes.length === 0) {
                    container.innerHTML = `<div class="text-center w-100 mt-5 pt-5 text-muted" style="column-span: all;"><i class="far fa-lightbulb fa-4x mb-3 opacity-50"></i><h3 class="fw-light">Notes you add appear here</h3></div>`;
                    return;
                }

                let html = '';
                data.notes.forEach(note => {
                    const bgColor = note.color || '#ffffff';
                    let metaHtml = '';
                    if (note.reminder_time && note.reminder_time !== '0000-00-00 00:00:00') {
                        const rDate = new Date(note.reminder_time);
                        metaHtml += `<span class="badge bg-dark bg-opacity-10 text-dark"><i class="far fa-clock"></i> ${rDate.toLocaleString(undefined, {month:'short', day:'numeric', hour:'2-digit', minute:'2-digit'})}</span>`;
                    }
                    if (note.recurrence && note.recurrence !== 'none') {
                        metaHtml += `<span class="badge-recurrence ms-2"><i class="fas fa-redo-alt"></i> ${note.recurrence}</span>`;
                    }

                    html += `<div class="note-card" style="background-color: ${bgColor};">
                            <div class="note-actions"><button class="btn btn-sm btn-light shadow-sm text-danger rounded-circle" onclick="deleteNote(${note.id})" title="Delete Note"><i class="fas fa-trash"></i></button></div>
                            <div class="note-title">${note.title}</div>
                            <div class="note-details">${note.details ? note.details.replace(/\\n/g, '<br>') : ''}</div>
                            ${metaHtml ? `<div class="note-meta">${metaHtml}</div>` : ''}
                        </div>`;
                });
                container.innerHTML = html;
            }).catch(err => console.error(err));
        }

        function saveAdvancedNote() {
            const form = document.getElementById('advancedNoteForm');
            if(!form.title.value) { alert('Title is required'); return; }

            const formData = new FormData(form);
            fetch('note_actions.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('createNoteModal')).hide();
                    loadNotes();
                    if(data.whatsapp_url && confirm('Would you like to send this reminder to your WhatsApp?')) {
                        window.open(data.whatsapp_url, '_blank');
                    }
                } else alert('Error: ' + data.message);
            });
        }

        function deleteNote(id) {
            if(!confirm('Delete this note?')) return;
            const formData = new FormData();
            formData.append('action', 'delete_note');
            formData.append('note_id', id);
            fetch('note_actions.php', { method: 'POST', body: formData })
            .then(res => res.json()).then(data => { if (data.success) loadNotes(); });
        }
        document.addEventListener('DOMContentLoaded', loadNotes);
    </script>
</body>
</html>