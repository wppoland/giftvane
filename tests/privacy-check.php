<?php
/**
 * Exporter and eraser reach the recipient meta on order lines.
 *
 * Run: php tests/privacy-check.php
 *
 * @package GiftCards
 */

declare(strict_types=1);

namespace GiftCards\Repository {
    class GiftCardTableRepository
    {
        public function findByRecipientEmail(string $e, int $l, int $o): array { return []; }
        public function anonymizeByRecipientEmail(string $e): int { return 0; }
    }
}

namespace GiftCards\Contract {
    interface HasHooks { public function registerHooks(): void; }
}

namespace GiftCards\Service {
    class RecipientFields
    {
        public const META_EMAIL = '_giftcards_recipient_email';
        public const META_NAME = '_giftcards_recipient_name';
        public const META_MESSAGE = '_giftcards_recipient_message';
    }
}

namespace {
    use GiftCards\Repository\GiftCardTableRepository;
    use GiftCards\Service\GiftCardPrivacyService;

    define('ABSPATH', '/');
    const ARRAY_A = 'ARRAY_A';
    function __($s) { return $s; }
    $GLOBALS['meta'] = [5 => ['_giftcards_recipient_email' => 'r@x.c', '_giftcards_recipient_name' => 'Rae', '_giftcards_recipient_message' => 'Hi']];
    function wc_get_order_item_meta($id, $k) { return $GLOBALS['meta'][$id][$k] ?? ''; }
    function wc_delete_order_item_meta($id, $k) { unset($GLOBALS['meta'][$id][$k]); }
    $wpdb = new class {
        public string $prefix = 'wp_';
        public function prepare(string $q, ...$a): string { return $q; }
        public function get_results($q, $o = null): array
        {
            return isset($GLOBALS['meta'][5]['_giftcards_recipient_email']) ? [['item_id' => '5', 'order_id' => '9']] : [];
        }
    };

    require dirname(__DIR__) . '/src/Service/GiftCardPrivacyService.php';
    $s = new GiftCardPrivacyService(new GiftCardTableRepository());

    $x = $s->exportGiftCards('r@x.c');
    assert(count($x['data']) === 1 && count($x['data'][0]['data']) === 4 && $x['done'] === true);
    $e = $s->eraseGiftCards('r@x.c');
    assert($e['items_removed'] === 1 && $e['done'] === true && $GLOBALS['meta'][5] === []);
    assert($s->exportGiftCards('r@x.c')['data'] === []);
    echo "PASS\n";
}
