<?php
// STEP 3: Which stores may the current user work with?
//   admin / manager  -> every store
//   store_officer    -> every store of own factory (or all if no factory assigned)
//   store_keeper     -> only own store (or own factory's stores if no store assigned)
require_once __DIR__ . '/auth.php';

function allowed_stores(): array {
    $u = current_user();
    $sql = 'SELECT s.*, f.code AS factory_code FROM stores s
            JOIN factories f ON f.id = s.factory_id WHERE s.is_active = 1';
    $p = [];
    if (!has_role('manager')) {
        if ($u['role'] === 'store_keeper' && $u['store_id']) {
            $sql .= ' AND s.id = ?'; $p[] = $u['store_id'];
        } elseif ($u['factory_id']) {
            $sql .= ' AND s.factory_id = ?'; $p[] = $u['factory_id'];
        }
    }
    $sql .= ' ORDER BY f.code, s.code';
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->fetchAll();
}

function allowed_store_ids(): array {
    return array_map('intval', array_column(allowed_stores(), 'id'));
}

function can_use_store(int $storeId): bool {
    return in_array($storeId, allowed_store_ids(), true);
}

function store_label(array $s): string {
    return $s['factory_code'] . ' / ' . $s['code'] . ' - ' . $s['name'];
}
