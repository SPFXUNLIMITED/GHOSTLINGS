<?php
/**
 * standalone_rfq_api.php - Session-less JSON API for creating RFQ requests.
 *
 * POST /standalone_rfq_api.php with an X-API-Key header matching the
 * STANDALONE_TASK_API_KEY environment variable and a JSON object containing:
 * request_category, request_type, acquisition_purpose, urgency, contact_name,
 * company_name, contact_email, contact_phone, buyer_name, buyer_company,
 * buyer_email, buyer_phone, request_title, machine_size, laser_watts, tube_type,
 * power_supply_brand_model, limit_sensors, guide_rails, controller, milliamp_gauge,
 * z_axis_bed, z_axis_head, side_access_doors, ccd_camera, part_category, part_specs,
 * quantity, required_features, additional_notes,
 * po_supplier_info, po_unit_price, po_line_total, po_expected_delivery_date,
 * po_delivery_address, po_payment_terms, po_shipping_method, po_shipping_cost,
 * po_total_amount.
 *
 * Success (HTTP 201): { "id": 123 }
 * Errors (HTTP 400, 401, 405, 422, 500, 503): { "error": "..." }
 *
 * Temporary diagnostic: POST with ?debug_env=1 reports api_key_present without
 * creating an RFQ. Authentication is still required; diagnostic errors include
 * the presence flag as well. The key value is never returned.
 */

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

function standalone_rfq_api_fail(int $status, string $message, ?string $detail = null): void {
  http_response_code($status);
  $response = ['error' => $message];
  if ($detail !== null) {
    $response['detail'] = $detail;
  }
  if (($_GET['debug_env'] ?? '') === '1') {
    $response['api_key_present'] = (string)(getenv('STANDALONE_TASK_API_KEY') ?: '') !== '';
    header('Cache-Control: no-store');
  }
  echo json_encode($response);
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  header('Allow: POST');
  standalone_rfq_api_fail(405, 'Method not allowed. Use POST.');
}

$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
  $envHandle = @fopen($envFile, 'r');
  if ($envHandle === false) {
    error_log('standalone_rfq_api.php: Unable to read .env file.');
    standalone_rfq_api_fail(503, 'API configuration is unavailable.');
  }
  while (($line = fgets($envHandle)) !== false) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
      continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $key = trim($key);
    if ($key === '') {
      error_log('standalone_rfq_api.php: Empty environment variable name.');
      standalone_rfq_api_fail(503, 'API configuration is unavailable.');
    }
    $value = trim($value);
    if (!putenv($key . '=' . $value)) {
      error_log('standalone_rfq_api.php: Unable to set an environment variable.');
      standalone_rfq_api_fail(503, 'API configuration is unavailable.');
    }
  }
  if (!feof($envHandle)) {
    fclose($envHandle);
    error_log('standalone_rfq_api.php: Unable to read .env file.');
    standalone_rfq_api_fail(503, 'API configuration is unavailable.');
  }
  fclose($envHandle);
}

$expected_key = (string)(getenv('STANDALONE_TASK_API_KEY') ?: '');
if ($expected_key === '') {
  standalone_rfq_api_fail(503, 'API key is not configured.');
}
$provided_key = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
if (!hash_equals($expected_key, $provided_key)) {
  standalone_rfq_api_fail(401, 'Invalid or missing API key.');
}

if (($_GET['debug_env'] ?? '') === '1') {
  header('Cache-Control: no-store');
  echo json_encode(['api_key_present' => true]);
  exit;
}

$payload = json_decode((string)file_get_contents('php://input'));
if (!is_object($payload)) {
  standalone_rfq_api_fail(400, 'Request body must be a JSON object.');
}
$payload = (array)$payload;

