<?php
/**
 * Deletes the account and account-linked records in a single PDO transaction.
 * Assumes the same schema used by api/delete_account.php in the shipped Blogium code.
 * Note: fcm_tokens in this database are stored without user_id, so they cannot
 * reliably be attributed to an account; handle those via verified device request.
 */
function blogiumDeleteAccount(PDO $db, int $userId): void {
    if ($userId < 1) throw new InvalidArgumentException('Geçersiz kullanıcı ID');
    $db->beginTransaction();
    try {
        $get = $db->prepare('SELECT username FROM blog_users WHERE id = ? FOR UPDATE');
        $get->execute([$userId]);
        $username = $get->fetchColumn();
        if ($username === false) throw new RuntimeException('Kullanıcı bulunamadı');

        foreach ([['user_likes', 'like_count'], ['saved_posts', 'save_count']] as $entry) {
            $table = $entry[0];
            $column = $entry[1];
            $count = $db->prepare("SELECT post_id, COUNT(*) AS n FROM {$table} WHERE user_id = ? GROUP BY post_id");
            $count->execute([$userId]);
            $adjust = $db->prepare("UPDATE posts SET {$column} = GREATEST(0, {$column} - ?) WHERE id = ?");
            foreach ($count->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $adjust->execute([(int)$row['n'], (int)$row['post_id']]);
            }
        }

        $commentCount = $db->prepare("SELECT post_id, COUNT(*) AS n FROM comments WHERE author = ? AND status = 'approved' GROUP BY post_id");
        $commentCount->execute([$username]);
        $adjust = $db->prepare('UPDATE posts SET comment_count = GREATEST(0, comment_count - ?) WHERE id = ?');
        foreach ($commentCount->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $adjust->execute([(int)$row['n'], (int)$row['post_id']]);
        }

        // Account erasure also destroys encrypted purchase-token records.
        // The Google Play subscription itself must be canceled separately.
        $db->prepare('DELETE FROM blogium_play_subscriptions WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM user_likes WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM saved_posts WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM comments WHERE author = ?')->execute([$username]);
        $db->prepare('DELETE FROM blog_users WHERE id = ?')->execute([$userId]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
