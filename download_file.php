<?php
/**
 * TasteKart — download_file.php  (updated)
 * Generates a beautiful branded PDF receipt via generate_receipt.py (ReportLab).
 * Falls back to plain text if Python / reportlab is unavailable.
 */
session_start();
include 'includes/db.php';

error_log("download_file.php | " . date('Y-m-d H:i:s')
    . " | session=" . session_id()
    . " | order_id=" . ($_GET['order_id'] ?? 'none')
    . " | type="     . ($_GET['type']     ?? 'none'));

/* ── AUTH & PARAM CHECK ── */
if (!isset($_SESSION['user_id']) || !isset($_GET['order_id']) || !isset($_GET['type'])) {
    error_log("download_file.php: unauthorized or missing params");
    header("Location: index.php");
    exit;
}

$order_id = (int)$_GET['order_id'];
$user_id  = (int)$_SESSION['user_id'];
$type     = $_GET['type'];

/* ── FETCH ORDER ── */
try {
    $stmt = $pdo->prepare(
        "SELECT o.*, u.name AS restaurant_name
         FROM orders o
         JOIN users u ON o.restaurant_id = u.id
         WHERE o.id = ? AND o.user_id = ?"
    );
    $stmt->execute([$order_id, $user_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        error_log("download_file.php: order $order_id not found for user $user_id");
        header("Location: order_confirmation.php?order_id=$order_id");
        exit;
    }

    $stmt = $pdo->prepare(
        "SELECT oi.*, mi.name AS item_name
         FROM order_items oi
         JOIN menu_items  mi ON oi.menu_item_id = mi.id
         WHERE oi.order_id = ?"
    );
    $stmt->execute([$order_id]);
    $order_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT latitude, longitude FROM delivery_locations WHERE order_id = ?");
    $stmt->execute([$order_id]);
    $coords = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("download_file.php DB error: " . $e->getMessage());
    header("Location: order_confirmation.php?order_id=$order_id");
    exit;
}

/* ── LOCATION FALLBACK ── */
if (!$coords || ($coords['latitude'] == 0 && $coords['longitude'] == 0)) {
    $coords = [
        'latitude'  => $_SESSION['latitude']  ?? 0,
        'longitude' => $_SESSION['longitude'] ?? 0,
    ];
}

/* ═══════════════════════════════
   PDF DOWNLOAD  (pure-PHP, no Python required)
═══════════════════════════════ */
if ($type === 'pdf') {

    require_once __DIR__ . '/receipt_pdf.php';

    $items    = [];
    $subtotal = 0.0;
    foreach ($order_items as $it) {
        $items[] = [
            'name'  => $it['item_name'],
            'qty'   => (int)$it['quantity'],
            'price' => (float)$it['price'],
        ];
        $subtotal += (float)$it['price'] * (int)$it['quantity'];
    }

    $data = [
        'id'             => $order_id,
        'restaurant'     => $order['restaurant_name'],
        'address'        => $order['delivery_address'],
        'date'           => date('d M Y, g:i A', strtotime($order['created_at'])),
        'est_delivery'   => $order['estimated_delivery'] ?? '30-45 min',
        'payment_method' => $order['payment_method']     ?? 'N/A',
        'status'         => $order['status'],
        'total'          => (float)$order['total_amount'],
        'items'          => $items,
    ];

    try {
        $pdfBytes = generate_pdf_receipt($data);
    } catch (Throwable $e) {
        error_log("download_file.php: receipt_pdf.php error — " . $e->getMessage());
        $pdfBytes = false;
    }

    /* ── SERVE PDF ── */
    if ($pdfBytes && str_starts_with($pdfBytes, '%PDF')) {
        $filename = 'TasteKart_Receipt_Order_' . $order_id . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        echo $pdfBytes;
        exit;
    }

    /* Should never reach here, but log if it does */
    error_log("download_file.php: PDF generation returned invalid bytes for order $order_id");
    header("Location: order_confirmation.php?order_id=$order_id");
    exit;

/* ═══════════════════════════════
   LOCATION DOWNLOAD
═══════════════════════════════ */
} elseif ($type === 'location') {

    $lines   = [];
    $lines[] = "TasteKart — Delivery Location Data";
    $lines[] = "Order ID:         $order_id";
    $lines[] = "Delivery Address: {$order['delivery_address']}";
    $lines[] = "Location Address: " . ($_SESSION['location_address'] ?? 'Not set');

    if ($coords['latitude'] != 0 || $coords['longitude'] != 0) {
        $lines[] = "Latitude:         {$coords['latitude']}";
        $lines[] = "Longitude:        {$coords['longitude']}";
        $lines[] = "Maps URL:         https://maps.google.com/?q={$coords['latitude']},{$coords['longitude']}";
    } else {
        $lines[] = "Coordinates:      Not available";
    }

    $content = implode("\n", $lines);
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="TasteKart_Location_Order_' . $order_id . '.txt"');
    header('Content-Length: ' . strlen($content));
    echo $content;
    exit;

} else {
    error_log("download_file.php: invalid type '$type'");
    header("Location: order_confirmation.php?order_id=$order_id");
    exit;
}
