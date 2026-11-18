<?php
// Manifold Bot: referral gifts that cannot be farmed with fake accounts, commission on a
// friend's renewals, and renewal cashback that grows with loyalty.
//
// Upstream gives the inviter money as soon as someone joins through the link (and the
// bot's channel), which fake accounts abuse, and the invited friend gets nothing for
// buying. In "purchase" mode (the default) the gift is paid on the friend's first paid
// purchase instead, to the inviter and (optionally) to the friend. The gift switch and
// amount are upstream's (referral settings); the growth centre can set other amounts.

final class ManifoldReferral
{
    public static function purchaseMode(): bool
    {
        return ManifoldGrowth::get('ref_mode') !== 'join';
    }

    public static function giftOn(): bool
    {
        $a = select('affiliates', '*', null, null, 'select');
        return is_array($a) && ($a['Discount'] ?? '') === 'onDiscountaffiliates';
    }

    /** @return array{0: int, 1: int} [to the inviter, to the friend] */
    public static function amounts(): array
    {
        $a = select('affiliates', '*', null, null, 'select');
        $inviter = ManifoldGrowth::int('ref_inviter') > 0 ? ManifoldGrowth::int('ref_inviter') : intval($a['price_Discount'] ?? 0);
        $friend = 0;
        if (ManifoldGrowth::on('ref_both')) {
            $friend = ManifoldGrowth::int('ref_friend') > 0 ? ManifoldGrowth::int('ref_friend') : $inviter;
        }
        return [max(0, $inviter), max(0, $friend)];
    }

    /** Called after a paid purchase: on the first one, the referral gifts are paid once. */
    public static function purchased(string $userId): void
    {
        global $pdo;
        if (!self::purchaseMode() || !self::giftOn()) {
            return;
        }
        $user = select('user', '*', 'id', $userId, 'select', ['cache' => false]);
        $inviterId = is_array($user) ? (string) ($user['affiliates'] ?? '') : '';
        if ($inviterId === '' || $inviterId === '0' || $inviterId === $userId || !rowExists('user', 'id', $inviterId)) {
            return;
        }
        if (self::paidCount($userId) !== 1) {
            return;
        }
        try {
            $pdo->prepare('INSERT IGNORE INTO reagent_report (user_id, get_gift, time, reagent) VALUES (?, 0, ?, ?)')->execute([$userId, date('Y/m/d H:i:s'), $inviterId]);
            $claim = $pdo->prepare('UPDATE reagent_report SET get_gift = 1 WHERE user_id = ? AND get_gift = 0');
            $claim->execute([$userId]);
            if ($claim->rowCount() !== 1) {
                return;
            }
        } catch (Throwable $e) {
            error_log('[manifold] referral claim: ' . $e->getMessage());
            return;
        }
        [$toInviter, $toFriend] = self::amounts();
        $name = htmlspecialchars((string) ($user['username'] ?? $userId), ENT_NOQUOTES, 'UTF-8');
        if ($toInviter > 0) {
            addBalance($inviterId, $toInviter);
            sendmessage($inviterId, ManifoldGrowth::t('refInviterGift', ['{name}' => $name, '{amount}' => ManifoldGrowth::money($toInviter)]), null, 'HTML');
        }
        if ($toFriend > 0) {
            addBalance($userId, $toFriend);
            sendmessage($userId, ManifoldGrowth::t('refFriendGift', ['{amount}' => ManifoldGrowth::money($toFriend)]), null, 'HTML');
        }
        self::report(ManifoldGrowth::t('refReport', [
            '{user}' => $userId,
            '{inviter}' => $inviterId,
            '{toInviter}' => ManifoldGrowth::money($toInviter),
            '{toFriend}' => ManifoldGrowth::money($toFriend),
        ]));
    }

    /** Called after a paid renewal: the inviter's commission on it. */
    public static function renewed(string $userId, float $price): void
    {
        $pct = ManifoldGrowth::float('ref_renew_pct');
        if ($pct <= 0 || $price <= 0) {
            return;
        }
        $user = select('user', '*', 'id', $userId, 'select', ['cache' => false]);
        $inviterId = is_array($user) ? (string) ($user['affiliates'] ?? '') : '';
        if ($inviterId === '' || $inviterId === '0' || $inviterId === $userId || !rowExists('user', 'id', $inviterId)) {
            return;
        }
        $amount = (int) round($price * $pct / 100);
        if ($amount <= 0) {
            return;
        }
        addBalance($inviterId, $amount);
        sendmessage($inviterId, ManifoldGrowth::t('refRenewCommission', ['{amount}' => ManifoldGrowth::money($amount)]), null, 'HTML');
        self::report(ManifoldGrowth::t('refRenewReport', ['{user}' => $userId, '{inviter}' => $inviterId, '{amount}' => ManifoldGrowth::money($amount)]));
    }

    /** Which renewal of this user the current one is (1 = first). */
    public static function renewalNumber(string $userId, ?int $excludeOrderId = null): int
    {
        global $pdo;
        $sql = "SELECT COUNT(*) FROM service_other WHERE id_user = ? AND type = 'extend_user' AND status = 'paid'";
        $params = [$userId];
        if ($excludeOrderId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeOrderId;
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn() + 1;
    }

    /** The renewal cashback percent: upstream's, or the loyalty tier reached if higher. */
    public static function cashbackPercent(string $userId, $base, ?int $excludeOrderId = null)
    {
        $tiers = ManifoldGrowth::tiers('cashback_tiers');
        if (!$tiers) {
            return $base;
        }
        $n = self::renewalNumber($userId, $excludeOrderId);
        $pct = 0.0;
        foreach ($tiers as $from => $p) {
            if ($n >= $from) {
                $pct = $p;
            }
        }
        return $pct > floatval($base) ? $pct : $base;
    }

    /** The referral section's line about the gift, in purchase mode. */
    public static function infoLine(): string
    {
        [$toInviter, $toFriend] = self::amounts();
        return ManifoldGrowth::t($toFriend > 0 ? 'refInfoBoth' : 'refInfoInviter', [
            '{inviter}' => ManifoldGrowth::money($toInviter),
            '{friend}' => ManifoldGrowth::money($toFriend),
        ]);
    }

    private static function paidCount(string $userId): int
    {
        global $pdo;
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ? AND name_product != ? AND Status NOT IN ('unpaid', 'Unsuccessful', 'Unpaid')");
        $st->execute([$userId, ManifoldAudience::testName()]);
        return (int) $st->fetchColumn();
    }

    private static function report(string $text): void
    {
        $setting = config_all('setting');
        if (strlen((string) ($setting['Channel_Report'] ?? '')) > 0) {
            telegram('sendmessage', [
                'chat_id' => $setting['Channel_Report'],
                'message_thread_id' => config_get('topic', 'porsantreport'),
                'text' => $text,
                'parse_mode' => 'HTML',
            ]);
        }
    }
}
