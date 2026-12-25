<?php
/**
 * VibeTrack – Check-In Funny Comment Engine
 * file: includes/CommentEngine.php
 *
 * Implements the 3 Check-In Funny Comment categories:
 * 1. On-Time Entry (on_time)
 * 2. Slightly Late Entry (slightly_late)
 * 3. Very Late Entry (very_late)
 *
 * - Kept empty by default (admin manually creates comments)
 * - Randomly displays one active comment from matching category on check-in
 * - Avoids consecutive duplicate comments to the same member
 * - Zero default, sample, or AI-generated comments
 */

class CommentEngine
{
    /**
     * The ONLY three permitted categories
     */
    public const CATEGORIES = [
        'on_time'       => 'On-Time Entry',
        'slightly_late' => 'Slightly Late Entry',
        'very_late'     => 'Very Late Entry'
    ];

    /**
     * Get human-readable category name
     */
    public static function getCategoryName(string $categoryKey): string
    {
        return self::CATEGORIES[$categoryKey] ?? 'Check-In Entry';
    }

    /**
     * Determine category based on check-in time vs configured thresholds
     * in Asia/Kolkata timezone.
     */
    public static function determineCategory(PDO $db, string $checkInUtc): string
    {
        // Check-in time in IST (24-hour HH:MM)
        $checkInIst = toIST($checkInUtc, 'H:i');
        $expectedTime = getSetting($db, 'expected_check_in_time', '10:00');
        $slightlyLateThreshold = (int) getSetting($db, 'slightly_late_threshold_mins', '30');

        [$ciH, $ciM] = explode(':', $checkInIst);
        $ciMinutes = ((int)$ciH * 60) + (int)$ciM;

        [$expH, $expM] = explode(':', $expectedTime);
        $expMinutes = ((int)$expH * 60) + (int)$expM;

        if ($ciMinutes <= $expMinutes) {
            return 'on_time';
        }

        if ($ciMinutes <= ($expMinutes + $slightlyLateThreshold)) {
            return 'slightly_late';
        }

        return 'very_late';
    }

    /**
     * Pick a random active comment from the matching category for this member.
     * - Prevents repeating any comment already used today (IST) for another member
     * - Prevents consecutive repetition to the same member
     * Returns ['id' => int, 'content' => string, 'category' => string, 'category_name' => string] or null.
     */
    public static function pickCommentForCheckIn(PDO $db, int $memberId, string $category): ?array
    {
        if (!array_key_exists($category, self::CATEGORIES)) {
            return null;
        }

        // 1. Collect all comment IDs already used today (IST) across all members
        $todayIst = todayIST();
        $dayStartUtc = toUTC($todayIst . ' 00:00:00');
        $dayEndUtc   = toUTC($todayIst . ' 23:59:59');

        $usedTodayStmt = $db->prepare(
            "SELECT DISTINCT comment_id FROM comment_display_log
             WHERE displayed_at BETWEEN ? AND ?"
        );
        $usedTodayStmt->execute([$dayStartUtc, $dayEndUtc]);
        $usedTodayIds = array_map('intval', $usedTodayStmt->fetchAll(PDO::FETCH_COLUMN));

        // 2. Find the last comment shown to this member to avoid consecutive repetition
        $lastLogStmt = $db->prepare(
            "SELECT comment_id FROM comment_display_log 
             WHERE member_id = ? 
             ORDER BY displayed_at DESC LIMIT 1"
        );
        $lastLogStmt->execute([$memberId]);
        $lastCommentId = (int) $lastLogStmt->fetchColumn();

        // 3. Pick an active comment not used today (and not the member's last comment)
        $excludeIds = array_values(array_unique(array_filter(
            array_merge($usedTodayIds, [$lastCommentId]),
            fn($v) => $v > 0
        )));

        $comment = null;
        if (!empty($excludeIds)) {
            $placeholders = implode(',', array_fill(0, count($excludeIds), '?'));
            $stmt = $db->prepare(
                "SELECT id, content, category 
                 FROM comments 
                 WHERE category = ? AND is_active = 1 AND id NOT IN ({$placeholders})
                 ORDER BY RAND() LIMIT 1"
            );
            $stmt->execute(array_merge([$category], $excludeIds));
            $comment = $stmt->fetch();
        }

        // 4. Fallback if all comments in this category were already used today: avoid same-member repeat
        if (!$comment && $lastCommentId > 0) {
            $stmt = $db->prepare(
                "SELECT id, content, category 
                 FROM comments 
                 WHERE category = ? AND is_active = 1 AND id != ?
                 ORDER BY RAND() LIMIT 1"
            );
            $stmt->execute([$category, $lastCommentId]);
            $comment = $stmt->fetch();
        }

        // 5. Final fallback if only 1 active comment exists in this category
        if (!$comment) {
            $stmt = $db->prepare(
                "SELECT id, content, category 
                 FROM comments 
                 WHERE category = ? AND is_active = 1 
                 ORDER BY RAND() LIMIT 1"
            );
            $stmt->execute([$category]);
            $comment = $stmt->fetch();
        }

        // If category is empty (no admin comments created yet), return null (no AI/defaults)
        if (!$comment) {
            return null;
        }

        // 6. Log display with explicit UTC timestamp
        try {
            $logStmt = $db->prepare(
                "INSERT INTO comment_display_log (member_id, comment_id, displayed_at) VALUES (?, ?, ?)"
            );
            $logStmt->execute([$memberId, (int) $comment['id'], nowUTC()]);
        } catch (Throwable $e) {
            error_log('Failed to log comment display: ' . $e->getMessage());
        }

        return [
            'id'            => (int) $comment['id'],
            'content'       => $comment['content'],
            'category'      => $comment['category'],
            'category_name' => self::getCategoryName($comment['category'])
        ];
    }
}