$fields = [
  'request_category' => 'machine', 'request_type' => 'RFQ',
  'acquisition_purpose' => 'internal', 'urgency' => 'normal',
  'contact_name' => '', 'company_name' => '', 'contact_email' => '', 'contact_phone' => '',
  'buyer_name' => '', 'buyer_company' => '', 'buyer_email' => '', 'buyer_phone' => '',
  'request_title' => '', 'machine_size' => '', 'laser_watts' => '', 'tube_type' => '',
  'power_supply_brand_model' => '', 'limit_sensors' => '', 'guide_rails' => '', 'controller' => '',
  'milliamp_gauge' => '', 'z_axis_bed' => '', 'z_axis_head' => '', 'side_access_doors' => '', 'ccd_camera' => '',
  'part_category' => '', 'part_specs' => '', 'quantity' => '1',
  'required_features' => '', 'additional_notes' => '', 'po_supplier_info' => '',
  'po_unit_price' => '', 'po_line_total' => '', 'po_expected_delivery_date' => '',
  'po_delivery_address' => '', 'po_payment_terms' => '', 'po_shipping_method' => 'DDP',
  'po_shipping_cost' => '', 'po_total_amount' => '',
];
foreach ($fields as $name => $default) {
  $value = $payload[$name] ?? $default;
  if (!is_string($value) && !is_int($value) && !is_float($value)) {
    standalone_rfq_api_fail(422, $name . ' must be a string or number.');
  }
  $fields[$name] = trim((string)$value);
}

foreach ([
  'request_category' => ['machine', 'parts'],
  'request_type' => ['RFQ', 'Sourcing', 'PO'],
  'acquisition_purpose' => ['customer', 'internal'],
  'urgency' => ['low', 'normal', 'high', 'critical'],
] as $name => $allowed) {
  if (!in_array($fields[$name], $allowed, true)) {
    standalone_rfq_api_fail(422, $name . ' must be one of: ' . implode(', ', $allowed) . '.');
  }
}

$required = ['request_title'];
$required = array_merge($required, $fields['request_category'] === 'machine'
  ? ['machine_size', 'laser_watts', 'tube_type', 'required_features']
  : ['part_category', 'part_specs']);
foreach ($required as $name) {
  if ($fields[$name] === '') {
    standalone_rfq_api_fail(422, $name . ' is required.');
  }
}
if (!ctype_digit($fields['quantity']) || (int)$fields['quantity'] < 1 || (int)$fields['quantity'] > 1000) {
  standalone_rfq_api_fail(422, 'Quantity must be a whole number between 1 and 1000.');
}
foreach (['contact_email', 'buyer_email'] as $name) {
  if ($fields[$name] !== '' && !filter_var($fields[$name], FILTER_VALIDATE_EMAIL)) {
    standalone_rfq_api_fail(422, $name . ' must be a valid email address.');
  }
}

$limits = [
  'contact_name' => 255, 'company_name' => 255, 'contact_email' => 255, 'contact_phone' => 100,
  'buyer_name' => 255, 'buyer_company' => 255, 'buyer_email' => 255, 'buyer_phone' => 100,
  'additional_notes' => 5000,
];
$limits += $fields['request_category'] === 'machine'
  ? ['machine_size' => 100, 'laser_watts' => 50, 'tube_type' => 100, 'required_features' => 5000]
  : ['part_category' => 100, 'part_specs' => 5000];
foreach ($limits as $name => $limit) {
  if (strlen($fields[$name]) > $limit) {
    standalone_rfq_api_fail(422, $name . ' must be ' . $limit . ' characters or fewer.');
  }
}
$full_request_title = $fields['request_type'] . ': ' . $fields['request_title'];
if (strlen($full_request_title) > 255) {
  standalone_rfq_api_fail(422, 'Request title is too long.');
}

$is_po = $fields['request_type'] === 'PO';
$po_amounts = [];
if ($is_po) {
  if (!in_array($fields['po_shipping_method'], ['DDP', 'FOB', 'CIF', 'EXW', 'DAP'], true)) {
    standalone_rfq_api_fail(422, 'po_shipping_method must be one of: DDP, FOB, CIF, EXW, DAP.');
  }
  foreach (['po_supplier_info' => 500, 'po_delivery_address' => 500, 'po_payment_terms' => 2000] as $name => $limit) {
    if (strlen($fields[$name]) > $limit) {
      standalone_rfq_api_fail(422, $name . ' must be ' . $limit . ' characters or fewer.');
    }
  }
  foreach (['po_unit_price', 'po_line_total', 'po_shipping_cost', 'po_total_amount'] as $name) {
    $value = $fields[$name];
    if ($value === '') {
      $po_amounts[$name] = null;
    } elseif (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0 || round((float)$value, 2) > 9999999999.99) {
      standalone_rfq_api_fail(422, $name . ' must be a non-negative monetary amount.');
    } else {
      $po_amounts[$name] = round((float)$value, 2);
    }
  }
  if ($fields['po_expected_delivery_date'] !== '') {
    $date = DateTime::createFromFormat('!Y-m-d', $fields['po_expected_delivery_date']);
    if (!$date || $date->format('Y-m-d') !== $fields['po_expected_delivery_date']) {
      standalone_rfq_api_fail(422, 'po_expected_delivery_date must be a valid date in YYYY-MM-DD format.');
    }
  }
}

