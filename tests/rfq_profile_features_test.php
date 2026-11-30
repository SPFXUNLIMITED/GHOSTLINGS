<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/rfq_helpers.php';

function check(bool $condition, string $message): void {
  if (!$condition) {
    throw new RuntimeException($message);
  }
}

$dir = sys_get_temp_dir() . '/ghost-rfq-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
mkdir($dir . '/includes', 0700);

try {
  foreach (['rfq_form.php', 'sourcing_rfq_form.php', 'sourcing_rfq_submitted.php', 'includes/rfq_helpers.php'] as $file) {
    copy(dirname(__DIR__) . '/' . $file, $dir . '/' . $file);
  }
  file_put_contents($dir . '/db.php', '<?php $pdo = new PDO("sqlite:" . __DIR__ . "/test.db"); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);');
  file_put_contents($dir . '/auth.php', '<?php function require_rfq_access() {} function current_user_id() { return (int)getenv("TEST_USER"); }');
  file_put_contents($dir . '/layout.php', '<?php function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); } function render_header($s) {} function render_footer() {} function render_alibaba_workflow_banner($s) {} function render_attachment_modal_assets() { return ""; }');
  $db = new PDO('sqlite:' . $dir . '/test.db');
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, email TEXT, contact_name TEXT, company_name TEXT, contact_phone TEXT, delivery_address TEXT);
    INSERT INTO users VALUES (1, 'poster', 'poster@example.test', 'Poster Name', 'Poster Company', '111', 'Poster Address'),
                             (2, 'editor', 'editor@example.test', 'Editor Name', 'Editor Company', '222', 'Editor Address');
    CREATE TABLE rfq_canned_responses (slot INTEGER, label TEXT, body TEXT);
    CREATE TABLE rfq_requests (
      id INTEGER PRIMARY KEY AUTOINCREMENT, requested_by INTEGER, request_category TEXT, acquisition_purpose TEXT, urgency TEXT,
      contact_name TEXT, company_name TEXT, contact_email TEXT, contact_phone TEXT, buyer_name TEXT, buyer_company TEXT,
      buyer_email TEXT, buyer_phone TEXT, request_title TEXT, machine_size TEXT, laser_watts TEXT, tube_type TEXT,
      power_supply_brand_model TEXT, limit_sensors TEXT, guide_rails TEXT, controller TEXT, milliamp_gauge TEXT,
      z_axis_bed TEXT, z_axis_head TEXT, side_access_doors TEXT, ccd_camera TEXT, part_category TEXT, part_specs TEXT,
      quantity INTEGER, required_features TEXT, additional_notes TEXT, po_supplier_info TEXT, po_unit_price REAL,
      po_line_total REAL, po_expected_delivery_date TEXT, po_delivery_address TEXT, po_payment_terms TEXT,
      po_shipping_method TEXT, po_shipping_cost REAL, po_total_amount REAL, image_path TEXT, image_thumb TEXT,
      request_status TEXT DEFAULT 'draft', created_at TEXT DEFAULT '2026-01-01'
    )");

  $run = static function (string $file, int $user, array $get = [], ?array $post = null) use ($dir): string {
    $code = 'session_id("rfqtest"); session_start(); $_SESSION["rfq_form_csrf"] = "test-token";'
      . '$_SERVER["REQUEST_METHOD"] = ' . var_export($post === null ? 'GET' : 'POST', true) . ';'
      . '$_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
      . 'require ' . var_export($dir . '/' . $file, true) . ';';
    $process = proc_open([PHP_BINARY, '-d', 'xdebug.mode=off', '-d', 'session.save_path=' . $dir, '-r', $code],
      [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir, ['TEST_USER' => (string)$user]);
    check(is_resource($process), 'Unable to start PHP');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    check(proc_close($process) === 0 && $errors === '', $file . ': ' . $errors);
    return $output;
  };
  $post = [
    'csrf_token' => 'test-token', 'request_category' => 'machine', 'request_type' => 'RFQ',
    'acquisition_purpose' => 'customer', 'urgency' => 'normal', 'buyer_name' => 'End Buyer',
    'buyer_company' => 'Buyer Company', 'buyer_email' => 'buyer@example.test', 'buyer_phone' => '333',
    'request_title' => 'Machine', 'machine_size' => '1300x900', 'laser_watts' => '150',
    'tube_type' => 'CO2', 'quantity' => '1', 'required_features' => 'Autofocus',
    'po_shipping_method' => 'DDP', 'air_pump_150w' => '1', 'exhaust_fan_550w' => '1',
  ];

  foreach (['rfq_form.php', 'sourcing_rfq_form.php'] as $form) {
    $create = $run($form, 1);
    foreach (RFQ_OPTIONAL_FEATURES as $field => $label) {
      check(str_contains($create, $label), "$form missing $label");
      check((bool)preg_match('/name="' . $field . '" value="1"\s*\/>/', $create), "$field must default unchecked");
    }
    $run($form, 1, [], $post);
    $id = (int)$db->query('SELECT MAX(id) FROM rfq_requests')->fetchColumn();
    check($id > 0, "$form did not create an RFQ");
    $row = $db->query("SELECT * FROM rfq_requests WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    check($row['requested_by'] === 1 && $row['required_features'] === "Autofocus\n150 watt air pump\n550 watt exhaust fan", "$form create did not persist features");
    $edit = $run($form, 2, ['edit_rfq_id' => $id]);
    foreach (array_keys(RFQ_OPTIONAL_FEATURES) as $field) {
      check((bool)preg_match('/name="' . $field . '" value="1" checked/', $edit), "$form edit did not restore $field");
    }
    $submitted = $run('sourcing_rfq_submitted.php', 2, ['rfq_id' => $id]);
    check(str_contains($submitted, 'Poster Name') && str_contains($submitted, 'poster@example.test')
      && !str_contains($submitted, 'Editor Name'), 'FROM must use the poster profile, not the viewer');
    $update = $post;
    $update['edit_rfq_id'] = (string)$id;
    unset($update['air_pump_150w']);
    $run($form, 2, [], $update);
    $row = $db->query("SELECT * FROM rfq_requests WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    check($row['requested_by'] === 2 && $row['required_features'] === "Autofocus\n550 watt exhaust fan", "$form edit failed to update requester or uncheck feature");
    $edit = $run($form, 1, ['edit_rfq_id' => $id]);
    check((bool)preg_match('/name="air_pump_150w" value="1"\s*\/>/', $edit)
      && (bool)preg_match('/name="exhaust_fan_550w" value="1" checked/', $edit), "$form did not restore edited checkbox states");
    check($row['buyer_name'] === 'End Buyer' && $row['buyer_company'] === 'Buyer Company'
      && $row['buyer_email'] === 'buyer@example.test' && $row['buyer_phone'] === '333', "$form changed buyer fields");
    $submitted = $run('sourcing_rfq_submitted.php', 1, ['rfq_id' => $id]);
    check(str_contains($submitted, 'Editor Name') && str_contains($submitted, 'editor@example.test')
      && !str_contains($submitted, 'Poster Name'), 'FROM must use the editor profile after save');
    $db->exec("UPDATE rfq_requests SET requested_by = NULL WHERE id = $id");
    $submitted = $run('sourcing_rfq_submitted.php', 1, ['rfq_id' => $id]);
    $from = substr($submitted, strpos($submitted, 'FROM:'), strpos($submitted, 'MACHINE SPECIFICATIONS:') - strpos($submitted, 'FROM:'));
    check(!str_contains($from, 'Poster Name') && !str_contains($from, 'End Buyer'), 'Null requester must leave FROM blank');
    $run($form, 2, [], $update);
    check((int)$db->query("SELECT requested_by FROM rfq_requests WHERE id = $id")->fetchColumn() === 2, 'Null requester not assigned on edit');
    $update['required_features'] = '';
    $run($form, 2, [], $update);
    check($db->query("SELECT required_features FROM rfq_requests WHERE id = $id")->fetchColumn() === '550 watt exhaust fan', 'Checkbox-only features must save');
    $update['required_features'] = str_repeat('x', 5000);
    $response = $run($form, 2, [], $update);
    check(str_contains($response, 'Required features must be 5000 characters or fewer.')
      && $db->query("SELECT required_features FROM rfq_requests WHERE id = $id")->fetchColumn() === '550 watt exhaust fan', 'Combined features must respect the length limit');
  }
  check(rfq_join_optional_features('', ['air_pump_150w' => '1']) === '150 watt air pump', 'Checkbox-only features must persist');
  check(rfq_from_lines(['contact_name' => 'Customer', 'requested_by_username' => '']) === [], 'Customer must not be used as requester');
  echo "RFQ profile and feature tests passed.\n";
} finally {
  foreach (['rfq_form.php', 'sourcing_rfq_form.php', 'sourcing_rfq_submitted.php', 'includes/rfq_helpers.php', 'db.php', 'auth.php', 'layout.php', 'test.db', 'sess_rfqtest'] as $file) {
    if (is_file($dir . '/' . $file)) {
      unlink($dir . '/' . $file);
    }
  }
  rmdir($dir . '/includes');
  rmdir($dir);
}
