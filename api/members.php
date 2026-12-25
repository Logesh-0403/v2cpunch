<?php
/**
 * VibeTrack – Members Management API
 * file: api/members.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// Handle GET: List members
if ($method === 'GET') {
    $stmt = $db->query(
        "SELECT id, member_id, full_name, email, phone, role, is_active, last_login_at, created_at 
         FROM members ORDER BY id DESC"
    );
    $members = $stmt->fetchAll();
    jsonResponse(true, 'Members list retrieved', $members);
}

// Mutating requests require CSRF
csrfVerify();

// Handle POST: Create single member
if ($method === 'POST') {
    $mCode = clean($_POST['member_id'] ?? '');
    $name  = clean($_POST['full_name'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $phone = clean($_POST['phone'] ?? '');
    $role  = clean($_POST['role'] ?? 'Member');
    $adminId = (int) $_SESSION['user_id'];

    if (empty($name) || empty($email)) {
        jsonResponse(false, 'Full Name and Email are required.');
    }

    if (!isValidEmail($email)) {
        jsonResponse(false, 'Invalid email address.');
    }

    if (empty($mCode)) {
        $mCode = generateMemberId($db);
    }

    // Check duplicate
    $stmt = $db->prepare("SELECT id FROM members WHERE member_id = ? OR email = ?");
    $stmt->execute([$mCode, $email]);
    if ($stmt->fetch()) {
        jsonResponse(false, 'Member ID or Email already exists.');
    }

    $tempPassword = generateTempPassword();
    $passwordHash = password_hash($tempPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);

    $insert = $db->prepare(
        "INSERT INTO members (member_id, full_name, email, phone, role, password_hash, temp_password, must_change_pwd, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1)"
    );
    $insert->execute([$mCode, $name, $email, $phone ?: null, $role, $passwordHash, $tempPassword]);
    $newId = (int) $db->lastInsertId();

    logActivity($db, 'admin', $adminId, 'create_member', 'member', $newId, "Added member $mCode ($name)");

    jsonResponse(true, "Member registered successfully! Temporary password: $tempPassword", [
        'id'            => $newId,
        'member_id'     => $mCode,
        'temp_password' => $tempPassword
    ]);
}

// Handle PUT: Toggle status or update
if ($method === 'PUT') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $memberId = (int) ($input['id'] ?? 0);
    $action = clean($input['action'] ?? '');
    $adminId = (int) $_SESSION['user_id'];

    if ($memberId <= 0) {
        jsonResponse(false, 'Invalid member ID');
    }

    if ($action === 'update_member') {
        $mCode    = clean($input['member_id'] ?? '');
        $name     = clean($input['full_name'] ?? '');
        $email    = clean($input['email'] ?? '');
        $phone    = clean($input['phone'] ?? '');
        $role     = clean($input['role'] ?? 'Member');
        $isActive = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;

        if (empty($mCode) || empty($name) || empty($email)) {
            jsonResponse(false, 'Member ID, Full Name, and Email are required.');
        }

        if (!isValidEmail($email)) {
            jsonResponse(false, 'Invalid email address.');
        }

        $dup = $db->prepare("SELECT id FROM members WHERE (member_id = ? OR email = ?) AND id != ? LIMIT 1");
        $dup->execute([$mCode, $email, $memberId]);
        if ($dup->fetch()) {
            jsonResponse(false, 'Member ID or Email already exists for another member.');
        }

        $stmt = $db->prepare(
            "UPDATE members SET member_id = ?, full_name = ?, email = ?, phone = ?, role = ?, is_active = ? WHERE id = ?"
        );
        $stmt->execute([$mCode, $name, $email, $phone !== '' ? $phone : null, $role ?: 'Member', $isActive, $memberId]);

        $newPassword = (string) ($input['new_password'] ?? '');
        if ($newPassword !== '') {
            if (strlen($newPassword) < 6) {
                jsonResponse(false, 'New password must be at least 6 characters.');
            }
            $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
            $mustChange = !empty($input['must_change_pwd']) ? 1 : 0;
            $db->prepare("UPDATE members SET password_hash = ?, temp_password = ?, must_change_pwd = ? WHERE id = ?")
               ->execute([$hash, $mustChange ? $newPassword : null, $mustChange, $memberId]);
        }

        if (!$isActive) {
            $db->prepare("DELETE FROM member_sessions WHERE member_id = ?")->execute([$memberId]);
        }

        logActivity($db, 'admin', $adminId, 'update_member', 'member', $memberId, "Updated member $mCode ($name)");
        jsonResponse(true, 'Member details updated successfully.');
    }

    if ($action === 'toggle_status') {
        $isActive = !empty($input['is_active']) ? 1 : 0;
        $db->prepare("UPDATE members SET is_active = ? WHERE id = ?")->execute([$isActive, $memberId]);

        // If deactivated, revoke persistent sessions
        if (!$isActive) {
            $db->prepare("DELETE FROM member_sessions WHERE member_id = ?")->execute([$memberId]);
        }

        logActivity($db, 'admin', $adminId, $isActive ? 'activate_member' : 'deactivate_member', 'member', $memberId);
        jsonResponse(true, $isActive ? 'Member activated' : 'Member deactivated');
    }

    if ($action === 'reset_password') {
        $tempPassword = generateTempPassword();
        $hash = password_hash($tempPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $db->prepare("UPDATE members SET password_hash = ?, temp_password = ?, must_change_pwd = 1 WHERE id = ?")
           ->execute([$hash, $tempPassword, $memberId]);

        logActivity($db, 'admin', $adminId, 'reset_password', 'member', $memberId);
        jsonResponse(true, "Password reset. New temporary password: $tempPassword", ['temp_password' => $tempPassword]);
    }

    if ($action === 'delete_member') {
        $stmt = $db->prepare("SELECT id, member_id, full_name, email FROM members WHERE id = ?");
        $stmt->execute([$memberId]);
        $member = $stmt->fetch();

        if (!$member) {
            jsonResponse(false, 'Member not found.');
        }

        $db->beginTransaction();
        try {
            // 1. Delete persistent sessions
            $db->prepare("DELETE FROM member_sessions WHERE member_id = ?")->execute([$memberId]);

            // 2. Delete password reset requests
            try {
                $db->prepare("DELETE FROM password_resets WHERE user_type = 'member' AND user_id = ?")->execute([$memberId]);
            } catch (Throwable $t) {}

            // 3. Delete correction requests associated with member
            $db->prepare("DELETE FROM correction_requests WHERE member_id = ?")->execute([$memberId]);

            // 4. Delete comment display logs
            $db->prepare("DELETE FROM comment_display_log WHERE member_id = ?")->execute([$memberId]);

            // 5. Delete attendance records
            $db->prepare("DELETE FROM attendance WHERE member_id = ?")->execute([$memberId]);

            // 6. Delete the member record
            $db->prepare("DELETE FROM members WHERE id = ?")->execute([$memberId]);

            // 7. Log administrative audit activity
            logActivity($db, 'admin', $adminId, 'delete_member', 'member', $memberId,
                "Permanently deleted member {$member['member_id']} ({$member['full_name']}) and all related attendance logs");

            $db->commit();
            jsonResponse(true, "Member {$member['full_name']} ({$member['member_id']}) has been permanently deleted.");
        } catch (Throwable $e) {
            $db->rollBack();
            error_log('Failed to delete member: ' . $e->getMessage());
            jsonResponse(false, 'Failed to delete member: ' . $e->getMessage());
        }
    }

    jsonResponse(false, 'Invalid action specified');
}

// Handle DELETE: Direct REST delete
if ($method === 'DELETE') {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $memberId = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $adminId = (int) $_SESSION['user_id'];

    if ($memberId <= 0) {
        jsonResponse(false, 'Invalid member ID');
    }

    $stmt = $db->prepare("SELECT id, member_id, full_name, email FROM members WHERE id = ?");
    $stmt->execute([$memberId]);
    $member = $stmt->fetch();

    if (!$member) {
        jsonResponse(false, 'Member not found.');
    }

    $db->beginTransaction();
    try {
        $db->prepare("DELETE FROM member_sessions WHERE member_id = ?")->execute([$memberId]);
        try {
            $db->prepare("DELETE FROM password_resets WHERE user_type = 'member' AND user_id = ?")->execute([$memberId]);
        } catch (Throwable $t) {}
        $db->prepare("DELETE FROM correction_requests WHERE member_id = ?")->execute([$memberId]);
        $db->prepare("DELETE FROM comment_display_log WHERE member_id = ?")->execute([$memberId]);
        $db->prepare("DELETE FROM attendance WHERE member_id = ?")->execute([$memberId]);
        $db->prepare("DELETE FROM members WHERE id = ?")->execute([$memberId]);

        logActivity($db, 'admin', $adminId, 'delete_member', 'member', $memberId,
            "Permanently deleted member {$member['member_id']} ({$member['full_name']}) and all related attendance logs");

        $db->commit();
        jsonResponse(true, "Member {$member['full_name']} ({$member['member_id']}) has been permanently deleted.");
    } catch (Throwable $e) {
        $db->rollBack();
        error_log('Failed to delete member: ' . $e->getMessage());
        jsonResponse(false, 'Failed to delete member: ' . $e->getMessage());
    }
}