$nullable = static function (string $value): ?string {
  return $value === '' ? null : $value;
};
$is_machine = $fields['request_category'] === 'machine';
try {
  require __DIR__ . '/db.php';
  $pdo->beginTransaction();
  $stmt = $pdo->prepare(
    'INSERT INTO rfq_requests
      (requested_by, request_category, acquisition_purpose, urgency, contact_name, company_name, contact_email, contact_phone,
       buyer_name, buyer_company, buyer_email, buyer_phone, request_title, machine_size, laser_watts, tube_type,
       power_supply_brand_model, limit_sensors, guide_rails, controller, milliamp_gauge, z_axis_bed, z_axis_head, side_access_doors, ccd_camera,
       part_category, part_specs, quantity, required_features, additional_notes, po_supplier_info, po_unit_price, po_line_total,
       po_expected_delivery_date, po_delivery_address, po_payment_terms, po_shipping_method, po_shipping_cost, po_total_amount)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
  );
  $stmt->execute([
    null, $is_po ? 'po' : $fields['request_category'], $fields['acquisition_purpose'], $fields['urgency'],
    $nullable($fields['contact_name']), $nullable($fields['company_name']), $nullable($fields['contact_email']), $nullable($fields['contact_phone']),
    $nullable($fields['buyer_name']), $nullable($fields['buyer_company']), $nullable($fields['buyer_email']), $nullable($fields['buyer_phone']),
    $full_request_title, $is_machine ? $fields['machine_size'] : null, $is_machine ? $fields['laser_watts'] : null,
    $is_machine ? $fields['tube_type'] : null,
    $is_machine ? $nullable($fields['power_supply_brand_model']) : null,
    $is_machine ? $nullable($fields['limit_sensors']) : null, $is_machine ? $nullable($fields['guide_rails']) : null,
    $is_machine ? $nullable($fields['controller']) : null, $is_machine ? $nullable($fields['milliamp_gauge']) : null,
    $is_machine ? $nullable($fields['z_axis_bed']) : null, $is_machine ? $nullable($fields['z_axis_head']) : null,
    $is_machine ? $nullable($fields['side_access_doors']) : null, $is_machine ? $nullable($fields['ccd_camera']) : null,
    !$is_machine ? $fields['part_category'] : null,
    !$is_machine ? $fields['part_specs'] : null, (int)$fields['quantity'], $is_machine ? $fields['required_features'] : null,
    $nullable($fields['additional_notes']), $is_po ? $nullable($fields['po_supplier_info']) : null,
    $is_po ? $po_amounts['po_unit_price'] : null, $is_po ? $po_amounts['po_line_total'] : null,
    $is_po ? $nullable($fields['po_expected_delivery_date']) : null, $is_po ? $nullable($fields['po_delivery_address']) : null,
    $is_po ? $nullable($fields['po_payment_terms']) : null, $is_po ? $fields['po_shipping_method'] : null,
    $is_po ? $po_amounts['po_shipping_cost'] : null, $is_po ? $po_amounts['po_total_amount'] : null,
  ]);
  $id = (int)$pdo->lastInsertId();
  $pdo->commit();
} catch (Throwable $e) {
  if (isset($pdo) && $pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log('standalone_rfq_api.php: ' . $e->getMessage());
  standalone_rfq_api_fail(500, 'Unable to create the RFQ request.', $e->getMessage());
}

http_response_code(201);
echo json_encode(['id' => $id]);
