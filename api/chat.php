<?php
/** Messages between two farmers. One conversation for each person, also when they talk about more than one cow. */

/** The conversations of this person, newest first. id: "u" and the number of the other person. The app adds the transfers between the two. */
function chatsOf(int $me): array
{
    $rows = q('SELECT m.*, h.listing_id, l.title, o.id AS other_id, o.full_name AS other FROM chat_messages m JOIN chats h ON h.id = m.chat_id LEFT JOIN listings l ON l.id = h.listing_id
        JOIN users o ON o.id = IF(h.buyer_id = ?, h.seller_id, h.buyer_id) WHERE h.buyer_id = ? OR h.seller_id = ? ORDER BY m.id', [$me, $me, $me]);
    $out = [];
    foreach (groupBy($rows, 'other_id') as $other => $list) {
        $last = end($list);
        $out[] = ['id' => "u$other", 'withId' => $other, 'name' => $last['other'], 'listing' => (string) $last['listing_id'], 'title' => $last['title'] ?? '',
            'unread' => count(array_filter($list, fn ($m) => (int) $m['user_id'] !== $me && !$m['is_read'])),
            'messages' => array_map(fn ($m) => ['id' => (int) $m['id'], 'own' => (int) $m['user_id'] === $me, 'text' => $m['body'], 'about' => $m['title'] ?? '', 'read' => (bool) $m['is_read'],
                'time' => date('g:i A', strtotime($m['created_at'])), 'day' => day($m['created_at']), 'at' => strtotime($m['created_at']) * 1000], $list)];
    }
    usort($out, fn ($a, $b) => end($b['messages'])['id'] <=> end($a['messages'])['id']);
    return $out;
}

/** "u8" -> 8 */
function chatPartner(string $chat): int { return preg_match('/^u(\d{1,9})$/', $chat, $m) ? (int) $m[1] : 0; }

/** chat: an open conversation. listing: the first message to a seller. */
function sendChat(array $me, string $chat, string $listing, string $body): string
{
    mustBe($me, 'user');
    $id = (int) $me['id'];
    if ($listing !== '') {
        $l = one('SELECT id, seller_id FROM listings WHERE id = ? AND active = 1 AND seller_id <> ?', [$listing, $id]) ?? throw new AppError('This listing is no longer available');
        $other = (int) $l['seller_id'];
        q('INSERT IGNORE INTO chats (listing_id, buyer_id, seller_id) VALUES (?, ?, ?)', [$l['id'], $id, $other]);
        $h = one('SELECT id FROM chats WHERE listing_id = ? AND buyer_id = ?', [$l['id'], $id]);
    } else {
        $other = chatPartner($chat);
        // The last cow they talked about. Without a listing, only the two people of a transfer can write to each other.
        $h = one('SELECT h.id FROM chats h LEFT JOIN chat_messages m ON m.chat_id = h.id WHERE (h.buyer_id = ? AND h.seller_id = ?) OR (h.seller_id = ? AND h.buyer_id = ?) ORDER BY m.id DESC LIMIT 1', [$id, $other, $id, $other]);
        if (!$h) {
            $t = one('SELECT buyer_id, seller_id FROM transfers WHERE (buyer_id = ? AND seller_id = ?) OR (seller_id = ? AND buyer_id = ?) LIMIT 1', [$id, $other, $id, $other]) ?? throw new AppError('This chat is not available');
            q('INSERT INTO chats (listing_id, buyer_id, seller_id) VALUES (NULL, ?, ?)', [$t['buyer_id'], $t['seller_id']]);
            $h = ['id' => lastId()];
        }
    }
    q('INSERT INTO chat_messages (chat_id, user_id, body) VALUES (?, ?, ?)', [$h['id'], $id, $body]);
    logAction($me, 'market', 'Sent a message', null, 'To ' . one('SELECT full_name FROM users WHERE id = ?', [$other])['full_name']); // not the text
    return "u$other";
}

/** until: the newest message the person saw. A newer one stays unread. */
function readChat(int $me, string $chat, int $until): void
{
    $other = chatPartner($chat);
    q('UPDATE chat_messages m JOIN chats h ON h.id = m.chat_id SET m.is_read = 1 WHERE m.is_read = 0 AND m.user_id = ? AND m.id <= ? AND ((h.buyer_id = ? AND h.seller_id = ?) OR (h.seller_id = ? AND h.buyer_id = ?))', [$other, $until, $me, $other, $me, $other]);
}

const UNREAD_CHATS = 'FROM chat_messages m JOIN chats h ON h.id = m.chat_id JOIN users u ON u.id = m.user_id WHERE m.is_read = 0 AND m.user_id <> ? AND (h.buyer_id = ? OR h.seller_id = ?)';
function unreadChats(int $me): int { return (int) one('SELECT COUNT(*) AS n ' . UNREAD_CHATS, [$me, $me, $me])['n']; }

/** For the notification of the Android app while it is closed */
function newestChat(int $me): ?array
{
    $m = one('SELECT m.id, m.user_id, m.body, u.full_name ' . UNREAD_CHATS . ' ORDER BY m.id DESC LIMIT 1', [$me, $me, $me]);
    return $m ? ['id' => (int) $m['id'], 'chat' => "u{$m['user_id']}", 'name' => $m['full_name'], 'text' => mb_substr($m['body'], 0, 200)] : null;
}
