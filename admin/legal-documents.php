<?php
require_once '../config/database.php';
require_once '../helpers/csrf.php';

requireAdmin();
$user = getCurrentUser();
$database = new Database();
$db = $database->getConnection();

// Handle document actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    checkCSRF();
    
    $action = $_POST['action'];
    
    try {
        if ($action === 'create' || $action === 'update') {
            $id = $action === 'update' ? intval($_POST['id']) : null;
            $document_type = sanitize($_POST['document_type']);
            $title = sanitize($_POST['title']);
            $content = $_POST['content']; // Rich text content
            $version = sanitize($_POST['version']);
            
            // Validate required fields
            if (empty($document_type) || empty($title) || empty($content) || empty($version)) {
                throw new Exception('All fields are required.');
            }
            
            // If creating new or publishing, deactivate old active documents of same type
            if (isset($_POST['is_active']) && $_POST['is_active'] == '1') {
                $query = "UPDATE legal_documents SET is_active = 0 WHERE document_type = :document_type AND is_active = 1";
                $stmt = $db->prepare($query);
                $stmt->execute([':document_type' => $document_type]);
            }
            
            $is_active = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 0;
            $published_at = ($is_active && !$id) ? 'NOW()' : null;
            
            if ($action === 'create') {
                $query = "INSERT INTO legal_documents (document_type, title, content, version, is_active, published_at, published_by)
                         VALUES (:document_type, :title, :content, :version, :is_active, " . ($published_at ? "NOW()" : "NULL") . ", :published_by)";
                $params = [
                    ':document_type' => $document_type,
                    ':title' => $title,
                    ':content' => $content,
                    ':version' => $version,
                    ':is_active' => $is_active,
                    ':published_by' => $user['id']
                ];
            } else {
                $query = "UPDATE legal_documents SET document_type = :document_type, title = :title, content = :content, 
                         version = :version, is_active = :is_active, 
                         published_at = CASE WHEN :is_active = 1 AND published_at IS NULL THEN NOW() ELSE published_at END,
                         published_by = CASE WHEN :is_active = 1 THEN :published_by ELSE published_by END
                         WHERE id = :id";
                $params = [
                    ':document_type' => $document_type,
                    ':title' => $title,
                    ':content' => $content,
                    ':version' => $version,
                    ':is_active' => $is_active,
                    ':published_by' => $user['id'],
                    ':id' => $id
                ];
            }
            
            $stmt = $db->prepare($query);
            $stmt->execute($params);
            
            $document_id = $id ?? $db->lastInsertId();
            
            logAdminAction(($action === 'create' ? 'Legal Document Created' : 'Legal Document Updated'), 'legal_documents', $document_id, null, [
                'document_type' => $document_type,
                'version' => $version,
                'is_active' => $is_active
            ]);
            
            $success_message = "Legal document " . ($action === 'create' ? 'created' : 'updated') . " successfully!";
            
        } elseif ($action === 'delete') {
            $id = intval($_POST['id']);
            
            // Get document info for logging
            $query = "SELECT * FROM legal_documents WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([':id' => $id]);
            $document = $stmt->fetch();
            
            if (!$document) {
                throw new Exception('Document not found.');
            }
            
            $query = "DELETE FROM legal_documents WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([':id' => $id]);
            
            logAdminAction('Legal Document Deleted', 'legal_documents', $id, $document, null);
            
            $success_message = "Legal document deleted successfully!";
            
        } elseif ($action === 'toggle_active') {
            $id = intval($_POST['id']);
            $is_active = intval($_POST['is_active']);
            
            // Get document info
            $query = "SELECT * FROM legal_documents WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([':id' => $id]);
            $document = $stmt->fetch();
            
            if (!$document) {
                throw new Exception('Document not found.');
            }
            
            // If activating, deactivate other active documents of same type
            if ($is_active) {
                $query = "UPDATE legal_documents SET is_active = 0 WHERE document_type = :document_type AND is_active = 1 AND id != :id";
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':document_type' => $document['document_type'],
                    ':id' => $id
                ]);
            }
            
            $query = "UPDATE legal_documents SET is_active = :is_active, 
                     published_at = CASE WHEN :is_active = 1 AND published_at IS NULL THEN NOW() ELSE published_at END,
                     published_by = CASE WHEN :is_active = 1 THEN :published_by ELSE published_by END
                     WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([
                ':is_active' => $is_active,
                ':published_by' => $user['id'],
                ':id' => $id
            ]);
            
            logAdminAction('Legal Document Status Changed', 'legal_documents', $id, $document, [
                'is_active' => $is_active ? 'Active' : 'Inactive'
            ]);
            
            $success_message = "Document status updated successfully!";
        }
        
    } catch (Exception $e) {
        $error_message = "Error: " . $e->getMessage();
    }
}

