<?php

declare(strict_types=1);

namespace GiftCards\Service;

use GiftCards\Contract\HasHooks;
use GiftCards\Repository\GiftCardTableRepository;

defined('ABSPATH') || exit;

/**
 * Personal data exporter and eraser for Gift Cards.
 */
final class GiftCardPrivacyService implements HasHooks
{
    private const PAGE_SIZE = 100;

    public function __construct(
        private readonly GiftCardTableRepository $repository,
    ) {
    }

    public function registerHooks(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [$this, 'registerExporters']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'registerErasers']);
    }

    /**
     * @param array<string, array<string, mixed>> $exporters
     * @return array<string, array<string, mixed>>
     */
    public function registerExporters(array $exporters): array
    {
        $exporters['giftcards-recipient'] = [
            'exporter_friendly_name' => __('Gift Cards', 'giftvane'),
            'callback'               => [$this, 'exportGiftCards'],
        ];

        return $exporters;
    }

    /**
     * @param array<string, array<string, mixed>> $erasers
     * @return array<string, array<string, mixed>>
     */
    public function registerErasers(array $erasers): array
    {
        $erasers['giftcards-recipient'] = [
            'eraser_friendly_name' => __('Gift Cards', 'giftvane'),
            'callback'             => [$this, 'eraseGiftCards'],
        ];

        return $erasers;
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public function exportGiftCards(string $email, int $page = 1): array
    {
        $page   = max(1, $page);
        $offset = ($page - 1) * self::PAGE_SIZE;

        $items = [];
        $rows  = $this->repository->findByRecipientEmail($email, self::PAGE_SIZE, $offset);

        foreach ($rows as $r) {
            $items[] = [
                'group_id'    => 'giftcards-recipient',
                'group_label' => __('Gift Cards', 'giftvane'),
                'item_id'     => 'giftcard-' . $r['id'],
                'data'        => [
                    ['name' => __('Gift Card Code', 'giftvane'), 'value' => $r['code']],
                    ['name' => __('Remaining Balance', 'giftvane'), 'value' => (string) $r['balance']],
                    ['name' => __('Order ID', 'giftvane'), 'value' => (string) $r['order_id']],
                    ['name' => __('Created At', 'giftvane'), 'value' => $r['created_at']],
                ],
            ];
        }

        // Recipient details typed at checkout live on the order line, not in the table.
        $lines = $this->recipientLines($email, self::PAGE_SIZE, $offset);

        foreach ($lines as $line) {
            $data = [['name' => __('Order ID', 'giftvane'), 'value' => (string) $line['order_id']]];
            foreach ([
                RecipientFields::META_EMAIL   => __('Gift recipient email', 'giftvane'),
                RecipientFields::META_NAME    => __('Gift recipient name', 'giftvane'),
                RecipientFields::META_MESSAGE => __('Gift message', 'giftvane'),
            ] as $key => $label) {
                $value = (string) wc_get_order_item_meta($line['item_id'], $key, true);
                if ($value !== '') {
                    $data[] = ['name' => $label, 'value' => $value];
                }
            }
            $items[] = [
                'group_id'    => 'giftcards-recipient',
                'group_label' => __('Gift Cards', 'giftvane'),
                'item_id'     => 'giftcard-order-item-' . $line['item_id'],
                'data'        => $data,
            ];
        }

        return [
            'data' => $items,
            'done' => count($rows) < self::PAGE_SIZE && count($lines) < self::PAGE_SIZE,
        ];
    }

    /**
     * @return array{items_removed: int, items_retained: int, messages: list<string>, done: bool}
     */
    public function eraseGiftCards(string $email, int $page = 1): array
    {
        $anonymized = $this->repository->anonymizeByRecipientEmail($email);

        // The matching meta is deleted, so the next page is always the first 100 left.
        $lines = $this->recipientLines($email, self::PAGE_SIZE, 0);
        foreach ($lines as $line) {
            foreach ([RecipientFields::META_EMAIL, RecipientFields::META_NAME, RecipientFields::META_MESSAGE] as $key) {
                wc_delete_order_item_meta($line['item_id'], $key);
            }
        }

        return [
            'items_removed'  => $anonymized + count($lines),
            'items_retained' => 0,
            'messages'       => [],
            'done'           => count($lines) < self::PAGE_SIZE,
        ];
    }

    /**
     * Order lines whose recipient email matches.
     *
     * @return list<array{item_id: int, order_id: int}>
     */
    private function recipientLines(string $email, int $limit, int $offset): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Order item meta has no query API.
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT m.order_item_id AS item_id, i.order_id FROM %i m JOIN %i i ON i.order_item_id = m.order_item_id WHERE m.meta_key = %s AND m.meta_value = %s ORDER BY m.order_item_id LIMIT %d OFFSET %d',
            $wpdb->prefix . 'woocommerce_order_itemmeta',
            $wpdb->prefix . 'woocommerce_order_items',
            RecipientFields::META_EMAIL,
            $email,
            $limit,
            $offset
        ), ARRAY_A);

        return array_map(static fn (array $r): array => ['item_id' => (int) $r['item_id'], 'order_id' => (int) $r['order_id']], (array) $rows);
    }
}
