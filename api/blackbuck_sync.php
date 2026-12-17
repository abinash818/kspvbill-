<?php
/**
 * Blackbuck GPS Integration Endpoint (Placeholder for Future Integration)
 *
 * Accepts JSON payload from Blackbuck webhook or a scheduled cron script:
 * {
 *   "device_id": "BB-GPS-1001",
 *   "latitude": 13.0827,
 *   "longitude": 80.2707,
 *   "speed": 54.5,
 *   "recorded_at": "2026-12-15 22:30:00"
 * }
 */
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'POST required']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || empty($input['device_id']) || !isset($input['latitude'], $input['longitude'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid payload']);
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT id FROM kspv_trucks WHERE blackbuck_device_id = ? LIMIT 1');
$stmt->execute([$input['device_id']]);
$truckId = $stmt->fetchColumn();

if (!$truckId) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Truck not found for device_id']);
    exit;
}

$activeTripStmt = $pdo->prepare("SELECT id FROM kspv_trips WHERE truck_id = ? AND trip_status = 'active' ORDER BY id DESC LIMIT 1");
$activeTripStmt->execute([$truckId]);
$tripId = $activeTripStmt->fetchColumn() ?: null;

$ins = $pdo->prepare('INSERT INTO kspv_gps_logs (truck_id, trip_id, latitude, longitude, speed, source, recorded_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
$ins->execute([
    $truckId,
    $tripId,
    (float)$input['latitude'],
    (float)$input['longitude'],
    (float)($input['speed'] ?? 0),
    'blackbuck',
    $input['recorded_at'] ?? date('Y-m-d H:i:s'),
]);

echo json_encode(['status' => 'ok', 'truck_id' => (int)$truckId, 'trip_id' => $tripId]);