// Get filter parameters
$document_type = $_GET['document_type'] ?? 'all';
$status = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

// Build query
$where_conditions = [];
$params = [];

if ($document_type !== 'all') {
    $where_conditions[] = "document_type = :document_type";
    $params[':document_type'] = $document_type;
}

if ($status !== 'all') {
    $where_conditions[] = "is_active = :is_active";
    $params[':is_active'] = ($status === 'active') ? 1 : 0;
}

if (!empty($search)) {
    $where_conditions[] = "(title LIKE :search OR content LIKE :search)";
    $params[':search'] = "%$search%";
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get documents
$query = "SELECT ld.*, u.full_name as publisher_name
          FROM legal_documents ld
          LEFT JOIN users u ON ld.published_by = u.id
          $where_clause
          ORDER BY ld.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$documents = $stmt->fetchAll();

// Get document type counts
$query = "SELECT document_type, COUNT(*) as count FROM legal_documents GROUP BY document_type";
$stmt = $db->prepare($query);
$stmt->execute();
$type_counts = [];
while ($row = $stmt->fetch()) {
    $type_counts[$row['document_type']] = $row['count'];
}

$document_types = ['privacy_policy', 'terms_of_service', 'refund_policy', 'cookie_policy'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Legal Documents - Admin Panel</title>
    <link rel="stylesheet" href="<?php echo asset_url('css/style.css'); ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <a href="../index.php">
                    <i class="fas fa-heart"></i>
                    <span>AfroMarry</span>
                </a>
            </div>
            <div class="nav-menu">
                <a href="dashboard.php" class="nav-link">Admin Dashboard</a>
                <a href="../auth/logout.php" class="nav-link">Logout</a>
            </div>
        </div>
    </nav>

    <div class="admin-container">
        <div class="admin-sidebar">
            <div class="admin-profile">
                <div class="profile-avatar">
                    <i class="fas fa-user-shield"></i>
                </div>
                <h3><?php echo $user['full_name']; ?></h3>
                <p><?php echo ucfirst($user['role']); ?></p>
            </div>
            
            <nav class="admin-nav">
                <a href="dashboard.php" class="nav-item">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="users.php" class="nav-item">
                    <i class="fas fa-users"></i>
                    <span>Users</span>
                </a>
                <a href="orders.php" class="nav-item">
                    <i class="fas fa-shopping-bag"></i>
                    <span>Orders</span>
                </a>
                <a href="products.php" class="nav-item">
                    <i class="fas fa-box"></i>
                    <span>Products</span>
                </a>
                <a href="experts.php" class="nav-item">
                    <i class="fas fa-user-tie"></i>
                    <span>Experts</span>
                </a>
                <a href="payments.php" class="nav-item">
                    <i class="fas fa-credit-card"></i>
                    <span>Payments</span>
                </a>
                <a href="invoices.php" class="nav-item">
                    <i class="fas fa-file-invoice"></i>
                    <span>Invoices</span>
                </a>
                <a href="coupons.php" class="nav-item">
                    <i class="fas fa-tags"></i>
                    <span>Coupons</span>
                </a>
                <a href="reports.php" class="nav-item">
                    <i class="fas fa-chart-bar"></i>
                    <span>Reports</span>
                </a>
                <div class="nav-divider"></div>
                <a href="legal-documents.php" class="nav-item active">
                    <i class="fas fa-file-contract"></i>
                    <span>Legal Documents</span>
                </a>
                <a href="settings.php" class="nav-item">
                    <i class="fas fa-cog"></i>
                    <span>Settings</span>
                </a>
                <a href="../auth/logout.php" class="nav-item">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </nav>
        </div>

        <div class="admin-content">
            <div class="admin-header">
                <h1>Legal Documents Management</h1>
                <p>Manage Privacy Policy, Terms of Service, Refund Policy, and Cookie Policy</p>
            </div>

            <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $success_message; ?>
            </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error_message; ?>
            </div>
            <?php endif; ?>

            <!-- Action Buttons -->
            <div class="action-buttons">
                <button class="btn-primary" onclick="openDocumentModal()">
                    <i class="fas fa-plus"></i>
                    Add New Document
                </button>
            </div>

            <!-- Filters -->
            <div class="filters-section">
                <form method="GET" class="filters-form">
                    <div class="filter-group">
                        <label for="document_type">Document Type:</label>
                        <select name="document_type" id="document_type">
                            <option value="all" <?php echo $document_type === 'all' ? 'selected' : ''; ?>>All Types</option>
                            <option value="privacy_policy" <?php echo $document_type === 'privacy_policy' ? 'selected' : ''; ?>>Privacy Policy</option>
                            <option value="terms_of_service" <?php echo $document_type === 'terms_of_service' ? 'selected' : ''; ?>>Terms of Service</option>
                            <option value="refund_policy" <?php echo $document_type === 'refund_policy' ? 'selected' : ''; ?>>Refund Policy</option>
                            <option value="cookie_policy" <?php echo $document_type === 'cookie_policy' ? 'selected' : ''; ?>>Cookie Policy</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="status">Status:</label>
                        <select name="status" id="status">
                            <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="search">Search:</label>
                        <input type="text" name="search" id="search" value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Title or content">
                    </div>
                    
                    <button type="submit" class="btn-primary">Filter</button>
                    <a href="legal-documents.php" class="btn-secondary">Clear</a>
                </form>
            </div>

            <!-- Documents Table -->
            <div class="admin-section">
                <div class="table-container">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Title</th>
                                <th>Version</th>
                                <th>Status</th>
                                <th>Published</th>
                                <th>Publisher</th>
                                <th>Last Updated</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($documents)): ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 2rem;">
                                    <p>No legal documents found. <a href="#" onclick="openDocumentModal(); return false;">Create one</a></p>
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($documents as $doc): ?>
                            <tr>
                                <td>
                                    <span class="document-type-badge"><?php echo ucfirst(str_replace('_', ' ', $doc['document_type'])); ?></span>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($doc['title']); ?></strong>
                                    <br>
                                    <small><?php echo htmlspecialchars(substr(strip_tags($doc['content']), 0, 50)) . '...'; ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($doc['version']); ?></td>
                                <td>
                                    <label class="toggle-switch">
                                        <input type="checkbox" 
                                               <?php echo $doc['is_active'] ? 'checked' : ''; ?> 
                                               onchange="toggleDocumentActive(<?php echo $doc['id']; ?>, this.checked)">
                                        <span class="toggle-slider"></span>
                                    </label>
                                    <span class="status-text">
                                        <?php echo $doc['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($doc['published_at']): ?>
                                        <?php echo date('M j, Y', strtotime($doc['published_at'])); ?>
                                    <?php else: ?>
                                        <span style="color: #9ca3af;">Not published</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $doc['publisher_name'] ?? 'N/A'; ?></td>
                                <td><?php echo date('M j, Y', strtotime($doc['updated_at'])); ?></td>
                                <td>
                                    <button class="btn-small btn-primary" onclick="editDocument(<?php echo $doc['id']; ?>)">
                                        Edit
                                    </button>
                                    <button class="btn-small btn-secondary" onclick="viewDocument(<?php echo $doc['id']; ?>)">
                                        View
                                    </button>
                                    <button class="btn-small btn-danger" onclick="deleteDocument(<?php echo $doc['id']; ?>)">
                                        Delete
                                    </button>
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

    <!-- Document Modal -->
    <div id="documentModal" class="modal">
        <div class="modal-content" style="max-width: 900px;">
            <div class="modal-header">
                <h3 id="modalTitle">Add New Legal Document</h3>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            <form method="POST" id="documentForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" id="actionInput" value="create">
                <input type="hidden" name="id" id="documentIdInput">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="document_type">Document Type *</label>
                        <select name="document_type" id="document_type_select" required>
                            <option value="">Select type...</option>
                            <option value="privacy_policy">Privacy Policy</option>
                            <option value="terms_of_service">Terms of Service</option>
                            <option value="refund_policy">Refund Policy</option>
                            <option value="cookie_policy">Cookie Policy</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="version">Version *</label>
                        <input type="text" name="version" id="version" required placeholder="e.g., 1.0, 2.1">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="title">Title *</label>
                    <input type="text" name="title" id="title" required>
                </div>
                
                <div class="form-group">
                    <label for="content">Content *</label>
                    <textarea name="content" id="content" rows="15" required style="font-family: monospace;"></textarea>
                    <small>HTML is allowed. Use &lt;p&gt;, &lt;h1&gt;, &lt;ul&gt;, &lt;li&gt;, etc.</small>
                </div>
                
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" value="1" id="is_active">
                        Publish immediately (will replace any active document of the same type)
                    </label>
                </div>
                
                <div class="modal-actions">
                    <button type="submit" class="btn-primary" id="submitBtn">Save Document</button>
                    <button type="button" class="btn-secondary" onclick="closeModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Confirm Delete</h3>
                <span class="close" onclick="closeDeleteModal()">&times;</span>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this legal document? This action cannot be undone.</p>
            </div>
            <form method="POST" id="deleteForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="deleteDocumentId">
                <div class="modal-actions">
                    <button type="submit" class="btn-danger">Delete Document</button>
                    <button type="button" class="btn-secondary" onclick="closeDeleteModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        .admin-container {
            display: flex;
            min-height: 100vh;
            background: #f8fafc;
        }
        
        .admin-sidebar {
            width: 300px;
            background: white;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            padding: 2rem;
        }
        
        .admin-profile {
            text-align: center;
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .profile-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            color: white;
            font-size: 2rem;
        }
        
        .admin-nav {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-radius: 10px;
            text-decoration: none;
            color: #6b7280;
            transition: all 0.3s ease;
        }
        
        .nav-item:hover,
        .nav-item.active {
            background: #f3f4f6;
            color: #dc2626;
        }
        
        .nav-divider {
            height: 1px;
            background: #e5e7eb;
            margin: 1rem 0;
        }
        
        .admin-content {
            flex: 1;
            padding: 2rem;
        }
        
        .admin-header {
            margin-bottom: 2rem;
        }
        
        .admin-header h1 {
            color: #1f2937;
            margin-bottom: 0.5rem;
        }
        
        .admin-header p {
            color: #6b7280;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }
        
        .action-buttons {
            margin-bottom: 2rem;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #8B5CF6, #EC4899);
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 92, 246, 0.3);
        }
        
        .filters-section {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }
        
        .filters-form {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: flex-end;
        }
        
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        
        .filter-group label {
            display: block;
            font-weight: 600;
            color: #374151;
            margin-bottom: 0.5rem;
        }
        
        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 1rem;
        }
        
        .admin-section {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }
        
        .table-container {
            overflow-x: auto;
        }
        
        .admin-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .admin-table th {
            background: #f9fafb;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .admin-table td {
            padding: 1rem;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .document-type-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            background: #e0e7ff;
            color: #4338ca;
        }
        
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
            margin-right: 10px;
        }
        
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }
        
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        
        input:checked + .toggle-slider {
            background-color: #10b981;
        }
        
        input:checked + .toggle-slider:before {
            transform: translateX(26px);
        }
        
        .status-text {
            font-size: 0.875rem;
            font-weight: 600;
            color: #6b7280;
        }
        
        .btn-small {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-right: 0.5rem;
        }
        
        .btn-small.btn-primary {
            background: #3b82f6;
            color: white;
        }
        
        .btn-small.btn-secondary {
            background: #6b7280;
            color: white;
        }
        
        .btn-small.btn-danger {
            background: #dc2626;
            color: white;
        }
        
        .btn-secondary {
            background: #6b7280;
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn-danger {
            background: #dc2626;
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 15px;
            width: 90%;
            max-width: 600px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .modal-header h3 {
            color: #1f2937;
            margin: 0;
        }
        
        .close {
            color: #6b7280;
            font-size: 2rem;
            font-weight: bold;
            cursor: pointer;
        }
        
        .close:hover {
            color: #374151;
        }
        
        .modal-body {
            padding: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-group label {
            display: block;
            font-weight: 600;
            color: #374151;
            margin-bottom: 0.5rem;
        }
        
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 1rem;
        }
        
        .form-group textarea {
            font-family: inherit;
            resize: vertical;
        }
        
        .form-group small {
            display: block;
            color: #6b7280;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        
        .modal-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            padding: 1.5rem;
            border-top: 1px solid #e5e7eb;
        }
        
        @media (max-width: 768px) {
            .admin-container {
                flex-direction: column;
            }
            
            .admin-sidebar {
                width: 100%;
            }
            
            .filters-form {
                flex-direction: column;
                align-items: stretch;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <script>
        function openDocumentModal() {
            document.getElementById('documentModal').style.display = 'block';
            document.getElementById('actionInput').value = 'create';
            document.getElementById('modalTitle').textContent = 'Add New Legal Document';
            document.getElementById('submitBtn').textContent = 'Save Document';
            document.getElementById('documentForm').reset();
            document.getElementById('documentIdInput').value = '';
        }
        
        function editDocument(id) {
            // In a real implementation, you would fetch document data via AJAX
            document.getElementById('documentModal').style.display = 'block';
            document.getElementById('actionInput').value = 'update';
            document.getElementById('modalTitle').textContent = 'Edit Legal Document';
            document.getElementById('submitBtn').textContent = 'Update Document';
            document.getElementById('documentIdInput').value = id;
            // Load document data here via AJAX
        }
        
        function viewDocument(id) {
            window.open('view-document.php?id=' + id, '_blank');
        }
        
        function deleteDocument(id) {
            if (confirm('Are you sure you want to delete this legal document?')) {
                document.getElementById('deleteDocumentId').value = id;
                document.getElementById('deleteModal').style.display = 'block';
            }
        }
        
        function toggleDocumentActive(documentId, isActive) {
            const formData = new FormData();
            formData.append('action', 'toggle_active');
            formData.append('id', documentId);
            formData.append('is_active', isActive ? 1 : 0);
            formData.append('csrf_token', '<?php echo csrfToken(); ?>');
            
            fetch('legal-documents.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(html => {
                window.location.reload();
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error updating document status. Please try again.');
                const checkbox = document.querySelector(`input[onchange*="${documentId}"]`);
                if (checkbox) checkbox.checked = !isActive;
            });
        }
        
        function closeModal() {
            document.getElementById('documentModal').style.display = 'none';
        }
        
        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const documentModal = document.getElementById('documentModal');
            const deleteModal = document.getElementById('deleteModal');
            if (event.target === documentModal) {
                closeModal();
            }
            if (event.target === deleteModal) {
                closeDeleteModal();
            }
        }
    </script>
</body>
</html>

