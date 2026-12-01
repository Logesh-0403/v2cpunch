<?php
/**
 * VibeTrack – Check-In Funny Comments Management API
 * file: api/comments.php
 *
 * Supports ONLY the 3 Check-In categories:
 * - on_time (On-Time Entry)
 * - slightly_late (Slightly Late Entry)
 * - very_late (Very Late Entry)
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/CommentEngine.php';
requireAdmin();

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// Handle GET: List comments
if ($method === 'GET') {
    $category = clean($_GET['category'] ?? '');
    
    if (!empty($category) && array_key_exists($category, CommentEngine::CATEGORIES)) {
        $stmt = $db->prepare("SELECT * FROM comments WHERE category = ? ORDER BY id DESC");
        $stmt->execute([$category]);
    } else {
        $stmt = $db->query("SELECT * FROM comments ORDER BY id DESC");
    }
    $comments = $stmt->fetchAll();
    jsonResponse(true, 'Comments retrieved', $comments);
}

// All mutating requests require CSRF verification
csrfVerify();

// Handle POST: Add new comment
if ($method === 'POST') {
    $content = clean($_POST['content'] ?? '');
    $category = clean($_POST['category'] ?? '');
    $isActive = isset($_POST['is_active']) ? (int) $_POST['is_active'] : 1;
    $adminId = (int) $_SESSION['user_id'];

    if (empty($content)) {
        jsonResponse(false, 'Comment text cannot be empty');
    }

    if (!array_key_exists($category, CommentEngine::CATEGORIES)) {
        jsonResponse(false, 'Invalid category. Choose On-Time Entry, Slightly Late Entry, or Very Late Entry.');
    }

    $stmt = $db->prepare(
        "INSERT INTO comments (content, category, is_active, created_by)
         VALUES (?, ?, ?, ?)"
    );
    $stmt->execute([$content, $category, $isActive, $adminId]);
    $newId = (int) $db->lastInsertId();

    $catLabel = CommentEngine::getCategoryName($category);
    logActivity($db, 'admin', $adminId, 'create_comment', 'comment', $newId, "Added '$catLabel' comment");
    jsonResponse(true, "Comment added to $catLabel successfully!", ['id' => $newId]);
}

// Handle PUT: Edit or Toggle Activate/Deactivate
if ($method === 'PUT') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $commentId = (int) ($input['id'] ?? 0);
    $action = clean($input['action'] ?? 'update');
    $adminId = (int) $_SESSION['user_id'];

    if ($commentId <= 0) {
        jsonResponse(false, 'Valid comment ID is required');
    }

    // Toggle active status
    if ($action === 'toggle_status') {
        $isActive = !empty($input['is_active']) ? 1 : 0;
        $db->prepare("UPDATE comments SET is_active = ? WHERE id = ?")->execute([$isActive, $commentId]);
        logActivity($db, 'admin', $adminId, $isActive ? 'activate_comment' : 'deactivate_comment', 'comment', $commentId);
        jsonResponse(true, $isActive ? 'Comment activated' : 'Comment deactivated');
    }

    // Full edit
    $content = clean($input['content'] ?? '');
    $category = clean($input['category'] ?? '');
    $isActive = isset($input['is_active']) ? (int) $input['is_active'] : 1;

    if (empty($content)) {
        jsonResponse(false, 'Comment content cannot be empty');
    }

    if (!array_key_exists($category, CommentEngine::CATEGORIES)) {
        jsonResponse(false, 'Invalid category selected');
    }

    $stmt = $db->prepare(
        "UPDATE comments 
         SET content = ?, category = ?, is_active = ?
         WHERE id = ?"
    );
    $stmt->execute([$content, $category, $isActive, $commentId]);

    logActivity($db, 'admin', $adminId, 'update_comment', 'comment', $commentId);
    jsonResponse(true, 'Comment updated successfully');
}

// Handle DELETE: Delete single or multiple comments
if ($method === 'DELETE') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_GET;
    $adminId = (int) $_SESSION['user_id'];

    if (!empty($input['ids']) && is_array($input['ids'])) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $input['ids']), fn($v) => $v > 0)));
        if (empty($ids)) {
            jsonResponse(false, 'No valid comment IDs selected');
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("DELETE FROM comments WHERE id IN ({$placeholders})");
        $stmt->execute($ids);
        $deletedCount = $stmt->rowCount();

        logActivity($db, 'admin', $adminId, 'bulk_delete_comments', 'comment', null, "Bulk deleted {$deletedCount} comments");
        jsonResponse(true, "{$deletedCount} comment(s) deleted successfully", ['deleted' => $deletedCount]);
    }

    $commentId = (int) ($input['id'] ?? 0);
    if ($commentId <= 0) {
        jsonResponse(false, 'Invalid comment ID');
    }

    $stmt = $db->prepare("DELETE FROM comments WHERE id = ?");
    $stmt->execute([$commentId]);

    logActivity($db, 'admin', $adminId, 'delete_comment', 'comment', $commentId);
    jsonResponse(true, 'Comment deleted successfully');
}
